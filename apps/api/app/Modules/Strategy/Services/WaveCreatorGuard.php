<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Waves\Models\Wave;
use Closure;

/**
 * THE one door of every creator write (PL-3.1 plan 3.2, gate B37): one transaction whose FIRST statement is the wave row
 * lock, so two creator writes, a decision, a campaign accept (through the listener), and a wave edit serialise per wave and
 * cannot deadlock. A source-string test fails when a creator writer opens a bare `DB::transaction(`.
 *
 * From PL-3.3 the body of {@see self::transaction()} is `StrategyTrackerSync::transaction` (the lock is its first step).
 */
final class WaveCreatorGuard
{
    /** Must be called inside a transaction. */
    public static function lockWave(Wave $wave): Wave
    {
        return StrategyGuard::lockWave($wave);
    }

    /**
     * @template T
     *
     * @param  Closure(Wave): T  $change  receives the LOCKED wave
     * @return T
     */
    public static function transaction(Wave $wave, Closure $change): mixed
    {
        // PL-3.3: a creator write (add, replace, remove, decide, a campaign accept) can move step 5 and, through the scripts a
        // removal archives or deletes, step 6: it runs through the tracker choke point.
        return StrategyTrackerSync::transaction($wave, null, [StrategyStepState::CREATORS, StrategyStepState::SCRIPTS], static function () use ($wave, $change): mixed {
            return $change(self::lockWave($wave));
        });
    }
}
