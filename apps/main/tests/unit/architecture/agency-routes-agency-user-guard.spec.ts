/**
 * Sprint 6 Chunk 1 (D-7) — source-inspection regression test that pins the
 * `requireAgencyUser` guard onto every agency-SHELL route.
 *
 * Defense-in-depth (#40 / Sprint 2 § 5.17): `guards.spec.ts` verifies the
 * guard's branching logic in isolation and `index.spec.ts` verifies the
 * dispatcher chains guards correctly. What's left is the registration step:
 * did anyone actually wire `requireAgencyUser` into the `meta.guards` chain of
 * every agency-shell route? A creator who navigates to `/brands` or `/roster`
 * by URL must be bounced — but only if the guard is declared on that route.
 *
 * This test inspects `apps/main/src/modules/auth/routes.ts` and asserts that
 * EVERY route with `layout: 'agency'` (the agency shell) carries
 * `requireAgencyUser`, ordered AFTER `requireAuth` (the guard assumes a
 * resolved user). The one documented exception — `accept-invitation`, a public
 * pre-auth landing on `layout: 'auth'` — is explicitly NOT agency-shell and so
 * is out of scope (and is asserted to NOT carry the guard).
 *
 * Like the MFA-guard arch-test, this reads `routes.ts` as a source file with
 * TypeScript-aware regex matching rather than importing the routes module
 * (Sprint 2 § 5.15: importing routes drags in Vuetify + Pinia + the full graph
 * for an assertion that should be cheap).
 */

import { promises as fs } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

const ROUTES_PATH = path.resolve(__dirname, '../../../src/modules/auth/routes.ts')

interface RouteShape {
  name: string
  layout: string | null
  guards: string[]
}

/**
 * Hand-rolled parser. We anchor on `name:` and scan forward to the next
 * `name:` (or the closing `]`), capturing the `layout:` and `guards:` from the
 * route's `meta` block (both appear after `name:` in every record here).
 */
async function parseRoutes(): Promise<RouteShape[]> {
  const source = await fs.readFile(ROUTES_PATH, 'utf8')
  const records: RouteShape[] = []
  // The block ends at the next `name:` or at a route table's own closing `]` (column 0). PL-7.1: a guard list that Prettier
  // wraps over several lines ends with an indented `]`, which must not end the block.
  const routeBlockPattern = /name:\s*'([a-zA-Z0-9._-]+)'[^]*?(?=(?:name:|\n\]))/g

  for (const match of source.matchAll(routeBlockPattern)) {
    const name = match[1] ?? ''
    const block = match[0]

    const layoutMatch = block.match(/layout:\s*'([a-z]+)'/)
    const layout = layoutMatch?.[1] ?? null

    const guardsMatch = block.match(/guards:\s*\[([^\]]*)\]/)
    const guardsRaw = guardsMatch?.[1] ?? ''
    const guards = Array.from(guardsRaw.matchAll(/'([a-zA-Z]+)'/g))
      .map((m) => m[1])
      .filter((g): g is string => typeof g === 'string')

    records.push({ name, layout, guards })
  }
  return records
}

