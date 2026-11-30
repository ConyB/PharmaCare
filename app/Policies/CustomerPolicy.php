<?php

namespace App\Policies;

use App\Enums\RoleCode;
use App\Models\Customer;
use App\Models\User;

/**
 * ROLE_PERMISSION_MATRIX.md sections 16 and 36 (plan D14). All three roles list, search, filter, view, add, edit and
 * import customers; only the Administrator activates or deactivates. There is no delete. The organization is also
 * checked here, although the route binding already only finds the signed-in user's own customers (another
 * organization's customer is a 404 before this policy runs).
 *
 * Notes and prescription history may hold medical details, so the Cashier gets neither: `viewNotes` decides whether
 * notes are shown, written and imported (forms, details page, CSV) and `viewPrescriptionHistory` whether the
 * prescription section is shown. These two are the only place that role decision is made.
 */
class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist, RoleCode::Cashier);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->viewAny($user) && $user->organization_id === $customer->organization_id;
    }

    /** Add, and the CSV import and its template. */
    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->create($user) && $user->organization_id === $customer->organization_id;
    }

    /** Activate and deactivate. */
    public function changeStatus(User $user, Customer $customer): bool
    {
        return $user->isAdministrator() && $user->organization_id === $customer->organization_id;
    }

    /** See and write the Notes (forms, details page, CSV column). Not the Cashier. */
    public function viewNotes(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }

    /** The Prescription History section of the details page. Not the Cashier. */
    public function viewPrescriptionHistory(User $user): bool
    {
        return $user->hasRole(RoleCode::Admin, RoleCode::Pharmacist);
    }
}
