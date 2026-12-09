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
     * Route names an editor may call: the editing routes of PL-7.1 (App\Modules\Editing\Routes\api.php), named one by one, never by a
     * pattern, so a new route is refused to an editor until it is added here (and to the route classification). Each route still checks
     * the role itself: an editor reaching `editing.jobs.assign` is refused there (admin and manager only); the wall only decides which
     * routes an editor may knock on.
     *
     * @var list<string>
     */
    public const ALLOWED = [
        'editing.jobs.index',
        'editing.jobs.counts',
        'editing.jobs.show',
        'editing.jobs.claim',
        'editing.jobs.assign',
        'editing.jobs.unassign',
        'editing.jobs.notes',
        'editing.jobs.due',
        'editing.jobs.footage-links',
        'editing.jobs.messages.index',
        'editing.jobs.messages.store',
        'editing.jobs.messages.update',
        'editing.jobs.messages.destroy',
        'editing.waves.settings.show',
        'editing.waves.settings.update',
        'editing.kit.index',
        'editing.kit.uploads.start',
        'editing.kit.uploads.parts',
        'editing.kit.uploads.show',
        'editing.kit.uploads.complete',
        'editing.kit.uploads.abort',
        'editing.kit.destroy',
        'editing.kit.link',
        // PL-7.2: final ads (inside each, the service decides who may do what: only the job's editor uploads and submits).
        'editing.jobs.ads.index',
        'editing.jobs.submit',
        'editing.ads.uploads.start',
        'editing.ads.uploads.parts',
        'editing.ads.uploads.show',
        'editing.ads.uploads.complete',
        'editing.ads.uploads.abort',
        'editing.versions.thumbnail.start',
        'editing.versions.thumbnail.complete',
        'editing.versions.thumbnail.link',
        'editing.versions.play',
        'editing.versions.download',
        'editing.waves.deliverables',
        // PL-7.3: the review player and the revision round.
        'editing.jobs.review',
        'editing.jobs.revisions',
        'editing.jobs.resubmit',
        'editing.versions.comments.index',
        'editing.versions.comments.store',
        'editing.comments.replies.store',
        'editing.comments.update',
        'editing.comments.destroy',
        'editing.comments.done',
        'editing.comments.undone',
        'editing.ads.approve',
        'editing.ads.changes',
    ];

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
