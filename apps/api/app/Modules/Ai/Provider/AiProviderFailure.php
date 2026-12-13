<?php

declare(strict_types=1);

namespace App\Modules\Ai\Provider;

use RuntimeException;

/**
 * The provider did not give an answer. Carries a CODE only: never the provider's own message, the address, a header or a piece of what was
 * sent (all of them could end in a log). It is thrown without a `previous` for the same reason.
 */
final class AiProviderFailure extends RuntimeException
{
    public const DOWN = 'provider_down';

    public const TIMEOUT = 'provider_timeout';

    public const BUSY = 'provider_busy';

    public const KEY = 'provider_key_refused';

    public const BILLING = 'provider_billing';

    public const REJECTED = 'provider_rejected_request';

    public const TOO_LARGE = 'provider_too_large';

    public const ANSWER = 'provider_answer_unreadable';

    public const UNAVAILABLE = 'provider_unavailable';

    public function __construct(
        public readonly string $failureCode,
        /** Worth one more try after a moment. */
        public readonly bool $retryable = false,
        /** We cannot know whether the provider bills it, so its highest possible cost is counted. */
        public readonly bool $maybeBilled = false,
    ) {
        parent::__construct($failureCode);
    }
}
