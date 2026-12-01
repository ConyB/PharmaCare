<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\User;

/**
 * ROLE_PERMISSION_MATRIX.md sections 10 and 11: every role sees Current Stock, Stock Details and the Batch Details modal
 * of the ACTIVE branch. Only the Administrator changes stock there (adjust(), L11B). The branch is not decided here: every
 * stock query is scoped to the active branch by App\Support\CurrentStock, the controllers and StockAdjustmentService.
 */
class MedicineBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist, RoleCode::Cashier);
    }

    /**
     * The receiving and cost details of a batch: Quantity Received, Received Date, Manufacture Date, Supplier, Purchase
     * Reference and Purchase Cost. The frozen Stock Details and Batch Details hide them from the Cashier (matrix section 32:
     * purchase cost hidden; section 10: no supplier-sensitive details). This is the one place that decides it, and the
     * views leave the values out of the HTML, not just out of sight.
     */
    public function viewReceivingDetails(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }

    /**
     * Record Opening Stock, Adjustment In, Adjustment Out, Expired and Damaged on Stock Details (L11B, plan D18 item 3):
     * the Administrator only in the MVP. The one place that decides the two buttons, the two modals and the two routes
     * (which also carry role:ADMIN, so a wrong role gets 403 before any lookup).
     */
    public function adjust(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin);
    }
}
