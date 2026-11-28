<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Listeners;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Core\Tenancy\TenancyContext;
use App\Modules\Campaigns\Events\AssignmentEventContract;
use App\Modules\Campaigns\Events\AssignmentTransitioned;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\StrategyStepState;
use App\Modules\Strategy\Services\StrategyTrackerSync;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Strategy\Services\WaveCreatorGuard;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * PL-3.1 (plan section 8) and PL-3.3 (ruling 10): a creator's status in a wave is DERIVED from the campaign, so no Strategy service
 * sees it change. This listener on {@see AssignmentTransitioned}, which fires inside the state machine's transaction for EVERY
 * campaign in production, keeps two things true after the campaign action has committed:
 *
 *   - on `assignment.accepted`: "the client approved AND the creator accepted moves the card to Selected" (PL-3.1);
 *   - on EVERY event (invited, accepted, declined, cancelled, ...): the Creators step (step 5) of the wave is recomputed and its
 *     tracker row follows rule F1 (PL-3.3), because the creator's status is an input of "done".
 *
 * It obeys six binding conditions, each pinned by a test with a break-revert:
 *
 *   1. The sprint flag is read FIRST, and when it is off (or strategy or waves is off) the listener returns without another query.
 *   2. All flags on: the real work is deferred, and it starts with ONE indexed read (the wave linked to the campaign). A
 *      campaign no wave uses returns there.
 *   3. It acts on every assignment event; only the accept moves a board card.
 *   4. The work runs AFTER the campaign action's transaction has committed (`DB::afterCommit`); it takes the wave lock and reads
 *      the committed state under it.
 *   5. It catches every Throwable, reports it to Sentry with IDS ONLY, and never changes the outcome of the campaign action.
 *   6. It runs with no agency tenancy context (the creator's own request) and needs none.
 *
 * The application side (`CampaignApplicationStatus`) fires no event of its own that was read; {@see self::COVERAGE} says, for every
 * status of both enums, how the wave learns of it, and a test fails when a new case has no row.
 */
final class ReconcileWaveTrackerOnAssignmentChange
{
    public const EVENT_KEY = 'assignment.accepted';

    /** How the wave tracker learns of each status. `event` = this listener; `sync` = not read, covered by `POST .../tracker/sync`. */
    public const COVERAGE = [
        'assignment' => [
            'invited' => 'event', 'declined' => 'event', 'countered' => 'event', 'accepted' => 'event', 'contracted' => 'event', 'producing' => 'event',
            'draft_submitted' => 'event', 'revision_requested' => 'event', 'approved' => 'event', 'rejected' => 'event', 'completed_on_approval' => 'event',
            'posted' => 'event', 'live_verified' => 'event', 'manually_verified' => 'event', 'payment_held' => 'event', 'payment_released' => 'event',
            'cancelled' => 'event',
        ],
        'application' => ['pending' => 'sync', 'accepted' => 'sync', 'rejected' => 'sync'],
    ];

    public function handle(object $event): void
    {
        try {
            if (! $event instanceof AssignmentEventContract) {
                return;
            }
            if (! CreatorsScriptsEnabled::active()) {
                return;
            }

            $assignment = $event->assignment();
            $isAccept = $event->eventKey() === self::EVENT_KEY;
            $ids = ['assignment_id' => $assignment->id, 'campaign_id' => $assignment->campaign_id, 'creator_id' => $assignment->creator_id, 'agency_id' => $assignment->agency_id];

            DB::afterCommit(function () use ($ids, $isAccept): void {
                try {
                    $this->reconcile($ids, $isAccept);
                } catch (Throwable $e) {
                    self::report($e, $ids);
                }
            });
        } catch (Throwable $e) {
            self::report($e, []);
        }
    }

    /**
     * @param  array{assignment_id: int, campaign_id: int, creator_id: int, agency_id: int}  $ids
     */
    private function reconcile(array $ids, bool $isAccept): void
    {
        // The ONE cheap read: the live wave linked to this campaign. A normal campaign has none and stops here.
        $waveId = DB::table('waves')->where('campaign_id', $ids['campaign_id'])->whereNull('deleted_at')->value('id');
        if ($waveId === null) {
            return;
        }

        WaveCreatorGuard::transaction(
            Wave::query()->withoutGlobalScope(BelongsToAgencyScope::class)->whereKey((int) $waveId)->firstOrFail(),
            static function (Wave $locked) use ($ids, $isAccept): void {
                $slot = WaveCreator::query()->withoutGlobalScope(BelongsToAgencyScope::class)
                    ->where('wave_id', $locked->id)->where('creator_id', $ids['creator_id'])->first();
                if ($slot === null) {
                    return;
                }
                if ($isAccept) {
                    WaveCreatorBoardRules::reconcile($locked, $slot, WaveCreatorBoardRules::TRIGGER_ACCEPT);
                }
                // The creator's status is an input of step 5: recompute it and let rule F1 write the row (same transaction, same lock).
                // The creator's own request has no agency context (condition 6): the tracker rows are the agency's, so read and write them as it.
                app(TenancyContext::class)->runAs((int) $locked->agency_id, static fn () => StrategyTrackerSync::reconcile($locked, null, [StrategyStepState::CREATORS]));
            },
        );
    }

    /**
     * Ids and the exception's class and place only: a database error's message can carry bound values, so it is not sent.
     *
     * @param  array<string, int>  $ids
     */
    private static function report(Throwable $e, array $ids): void
    {
        try {
            $note = 'wave tracker reconcile on assignment change failed: '.$e::class.' at '.basename($e->getFile()).':'.$e->getLine();
            foreach ($ids as $key => $value) {
                $note .= " {$key}={$value}";
            }
            \Sentry\captureException(new RuntimeException($note));
        } catch (Throwable) {
            // Reporting must never change the accept either.
        }
    }
}
