/**
 * Typed wrapper for the editing endpoints (PL-7.1).
 *
 * Endpoint prefix: /api/v1/agencies/{agency}/editing. Behind `editing_enabled` (404 `not_found` while off). Every refusal carries a
 * stable code (`editing.already_taken`, `editing.stale`, …) that the screens turn into a plain sentence (`editingErrors.ts`).
 */

import type {
  EditingAdsPage,
  EditingAdUploadResume,
  EditingAdUploadStart,
  EditingAdVersionDone,
  EditingComment,
  EditingCommentCreated,
  EditingReply,
  EditingReplyCreated,
  EditingDeliverables,
  EditingDrawing,
  EditingJob,
  EditingJobCounts,
  EditingJobRow,
  EditingKitFile,
  EditingKitUploadStart,
  EditingLink,
  EditingMessage,
  EditingReview,
  EditingRevisions,
  EditingSpec,
  EditingSpecPayload,
  EditingVersionComments,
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

  /** Staging walk part 4: one held job goes to the pool. */
  release(agencyId: string, jobId: string, revision: number): Promise<EditingJob> {
    return data(
      http.post<Data<EditingJob>>(`${base(agencyId)}/jobs/${jobId}/release`, { revision }),
    )
  },

  /** The held jobs the person saw, by id: a job that was held later is not given out unseen. */
  releaseMany(
    agencyId: string,
    waveId: string,
    jobIds: string[],
  ): Promise<{ released: number; passed_over: number }> {
    return data(
      http.post<Data<{ released: number; passed_over: number }>>(
        `${base(agencyId)}/waves/${waveId}/release`,
        { jobs: jobIds },
      ),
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

  // PL-7.2 — final ads.

  /** The job's upload page (the ads are made on the first read). */
  ads(agencyId: string, jobId: string): Promise<EditingAdsPage> {
    return data(http.get<Data<EditingAdsPage>>(`${base(agencyId)}/jobs/${jobId}/ads`))
  },

  adStart(
    agencyId: string,
    adId: string,
    payload: {
      size: number
      filename: string | null
      mime: string | null
      last_modified: number | null
    },
  ): Promise<EditingAdUploadStart> {
    return data(
      http.post<Data<EditingAdUploadStart>>(`${base(agencyId)}/ads/${adId}/uploads`, payload),
    )
  },

  adParts(
    agencyId: string,
    uploadId: string,
    parts: number[],
  ): Promise<{ parts: Array<{ number: number; bytes: number; url: string }>; expires_in: number }> {
    return data(
      http.post<
        Data<{ parts: Array<{ number: number; bytes: number; url: string }>; expires_in: number }>
      >(`${base(agencyId)}/ad-uploads/${uploadId}/parts`, { parts }),
    )
  },

  adResume(agencyId: string, uploadId: string): Promise<EditingAdUploadResume> {
    return data(http.get<Data<EditingAdUploadResume>>(`${base(agencyId)}/ad-uploads/${uploadId}`))
  },

  adComplete(
    agencyId: string,
    uploadId: string,
    reported: {
      reported_width: number | null
      reported_height: number | null
      reported_duration_ms: number | null
    },
  ): Promise<EditingAdVersionDone> {
    return data(
      http.post<Data<EditingAdVersionDone>>(
        `${base(agencyId)}/ad-uploads/${uploadId}/complete`,
        reported,
      ),
    )
  },

  adAbort(agencyId: string, uploadId: string): Promise<unknown> {
    return http.delete(`${base(agencyId)}/ad-uploads/${uploadId}`)
  },

  thumbnailStart(
    agencyId: string,
    versionId: string,
    size: number,
  ): Promise<{ thumbnail: string; url: string; bytes: number; expires_in: number }> {
    return data(
      http.post<Data<{ thumbnail: string; url: string; bytes: number; expires_in: number }>>(
        `${base(agencyId)}/versions/${versionId}/thumbnail`,
        { size },
      ),
    )
  },

  thumbnailComplete(agencyId: string, versionId: string): Promise<unknown> {
    return http.post(`${base(agencyId)}/versions/${versionId}/thumbnail/complete`, {})
  },

  /** An inline link to play a version in the page (15 minutes). */
  play(agencyId: string, versionId: string): Promise<{ url: string; expires_in: number }> {
    return data(
      http.post<Data<{ url: string; expires_in: number }>>(
        `${base(agencyId)}/versions/${versionId}/play`,
        {},
      ),
    )
  },

  /** A download link (attachment, 5 minutes; the server records the download). */
  download(agencyId: string, versionId: string): Promise<{ url: string; expires_in: number }> {
    return data(
      http.post<Data<{ url: string; expires_in: number }>>(
        `${base(agencyId)}/versions/${versionId}/download`,
        {},
      ),
    )
  },

  submit(agencyId: string, jobId: string): Promise<EditingAdsPage> {
    return data(http.post<Data<EditingAdsPage>>(`${base(agencyId)}/jobs/${jobId}/submit`, {}))
  },

  deliverables(agencyId: string, waveId: string): Promise<EditingDeliverables> {
    return data(
      http.get<Data<EditingDeliverables>>(`${base(agencyId)}/waves/${waveId}/deliverables`),
    )
  },

  // PL-7.3 — the review player and the revision round.

  /** The job's ads with their versions, decisions and the comments of the current version (or of `version`, for its ad). */
  review(agencyId: string, jobId: string, version?: string): Promise<EditingReview> {
    const q = version === undefined ? '' : `?version=${encodeURIComponent(version)}`
    return data(http.get<Data<EditingReview>>(`${base(agencyId)}/jobs/${jobId}/review${q}`))
  },

  revisions(agencyId: string, jobId: string): Promise<EditingRevisions> {
    return data(http.get<Data<EditingRevisions>>(`${base(agencyId)}/jobs/${jobId}/revisions`))
  },

  resubmit(agencyId: string, jobId: string): Promise<EditingRevisions> {
    return data(http.post<Data<EditingRevisions>>(`${base(agencyId)}/jobs/${jobId}/resubmit`, {}))
  },

  versionComments(agencyId: string, versionId: string): Promise<EditingVersionComments> {
    return data(
      http.get<Data<EditingVersionComments>>(`${base(agencyId)}/versions/${versionId}/comments`),
    )
  },

  addComment(
    agencyId: string,
    versionId: string,
    payload: { at_ms: number; body: string; drawing: EditingDrawing | null; request_id: string },
  ): Promise<EditingCommentCreated> {
    return data(
      http.post<Data<EditingCommentCreated>>(
        `${base(agencyId)}/versions/${versionId}/comments`,
        payload,
      ),
    )
  },

  editComment(
    agencyId: string,
    commentId: string,
    payload: { body: string; drawing: EditingDrawing | null },
  ): Promise<EditingComment> {
    return data(
      http.patch<Data<EditingComment>>(`${base(agencyId)}/comments/${commentId}`, payload),
    )
  },

  /** PL-7.3 walk C1: a reply under a comment (text only; edit and remove use editComment and removeComment with no drawing). */
  addReply(
    agencyId: string,
    commentId: string,
    payload: { body: string; request_id: string },
  ): Promise<EditingReplyCreated> {
    return data(
      http.post<Data<EditingReplyCreated>>(
        `${base(agencyId)}/comments/${commentId}/replies`,
        payload,
      ),
    )
  },

  editReply(agencyId: string, replyId: string, body: string): Promise<EditingReply> {
    return data(
      http.patch<Data<EditingReply>>(`${base(agencyId)}/comments/${replyId}`, {
        body,
        drawing: null,
      }),
    )
  },

  removeComment(agencyId: string, commentId: string): Promise<unknown> {
    return http.delete(`${base(agencyId)}/comments/${commentId}`)
  },

  tick(agencyId: string, commentId: string, done: boolean): Promise<EditingComment> {
    const url = `${base(agencyId)}/comments/${commentId}/done`
    return data(
      done ? http.post<Data<EditingComment>>(url, {}) : http.delete<Data<EditingComment>>(url),
    )
  },

  approve(agencyId: string, adId: string, versionId: string): Promise<EditingReview> {
    return data(
      http.post<Data<EditingReview>>(`${base(agencyId)}/ads/${adId}/approve`, {
        version: versionId,
      }),
    )
  },

  askForChanges(
    agencyId: string,
    adId: string,
    versionId: string,
    note: string | null,
  ): Promise<EditingReview> {
    return data(
      http.post<Data<EditingReview>>(`${base(agencyId)}/ads/${adId}/changes`, {
        version: versionId,
        note,
      }),
    )
  },
}
