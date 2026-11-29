<?php

declare(strict_types=1);

namespace App\Modules\Portal\Events;

use LogicException;

/**
 * A sign-in code was issued to a listed client person (PL-4.1). Dispatched AFTER COMMIT, in the request, to a listener that
 * sends the mail at once. It carries the PLAIN code, so it can never be queued, serialised, dumped or logged: the
 * serialiser throws and the debug output hides the code.
 */
final class ClientCodeIssued
{
    public function __construct(
        public readonly int $clientPersonId,
        private readonly string $code,
    ) {}

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        throw new LogicException('A code event is never queued or serialised.');
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['clientPersonId' => $this->clientPersonId, 'code' => '[hidden]'];
    }

    public function code(): string
    {
        return $this->code;
    }
}
