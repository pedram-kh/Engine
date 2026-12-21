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
import {
  ApiError,
  type EditingAd,
  type EditingAdsPage,
  type EditingAdVersion,
  type EditingDeliverables,
  type EditingComment,
  type EditingJob,
  type EditingJobRow,
  type EditingReply,
  type EditingReview,
  type EditingReviewAd,
  type EditingReviewVersion,
  type EditingRevisionAd,
  type EditingRevisions,
  type EditingVersionComments,
} from '@catalyst/api-client'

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
  'editor.job.upload:/editor/jobs/:jobUlid/upload',
  'editor.deliverables:/editor/deliverables',
  'editor.settings:/editor/settings',
  'editor.notifications:/editor/notifications',
  'editor.notifications.preferences:/editor/notifications/preferences',
  'editor.not-available:/editor/not-available',
  'app.dashboard:/',
  'waves.detail:/brands/:ulid/waves/:waveUlid',
  'waves.editing:/brands/:ulid/waves/:waveUlid/editing',
  'waves.deliverables:/brands/:ulid/waves/:waveUlid/deliverables',
  'waves.progress:/brands/:ulid/waves/:waveUlid/progress',
  'strategy.index:/brands/:ulid/waves/:waveUlid/strategy',
  'strategy.creators:/brands/:ulid/waves/:waveUlid/strategy/creators',
  'strategy.scripts:/brands/:ulid/waves/:waveUlid/strategy/scripts',
  'waves.editing.review:/brands/:ulid/waves/:waveUlid/editing/jobs/:jobUlid/review',
  'waves.client-batch:/brands/:ulid/waves/:waveUlid/client-batches/:batchUlid',
  'waves.client-batch.ad:/brands/:ulid/waves/:waveUlid/client-batches/:batchUlid/ads/:itemUlid',
  'editor.revisions:/editor/revisions',
  'editor.job.revisions:/editor/jobs/:jobUlid/revisions',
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
    /** Component stubs, e.g. `{ teleport: true }` to keep teleported content inside the wrapper. */
    stubs?: Record<string, boolean>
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
    global: { plugins: [pinia, router, i18n, vuetify], stubs: options.stubs ?? {} },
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
    held: false,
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
      release_to_pool: false,
      assign: false,
      edit_notes: false,
      edit_due: false,
      message: true,
    },
    ...overrides,
  }
}

const COUNTS0 = { total: 0, empty: 0, uploaded: 0, in_review: 0, changes_requested: 0, approved: 0 }

/** PL-7.2 — one uploaded version of an ad. */
export function adVersion(overrides: Partial<EditingAdVersion> = {}): EditingAdVersion {
  return {
    id: 'V1',
    number: 1,
    bytes: 1_000_000,
    container: 'mp4',
    file_name: 'LUCIA_SK_HOOK-A_V1.mp4',
    reported: { width: 1080, height: 1920, duration_ms: 19_000 },
    spec_check: { format: 'matches', length: 'matches' },
    uploaded_by: { id: 'ED', name: 'Marco Silva' },
    uploaded_at: '2026-10-15T09:00:00Z',
    thumbnail: true,
    thumbnail_url: 'https://media.example.test/t.jpg',
    ...overrides,
  }
}

/** PL-7.2 — one ad; with no `versions` given it has none (state empty). */
export function adRow(overrides: Partial<EditingAd> = {}): EditingAd {
  const versions = overrides.versions ?? []
  return {
    id: 'AD1',
    position: 1,
    code: 'A',
    state: versions.length > 0 ? 'uploaded' : 'empty',
    changed_since_upload: false,
    current_version: versions.at(-1)?.id ?? null,
    open_upload: null,
    ...overrides,
    versions,
  }
}

/** PL-7.2 — the upload page of a job in editing: three ads, ad 1 with V1, ads 2 and 3 empty, the editor may upload. */
export function adsPage(overrides: Partial<EditingAdsPage> = {}): EditingAdsPage {
  const ads = overrides.ads ?? [
    adRow({ id: 'AD1', position: 1, code: 'A', versions: [adVersion()] }),
    adRow({ id: 'AD2', position: 2, code: 'B' }),
    adRow({ id: 'AD3', position: 3, code: 'C' }),
  ]
  const uploaded = ads.filter((a) => a.current_version !== null).length
  return {
    job: {
      id: '01JOB00000000000000000000A',
      state: 'editing',
      revision: 3,
      script_changed_at: null,
    },
    spec: {
      aspect_ratios: ['9:16'],
      min_seconds: 15,
      max_seconds: 25,
      subtitles: null,
      placement: null,
      end_card: null,
      edits_due_days_before_go_live: 10,
      revision: 1,
    },
    counts: { ...COUNTS0, total: ads.length, empty: ads.length - uploaded, uploaded },
    limits: {
      max_bytes: 2 * 1024 ** 3,
      part_bytes: 16 * 1024 ** 2,
      containers: ['mp4', 'mov'],
      thumbnail: { mime: 'image/jpeg', max_bytes: 262_144, min_side: 16, max_side: 640 },
    },
    can: { upload: true, submit: uploaded === ads.length && ads.length > 0, release: false },
    retired_ads: [],
    ...overrides,
    ads,
  }
}

