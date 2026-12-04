/**
 * PL-6.2 — the creator's brief page, web and native (the same page).
 *
 * Pins: with the hand-off flag OFF the page is closed (it asks the server for nothing and sends the creator back to the assignment:
 * the H8 "closed with the flag off" proof for the new creator route); with it on the brief loads; Acknowledge is one tap; Decline
 * needs a reason, then a second step, and only then asks the server.
 */
import type { CreatorBrief, User } from '@catalyst/api-client'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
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
vi.mock('@/modules/strategy/composables/useAuthenticatedImage', () => ({
  useAuthenticatedImage: () => ({
    src: { value: null },
    failed: { value: false },
    loading: { value: false },
  }),
}))

import { creatorBriefApi } from '../briefs.api'
import CreatorBriefPage from './CreatorBriefPage.vue'

const ULID = '01ASSIGNMENT'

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
})
