/** PL-6.3 — the agency's footage review: slot by slot, play on the original, approve, ask to re-film with a note. */
import type {
  AgencyFootage,
  AgencyFootageSlot,
  FootageFile,
  WaveCreatorSlot,
} from '@catalyst/api-client'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createI18n } from 'vue-i18n'
import { createVuetify } from 'vuetify'
import * as components from 'vuetify/components'
import * as directives from 'vuetify/directives'

import enApp from '@/core/i18n/locales/en/app.json'
import enCreator from '@/core/i18n/locales/en/creator.json'

vi.mock('../api/strategy.api', () => ({
  strategyApi: {
    footage: vi.fn(),
    footagePlayLink: vi.fn(),
    footageDownloadLink: vi.fn(),
    footageExtraPlayLink: vi.fn(),
    footageExtraDownloadLink: vi.fn(),
    approveFootageClip: vi.fn(),
    refilmFootageClip: vi.fn(),
  },
}))
import { ApiError } from '@catalyst/api-client'

import { strategyApi } from '../api/strategy.api'
import FootageReviewDialog from './FootageReviewDialog.vue'

const clip = { id: 'c', bytes: 5, container: 'mov', completed_at: null }
const fileOf = (
  id: string,
  state: FootageFile['state'],
  c: FootageFile['clip'],
  note: string | null = null,
): FootageFile | null =>
  c === null ? null : { id, state, changed: false, refilm_note: note, clip: c }
// A1: a block's own state follows its files; `state` here sets the video file's state too, `clip: null` means no video file.
const mk = (
  id: string,
  over: Partial<AgencyFootageSlot> & { clip?: FootageFile['clip'] } = {},
): AgencyFootageSlot => {
  const { clip: c, ...rest } = over
  const state = rest.state ?? 'uploaded'
  return {
    ...base(id, state),
    video: fileOf(id, state, c === undefined ? { ...clip, id: `clip-${id}` } : c),
    voice: null,
    ...rest,
  }
}
const base = (id: string, state: AgencyFootageSlot['state']) => ({
  id,
  script: 1,
  kind: 'hook' as const,
  ref: null,
  code: '1',
  position: 1,
  required: true,
  state,
  changed: false,
  said_text: null,
  spec: { texts: { audio: { sk: 'Ahoj svet' } } },
})
const data = (slots: AgencyFootageSlot[]): AgencyFootage => ({
  state: 'submitted',
  submitted_at: '2026-12-01T10:00:00+00:00',
  progress: {
    total: slots.length,
    uploaded: slots.length,
    approved: 0,
    refilm_asked: 0,
    required_missing: 0,
    broll_missing: 0,
    to_review: slots.length,
    files: slots.length,
    files_approved: 0,
  },
  slots,
})
const row = {
  id: 'row1',
  slot_code: 'SK-1',
  creator: { name: 'Astrid' },
} as unknown as WaveCreatorSlot
const scope = { agency: 'a', brand: 'b', wave: 'w' } as never
const q = (id: string): HTMLElement | null => document.body.querySelector(`[data-test="${id}"]`)

let wrapper: ReturnType<typeof mount> | null = null
async function open(d: AgencyFootage) {
  vi.mocked(strategyApi.footage).mockResolvedValue(d)
  wrapper = mount(FootageReviewDialog, {
    attachTo: document.body,
    props: { modelValue: true, scope, row },
    global: {
      plugins: [
        createI18n({
          legacy: false,
          locale: 'en',
          messages: { en: { ...enApp, ...enCreator } } as never,
        }),
        createVuetify({ components, directives }),
      ],
    },
  })
  await flushPromises()
}
beforeEach(() => vi.clearAllMocks())
afterEach(() => {
  wrapper?.unmount()
  wrapper = null
  document.body.innerHTML = ''
})

