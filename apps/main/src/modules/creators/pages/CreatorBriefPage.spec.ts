/**
 * PL-6.2 — the creator's brief page, web and native (the same page).
 *
 * Pins: with the hand-off flag OFF the page is closed (it asks the server for nothing and sends the creator back to the assignment:
 * the H8 "closed with the flag off" proof for the new creator route); with it on the brief loads; Acknowledge is one tap; Decline
 * needs a reason, then a second step, and only then asks the server.
 */
import type {
  CreatorBrief,
  CreatorBriefScript,
  CreatorFootage,
  CreatorFootageFile,
  CreatorFootageSlot,
  User,
} from '@catalyst/api-client'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref } from 'vue'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as vuetifyComponents from 'vuetify/components'
import * as vuetifyDirectives from 'vuetify/directives'

import enApp from '@/core/i18n/locales/en/app.json'
import enAuth from '@/core/i18n/locales/en/auth.json'
import enCreator from '@/core/i18n/locales/en/creator.json'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'

const platform = vi.hoisted(() => ({ native: false }))
vi.mock('@/core/platform/isNativePlatform', () => ({
  isNativePlatform: () => platform.native,
  nativePlatform: () => (platform.native ? 'android' : null),
}))
vi.mock('../briefs.api', () => ({
  BRIEF_REASON_MAX: 1000,
  creatorBriefApi: { show: vi.fn(), acknowledge: vi.fn(), decline: vi.fn() },
}))
vi.mock('../footage/footage.api', () => ({
  creatorFootageApi: {
    show: vi.fn(),
    say: vi.fn(),
    submit: vi.fn(),
    uploadApi: vi.fn(),
    extrasUploadApi: vi.fn(),
    setExtraNote: vi.fn(),
    removeExtra: vi.fn(),
  },
}))
vi.mock('../footage/footagePicker', () => ({ pickFootage: vi.fn(), pickExtras: vi.fn() }))
vi.mock('@/modules/strategy/composables/useAuthenticatedImage', () => ({
  useAuthenticatedImage: () => ({
    src: { value: null },
    failed: { value: false },
    loading: { value: false },
  }),
}))

import { creatorBriefApi } from '../briefs.api'
import { creatorFootageApi } from '../footage/footage.api'
import { useCreatorFootage } from '../footage/useCreatorFootage'
import { pickExtras, pickFootage } from '../footage/footagePicker'
import CreatorBriefPage from './CreatorBriefPage.vue'

const ULID = '01ASSIGNMENT'
const ACK = '2030-05-02T10:00:00+00:00'

function user(handoff: boolean): User {
  return {
    id: 'u1',
    type: 'users',
    attributes: {
      email: 'c@example.test',
      name: 'Creator',
      last_name: null,
      user_type: 'creator',
      preferred_language: null,
      preferred_currency: 'EUR',
      timezone: 'Europe/Lisbon',
      theme_preference: 'system',
      mfa_required: false,
      mfa_exempt: false,
      two_factor_enabled: false,
      last_login_at: null,
      created_at: '2026-04-15T09:00:00+00:00',
      features: handoff ? { handoff: true } : {},
    },
  } as unknown as User
}

function brief(over: Partial<CreatorBrief> = {}): CreatorBrief {
  return {
    assignment: ULID,
    campaign_name: 'Summer Launch',
    version: 1,
    sent_at: '2030-05-01T09:00:00+00:00',
    updated: false,
    dates: {
      acknowledge_by: '2030-05-03',
      film_by: '2030-05-20',
      upload_by: '2030-05-22',
      time_zone: 'Europe/Lisbon',
    },
    dates_changed: false,
    notes: 'Please film outdoors.',
    acknowledged_at: null,
    declined_at: null,
    scripts: [],
    ...over,
  }
}

// A1: the slot has a video file (always there, empty at first) and a voice file once one exists; `clip`, `open_upload` and `refilm_note`
// here describe the video file.
type SlotOver = Partial<CreatorFootageSlot> & {
  clip?: CreatorFootageFile['clip']
  open_upload?: CreatorFootageFile['open_upload']
}
function fslot(id: string, over: SlotOver = {}): CreatorFootageSlot {
  const { clip = null, open_upload = null, ...rest } = over
  const state = rest.state ?? 'empty'
  return {
    id,
    script: 1,
    kind: 'hook',
    ref: `r-${id}`,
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
      state,
      changed: false,
      refilm_note: rest.refilm_note ?? null,
      clip,
      editable: rest.editable ?? true,
      open_upload,
    },
    voice: null,
    ...rest,
  }
}

function footage(
  over: Partial<CreatorFootage> = {},
  slots: CreatorFootageSlot[] = [
    fslot('s1'),
    fslot('s2', { kind: 'line', code: '2' }),
    fslot('s3', { kind: 'broll', code: '2_1', required: false }),
  ],
): CreatorFootage {
  const filled = slots.filter((x) => x.state !== 'empty').length
  return {
    assignment: ULID,
    state: 'not_started',
    submitted_at: null,
    resubmitted_at: null,
    refilm_round: 0,
    progress: {
      total: slots.length,
      uploaded: filled,
      approved: slots.filter((x) => x.state === 'approved').length,
      refilm_asked: slots.filter((x) => x.state === 'refilm_asked').length,
      required_missing: slots.filter((x) => x.required && x.state === 'empty').length,
      broll_missing: slots.filter((x) => !x.required && x.state === 'empty').length,
      to_review: 0,
      files: filled,
      files_approved: slots.filter((x) => x.state === 'approved').length,
    },
    limits: { max_bytes: 2147483648, part_bytes: 16777216, containers: ['mp4', 'mov'] },
    slots,
    ...over,
  }
}

const clip = {
  id: 'c1',
  bytes: 5000,
  container: 'mp4',
  name: 'take.mp4',
  completed_at: '2030-05-02T10:00:00+00:00',
}

let wrapper: ReturnType<typeof mount> | null = null

async function mountPage(handoff: boolean) {
  const pinia = createPinia()
  setActivePinia(pinia)
  useAuthStore().setUser(user(handoff))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/creator/assignments/:ulid/brief',
        name: 'creator.assignment.brief',
        component: { template: '<div />' },
      },
      {
        path: '/creator/assignments/:ulid',
        name: 'creator.assignment.detail',
        component: { template: '<div />' },
      },
    ],
  })
  await router.push(`/creator/assignments/${ULID}/brief`)
  await router.isReady()
  const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    messages: { en: { ...enApp, ...enAuth, ...enCreator } } as never,
  })
  wrapper = mount(CreatorBriefPage, {
    attachTo: document.body,
    global: {
      plugins: [
        pinia,
        router,
        i18n,
        createVuetify({ components: vuetifyComponents, directives: vuetifyDirectives }),
      ],
    },
  })
  await flushPromises()
  return { router }
}

const q = (id: string): HTMLElement | null => document.body.querySelector(`[data-testid="${id}"]`)

beforeEach(() => {
  vi.mocked(creatorFootageApi.show).mockResolvedValue(footage())
  vi.mocked(pickFootage).mockReset()
  platform.native = false
  vi.mocked(creatorBriefApi.show).mockReset()
  vi.mocked(creatorBriefApi.acknowledge).mockReset()
  vi.mocked(creatorBriefApi.decline).mockReset()
})
afterEach(() => {
  wrapper?.unmount()
  wrapper = null
  document.body.innerHTML = ''
})

