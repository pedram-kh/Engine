<?php

declare(strict_types=1);

namespace App\Core\Tenancy;

use App\Modules\Agencies\Enums\AgencyRole;

/**
 * PL-7.1: the editor wall (docs/reviews/pl-7-plan.md §3). An agency member whose role is `agency_editor` is REFUSED BY DEFAULT on
 * every route that passes `tenancy.agency` ({@see SetTenancyFromAgencyRoute}), answered exactly as a non-member (404), and is let
 * through only on the routes NAMED here. A route is added to this list by name, one by one, never by a pattern, so a new agency route
 * is closed to editors until someone lists it on purpose.
 *
 * The wall does NOT read `editing_enabled`: with the flag off an editor still reaches nothing (every listed route checks the flag
 * itself and answers 404 while it is off).
 *
 * Bound as a singleton so a test can add a throwaway name ({@see self::withExtra()}); production code never calls that.
 */
final class EditorWall
{
    /**
     * Route names an editor may call. Step A of PL-7.1 lists none: the editing routes arrive with step B.
     *
     * @var list<string>
     */
    public const ALLOWED = [];

    /** @var list<string> */
    private array $extra = [];

    /**
     * The listed names, typed (the constant may be empty).
     *
     * @return list<string>
     */
    public static function allowedNames(): array
    {
        return self::ALLOWED;
    }

    /** For tests only: a throwaway route name that is allowed for this instance. */
    public function withExtra(string $routeName): self
    {
        $this->extra[] = $routeName;

        return $this;
    }

    public function allows(?string $routeName): bool
    {
        if ($routeName === null || $routeName === '') {
            return false;
        }

        return in_array($routeName, self::allowedNames(), true) || in_array($routeName, $this->extra, true);
    }

    public function refuses(?AgencyRole $role, ?string $routeName): bool
    {
        return $role === AgencyRole::AgencyEditor && ! $this->allows($routeName);
    }
}
