<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use RuntimeException;

/**
 * PL-6.3: why a footage action is refused. `errorCode` is stable (the screen turns it into a sentence); the message is plain English
 * and never carries a name, a file name, a note or a link.
 */
final class FootageRefused extends RuntimeException
{
    public const string NOT_FOUND = 'footage.not_found';

    /** PL-6X.1: a script already holds the most extra files it takes (30). */
    public const string EXTRAS_LIMIT = 'footage.extras_limit';

    public const string SLOT_LOCKED = 'footage.slot_locked';

    public const string SLOT_GONE = 'footage.slot_gone';

    public const string TYPE_NOT_ALLOWED = 'footage.type_not_allowed';

    public const string TOO_LARGE = 'footage.too_large';

    public const string EMPTY = 'footage.empty';

    public const string UPLOAD_IN_PROGRESS = 'footage.upload_in_progress';

    public const string UPLOAD_NOT_OPEN = 'footage.upload_not_open';

    public const string UPLOAD_EXPIRED = 'footage.upload_expired';

    public const string PARTS_MISSING = 'footage.parts_missing';

    public const string SIZE_MISMATCH = 'footage.size_mismatch';

    public const string NOT_A_VIDEO = 'footage.not_a_video';

    public const string STORAGE_UNAVAILABLE = 'footage.storage_unavailable';

    public const string INCOMPLETE = 'footage.incomplete';

    public const string BROLL_WARNING = 'footage.broll_warning_unacknowledged';

    public const string ALREADY_SUBMITTED = 'footage.already_submitted';

    public const string NOT_SUBMITTED = 'footage.not_submitted';

    public const string CLIP_CHANGED = 'footage.clip_changed';

    /** PL-6.3 walk (A2): no clip can be started before the creator has acknowledged the brief. */
    public const string NOT_ACKNOWLEDGED = 'footage.not_acknowledged';

    /** PL-6.3 walk (A8): an approved clip goes back to re-film only until editing starts (the card is in edits or later). */
    public const string EDITING_STARTED = 'footage.editing_started';

    public const string ALREADY_DECIDED = 'footage.already_decided';

    public const string NOTE_REQUIRED = 'footage.note_required';

    public const string NOTE_TOO_LONG = 'footage.note_too_long';

    public const string TEXT_TOO_LONG = 'footage.text_too_long';

    public const string LINK_FAILED = 'footage.link_failed';

    public const string DECLINED = 'footage.declined';

    public const string REFILM_PENDING = 'footage.refilm_pending';

    /** @param  array<string, mixed>|null  $meta */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly ?array $meta = null,
    ) {
        parent::__construct($message);
    }
}
