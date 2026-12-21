/**
 * PL-7.1 — the sentence a person sees for an editing refusal. The API sends a stable code (`EditingRefused`); the screen shows our
 * own words for it, never the server's English, so the 24 locales hold. An unknown code gets the generic sentence.
 */

import { ApiError } from '@catalyst/api-client'

export const EDITING_ERROR_KEYS: Readonly<Record<string, string>> = {
  'editing.already_taken': 'app.editing.errors.alreadyTaken',
  'editing.on_hold': 'app.editing.errors.onHold',
  'editing.not_held': 'app.editing.errors.notHeld',
  'editing.not_an_editor': 'app.editing.errors.notAnEditor',
  'editing.stale': 'app.editing.errors.stale',
  'editing.not_your_job': 'app.editing.errors.notYourJob',
  'editing.limit_reached': 'app.editing.errors.limitReached',
  'editing.storage_unavailable': 'app.editing.errors.storage',
  'editing.too_large': 'app.editing.errors.tooLarge',
  // PL-7.2 — final ads.
  'editing.not_a_video': 'app.editing.errors.notAVideo',
  'editing.empty': 'app.editing.errors.emptyFile',
  'editing.ad_locked': 'app.editing.errors.adLocked',
  'editing.ad_retired': 'app.editing.errors.adRetired',
  'editing.upload_in_progress': 'app.editing.errors.uploadInProgress',
  'editing.upload_completing': 'app.editing.errors.uploadInProgress',
  'editing.parts_missing': 'app.editing.errors.partsMissing',
  'editing.size_mismatch': 'app.editing.errors.partsMissing',
  'editing.upload_not_open': 'app.editing.errors.uploadNotOpen',
  'editing.upload_expired': 'app.editing.errors.uploadNotOpen',
  'editing.too_many_open_uploads': 'app.editing.errors.tooManyUploads',
  'editing.ads_missing': 'app.editing.errors.adsMissing',
  'editing.already_submitted': 'app.editing.errors.alreadySubmitted',
  // PL-7.3 — the review player and the revision round.
  'editing.version_changed': 'app.editing.errors.versionChanged',
  'editing.version_not_current': 'app.editing.errors.versionNotCurrent',
  'editing.round_closed': 'app.editing.errors.roundClosed',
  'editing.already_decided': 'app.editing.errors.alreadyDecided',
  'editing.changes_need_comment': 'app.editing.errors.changesNeedComment',
  'editing.drawing_invalid': 'app.editing.errors.drawingInvalid',
  'editing.time_outside': 'app.editing.errors.timeOutside',
  'editing.ads_not_fixed': 'app.editing.errors.adsNotFixed',
  'editing.no_open_round': 'app.editing.errors.noOpenRound',
  'editing.not_in_review': 'app.editing.errors.notInReview',
  // PL-7.3 walk C1 — replies under a comment.
  'editing.replies_closed': 'app.editing.errors.repliesClosed',
  'editing.reply_not_allowed': 'app.editing.errors.replyNotAllowed',
  'editing.invalid': 'app.editing.errors.invalid',
  // PL-8 Session B — client batches, the brand's feedback, Send to editor, Send again.
  'batch.empty': 'app.editing.client.errors.empty',
  'batch.no_people': 'app.editing.client.errors.noPeople',
  'batch.job_in_live_batch': 'app.editing.client.errors.jobInLiveBatch',
  'batch.name_taken': 'app.editing.client.errors.nameTaken',
  'batch.job_not_approved': 'app.editing.client.errors.jobNotApproved',
  'batch.submitted': 'app.editing.client.errors.submitted',
  'batch.withdrawn': 'app.editing.client.errors.withdrawn',
  'batch.nothing_new': 'app.editing.client.errors.nothingNew',
  'batch.awaiting_client': 'app.editing.client.errors.awaitingClient',
  'submission.forwarded': 'app.editing.client.errors.forwarded',
  'submission.stale': 'app.editing.client.errors.submissionStale',
  'submission.nothing_to_send': 'app.editing.client.errors.nothingToSend',
  'job.round_open': 'app.editing.client.errors.roundOpen',
  'comment.not_client': 'app.editing.client.errors.notClient',
  not_found: 'app.editing.errors.notFound',
}

export function editingErrorKey(error: unknown): string {
  if (error instanceof ApiError) {
    if (error.status === 429) return 'app.editing.errors.tooFast'
    const key = EDITING_ERROR_KEYS[error.code]
    if (key !== undefined) return key
  }
  return 'app.editing.errors.generic'
}

export function editingErrorCode(error: unknown): string | null {
  return error instanceof ApiError ? error.code : null
}
