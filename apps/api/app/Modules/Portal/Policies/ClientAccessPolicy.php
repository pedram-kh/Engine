<?php

declare(strict_types=1);

namespace App\Modules\Portal\Policies;

use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * PL-4.1 ruling 7. See the list and the portal link: any agency role. Add, resend, remove access, restore access: admin and
 * manager. Delete person: admin. The role is the one in the agency of the current request ({@see CurrentAgencyRole}), never `users.type`.
 */
final class ClientAccessPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return CurrentAgencyRole::for($user) !== null;
    }

    public function manage(User $user): bool
    {
        return CurrentAgencyRole::canManage($user);
    }

    public function delete(User $user, ?ClientPerson $person = null): bool
    {
        return CurrentAgencyRole::for($user) === AgencyRole::AgencyAdmin;
    }
}
