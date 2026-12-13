<?php

declare(strict_types=1);

namespace App\Modules\Ai\Features;

use App\Modules\Strategy\Features\StrategyEnabled;
use Closure;
use Laravel\Pennant\Feature;

/**
 * PL-9 (Production Line, sprint 9): AI drafts. A person asks for a draft of the USPs or of the messaging matrix, edits it, accepts it or
 * throws it away. One flag for the whole sprint (ruling Q7), never reused. It NEEDS `strategy_enabled` (and so `waves_enabled`).
 *
 * Standing rule (docs/reviews/production-line-sprints.md §3): one flag per sprint. Do not reuse this name for another sprint.
 *
 * Default state = OFF. It stays off in production until the privacy text is live (ruling Q6) and the route for production is ruled (Q1).
 * With it off no AI route answers (the limits' admin routes included), no job sends anything and nothing is spent.
 */
final class AiEnabled
{
    /** Snake-cased registry name (docs/feature-flags.md). Every `Feature::active(...)` MUST use it. */
    public const NAME = 'ai_enabled';

    /** MUST return a Closure (Pennant stores a non-Closure second argument as the literal value). */
    public static function default(): Closure
    {
        return static fn (mixed $scope = null): bool => false;
    }

    /** This flag AND everything it needs. This flag is read FIRST and short-circuits. */
    public static function active(): bool
    {
        return Feature::active(self::NAME) && StrategyEnabled::active();
    }
}
