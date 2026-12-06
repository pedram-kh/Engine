<?php

declare(strict_types=1);

namespace App\Modules\Portal\Events;

/**
 * A client person was added, re-sent or given access again (PL-4.1). Dispatched AFTER COMMIT only, and carries ids, never
 * the address: the mail listener (S8) reads the person by id. `$reinvite` is true for resend and restore.
 */
final class ClientPersonInvited
{
    public function __construct(
        public readonly int $clientPersonId,
        public readonly bool $reinvite,
        /** PL-6X.2: true when a client person (not the agency) added this colleague. */
        public readonly bool $byClient = false,
    ) {}
}