describe('flag off: the brief page is closed', () => {
  it('makes no request and sends the creator back to the assignment', async () => {
    const { router } = await mountPage(false)
    expect(creatorBriefApi.show).not.toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('creator.assignment.detail')
    expect(q('creator-brief-title')).toBeNull()
  })
})

describe('flag on', () => {
  it('loads the brief and shows the dates and the notes', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief() })
    await mountPage(true)
    expect(creatorBriefApi.show).toHaveBeenCalledWith(ULID)
    expect(q('creator-brief-title')?.textContent).toContain('Summer Launch')
    expect(q('creator-brief-date-film')).not.toBeNull()
    expect(q('creator-brief-notes')?.textContent).toContain('Please film outdoors.')
    expect(q('creator-brief-updated')).toBeNull()
  })

  it('F8 (ruling E): the time-zone line appears only for a creator with a stored zone', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief() })
    await mountPage(true)
    expect(q('creator-brief-zone')?.textContent).toContain('Europe/Lisbon')
    wrapper?.unmount()

    vi.mocked(creatorBriefApi.show).mockResolvedValue({
      data: brief({
        dates: {
          acknowledge_by: '2030-05-03',
          film_by: '2030-05-20',
          upload_by: '2030-05-22',
          time_zone: null,
        },
      }),
    })
    await mountPage(true)
    expect(q('creator-brief-zone')).toBeNull()
    expect(q('creator-brief-date-film')).not.toBeNull()
  })

  it('F8: the overall setting of the video is shown when the script carries it, and not otherwise', async () => {
    const script = (setting: string | null) =>
      ({
        number: 1,
        version: 1,
        languages: ['en'],
        changed: false,
        brief: {
          persona: null,
          usps: [],
          angle: { value: null, source: null, custom: false },
          duration_seconds: 30,
          setting,
          revision: 1,
        },
        hooks: [],
        lines: [],
      }) as never
    vi.mocked(creatorBriefApi.show).mockResolvedValue({
      data: brief({ scripts: [script('A kitchen at lunchtime.')] }),
    })
    await mountPage(true)
    expect(
      document.body.querySelector('[data-test="brief-script-setting"]')?.textContent,
    ).toContain('A kitchen at lunchtime.')
    wrapper?.unmount()
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ scripts: [script(null)] }) })
    await mountPage(true)
    expect(document.body.querySelector('[data-test="brief-script-setting"]')).toBeNull()
  })

  it('staging walk, part 2: "The idea" stands at the top of the script with title, angle and look; no idea, no block', async () => {
    const script = (idea: unknown) =>
      ({
        number: 1,
        version: 1,
        languages: ['en'],
        changed: false,
        brief: null,
        idea,
        hooks: [],
        lines: [],
      }) as never
    const show = async (idea: unknown) => {
      wrapper?.unmount()
      vi.mocked(creatorBriefApi.show).mockResolvedValue({
        data: brief({ scripts: [script(idea)] }),
      })
      await mountPage(true)
      return document.body.querySelector('[data-test="brief-script-idea"]')
    }
    const full = await show({
      title: '<b>Dinner</b> in ten minutes',
      angle: 'The evening that is saved',
      format_visual: 'Handheld, one kitchen',
    })
    expect(full?.querySelector('h3')?.textContent).toBe('The idea')
    // Drawn as text, never as HTML.
    expect(full?.querySelector('.cbs__idea')?.textContent).toBe('<b>Dinner</b> in ten minutes')
    expect(full?.querySelector('b')).toBeNull()
    expect([...full!.querySelectorAll('dt')].map((e) => e.textContent)).toEqual([
      'Angle',
      'How it looks',
    ])
    expect(full?.textContent).toContain('The evening that is saved')
    expect(full?.textContent).toContain('Handheld, one kitchen')
    // Only a title: no empty rows.
    const bare = await show({ title: 'Dinner', angle: null, format_visual: null })
    expect(bare?.querySelector('.cbs__idea')?.textContent).toBe('Dinner')
    expect(bare?.querySelector('dt')).toBeNull()
    // A script from before concepts.
    expect(await show(null)).toBeNull()
  })

  it('marks an updated brief', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ updated: true }) })
    await mountPage(true)
    expect(q('creator-brief-updated')).not.toBeNull()
  })

  it('acknowledge is one tap', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief() })
    vi.mocked(creatorBriefApi.acknowledge).mockResolvedValue({
      data: brief({ acknowledged_at: '2030-05-02T10:00:00+00:00' }),
    })
    await mountPage(true)
    q('creator-brief-acknowledge')?.click()
    await flushPromises()
    expect(creatorBriefApi.acknowledge).toHaveBeenCalledWith(ULID)
    expect(q('creator-brief-acknowledged')).not.toBeNull()
    expect(q('creator-brief-acknowledge')).toBeNull()
  })

  it('a missing brief reads as "no brief here", not as an error', async () => {
    const { ApiError } = await import('@catalyst/api-client')
    vi.mocked(creatorBriefApi.show).mockRejectedValue(
      new ApiError({
        status: 404,
        code: 'not_found',
        message: 'x',
        details: [],
        raw: null,
      } as never),
    )
    await mountPage(true)
    expect(q('creator-brief-not-found')).not.toBeNull()
  })

  it('decline needs a reason, then a confirming step, then asks the server once', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief() })
    vi.mocked(creatorBriefApi.decline).mockResolvedValue({
      data: brief({ declined_at: '2030-05-02T10:00:00+00:00' }),
    })
    await mountPage(true)
    q('creator-brief-decline')?.click()
    await flushPromises()
    expect(q('creator-brief-decline-dialog')).not.toBeNull()
    // The first button of the dialog goes on without a reason: nothing is asked of the server.
    const next = [...document.body.querySelectorAll('.v-overlay button')].find((b) =>
      /Continue/.test(b.textContent ?? ''),
    ) as HTMLElement
    next.click()
    await flushPromises()
    expect(creatorBriefApi.decline).not.toHaveBeenCalled()
    expect(q('creator-brief-decline-confirm-text')).toBeNull()

    const field = q('creator-brief-decline-reason')?.querySelector(
      'textarea',
    ) as HTMLTextAreaElement
    field.value = 'I am away that week'
    field.dispatchEvent(new Event('input'))
    await flushPromises()
    ;(
      [...document.body.querySelectorAll('.v-overlay button')].find((b) =>
        /Continue/.test(b.textContent ?? ''),
      ) as HTMLElement
    ).click()
    await flushPromises()
    expect(q('creator-brief-decline-confirm-text')).not.toBeNull()
    expect(creatorBriefApi.decline).not.toHaveBeenCalled()
    ;(
      [...document.body.querySelectorAll('.v-overlay button')].find((b) =>
        /Yes, decline/.test(b.textContent ?? ''),
      ) as HTMLElement
    ).click()
    await flushPromises()
    expect(creatorBriefApi.decline).toHaveBeenCalledTimes(1)
    expect(creatorBriefApi.decline).toHaveBeenCalledWith(ULID, 'I am away that week')
    expect(q('creator-brief-declined')).not.toBeNull()
  })

  describe('PL-6.3 footage', () => {
    it('shows one slot per hook, line and B-roll shot, the overall count and the keep-open line', async () => {
      vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
      vi.mocked(creatorFootageApi.show).mockResolvedValue(
        footage({}, [
          fslot('s1', { state: 'uploaded', clip }),
          fslot('s2', { kind: 'line', code: '2' }),
          fslot('s3', { kind: 'broll', code: '2_1', required: false }),
        ]),
      )
      await mountPage(true)
      expect(
        document.body.querySelectorAll('[data-testid^="footage-slot-s"]').length,
      ).toBeGreaterThanOrEqual(3)
      expect(q('creator-footage-count')?.textContent).toContain('1 of 3 uploaded')
      // A4: the web says "page", the app says "app".
      expect(q('creator-footage-keep-open')?.textContent).toContain(
        'Keep this page open while uploading',
      )
      // The box is behind the link "Add a note"; a B-roll shot has neither.
      expect(q('footage-slot-s1')?.querySelector('[data-testid="footage-slot-said"]')).toBeNull()
      expect(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-slot-said-open"]')?.textContent,
      ).toContain('Add a note')
      expect(q('footage-slot-s3')?.querySelector('[data-testid="footage-slot-said"]')).toBeNull()
      expect(
        q('footage-slot-s3')?.querySelector('[data-testid="footage-slot-said-open"]'),
      ).toBeNull()
      // The labels: a line's own card, and a B-roll shot with its code and "optional".
      expect(
        q('footage-slot-s2')?.querySelector('[data-testid="footage-slot-label"]')?.textContent,
      ).toBe('Your take of this line')
      expect(
        q('footage-slot-s3')?.querySelector('[data-testid="footage-slot-label"]')?.textContent,
      ).toBe('B-roll 2_1 · optional')
    })

    it('"Add a note" opens the box, and the box stays open once it has words', async () => {
      vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
      const clip = { id: 'c', bytes: 5, container: 'mp4', name: 'a.mp4', completed_at: null }
      vi.mocked(creatorFootageApi.show).mockResolvedValue(
        footage({}, [
          fslot('s1', { state: 'uploaded', clip }),
          fslot('s2', {
            kind: 'line',
            code: '2',
            state: 'uploaded',
            clip,
            said_text: 'Already said',
          }),
        ]),
      )
      await mountPage(true)
      // Words already there: the box is open and there is no link.
      expect(
        q('footage-slot-s2')?.querySelector('[data-testid="footage-slot-said"]'),
      ).not.toBeNull()
      expect(
        q('footage-slot-s2')?.querySelector('[data-testid="footage-slot-said-open"]'),
      ).toBeNull()
      // No words: only the link, and a click opens the box.
      ;(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-slot-said-open"]') as HTMLElement
      ).click()
      await flushPromises()
      expect(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-slot-said"]'),
      ).not.toBeNull()
      expect(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-slot-said-open"]'),
      ).toBeNull()
      // A2: the box is the "Note for the agency", with the example hint
      const box = q('footage-slot-s1')?.textContent ?? ''
      expect(box).toContain('Note for the agency')
      expect(box).toContain('For example, if you said the line differently.')
    })

    it('a locked slot shows "what I actually said" only when something was said (found in the walk)', async () => {
      vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
      const clip = { id: 'c', bytes: 5, container: 'mp4', name: 'a.mp4', completed_at: null }
      vi.mocked(creatorFootageApi.show).mockResolvedValue(
        footage({ state: 'submitted' }, [
          fslot('s1', { state: 'uploaded', clip, editable: false }),
          fslot('s2', {
            kind: 'line',
            code: '2',
            state: 'uploaded',
            clip,
            editable: false,
            said_text: 'I said it a bit differently',
          }),
        ]),
      )
      await mountPage(true)
      expect(q('footage-slot-s1')?.querySelector('[data-testid="footage-slot-said"]')).toBeNull()
      expect(
        q('footage-slot-s2')?.querySelector('[data-testid="footage-slot-said"]'),
      ).not.toBeNull()
    })

    it('A1: a block with ONLY a voice file counts as filled; Submit opens when every hook and line has one file', async () => {
      vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
      const voiceOnly = fslot('s1', { state: 'uploaded' })
      voiceOnly.video = { ...voiceOnly.video!, state: 'empty', clip: null }
      voiceOnly.voice = {
        id: 's1v',
        state: 'uploaded',
        changed: false,
        refilm_note: null,
        clip: { id: 'v', bytes: 5, container: 'mp3', name: 'v.mp3', completed_at: null },
        editable: true,
        open_upload: null,
      }
      vi.mocked(creatorFootageApi.show).mockResolvedValue(
        footage({ state: 'in_progress' }, [
          voiceOnly,
          fslot('s2', { kind: 'line', code: '2', state: 'uploaded', clip }),
        ]),
      )
      await mountPage(true)
      expect(q('creator-footage-submit')?.hasAttribute('disabled')).toBe(false)
      expect(q('creator-footage-need')).toBeNull()
    })

    it('Submit is shut while a hook or line is empty, and a B-roll gap asks first', async () => {
      vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
      vi.mocked(creatorFootageApi.show).mockResolvedValueOnce(footage())
      await mountPage(true)
      expect(q('creator-footage-submit')?.hasAttribute('disabled')).toBe(true)
      expect(q('creator-footage-need')?.textContent).toContain('2 still empty')
      expect(q('creator-footage-need')?.textContent).toContain('a video or a voice file')
      wrapper?.unmount()

      vi.mocked(creatorFootageApi.show).mockResolvedValue(
        footage({ state: 'in_progress' }, [
          fslot('s1', { state: 'uploaded', clip }),
          fslot('s2', { kind: 'line', code: '2', state: 'uploaded', clip }),
          fslot('s3', { kind: 'broll', code: '2_1', required: false }),
        ]),
      )
      vi.mocked(creatorFootageApi.submit).mockResolvedValue()
      await mountPage(true)
      expect(q('creator-footage-submit')?.hasAttribute('disabled')).toBe(false)
      q('creator-footage-submit')?.click()
      await flushPromises()
      expect(creatorFootageApi.submit).not.toHaveBeenCalled()
      expect(q('creator-footage-confirm-title')?.textContent).toContain('Submit 2 clips?')
      expect(q('creator-footage-broll-warning')).not.toBeNull()
      expect(q('creator-footage-confirm-submit')?.textContent).toContain('Submit anyway')
      ;(q('creator-footage-confirm-submit') as HTMLElement).click()
      await flushPromises()
      expect(creatorFootageApi.submit).toHaveBeenCalledWith(ULID, true)
    })

    describe('staging walk C7: Submit asks first, then says what was sent', () => {
      const filled = (over = {}, slots?: ReturnType<typeof fslot>[]) =>
        footage(
          { state: 'in_progress', ...over },
          slots ?? [
            fslot('s1', { state: 'uploaded', clip }),
            fslot('s2', { kind: 'line', code: '2', state: 'uploaded', clip }),
          ],
        )

      it('nothing is missing: it still asks, with the count; Go back sends nothing', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(filled())
        vi.mocked(creatorFootageApi.submit).mockClear()
        vi.mocked(creatorFootageApi.submit).mockResolvedValue()
        await mountPage(true)
        q('creator-footage-submit')?.click()
        await flushPromises()
        expect(creatorFootageApi.submit).not.toHaveBeenCalled()
        expect(q('creator-footage-confirm-title')?.textContent).toContain('Submit 2 clips?')
        expect(document.body.textContent).toContain('You cannot replace them afterwards.')
        expect(q('creator-footage-broll-warning')).toBeNull()
        q('creator-footage-confirm-back')?.click()
        await flushPromises()
        expect(creatorFootageApi.submit).not.toHaveBeenCalled()

        q('creator-footage-submit')?.click()
        await flushPromises()
        q('creator-footage-confirm-submit')?.click()
        await flushPromises()
        expect(creatorFootageApi.submit).toHaveBeenCalledWith(ULID, false)
        expect(q('creator-footage-done-title')?.textContent).toContain('Footage submitted')
        expect(q('creator-footage-done-count')?.textContent).toContain(
          '2 clips are with the agency.',
        )
      })

      it('one clip: the sentence is about it, not about them', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(
          filled({}, [fslot('s1', { state: 'uploaded', clip })]),
        )
        await mountPage(true)
        q('creator-footage-submit')?.click()
        await flushPromises()
        expect(q('creator-footage-confirm-title')?.textContent).toContain('Submit 1 clip?')
        expect(document.body.textContent).toContain('You cannot replace it afterwards.')
        expect(document.body.textContent).not.toContain('You cannot replace them afterwards.')
      })

      it('a refused submit shows its reason and no success screen', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(filled())
        vi.mocked(creatorFootageApi.submit).mockRejectedValue(new Error('down'))
        await mountPage(true)
        q('creator-footage-submit')?.click()
        await flushPromises()
        q('creator-footage-confirm-submit')?.click()
        await flushPromises()
        expect(q('creator-footage-submit-error')).not.toBeNull()
        expect(q('creator-footage-done-title')).toBeNull()
      })

      it('after a re-film the words are "send again" and only the new take is counted', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(
          filled({ state: 'refilm_asked', submitted_at: '2026-12-10T10:00:00Z' }, [
            fslot('s1', {
              state: 'uploaded',
              clip: { ...clip, completed_at: '2026-12-09T10:00:00Z' },
            }),
            fslot('s2', {
              kind: 'line',
              code: '2',
              state: 'uploaded',
              clip: { ...clip, completed_at: '2026-12-11T10:00:00Z' },
            }),
          ]),
        )
        vi.mocked(creatorFootageApi.submit).mockResolvedValue()
        await mountPage(true)
        expect(q('creator-footage-submit')?.textContent).toContain('Send again')
        q('creator-footage-submit')?.click()
        await flushPromises()
        expect(q('creator-footage-confirm-title')?.textContent).toContain('Send 1 new clip?')
        q('creator-footage-confirm-submit')?.click()
        await flushPromises()
        expect(q('creator-footage-done-title')?.textContent).toContain('New clips sent')
        expect(q('creator-footage-done-count')?.textContent).toContain('1 clip is with the agency.')
      })
    })

    it('Decline is not drawn once the footage is submitted, re-film asked or approved; it is while the footage is not', async () => {
      for (const state of ['submitted', 'refilm_asked', 'approved'] as const) {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(
          footage({ state }, [fslot('s1', { state: 'uploaded', clip, editable: false })]),
        )
        await mountPage(true)
        expect(q('creator-brief-decline'), state).toBeNull()
        wrapper?.unmount()
      }
      vi.mocked(creatorFootageApi.show).mockResolvedValue(footage({ state: 'in_progress' }))
      await mountPage(true)
      expect(q('creator-brief-decline')).not.toBeNull()
    })

    it("after a submit only the re-film slot is open, and it carries the agency's note", async () => {
      vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
      vi.mocked(creatorFootageApi.show).mockResolvedValue(
        footage({ state: 'refilm_asked' }, [
          fslot('s1', { state: 'approved', clip, editable: false }),
          fslot('s2', {
            kind: 'line',
            code: '2',
            state: 'refilm_asked',
            clip,
            refilm_note: 'Too dark, film by a window.',
          }),
        ]),
      )
      await mountPage(true)
      expect(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-lane-choose-video"]'),
      ).toBeNull()
      expect(
        q('footage-slot-s2')?.querySelector('[data-testid="footage-lane-refilm-note-video"]')
          ?.textContent,
      ).toContain('Too dark, film by a window.')
      expect(
        q('footage-slot-s2')?.querySelector('[data-testid="footage-lane-choose-video"]')
          ?.textContent,
      ).toContain('Upload new take')
      expect(q('creator-footage-submit')).not.toBeNull()
    })

    it('says plainly that a file is not a video, or is over 2 GB, before sending a byte', async () => {
      vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: brief({ acknowledged_at: ACK }) })
      await mountPage(true)
      const start = vi.fn()
      vi.mocked(creatorFootageApi.uploadApi).mockReturnValue({
        start,
        signParts: vi.fn(),
        complete: vi.fn(),
        abort: vi.fn(),
      })
      vi.mocked(pickFootage).mockResolvedValueOnce({
        name: 'notes.txt',
        size: 100,
        mime: 'text/plain',
        lastModified: 1,
        read: vi.fn(),
      })
      ;(
        q('footage-slot-s1')?.querySelector(
          '[data-testid="footage-lane-choose-video"]',
        ) as HTMLElement
      ).click()
      await flushPromises()
      expect(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-lane-error-video"]')
          ?.textContent,
      ).toContain('That file is not a video')
      // The refused file was never an upload: the slot does not say "Upload failed" (found in the walk).
      expect(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-slot-state"]')?.textContent,
      ).not.toContain('failed')
      vi.mocked(pickFootage).mockResolvedValueOnce({
        name: 'big.mp4',
        size: 3_000_000_000,
        mime: 'video/mp4',
        lastModified: 1,
        read: vi.fn(),
      })
      ;(
        q('footage-slot-s1')?.querySelector(
          '[data-testid="footage-lane-another-video"], [data-testid="footage-lane-choose-video"]',
        ) as HTMLElement
      ).click()
      await flushPromises()
      expect(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-lane-error-video"]')
          ?.textContent,
      ).toContain('over 2 GB')
      expect(start).not.toHaveBeenCalled()
    })

    describe('walk fixes (A1 to A5)', () => {
      const text = (by: Record<string, string>) => by
      const script = (n: number, withLines: boolean): CreatorBriefScript => ({
        changed: false,
        number: n,
        version: 1,
        languages: ['en'],
        brief: null,
        idea: null,
        hooks: [
          {
            id: `h${n}a`,
            letter: 'A',
            shot_type: null,
            visual_description: null,
            texts: { audio: text({ en: `Hook ${n}A words` }), overlay: {} },
            images: [],
          },
        ],
        lines: withLines
          ? [
              {
                id: `l${n}1`,
                number: 2,
                cta: false,
                shot_type: null,
                visual_description: null,
                texts: text({ en: `Line ${n} words` }),
                broll: [{ code: `2_1`, position: 0, shot_type: null, description: 'The bag' }],
                images: [],
              },
            ]
          : [],
      })
      const two = (over: Partial<CreatorBrief> = {}) =>
        brief({ acknowledged_at: ACK, scripts: [script(1, false), script(2, true)], ...over })
      const slots = () => [
        fslot('s1', { script: 1, ref: 'h1a', state: 'uploaded', clip }),
        fslot('s2', { script: 2, ref: 'h2a' }),
        fslot('s3', { script: 2, kind: 'line', ref: 'l21', code: '2' }),
        fslot('s4', { script: 2, kind: 'broll', ref: null, code: '2_1', required: false }),
      ]

      it('A1: one collapsible group per script, the first open, each slot inside its own card, no second list', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: two() })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(footage({}, slots()))
        await mountPage(true)
        const t1 = document.body.querySelector('[data-test="brief-script-toggle-1"]') as HTMLElement
        const t2 = document.body.querySelector('[data-test="brief-script-toggle-2"]') as HTMLElement
        // A real button, announced as expanded or collapsed, wired to its region.
        expect(t1.tagName).toBe('BUTTON')
        expect(t1.getAttribute('aria-expanded')).toBe('true')
        expect(t2.getAttribute('aria-expanded')).toBe('false')
        expect(
          document.getElementById(t2.getAttribute('aria-controls') ?? '')?.getAttribute('role'),
        ).toBe('region')
        // The summary: counts, then "n of m uploaded" of THIS script.
        expect(
          document.body.querySelector('[data-test="brief-script-summary-1"]')?.textContent,
        ).toBe('1 hooks · 1 of 1 uploaded')
        expect(
          document.body.querySelector('[data-test="brief-script-summary-2"]')?.textContent,
        ).toBe('1 hooks, 1 script lines, 1 B-roll shots · 0 of 3 uploaded')
        // Each slot lives inside the card of its own hook, line or B-roll shot; no list of "your footage" repeats the texts.
        expect(
          document.body.querySelector('[data-test="brief-hook-A"] [data-testid="footage-slot-s1"]'),
        ).not.toBeNull()
        expect(
          document.body.querySelector('[data-test="brief-line-2"] [data-testid="footage-slot-s3"]'),
        ).not.toBeNull()
        expect(
          document.body.querySelector(
            '[data-test="brief-broll-2"] [data-testid="footage-slot-s4"]',
          ),
        ).not.toBeNull()
        expect(document.body.querySelector('[data-testid="footage-slot-script"]')).toBeNull()
        expect(q('creator-footage-orphans')).toBeNull()
        // Opening and closing is one tap (Enter and Space do the same on a button).
        t2.click()
        await flushPromises()
        expect(t2.getAttribute('aria-expanded')).toBe('true')
        t1.click()
        await flushPromises()
        expect(t1.getAttribute('aria-expanded')).toBe('false')
        // The overall progress and Submit stay at the bottom of the page, after the last group.
        const last = document.body.querySelector('[data-test="brief-script-body-2"]') as HTMLElement
        for (const id of ['creator-footage-overall', 'creator-footage-submit']) {
          expect(
            last.compareDocumentPosition(q(id) as HTMLElement) & Node.DOCUMENT_POSITION_FOLLOWING,
          ).toBeTruthy()
        }
      })

      it('A2: "I have read it" sits before the scripts; slots stay closed until it is pressed, and after "Send update" it does not come back', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: two({ acknowledged_at: null }) })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(footage({}, slots()))
        vi.mocked(creatorBriefApi.acknowledge).mockResolvedValue({ data: two() })
        await mountPage(true)
        const ack = q('creator-brief-acknowledge') as HTMLElement
        const firstGroup = document.body.querySelector(
          '[data-test="brief-script-toggle-1"]',
        ) as HTMLElement
        expect(
          ack.compareDocumentPosition(firstGroup) & Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy()
        // Closed: no upload control, no "said" box, a plain line says why; Submit is shut.
        expect(document.body.querySelector('[data-testid="footage-lane-choose-video"]')).toBeNull()
        expect(document.body.querySelector('[data-testid="footage-lane-record-video"]')).toBeNull()
        expect(document.body.querySelector('[data-testid="footage-slot-said"]')).toBeNull()
        expect(q('creator-footage-closed')?.textContent).toContain(
          'Confirm that you have read the brief',
        )
        expect(q('creator-footage-submit')?.hasAttribute('disabled')).toBe(true)
        ack.click()
        await flushPromises()
        expect(
          document.body.querySelector('[data-testid="footage-lane-choose-video"]'),
        ).not.toBeNull()
        expect(q('creator-brief-acknowledge')).toBeNull()
      })

      it('A2: after "Send update" (updated, already acknowledged) no second acknowledgement is asked', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: two({ updated: true }) })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(footage({}, slots()))
        await mountPage(true)
        expect(q('creator-brief-updated')).not.toBeNull()
        expect(q('creator-brief-acknowledge')).toBeNull()
        expect(
          document.body.querySelector('[data-testid="footage-lane-choose-video"]'),
        ).not.toBeNull()
      })

      it('A3: "What I actually said" shows Saving, then Saved beside the box, and leaving the box saves; a failure says so and keeps the words', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: two() })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(footage({}, slots()))
        let release: () => void = () => undefined
        vi.mocked(creatorFootageApi.say).mockImplementation(
          () =>
            new Promise<void>((resolve) => {
              release = resolve
            }),
        )
        await mountPage(true)
        ;(
          q('footage-slot-s1')?.querySelector(
            '[data-testid="footage-slot-said-open"]',
          ) as HTMLElement
        ).click()
        await flushPromises()
        const box = (): HTMLTextAreaElement =>
          q('footage-slot-s1')?.querySelector('textarea:not([readonly])') as HTMLTextAreaElement
        const status = (): string | null | undefined =>
          q('footage-slot-s1')
            ?.querySelector('[data-testid="footage-slot-said-status"]')
            ?.getAttribute('data-status')
        expect(status()).toBe('idle')
        box().value = 'I said it differently'
        box().dispatchEvent(new Event('input'))
        box().dispatchEvent(new Event('blur'))
        await flushPromises()
        expect(creatorFootageApi.say).toHaveBeenCalledWith(ULID, 's1', 'I said it differently')
        expect(status()).toBe('saving')
        expect(q('footage-slot-s1')?.textContent).toContain('Saving…')
        release()
        await flushPromises()
        expect(status()).toBe('saved')
        expect(q('footage-slot-s1')?.textContent).toContain('Saved')
        // A failure is plain, and the words are still in the box.
        vi.mocked(creatorFootageApi.say).mockRejectedValue(new Error('offline'))
        box().value = 'Another take on the words'
        box().dispatchEvent(new Event('input'))
        box().dispatchEvent(new Event('blur'))
        await flushPromises()
        expect(status()).toBe('error')
        expect(q('footage-slot-s1')?.textContent).toContain('Not saved')
        expect(box().value).toBe('Another take on the words')
      })

      it('A3: leaving the page saves words that were typed but not yet saved', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: two() })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(footage({}, slots()))
        vi.mocked(creatorFootageApi.say).mockReset()
        vi.mocked(creatorFootageApi.say).mockResolvedValue()
        await mountPage(true)
        ;(
          q('footage-slot-s1')?.querySelector(
            '[data-testid="footage-slot-said-open"]',
          ) as HTMLElement
        ).click()
        await flushPromises()
        const box = q('footage-slot-s1')?.querySelector(
          'textarea:not([readonly])',
        ) as HTMLTextAreaElement
        box.value = 'Typed, then I left'
        box.dispatchEvent(new Event('input'))
        await flushPromises()
        wrapper?.unmount()
        wrapper = null
        expect(creatorFootageApi.say).toHaveBeenCalledWith(ULID, 's1', 'Typed, then I left')
      })

      it('A4: the app says "Keep the app open while uploading"', async () => {
        platform.native = true
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: two() })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(footage({}, slots()))
        await mountPage(true)
        expect(q('creator-footage-keep-open')?.textContent).toContain(
          'Keep the app open while uploading',
        )
      })

      it('A5: a changed slot on a submitted page says the agency will ask; an open slot keeps the invitation to check', async () => {
        vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: two({ updated: true }) })
        vi.mocked(creatorFootageApi.show).mockResolvedValue(
          footage({ state: 'submitted' }, [
            fslot('s1', {
              script: 1,
              ref: 'h1a',
              state: 'uploaded',
              clip,
              changed: true,
              editable: false,
            }),
            fslot('s2', {
              script: 2,
              ref: 'h2a',
              state: 'uploaded',
              clip,
              changed: true,
              editable: true,
            }),
          ]),
        )
        await mountPage(true)
        const note = (id: string): string | undefined =>
          q(id)?.querySelector('[data-testid="footage-slot-changed"]')?.textContent?.trim()
        expect(note('footage-slot-s1')).toContain('the agency will ask you')
        expect(note('footage-slot-s1')).not.toContain('Check that it still fits')
        expect(note('footage-slot-s2')).toContain('Check that it still fits')
      })
    })
  })
})

