/**
 * PL-8 Session A (RQ10) — the review player's API adapter. The player parts (`ReviewPlayer`, `CommentComposer`, `CommentList`,
 * `ReplyThread`, `EarlierComments`) make every call through this one object and never name an app's API client, so the same parts serve
 * the agency's review page and the editor's revision round (the agency app's `agencyReviewPlayerApi`) and, from Session B, the client
 * portal (a portal adapter over its own routes).
 *
 * Ids are the ones the player is given: a version id (the version shown) and a comment or reply id. An adapter that addresses
 * something else (the portal addresses a batch ITEM, whose sent version is the only one it can play) maps them itself.
 */
import type {
  EditingComment,
  EditingCommentCreated,
  EditingDrawing,
  EditingReply,
  EditingReplyCreated,
} from '@catalyst/api-client'

export interface ReviewPlayerApi {
  /** A short-lived address to play the version shown. Never stored. */
  play(versionId: string): Promise<{ url: string }>
  /** A short-lived address to download the version shown (offered only when the browser cannot play it). */
  download(versionId: string): Promise<{ url: string }>
  /** The comments of a version (the earlier version's fold). */
  versionComments(versionId: string): Promise<{ comments: EditingComment[] }>
  /** A new time-pinned comment; `request_id` makes a retry answer the first comment. */
  addComment(
    versionId: string,
    payload: { at_ms: number; body: string; drawing: EditingDrawing | null; request_id: string },
  ): Promise<EditingCommentCreated>
  addReply(
    commentId: string,
    payload: { body: string; request_id: string },
  ): Promise<EditingReplyCreated>
  editReply(replyId: string, body: string): Promise<EditingReply>
  /** Removes a reply (a comment's own removal is the page's). */
  removeComment(commentId: string): Promise<unknown>
  /** The i18n key of the sentence shown for a refused or failed call. */
  errorKey(error: unknown): string
}
