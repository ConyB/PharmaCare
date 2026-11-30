<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\Supplier;
use App\Models\User;

/**
 * ROLE_PERMISSION_MATRIX.md section 13: the Administrator manages suppliers, the Pharmacist only looks (list, search,
 * filter, details) and the Cashier has no Suppliers page. CSV import and its template follow `create`. There is no
 * delete: a supplier is retired by deactivation. The organization is also checked here, although the route binding
 * already only finds the signed-in user's own suppliers (another organization's supplier is a 404 before this runs).
 */
class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }

    public function create(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->isAdministrator() && $user->organization_id === $supplier->organization_id;
    }

    /** Activate and deactivate. */
    public function changeStatus(User $user, Supplier $supplier): bool
    {
        return $this->update($user, $supplier);
    }
}
