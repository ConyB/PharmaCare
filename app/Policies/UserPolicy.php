<?php

namespace App\Policies;

use App\Models\User;

/**
 * Users & Staff is Administrator-only (ROLE_PERMISSION_MATRIX.md section 26). The organization is checked here too,
 * although the route binding only finds the signed-in Administrator's own organization's users (another
 * organization's user is a 404 before this runs). The guards that must hold under a lock (own account, last
 * Administrator, branch active) are in UserService, not here.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function create(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function update(User $user, User $target): bool
    {
        return $user->isAdministrator() && $user->organization_id === $target->organization_id;
    }

    /** Activate and deactivate. */
    public function changeStatus(User $user, User $target): bool
    {
        return $this->update($user, $target);
    }
}
