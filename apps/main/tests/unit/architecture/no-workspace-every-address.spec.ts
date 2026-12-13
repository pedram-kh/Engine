/**
 * PL-7.1 walk fix (A1, Pedram's ruling 2026-12-08) — the route-walking test. Every route of the real route table that needs a
 * sign-in is run through the real guard chain (`runGuards`) with the real agency store:
 *
 *   - a REMOVED member (an agency user whose `/me` lists no membership any more; the role they had is invisible after removal, so
 *     each of the four roles is the same case and is run once each to say so) is sent to the plain no-workspace page from EVERY
 *     such address: every agency-shell route, every editor route, the two-step pages and the onboarding and creator routes;
 *   - the positive control: an ACTIVE member of each role reaches no such redirect on any agency or editor route (they get the page,
 *     the editor wall, their home or the two-step prompt, as before the fix);
 *   - the no-workspace page itself opens for the removed member and sends an active member home.
 *
 * Before the fix the removed member passed every agency-shell route (the walk finding).
 */
import { createPinia, setActivePinia } from 'pinia'
import type { RouteLocationNormalized, RouteRecordRaw } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { runGuards } from '@/core/router'
import type { AuthStore } from '@/core/router/guards'
import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { routes } from '@/modules/auth/routes'

const ROLES = ['agency_admin', 'agency_manager', 'agency_staff', 'agency_editor'] as const

interface Flat {
  name: string
  path: string
  meta: RouteRecordRaw['meta']
}

function flatten(records: RouteRecordRaw[], parent = ''): Flat[] {
  return records.flatMap((r) => {
    const path = r.path.startsWith('/') ? r.path : `${parent}/${r.path}`
    const own: Flat[] =
      typeof r.name === 'string' && r.meta?.guards !== undefined
        ? [{ name: r.name, path, meta: r.meta }]
        : []
    return [...own, ...flatten(r.children ?? [], path)]
  })
}

const ALL = flatten(routes)
const SIGNED_IN = ALL.filter(
  (r) => (r.meta?.guards ?? []).includes('requireAuth') && r.name !== 'workspace.none',
)
const SHELLS = ALL.filter((r) => r.meta?.layout === 'agency' || r.meta?.layout === 'editor')

function to(r: Flat): RouteLocationNormalized {
  const fullPath = r.path.replace(/:([A-Za-z]+)/g, '01TESTPARAM')
  return {
    name: r.name,
    path: fullPath,
    fullPath,
    params: {},
    query: {},
    hash: '',
    matched: [],
    meta: r.meta ?? {},
    redirectedFrom: undefined,
  } as unknown as RouteLocationNormalized
}

function store(userType: string): AuthStore {
  return {
    user: {
      id: '01U',
      type: 'user',
      attributes: { user_type: userType, two_factor_enabled: false },
    },
    bootstrapStatus: 'ready',
    mfaEnrollmentRequired: false,
    isMfaEnrolled: false,
    isMfaExempt: false,
    bootstrap: vi.fn(async () => undefined),
  } as unknown as AuthStore
}

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
})

describe('no workspace: every signed-in address (walk fix A1)', () => {
  it('walks a real, non-trivial route table', () => {
    // PL-7.2: 37 agency routes (waves.deliverables) and 9 editor routes (editor.job.upload, editor.deliverables).
    // PL-7.3: 38 agency routes (waves.editing.review); PL-8: 39 (waves.client-batch); R.6.2: 40 (waves.client-batch.ad);
    // PL-8X: 41 (waves.progress).
    expect(SHELLS.filter((r) => r.meta?.layout === 'agency').length).toBe(41)
    // PL-7.3: 11 editor routes (editor.revisions, editor.job.revisions).
    expect(SHELLS.filter((r) => r.meta?.layout === 'editor').length).toBe(11)
    expect(SIGNED_IN.length).toBeGreaterThan(SHELLS.length)
  })

  it.each(ROLES)(
    'a removed %s is sent to the no-workspace page from every signed-in address',
    async () => {
      useAgencyStore().initFromUser([])
      const from = to(ALL[0] as Flat)
      for (const r of SIGNED_IN) {
        const result = await runGuards(to(r), from, store('agency_user') as never)
        expect(result, `${r.name} (${r.path})`).toEqual({ name: 'workspace.none' })
      }
    },
  )

  it.each(ROLES)(
    'an ACTIVE %s is never sent to the no-workspace page from an agency or editor address (positive control)',
    async (role) => {
      useAgencyStore().initFromUser([{ agency_id: '01AG', agency_name: 'Acme', role }])
      const from = to(ALL[0] as Flat)
      let reached = 0
      for (const r of SHELLS) {
        const result = await runGuards(to(r), from, store('agency_user') as never)
        expect(result, `${r.name}`).not.toEqual({ name: 'workspace.none' })
        if (result === null) reached += 1
      }
      // Each role reaches some pages of its own (editors: the editor workspace; others: the agency pages).
      expect(reached).toBeGreaterThan(0)
    },
  )

  it('the no-workspace page opens for the removed member and sends an active member home', async () => {
    const page = ALL.find((r) => r.name === 'workspace.none') as Flat
    expect(page.meta?.layout).toBe('auth')
    const from = to(ALL[0] as Flat)

    useAgencyStore().initFromUser([])
    expect(await runGuards(to(page), from, store('agency_user') as never)).toBeNull()

    useAgencyStore().initFromUser([
      { agency_id: '01AG', agency_name: 'Acme', role: 'agency_editor' },
    ])
    expect(await runGuards(to(page), from, store('agency_user') as never)).toEqual({
      name: 'app.dashboard',
    })
  })
})
