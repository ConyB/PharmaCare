<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\Purchase;
use App\Models\User;

/**
 * ROLE_PERMISSION_MATRIX.md section 14: the Administrator and the Pharmacist list and open purchases and receive stock;
 * only the Administrator creates, edits a Draft and cancels a Draft; the Cashier has no access. The organization is also checked
 * here, although the route binding already only finds the signed-in user's own purchases (another organization's
 * purchase is a 404 before this runs). The BRANCH and the Draft state are not decided here: the controller checks the
 * active branch, and PurchaseService checks both again on locked rows.
 */
class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }

    public function view(User $user, Purchase $purchase): bool
    {
        return $this->viewAny($user) && $user->organization_id === $purchase->organization_id;
    }

    public function create(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function update(User $user, Purchase $purchase): bool
    {
        return $user->isAdministrator() && $user->organization_id === $purchase->organization_id;
    }

    /** Cancel a Draft. */
    public function cancel(User $user, Purchase $purchase): bool
    {
        return $this->update($user, $purchase);
    }

    /**
     * Receive stock against a Draft (ROLE_PERMISSION_MATRIX.md sections 14 and 15): the Administrator and the Pharmacist.
     * The branch and the Draft state are checked by the controller and again by PurchaseService on locked rows.
     */
    public function receive(User $user, Purchase $purchase): bool
    {
        return $this->view($user, $purchase);
    }
}
