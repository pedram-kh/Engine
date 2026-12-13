/**
 * PL-8 Stage 2 Session B — the agency side of client ad review: batches sent to the brand, the brand's feedback, the client
 * conversation, Send to editor, Send again, and the brand's ad library.
 *
 * Endpoint prefix: /api/v1/agencies/{agency}/editing. Behind `client_ad_review_enabled` (404 `not_found` while off). Every refusal
 * carries a stable code (`batch.*`, `submission.*`, `job.round_open`, `editing.*`) that `clientReviewErrors.ts` turns into our words.
 * The shapes are the server's (`ClientAdBatches::present/read`, `ClientAdFeedback`, `ClientAdLibrary`), as listed in
 * docs/reviews/pl-8-2-review.md "What the screens stage needs from the API".
 */

import type { EditingReply } from '@catalyst/api-client'

import { http } from '@/core/api'

interface Data<T> {
  data: T
}

export type ClientDecision = 'approved' | 'changes_requested'

export interface ClientPerson {
  id: string
  name: string
}

export interface ClientBatchSubmission {
  id: string
  send_number: number
  submitted_at: string
  by: { name: string } | null
  counts: { approved: number; changes_requested: number; comments: number }
  forwarded_at: string | null
  forwarded_by: ClientPerson | null
  can_send_to_editor: boolean
}

/** R.6.5 (F5): what happens next with a batch, decided by the server (`ClientAdBatchProgress::forAgency`). */
export type ClientBatchStatus =
  | 'with_client'
  | 'feedback'
  | 'with_editor'
  | 'new_version'
  | 'send_again'
  | 'approved'
  | 'withdrawn'

export interface ClientBatchRow {
  id: string
  name: string
  state: 'sent' | 'withdrawn'
  status: ClientBatchStatus
  downloads_enabled: boolean
  note: string | null
  send_count: number
  revision: number
  sent_at: string
  sent_by: ClientPerson | null
  /** R.X.5: the newest "Send again"; null while only the first sending exists (and for one made before 2026-12-13). */
  last_sent_at?: string | null
  last_sent_by?: ClientPerson | null
  withdrawn_at: string | null
  withdrawn_by: ClientPerson | null
  item_count: number
  job_count: number
}

/** A version as the player needs it (R.6.2). */
export interface ClientAdVersion {
  id: string
  number: number
  duration_ms: number | null
  width: number | null
  height: number | null
  container: string | null
}

export interface ClientBatchItem {
  id: string
  label: string
  send_number: number
  job: string | null
  ad: string | null
  creator: { name: string | null }
  sent_version: ClientAdVersion | null
  current_version: ClientAdVersion | null
  /** R.6.2: the client's changes on this ad wait for "Send to editor", so the team may write to the editor on the sent version now. */
  internal_open: boolean
  newer_version: boolean
  thumbnail_url: string | null
  in_sending: boolean
  client_decision: ClientDecision | null
  /** R.5.14: the ad was retired; the client no longer sees this item and it does not count. */
  retired: boolean
  /** R.5.13: the hook words changed after this cut was sent. */
  hook_changed: boolean
}

export interface ClientBatch extends ClientBatchRow {
  client_approved: boolean
  items: ClientBatchItem[]
  submissions: ClientBatchSubmission[]
}

export interface ClientBatchList {
  wave: { id: string; name: string }
  batches: ClientBatchRow[]
}

export interface ClientFeedbackItem {
  item: string
  label: string
  job: string | null
  ad: string | null
  creator: { name: string | null }
  version_number: number | null
  /** The cut the client judged in this sending. */
  sent_version: ClientAdVersion | null
  decision: ClientDecision | null
  note: string | null
  by: { name: string } | null
  comment_count: number
}

export interface ClientFeedbackSubmission extends ClientBatchSubmission {
  items: ClientFeedbackItem[]
}

export interface ClientFeedback {
  batch: { id: string; name: string; state: 'sent' | 'withdrawn'; send_count: number }
  submissions: ClientFeedbackSubmission[]
}

/** `name` is null once the person is gone (a deleted client contact, a former team member). */
export type ClientCommentAuthor =
  | { kind: 'client'; name: string | null }
  | { kind: 'agency'; id: string | null; name: string | null }

export interface ClientCommentReply {
  id: string
  body: string | null
  removed: boolean
  created_at: string
  author: ClientCommentAuthor
}

export interface ClientComment extends ClientCommentReply {
  at_ms: number | null
  drawing: unknown
  forwarded: boolean
  replies: ClientCommentReply[]
  /** R.X.9: the editor marked it as done. The client never receives this. */
  done?: boolean
  /** R.X.10, R.X.19: the editor's questions under this comment and the team's answers. Internal: the client never receives them. */
  internal_replies?: EditingReply[]
  /** R.X.19: may the team answer the editor here? (they asked, and the round still takes replies) */
  can?: { answer_editor: boolean }
}

/** `editor`: who reads what the team writes to the editor; null while the job has no editor. */
export interface ClientConversation {
  comments: ClientComment[]
  editor?: { name: string } | null
}

export interface ClientLibraryItem {
  id: string
  label: string
  wave: { id: string; name: string }
  /** `id`: the creator's place in the wave (the folder), so two creators of one name stay apart. */
  creator: { id: string; name: string | null }
  version: { number: number; duration_ms: number | null }
  thumbnail_url: string | null
  approved_in: { batch: { id: string; name: string } }
  downloadable: boolean
}

export interface ClientLibrary {
  brand: { id: string; name: string }
  items: ClientLibraryItem[]
}

