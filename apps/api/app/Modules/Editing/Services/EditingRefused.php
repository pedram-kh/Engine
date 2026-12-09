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
