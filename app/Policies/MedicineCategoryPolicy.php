<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\MedicineCategory;
use App\Models\User;

/**
 * ROLE_PERMISSION_MATRIX.md section 8: the Administrator manages categories, the Pharmacist
 * only looks (list, search, filter, details) and the Cashier has no Categories page.
 * CSV import and the template follow `create`. Organization scoping is done by the query
 * that finds the category (another organization's category is a 404 before this policy is asked).
 */
class MedicineCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }

    public function create(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function update(User $user, MedicineCategory $category): bool
    {
        return $user->isAdministrator() && $user->organization_id === $category->organization_id;
    }

    /** Activate and deactivate. */
    public function changeStatus(User $user, MedicineCategory $category): bool
    {
        return $this->update($user, $category);
    }
}