/**
 * R.6.9 (F9) "Preview as client": the portal's own payload (the same builders on the server), without the brand's unsent decisions.
 * `play` names, per card, the version the agency's own play route is asked for.
 */
export interface ClientPreviewCard {
  id: string
  label: string
  version: { number: number | null; duration_ms: number | null }
  thumbnail_url: string | null
  details: {
    duration_ms: number | null
    width: number | null
    height: number | null
    container: string | null
  }
  script: {
    languages: string[]
    hook: {
      letter: string | null
      texts: Partial<Record<'audio' | 'overlay', Record<string, string | null> | []>>
    } | null
    lines: Array<{ texts: Record<string, string | null> | [] }>
  } | null
}

export interface ClientPreview {
  preview: {
    batch: {
      name: string
      note: string | null
      downloads_enabled: boolean
      wave: { name: string | null }
      from: { name: string | null }
    }
    creators: Array<{
      id: string
      name: string | null
      market: { code: string; name: string } | null
      items: ClientPreviewCard[]
    }>
  }
  play: Record<string, string>
}

export interface ClientBatchDraft {
  name: string
  jobs: string[]
  downloads_enabled: boolean
  note: string | null
}

export interface SignedLink {
  url: string
  expires_in: number
  file_name?: string
}

function base(agencyId: string): string {
  return `/agencies/${agencyId}/editing`
}

async function data<T>(p: Promise<Data<T>>): Promise<T> {
  return (await p).data
}

export const clientReviewApi = {
  batches(agencyId: string, waveId: string): Promise<ClientBatchList> {
    return data(http.get<Data<ClientBatchList>>(`${base(agencyId)}/waves/${waveId}/client-batches`))
  },

  preview(agencyId: string, batchId: string): Promise<ClientPreview> {
    return data(
      http.get<Data<ClientPreview>>(`${base(agencyId)}/client-batches/${batchId}/preview`),
    )
  },

  /** Before sending: the creators ticked in the Send dialog, as the brand would get them. Writes nothing. */
  previewNew(agencyId: string, waveId: string, body: ClientBatchDraft): Promise<ClientPreview> {
    return data(
      http.post<Data<ClientPreview>>(
        `${base(agencyId)}/waves/${waveId}/client-batches/preview`,
        body,
      ),
    )
  },

  send(agencyId: string, waveId: string, body: ClientBatchDraft): Promise<ClientBatch> {
    return data(
      http.post<Data<ClientBatch>>(`${base(agencyId)}/waves/${waveId}/client-batches`, body),
    )
  },

  batch(agencyId: string, batchId: string): Promise<ClientBatch> {
    return data(http.get<Data<ClientBatch>>(`${base(agencyId)}/client-batches/${batchId}`))
  },

  setDownloads(
    agencyId: string,
    batchId: string,
    enabled: boolean,
    revision: number,
  ): Promise<ClientBatch> {
    return data(
      http.put<Data<ClientBatch>>(`${base(agencyId)}/client-batches/${batchId}/downloads`, {
        enabled,
        revision,
      }),
    )
  },

  withdraw(agencyId: string, batchId: string): Promise<ClientBatch> {
    return data(
      http.post<Data<ClientBatch>>(`${base(agencyId)}/client-batches/${batchId}/withdraw`, {}),
    )
  },

  sendAgain(agencyId: string, batchId: string): Promise<ClientBatch> {
    return data(
      http.post<Data<ClientBatch>>(`${base(agencyId)}/client-batches/${batchId}/send-again`, {}),
    )
  },

  feedback(agencyId: string, batchId: string): Promise<ClientFeedback> {
    return data(
      http.get<Data<ClientFeedback>>(`${base(agencyId)}/client-batches/${batchId}/feedback`),
    )
  },

  clientComments(agencyId: string, batchId: string, itemId: string): Promise<ClientConversation> {
    return data(
      http.get<Data<ClientConversation>>(
        `${base(agencyId)}/client-batches/${batchId}/items/${itemId}/client-comments`,
      ),
    )
  },

  reply(
    agencyId: string,
    commentId: string,
    body: string,
    requestId: string,
  ): Promise<ClientComment> {
    return data(
      http.post<Data<ClientComment>>(`${base(agencyId)}/client-comments/${commentId}/replies`, {
        request_id: requestId,
        body,
      }),
    )
  },

  sendToEditor(
    agencyId: string,
    submissionId: string,
    notes: Record<string, string>,
  ): Promise<{
    submission: ClientBatchSubmission
    jobs: Array<{ id: string; state: string; round: number }>
  }> {
    return data(
      http.post<
        Data<{
          submission: ClientBatchSubmission
          jobs: Array<{ id: string; state: string; round: number }>
        }>
      >(`${base(agencyId)}/client-submissions/${submissionId}/send-to-editor`, { notes }),
    )
  },

  library(agencyId: string, brandId: string, waveId?: string): Promise<ClientLibrary> {
    const q = waveId === undefined ? '' : `?${new URLSearchParams({ wave: waveId }).toString()}`
    return data(http.get<Data<ClientLibrary>>(`${base(agencyId)}/brands/${brandId}/ad-library${q}`))
  },

  libraryPlay(agencyId: string, itemId: string): Promise<SignedLink> {
    return data(http.post<Data<SignedLink>>(`${base(agencyId)}/ad-library/${itemId}/play`, {}))
  },

  libraryDownload(agencyId: string, itemId: string): Promise<SignedLink> {
    return data(http.post<Data<SignedLink>>(`${base(agencyId)}/ad-library/${itemId}/download`, {}))
  },
}
