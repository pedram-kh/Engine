<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Console;

use App\Modules\Strategy\Handoff\HandoffSweeper;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * PL-6.2 H7: `php artisan handoff:sweep`. Sends the reminders of the day and the "acknowledge date passed" notices, each ONCE (a unique
 * claim row per reminder), safe to run on more than one server. `--now=2026-12-10T09:00:00Z` says what time it is (tests and the walk);
 * `--dry-run` counts what it would send and sends nothing.
 */
final class SweepHandoff extends Command
{
    protected $signature = 'handoff:sweep {--now= : Act as if this were the current time (ISO 8601)} {--dry-run : Count what would be sent; send nothing} {--limit=500 : How many briefs to look at}';

    protected $description = 'Send the hand-off reminders (the day before each date) and the acknowledge-date-passed notices, once each.';

    public function handle(HandoffSweeper $sweeper): int
    {
        $raw = $this->option('now');
        $now = is_string($raw) && $raw !== '' ? CarbonImmutable::parse($raw) : CarbonImmutable::now();
        $result = $sweeper->run($now, (bool) $this->option('dry-run'), max(1, (int) $this->option('limit')));

        $this->line(sprintf('examined %d, reminders %d, overdue %d, passed %d, agency alerts %d', $result['examined'], $result['reminders'], $result['overdue'], $result['passed'], $result['alerts']));

        return self::SUCCESS;
    }
}