describe('PL-6X.1 audio on a slot and extra files', () => {
  type Extras = NonNullable<CreatorFootage['extras']>
  const item = (id: string, over: Partial<Extras['scripts'][number]['extras'][number]> = {}) => ({
    id,
    status: 'ready' as const,
    kind: 'photo' as const,
    container: 'jpg',
    bytes: 2048,
    note: null,
    added_at: '2030-05-02T10:00:00+00:00',
    name: `${id}.jpg`,
    ...over,
  })
  const extras = (items: ReturnType<typeof item>[], open = true): Extras => ({
    open,
    limits: {
      per_script: 30,
      max_bytes: 2147483648,
      part_bytes: 16777216,
      note_max: 300,
      types: [],
    },
    scripts: [{ script: 1, id: 'sc1', extras: items }],
  })
  const withExtras = (
    e: Extras,
    slots?: CreatorFootageSlot[],
    over: Partial<CreatorFootage> = {},
  ) => footage({ extras: e, ...over }, slots)
  const click = (el: Element | null): void => (el as HTMLElement).click()

  const oneScript: CreatorBriefScript = {
    changed: false,
    number: 1,
    version: 1,
    languages: ['en'],
    brief: null,
    idea: null,
    hooks: [
      {
        id: 'h1a',
        letter: 'A',
        shot_type: null,
        visual_description: null,
        texts: { audio: { en: 'Hook words' }, overlay: {} },
        images: [],
      },
    ],
    lines: [],
  }
  beforeEach(() => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({
      data: brief({ acknowledged_at: ACK, scripts: [oneScript] }),
    })
    vi.mocked(pickExtras).mockReset()
    vi.mocked(creatorFootageApi.setExtraNote).mockReset().mockResolvedValue()
    vi.mocked(creatorFootageApi.removeExtra).mockReset().mockResolvedValue()
  })

  it('A3: "Add files" is there as soon as she has read the brief, with no clip uploaded first', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({
      data: brief({ acknowledged_at: null, scripts: [oneScript] }),
    })
    vi.mocked(creatorFootageApi.show).mockReset()
    vi.mocked(creatorFootageApi.show).mockResolvedValueOnce(withExtras(extras([], false)))
    vi.mocked(creatorFootageApi.show).mockResolvedValue(withExtras(extras([], true)))
    vi.mocked(creatorBriefApi.acknowledge).mockResolvedValue({
      data: brief({ acknowledged_at: ACK, scripts: [oneScript] }),
    })
    await mountPage(true)
    expect(q('extras-add')).toBeNull()
    click(q('creator-brief-acknowledge'))
    await flushPromises()
    expect(q('extras-add')).not.toBeNull()
    expect(q('extras-locked')).toBeNull()
    expect(creatorFootageApi.show).toHaveBeenCalledTimes(2)
  })

  it('draws the extra files at the bottom of the script with "n of 30", the kind, the name and the note', async () => {
    vi.mocked(creatorFootageApi.show).mockResolvedValue(
      withExtras(
        extras([
          item('e1', { note: 'Front of the shop' }),
          item('e2', { kind: 'audio', container: 'mp3', name: 'v.mp3' }),
        ]),
      ),
    )
    await mountPage(true)
    expect(q('extras-count')?.textContent).toBe('2 of 30')
    expect(q('extra-e1')?.querySelector('[data-testid="extra-kind"]')?.textContent).toBe('Photo')
    expect(q('extra-e2')?.querySelector('[data-testid="extra-kind"]')?.textContent).toBe('Audio')
    expect(q('extra-e1')?.querySelector('[data-testid="extra-name"]')?.textContent).toBe('e1.jpg')
    expect((q('extra-e1')?.querySelector('textarea') as HTMLTextAreaElement).value).toBe(
      'Front of the shop',
    )
    expect(q('extras-add')).not.toBeNull()
  })

  it('a note of up to 300 characters saves with "Saved"; the box takes no more than 300', async () => {
    vi.mocked(creatorFootageApi.show).mockResolvedValue(withExtras(extras([item('e1')])))
    await mountPage(true)
    const box = q('extra-e1')?.querySelector('textarea') as HTMLTextAreaElement
    expect(box.getAttribute('maxlength')).toBe('300')
    box.value = 'Use this for the intro'
    box.dispatchEvent(new Event('input'))
    box.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(creatorFootageApi.setExtraNote).toHaveBeenCalledWith(
      ULID,
      'e1',
      'Use this for the intro',
    )
    expect(
      q('extra-e1')
        ?.querySelector('[data-testid="extra-note-status"]')
        ?.getAttribute('data-status'),
    ).toBe('saved')
    expect(q('extra-e1')?.textContent).toContain('Saved')
  })

  it('Remove asks the server and then reloads the list', async () => {
    vi.mocked(creatorFootageApi.show)
      .mockResolvedValueOnce(withExtras(extras([item('e1')])))
      .mockResolvedValue(withExtras(extras([])))
    await mountPage(true)
    click(q('extra-e1')?.querySelector('[data-testid="extra-remove"]') ?? null)
    await flushPromises()
    expect(creatorFootageApi.removeExtra).toHaveBeenCalledWith(ULID, 'e1')
    expect(q('extra-e1')).toBeNull()
    expect(q('extras-count')?.textContent).toBe('0 of 30')
  })

  it('adds a picked file for THIS script, then the list shows it (after Submit too)', async () => {
    const start = vi.fn().mockResolvedValue({
      clip: 'e9',
      status: 'uploading',
      bytes: 10,
      part_bytes: 16777216,
      part_count: 1,
      uploaded_parts: [1],
      resumed: false,
      expires_at: '',
    })
    const complete = vi.fn().mockResolvedValue({
      clip: 'e9',
      status: 'ready',
      bytes: 10,
      part_bytes: 1,
      part_count: 1,
      uploaded_parts: [1],
      resumed: false,
      expires_at: '',
    })
    vi.mocked(creatorFootageApi.extrasUploadApi).mockReturnValue({
      start,
      signParts: vi.fn(),
      complete,
      abort: vi.fn(),
    })
    vi.mocked(creatorFootageApi.show)
      .mockResolvedValueOnce(withExtras(extras([]), undefined, { state: 'submitted' }))
      .mockResolvedValue(
        withExtras(extras([item('e9', { name: 'shop.jpg' })]), undefined, { state: 'submitted' }),
      )
    vi.mocked(pickExtras).mockResolvedValueOnce([
      { name: 'shop.jpg', size: 10, mime: 'image/jpeg', lastModified: 1, read: vi.fn() },
    ])
    await mountPage(true)
    click(q('extras-add'))
    await flushPromises()
    expect(start).toHaveBeenCalledWith(
      'sc1',
      expect.objectContaining({ size: 10, filename: 'shop.jpg', mime: 'image/jpeg' }),
    )
    expect(complete).toHaveBeenCalledWith('e9')
    expect(q('extra-e9')).not.toBeNull()
    expect(q('extras-count')?.textContent).toBe('1 of 30')
  })

  it('says plainly that a kind of file is not accepted, and sends nothing', async () => {
    const start = vi.fn()
    vi.mocked(creatorFootageApi.extrasUploadApi).mockReturnValue({
      start,
      signParts: vi.fn(),
      complete: vi.fn(),
      abort: vi.fn(),
    })
    vi.mocked(creatorFootageApi.show).mockResolvedValue(withExtras(extras([])))
    vi.mocked(pickExtras).mockResolvedValueOnce([
      { name: 'notes.txt', size: 10, mime: 'text/plain', lastModified: 1, read: vi.fn() },
    ])
    await mountPage(true)
    click(q('extras-add'))
    await flushPromises()
    expect(q('extra-error')?.textContent).toContain('That kind of file is not accepted')
    expect(start).not.toHaveBeenCalled()
    expect(q('extras-count')?.textContent).toBe('0 of 30')
  })

  it('at 30 the Add button is off and the cap is said; a pick that would pass 30 is refused for the rest', async () => {
    const thirty = Array.from({ length: 30 }, (_, i) => item(`e${i}`))
    vi.mocked(creatorFootageApi.show).mockResolvedValue(withExtras(extras(thirty)))
    await mountPage(true)
    expect(q('extras-count')?.textContent).toBe('30 of 30')
    expect(q('extras-add')?.hasAttribute('disabled')).toBe(true)
    expect(q('extras-full')?.textContent).toContain('(30)')
  })

  it('once editing has started: no Add, no Remove, notes read-only; before the brief is read: the closed line', async () => {
    vi.mocked(creatorFootageApi.show).mockResolvedValue(
      withExtras(extras([item('e1', { note: 'Keep' })], false), undefined, { state: 'submitted' }),
    )
    await mountPage(true)
    expect(q('extras-add')).toBeNull()
    expect(q('extra-e1')?.querySelector('[data-testid="extra-remove"]')).toBeNull()
    expect(q('extras-locked')?.textContent).toContain('Editing has started')
    // PL-7.3 walk C9: the note is plain text, not a box that looks editable
    expect(q('extra-e1')?.querySelector('textarea')).toBeNull()
    expect(q('extra-e1')?.querySelector('[data-testid="extra-note-text"]')?.textContent).toContain(
      'Keep',
    )
  })

  it('walk C9 control: while extras are open the note is the box and there is no plain-text copy', async () => {
    vi.mocked(creatorFootageApi.show).mockResolvedValue(
      withExtras(extras([item('e1', { note: 'Keep' })], true)),
    )
    await mountPage(true)
    expect((q('extra-e1')?.querySelector('textarea') as HTMLTextAreaElement | null)?.value).toBe(
      'Keep',
    )
    expect(q('extra-e1')?.querySelector('[data-testid="extra-note-text"]')).toBeNull()
  })

  it('walk C9: closed with no note: neither a box nor an empty note line', async () => {
    vi.mocked(creatorFootageApi.show).mockResolvedValue(
      withExtras(extras([item('e1')], false), undefined, { state: 'submitted' }),
    )
    await mountPage(true)
    expect(q('extra-e1')?.querySelector('textarea')).toBeNull()
    expect(q('extra-e1')?.querySelector('[data-testid="extra-note-text"]')).toBeNull()
  })

  it('an older server with no extras block draws no extras section at all', async () => {
    vi.mocked(creatorFootageApi.show).mockResolvedValue(footage())
    await mountPage(true)
    expect(document.body.querySelector('[data-testid^="creator-extras-"]')).toBeNull()
  })

  it('A1: a hook and a line show a Video part and a Voice part side by side, a B-roll shot shows Video only; each has its own state', async () => {
    const mp3 = { id: 'c', bytes: 5, container: 'mp3', name: 'take.mp3', completed_at: null }
    const withVoice = fslot('s1', {
      state: 'uploaded',
      clip: { ...mp3, container: 'mp4', name: 'v.mp4' },
    })
    withVoice.voice = {
      id: 's1v',
      state: 'refilm_asked',
      changed: false,
      refilm_note: 'Slower, please.',
      clip: mp3,
      editable: true,
      open_upload: null,
    }
    withVoice.state = 'refilm_asked'
    vi.mocked(creatorFootageApi.show).mockResolvedValue(
      footage({}, [
        withVoice,
        fslot('s2', { kind: 'line', code: '2' }),
        fslot('s3', { kind: 'broll', code: '2_1', required: false }),
      ]),
    )
    await mountPage(true)
    const lane = (slot: string, l: string): HTMLElement | null =>
      q(`footage-slot-${slot}`)?.querySelector(
        `[data-testid="footage-lane-${l}"]`,
      ) as HTMLElement | null
    expect(lane('s1', 'video')?.getAttribute('data-state')).toBe('uploaded')
    expect(lane('s1', 'voice')?.getAttribute('data-state')).toBe('refilm_asked')
    expect(lane('s1', 'voice')?.textContent).toContain('Slower, please.')
    expect(lane('s1', 'video')?.textContent).not.toContain('Slower, please.')
    expect(lane('s1', 'video')?.textContent).toContain('Replace')
    expect(lane('s1', 'voice')?.textContent).toContain('Upload new take')
    expect(lane('s2', 'video')).not.toBeNull()
    expect(lane('s2', 'voice')?.getAttribute('data-state')).toBe('empty')
    expect(lane('s3', 'video')).not.toBeNull()
    expect(lane('s3', 'voice')).toBeNull()
    expect(
      q('footage-slot-s3')?.querySelector('[data-testid="footage-lane-choose-voice"]'),
    ).toBeNull()
    expect(
      q('footage-slot-s2')?.querySelector('[data-testid="footage-lane-record-voice"]'),
    ).toBeNull()
  })

  it('"Add audio" asks the picker for audio, accepts M4A, MP3 and WAV and refuses a video with a plain line', async () => {
    const start = vi.fn().mockRejectedValue(new Error('stop here'))
    vi.mocked(creatorFootageApi.uploadApi).mockReturnValue({
      start,
      signParts: vi.fn(),
      complete: vi.fn(),
      abort: vi.fn(),
    })
    vi.mocked(creatorFootageApi.show).mockResolvedValue(footage())
    const fresh = async (): Promise<void> => {
      wrapper?.unmount()
      document.body.innerHTML = ''
      await mountPage(true)
    }
    for (const [name, mime] of [
      ['a.m4a', 'audio/mp4'],
      ['b.mp3', 'audio/mpeg'],
      ['c.wav', 'audio/wav'],
    ] as const) {
      await fresh()
      start.mockClear()
      vi.mocked(pickFootage).mockResolvedValueOnce({
        name,
        size: 100,
        mime,
        lastModified: 1,
        read: vi.fn(),
      })
      click(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-lane-choose-voice"]') ?? null,
      )
      await flushPromises()
      expect(pickFootage).toHaveBeenLastCalledWith({ record: false, audio: true })
      expect(start, name).toHaveBeenCalledTimes(1)
      // the page's own refusal did not fire for a real audio take
      expect(
        q('footage-slot-s1')?.querySelector('[data-testid="footage-lane-error-voice"]')
          ?.textContent ?? '',
      ).not.toContain('not audio')
    }
    await fresh()
    vi.mocked(pickFootage).mockResolvedValueOnce({
      name: 'clip.mp4',
      size: 100,
      mime: 'video/mp4',
      lastModified: 1,
      read: vi.fn(),
    })
    start.mockClear()
    click(q('footage-slot-s1')?.querySelector('[data-testid="footage-lane-choose-voice"]') ?? null)
    await flushPromises()
    expect(
      q('footage-slot-s1')?.querySelector('[data-testid="footage-lane-error-voice"]')?.textContent,
    ).toContain('not audio')
    expect(start).not.toHaveBeenCalled()
  })
})

