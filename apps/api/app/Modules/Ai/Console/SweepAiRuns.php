<?php

declare(strict_types=1);

namespace App\Modules\Ai\Console;

use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Services\AiRuns;
use Illuminate\Console\Command;

/**
 * PL-9.1: `php artisan ai:sweep`, every fifteen minutes. Closes runs whose worker died, so the page stops waiting and the money that was set
 * aside is counted. A run nobody started cost nothing; one that was running may have been billed, so all of it counts. Runs with the flag off
 * too: it only tidies, and sends nothing.
 */
final class SweepAiRuns extends Command
{
    /** Minutes. Must stay above the job's own timeout (a spec pins it). */
    public const AFTER_MINUTES = 15;

    protected $signature = 'ai:sweep {--dry-run : Count what would be closed; change nothing}';

    protected $description = 'Close AI runs that were left behind by a worker that stopped.';

    public function handle(AiRuns $runs): int
    {
        $old = now()->subMinutes(self::AFTER_MINUTES);
        $left = AiRun::query()->withoutGlobalScopes()
            ->where(static fn ($q) => $q
                ->where(static fn ($q) => $q->where('state', AiRunState::Asked->value)->where('asked_at', '<', $old))
                ->orWhere(static fn ($q) => $q->where('state', AiRunState::Running->value)->where('started_at', '<', $old)))
            ->orderBy('id')->limit(500)->get();

        $closed = 0;
        foreach ($left as $run) {
            if (! $this->option('dry-run')) {
                $started = $run->state === AiRunState::Running;
                $closed += $runs->end($run->id, AiRunState::Failed, $started ? 'worker_stopped' : 'not_started', $started ? null : 0) ? 1 : 0;
            }
        }
        $this->info("AI runs left behind: {$left->count()}, closed: {$closed}".($this->option('dry-run') ? ' (dry run).' : '.'));

        return self::SUCCESS;
    }
}
