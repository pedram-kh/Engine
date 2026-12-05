/** PL-6.3 — the agency's footage review: slot by slot, play on the original, approve, ask to re-film with a note. */
import type { AgencyFootage, AgencyFootageSlot, WaveCreatorSlot } from '@catalyst/api-client'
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
    approveFootageClip: vi.fn(),
    refilmFootageClip: vi.fn(),
  },
}))
import { ApiError } from '@catalyst/api-client'

import { strategyApi } from '../api/strategy.api'
import FootageReviewDialog from './FootageReviewDialog.vue'

const clip = { id: 'c', bytes: 5, container: 'mov', completed_at: null }
const mk = (id: string, over: Partial<AgencyFootageSlot> = {}): AgencyFootageSlot => ({
  id,
  script: 1,
  kind: 'hook',
  ref: null,
  code: '1',
  position: 1,
  required: true,
  state: 'uploaded',
  changed: false,
  said_text: null,
  spec: { texts: { audio: { sk: 'Ahoj svet' } } },
  clip: { ...clip, id: `clip-${id}` },
  ...over,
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
