<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * ROLE_PERMISSION_MATRIX.md sections 18 to 20 (plan D20 decision 7). All three roles use the Point of Sale (create) and
 * Sales History. THE ONE PLACE that decides which sales a user may see:
 *
 *   Administrator, Pharmacist   every sale of the branch (viewOthersSales)
 *   Cashier                     only the sales the Cashier made
 *
 * view() decides it for one sale and limitToVisible() for a query (Sales History, the customer figures and table); a
 * test checks that the two agree. The BRANCH is not decided here: Sales History and Sale Details work in the ACTIVE
 * branch (SaleBranchGuard), and only the Administrator's customer page looks across the organization (ROADMAP.md L7).
 * There is no edit and no delete of a sale; cancel() decides who may cancel one (L12B).
 */
class SalePolicy
{
    /** Sales History. */
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist, RoleCode::Cashier);
    }

    /** One sale (Sale Details): same organization, and someone else's sale only for those who see others' sales. */
    public function view(User $user, Sale $sale): bool
    {
        return $this->viewAny($user)
            && $user->organization_id === $sale->organization_id
            && ($this->viewOthersSales($user) || $sale->user_id === $user->id);
    }

    /** The Point of Sale and its checkout. */
    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    /**
     * Cancel a sale (ROLE_PERMISSION_MATRIX.md section 21, plan D21): the Administrator only, a sale of their own
     * organization. The branch is checked by SaleBranchGuard; the status, the same-day rule and every stock rule by
     * SaleCancellationService on the locked rows.
     */
    public function cancel(User $user, Sale $sale): bool
    {
        return $user->hasRole(RoleCode::Admin) && $user->organization_id === $sale->organization_id;
    }

    /** Sales made by other users, and the Processed By column (always the Cashier for the Cashier, so not rendered). */
    public function viewOthersSales(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }

    /**
     * The SQL form of view(): only the sales this user may see, in the active branch, or (the Administrator's customer
     * page only, $organizationWide) in every branch of the organization.
     *
     * @param  Builder<Sale>  $sales
     * @return Builder<Sale>
     */
    public static function limitToVisible(Builder $sales, User $user, Branch $activeBranch, bool $organizationWide = false): Builder
    {
        $policy = new self;

        return $sales->forOrganization($user->organization_id)
            ->unless($organizationWide && $user->isAdministrator(), fn (Builder $query) => $query->inBranch($activeBranch))
            ->unless($policy->viewOthersSales($user), fn (Builder $query) => $query->where('user_id', $user->id));
    }
}
