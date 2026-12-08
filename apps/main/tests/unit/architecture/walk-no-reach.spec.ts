/**
 * The "no reach" proof for the walk's list of pages new since the recorded pictures (Pedram's ruling of 2026-12-08).
 *
 * A page with no feature flag may be on `tools/walk/new-routes.mjs` only if no person the recorded walks open pages as can reach
 * it. The walk harness (`tools/walk/main.ts`) opens pages as one of three people, chosen by `?user=`:
 *
 *   - `agency`: an agency user who is an admin of one agency (the agency set);
 *   - `creator`: a creator with no agency (the creator set);
 *   - `none`: nobody signed in (the auth and error pages of both sets).
 *
 * The harness strips the guards, so this test runs the REAL guard chain (`runGuards`) for each of them, with the same user the
 * harness builds, on the page's address. Each must be sent away (to their own home or to sign-in) and never shown the page. The
 * positive control: a person with no workspace IS shown the page, so "shown" can be seen.
 */
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { createPinia, setActivePinia } from 'pinia'
import type { RouteLocationNormalized, RouteRecordRaw } from 'vue-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'

import { runGuards } from '@/core/router'
import type { AuthStore } from '@/core/router/guards'
import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { routes } from '@/modules/auth/routes'

const WALK = path.resolve(__dirname, '../../../tools/walk')

type Persona = 'agency' | 'creator' | 'none'

/** Where each walk person must end up instead of the page: their own home, or sign-in. */
const HOME: Record<Persona, string> = {
  agency: 'app.dashboard',
  creator: 'onboarding.welcome-back',
  none: 'auth.sign-in',
}

function find(records: RouteRecordRaw[], name: string): RouteRecordRaw | undefined {
  for (const r of records) {
    if (r.name === name) return r
    const inner = find(r.children ?? [], name)
    if (inner !== undefined) return inner
  }
  return undefined
}

function to(name: string): RouteLocationNormalized {
  const r = find(routes, name)
  if (r === undefined) throw new Error(`no route ${name}`)
  return {
    name,
    path: r.path,
    fullPath: r.path,
    params: {},
    query: {},
    hash: '',
    matched: [],
    meta: r.meta ?? {},
    redirectedFrom: undefined,
  } as unknown as RouteLocationNormalized
}

/** The user the walk harness signs in for `?user=<persona>` (as `tools/walk/main.ts` builds it), with the agency store set the same way. */
function signedInAs(persona: Persona | 'removed'): AuthStore {
  const memberships =
    persona === 'agency'
      ? [
          {
            agency_id: '01HWALKAGENCY000000000000',
            agency_name: 'Northwind',
            role: 'agency_admin' as const,
          },
        ]
      : []
  if (persona !== 'none') useAgencyStore().initFromUser(memberships)
  const user =
    persona === 'none'
      ? null
      : {
          id: '01HWALK000000000000000000',
          type: 'user',
          attributes: {
            user_type: persona === 'creator' ? 'creator' : 'agency_user',
            mfa_required: false,
            two_factor_enabled: true,
            mfa_exempt: false,
          },
          relationships: { agency_memberships: { data: memberships } },
        }
  return {
    user,
    bootstrapStatus: 'ready',
    mfaEnrollmentRequired: false,
    isMfaEnrolled: true,
    isMfaExempt: false,
    bootstrap: vi.fn(async () => undefined),
  } as unknown as AuthStore
}

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
})

describe('walk: a listed page with no flag is reached by no recorded walk person (ruling 2026-12-08)', () => {
  it('the recorded walks open pages as exactly agency, creator and signed out', () => {
    const walk = readFileSync(path.join(WALK, 'walk.mjs'), 'utf8')
    const used = new Set(
      [
        ...walk.matchAll(/user: '(\w+)'|'(none|creator|agency)' : '(none|creator|agency)'/g),
      ].flatMap((m) => [m[1], m[2], m[3]].filter((v): v is string => v !== undefined)),
    )
    expect([...used].sort()).toEqual(['agency', 'creator', 'none'])
    // the harness's agency person is an admin of one agency, its creator has no agency, and `none` signs nobody in
    const harness = readFileSync(path.join(WALK, 'main.ts'), 'utf8')
    expect(harness).toContain("role: 'agency_admin' as const")
    expect(harness).toContain("user_type: kind === 'creator' ? 'creator' : 'agency_user'")
    expect(harness).toContain("if (kind !== 'none') {")
  })

  it.each(['agency', 'creator', 'none'] as const)(
    'no reach: the walk person "%s" who opens /no-workspace is sent to their home or to sign-in, never shown the page',
    async (persona) => {
      const store = signedInAs(persona)
      const result = await runGuards(to('workspace.none'), to('auth.sign-in'), store as never)
      expect(result).not.toBeNull()
      expect((result as { name: string }).name).toBe(HOME[persona])
    },
  )

  it('positive control: a person with no workspace (a removed member) IS shown the page', async () => {
    const store = signedInAs('removed')
    const result = await runGuards(to('workspace.none'), to('auth.sign-in'), store as never)
    expect(result).toBeNull()
  })
})
