<?php

namespace App\Http\Requests;

use App\Support\UserFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * My Profile > Security: change your OWN password with your current password (L18, plan D27; plan section 24).
 *
 * The fields are posted as current_password, password and password_confirmation ON PURPOSE: these three names are
 * exactly the framework's built-in "don't flash" list (Illuminate\Foundation\Exceptions\Handler::$dontFlash), so a
 * failed validation never sends any of them back to the browser as old input. Renaming a field would leak it.
 *
 * The errors go into their own error bag (updatePassword), so they never mix with the details form's errors, and the
 * redirect lands on the Security section.
 */
class UpdatePasswordRequest extends FormRequest
{
    /** Wrong current passwords allowed per user before the form locks for a minute (a deliberate addition). */
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    protected $errorBag = 'updatePassword';

    /** Signed in and active is enough (the route middleware): the password changed is always the signed-in user's. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Only "is it text?" here. The checks themselves run in after(), in the frozen order, because they depend on each
     * other (the rate limit, then the current password, then the "different" check).
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['nullable', 'string'],
            'password' => ['nullable', 'string'],
            'password_confirmation' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.string' => UserFieldRules::CURRENT_PASSWORD_REQUIRED_MESSAGE,
            'password.string' => UserFieldRules::NEW_PASSWORD_REQUIRED_MESSAGE,
            'password_confirmation.string' => UserFieldRules::CONFIRM_PASSWORD_REQUIRED_MESSAGE,
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $errors = $validator->errors();
                $currentVerified = false;

                if (! $errors->has('current_password')) {
                    $message = $this->currentPasswordError();

                    if ($message === null) {
                        $currentVerified = true;
                    } else {
                        $errors->add('current_password', $message);
                    }
                }

                if (! $errors->has('password') && ($message = $this->newPasswordError($currentVerified)) !== null) {
                    $errors->add('password', $message);
                }

                if (! $errors->has('password_confirmation') && ($message = $this->confirmationError()) !== null) {
                    $errors->add('password_confirmation', $message);
                }
            },
        ];
    }

    /** A failure goes back to the Security section of the profile page. */
    protected function getRedirectUrl(): string
    {
        return route('profile.edit').'#profileSecurity';
    }

    public function currentPassword(): string
    {
        return (string) $this->input('current_password');
    }

    public function newPassword(): string
    {
        return (string) $this->input('password');
    }

    /**
     * Null when the current password is right. After MAX_ATTEMPTS wrong ones the form says to wait, WITHOUT checking
     * the password (so even the right one is refused until the minute is over); a right one clears the count.
     */
    private function currentPasswordError(): ?string
    {
        $value = $this->input('current_password');

        if ($value === null || $value === '') {
            return UserFieldRules::CURRENT_PASSWORD_REQUIRED_MESSAGE;
        }

        if (RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($this->throttleKey());

            return 'Too many attempts. Please try again in '.$seconds.' '.Str::plural('second', $seconds).'.';
        }

        // A null character can never be part of a saved password (passwordError() refuses it), so it is simply wrong.
        if (str_contains($value, "\0") || ! Hash::check($value, $this->user()->password)) {
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);

            return UserFieldRules::CURRENT_PASSWORD_INCORRECT_MESSAGE;
        }

        RateLimiter::clear($this->throttleKey());

        return null;
    }

    /**
     * The "different from your current password" check runs ONLY after the current password was verified: its message
     * tells whether the typed value IS the current password, so without that condition the New Password field would be
     * a second way to guess the password, one that the rate limit does not count.
     */
    private function newPasswordError(bool $currentVerified): ?string
    {
        $value = $this->input('password');

        if ($value === null || $value === '') {
            return UserFieldRules::NEW_PASSWORD_REQUIRED_MESSAGE;
        }

        $ruleError = UserFieldRules::passwordError($value, false);

        if ($ruleError !== null) {
            return $ruleError;
        }

        return $currentVerified && Hash::check($value, $this->user()->password) ? UserFieldRules::NEW_PASSWORD_SAME_MESSAGE : null;
    }

    private function confirmationError(): ?string
    {
        $value = $this->input('password_confirmation');

        if ($value === null || $value === '') {
            return UserFieldRules::CONFIRM_PASSWORD_REQUIRED_MESSAGE;
        }

        return $value !== $this->input('password') ? UserFieldRules::CONFIRM_PASSWORD_MISMATCH_MESSAGE : null;
    }

    /**
     * Per USER, not per IP: the person is already signed in, so what is protected is the account's password against
     * guessing from an open session; an IP key would also lock out colleagues behind the pharmacy's shared connection
     * and would reset whenever a phone changes network.
     */
    private function throttleKey(): string
    {
        return 'profile-password|'.$this->user()->getAuthIdentifier();
    }
}
