<?php

declare(strict_types=1);

namespace App\Modules\Portal\Events;

/** PL-6X.2: an agency user asked the brand's people for a file. Dispatched AFTER COMMIT only, and carries an id, never the title or an address. */
final class FileRequested
{
    public function __construct(public readonly int $fileRequestId) {}
}
