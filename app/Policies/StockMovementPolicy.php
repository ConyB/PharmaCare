<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\User;

/**
 * ROLE_PERMISSION_MATRIX.md section 12 and plan D18: the Administrator and the Pharmacist see the Stock Movements ledger of
 * the ACTIVE branch (view only; nothing edits or deletes a movement); the Cashier has no ledger page (403, no sidebar
 * entry). The route's role middleware refuses the Cashier first; this policy checks again in the controller.
 */
class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }
}
