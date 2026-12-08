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