/**
 * PL-7.2 — a wave's deliverables: Lucia (SK) with job A (her own editor's: 3 ads, V2 on ad 1 with a thumbnail link, V1 on ad 2
 * without, ad 3 empty) and Martin with job B (another editor's: 1 ad, V1, no link and `can_open` false for an editor).
 */
export function deliverables(overrides: Partial<EditingDeliverables> = {}): EditingDeliverables {
  return {
    wave: { id: '01WAVE0000000000000000000A', name: 'Wave 7' },
    read_only: false,
    creators: [
      {
        creator: { name: 'Lucia Horváthová', market: { id: 'M', name: 'Slovakia', code: 'SK' } },
        jobs: [
          {
            id: 'JOBA',
            state: 'editing',
            round: 0,
            script_number: 1,
            script_removed: false,
            editor: { id: 'ED', name: 'Marco Silva' },
            counts: { ...COUNTS0, total: 3, empty: 1, uploaded: 2 },
            can_open: true,
            ads: [
              {
                id: 'ADA1',
                position: 1,
                code: 'A',
                state: 'uploaded',
                current_version: {
                  id: 'VA1',
                  number: 2,
                  thumbnail: true,
                  thumbnail_url: 'https://media.example.test/t1.jpg',
                },
              },
              {
                id: 'ADA2',
                position: 2,
                code: 'B',
                state: 'uploaded',
                current_version: { id: 'VA2', number: 1, thumbnail: false, thumbnail_url: null },
              },
              { id: 'ADA3', position: 3, code: 'C', state: 'empty', current_version: null },
            ],
          },
        ],
      },
      {
        creator: { name: 'Martin Kováč', market: null },
        jobs: [
          {
            id: 'JOBB',
            state: 'in_review',
            round: 0,
            script_number: 2,
            script_removed: false,
            editor: { id: 'ED2', name: 'Sara Ionescu' },
            counts: { ...COUNTS0, total: 1, in_review: 1 },
            can_open: false,
            ads: [
              {
                id: 'ADB1',
                position: 1,
                code: 'A',
                state: 'in_review',
                current_version: { id: 'VB1', number: 1, thumbnail: true, thumbnail_url: null },
              },
            ],
          },
        ],
      },
    ],
    counts: {
      ...COUNTS0,
      total: 4,
      empty: 1,
      uploaded: 2,
      in_review: 1,
      jobs: 2,
      jobs_in_review: 1,
      jobs_changes_requested: 0,
      jobs_approved: 0,
      creators: 2,
    },
    ready_for_client: false,
    not_ready_reason: 'not_all_approved',
    approved_of_total: { approved: 0, total: 4 },
    ...overrides,
  }
}

/* PL-7.3 — the review player and the revision round. */

export function reviewVersion(overrides: Partial<EditingReviewVersion> = {}): EditingReviewVersion {
  return {
    id: 'V1',
    number: 1,
    current: true,
    uploaded_at: '2026-10-15T09:00:00Z',
    uploaded_by: { id: 'ED', name: 'Marco Silva' },
    duration_ms: 19_000,
    width: 1080,
    height: 1920,
    container: 'mp4',
    comment_count: 0,
    thumbnail_url: null,
    ...overrides,
  }
}

export function reviewComment(overrides: Partial<EditingComment> = {}): EditingComment {
  return {
    id: 'C1',
    at_ms: 4_200,
    body: 'Cut the pause here.',
    drawing: null,
    removed: false,
    author_kind: 'agency',
    author: { id: 'U1', name: 'Jess Brown', is_editor: false },
    mine: false,
    done: false,
    round: 0,
    edited_at: null,
    created_at: '2026-10-16T09:00:00Z',
    can: { edit: false, remove: false, tick: false, reply: false },
    replies: [],
    ...overrides,
  }
}

