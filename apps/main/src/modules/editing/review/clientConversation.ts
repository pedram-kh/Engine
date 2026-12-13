/**
 * PL-8 walk ruling R.6.2 (F2) — the client conversation of one ad in the shape the shared player parts read (`EditingComment`), and the
 * one call they may make on it: a reply (`POST client-comments/{comment}/replies`). The agency never edits or removes a client comment,
 * and never writes a new one of its own in the client conversation, so those calls are refused here and never reach the server.
 */
import type {
  EditingComment,
  EditingDrawing,
  EditingReply,
  EditingReplyCreated,
} from '@catalyst/api-client'
import type { ReviewPlayerApi } from '@catalyst/client-view/player'

import {
  clientReviewApi,
  type ClientComment,
  type ClientCommentReply,
} from '@/modules/editing/api/clientReview.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'

/** A deleted client contact reads "a former client contact": the caller gives the words. */
function author(c: ClientCommentReply, formerClient: string): EditingComment['author'] {
  if (c.author.kind === 'client')
    return { id: '', name: c.author.name ?? formerClient, is_editor: false }
  return c.author.name === null
    ? null
    : { id: c.author.id ?? '', name: c.author.name, is_editor: false }
}

export function toClientReply(r: ClientCommentReply, formerClient: string): EditingReply {
  return {
    id: r.id,
    body: r.body,
    removed: r.removed,
    author_kind: r.author.kind,
    author: author(r, formerClient),
    mine: false,
    edited_at: null,
    created_at: r.created_at,
    can: { edit: false, remove: false },
  }
}

export function toClientComment(c: ClientComment, formerClient: string): EditingComment {
  return {
    id: c.id,
    at_ms: c.at_ms ?? 0,
    body: c.body,
    drawing: (c.drawing as EditingDrawing | null) ?? null,
    removed: c.removed,
    author_kind: c.author.kind,
    author: author(c, formerClient),
    mine: false,
    done: c.done === true, // R.X.9: the editor's tick, shown as a read-only check
    round: 0,
    edited_at: null,
    created_at: c.created_at,
    can: { edit: false, remove: false, tick: false, reply: !c.removed },
    replies: c.replies.map((r) => toClientReply(r, formerClient)),
  }
}

/**
 * R.X.19: the side talk with the editor under one client comment, as a thread of its own: the same comment, the INTERNAL replies only,
 * and the reply button when the server allows an answer. It is written through the internal route, never through this file's API.
 */
export function toEditorThread(c: ClientComment, formerClient: string): EditingComment {
  const comment = toClientComment(c, formerClient)
  return {
    ...comment,
    can: { ...comment.can, reply: c.can?.answer_editor === true },
    replies: c.internal_replies ?? [],
  }
}

function never(): Promise<never> {
  return Promise.reject(new Error('not offered in the client conversation'))
}

export function clientConversationApi(agencyId: string, formerClient: string): ReviewPlayerApi {
  return {
    play: never,
    download: never,
    versionComments: never,
    addComment: never,
    editReply: never,
    removeComment: never,
    async addReply(commentId, payload): Promise<EditingReplyCreated> {
      const r = await clientReviewApi.reply(agencyId, commentId, payload.body, payload.request_id)
      return { ...toClientReply(r, formerClient), created: true }
    },
    errorKey: editingErrorKey,
  }
}
