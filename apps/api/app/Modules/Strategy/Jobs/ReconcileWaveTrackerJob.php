<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Jobs;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Core\Tenancy\TenancyContext;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Listeners\ReconcileWaveTrackerOnAssignmentChange;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\StrategyStepState;
use App\Modules\Strategy\Services\StrategyTrackerSync;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Strategy\Services\WaveCreatorGuard;
use App\Modules\Waves\Models\Wave;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * PL-3.3 ruling 10, the work of {@see ReconcileWaveTrackerOnAssignmentChange}: takes the wave lock, moves a board card on an accept,
 * and recomputes step 5 so rule F1 writes its row. IDS ONLY. It re-reads the flag when it runs (a flag turned off in between makes it
 * a no-op), waits for the lock on a worker (never in a request), has a 60 s timeout,
 * retries 3 times with a backoff, and reports a final failure to Sentry. The default queue.
 */
final class ReconcileWaveTrackerJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [5, 30];

    public function __construct(
        public readonly int $waveId,
        public readonly int $creatorId,
        public readonly bool $isAccept,
        public readonly int $assignmentId,
    ) {}

    public function handle(): void
    {
        if (! CreatorsScriptsEnabled::active()) {
            return;
        }
        $wave = Wave::query()->withoutGlobalScope(BelongsToAgencyScope::class)->whereKey($this->waveId)->first();
        if ($wave === null) {
            return;
        }
        $creatorId = $this->creatorId;
        $isAccept = $this->isAccept;

        WaveCreatorGuard::transaction($wave, static function (Wave $locked) use ($creatorId, $isAccept): void {
            $slot = WaveCreator::query()->withoutGlobalScope(BelongsToAgencyScope::class)
                ->where('wave_id', $locked->id)->where('creator_id', $creatorId)->first();
            if ($slot === null) {
                return;
            }
            if ($isAccept) {
                WaveCreatorBoardRules::reconcile($locked, $slot, WaveCreatorBoardRules::TRIGGER_ACCEPT);
            }
            // The tracker rows are the agency's: read and write them as it (a queue worker has no agency context either).
            app(TenancyContext::class)->runAs((int) $locked->agency_id, static fn () => StrategyTrackerSync::reconcile($locked, null, [StrategyStepState::CREATORS]));
        });
    }

    public function failed(Throwable $e): void
    {
        ReconcileWaveTrackerOnAssignmentChange::report($e, ['assignment_id' => $this->assignmentId, 'creator_id' => $this->creatorId, 'wave_id' => $this->waveId]);
    }
}
