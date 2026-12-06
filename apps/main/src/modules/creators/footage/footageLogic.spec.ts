import {
  ApiError,
  FootageUploadError,
  type CreatorFootage,
  type CreatorFootageSlot,
} from '@catalyst/api-client'
import { describe, expect, it } from 'vitest'

import {
  declineAllowed,
  fileProblem,
  FOOTAGE_MAX_BYTES,
  groupSlots,
  refusalKey,
  scriptProgress,
  slotOf,
  submitCheck,
} from './footageLogic'
import { upKey } from './useCreatorFootage'

const slot = (id: string, over: Partial<CreatorFootageSlot> = {}): CreatorFootageSlot => ({
  id,
  script: 1,
  kind: 'hook',
  ref: id,
  code: 'A',
  position: 1,
  required: true,
  state: 'empty',
  changed: false,
  refilm_note: null,
  said_text: null,
  editable: true,
  video: {
    id,
    state: over.state ?? 'empty',
    changed: false,
    refilm_note: null,
    clip: null,
    editable: true,
    open_upload: null,
  },
  voice: null,
  ...over,
})
const footage = (
  slots: CreatorFootageSlot[],
  state: CreatorFootage['state'] = 'in_progress',
): CreatorFootage => ({
  assignment: 'a',
  state,
  submitted_at: null,
  resubmitted_at: null,
  refilm_round: 0,
  progress: {
    total: slots.length,
    uploaded: 0,
    approved: 0,
    refilm_asked: 0,
    to_review: 0,
    required_missing: slots.filter((s) => s.required && s.state === 'empty').length,
    broll_missing: slots.filter((s) => !s.required && s.state === 'empty').length,
    files: 0,
    files_approved: 0,
  },
  limits: { max_bytes: FOOTAGE_MAX_BYTES, part_bytes: 1, containers: [] },
  slots,
})
const err = (code: string): ApiError => new ApiError({ status: 422, code, message: 'x' })

describe('fileProblem', () => {
  it('lets an MP4 and a MOV through, by type or, for a phone that names none, by extension', () => {
    expect(fileProblem({ name: 'a.mp4', size: 10, mime: 'video/mp4' })).toBeNull()
    expect(fileProblem({ name: 'a.MOV', size: 10, mime: 'video/quicktime' })).toBeNull()
    expect(fileProblem({ name: 'a.mov', size: 10, mime: null })).toBeNull()
    expect(fileProblem({ name: 'a.mov', size: 10, mime: 'application/octet-stream' })).toBeNull()
  })
  it('refuses what is not a video, what is empty, and what is over 2 GB', () => {
    expect(fileProblem({ name: 'notes.txt', size: 10, mime: 'text/plain' })).toBe('not_video')
    expect(fileProblem({ name: 'a.txt', size: 10, mime: null })).toBe('not_video')
    expect(fileProblem({ name: 'a.mp4', size: 0, mime: 'video/mp4' })).toBe('empty')
    expect(fileProblem({ name: 'a.mp4', size: FOOTAGE_MAX_BYTES, mime: 'video/mp4' })).toBeNull()
    expect(fileProblem({ name: 'a.mp4', size: FOOTAGE_MAX_BYTES + 1, mime: 'video/mp4' })).toBe(
      'too_large',
    )
  })
})

describe('declineAllowed', () => {
  it('is only while the footage is not submitted', () => {
    expect(declineAllowed('not_started')).toBe(true)
    expect(declineAllowed('in_progress')).toBe(true)
    for (const s of ['submitted', 'refilm_asked', 'approved'] as const)
      expect(declineAllowed(s)).toBe(false)
    expect(declineAllowed(null)).toBe(false)
  })
})

describe('submitCheck', () => {
  it('needs every hook and line; B-roll may be empty, with a warning', () => {
    expect(
      submitCheck(footage([slot('a'), slot('b', { kind: 'broll', required: false })]), false),
    ).toMatchObject({ canSubmit: false, requiredMissing: 1, needsBrollWarning: true })
    const ok = submitCheck(
      footage([slot('a', { state: 'uploaded' }), slot('b', { kind: 'broll', required: false })]),
      false,
    )
    expect(ok).toMatchObject({ canSubmit: true, needsBrollWarning: true })
    expect(submitCheck(footage([slot('a', { state: 'uploaded' })]), false).needsBrollWarning).toBe(
      false,
    )
  })
  it('is shut while a clip is being sent and after a submit', () => {
    expect(submitCheck(footage([slot('a', { state: 'uploaded' })]), true).canSubmit).toBe(false)
    expect(
      submitCheck(footage([slot('a', { state: 'uploaded' })], 'submitted'), false).canSubmit,
    ).toBe(false)
  })
})

describe('submitCheck, A1 (video and voice on one block)', () => {
  const file = (
    id: string,
    state: CreatorFootageSlot['state'],
  ): NonNullable<CreatorFootageSlot['voice']> => ({
    id,
    state,
    changed: false,
    refilm_note: state === 'refilm_asked' ? 'again' : null,
    clip: { id: `c${id}`, bytes: 1, container: 'mp3', name: null, completed_at: null },
    editable: true,
    open_upload: null,
  })
  it('stays shut in a re-film round while ONE file (here the voice) is still asked again, even if the video is approved', () => {
    const blocked = slot('a', { state: 'refilm_asked' })
    blocked.video = file('a', 'approved')
    blocked.voice = file('av', 'refilm_asked')
    expect(submitCheck(footage([blocked], 'refilm_asked'), false).canSubmit).toBe(false)
    const done = slot('a', { state: 'uploaded' })
    done.video = file('a', 'approved')
    done.voice = file('av', 'uploaded')
    expect(submitCheck(footage([done], 'refilm_asked'), false).canSubmit).toBe(true)
  })
  it('keys an upload per block AND lane, so a video and a voice file of one block never share a progress bar', () => {
    expect(upKey('s1', 'video')).not.toBe(upKey('s1', 'audio'))
    expect(upKey('s1', 'video')).not.toBe(upKey('s2', 'video'))
    expect(upKey('s1', 'audio')).toBe(upKey('s1', 'audio'))
  })
})

