<?php

declare(strict_types=1);

namespace App\Modules\Agencies\Features;

use Closure;
use Laravel\Pennant\Feature;

/**
 * PL-7.1 Part R (Pedram's ruling R-7, 2026-12-08): a platform admin removes a member from an agency, in the admin panel, with a reason.
 * Its own flag, independent of `editing_enabled`: it needs no other flag.
 *
 * Default state = OFF. Off: the admin agency page's members list gains no Remove action (the members index does not announce it) and the
 * removal route answers 404. Nothing else reads it: a member removed while it was on stays removed when it is switched off.
 */
final class MemberRemovalEnabled
{
    /** Snake-cased registry name (docs/feature-flags.md). Every `Feature::active(...)` MUST use it. */
    public const NAME = 'member_removal_enabled';

    /** MUST return a Closure (Pennant stores a non-Closure second argument as the literal value). */
    public static function default(): Closure
    {
        return static fn (mixed $scope = null): bool => false;
    }

    public static function active(): bool
    {
        return Feature::active(self::NAME);
    }
}