/** PL-7.3 walk C2: one version's comments, as `versions/{v}/comments` answers. */
export function versionComments(
  comments: EditingComment[] = [],
  version: Partial<EditingVersionComments['version']> = {},
): EditingVersionComments {
  return {
    version: { id: 'V1', number: 1, current: false, duration_ms: 19_000, ...version },
    comments,
  }
}

/** PL-7.3 walk C1: a reply under a comment. */
export function reviewReply(overrides: Partial<EditingReply> = {}): EditingReply {
  return {
    id: 'R1',
    body: 'Done, see V2.',
    removed: false,
    author_kind: 'agency',
    author: { id: 'U9', name: 'Edna Editor', is_editor: true },
    mine: false,
    edited_at: null,
    created_at: '2026-10-16T10:00:00Z',
    can: { edit: false, remove: false },
    ...overrides,
  }
}

export function reviewAd(overrides: Partial<EditingReviewAd> = {}): EditingReviewAd {
  const versions = overrides.versions ?? [reviewVersion()]
  return {
    id: 'AD1',
    position: 1,
    code: 'A',
    state: 'in_review',
    changed_since_upload: false,
    current_version: versions[0]?.id ?? null,
    decisions: [],
    shown_version: versions[0]?.id ?? null,
    comments: [],
    can: { decide: true, comment: true },
    ...overrides,
    versions,
  }
}

/** A job in review: ad 1 (V1, two comments), ad 2 (V1, none). */
export function review(overrides: Partial<EditingReview> = {}): EditingReview {
  const ads = overrides.ads ?? [
    reviewAd({
      versions: [reviewVersion({ comment_count: 2 })],
      comments: [
        reviewComment({ id: 'C2', at_ms: 9_100, body: 'Logo too small.' }),
        reviewComment({
          id: 'C1',
          drawing: {
            v: 1,
            shapes: [
              {
                type: 'rect',
                color: 'red',
                width: 2,
                points: [
                  [0.1, 0.1],
                  [0.5, 0.4],
                ],
              },
            ],
          },
        }),
      ],
    }),
    reviewAd({ id: 'AD2', position: 2, code: 'B', versions: [reviewVersion({ id: 'V2B' })] }),
  ]
  return {
    job: {
      id: '01JOB00000000000000000000A',
      state: 'in_review',
      round: 0,
      revision: 3,
      script_number: 1,
      creator: { name: 'Lucia Horváthová' },
      editor: { id: 'ED', name: 'Marco Silva' },
      script_changed_at: null,
    },
    round: null,
    counts: { ...COUNTS0, total: ads.length, in_review: ads.length },
    ready_for_client: false,
    can: { decide: true },
    ...overrides,
    ads,
  }
}

export function revisionAd(overrides: Partial<EditingRevisionAd> = {}): EditingRevisionAd {
  return {
    id: 'AD1',
    position: 1,
    code: 'A',
    state: 'changes_requested',
    in_round: true,
    fixed: false,
    current_version: { id: 'V1', number: 1 },
    sent_back_version: { id: 'V1', number: 1 },
    note: 'Faster start, please.',
    decided_by: { id: 'U1', name: 'Jess Brown' },
    decided_at: '2026-10-16T10:00:00Z',
    comments: [],
    ...overrides,
  }
}

/** A round open on a job: ad 1 sent back with two comments (one ticked), ad 2 approved. */
export function revisions(overrides: Partial<EditingRevisions> = {}): EditingRevisions {
  return {
    job: { ...review().job, state: 'changes_requested', round: 1 },
    round: {
      number: 1,
      state: 'open',
      reason: 'changes_requested',
      opened_at: '2026-10-16T10:00:00Z',
      opened_by: { id: 'U1', name: 'Jess Brown' },
      resubmitted_at: null,
    },
    ads: [
      revisionAd({
        comments: [
          reviewComment({
            id: 'C1',
            can: { edit: false, remove: false, tick: true, reply: false },
          }),
          reviewComment({
            id: 'C2',
            at_ms: 9_100,
            body: 'Logo too small.',
            done: true,
            can: { edit: false, remove: false, tick: true, reply: false },
          }),
        ],
      }),
      revisionAd({
        id: 'AD2',
        position: 2,
        code: 'B',
        state: 'approved',
        in_round: false,
        note: null,
        sent_back_version: null,
        current_version: { id: 'V2B', number: 1 },
      }),
    ],
    fixed: { fixed: 0, of: 1 },
    can: { upload: true, resubmit: false },
    ...overrides,
  }
}
