<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

/**
 * Branch management is Administrator-only. Organization scoping is done by the query that
 * finds the branch (another organization's branch is a 404 before this policy is asked).
 */
class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function create(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->isAdministrator() && $user->organization_id === $branch->organization_id;
    }

    /** Activate and deactivate. */
    public function changeStatus(User $user, Branch $branch): bool
    {
        return $this->update($user, $branch);
    }
}
