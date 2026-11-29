<?php

declare(strict_types=1);

namespace App\Modules\Erasure\ClientPeople;

use App\Modules\Erasure\Execution\DatabaseAuditScrub;

/**
 * The audit scrub of "Delete person" (PL-4.1 plan B9, predicate S6): the IP and the user agent are cleared on every audit
 * row a client person acted in. The door other modules may use; the write itself stays in {@see DatabaseAuditScrub}, the
 * one place allowed to update `audit_logs`.
 */
final class ClientPersonAuditScrub
{
    public static function run(int $clientPersonId): int
    {
        return (new DatabaseAuditScrub)->scrubClientPerson($clientPersonId);
    }
}
