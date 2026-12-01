<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The "is this user still allowed to act?" check that every locking service runs as its second lock (after the branch
 * row). Moved here from PurchaseService in L11B so StockAdjustmentService runs exactly the same check.
 */
class ActingUser
{
    /**
     * Locks the acting user's row FOR SHARE (call it inside the transaction). The user must still be active, in the
     * organization, and in the SAME role the request started with. The policy and the role middleware already decided
     * that role may act, so an unchanged role means it still may; another Administrator may have deactivated or demoted
     * them since. A Pharmacist receiving must also still be assigned to the purchase's branch ($staffBranchId).
     *
     * @throws AuthorizationException
     */
    public static function lock(User $actor, ?int $staffBranchId = null): void
    {
        $locked = User::forOrganization($actor->organization_id)->whereKey($actor->id)->sharedLock()->first(['id', 'role_id', 'branch_id', 'status']);

        if ($locked === null || ! $locked->isActive() || $locked->role_id !== $actor->role_id
            || ($staffBranchId !== null && $locked->branch_id !== $staffBranchId)) {
            throw new AuthorizationException('This action is no longer allowed for your account.');
        }
    }
}
