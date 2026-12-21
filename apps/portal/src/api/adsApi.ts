/**
 * PL-8 Stage 2 Session B — the portal's ad review calls (`/api/v1/portal/ads/...`, plan §4.2), over the portal's own `send` (its cookies
 * and its anti-forgery token; never the agency apps' client). Every answer is `{ data }`; a refusal carries the HTTP status and the
 * server's own code. Signed play and download links are returned to the caller and never stored or written into the page's markup.
 */
import { send } from '@/api/portalApi'

export type AdDecision = 'approved' | 'changes_requested'

export interface AdMarket {
  code: string
  name: string
}

/** R.6.10 (F10): where a batch stands for the brand; the server lists the ones to review first. */
export type AdBatchStatus = 'to_review' | 'new_version' | 'feedback_sent' | 'approved'

export interface AdBatchRow {
  id: string
  name: string
  status: AdBatchStatus
  wave: { name: string | null }
  sent_at: string
  send_number: number
  item_count: number
  creator_count: number
}

export interface AdBatchBlock {
  id: string
  name: string
  note: string | null
  send_number: number
  sent_at: string
  downloads_enabled: boolean
  wave: { name: string | null }
  from: { name: string | null }
}

export interface AdCounts {
  items: number
  approved: number
  changes_requested: number
  not_reviewed: number
  earlier: number
}

/** Staging walk C15: a wave whose every ad is approved by the brand; the downloads that are switched on. */
export interface AdApprovedWave {
  wave: { id: string; name: string | null }
  count: number
  approved_at: string
  downloads: { id: string; label: string }[]
}

export interface AdOverview {
  batch: AdBatchBlock
  creators: {
    id: string
    name: string | null
    market: AdMarket | null
    item_count: number
    decided_count: number
    /** Staging walk C14: the ads of this creator with an agency reply this person has not read. */
    unread_replies?: number
  }[]
  counts: AdCounts
  submitted: boolean
  can_submit: boolean
  /** R.6.15 (F15): the approved ads that can be downloaded now; empty before a Submit and while downloads are off. */
  downloads: { id: string; label: string }[]
  /** Staging walk C14: the ads with an agency reply this person has not read. */
  unread_replies?: { item: string; label: string }[]
}

export interface AdDraft {
  decision: AdDecision
  note: string | null
  revision: number
  decided_at: string
  by: { name: string | null }
}

export interface AdCard {
  id: string
  label: string
  send_number: number
  live: boolean
  version: { number: number | null; duration_ms: number | null }
  thumbnail_url: string | null
  sent_at: string
  comment_count: number
  /** Staging walk C14: the agency's replies on this ad, and whether one is new to this person. */
  replies?: { count: number; unread: boolean }
  draft: AdDraft | null
  downloads_enabled: boolean
  in_sending: boolean
  /** The decision the brand SENT on this item (null before a Submit). */
  decision: AdDecision | null
  downloadable: boolean
}

export interface AdFolder {
  batch: AdBatchBlock
  creator: { id: string; name: string | null; market: AdMarket | null }
  items: AdCard[]
}

export interface AdScript {
  languages: string[]
  /** The frozen script's hook: the spoken words (`audio`) and the on-screen words (`overlay`), each by language. An empty part
   * arrives as `[]` (PHP's empty array), so both are optional maps. */
  hook: {
    letter: string | null
    texts: Partial<Record<'audio' | 'overlay', Record<string, string | null> | []>>
  } | null
  lines: { texts: Record<string, string | null> }[]
}

export interface AdItem extends AdCard {
  batch: AdBatchBlock
  creator: { id: string; name: string | null; market: AdMarket | null }
  details: {
    duration_ms: number | null
    width: number | null
    height: number | null
    container: string | null
  }
  script: AdScript | null
  history: { id: string; send_number: number; version_number: number | null; live: boolean }[]
  live_item: string | null
}

export interface AdCommentRow {
  id: string
  body: string | null
  removed: boolean
  /** A brand comment not yet sent with a Submit ("Not sent yet"). */
  draft: boolean
  author: { kind: 'client' | 'agency'; name: string | null }
  mine: boolean
  edited_at: string | null
  created_at: string
  can: { edit: boolean; delete: boolean; reply: boolean }
}

export interface AdComment extends AdCommentRow {
  at_ms: number
  drawing: { v: 1; shapes: unknown[] } | null
  replies: AdCommentRow[]
}

