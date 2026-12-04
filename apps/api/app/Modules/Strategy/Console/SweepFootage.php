<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Console;

use App\Modules\Strategy\Footage\FootageSweeper;
use Illuminate\Console\Command;

/**
 * PL-6.3: `php artisan handoff:footage-sweep`. Cleans what footage uploads leave behind: abandoned uploads (no part for seven days),
 * uploads that were created but never got an id from the store, uploads stuck in "finishing", and the objects of replaced or aborted
 * clips (deleted only after the clip that replaced them was whole). Safe to run on more than one server; `--dry-run` only counts.
 */
final class SweepFootage extends Command
{
    protected $signature = 'handoff:footage-sweep {--dry-run : Count what would be done; change nothing} {--limit=200 : How many rows of each kind to look at}';

    protected $description = 'Abort abandoned footage uploads, finish stuck ones, and delete the objects of replaced or aborted clips.';

    public function handle(FootageSweeper $sweeper): int
    {
        $r = $sweeper->run((bool) $this->option('dry-run'), max(1, (int) $this->option('limit')));
        $this->line(sprintf('abandoned %d, never started %d, finished %d, purged %d, purge failed %d', $r['abandoned'], $r['never_started'], $r['finished'], $r['purged'], $r['purge_failed']));

        return self::SUCCESS;
    }
}
