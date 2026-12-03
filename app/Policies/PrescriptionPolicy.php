<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * ROLE_PERMISSION_MATRIX.md sections 5 and 17 (L14, plan D23): the Administrator and the Pharmacist list, open, record,
 * edit, process, cancel and dispense prescriptions; the Cashier has NO prescription access at all (no pages, no POS
 * picker, no dispensing, no Prescription History), and the role middleware already answers 403 before any lookup.
 * The organization is checked here too, although the route binding only finds the user's own organization's
 * prescriptions. The BRANCH and the status are not decided here: PrescriptionBranchGuard checks the active branch, and
 * PrescriptionService and SaleCheckoutService check the status again on the locked row.
 */
class PrescriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }

    public function view(User $user, Prescription $prescription): bool
    {
        return $this->viewAny($user) && $user->organization_id === $prescription->organization_id;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Prescription $prescription): bool
    {
        return $this->view($user, $prescription);
    }

    /** Process and Cancel (status changes only). */
    public function changeStatus(User $user, Prescription $prescription): bool
    {
        return $this->view($user, $prescription);
    }

    /** Dispense through the sales engine. */
    public function dispense(User $user, Prescription $prescription): bool
    {
        return $this->view($user, $prescription);
    }

    /**
     * The SQL form of view(), for a customer's Prescription History: the Administrator sees the organization's
     * prescriptions (every branch, as on the customer's sales), the Pharmacist those of the active branch, and the Cashier
     * none (the section is not rendered for the Cashier either).
     *
     * @param  Builder<Prescription>  $prescriptions
     * @return Builder<Prescription>
     */
    public static function limitToVisible(Builder $prescriptions, User $user, Branch $activeBranch): Builder
    {
        return $prescriptions->forOrganization($user->organization_id)
            ->when(! (new self)->viewAny($user), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->unless($user->isAdministrator(), fn (Builder $query) => $query->inBranch($activeBranch));
    }
}
