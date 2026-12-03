<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * ROLE_PERMISSION_MATRIX.md section 22 (plan D22). A receipt is visible EXACTLY when its sale is: this policy has no
 * visibility rule of its own and asks SalePolicy (view() for one receipt, limitToVisible() for the list), so the two can
 * never disagree. The BRANCH is checked by SaleBranchGuard, as for a sale. A receipt is never edited or deleted here;
 * print() adds the one receipt rule: a voided receipt is never printed.
 */
class ReceiptPolicy
{
    /** The Receipts list: everyone who has Sales History. */
    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', Sale::class);
    }

    /** One receipt (the receipt page and the print page): the user may open its sale. */
    public function view(User $user, Receipt $receipt): bool
    {
        return $user->organization_id === $receipt->organization_id
            && $receipt->sale !== null
            && $user->can('view', $receipt->sale);
    }

    /**
     * Print or reprint, any number of times, by anyone who may see the receipt, unless it is void. The sale must also
     * still be Completed: a cancellation always voids the receipt, so this only guards against broken data.
     */
    public function print(User $user, Receipt $receipt): bool
    {
        return $this->view($user, $receipt)
            && ! $receipt->isVoided()
            && $receipt->sale->isCompleted();
    }

    /**
     * The SQL form of view(): the receipts of the active branch whose sale this user may see (SalePolicy::limitToVisible
     * on the linked sale: the Cashier's own sales only).
     *
     * @param  Builder<Receipt>  $receipts
     * @return Builder<Receipt>
     */
    public static function limitToVisible(Builder $receipts, User $user, Branch $activeBranch): Builder
    {
        return $receipts->forOrganization($user->organization_id)
            ->inBranch($activeBranch)
            ->whereHas('sale', fn (Builder $sales) => SalePolicy::limitToVisible($sales, $user, $activeBranch));
    }
}
