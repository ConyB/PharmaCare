<?php

namespace App\Http\Requests;

use App\Support\UserFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/**
 * My Profile > Personal information (L18, plan D27). The same rules and messages as Add / Edit User
 * (UserFieldRules), for name, email, phone and username only.
 *
 * Only those four keys are ever read: a posted id, user_id, role, role_id, branch_id, status, organization_id or password
 * is dropped by clean() + Arr::only and never validated or saved. Whose profile it is comes from the signed-in user, never
 * from the request. No current password is asked for here (frozen): there is no reset by email, so changing the email
 * cannot be used to take over the account.
 */
class UpdateProfileRequest extends FormRequest
{
    /** A failed save always goes back to the profile page (not to whatever the Referer says). */
    protected $redirectRoute = 'profile.edit';

    /** Signed in and active is enough (the route middleware): every user may edit their own profile. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(Arr::only(UserFieldRules::clean($this->all(), false), UserFieldRules::PERSONAL_FIELDS));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return UserFieldRules::personalRules($this->user()->id);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return UserFieldRules::messages();
    }

    /**
     * @return array{name: string, email: string, phone: ?string, username: ?string}
     */
    public function profileData(): array
    {
        $safe = $this->safe();

        return [
            'name' => $safe->input('name'),
            'email' => $safe->input('email'),
            'phone' => $safe->input('phone'),
            'username' => $safe->input('username'),
        ];
    }
}
