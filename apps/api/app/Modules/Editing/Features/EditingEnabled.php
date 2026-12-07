<?php

declare(strict_types=1);

namespace App\Modules\Editing\Features;

use App\Modules\Strategy\Features\HandoffEnabled;
use Closure;
use Laravel\Pennant\Feature;

/**
 * PL-7 (Production Line, sprint 7): video editing. One flag for the whole sprint (PL-7.1 Editors and jobs, PL-7.2 Final ads and
 * deliverables, PL-7.3 Review player and revision rounds), never reused. It NEEDS `handoff_enabled` (and so every flag that one needs).
 *
 * Standing rule (docs/reviews/production-line-sprints.md §3): one flag per sprint. Do not reuse this name for another sprint.
 *
 * Default state = OFF. This flag is read FIRST and short-circuits. The editor WALL never reads it (pl-7-plan.md §3): with the flag off
 * an editor still reaches nothing of the agency.
 */
final class EditingEnabled
{
    /** Snake-cased registry name (docs/feature-flags.md). Every `Feature::active(...)` MUST use it. */
    public const NAME = 'editing_enabled';

    /** MUST return a Closure (Pennant stores a non-Closure second argument as the literal value). */
    public static function default(): Closure
    {
        return static fn (mixed $scope = null): bool => false;
    }

    /** This flag AND everything it needs. This flag is read FIRST and short-circuits. */
    public static function active(): bool
    {
        return Feature::active(self::NAME)
            && HandoffEnabled::active();
    }
}
