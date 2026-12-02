<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Features;

use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Strategy\Support\WaveWording;
use App\Modules\Waves\Features\WavesEnabled;
use Closure;
use Laravel\Pennant\Feature;

/**
 * PL-6 (Production Line, sprint 6): hand-off and footage. One flag for the whole sprint (PL-6.1 What creators are told,
 * PL-6.2 Sending the brief, PL-6.3 Footage), never reused. It NEEDS `waves_enabled`, `strategy_enabled`,
 * `creators_scripts_enabled` and `portal_enabled`.
 *
 * Standing rule (docs/reviews/production-line-sprints.md §3): one flag per sprint. Do not reuse this name for another sprint.
 *
 * Default state = OFF. This flag is read FIRST and short-circuits. A NORMAL campaign never reaches this class: ask
 * {@see WaveWording::applies()}, which checks the campaign type before the flag.
 */
final class HandoffEnabled
{
    /** Snake-cased registry name (docs/feature-flags.md). Every `Feature::active(...)` MUST use it. */
    public const NAME = 'handoff_enabled';

    /** MUST return a Closure (Pennant stores a non-Closure second argument as the literal value). */
    public static function default(): Closure
    {
        return static fn (mixed $scope = null): bool => false;
    }

    /** All five flags: the one question every PL-6 gate asks. This flag is read FIRST and short-circuits. */
    public static function active(): bool
    {
        return Feature::active(self::NAME)
            && PortalEnabled::active();
    }

    /** The four it needs, without this one (for the "needs" tests). */
    public static function prerequisites(): bool
    {
        return Feature::active(WavesEnabled::NAME)
            && StrategyEnabled::active()
            && CreatorsScriptsEnabled::active()
            && PortalEnabled::active();
    }
}
