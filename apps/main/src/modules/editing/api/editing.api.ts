/**
 * Typed wrapper for the editing endpoints (PL-7.1).
 *
 * Endpoint prefix: /api/v1/agencies/{agency}/editing. Behind `editing_enabled` (404 `not_found` while off). Every refusal carries a
 * stable code (`editing.already_taken`, `editing.stale`, …) that the screens turn into a plain sentence (`editingErrors.ts`).
 */

import type {
  EditingJob,
  EditingJobCounts,
  EditingJobRow,
  EditingKitFile,
  EditingKitUploadStart,
  EditingLink,
  EditingMessage,
  EditingSpec,
  EditingSpecPayload,
} from '@catalyst/api-client'
import { http } from '@/core/api'

export type EditingScope = 'mine' | 'pool' | 'all'

interface Data<T> {
  data: T
}

function base(agencyId: string): string {
  return `/agencies/${agencyId}/editing`
}

async function data<T>(p: Promise<Data<T>>): Promise<T> {
  return (await p).data
}

export const editingApi = {
  jobs(agencyId: string, scope: EditingScope, waveId?: string): Promise<EditingJobRow[]> {
    const q = new URLSearchParams({ scope })
    if (waveId !== undefined) q.set('wave', waveId)
    return data(http.get<Data<EditingJobRow[]>>(`${base(agencyId)}/jobs?${q.toString()}`))
  },

  counts(agencyId: string): Promise<EditingJobCounts> {
    return data(http.get<Data<EditingJobCounts>>(`${base(agencyId)}/jobs/counts`))
  },

  job(agencyId: string, jobId: string): Promise<EditingJob> {
    return data(http.get<Data<EditingJob>>(`${base(agencyId)}/jobs/${jobId}`))
  },

  claim(agencyId: string, jobId: string): Promise<EditingJob> {
    return data(http.post<Data<EditingJob>>(`${base(agencyId)}/jobs/${jobId}/claim`, {}))
  },

  assign(agencyId: string, jobId: string, editorId: string, revision: number): Promise<EditingJob> {
    return data(
      http.post<Data<EditingJob>>(`${base(agencyId)}/jobs/${jobId}/assign`, {
        editor: editorId,
        revision,
      }),
    )
  },

  unassign(agencyId: string, jobId: string, revision: number): Promise<EditingJob> {
    return data(
      http.post<Data<EditingJob>>(`${base(agencyId)}/jobs/${jobId}/unassign`, { revision }),
    )
  },

  saveNotes(
    agencyId: string,
    jobId: string,
    notes: string | null,
    revision: number,
  ): Promise<EditingJob> {
    return data(
      http.put<Data<EditingJob>>(`${base(agencyId)}/jobs/${jobId}/notes`, { notes, revision }),
    )
  },

  saveDue(
    agencyId: string,
    jobId: string,
    dueOn: string | null,
    revision: number,
  ): Promise<EditingJob> {
    return data(
      http.put<Data<EditingJob>>(`${base(agencyId)}/jobs/${jobId}/due`, {
        due_on: dueOn,
        revision,
      }),
    )
  },

  /** Short links (five minutes, attachment) for up to five files of this job, asked for just before each download. */
  footageLinks(agencyId: string, jobId: string, fileIds: string[]): Promise<EditingLink[]> {
    return data(
      http.post<Data<EditingLink[]>>(`${base(agencyId)}/jobs/${jobId}/footage/links`, {
        files: fileIds,
      }),
    )
  },

  messages(agencyId: string, jobId: string): Promise<EditingMessage[]> {
    return data(http.get<Data<EditingMessage[]>>(`${base(agencyId)}/jobs/${jobId}/messages`))
  },

  postMessage(
    agencyId: string,
    jobId: string,
    body: string,
    requestId: string,
  ): Promise<EditingMessage> {
    return data(
      http.post<Data<EditingMessage>>(`${base(agencyId)}/jobs/${jobId}/messages`, {
        body,
        request_id: requestId,
      }),
    )
  },

  removeMessage(agencyId: string, jobId: string, messageId: string): Promise<unknown> {
    return http.delete(`${base(agencyId)}/jobs/${jobId}/messages/${messageId}`)
  },

  spec(agencyId: string, waveId: string): Promise<EditingSpec> {
    return data(http.get<Data<EditingSpec>>(`${base(agencyId)}/waves/${waveId}/settings`))
  },

  saveSpec(agencyId: string, waveId: string, payload: EditingSpecPayload): Promise<EditingSpec> {
    return data(http.put<Data<EditingSpec>>(`${base(agencyId)}/waves/${waveId}/settings`, payload))
  },

  kit(agencyId: string, brandId: string): Promise<EditingKitFile[]> {
    return data(http.get<Data<EditingKitFile[]>>(`${base(agencyId)}/brands/${brandId}/kit`))
  },

  kitStart(
    agencyId: string,
    brandId: string,
    payload: { filename: string; size: number; mime: string | null; kind: string },
  ): Promise<EditingKitUploadStart> {
    return data(
      http.post<Data<EditingKitUploadStart>>(
        `${base(agencyId)}/brands/${brandId}/kit/uploads`,
        payload,
      ),
    )
  },

  kitParts(
    agencyId: string,
    uploadId: string,
    parts: number[],
  ): Promise<{ parts: Array<{ number: number; bytes: number; url: string }>; expires_in: number }> {
    return data(
      http.post<
        Data<{ parts: Array<{ number: number; bytes: number; url: string }>; expires_in: number }>
      >(`${base(agencyId)}/kit/uploads/${uploadId}/parts`, { parts }),
    )
  },

  kitComplete(agencyId: string, uploadId: string): Promise<EditingKitFile> {
    return data(
      http.post<Data<EditingKitFile>>(`${base(agencyId)}/kit/uploads/${uploadId}/complete`, {}),
    )
  },

  kitAbort(agencyId: string, uploadId: string): Promise<unknown> {
    return http.delete(`${base(agencyId)}/kit/uploads/${uploadId}`)
  },

  kitRemove(agencyId: string, fileId: string): Promise<unknown> {
    return http.delete(`${base(agencyId)}/kit/${fileId}`)
  },

  kitLink(agencyId: string, fileId: string): Promise<EditingLink> {
    return data(http.post<Data<EditingLink>>(`${base(agencyId)}/kit/${fileId}/link`, {}))
  },
}
