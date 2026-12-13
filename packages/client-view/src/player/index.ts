/**
 * PL-8 Session A (RQ10) — the review player, shared by the agency's review page and the editor's revision round (the agency app) and, from
 * Session B, the client portal. Its own entry (`@catalyst/client-view/player`), so an app that does not show the player never bundles
 * it. Every call goes through the adapter (`ReviewPlayerApi`); its strings are `cv.player.*`, in its own locale files (`./locales`,
 * merged by `registerReviewPlayerMessages`), so they are not in the package's main locale files either. The parts draw with Vuetify
 * components, which the host app provides (a peer dependency, as in `packages/ui`).
 */
export type { ReviewPlayerApi } from './api'
export { default as ReviewPlayer } from './ReviewPlayer.vue'
export { default as DrawingLayer } from './DrawingLayer.vue'
export { default as DrawingTools } from './DrawingTools.vue'
export { default as CommentComposer } from './CommentComposer.vue'
export { default as CommentList } from './CommentList.vue'
export { default as ReplyThread } from './ReplyThread.vue'
export { default as EarlierComments } from './EarlierComments.vue'
export { default as SignedThumb } from './SignedThumb.vue'
export { clearMediaSrc, drawSignedImage, setMediaSrc, vSignedSrc } from './media'
export * from './reviewMath'
export {
  loadReviewPlayerMessages,
  registerReviewPlayerMessages,
  type ReviewPlayerMessages,
} from './i18n'