describe('groupSlots', () => {
  it('orders hooks, then lines, then B-roll, per script', () => {
    const g = groupSlots(
      footage([
        slot('c', { kind: 'broll' }),
        slot('b', { kind: 'line' }),
        slot('a'),
        slot('z', { script: 2 }),
      ]),
    )
    expect(g.map((x) => x.script)).toEqual([1, 2])
    expect(g[0]?.slots.map((s) => s.id)).toEqual(['a', 'b', 'c'])
  })
})

describe('scriptProgress and slotOf (A1: one group per script, each slot inside its own card)', () => {
  const f = footage([
    slot('h1', { script: 1, ref: 'H1', state: 'uploaded' }),
    slot('h2', { script: 1, ref: 'H2' }),
    slot('b1', { script: 1, kind: 'broll', ref: null, code: '2_1', state: 'approved' }),
    slot('h3', { script: 2, ref: 'H1', state: 'uploaded' }),
  ])
  it('counts the clips of one script only', () => {
    expect(scriptProgress(f, 1)).toEqual({ done: 2, total: 3 })
    expect(scriptProgress(f, 2)).toEqual({ done: 1, total: 1 })
  })
  it('finds a hook by its id and a B-roll shot by its code, inside its own script', () => {
    expect(slotOf(f, 1, 'hook', 'H1')?.id).toBe('h1')
    expect(slotOf(f, 2, 'hook', 'H1')?.id).toBe('h3')
    expect(slotOf(f, 1, 'broll', '2_1')?.id).toBe('b1')
    expect(slotOf(f, 1, 'broll', '9_9')).toBeNull()
    expect(slotOf(null, 1, 'hook', 'H1')).toBeNull()
  })
})

describe('refusalKey', () => {
  it('reads the not-acknowledged refusal as its own sentence (A2)', () => {
    expect(refusalKey(err('footage.not_acknowledged'))).toBe('notAcknowledged')
  })
  it("turns the server's codes into the plain sentences, never its own words", () => {
    expect(refusalKey(err('footage.not_a_video'))).toBe('notVideo')
    expect(refusalKey(err('footage.type_not_allowed'))).toBe('notVideo')
    expect(refusalKey(err('footage.too_large'))).toBe('tooLarge')
    expect(refusalKey(err('footage.slot_locked'))).toBe('locked')
    expect(refusalKey(err('footage.already_submitted'))).toBe('locked')
    expect(refusalKey(err('footage.incomplete'))).toBe('incomplete')
    expect(refusalKey(err('something.else'))).toBe('generic')
    expect(refusalKey(new FootageUploadError('storage', 'x', 'c'))).toBe('connection')
    expect(refusalKey(new TypeError('Failed to fetch'))).toBe('connection')
  })
})

describe('PL-6X.1 audio and extras', async () => {
  const { fileProblem, extraProblem, isAudioContainer } = await import('./footageLogic')
  const f = (name: string, mime: string | null, size = 100) => ({ name, mime, size })

  it('an audio slot takes M4A, MP3 and WAV, by type or (when the phone names none) by extension', () => {
    for (const [n, m] of [
      ['a.m4a', 'audio/mp4'],
      ['b.mp3', 'audio/mpeg'],
      ['c.wav', 'audio/wav'],
      ['d.m4a', ''],
      ['e.mp3', null],
    ] as const)
      expect(fileProblem(f(n, m), 'audio'), n).toBeNull()
  })

  it('an audio slot refuses a video, a photo and a PDF; a video slot refuses audio', () => {
    expect(fileProblem(f('a.mp4', 'video/mp4'), 'audio')).toBe('not_audio')
    expect(fileProblem(f('a.jpg', 'image/jpeg'), 'audio')).toBe('not_audio')
    expect(fileProblem(f('a.pdf', 'application/pdf'), 'audio')).toBe('not_audio')
    expect(fileProblem(f('a.mp3', 'audio/mpeg'))).toBe('not_video')
    expect(fileProblem(f('a.mp3', 'audio/mpeg', 0), 'audio')).toBe('empty')
    expect(fileProblem(f('a.mp3', 'audio/mpeg', 3_000_000_000), 'audio')).toBe('too_large')
  })

  it('extras take photos (JPG, PNG, HEIC), audio and video; a PDF or a text file is refused before sending', () => {
    for (const [n, m] of [
      ['a.jpg', 'image/jpeg'],
      ['a.png', 'image/png'],
      ['a.heic', 'image/heic'],
      ['a.heic', ''],
      ['a.m4a', 'audio/mp4'],
      ['a.mov', 'video/quicktime'],
    ] as const)
      expect(extraProblem(f(n, m)), n).toBeNull()
    expect(extraProblem(f('a.pdf', 'application/pdf'))).toBe('type')
    expect(extraProblem(f('a.txt', 'text/plain'))).toBe('type')
    expect(extraProblem(f('a.jpg', 'image/jpeg', 0))).toBe('empty')
    expect(extraProblem(f('a.jpg', 'image/jpeg', 3_000_000_000))).toBe('too_large')
  })

  it('knows an audio container from a video one', () => {
    expect(['m4a', 'mp3', 'wav'].every(isAudioContainer)).toBe(true)
    expect(isAudioContainer('mp4')).toBe(false)
    expect(isAudioContainer(null)).toBe(false)
  })
})
