<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use RuntimeException;

/**
 * PL-7.1: why an editing action is refused. `errorCode` is stable (the screen turns it into a sentence); the message is plain English
 * and never carries a name, a file name, a note, a message or a link.
 */
final class EditingRefused extends RuntimeException
{
    public const string NOT_FOUND = 'not_found';

    public const string ALREADY_TAKEN = 'editing.already_taken';

    public const string ON_HOLD = 'editing.on_hold';

    public const string NOT_AN_EDITOR = 'editing.not_an_editor';

    public const string RELEASE_AFTER_UPLOAD = 'editing.release_after_upload';

    /** Staging walk, part 4: the job is not held (any more): someone released or assigned it. */
    public const string NOT_HELD = 'editing.not_held';

    public const string NOT_ASSIGNED = 'editing.not_assigned';

    public const string STALE = 'editing.stale';

    public const string NOT_YOUR_JOB = 'editing.not_your_job';

    public const string LIMIT_REACHED = 'editing.limit_reached';

    public const string INVALID = 'editing.invalid';

    public const string FORBIDDEN = 'editing.forbidden';

    public const string STORAGE_UNAVAILABLE = 'editing.storage_unavailable';

    public const string UPLOAD_NOT_OPEN = 'editing.upload_not_open';

    public const string UPLOAD_EXPIRED = 'editing.upload_expired';

    public const string PARTS_MISSING = 'editing.parts_missing';

    public const string SIZE_MISMATCH = 'editing.size_mismatch';

    public const string TOO_LARGE = 'editing.too_large';

    public const string EMPTY = 'editing.empty';

    public const string UPLOAD_COMPLETING = 'editing.upload_completing';

    public const string TOO_MANY_OPEN_UPLOADS = 'editing.too_many_open_uploads';

    /** PL-7.2: the ad (or its job) is in review or approved: no upload until the agency asks for changes. */
    public const string AD_LOCKED = 'editing.ad_locked';

    /** PL-7.2: an upload to this ad (or to an ad of this job, at submit) is open. */
    public const string UPLOAD_IN_PROGRESS = 'editing.upload_in_progress';

    public const string NOT_A_VIDEO = 'editing.not_a_video';

    /** PL-7.2: the hook of this ad left the job's script version. */
    public const string AD_RETIRED = 'editing.ad_retired';

    /** PL-7.2: submit needs an uploaded version on every ad of the job. */
    public const string ADS_MISSING = 'editing.ads_missing';

    public const string ALREADY_SUBMITTED = 'editing.already_submitted';

    public const string THUMBNAIL_INVALID = 'editing.thumbnail_invalid';

    public const string THUMBNAIL_EXISTS = 'editing.thumbnail_exists';

    /** PL-7.3: the drawing of a comment breaks a rule of {@see EditingDrawing} (422; `meta.reason` says which). */
    public const string DRAWING_INVALID = 'editing.drawing_invalid';

    /** PL-7.3: a comment's time is past the version's reported length (plus one second), or past 24 hours when the length is unknown. */
    public const string TIME_OUTSIDE = 'editing.time_outside';

    /** PL-7.3: the job is not in review and has no open round: comments, ticks and decisions are closed. */
    public const string ROUND_CLOSED = 'editing.round_closed';

    /** PL-7.3: a comment can be made only on the ad's current version (an older one is read only). */
    public const string VERSION_NOT_CURRENT = 'editing.version_not_current';

    /** PL-7.3: the version the reviewer saw is no longer the ad's current version (a newer one arrived meanwhile). */
    public const string VERSION_CHANGED = 'editing.version_changed';

    /** PL-7.3: the ad was already approved or sent back on this version. */
    public const string ALREADY_DECIDED = 'editing.already_decided';

    /** PL-7.3: the ad is not waiting for a decision (it holds a fixed version the editor has not resubmitted yet). */
    public const string NOT_IN_REVIEW = 'editing.not_in_review';

    /** PL-7.3: asking for changes needs at least one comment on that version, or a note (422). */
    public const string CHANGES_NEED_COMMENT = 'editing.changes_need_comment';

    /** PL-7.3: resubmit needs a new version of every ad that was sent back (and of every ad the script added). */
    public const string ADS_NOT_FIXED = 'editing.ads_not_fixed';

    /** PL-7.3: resubmit needs an open round (the job is still being edited for the first time: use submit). */
    public const string NO_OPEN_ROUND = 'editing.no_open_round';

    /** PL-7.3 walk C1: a newer version of the ad was uploaded, so the replies under this version's comments are closed (409). */
    public const string REPLIES_CLOSED = 'editing.replies_closed';

