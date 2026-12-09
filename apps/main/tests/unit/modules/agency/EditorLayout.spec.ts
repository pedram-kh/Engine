/**
 * PL-7.1 — the editor's own shell (frame 01): menu My jobs, Open pool, Settings; nothing of the agency shell. With
 * `editing_enabled` off the shell shows one sentence, keeps Settings, and makes no `editing/*` request (plan §3 Web, ruling 4 of
 * production-line-sprints §2: flag off gains no node and no request).
 */

import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as vuetifyComponents from 'vuetify/components'
import * as vuetifyDirectives from 'vuetify/directives'

import enApp from '@/core/i18n/locales/en/app.json'
import enNotifications from '@/core/i18n/locales/en/notifications.json'
import { __resetThemePreferenceForTests } from '@/composables/useThemePreference'
import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { buildVuetifyOptions } from '@/plugins/vuetify'

vi.mock('@/modules/notifications/api/notifications.api', () => ({
  notificationsApi: {
    list: vi.fn().mockResolvedValue({
      data: [],
      meta: { total: 0, page: 1, per_page: 8, last_page: 1, unread_count: 0 },
    }),
    unreadCount: vi.fn().mockResolvedValue({
      data: { type: 'notification_unread_count', attributes: { unread_count: 0 } },
    }),
    markRead: vi.fn().mockResolvedValue({}),
    readAll: vi.fn().mockResolvedValue({}),
  },
}))

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { counts: vi.fn() },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import EditorLayout from '@/modules/agency/layouts/EditorLayout.vue'

let wrapper: VueWrapper | undefined

async function mountEditor(editing: boolean, at = '/editor/jobs', phone = false): Promise<void> {
  window.localStorage.clear()
  __resetThemePreferenceForTests()
  const pinia = createPinia()
  setActivePinia(pinia)
  useAuthStore().user = {
    id: '01USERULIDXXXXXXXXXXXXXXXXX',
    type: 'users',
    attributes: {
      email: 'editor@example.com',
      email_verified_at: '2026-10-26T10:00:00Z',
      name: 'Marco Silva',
      user_type: 'agency_user',
      preferred_language: 'en',
      preferred_currency: null,
      timezone: null,
      features: { editing },
    },
  } as never
  useAgencyStore().initFromUser([
    { agency_id: '01HWALKAGENCY000000000000', agency_name: 'Northwind', role: 'agency_editor' },
  ] as never)

  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      ['editor.jobs', '/editor/jobs'],
      ['editor.pool', '/editor/pool'],
      ['editor.job.upload', '/editor/jobs/:jobUlid/upload'],
      ['editor.deliverables', '/editor/deliverables'],
      ['editor.revisions', '/editor/revisions'],
      ['editor.job.revisions', '/editor/jobs/:jobUlid/revisions'],
      ['editor.settings', '/editor/settings'],
      ['editor.notifications', '/editor/notifications'],
      ['editor.notifications.preferences', '/editor/notifications/preferences'],
      ['editor.not-available', '/editor/not-available'],
      ['notifications', '/notifications'],
      ['notifications.preferences', '/notifications/preferences'],
      ['auth.sign-in', '/sign-in'],
    ].map(([name, path]) => ({
      name: name as string,
      path: path as string,
      component: { template: '<div />' },
    })),
  })
  await router.push(at)
  await router.isReady()

  const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    messages: { en: { ...enApp, ...enNotifications } },
    missingWarn: false,
    fallbackWarn: false,
  })
  const vuetify = createVuetify({
    ...buildVuetifyOptions(false),
    // jsdom is 1024 wide, which Vuetify counts as a phone by default: say the width class explicitly either way.
    display: { mobileBreakpoint: phone ? 5000 : 0 },
    components: vuetifyComponents,
    directives: vuetifyDirectives,
  })
  wrapper = mount(
    {
      components: { EditorLayout },
      template: '<EditorLayout><div data-test="page" /></EditorLayout>',
    },
    { attachTo: document.body, global: { plugins: [pinia, router, i18n, vuetify] } },
  )
  await flushPromises()
}

const q = (s: string): Element | null => document.querySelector(s)

