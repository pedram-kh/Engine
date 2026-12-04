<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use RuntimeException;

/**
 * PL-6.2: why a hand-off action is refused. The `errorCode` is stable (the screen turns it into a sentence); the message is plain
 * English and never carries a name, a brand, a campaign or any text a person wrote.
 */
final class HandoffRefused extends RuntimeException
{
    public const string NOT_FOUND = 'handoff.not_found';

    public const string NOT_READY = 'handoff.not_ready';

    public const string ALREADY_SENT = 'handoff.already_sent';

    public const string NOT_SENT = 'handoff.not_sent';

    public const string DECLINED = 'handoff.declined';

    public const string EXCLUSIVE_ELSEWHERE = 'handoff.exclusive_elsewhere';

    public const string WARNINGS_UNACKNOWLEDGED = 'handoff.warnings_unacknowledged';

    public const string DATES_OUT_OF_ORDER = 'handoff.dates_out_of_order';

    public const string DATE_IN_THE_PAST = 'handoff.date_in_the_past';

    public const string SCRIPT_HAS_NO_TEXT = 'handoff.script_has_no_text';

    public const string NO_UPDATE_PENDING = 'handoff.no_update_pending';

    public const string RESEND_TOO_SOON = 'handoff.resend_too_soon';

    public const string ANSWER_LOCKED = 'answer.locked_after_send';

    public const string REASON_REQUIRED = 'brief.reason_required';

    /** PL-6.3: once the footage is submitted the creator can no longer decline. */
    public const string FOOTAGE_SUBMITTED = 'brief.footage_submitted';

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
        public readonly ?array $meta = null,
    ) {
        parent::__construct($message);
    }
}
