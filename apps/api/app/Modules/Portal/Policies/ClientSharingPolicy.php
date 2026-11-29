<?php

declare(strict_types=1);

namespace App\Modules\Portal\Policies;

use App\Core\Tenancy\CurrentAgencyRole;
use App\Modules\Identity\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * PL-4.2 ruling 3. Switching sharing, ticking creators and concepts, and pressing Notify: admin and manager. Seeing what is shared,
 * the seen record and Preview as client: any agency role. The role is the one in the agency of the current request
 * ({@see CurrentAgencyRole}), never `users.type`.
 */
final class ClientSharingPolicy
{
    use HandlesAuthorization;

    public function view(User $user): bool
    {
        return CurrentAgencyRole::for($user) !== null;
    }

    public function preview(User $user): bool
    {
        return CurrentAgencyRole::for($user) !== null;
    }

    public function share(User $user): bool
    {
        return CurrentAgencyRole::canManage($user);
    }

    public function notify(User $user): bool
    {
        return CurrentAgencyRole::canManage($user);
    }
}
