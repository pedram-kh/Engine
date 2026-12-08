<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;

/**
 * PL-7.1: who may do what on the editing routes (plan §2). The role is read for the agency of the request (`tenancy.agency` has already
 * checked the membership and, for an editor, the allow-list). Every refusal is the same 404 as a job that does not exist, so nothing
 * tells a person what exists outside what they may see.
 */
final class EditingAccess
{
    public static function isEditor(User $user): bool
    {
        return CurrentAgencyRole::isEditor($user);
    }

    /** Admin, manager or staff of the request's agency (never an editor). */
    public static function isTeam(User $user): bool
    {
        return CurrentAgencyRole::for($user) !== null;
    }

    public static function canManage(User $user): bool
    {
        return CurrentAgencyRole::canManage($user);
    }

    /** @throws EditingRefused */
    public static function assertEditor(User $user): void
    {
        if (! self::isEditor($user)) {
            throw EditingRefused::notFound();
        }
    }

    /** @throws EditingRefused */
    public static function assertTeam(User $user): void
    {
        if (! self::isTeam($user)) {
            throw EditingRefused::notFound();
        }
    }

    /** @throws EditingRefused */
    public static function assertManager(User $user): void
    {
        if (! self::canManage($user)) {
            throw EditingRefused::notFound();
        }
    }

    /** The job's own editor, or anyone of the team (admin, manager, staff). */
    public static function worksOn(User $user, EditingJob $job): bool
    {
        return self::isTeam($user) || ($job->editor_user_id === $user->id && self::isEditor($user));
    }

    /** The job page: the job's editor, the team, and any editor while the job is in the pool (a read-only preview). */
    public static function maySee(User $user, EditingJob $job): bool
    {
        return self::worksOn($user, $job) || (self::isEditor($user) && EditingJobs::inPool($job));
    }

    /** Is this user an accepted, live editor of this agency? (the target of an assignment) */
    public static function isEditorOf(int $userId, int $agencyId): bool
    {
        return AgencyMembership::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('agency_id', $agencyId)->where('user_id', $userId)
            ->where('role', AgencyRole::AgencyEditor->value)->whereNotNull('accepted_at')->whereNull('deleted_at')->exists();
    }
}
