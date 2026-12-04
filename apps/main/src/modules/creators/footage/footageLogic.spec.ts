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
  submitCheck,
} from './footageLogic'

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
  clip: null,
  open_upload: null,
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

describe('refusalKey', () => {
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
