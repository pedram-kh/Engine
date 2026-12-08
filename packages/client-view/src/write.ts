/**
 * PL-5.1: the client's writes, as the shared views need them. The portal answers them from its own POST routes; the agency's preview
 * gives none (`api.actions` is undefined) and the views draw every control disabled with a "preview" label.
 *
 * Every write carries a `request_id` made once per user action and kept for its retries, so a double click or a lost reply never writes twice.
 */
import type { CvCounts } from './types'

/** What an answer is about. Sections: USPs per wave, personas and matrix per market. */
export type AnswerTarget =
  | { kind: 'concept'; market: string; concept: string }
  | { kind: 'creator'; market: string; creator: string }
  | { kind: 'script'; market: string; creator: string; script: string }
  | { kind: 'section'; section: 'usps' | 'personas' | 'matrix'; market: string | null }

export type AnswerStatus = 'approved' | 'changes_requested' | 'suggest_another' | 'withdrawn'

export interface AnswerBody {
  status: AnswerStatus
  /** Required by the server for "request changes" and "suggest another". */
  reason?: string
  /** The copy (concept) or version (script) the person was looking at. */
  copy?: number
  requestId: string
}

export interface AnswerResult {
  item: string
  status: string
  answered_at: string | null
  copy: number | null
  recorded: boolean
}

/** What a comment is anchored to. `block`/`picture` narrow a script or a concept. */
export type CommentAnchor =
  | { kind: 'section'; section: 'usps' | 'personas' | 'matrix'; market: string | null }
  | { kind: 'concept'; market: string; concept: string }
  | { kind: 'creator'; market: string; creator: string }
  | { kind: 'script'; market: string; creator: string; script: string }
  | {
      kind: 'script_line'
      market: string
      creator: string
      script: string
      blockKind: 'hook' | 'line'
      /** The block's own id. */
      blockRef: string
    }
  | {
      kind: 'picture'
      market: string
      creator?: string
      script?: string
      concept?: string
      pictureKind: 'concept' | 'script'
      pictureRef: string
    }
  /**
   * PL-7.1 A4: a thread the host keeps itself (an editing job's questions in the agency app). It names the host's own record so each
   * thread keeps its own draft; the host's adapter reads it, never the client API.
   */
  | { kind: 'host'; thread: string }

export interface CvComment {
  id: string
  author: { kind: 'client' | 'agency'; name: string | null; agency?: string | null }
  mine: boolean
  /** `ok`, or the plain state of a comment whose text is gone. */
  state: 'ok' | 'deleted' | 'removed_by_agency'
  body: string | null
  is_reason: boolean
  edited: boolean
  created_at: string | null
  can_edit: boolean
  can_delete: boolean
  /** Agency reads only: an admin or manager may remove the text of someone else's comment (the comment stays). */
  can_remove_text?: boolean
  new?: boolean
}

export interface CvThread {
  id: string
  anchor: {
    kind: string
    block_kind: string | null
    block_ref: string | null
    picture_kind: string | null
    picture_ref: string | null
  }
  /** The copy or version the thread was written on, and whether it is an older one than the one shown. */
  written_on: number | null
  on_older: boolean
  resolved: boolean
  resolved_at: string | null
  comments: CvComment[]
  can_resolve: boolean
}

export interface CvThreads {
  threads: CvThread[]
  counts: CvCounts
  since: string | null
}

export interface ThreadResult {
  thread: CvThread | null
  comment_id: string
  counts: CvCounts
}

/** A refused or failed write. `code` is the server's code ("concept.version_changed", "comment.limit"…); `latest` is the newest copy. */
export class ClientViewWriteError extends Error {
  constructor(
    readonly status: number,
    readonly code: string | null = null,
    readonly latest: number | null = null,
  ) {
    super(`client view write failed with ${status}`)
  }
}

export interface ClientViewActions {
  answer(target: AnswerTarget, body: AnswerBody): Promise<AnswerResult>
  threads(anchor: CommentAnchor): Promise<CvThreads>
  post(anchor: CommentAnchor, body: string, requestId: string): Promise<ThreadResult>
  reply(comment: string, body: string, requestId: string): Promise<ThreadResult>
  edit(comment: string, body: string, requestId: string): Promise<ThreadResult>
  remove(comment: string): Promise<void>
  resolve(comment: string): Promise<ThreadResult>
  reopen(comment: string): Promise<ThreadResult>
  /** The agency's admin "Remove text" (needs `can_remove_text`). The portal has none. */
  removeText?(comment: string): Promise<ThreadResult>
}

/** The query/body fields that name a comment anchor, as the server reads them (snake_case). */
export function commentAnchorFields(a: CommentAnchor): Record<string, string> {
  const q: Record<string, string> = { kind: a.kind }
  if (a.kind === 'host') {
    q['thread'] = a.thread
    return q
  }
  if (a.kind === 'section') {
    q['section'] = a.section
    if (a.market !== null) q['market'] = a.market
    return q
  }
  q['market'] = a.market
  if ('concept' in a && a.concept !== undefined) q['concept'] = a.concept
  if ('creator' in a && a.creator !== undefined) q['creator'] = a.creator
  if ('script' in a && a.script !== undefined) q['script'] = a.script
  if (a.kind === 'script_line') {
    q['block_kind'] = a.blockKind
    q['block_ref'] = a.blockRef
  }
  if (a.kind === 'picture') {
    q['picture_kind'] = a.pictureKind
    q['picture_ref'] = a.pictureRef
  }
  return q
}

export function newRequestId(): string {
  return crypto.randomUUID()
}
