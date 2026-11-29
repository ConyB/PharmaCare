<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\Medicine;
use App\Models\User;

/**
 * ROLE_PERMISSION_MATRIX.md section 9. Everyone may look (list, search, filter, details); the Administrator and the
 * Pharmacist add and edit; only the Administrator activates, deactivates or sets a status. CSV import and its template
 * follow `create`. There is no delete. The organization is also checked here, although the route binding already
 * only finds the signed-in user's own medicines (another organization's medicine is a 404 before this policy runs).
 */
class MedicinePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist, RoleCode::Cashier);
    }

    public function view(User $user, Medicine $medicine): bool
    {
        return $this->viewAny($user) && $user->organization_id === $medicine->organization_id;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }

    public function update(User $user, Medicine $medicine): bool
    {
        return $this->create($user) && $user->organization_id === $medicine->organization_id;
    }

    /** Activate and deactivate. */
    public function changeStatus(User $user, Medicine $medicine): bool
    {
        return $user->isAdministrator() && $user->organization_id === $medicine->organization_id;
    }
}