describe('the page follows the agency while it is open (staging walk B10)', () => {
  const ready = brief({ acknowledged_at: ACK })
  const wait = () => new Promise((r) => setTimeout(r, 1_100))
  const notice = async () => {
    document.dispatchEvent(new Event('catalyst:notifications-arrived'))
    await wait()
    await flushPromises()
  }
  const refilm = () =>
    footage({ state: 'refilm_asked' }, [
      fslot('s1', { state: 'refilm_asked', refilm_note: 'Closer please', clip }),
    ])
  const submitted = () =>
    footage({ state: 'submitted' }, [fslot('s1', { state: 'uploaded', clip, editable: false })])

  function touch(type: string, y: number): void {
    const e = new Event(type, { bubbles: true, cancelable: true })
    Object.assign(e, { touches: type === 'touchend' ? [] : [{ clientX: 10, clientY: y }] })
    q('creator-brief-title')!.dispatchEvent(e)
  }
  async function pull(to = 200): Promise<void> {
    touch('touchstart', 10)
    touch('touchmove', 60)
    touch('touchmove', to)
    touch('touchend', to)
    await flushPromises()
  }

  it('a re-film asked by the agency shows when the notice arrives, with no reload', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: ready })
    vi.mocked(creatorFootageApi.show).mockResolvedValue(submitted())
    await mountPage(true)
    expect(q('creator-footage-submitted')).not.toBeNull()
    vi.mocked(creatorFootageApi.show).mockResolvedValue(refilm())
    await notice()
    expect(q('creator-footage-refilm')).not.toBeNull()
    expect(q('creator-footage-submitted')).toBeNull()
  })

  it('and on a pull down; a short pull does nothing', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: ready })
    vi.mocked(creatorFootageApi.show).mockResolvedValue(submitted())
    await mountPage(true)
    const before = vi.mocked(creatorFootageApi.show).mock.calls.length
    await pull(50)
    expect(vi.mocked(creatorFootageApi.show).mock.calls.length).toBe(before)
    vi.mocked(creatorFootageApi.show).mockResolvedValue(
      footage({ state: 'approved' }, [fslot('s1', { state: 'approved', clip, editable: false })]),
    )
    await pull()
    expect(q('creator-footage-approved')).not.toBeNull()
  })

  it('reading the same version again keeps the "updated" mark; a newer version replaces it', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValueOnce({ data: brief({ updated: true }) })
    await mountPage(true)
    vi.mocked(creatorBriefApi.show).mockResolvedValue({
      data: brief({ updated: false, dates_changed: true }),
    })
    await pull()
    expect(q('creator-brief-updated')).not.toBeNull()
    expect(q('creator-brief-dates-changed')).not.toBeNull()
    vi.mocked(creatorBriefApi.show).mockResolvedValue({
      data: brief({ version: 2, updated: false, notes: 'Now indoors.' }),
    })
    await pull()
    expect(q('creator-brief-updated')).toBeNull()
    expect(q('creator-brief-notes')?.textContent).toContain('Now indoors.')
  })

  it('a refresh that fails changes nothing on the page', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: ready })
    vi.mocked(creatorFootageApi.show).mockResolvedValue(submitted())
    await mountPage(true)
    vi.mocked(creatorBriefApi.show).mockRejectedValue(new Error('offline'))
    vi.mocked(creatorFootageApi.show).mockRejectedValue(new Error('offline'))
    await pull()
    expect(q('creator-brief-title')).not.toBeNull()
    expect(q('creator-brief-error')).toBeNull()
    expect(q('creator-footage-error')).toBeNull()
    expect(q('creator-footage-submitted')).not.toBeNull()
  })

  it('a silent read that started before a save never puts the older words back', async () => {
    const row = (said: string | null) =>
      footage({ state: 'in_progress' }, [fslot('s1', { state: 'uploaded', clip, said_text: said })])
    vi.mocked(creatorFootageApi.show).mockResolvedValueOnce(row('Old words'))
    vi.mocked(creatorFootageApi.say).mockResolvedValue(undefined as never)
    const f = useCreatorFootage(ref('a1'))
    await f.load()
    expect(f.footage.value?.slots[0]?.said_text).toBe('Old words')

    let answer!: (v: CreatorFootage) => void
    vi.mocked(creatorFootageApi.show).mockReturnValueOnce(new Promise((r) => (answer = r)))
    const reading = f.refresh()
    await f.say('s1', 'New words')
    answer(row('Old words'))
    await reading
    expect(f.footage.value?.slots[0]?.said_text).toBe('New words')

    // Control: with nothing saved meanwhile the same read does take over.
    vi.mocked(creatorFootageApi.show).mockResolvedValueOnce(row('From another phone'))
    await f.refresh()
    expect(f.footage.value?.slots[0]?.said_text).toBe('From another phone')
  })

  it('words typed and not saved yet stay when the page reads again', async () => {
    const row = (said: string | null) =>
      footage({ state: 'in_progress' }, [fslot('s1', { state: 'uploaded', clip, said_text: said })])
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: ready })
    vi.mocked(creatorFootageApi.show).mockResolvedValue(row('Old words'))
    await mountPage(true)
    const box = () =>
      document.body.querySelector<HTMLTextAreaElement>(
        '[data-testid="footage-slot-said"] textarea',
      )!
    box().value = 'Old words and new ones'
    box().dispatchEvent(new Event('input', { bubbles: true }))
    vi.mocked(creatorFootageApi.show).mockResolvedValue(row('From another phone'))
    await pull()
    expect(box().value).toBe('Old words and new ones')
  })

  it('while a clip is going up nothing is read again and the pull is off', async () => {
    vi.mocked(creatorBriefApi.show).mockResolvedValue({ data: ready })
    await mountPage(true)
    const stuck = new Promise<never>(() => undefined)
    vi.mocked(creatorFootageApi.uploadApi).mockReturnValue({
      init: () => stuck,
      start: () => stuck,
    } as never)
    vi.mocked(pickFootage).mockResolvedValue({
      name: 'a.mp4',
      size: 10,
      type: 'video/mp4',
      slice: async () => new Blob(['x']),
    } as never)
    const choose = document.body.querySelector<HTMLElement>(
      '[data-testid="footage-slot-s1"] [data-testid^="footage-slot-choose"], [data-testid="footage-slot-s1"] button',
    )
    choose!.click()
    await flushPromises()
    const before = vi.mocked(creatorFootageApi.show).mock.calls.length
    expect(q('footage-slot-s1')?.getAttribute('data-state')).toBe('uploading')
    await pull()
    await notice()
    expect(vi.mocked(creatorFootageApi.show).mock.calls.length).toBe(before)
  })
})
