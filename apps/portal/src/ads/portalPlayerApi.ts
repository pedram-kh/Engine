/**
 * PL-8 Stage 2 Session B (j) — the review player's adapter for the portal (`ReviewPlayerApi`, `@catalyst/client-view/player`). The
 * player addresses a "version"; the portal addresses the batch ITEM, whose sent version is the only one a client can play, so the
 * version id the player is given IS the item id. Comments come back in the portal's shape and are mapped to the player's: brand people
 * by name, agency people as "first name · agency name" (the server's label, R.5.15 (5)); never an editor and never an e-mail address.
 */
import type {
  EditingComment,
  EditingCommentCreated,
  EditingReply,
  EditingReplyCreated,
} from '@catalyst/api-client'
import type { ReviewPlayerApi } from '@catalyst/client-view/player'

import { AdsHttpError, adsApi, type AdComment, type AdCommentRow } from '@/api/adsApi'

/** The i18n key of the line shown for a refused or failed ad call. */
export function adsErrorKey(e: unknown): string {
  if (e instanceof AdsHttpError) {
    const known: Record<string, string> = {
      'editing.time_outside': 'ads.errors.timeOutside',
      'editing.invalid': 'ads.errors.invalid',
      'editing.drawing_invalid': 'ads.errors.invalid',
      stale: 'ads.errors.stale',
      'comment.batch_submitted': 'ads.errors.submitted',
      'comment.submitted': 'ads.errors.submitted',
      'decision.submitted': 'ads.errors.submitted',
      'submit.already': 'ads.errors.submitted',
      'batch.submitted': 'ads.errors.submitted',
      'decision.needs_note_or_comment': 'ads.errors.needsNote',
      'submit.incomplete': 'ads.errors.incomplete',
      'submit.stale': 'ads.errors.submitStale',
      'download.off': 'ads.errors.downloadOff',
      'download.not_approved': 'ads.errors.downloadOff',
      'editing.reply_not_allowed': 'ads.errors.closed',
      'editing.replies_closed': 'ads.errors.closed',
    }
    if (e.code !== null && known[e.code] !== undefined) return known[e.code] as string
    if (e.status === 404) return 'ads.errors.gone'
    if (e.status === 429) return 'ads.errors.tooMany'
  }
  return 'ads.errors.generic'
}

function author(r: AdCommentRow): EditingComment['author'] {
  return r.author.name === null ? null : { id: '', name: r.author.name, is_editor: false }
}

export function toReply(r: AdCommentRow): EditingReply {
  return {
    id: r.id,
    body: r.body,
    removed: r.removed,
    author_kind: r.author.kind,
    author: author(r),
    mine: r.mine,
    edited_at: r.edited_at,
    created_at: r.created_at,
    can: { edit: r.can.edit, remove: r.can.delete },
  }
}

export function toComment(c: AdComment): EditingComment {
  return {
    id: c.id,
    at_ms: c.at_ms,
    body: c.body,
    drawing: c.drawing as EditingComment['drawing'],
    removed: c.removed,
    author_kind: c.author.kind,
    author: author(c),
    mine: c.mine,
    done: false,
    round: 0,
    edited_at: c.edited_at,
    created_at: c.created_at,
    can: { edit: c.can.edit, remove: c.can.delete, tick: false, reply: c.can.reply },
    replies: c.replies.map(toReply),
  }
}

export const portalPlayerApi: ReviewPlayerApi = {
  play: (item) => adsApi.play(item),
  download: (item) => adsApi.download(item),
  versionComments: async (item) => ({
    comments: (await adsApi.comments(item)).comments.map(toComment),
  }),
  async addComment(item, payload): Promise<EditingCommentCreated> {
    const c = await adsApi.addComment(item, payload)
    return { ...toComment(c), created: c.created }
  },
  async addReply(comment, payload): Promise<EditingReplyCreated> {
    const r = await adsApi.reply(comment, payload.body, payload.request_id)
    return { ...toReply(r), created: r.created }
  },
  async editReply(reply, body): Promise<EditingReply> {
    return toReply(await adsApi.edit(reply, body, null))
  },
  removeComment: (comment) => adsApi.remove(comment),
  errorKey: adsErrorKey,
}

/**
 * Open a signed download link once and let it go. The link is never put in the page: the anchor is made, clicked and dropped without
 * being attached to the document.
 */
export function openDownload(url: string): void {
  const a = document.createElement('a')
  a.href = url
  a.rel = 'noopener'
  a.download = ''
  a.click()
}