export interface AdSubmission {
  id: string
  send_number: number
  submitted_at: string
  counts: { approved: number; changes_requested: number; comments: number }
}

export interface AdLibraryItem {
  id: string
  label: string
  wave: { id: string; name: string | null }
  creator: { id: string; name: string | null }
  version: { number: number | null; duration_ms: number | null }
  thumbnail_url: string | null
  approved_in: { batch: { id: string; name: string } }
  downloadable: boolean
}

export interface SignedLink {
  url: string
  expires_in: number
}

/** A refused or failed ad call: the HTTP status (0 = no answer) and the server's code. */
export class AdsHttpError extends Error {
  constructor(
    readonly status: number,
    readonly code: string | null = null,
  ) {
    super(`portal ads request failed with ${status}`)
  }
}

const enc = encodeURIComponent

async function call<T>(method: 'GET' | 'POST', path: string, body?: unknown): Promise<T> {
  let res: Response
  try {
    res = await send(method, path, body)
  } catch {
    throw new AdsHttpError(0)
  }
  if (!res.ok) {
    let code: string | null = null
    try {
      const e = ((await res.json()) as { errors?: Array<{ code?: string }> }).errors?.[0]
      code = typeof e?.code === 'string' ? e.code : null
    } catch {
      // no body: the status is all there is
    }
    throw new AdsHttpError(res.status, code)
  }
  return ((await res.json()) as { data: T }).data
}

export function newRequestId(): string {
  return crypto.randomUUID()
}

export const adsApi = {
  batches: () =>
    call<{ batches: AdBatchRow[]; approved_waves?: AdApprovedWave[] }>('GET', 'ads/batches'),
  overview: (batch: string) => call<AdOverview>('GET', `ads/batches/${enc(batch)}`),
  folder: (batch: string, creator: string) =>
    call<AdFolder>('GET', `ads/batches/${enc(batch)}/creators/${enc(creator)}`),
  item: (item: string) => call<AdItem>('GET', `ads/items/${enc(item)}`),
  comments: (item: string) =>
    call<{ comments: AdComment[] }>('GET', `ads/items/${enc(item)}/comments`),
  /** Staging walk C14: this person has the replies up to this one on their screen. */
  repliesRead: (item: string, reply: string) =>
    call<unknown>('POST', `ads/items/${enc(item)}/replies-read`, { reply }),
  play: (item: string) => call<SignedLink>('POST', `ads/items/${enc(item)}/play`, {}),
  download: (item: string) => call<SignedLink>('POST', `ads/items/${enc(item)}/download`, {}),
  addComment: (
    item: string,
    body: { at_ms: number; body: string; drawing: unknown; request_id: string },
  ) => call<AdComment & { created: boolean }>('POST', `ads/items/${enc(item)}/comments`, body),
  reply: (comment: string, body: string, requestId: string) =>
    call<AdCommentRow & { created: boolean }>('POST', `client-comments/${enc(comment)}/replies`, {
      body,
      request_id: requestId,
    }),
  /** The drawing is sent back as it was: the server replaces both, so leaving it out would erase it. */
  edit: (comment: string, body: string, drawing: unknown) =>
    call<AdCommentRow>('POST', `client-comments/${enc(comment)}/edit`, { body, drawing }),
  remove: (comment: string) => call<unknown>('POST', `client-comments/${enc(comment)}/delete`, {}),
  /** `decision` null clears the draft. `revision` is the draft's (0 when there is none). */
  decide: (item: string, decision: AdDecision | null, note: string | null, revision: number) =>
    call<{ draft: AdDraft | null }>('POST', `ads/items/${enc(item)}/decision`, {
      decision: decision ?? 'clear',
      note,
      revision,
    }),
  submit: (batch: string, sendNumber: number, requestId: string) =>
    call<{ submission: AdSubmission; created: boolean }>(
      'POST',
      `ads/batches/${enc(batch)}/submit`,
      {
        send_number: sendNumber,
        request_id: requestId,
      },
    ),
  library: () => call<{ items: AdLibraryItem[] }>('GET', 'ads/library'),
  libraryPlay: (item: string) => call<SignedLink>('POST', `ads/library/${enc(item)}/play`, {}),
  libraryDownload: (item: string) =>
    call<SignedLink>('POST', `ads/library/${enc(item)}/download`, {}),
}
