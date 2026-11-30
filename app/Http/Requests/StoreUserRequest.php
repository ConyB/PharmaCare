<?php

namespace App\Http\Requests;

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\User;
use App\Support\UserFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Add User. Only the fields below are ever read: organization_id, role_id and branch_id are decided by the server
 * from the signed-in Administrator, the approved role code and an active branch of their own organization, whatever
 * the browser sends. The password is never flashed back into the form (it is in $dontFlash of the exception handler,
 * and every redirect built by hand in UserController leaves it out too).
 */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', User::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(UserFieldRules::clean($this->all(), $this->creating()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return UserFieldRules::rules($this->user()->organization_id, $this->ignoredUserId(), $this->creating(), $this->input('role'));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return UserFieldRules::messages();
    }

    /**
     * The password has its own checker (UserFieldRules::passwordError), added to the errors after the other rules.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $message = UserFieldRules::passwordError($this->input('password'), $this->creating());

                if ($message !== null && ! $validator->errors()->has('password')) {
                    $validator->errors()->add('password', $message);
                }
            },
        ];
    }

    protected function creating(): bool
    {
        return true;
    }

    /** The user being edited is not a duplicate of itself. */
    protected function ignoredUserId(): ?int
    {
        return null;
    }

    /**
     * @return array{name: string, email: string, phone: ?string, username: ?string}
     */
    public function userData(): array
    {
        $safe = $this->safe();

        return [
            'name' => $safe->input('name'),
            'email' => $safe->input('email'),
            'phone' => $safe->input('phone'),
            'username' => $safe->input('username'),
        ];
    }

    public function roleCode(): RoleCode
    {
        return RoleCode::from($this->safe()->input('role'));
    }

    /** The chosen branch as a number, or null (an Administrator has none; the service saves NULL for them). */
    public function branchId(): ?int
    {
        $branch = $this->safe()->input('branch_id');

        return is_numeric($branch) ? (int) $branch : null;
    }

    /** The new password as typed, or null when none was given (Edit: keep the current one). */
    public function newPassword(): ?string
    {
        $password = $this->safe()->input('password');

        return is_string($password) && $password !== '' ? $password : null;
    }

    public function status(): RecordStatus
    {
        return RecordStatus::from($this->safe()->input('status'));
    }
}
