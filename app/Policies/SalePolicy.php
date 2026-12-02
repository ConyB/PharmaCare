<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\User;

/**
 * ROLE_PERMISSION_MATRIX.md sections 18 to 20 (plan D20). All three roles use the Point of Sale (create). There is no
 * edit and no delete of a sale; cancellation is L12B.
 */
class SalePolicy
{
    /** Sales History. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist, RoleCode::Cashier);
    }

    /** The Point of Sale and its checkout. */
    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }
}
