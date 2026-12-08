/**
 * PL-7.1 walk fix (A1, Pedram's ruling 2026-12-08) — a person removed from their agency while a page is open.
 *
 * The API reads the membership again on every agency request (`tenancy.agency`) and answers a plain 404 to a non-member, so the
 * page's next request is refused and returns no agency data. The SPA's own copy of the memberships (from `/me`) is only read at
 * sign-in or reload, so without this policy the open page would stay in the agency (or editor) layout until a reload.
 *
 * When a request under the CURRENT agency (`/agencies/<current>/…`) answers 404, this policy asks `/me` once. If the current agency
 * is still in the list, nothing changes (a 404 for a missing brand or job is ordinary). If it is gone, the new `/me` replaces the
 * stored one and the router goes to the plain "no workspace" page (or, for someone who still belongs to another agency, to the
 * agency home, whose guards pick the right place). One check at a time, and at most one per `MIN_INTERVAL_MS`, so a page whose
 * requests all fail does not ask `/me` over and over. Requests outside the current agency never trigger it, so pages that work
 * gain no request.
 */

import type { User } from '@catalyst/api-client'

export const MIN_INTERVAL_MS = 15_000

interface AgencySlice {
  currentAgencyId: string | null
}

interface AuthSlice {
  user: User | null
  setUser(next: User): void
}

interface RouterSlice {
  replace(to: { name: string }): Promise<unknown>
}

export interface MembershipLossPolicyDeps {
  getAgencyStore: () => Promise<AgencySlice>
  getAuthStore: () => Promise<AuthSlice>
  getRouter: () => Promise<RouterSlice>
  me: () => Promise<User>
  now?: () => number
}

/** True when `path` is a request under the agency `agencyId` (the API's tenant-scoped routes). */
export function isUnderAgency(path: string, agencyId: string): boolean {
  return path.startsWith(`/agencies/${agencyId}/`)
}

export function createMembershipLossPolicy(deps: MembershipLossPolicyDeps) {
  const now = deps.now ?? (() => Date.now())
  let lastCheck = Number.NEGATIVE_INFINITY
  let inFlight: Promise<void> | null = null

  return async (path: string): Promise<void> => {
    if (inFlight !== null) {
      return inFlight
    }
    const agencyStore = await deps.getAgencyStore()
    const agencyId = agencyStore.currentAgencyId
    if (agencyId === null || !isUnderAgency(path, agencyId)) {
      return
    }
    const at = now()
    if (at - lastCheck < MIN_INTERVAL_MS) {
      return
    }
    lastCheck = at

    inFlight = (async (): Promise<void> => {
      try {
        const authStore = await deps.getAuthStore()
        if (authStore.user === null) {
          return
        }
        const me = await deps.me()
        const memberships = me.relationships?.agency_memberships?.data ?? []
        if (memberships.some((m) => m.agency_id === agencyId)) {
          return
        }
        authStore.setUser(me)
        const noWorkspace = me.attributes.user_type !== 'creator' && memberships.length === 0
        const router = await deps.getRouter()
        await router.replace({ name: noWorkspace ? 'workspace.none' : 'app.dashboard' })
      } catch {
        // A failed check changes nothing: the page keeps showing the refusal it already got, and the next reload asks `/me`.
      } finally {
        inFlight = null
      }
    })()
    return inFlight
  }
}
