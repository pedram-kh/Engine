<?php

declare(strict_types=1);

namespace App\Modules\Portal\Console;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Portal\Models\ClientSectionView;
use App\Modules\Portal\Services\SeenRecorder;
use Illuminate\Console\Command;

/**
 * Deletes seen records not seen for 12 months (PL-4.2 ruling 12). Safe by hand: `php artisan portal:prune-seen --dry-run`.
 */
final class PruneSeenRecords extends Command
{
    protected $signature = 'portal:prune-seen {--dry-run : Count what would be removed; delete nothing}';

    protected $description = 'Delete the seen record of client people not seen for 12 months.';

    public function handle(): int
    {
        $query = ClientSectionView::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('last_seen_at', '<', now()->subMonths(SeenRecorder::KEEP_MONTHS));
        if ($this->option('dry-run')) {
            $this->info('Dry run: '.$query->count().' would be removed.');

            return self::SUCCESS;
        }
        $this->info('Removed '.$query->delete().'.');

        return self::SUCCESS;
    }
}
