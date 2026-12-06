/**
 * Typed wrapper for the client-access endpoints on a brand (PL-4.1).
 *
 * Endpoint prefix: /api/v1/agencies/{agency}/brands/{brand}/client-access. Behind `portal_enabled` (404 while off).
 */

import { http } from '@/core/api'

export type ClientPersonStatus = 'invited' | 'active' | 'removed'

export interface ClientPersonResource {
  id: string
  type: 'client_people'
  attributes: {
    name: string
    email: string
    status: ClientPersonStatus
    invited_at: string | null
    activated_at: string | null
    last_sign_in_at: string | null
    removed_at: string | null
    /** PL-6X.2: only on a person another client person added (flag on); absent means "not added by a client". */
    added_by_client?: true
    /** The inviting person's id, null for "a former client contact"; only with `added_by_client`. */
    invited_by?: string | null
  }
}

export interface ClientAccessList {
  data: ClientPersonResource[]
  meta: { total: number; portal_url: string | null; portal_configured?: boolean }
}

function base(agencyId: string, brandId: string): string {
  return `/agencies/${agencyId}/brands/${brandId}/client-access`
}

export const clientAccessApi = {
  list(agencyId: string, brandId: string): Promise<ClientAccessList> {
    return http.get<ClientAccessList>(base(agencyId, brandId))
  },
  add(
    agencyId: string,
    brandId: string,
    payload: { name: string; email: string },
  ): Promise<{ data: ClientPersonResource }> {
    return http.post<{ data: ClientPersonResource }>(`${base(agencyId, brandId)}/people`, payload)
  },
  resend(agencyId: string, brandId: string, id: string): Promise<{ data: ClientPersonResource }> {
    return http.post<{ data: ClientPersonResource }>(
      `${base(agencyId, brandId)}/people/${id}/resend`,
    )
  },
  restore(agencyId: string, brandId: string, id: string): Promise<{ data: ClientPersonResource }> {
    return http.post<{ data: ClientPersonResource }>(
      `${base(agencyId, brandId)}/people/${id}/restore`,
    )
  },
  removeAccess(
    agencyId: string,
    brandId: string,
    id: string,
  ): Promise<{ data: ClientPersonResource }> {
    return http.delete<{ data: ClientPersonResource }>(
      `${base(agencyId, brandId)}/people/${id}/access`,
    )
  },
  /** Resolves on 204. */
  delete(agencyId: string, brandId: string, id: string): Promise<void> {
    return http.delete<void>(`${base(agencyId, brandId)}/people/${id}`)
  },
}
