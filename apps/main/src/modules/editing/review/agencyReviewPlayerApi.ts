/**
 * PL-8 Stage 2 Session A (RQ10) — the agency side's adapter for the review player that now lives in `@catalyst/client-view/player`.
 * Every call is the same `editingApi` call the player parts made themselves before the move (same method, same path, same body), with
 * the agency id the page already had; refusals map to the same i18n keys (`editingErrorKey`). The portal writes its own adapter.
 */
import type { ReviewPlayerApi } from '@catalyst/client-view/player'

import { editingApi } from '@/modules/editing/api/editing.api'
import { editingErrorKey } from '@/modules/editing/editingErrors'

export function agencyReviewPlayerApi(agencyId: string): ReviewPlayerApi {
  return {
    play: (versionId) => editingApi.play(agencyId, versionId),
    download: (versionId) => editingApi.download(agencyId, versionId),
    versionComments: (versionId) => editingApi.versionComments(agencyId, versionId),
    addComment: (versionId, payload) => editingApi.addComment(agencyId, versionId, payload),
    addReply: (commentId, payload) => editingApi.addReply(agencyId, commentId, payload),
    editReply: (replyId, body) => editingApi.editReply(agencyId, replyId, body),
    removeComment: (commentId) => editingApi.removeComment(agencyId, commentId),
    errorKey: editingErrorKey,
  }
}