describe('agency-shell routes — requireAgencyUser guard registration (Sprint 6 Chunk 1, D-7)', () => {
  it('pins the full set of agency-shell (layout: agency) routes', async () => {
    const routes = await parseRoutes()
    const agencyShell = routes
      .filter((r) => r.layout === 'agency')
      .map((r) => r.name)
      .sort()
    // The full agency shell. Adding a new agency-layout route without also
    // adding it here (and wiring the guard below) fails CI before merge — and
    // dropping the guard from one of these fails the next assertion.
    expect(agencyShell).toEqual([
      'agency-users.list',
      'app.dashboard',
      'brands.create',
      'brands.detail',
      'brands.edit',
      'brands.list',
      // PL-6X.1 — the client's questionnaire answers (Client files).
      'brands.questionnaire',
      // Sprint 8 Chunk 1 — campaigns (list / create / detail with tabs).
      'campaigns.create',
      'campaigns.detail',
      'campaigns.list',
      'creator-invitations.bulk',
      // Sprint 6.6a — the discovery read path (browse the global pool + the
      // public profile). New agency-shell routes; both carry requireAgencyUser.
      'discover.detail',
      'discover.list',
      // AH-091, chunk A — the agency Files library (upload/list/delete).
      'files.list',
      // AH-010b — the agency-shell relationship-messaging inbox + thread.
      'messages.assignment-thread',
      'messages.inbox',
      'messages.thread',
      // S11.0 Ch3a — the agency-shell notification archive (full paginated feed).
      'notifications',
      // S11.0 Ch3b — the agency-shell notification-preferences page.
      'notifications.preferences',
      'pools.create',
      'pools.detail',
      'pools.edit',
      'pools.list',
      'roster.detail',
      'roster.list',
      'settings',
      // PL-2.1 — the Strategy & Scripts workspace of a wave (the bare address redirects to USPs).
      'strategy.concepts',
      'strategy.creators',
      'strategy.index',
      'strategy.matrix',
      'strategy.personas',
      'strategy.preview',
      'strategy.scripts',
      'strategy.usps',
      // PL-8 Session B: one client batch of a wave.
      'waves.client-batch',
      // PL-8 walk R.6.2: one ad of a client batch.
      'waves.client-batch.ad',
      // PL-7.2 — the wave's deliverables.
      'waves.deliverables',
      // PL-1.1 — a wave of a brand.
      'waves.detail',
      // PL-7.1 (R4): the wave's Editing tab.
      'waves.editing',
      // PL-7.3: the review of one job.
      'waves.editing.review',
      // PL-8X: where the wave is.
      'waves.progress',
    ])
  })

  it('PL-7.1: every agency-shell route carries requireAgencyMember, after requireAgencyUser', async () => {
    const routes = await parseRoutes()
    const agencyShell = routes.filter((r) => r.layout === 'agency')
    // 35 at Part 1; 36 with the wave's Editing tab (`waves.editing`, Part 2); 37 with its deliverables (PL-7.2);
    // 38 with the review of one job (PL-7.3, `waves.editing.review`); 39 with one client batch (PL-8, `waves.client-batch`);
    // 40 with one ad of it (R.6.2, `waves.client-batch.ad`); 41 with the wave's Progress view (PL-8X, `waves.progress`).
    expect(agencyShell.length).toBe(41)

    for (const r of agencyShell) {
      const agencyUserIdx = r.guards.indexOf('requireAgencyUser')
      const notEditorIdx = r.guards.indexOf('requireAgencyMember')
      expect(
        notEditorIdx,
        `agency-shell route ${r.name} is missing requireAgencyMember`,
      ).toBeGreaterThan(-1)
      expect(
        agencyUserIdx,
        `route ${r.name} declares requireAgencyMember before requireAgencyUser`,
      ).toBeLessThan(notEditorIdx)
      expect(r.guards, `agency-shell route ${r.name} must not carry requireEditor`).not.toContain(
        'requireEditor',
      )
    }
  })

  it('PL-7.1: pins the editor workspace (layout: editor) and every route carries requireEditor after requireAuth', async () => {
    const routes = await parseRoutes()
    const editor = routes.filter((r) => r.layout === 'editor')
    expect(editor.map((r) => r.name).sort()).toEqual([
      'editor.deliverables',
      'editor.job',
      // PL-7.3: one job's revision round, and the list of rounds.
      'editor.job.revisions',
      'editor.job.upload',
      'editor.jobs',
      'editor.not-available',
      'editor.notifications',
      'editor.notifications.preferences',
      'editor.pool',
      'editor.revisions',
      'editor.settings',
    ])

    for (const r of editor) {
      const authIdx = r.guards.indexOf('requireAuth')
      const editorIdx = r.guards.indexOf('requireEditor')
      expect(editorIdx, `editor route ${r.name} is missing requireEditor`).toBeGreaterThan(-1)
      expect(authIdx, `editor route ${r.name} is missing requireAuth`).toBeGreaterThan(-1)
      expect(authIdx, `route ${r.name} declares requireEditor before requireAuth`).toBeLessThan(
        editorIdx,
      )
      expect(r.guards, `editor route ${r.name} must not carry requireAgencyMember`).not.toContain(
        'requireAgencyMember',
      )
    }
  })

  it('PL-7.1: no route outside the two shells carries either editor guard', async () => {
    const routes = await parseRoutes()
    for (const r of routes.filter((x) => x.layout !== 'agency' && x.layout !== 'editor')) {
      expect(r.guards, `${r.name} carries requireAgencyMember`).not.toContain('requireAgencyMember')
      expect(r.guards, `${r.name} carries requireEditor`).not.toContain('requireEditor')
    }
  })

  it('every agency-shell route carries requireAgencyUser, ordered after requireAuth', async () => {
    const routes = await parseRoutes()
    const agencyShell = routes.filter((r) => r.layout === 'agency')
    expect(agencyShell.length).toBeGreaterThan(0)

    for (const r of agencyShell) {
      const authIdx = r.guards.indexOf('requireAuth')
      const agencyUserIdx = r.guards.indexOf('requireAgencyUser')
      expect(
        agencyUserIdx,
        `agency-shell route ${r.name} is missing requireAgencyUser`,
      ).toBeGreaterThan(-1)
      expect(authIdx, `agency-shell route ${r.name} is missing requireAuth`).toBeGreaterThan(-1)
      expect(authIdx, `route ${r.name} declares requireAgencyUser before requireAuth`).toBeLessThan(
        agencyUserIdx,
      )
    }
  })

  it('the public accept-invitation landing does NOT carry requireAgencyUser (documented exception)', async () => {
    const routes = await parseRoutes()
    const acceptInvitation = routes.find((r) => r.name === 'accept-invitation')
    expect(acceptInvitation, 'accept-invitation route not found').toBeDefined()
    expect(acceptInvitation?.layout).toBe('auth')
    expect(acceptInvitation?.guards).not.toContain('requireAgencyUser')
  })
})
