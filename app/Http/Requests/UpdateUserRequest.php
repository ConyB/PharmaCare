<?php

namespace App\Http\Requests;

use App\Models\User;

/**
 * Edit User: the same fields and rules as Add, except that the status is never read (it changes only through
 * Activate / Deactivate) and the password may be left empty. The route's {user} is already a user of the signed-in
 * Administrator's organization (another organization's user is a 404 before this request runs).
 */
class UpdateUserRequest extends StoreUserRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('user'));
    }

    protected function creating(): bool
    {
        return false;
    }

    protected function ignoredUserId(): ?int
    {
        /** @var User $user */
        $user = $this->route('user');

        return $user->id;
    }
}
