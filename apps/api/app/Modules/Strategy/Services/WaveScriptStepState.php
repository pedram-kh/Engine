<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Strategy\Enums\ScriptStatus;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Waves\Models\Wave;

/**
 * The state of step 6 (Scripts), per market and for the wave (PL-3.3, ruling 4):
 *
 *   not started   the market has no live script
 *   in progress   at least one live script, and the market is not done
 *   done          EVERY creator in the market has at least one live script AND every live script is Approved
 *
 * Archived scripts count for nothing. A script that is Approved and then edited stays Approved (ruling 5): the step stays done
 * and {@see self::readMarkets()} counts it as `edited_since_approval` for the warning. The wave is done when done in every market,
 * not started when no market started. Approving a creator (step 5) and approving a script are separate: this never reads the
 * creator's decision.
 */
final class WaveScriptStepState
{
    public const STEP = 'scripts';

    /**
     * One market's state from its counts.
     *
     * @param  int  $live  live scripts in the market
     * @param  int  $notApproved  live scripts that are not Approved
     * @param  int  $creatorsWithoutScript  creators (slots) of the market with no live script
     */
    public static function market(int $live, int $notApproved = 0, int $creatorsWithoutScript = 0): string
    {
        if ($live === 0) {
            return StrategyStepState::NOT_STARTED;
        }

        return $notApproved === 0 && $creatorsWithoutScript === 0 ? StrategyStepState::DONE : StrategyStepState::IN_PROGRESS;
    }

    /**
     * @param  list<string>  $marketStates
     * @return array{state: string, markets_total: int, markets_started: int, markets_done: int}
     */
    public static function wave(array $marketStates): array
    {
        $total = count($marketStates);
        $started = count(array_filter($marketStates, static fn (string $s): bool => $s !== StrategyStepState::NOT_STARTED));
        $done = count(array_filter($marketStates, static fn (string $s): bool => $s === StrategyStepState::DONE));

        return [
            'state' => match (true) {
                $total === 0 => StrategyStepState::NOT_STARTED,
                $done === $total => StrategyStepState::DONE,
                $started === 0 => StrategyStepState::NOT_STARTED,
                default => StrategyStepState::IN_PROGRESS,
            },
            'markets_total' => $total,
            'markets_started' => $started,
            'markets_done' => $done,
        ];
    }

    /**
     * The counts and the state of every market that has a creator or a live script, from FOUR constant queries however many
     * scripts there are. A market with neither is absent (not started, all zero).
     *
     * @return array<int, array{state: string, live: int, approved: int, client_review: int, creators: int, creators_without_script: int, edited_since_approval: int}> by market id
     */
    public static function readMarkets(Wave $wave): array
    {
        $scripts = WaveScript::query()->where('wave_id', $wave->id)->whereNull('archived_at')->whereNotNull('wave_creator_id')
            ->get(['id', 'market_id', 'wave_creator_id', 'status', 'revision']);
        $slots = WaveCreator::query()->where('wave_id', $wave->id)->get(['id', 'market_id']);

        // For the approved scripts: the revision the newest approved decision's version carried.
        $approvedIds = $scripts->filter(static fn (WaveScript $s): bool => $s->status === ScriptStatus::Approved)->pluck('id')->all();
        $revisionAtApproval = [];
        if ($approvedIds !== []) {
            $versionOf = [];
            foreach (WaveScriptDecision::query()->whereIn('script_id', $approvedIds)->where('status', 'approved')->orderBy('id')->get(['script_id', 'version_id']) as $d) {
                $versionOf[$d->script_id] = $d->version_id;
            }
            $revisions = WaveScriptVersion::query()->whereIn('id', array_values($versionOf))->pluck('script_revision', 'id');
            foreach ($versionOf as $scriptId => $versionId) {
                $revisionAtApproval[$scriptId] = $revisions[$versionId] ?? null;
            }
        }

        $out = [];
        foreach ($slots->groupBy('market_id') as $marketId => $marketSlots) {
            $out[(int) $marketId] = ['state' => StrategyStepState::NOT_STARTED, 'live' => 0, 'approved' => 0, 'client_review' => 0, 'creators' => $marketSlots->count(), 'creators_without_script' => 0, 'edited_since_approval' => 0];
        }
        $withScript = [];
        foreach ($scripts as $s) {
            $m = (int) $s->market_id;
            $out[$m] ??= ['state' => StrategyStepState::NOT_STARTED, 'live' => 0, 'approved' => 0, 'client_review' => 0, 'creators' => 0, 'creators_without_script' => 0, 'edited_since_approval' => 0];
            $out[$m]['live']++;
            $withScript[$m][$s->wave_creator_id] = true;
            if ($s->status === ScriptStatus::Approved) {
                $out[$m]['approved']++;
                if (($revisionAtApproval[$s->id] ?? null) !== null && $revisionAtApproval[$s->id] !== $s->revision) {
                    $out[$m]['edited_since_approval']++;
                }
            } elseif ($s->status === ScriptStatus::ClientReview) {
                $out[$m]['client_review']++;
            }
        }
        foreach ($out as $m => &$row) {
            $row['creators_without_script'] = max(0, $row['creators'] - count($withScript[$m] ?? []));
            $row['state'] = self::market($row['live'], $row['live'] - $row['approved'], $row['creators_without_script']);
        }
        unset($row);

        return $out;
    }
}