    /** PL-7.3 walk C1: one level of replies only: a reply cannot be answered, ticked or given a drawing (422). */
    public const string REPLY_NOT_ALLOWED = 'editing.reply_not_allowed';

    /** PL-8: a job of the batch is not agency-approved (job `approved`, every live ad approved with a version). */
    public const string BATCH_JOB_NOT_APPROVED = 'batch.job_not_approved';

    /** PL-8: a job of the batch already has an ad in another batch that is with the client (an ad sits in one live batch at most). */
    public const string BATCH_JOB_IN_LIVE_BATCH = 'batch.job_in_live_batch';

    /** PL-8: another batch of this wave that is with the client has this name. */
    public const string BATCH_NAME_TAKEN = 'batch.name_taken';

    /** PL-8: a batch needs at least one job. */
    public const string BATCH_EMPTY = 'batch.empty';

    /** PL-8: the brand has no person with portal access, so nobody could review the batch. */
    public const string BATCH_NO_PEOPLE = 'batch.no_people';

    /** PL-8: the brand submitted its feedback on the current sending: the agency answers through rounds, not by withdrawing. */
    public const string BATCH_SUBMITTED = 'batch.submitted';

    /** PL-8: the batch was withdrawn. */
    public const string BATCH_WITHDRAWN = 'batch.withdrawn';

    /** PL-8: the batch (or its draft) changed since it was read (a `revision` that is not the row's). */
    public const string CLIENT_STALE = 'stale';

    /** PL-8 portal: the current sending was submitted; a new comment waits for the next sending. */
    public const string COMMENT_BATCH_SUBMITTED = 'comment.batch_submitted';

    /** PL-8 portal: a comment that was submitted can no longer be edited or deleted. */
    public const string COMMENT_SUBMITTED = 'comment.submitted';

    /** PL-8 portal: the item was sent again; comments and decisions go on the newest sending of the ad. */
    public const string ITEM_SUPERSEDED = 'item.superseded';

    /** PL-8 portal: asking for changes needs a note, or a comment of the brand on that ad (422). */
    public const string DECISION_NEEDS_NOTE_OR_COMMENT = 'decision.needs_note_or_comment';

    /** PL-8 portal: the current sending was submitted; its decisions are final. */
    public const string DECISION_SUBMITTED = 'decision.submitted';

    /** PL-8 Part 2 portal: Submit needs a decision on every ad of the current sending (RQ7). */
    public const string SUBMIT_INCOMPLETE = 'submit.incomplete';

    /** PL-8 Part 2 portal: the current sending was already submitted (by another request). */
    public const string SUBMIT_ALREADY = 'submit.already';

    /** PL-8 Part 2 portal: the agency sent a newer sending; the brand submits on that one. */
    public const string SUBMIT_STALE = 'submit.stale';

    /** PL-8 Part 2 portal: the item belongs to an earlier sending that was already decided; it is not part of the current one. */
    public const string ITEM_NOT_IN_SENDING = 'item.not_in_sending';

    /** PL-8 Part 2: an agency reply goes under a comment of the client conversation only. */
    public const string COMMENT_NOT_CLIENT = 'comment.not_client';

    /** PL-8 Part 2: this submission was already sent to the editor. */
    public const string SUBMISSION_FORWARDED = 'submission.forwarded';

    /** PL-8 Part 2: the client asked for no change in this submission. */
    public const string SUBMISSION_NOTHING_TO_SEND = 'submission.nothing_to_send';

    /** PL-8 Part 2: the batch was sent again since this submission; it can no longer be sent to the editor. */
    public const string SUBMISSION_STALE = 'submission.stale';

    /** PL-8 Part 2: a job of the submission already has an open revision round. */
    public const string JOB_ROUND_OPEN = 'job.round_open';

    /** PL-8 Part 2: no ad of the batch has a newer agency-approved version than the one the client has. */
    public const string BATCH_NOTHING_NEW = 'batch.nothing_new';

    /** PL-8 Part 2: the client has not submitted the current sending yet. */
    public const string BATCH_AWAITING_CLIENT = 'batch.awaiting_client';

    /** PL-8 Part 2: a download needs the brand's submitted approval of that ad. */
    public const string DOWNLOAD_NOT_APPROVED = 'download.not_approved';

    /** PL-8 Part 2: downloads are switched off for this ad (the batch's switch; RQ8 in the library). */
    public const string DOWNLOAD_OFF = 'download.off';

    /** @param  array<string, mixed>  $meta */
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 409, public readonly array $meta = [])
    {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self(self::NOT_FOUND, 'Not found.', 404);
    }
}
