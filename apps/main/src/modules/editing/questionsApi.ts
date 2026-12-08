/**
 * PL-7.1 walk fix A4 (Pedram's ruling 2026-12-08) — an editing job's questions drawn by the SAME panel as the strategy and script
 * comments (`CommentsBox` from `@catalyst/client-view`). This adapter speaks the panel's `CommentsApi` with the job's own three calls
 * (list, post, remove) and nothing else, so there is no new behaviour:
 *
 *   - each message is one thread of one comment, oldest first (the order the API sends);
 *   - no reply, no edit, nothing to resolve (the panel is `flat`; every such flag is false, and those calls refuse if ever made);
 *   - a person may remove their own message (the server decides: `mine`), never in a read-only view;
 *   - a removed message keeps its place with no text; an author whose account is gone is "a former team member" (ruling R2);
 *   - a refusal carries the API's status and code, so the panel's own wording (too many, not saved) applies.
 */
import { ApiError, type EditingMessage } from '@catalyst/api-client'
import {
  ClientViewWriteError,
  type CommentAnchor,
  type CommentsApi,
  type CvThread,
  type CvThreads,
  type ThreadResult,
} from '@catalyst/client-view'

import { editingApi } from '@/modules/editing/api/editing.api'

/** The panel's anchor for one job: its own id, so a typed draft stays with its job. */
export function jobQuestionsAnchor(jobId: string): CommentAnchor {
  return { kind: 'host', thread: `editing-job:${jobId}` }
}

export function messageThread(m: EditingMessage, formerName: string, readOnly: boolean): CvThread {
  return {
    id: m.id,
    anchor: {
      kind: 'host',
      block_kind: null,
      block_ref: null,
      picture_kind: null,
      picture_ref: null,
    },
    written_on: null,
    on_older: false,
    resolved: false,
    resolved_at: null,
    can_resolve: false,
    comments: [
      {
        id: m.id,
        author: { kind: 'agency', name: m.author === null ? formerName : m.author.name },
        mine: m.mine,
        state: m.removed ? 'deleted' : 'ok',
        body: m.removed ? null : m.body,
        is_reason: false,
        edited: false,
        created_at: m.created_at,
        can_edit: false,
        can_delete: m.mine && !m.removed && !readOnly,
      },
    ],
  }
}

/**
 * The API's refusal as the panel reads it. A 403 (the job is no longer this person's) is passed on as "gone" (404), so the host reads
 * the job again and shows where it stands, as the page did before.
 */
function refusal(e: unknown): ClientViewWriteError {
  // No answer at all (the network): 503, so the panel keeps the request id for the retry (a lost reply never writes twice).
  if (!(e instanceof ApiError)) return new ClientViewWriteError(503)
  return new ClientViewWriteError(e.status === 403 ? 404 : e.status, e.code)
}

function notOffered(): Promise<never> {
  return Promise.reject(new ClientViewWriteError(405))
}

export function editingQuestionsApi(opts: {
  agencyId: string
  jobId: string
  formerName: string
  readOnly: boolean
}): CommentsApi {
  const { agencyId, jobId, formerName, readOnly } = opts
  const threadOf = (m: EditingMessage): CvThread => messageThread(m, formerName, readOnly)
  return {
    actions: {
      async threads(): Promise<CvThreads> {
        try {
          const list = await editingApi.messages(agencyId, jobId)
          return {
            threads: list.map(threadOf),
            counts: { open: list.length, resolved: 0 },
            since: null,
          }
        } catch (e) {
          throw refusal(e)
        }
      },
      async post(_anchor: CommentAnchor, body: string, requestId: string): Promise<ThreadResult> {
        if (readOnly) return notOffered()
        try {
          const m = await editingApi.postMessage(agencyId, jobId, body, requestId)
          return { thread: threadOf(m), comment_id: m.id, counts: { open: 0, resolved: 0 } }
        } catch (e) {
          throw refusal(e)
        }
      },
      async remove(comment: string): Promise<void> {
        if (readOnly) return notOffered()
        try {
          await editingApi.removeMessage(agencyId, jobId, comment)
        } catch (e) {
          throw refusal(e)
        }
      },
      answer: notOffered,
      reply: notOffered,
      edit: notOffered,
      resolve: notOffered,
      reopen: notOffered,
    },
  }
}