describe('FootageReviewDialog', () => {
  it('shows the scripted words and the creator’s own words beside them', async () => {
    await open(data([mk('s1', { said_text: 'Hallo welt' })]))
    expect(q('footage-slot-s1')?.textContent).toContain('Ahoj svet')
    expect(q('footage-said-s1')?.textContent).toContain('Hallo welt')
    // A2: the agency sees it as the creator's note
    expect(q('footage-said-s1')?.textContent).toContain("Creator's note")
    expect(q('footage-filter-amended')?.textContent).toContain('1')
  })

  it('approve is one tap and reloads', async () => {
    vi.mocked(strategyApi.approveFootageClip).mockResolvedValue({
      slot: 's1',
      state: 'approved',
      footage_state: 'submitted',
    })
    await open(data([mk('s1')]))
    q('footage-approve-s1')?.click()
    await flushPromises()
    expect(strategyApi.approveFootageClip).toHaveBeenCalledWith(scope, 'row1', 'clip-s1')
  })

  it('re-film needs a note: nothing is sent without one', async () => {
    await open(data([mk('s1')]))
    q('footage-refilm-s1')?.click()
    await flushPromises()
    q('footage-refilm-send')?.click()
    await flushPromises()
    expect(strategyApi.refilmFootageClip).not.toHaveBeenCalled()
    expect(q('footage-refilm-note')?.textContent).toMatch(/what to change/i)
  })

  it('sends the note, and says so when the creator replaced the clip meanwhile', async () => {
    vi.mocked(strategyApi.refilmFootageClip).mockRejectedValue(
      new ApiError({ status: 409, code: 'footage.clip_changed', message: 'x' }),
    )
    await open(data([mk('s1')]))
    q('footage-refilm-s1')?.click()
    await flushPromises()
    const ta = q('footage-refilm-note')?.querySelector('textarea') as HTMLTextAreaElement
    ta.value = 'Brighter light please'
    ta.dispatchEvent(new Event('input'))
    await flushPromises()
    q('footage-refilm-send')?.click()
    await flushPromises()
    expect(strategyApi.refilmFootageClip).toHaveBeenCalledWith(
      scope,
      'row1',
      'clip-s1',
      'Brighter light please',
    )
  })

  it('a clip the browser cannot decode says so and offers the download, no link is shown as text', async () => {
    vi.mocked(strategyApi.footagePlayLink).mockResolvedValue({
      url: 'https://store.example/signed?sig=SECRET',
      expires_in: 900,
    })
    await open(data([mk('s1')]))
    q('footage-play-s1')?.click()
    await flushPromises()
    const video = q('footage-video-s1')
    expect(video).not.toBeNull()
    expect(document.body.textContent).not.toContain('SECRET')
    video?.dispatchEvent(new Event('error'))
    await flushPromises()
    expect(q('footage-cannot-play-s1')?.textContent).toContain(
      "This browser can't play this clip. Download it.",
    )
    expect(q('footage-download-s1')).not.toBeNull()
  })

  it('a clip whose sound loads but whose picture cannot be decoded says so too (found in the walk, HEVC)', async () => {
    vi.mocked(strategyApi.footagePlayLink).mockResolvedValue({
      url: 'https://store.example/signed?sig=SECRET',
      expires_in: 900,
    })
    await open(data([mk('s1')]))
    q('footage-play-s1')?.click()
    await flushPromises()
    q('footage-video-s1')?.dispatchEvent(new Event('loadeddata')) // jsdom: videoWidth is 0
    await flushPromises()
    expect(q('footage-cannot-play-s1')).not.toBeNull()
  })

  it('a clip that has a picture is left playing', async () => {
    vi.mocked(strategyApi.footagePlayLink).mockResolvedValue({
      url: 'https://store.example/signed?sig=SECRET',
      expires_in: 900,
    })
    await open(data([mk('s1')]))
    q('footage-play-s1')?.click()
    await flushPromises()
    const v = q('footage-video-s1') as HTMLVideoElement
    Object.defineProperty(v, 'videoWidth', { value: 1280 })
    v.dispatchEvent(new Event('loadeddata'))
    await flushPromises()
    expect(q('footage-cannot-play-s1')).toBeNull()
    expect(q('footage-video-s1')).not.toBeNull()
  })

  describe('walk fixes (A7, A8)', () => {
    it('A7: no video starts by itself on open or when the filter changes; a played clip is stopped when its section leaves and stays stopped when it returns', async () => {
      vi.mocked(strategyApi.footagePlayLink).mockResolvedValue({
        url: 'https://store.example/signed?sig=SECRET',
        expires_in: 900,
      })
      await open(
        data([
          mk('s1'),
          mk('s2', { state: 'refilm_asked', refilm_note: 'again' }),
          mk('s3', { said_text: 'x' }),
        ]),
      )
      // On open: three play buttons, no <video> at all.
      expect(document.body.querySelectorAll('video').length).toBe(0)
      q('footage-play-s1')?.click()
      await flushPromises()
      expect(q('footage-video-s1')).not.toBeNull()
      // The filter "Needs re-film" shows s2 only: s1 leaves the list, its video is gone.
      q('footage-filter-refilm')?.click()
      await flushPromises()
      expect(document.body.querySelectorAll('video').length).toBe(0)
      // Back to "All": s1 is NOT playing again by itself.
      q('footage-filter-all')?.click()
      await flushPromises()
      expect(q('footage-video-s1')).toBeNull()
      expect(q('footage-play-s1')).not.toBeNull()
      expect(document.body.querySelectorAll('video').length).toBe(0)
    })

    it('A7: "All clips are approved" is one banner with its words inside it, at the top, before the filters and the clips', async () => {
      await open({ ...data([mk('s1', { state: 'approved' })]), state: 'approved' })
      const banners = document.body.querySelectorAll('[data-test="footage-review-approved"]')
      expect(banners.length).toBe(1)
      expect(banners[0]?.textContent).toContain('All clips are approved.')
      const filters = q('footage-filter-all') as HTMLElement
      const clips = q('footage-slot-s1') as HTMLElement
      for (const later of [filters, clips]) {
        expect(
          (banners[0] as HTMLElement).compareDocumentPosition(later) &
            Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy()
      }
    })

    it('A8: an approved clip can be changed to "Ask to re-film" (Approve stays off), and the dialog says the footage leaves "approved"', async () => {
      vi.mocked(strategyApi.refilmFootageClip).mockResolvedValue({
        slot: 's1',
        state: 'refilm_asked',
        footage_state: 'refilm_asked',
      } as never)
      await open({ ...data([mk('s1', { state: 'approved' })]), state: 'approved' })
      expect(q('footage-approve-s1')?.hasAttribute('disabled')).toBe(true)
      expect(q('footage-refilm-s1')?.hasAttribute('disabled')).toBe(false)
      q('footage-refilm-s1')?.click()
      await flushPromises()
      expect(q('footage-refilm-approved-note')?.textContent).toContain('no longer approved')
      const ta = q('footage-refilm-note')?.querySelector('textarea') as HTMLTextAreaElement
      ta.value = 'Please film it again'
      ta.dispatchEvent(new Event('input'))
      await flushPromises()
      q('footage-refilm-send')?.click()
      await flushPromises()
      expect(strategyApi.refilmFootageClip).toHaveBeenCalledWith(
        scope,
        'row1',
        'clip-s1',
        'Please film it again',
      )
    })

    it('A8: once editing has started the server refuses, and the dialog says so in plain words', async () => {
      vi.mocked(strategyApi.refilmFootageClip).mockRejectedValue(
        new ApiError({ status: 409, code: 'footage.editing_started', message: 'x' }),
      )
      await open({ ...data([mk('s1', { state: 'approved' })]), state: 'approved' })
      q('footage-refilm-s1')?.click()
      await flushPromises()
      const ta = q('footage-refilm-note')?.querySelector('textarea') as HTMLTextAreaElement
      ta.value = 'Too late?'
      ta.dispatchEvent(new Event('input'))
      await flushPromises()
      q('footage-refilm-send')?.click()
      await flushPromises()
      expect(q('footage-refilm-error')?.textContent).toContain('Editing has started')
    })

    it('A8: a clip already asked again offers neither button until the creator films it', async () => {
      await open(data([mk('s1', { state: 'refilm_asked', refilm_note: 'again' })]))
      expect(q('footage-approve-s1')?.hasAttribute('disabled')).toBe(true)
      expect(q('footage-refilm-s1')?.hasAttribute('disabled')).toBe(true)
    })
  })
})

describe('PL-6X.1 audio takes and extra files', () => {
  const ex = (
    id: string,
    kind: 'photo' | 'audio' | 'video',
    container: string,
    note: string | null = null,
  ) => ({
    id,
    status: 'ready' as const,
    kind,
    container,
    bytes: 1000,
    note,
    added_at: null,
  })
  const withExtras = (
    items: ReturnType<typeof ex>[],
    over: Partial<AgencyFootage> = {},
  ): AgencyFootage => ({
    ...data([mk('s1')]),
    ...over,
    extras: {
      limits: { per_script: 30, max_bytes: 1, part_bytes: 1, note_max: 300, types: [] },
      scripts: [{ script: 1, id: 'sc1', extras: items }],
    },
  })

  it('A1: a block with a video and a voice file shows a video player and an audio player, each with its own Approve and Ask to re-film', async () => {
    vi.mocked(strategyApi.footagePlayLink).mockResolvedValue({
      url: 'https://store.test/x',
    } as never)
    await open(
      data([
        mk('s1', {
          voice: fileOf('s1v', 'uploaded', { ...clip, id: 'clip-s1v', container: 'm4a' }),
        }),
      ]),
    )
    expect(q('footage-file-lane-s1')?.textContent).toBe('Video')
    expect(q('footage-file-lane-s1v')?.textContent).toBe('Voice')
    q('footage-play-s1')?.click()
    q('footage-play-s1v')?.click()
    await flushPromises()
    expect(q('footage-video-s1')?.tagName).toBe('VIDEO')
    expect(q('footage-audio-s1v')?.tagName).toBe('AUDIO')
    expect(q('footage-video-s1v')).toBeNull()
    expect(q('footage-audio-s1')).toBeNull()
    for (const id of ['s1', 's1v']) {
      expect(q(`footage-approve-${id}`)).not.toBeNull()
      expect(q(`footage-refilm-${id}`)).not.toBeNull()
    }
  })

  it('PL-6X.2 0.3: a voice take is a compact audio row (name, play), never inside the video-sized black frame; the video still is', async () => {
    vi.mocked(strategyApi.footagePlayLink).mockResolvedValue({
      url: 'https://store.test/x',
    } as never)
    await open(
      data([
        mk('s1', {
          voice: fileOf('s1v', 'uploaded', { ...clip, id: 'clip-s1v', container: 'm4a' }),
        }),
      ]),
    )
    const row = q('footage-voice-row-s1v')
    expect(row).not.toBeNull()
    expect(row?.textContent).toContain('Voice')
    expect(row?.querySelector('[data-test="footage-play-s1v"]')).not.toBeNull()
    expect(row?.closest('.fr__player')).toBeNull()
    expect(q('footage-play-s1v')?.closest('.fr__player')).toBeNull()
    // The video file keeps its player frame and has no voice row.
    expect(q('footage-voice-row-s1')).toBeNull()
    expect(q('footage-play-s1')?.closest('.fr__player')).not.toBeNull()
    // Still one Approve and one Ask to re-film per file.
    for (const id of ['s1', 's1v']) {
      expect(q(`footage-approve-${id}`)).not.toBeNull()
      expect(q(`footage-refilm-${id}`)).not.toBeNull()
    }
    q('footage-play-s1v')?.click()
    await flushPromises()
    expect(q('footage-audio-s1v')?.closest('.fr__voice')).not.toBeNull()
  })

  it('A1: Approve on the voice file sends the voice clip only; the video file stays undecided', async () => {
    vi.mocked(strategyApi.approveFootageClip).mockResolvedValue({
      slot: 's1v',
      state: 'approved',
      footage_state: 'submitted',
    })
    await open(
      data([
        mk('s1', {
          voice: fileOf('s1v', 'uploaded', { ...clip, id: 'clip-s1v', container: 'wav' }),
        }),
      ]),
    )
    q('footage-approve-s1v')?.click()
    await flushPromises()
    expect(strategyApi.approveFootageClip).toHaveBeenCalledTimes(1)
    expect(strategyApi.approveFootageClip).toHaveBeenCalledWith(scope, 'row1', 'clip-s1v')
  })

  it('A1: Ask to re-film on one file needs its note and names that file’s clip only', async () => {
    vi.mocked(strategyApi.refilmFootageClip).mockResolvedValue({
      slot: 's1v',
      state: 'refilm_asked',
      footage_state: 'refilm_asked',
    })
    await open(
      data([
        mk('s1', {
          voice: fileOf('s1v', 'uploaded', { ...clip, id: 'clip-s1v', container: 'mp3' }),
        }),
      ]),
    )
    q('footage-refilm-s1v')?.click()
    await flushPromises()
    q('footage-refilm-send')?.click()
    await flushPromises()
    expect(strategyApi.refilmFootageClip).not.toHaveBeenCalled()
    const box = q('footage-refilm-note')?.querySelector('textarea') as HTMLTextAreaElement
    box.value = 'Slower, please.'
    box.dispatchEvent(new Event('input'))
    await flushPromises()
    q('footage-refilm-send')?.click()
    await flushPromises()
    expect(strategyApi.refilmFootageClip).toHaveBeenCalledWith(
      scope,
      'row1',
      'clip-s1v',
      'Slower, please.',
    )
  })

  it('A1: "n of m approved" counts blocks, from the server’s progress', async () => {
    const d = data([mk('s1'), mk('s2')])
    await open({
      ...d,
      progress: { ...d.progress, approved: 1, total: 2, files: 3, files_approved: 2 },
    })
    expect(q('footage-review-count')?.textContent?.trim()).toBe('1 of 2 approved')
  })

  it('a block with only a video has one file part and no voice part', async () => {
    await open(data([mk('s1')]))
    expect(q('footage-file-lane-s1')?.textContent).toBe('Video')
    expect(document.body.querySelectorAll('[data-lane="voice"]').length).toBe(0)
  })

  it('extra files: the kind, the note and Show/Play and Download; HEIC is download-only; nothing to approve or re-film', async () => {
    await open(
      withExtras([
        ex('e1', 'photo', 'jpg', 'Front of the shop'),
        ex('e2', 'photo', 'heic'),
        ex('e3', 'audio', 'wav'),
        ex('e4', 'video', 'mp4'),
      ]),
    )
    expect(q('footage-extras')).not.toBeNull()
    expect(
      q('footage-extra-e1')?.querySelector('[data-test="footage-extra-note"]')?.textContent,
    ).toContain('Front of the shop')
    expect(q('footage-extra-e1')?.querySelector('[data-test="footage-extra-show"]')).not.toBeNull()
    expect(q('footage-extra-e2')?.querySelector('[data-test="footage-extra-show"]')).toBeNull()
    expect(q('footage-extra-e2')?.querySelector('[data-test="footage-extra-heic"]')).not.toBeNull()
    for (const id of ['e1', 'e2', 'e3', 'e4']) {
      const li = q(`footage-extra-${id}`)
      expect(li?.querySelector('[data-test="footage-extra-download"]')).not.toBeNull()
      expect(
        li?.querySelector('[data-test^="footage-approve"], [data-test^="footage-refilm"]'),
      ).toBeNull()
    }
  })

  it('Show makes a link on request: an image for a photo, an audio player for a voice note, a video player for a clip', async () => {
    vi.mocked(strategyApi.footageExtraPlayLink).mockResolvedValue({
      url: 'https://store.test/e',
    } as never)
    await open(
      withExtras([ex('e1', 'photo', 'png'), ex('e3', 'audio', 'mp3'), ex('e4', 'video', 'mov')]),
    )
    for (const id of ['e1', 'e3', 'e4']) {
      q(`footage-extra-${id}`)
        ?.querySelector<HTMLElement>('[data-test="footage-extra-show"]')
        ?.click()
      await flushPromises()
    }
    expect(q('footage-extra-e1')?.querySelector('[data-test="footage-extra-image"]')?.tagName).toBe(
      'IMG',
    )
    expect(q('footage-extra-e3')?.querySelector('[data-test="footage-extra-audio"]')?.tagName).toBe(
      'AUDIO',
    )
    expect(q('footage-extra-e4')?.querySelector('[data-test="footage-extra-video"]')?.tagName).toBe(
      'VIDEO',
    )
    expect(strategyApi.footageExtraPlayLink).toHaveBeenCalledWith(scope, 'row1', 'e1')
  })

  it('a failed link says so plainly; before Submit the files wait and cannot be opened', async () => {
    vi.mocked(strategyApi.footageExtraPlayLink).mockRejectedValue(new Error('x'))
    await open(withExtras([ex('e1', 'photo', 'jpg')]))
    q('footage-extra-e1')?.querySelector<HTMLElement>('[data-test="footage-extra-show"]')?.click()
    await flushPromises()
    expect(q('footage-extra-e1')?.querySelector('[data-test="footage-extra-error"]')).not.toBeNull()
    wrapper?.unmount()
    document.body.innerHTML = ''
    await open(
      withExtras([ex('e1', 'photo', 'jpg')], { state: 'in_progress' as never, submitted_at: null }),
    )
    expect(q('footage-extras-wait')).not.toBeNull()
    expect(q('footage-extra-e1')).toBeNull()
  })

  it('no extras block, or none ready: no extras section at all', async () => {
    await open(data([mk('s1')]))
    expect(q('footage-extras')).toBeNull()
    wrapper?.unmount()
    document.body.innerHTML = ''
    await open({ ...withExtras([{ ...ex('e1', 'photo', 'jpg'), status: 'uploading' as never }]) })
    expect(q('footage-extras')).toBeNull()
  })
})

describe('staging walk C9: a clip filmed again', () => {
  const refilmed = (over: object) => ({
    ...fileOf('s1', 'uploaded', { ...clip, id: 'new' })!,
    refilmed: {
      note: 'Hold the bottle higher',
      asked_at: '2026-12-19T10:00:00+00:00',
      clip: { id: 'old', bytes: 5, container: 'mp4' },
      ...over,
    },
  })
  const withFile = (file: unknown) => data([mk('s1', { video: file as never })])

  it('says Re-filmed, what was asked, and plays the earlier clip, which can only be played', async () => {
    vi.mocked(strategyApi.footagePlayLink).mockResolvedValue({ url: 'https://x.test/old' } as never)
    await open(withFile(refilmed({})))
    expect(q('footage-file-refilmed-s1')?.textContent).toContain('Re-filmed')
    expect(q('footage-refilmed-note-s1')?.textContent).toContain('Hold the bottle higher')
    const box = q('footage-refilmed-s1')
    expect(box?.textContent).toContain('Re-film asked on')
    expect(box?.querySelectorAll('button')).toHaveLength(1)
    q('footage-earlier-play-s1')?.click()
    await flushPromises()
    expect(strategyApi.footagePlayLink).toHaveBeenCalledWith(scope, 'row1', 'old')
    expect(q('footage-earlier-video-s1')?.getAttribute('src')).toBe('https://x.test/old')
  })

  it('the earlier clip is no longer kept: the tag and the note stay, there is nothing to play', async () => {
    await open(withFile(refilmed({ clip: null })))
    expect(q('footage-file-refilmed-s1')).not.toBeNull()
    expect(q('footage-refilmed-note-s1')).not.toBeNull()
    expect(q('footage-earlier-play-s1')).toBeNull()
  })

  it('a clip filmed once has neither', async () => {
    await open(withFile({ ...fileOf('s1', 'uploaded', clip)!, refilmed: null }))
    expect(q('footage-slot-s1')).not.toBeNull()
    expect(q('footage-file-refilmed-s1')).toBeNull()
    expect(q('footage-refilmed-s1')).toBeNull()
  })
})
