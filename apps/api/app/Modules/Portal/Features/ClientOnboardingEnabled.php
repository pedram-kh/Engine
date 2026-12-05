<?php

declare(strict_types=1);

namespace App\Modules\Portal\Features;

use Closure;
use Laravel\Pennant\Feature;

/**
 * PL-6X (Production Line, sprint 6X): the client onboarding questionnaire now, the portal's Home, Files and Team later.
 * One flag for the sprint's client side, never reused. OFF at deploy. Ruling of Pedram, 2026-12-05 (PL-6X.1 ruling 3).
 *
 * It NEEDS `portal_enabled` (and so every flag `portal_enabled` needs). The creator extras of the same chunk (audio, "Extra files")
 * are NOT behind this flag: they stay behind `handoff_enabled`.
 *
 * Default state = OFF. This flag is read FIRST and short-circuits: "off" costs one read.
 */
final class ClientOnboardingEnabled
{
    /** Snake-cased registry name (docs/feature-flags.md). Every `Feature::active(...)` MUST use it. */
    public const NAME = 'client_onboarding_enabled';

    /** MUST return a Closure (Pennant stores a non-Closure second argument as the literal value). */
    public static function default(): Closure
    {
        return static fn (mixed $scope = null): bool => false;
    }

    /** This flag and the portal (which carries its own prerequisites). */
    public static function active(): bool
    {
        return Feature::active(self::NAME)
            && PortalEnabled::active();
    }

    /** What it needs, without this flag (for the "needs" tests). */
    public static function prerequisites(): bool
    {
        return PortalEnabled::active();
    }
}
