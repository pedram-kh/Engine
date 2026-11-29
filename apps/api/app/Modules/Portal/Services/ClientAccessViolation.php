<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use RuntimeException;

/** A refused client-access action (PL-4.1): an HTTP status and a stable code, never a name or an address in the message. */
final class ClientAccessViolation extends RuntimeException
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
}
