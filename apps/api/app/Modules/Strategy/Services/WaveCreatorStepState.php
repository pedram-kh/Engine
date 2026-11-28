<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveCreatorDecision;
use App\Modules\Waves\Models\Wave;

/**
 * The state of the Creators step (PL-3.1 plan 1.8, Q8), per market and for the wave. Pure: it reads slots the caller already
 * loaded, so it costs no query of its own.
 *
 *   not started   no creators in the market
 *   in progress   at least one creator and the market is not done
 *   done          at least one creator is Confirmed AND Approved by the client, and EVERY creator is Declined or
 *                 (Confirmed and Approved). Persona coverage is a warning, never a condition.
 *
 * The wave step is done when done in EVERY market, not started when not started in every market, else in progress. From PL-3.3
 * the tracker row `ugc.creators` follows this (rule F1) while the sprint flag is on: {@see self::readMarkets()} is the read the
 * tracker uses, with the same derived status the screen shows.
 */
final class WaveCreatorStepState
{
    public const STEP = 'creators';

    /**
     * @param  list<array{status: string, approved: bool}>  $slots  the slots of ONE market
     */
    public static function market(array $slots): string
    {
        if ($slots === []) {
            return StrategyStepState::NOT_STARTED;
        }

        $anyAgreed = false;
        foreach ($slots as $slot) {
            $agreed = $slot['status'] === WaveCreatorStatus::CONFIRMED && $slot['approved'];
            if ($agreed) {
                $anyAgreed = true;

                continue;
            }
            if ($slot['status'] !== WaveCreatorStatus::DECLINED) {
                return StrategyStepState::IN_PROGRESS;
            }
        }

        return $anyAgreed ? StrategyStepState::DONE : StrategyStepState::IN_PROGRESS;
    }

    /**
     * @param  list<string>  $marketStates
     * @return array{state: string, markets_done: int, markets_total: int}
     */
    public static function wave(array $marketStates): array
    {
        $total = count($marketStates);
        $done = count(array_filter($marketStates, static fn (string $s): bool => $s === StrategyStepState::DONE));
        $any = count(array_filter($marketStates, static fn (string $s): bool => $s !== StrategyStepState::NOT_STARTED));

        return [
            'state' => match (true) {
                $total === 0 => StrategyStepState::NOT_STARTED,
                $done === $total => StrategyStepState::DONE,
                $any === 0 => StrategyStepState::NOT_STARTED,
                default => StrategyStepState::IN_PROGRESS,
            },
            'markets_done' => $done,
            'markets_total' => $total,
        ];
    }

    /**
     * The state and slot count of every market with a creator, read the way the Creators screen reads: the status is DERIVED from
     * the campaign's application and assignment, "approved" is the newest client decision. Five queries however many creators.
     *
     * @return array<int, array{state: string, count: int}> by market id; a market with no creator is absent
     */
    public static function readMarkets(Wave $wave): array
    {
        $slots = WaveCreator::query()->where('wave_id', $wave->id)->get(['id', 'market_id', 'creator_id']);
        if ($slots->isEmpty()) {
            return [];
        }
        ['applications' => $applications, 'assignments' => $assignments] = WaveCreatorSource::maps($wave, WaveCreatorSource::campaign($wave));

        /** @var array<int, bool> $approved wave creator id => the newest decision is Approved */
        $approved = [];
        foreach (WaveCreatorDecision::query()->where('wave_id', $wave->id)->orderBy('id')->get(['wave_creator_id', 'status']) as $d) {
            $approved[$d->wave_creator_id] = $d->status === CreatorDecisionStatus::Approved;
        }

        $by = [];
        foreach ($slots as $slot) {
            $derived = WaveCreatorStatus::derive($applications->get($slot->creator_id), $assignments->get($slot->creator_id));
            $by[(int) $slot->market_id][] = ['status' => $derived['status'], 'approved' => $approved[$slot->id] ?? false];
        }

        $out = [];
        foreach ($by as $marketId => $rows) {
            $out[$marketId] = ['state' => self::market($rows), 'count' => count($rows)];
        }

        return $out;
    }
}
