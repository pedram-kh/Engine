<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use RuntimeException;

/** A refused sharing action (PL-4.2): an HTTP status and a stable code, never a name or a text in the message. */
final class ClientSharingViolation extends RuntimeException
{
    /** @param array<string, mixed> $meta */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $meta = [],
    ) {
        parent::__construct($message);
    }

    public static function scriptsNeedCreators(): self
    {
        return new self(422, 'portal.scripts_need_creators', 'Scripts can be shared only while Creators is shared for the same market.');
    }

    public static function wrongMarket(): self
    {
        return new self(422, 'portal.market_rule', 'USPs are shared per wave; every other section is shared per market.');
    }
}
