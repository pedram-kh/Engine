import type {
  CommentAnchor,
  CvComment,
  CvThread,
  CvThreads,
  ClientViewActions,
  ThreadResult,
} from './write'

/**
 * PL-6X.1: the comments of one questionnaire question, in the PL-5 comment panel's own look. The questionnaire's API sends flat comments
 * (a root, and replies that name it); the panel wants threads. This file turns one into the other and builds the panel's `actions` for one
 * question from four small calls the host supplies (the portal's and the agency's differ only in the URL). The question's key travels as the
 * anchor's `script` field (the panel's "whole item" part), so the panel needs no change.
 */
export interface QuestionComment {
  id: string
  question: string
  parent: string | null
  author: { kind: 'client' | 'agency'; name: string | null; mine: boolean; former: boolean }
  body: string | null
  state: 'shown' | 'deleted' | 'text_removed'
  edited_at: string | null
  resolved_at: string | null
  created_at: string | null
}

export interface QuestionCommentIo {
  list(question: string): Promise<QuestionComment[]>
  post(question: string, body: string, requestId: string, parent?: string): Promise<QuestionComment>
  edit(id: string, body: string): Promise<QuestionComment>
  remove(id: string): Promise<unknown>
  resolve(id: string): Promise<QuestionComment>
  reopen(id: string): Promise<QuestionComment>
  removeText?(id: string): Promise<QuestionComment>
}

export interface QuestionCommentOptions {
  side: 'client' | 'agency'
  /** The agency's admin or manager may remove the text of someone else's comment. */
  canRemoveText?: boolean
}

const WHOLE: CvThread['anchor'] = {
  kind: 'script',
  block_kind: null,
  block_ref: null,
  picture_kind: null,
  picture_ref: null,
}

/** The anchor of a question's comments: its key rides in the `script` field. */
export const questionAnchor = (question: string): CommentAnchor => ({
  kind: 'script',
  market: 'questionnaire',
  creator: 'questionnaire',
  script: question,
})

export function questionThreads(rows: QuestionComment[], opts: QuestionCommentOptions): CvThreads {
  const roots = rows.filter((r) => r.parent === null)
  const replies = new Map<string, QuestionComment[]>()
  for (const r of rows)
    if (r.parent !== null) replies.set(r.parent, [...(replies.get(r.parent) ?? []), r])
  const cv = (c: QuestionComment, repliedTo: boolean): CvComment => ({
    id: c.id,
    author: { kind: c.author.kind, name: c.author.former ? null : c.author.name },
    mine: c.author.mine,
    state: c.state === 'shown' ? 'ok' : c.state === 'deleted' ? 'deleted' : 'removed_by_agency',
    body: c.state === 'shown' ? c.body : null,
    is_reason: false,
    edited: c.edited_at !== null,
    created_at: c.created_at,
    can_edit: c.author.mine && c.state === 'shown' && !repliedTo,
    can_delete: c.author.mine && c.state === 'shown',
    can_remove_text:
      opts.side === 'agency' &&
      opts.canRemoveText === true &&
      !c.author.mine &&
      c.state === 'shown',
  })
  const threads: CvThread[] = roots.map((root) => {
    const rs = replies.get(root.id) ?? []
    return {
      id: root.id,
      anchor: WHOLE,
      written_on: null,
      on_older: false,
      resolved: root.resolved_at !== null,
      resolved_at: root.resolved_at,
      comments: [cv(root, rs.length > 0), ...rs.map((r) => cv(r, false))],
      can_resolve: opts.side === 'agency' || root.author.mine,
    }
  })
  const open = threads.filter((t) => !t.resolved).length
  return { threads, counts: { open, resolved: threads.length - open }, since: null }
}

export function questionActions(
  io: QuestionCommentIo,
  opts: QuestionCommentOptions,
): ClientViewActions {
  // A reply, an edit or a resolve names a comment, not a question: remember which question every comment belongs to.
  const questionOf = new Map<string, string>()
  const read = async (question: string): Promise<CvThreads> => {
    const rows = await io.list(question)
    for (const r of rows) questionOf.set(r.id, question)
    return questionThreads(rows, opts)
  }
  const keyOf = (a: CommentAnchor): string => (a.kind === 'script' ? a.script : '')
  const result = async (question: string, id: string): Promise<ThreadResult> => {
    const all = await read(question)
    const thread =
      all.threads.find((t) => t.id === id || t.comments.some((c) => c.id === id)) ?? null
    return { thread, comment_id: id, counts: all.counts }
  }
  const need = (id: string): string => questionOf.get(id) ?? ''
  const actions: ClientViewActions = {
    answer: () => Promise.reject(new Error('not a questionnaire action')),
    threads: (anchor) => read(keyOf(anchor)),
    async post(anchor, body, requestId) {
      const q = keyOf(anchor)
      const c = await io.post(q, body, requestId)
      questionOf.set(c.id, q)
      return result(q, c.id)
    },
    async reply(comment, body, requestId) {
      const q = need(comment)
      const c = await io.post(q, body, requestId, comment)
      questionOf.set(c.id, q)
      return result(q, c.id)
    },
    async edit(comment, body) {
      await io.edit(comment, body)
      return result(need(comment), comment)
    },
    async remove(comment) {
      await io.remove(comment)
    },
    async resolve(comment) {
      await io.resolve(comment)
      return result(need(comment), comment)
    },
    async reopen(comment) {
      await io.reopen(comment)
      return result(need(comment), comment)
    },
  }
  if (io.removeText !== undefined) {
    const removeText = io.removeText
    actions.removeText = async (comment) => {
      await removeText(comment)
      return result(need(comment), comment)
    }
  }
  return actions
}
