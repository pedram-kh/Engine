/**
 * Typed wrapper for the file-request endpoints on a brand (PL-6X.2).
 *
 * Endpoint prefix: /api/v1/agencies/{agency}/brands/{brand}/file-requests. Behind `client_onboarding_enabled` (404 while off).
 */

import { http } from '@/core/api'

export type FileRequestStatus = 'open' | 'fulfilled' | 'withdrawn'

export interface FileRequestResource {
  id: string
  title: string
  status: FileRequestStatus
  requested_by: string | null
  requested_at: string
  fulfilled_at: string | null
  withdrawn_at: string | null
  /** Every file sent for a fulfilled request, oldest first: its name, the uploader's name (null: a former client contact) and whether it was deleted since. A fulfilled request can have several. */
  files: { id: string; name: string; uploaded_by: string | null; deleted: boolean }[]
}

function base(agencyId: string, brandId: string): string {
  return `/agencies/${agencyId}/brands/${brandId}/file-requests`
}

export const fileRequestsApi = {
  list(agencyId: string, brandId: string): Promise<{ data: FileRequestResource[] }> {
    return http.get<{ data: FileRequestResource[] }>(base(agencyId, brandId))
  },
  create(
    agencyId: string,
    brandId: string,
    payload: { title: string },
  ): Promise<{ data: FileRequestResource }> {
    return http.post<{ data: FileRequestResource }>(base(agencyId, brandId), payload)
  },
  withdraw(agencyId: string, brandId: string, id: string): Promise<{ data: FileRequestResource }> {
    return http.post<{ data: FileRequestResource }>(`${base(agencyId, brandId)}/${id}/withdraw`)
  },
}
