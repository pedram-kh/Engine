<?php

declare(strict_types=1);

namespace App\Modules\Agencies\Services;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;

/**
 * PL-7.1: who may be invited as an editor, and who may accept (pl-7-plan.md §3, Q2; ruling R1).
 *
 *  - The role `agency_editor` exists only while `editing_enabled` (and everything it needs) is on: inviting or accepting it with the
 *    flag off is refused (`invitation.role_not_available`).
 *  - One agency per editor account, by rule: an address that is already a creator, or an accepted live member of ANY agency, cannot be
 *    invited as an editor, and cannot accept an editor invitation; an account that is an editor somewhere cannot accept any other
 *    invitation. All three answer the SAME code and sentence (`invitation.editor_must_be_new`), which never says where the address is
 *    known (creator or which agency).
 */
final class EditorInvitationRules
{
    public const CODE_NOT_AVAILABLE = 'invitation.role_not_available';

    public const TITLE_NOT_AVAILABLE = 'This role is not available.';

    public const CODE_MUST_BE_NEW = 'invitation.editor_must_be_new';

    public const TITLE_MUST_BE_NEW = 'This address cannot be used for an editor. Editors need an address that is not used on Catalyst yet.';

    public function roleAvailable(AgencyRole $role): bool
    {
        return $role !== AgencyRole::AgencyEditor || EditingEnabled::active();
    }

    /** At invitation time: may this address be invited with this role? */
    public function addressMayBeInvited(string $email, AgencyRole $role): bool
    {
        if ($role !== AgencyRole::AgencyEditor) {
            return true;
        }
        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();

        return $user === null || ! $this->isCreatorOrMember($user);
    }

    /** At accept time (an existing account): may this account accept this invitation of `$agencyId`? */
    public function accountMayAccept(User $user, AgencyRole $role, int $agencyId): bool
    {
        if ($role === AgencyRole::AgencyEditor) {
            return ! $this->isCreatorOrMember($user);
        }

        // An editor's account belongs to one agency only: it cannot join another agency in any role.
        return ! AgencyMembership::withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('user_id', $user->id)
            ->where('agency_id', '!=', $agencyId)
            ->where('role', AgencyRole::AgencyEditor->value)
            ->whereNotNull('accepted_at')
            ->whereNull('deleted_at')
            ->exists();
    }

    private function isCreatorOrMember(User $user): bool
    {
        if ($user->type === UserType::Creator || Creator::query()->withoutGlobalScopes()->where('user_id', $user->id)->exists()) {
            return true;
        }

        return AgencyMembership::withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('user_id', $user->id)
            ->whereNotNull('accepted_at')
            ->whereNull('deleted_at')
            ->exists();
    }
}
