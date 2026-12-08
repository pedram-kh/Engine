<?php

declare(strict_types=1);

namespace App\Modules\Editing\Console;

use App\Modules\Editing\Services\EditingAdSweeper;
use Illuminate\Console\Command;

/**
 * PL-7.2: `php artisan editing:uploads-sweep`. Cleans what editing uploads leave behind: abandoned ad uploads (seven days), ad uploads
 * stuck in "finishing", the objects of aborted ones, unfinished thumbnails, and abandoned brand-kit uploads (tech-debt row 137). A NEW
 * command: the footage sweeper is not changed. Safe on more than one server; `--dry-run` only counts.
 */
final class SweepEditingUploads extends Command
{
    protected $signature = 'editing:uploads-sweep {--dry-run : Count what would be done; change nothing} {--limit=200 : How many rows of each kind to look at}';

    protected $description = 'Abort abandoned ad and brand-kit uploads, finish stuck ad uploads, and delete what aborted ones left in the store.';

    public function handle(EditingAdSweeper $sweeper): int
    {
        $dry = (bool) $this->option('dry-run');
        $r = $sweeper->run($dry, max(1, (int) $this->option('limit')));
        $this->line(sprintf('%sabandoned %d, finished %d, purged %d, purge failed %d, thumbnails %d, kit abandoned %d', $dry ? '[dry run] ' : '', $r['abandoned'], $r['finished'], $r['purged'], $r['purge_failed'], $r['thumbnails'], $r['kit_abandoned']));

        return self::SUCCESS;
    }
}
