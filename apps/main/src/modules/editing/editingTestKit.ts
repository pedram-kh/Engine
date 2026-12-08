/**
 * PL-7.1 — shared setup for the editing screens' Vitest specs: a mounted component with Pinia (the agency store seeded with one
 * membership of the given role), a memory router holding the editor and agency route names the screens link to, the `en` bundle and
 * Vuetify; and small factories for a job row and a job page.
 */

import type { Component } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import { createVuetify } from 'vuetify'
import * as vuetifyComponents from 'vuetify/components'
import * as vuetifyDirectives from 'vuetify/directives'
import { createI18n } from 'vue-i18n'
import { ApiError, type EditingJob, type EditingJobRow } from '@catalyst/api-client'

import enApp from '@/core/i18n/locales/en/app.json'
import enAuth from '@/core/i18n/locales/en/auth.json'
import enNotifications from '@/core/i18n/locales/en/notifications.json'
import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { useAuthStore } from '@/modules/auth/stores/useAuthStore'

export type Role = 'agency_admin' | 'agency_manager' | 'agency_staff' | 'agency_editor'

const STUB = { template: '<div />' }

export const EDITING_TEST_ROUTES = [
  'editor.jobs:/editor/jobs',
  'editor.pool:/editor/pool',
  'editor.job:/editor/jobs/:jobUlid',
  'editor.settings:/editor/settings',
  'editor.notifications:/editor/notifications',
  'editor.notifications.preferences:/editor/notifications/preferences',
  'editor.not-available:/editor/not-available',
  'app.dashboard:/',
  'waves.detail:/brands/:ulid/waves/:waveUlid',
  'waves.editing:/brands/:ulid/waves/:waveUlid/editing',
  'brands.detail:/brands/:ulid',
  'auth.sign-in:/sign-in',
  'auth.2fa.enable:/auth/2fa/enable',
  'auth.2fa.disable:/auth/2fa/disable',
].map((r) => {
  const [name, path] = r.split(':/') as [string, string]
  return { name, path: `/${path}`, component: STUB }
})

export async function mountEditing(
  component: Component,
  options: {
    role?: Role
    path?: string
    props?: Record<string, unknown>
    /** `/me` feature flags of the signed-in user (default: editing on). */
    features?: Record<string, boolean>
  } = {},
): Promise<{ wrapper: ReturnType<typeof mount>; router: Router }> {
  const pinia = createPinia()
  setActivePinia(pinia)
  useAuthStore().user = {
    id: '01USER00000000000000000000',
    type: 'users',
    attributes: {
      email: 'person@example.com',
      name: 'Pat Person',
      user_type: 'agency_user',
      features: options.features ?? { editing: true },
    },
  } as never
  useAgencyStore().initFromUser([
    { agency_id: 'AGENCY', agency_name: 'Test Agency', role: options.role ?? 'agency_editor' },
  ])

  const router = createRouter({ history: createMemoryHistory(), routes: EDITING_TEST_ROUTES })
  await router.push(options.path ?? '/editor/jobs')
  await router.isReady()

  const i18n = createI18n({
    legacy: false,
    locale: 'en',
    fallbackLocale: 'en',
    availableLocales: ['en'],
    messages: { en: { ...enApp, ...enAuth, ...enNotifications } } as never,
  }) as unknown as ReturnType<typeof createI18n>

  const vuetify = createVuetify({ components: vuetifyComponents, directives: vuetifyDirectives })

  const wrapper = mount(component, {
    props: options.props ?? {},
    global: { plugins: [pinia, router, i18n, vuetify] },
    attachTo: document.createElement('div'),
  })
  await flushPromises()
  return { wrapper, router }
}

export function apiError(code: string, status = 409): ApiError {
  return new ApiError({ status, code, message: 'refused' })
}

export function jobRow(overrides: Partial<EditingJobRow> = {}): EditingJobRow {
  return {
    id: '01JOB00000000000000000000A',
    state: 'editing',
    in_pool: false,
    script_removed: false,
    script_changed_at: null,
    script_number: 1,
    creator: { name: 'Lucia Horváthová', market: { id: 'M', name: 'Slovakia', code: 'SK' } },
    wave: { id: '01WAVE0000000000000000000A', name: 'Wave 7' },
    brand: { id: '01BRAND000000000000000000A', name: 'Bolt Food' },
    editor: { id: 'ED', name: 'Marco Silva' },
    assignment_source: 'assigned',
    assigned_at: '2026-10-14T09:00:00Z',
    started_at: '2026-10-14T09:00:00Z',
    due_on: '2026-10-17',
    revision: 3,
    ...overrides,
  }
}

export function jobPage(overrides: Partial<EditingJob> = {}): EditingJob {
  return {
    ...jobRow(),
    script: {
      number: 1,
      version: 2,
      content: {
        languages: ['en', 'sk'],
        hooks: [
          {
            ref: 'h1',
            position: 1,
            letter: 'A',
            visual_description: 'Phone calendar shows 12:00',
            texts: { audio: { en: 'Meeting at twelve', sk: 'Stretnutie o dvanástej' } },
          },
        ],
        lines: [
          {
            ref: 'l1',
            position: 1,
            number: 2,
            texts: { en: 'One order', sk: 'Jedna objednávka' },
            broll: [],
          },
        ],
      },
    },
    spec: {
      aspect_ratios: ['9:16'],
      min_seconds: 15,
      max_seconds: 25,
      subtitles: 'Burned-in, Slovak',
      placement: 'Meta Reels',
      end_card: 'Logo, 2 s',
      edits_due_days_before_go_live: 10,
      revision: 1,
    },
    notes: 'Keep it fast.',
    notes_updated_at: '2026-10-14T09:00:00Z',
    footage: [
      {
        kind: 'hook',
        ref: 'h1',
        code: 'A',
        position: 1,
        said_text: 'Stretnutie o dvanástej, osem ľudí',
        files: [{ id: 'CLIP1', lane: 'video', container: 'mp4', bytes: 1000 }],
      },
      {
        kind: 'line',
        ref: 'l1',
        code: '2',
        position: 1,
        said_text: null,
        files: [{ id: 'CLIP2', lane: 'video', container: 'mov', bytes: 2000 }],
      },
    ],
    extras: [{ id: 'EXTRA1', kind: 'photo', container: 'jpg', bytes: 300, note: null }],
    kit: [
      { id: 'KIT1', kind: 'logo', name: 'logo.png', bytes: 50, status: 'ready', added_at: null },
    ],
    can: {
      download: true,
      claim: false,
      release: true,
      assign: false,
      edit_notes: false,
      edit_due: false,
      message: true,
    },
    ...overrides,
  }
}