describe('EditorLayout', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
    vi.clearAllMocks()
    vi.mocked(editingApi.counts).mockResolvedValue({
      assigned_to_me: 2,
      due_this_week: 1,
      ready_to_edit: 3,
      changes_requested: 0,
    })
  })

  afterEach(() => {
    wrapper?.unmount()
    wrapper = undefined
  })

  it('flag on: the menu is My jobs, Open pool (with the open count) and Settings, and the page renders', async () => {
    await mountEditor(true)
    expect(q('[data-test="editor-nav-jobs"]')).not.toBeNull()
    expect(q('[data-test="editor-nav-pool-count"]')?.textContent?.trim()).toBe('3')
    expect(q('[data-test="editor-nav-settings"]')).not.toBeNull()
    expect(q('[data-test="page"]')).not.toBeNull()
    expect(q('[data-test="editor-flag-off"]')).toBeNull()
    expect(editingApi.counts).toHaveBeenCalledTimes(1)
  })

  it('a phone: the menu starts closed (it would cover the page); a wide screen: open (control)', async () => {
    await mountEditor(true, '/editor/jobs', true)
    expect(q('.v-navigation-drawer')?.classList.contains('v-navigation-drawer--active')).toBe(false)
    wrapper?.unmount()
    document.body.innerHTML = ''
    await mountEditor(true)
    expect(q('.v-navigation-drawer')?.classList.contains('v-navigation-drawer--active')).toBe(true)
  })

  it('has none of the agency shell menu', async () => {
    await mountEditor(true)
    const text = q('[data-test="editor-sidebar"]')?.textContent ?? ''
    for (const word of ['Roster', 'Discover', 'Brands', 'Campaigns', 'Files', 'Messages', 'Team']) {
      expect(text).not.toContain(word)
    }
  })

  it('flag off: one sentence instead of the page, no job menu, no editing request', async () => {
    await mountEditor(false)
    expect(q('[data-test="editor-flag-off"]')?.textContent).toContain(
      'Video editing is not switched on for your agency',
    )
    expect(q('[data-test="page"]')).toBeNull()
    expect(q('[data-test="editor-nav-jobs"]')).toBeNull()
    expect(q('[data-test="editor-nav-pool"]')).toBeNull()
    expect(q('[data-test="editor-nav-deliverables"]')).toBeNull()
    expect(q('[data-test="editor-nav-revisions"]')).toBeNull()
    expect(q('[data-test="editor-nav-settings"]')).not.toBeNull()
    expect(editingApi.counts).not.toHaveBeenCalled()
  })

  it('PL-7.2: flag on, the menu gains Deliverables (between Open pool and Settings)', async () => {
    await mountEditor(true)
    const deliverables = q('[data-test="editor-nav-deliverables"]')
    expect(deliverables?.textContent).toContain('Deliverables')
    const keys = [...document.querySelectorAll('[data-test^="editor-nav-"]')]
      .map((e) => e.getAttribute('data-test'))
      .filter((k) => !k?.endsWith('-count'))
    expect(keys).toEqual([
      'editor-nav-jobs',
      'editor-nav-pool',
      'editor-nav-revisions',
      'editor-nav-deliverables',
      'editor-nav-settings',
    ])
  })

  it('PL-7.3: flag on, the menu has Revisions with the count of jobs sent back; no badge at 0', async () => {
    vi.mocked(editingApi.counts).mockResolvedValue({
      assigned_to_me: 2,
      due_this_week: 1,
      ready_to_edit: 3,
      changes_requested: 2,
    })
    await mountEditor(true)
    expect(q('[data-test="editor-nav-revisions"]')?.textContent).toContain('Revisions')
    expect(q('[data-test="editor-nav-revisions-count"]')?.textContent?.trim()).toBe('2')
    wrapper?.unmount()
    document.body.innerHTML = ''
    vi.mocked(editingApi.counts).mockResolvedValue({
      assigned_to_me: 2,
      due_this_week: 1,
      ready_to_edit: 3,
      changes_requested: 0,
    })
    await mountEditor(true)
    expect(q('[data-test="editor-nav-revisions"]')).not.toBeNull()
    expect(q('[data-test="editor-nav-revisions-count"]')).toBeNull()
  })

  it.each([
    '/editor/deliverables',
    '/editor/jobs/01JOB/upload',
    '/editor/revisions',
    '/editor/jobs/01JOB/revisions',
  ])(
    'PL-7.2: flag off at %s: one sentence instead of the page, no editing request; flag on: the page (control)',
    async (at) => {
      await mountEditor(false, at)
      expect(q('[data-test="page"]')).toBeNull()
      expect(q('[data-test="editor-flag-off"]')).not.toBeNull()
      expect(editingApi.counts).not.toHaveBeenCalled()
      wrapper?.unmount()
      document.body.innerHTML = ''
      await mountEditor(true, at)
      expect(q('[data-test="page"]')).not.toBeNull()
    },
  )

  it('flag off: personal settings still render', async () => {
    await mountEditor(false, '/editor/settings')
    expect(q('[data-test="page"]')).not.toBeNull()
    expect(q('[data-test="editor-flag-off"]')).toBeNull()
  })
})
