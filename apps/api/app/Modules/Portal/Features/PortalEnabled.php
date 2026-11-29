<?php

declare(strict_types=1);

namespace App\Modules\Portal\Features;

use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use Closure;
use Laravel\Pennant\Feature;

/**
 * PL-4 (Production Line, sprint 4): the client portal. The brand's own people sign in with their email and a one-time code
 * and look at what the agency shares. One flag for the whole sprint, never reused. OFF at deploy.
 *
 * It NEEDS `waves_enabled`, `strategy_enabled` and `creators_scripts_enabled`: the portal shows what those create, so every
 * agency endpoint, every portal endpoint and the `features.portal` payload key require all four.
 *
 * Standing rule (docs/reviews/production-line-sprints.md §3): one flag per sprint. Do not reuse this name for another sprint.
 *
 * Default state = OFF. This flag is read FIRST and short-circuits: "off" costs one read.
 */
final class PortalEnabled
{
    /** Snake-cased registry name (docs/feature-flags.md). Every `Feature::active(...)` MUST use it. */
    public const NAME = 'portal_enabled';

    /** MUST return a Closure (Pennant stores a non-Closure second argument as the literal value). */
    public static function default(): Closure
    {
        return static fn (mixed $scope = null): bool => false;
    }

    /** All four flags: the one question every PL-4 gate asks. */
    public static function active(): bool
    {
        return Feature::active(self::NAME)
            && CreatorsScriptsEnabled::active();
    }

    /** The three it needs, without this one (for the "needs" tests). */
    public static function prerequisites(): bool
    {
        return CreatorsScriptsEnabled::active();
    }
}
