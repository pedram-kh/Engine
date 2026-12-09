<?php

declare(strict_types=1);

namespace App\Modules\Editing\Features;

use App\Modules\Portal\Features\PortalEnabled;
use Closure;
use Laravel\Pennant\Feature;

/**
 * PL-8 (Production Line, sprint 8): client ad review. The agency sends approved ads to the brand in batches; the brand's people watch
 * the SENT version, comment and decide in the portal. One flag for the whole sprint, never reused. It NEEDS `editing_enabled` (and so
 * every flag that one needs) and `portal_enabled` (and so the flags that one needs).
 *
 * Standing rule (docs/reviews/production-line-sprints.md §3): one flag per sprint. Do not reuse this name for another sprint.
 *
 * Default state = OFF. This flag is read FIRST and short-circuits. Part P of PL-8 (the portal cookies) is NOT behind it.
 */
final class ClientAdReviewEnabled
{
    /** Snake-cased registry name (docs/feature-flags.md). Every `Feature::active(...)` MUST use it. */
    public const NAME = 'client_ad_review_enabled';

    /** MUST return a Closure (Pennant stores a non-Closure second argument as the literal value). */
    public static function default(): Closure
    {
        return static fn (mixed $scope = null): bool => false;
    }

    /** This flag AND everything it needs. This flag is read FIRST and short-circuits. */
    public static function active(): bool
    {
        return Feature::active(self::NAME)
            && EditingEnabled::active()
            && PortalEnabled::active();
    }
}
