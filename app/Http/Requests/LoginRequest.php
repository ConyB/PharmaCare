<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\ActiveBranch;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public const MAX_ATTEMPTS = 5;

    public const FAILED_MESSAGE = 'The email or password you entered is incorrect.';

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'identity' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identity.required' => 'Enter your email address or username.',
            'password.required' => 'Enter your password.',
        ];
    }

    /**
     * A field posted as a list (identity[]=x) or as anything else that is not text is treated as left empty, so the
     * frozen "Enter your ..." message shows instead of the framework's "must be a string", and no limiter is hit
     * (validation fails before authenticate()). A remember value that is not a single value counts as unchecked.
     *
     * This cleans only this form request's own copy of the input: the copy is what is validated. The exception handler
     * saves the ORIGINAL request's input as old input, so the sign-in view guards what it prints (see login.blade.php).
     */
    protected function prepareForValidation(): void
    {
        $cleaned = [];

        foreach (['identity', 'password'] as $field) {
            if ($this->has($field) && ! is_string($this->input($field))) {
                $cleaned[$field] = null;
            }
        }

        if ($this->has('remember') && ! is_scalar($this->input('remember'))) {
            $cleaned['remember'] = null;
        }

        $this->merge($cleaned);
    }

    /**
     * Check the credentials and sign the user in, or throw one generic error.
     * Only an active user (with an active role, organization and usable branch)
     * can sign in. Five failures per minute per identity and IP lock the form.
     */
    public function authenticate(ActiveBranch $activeBranch): User
    {
        $this->ensureIsNotRateLimited();

        $submittedIdentity = $this->string('identity')->toString();
        $submittedPassword = $this->string('password')->toString();

        // A null character can never be part of a real sign-in: passwordError() refuses one in every saved password,
        // and no email or username has one. It must still be refused here, because PHP's bcrypt functions disagree:
        // password_hash() (Hash::make) throws on it, while password_verify() (Hash::check) stops reading at it, so
        // "right password\0anything" matched; and MySQL's collation ignores it, so "ad\0min" found the "admin" account.
        // TrimStrings has already removed one at either end of the identity, as it removes a space (Str::trim).
        $containsNullCharacter = str_contains($submittedIdentity, "\0") || str_contains($submittedPassword, "\0");

        $identity = trim($submittedIdentity);
        $user = User::query()
            ->where('email', $identity)
            ->orWhere('username', $identity)
            ->first();

        // An unknown user must cost the same as a wrong password: one hash operation either way
        // (hashing the submitted password costs the same as checking it), so timing does not reveal accounts.
        // The null characters are removed from the hashed value only, so that one operation never throws.
        $hashedValue = str_replace("\0", '', $submittedPassword);

        if ($user === null) {
            Hash::make($hashedValue);
            $passwordMatches = false;
        } else {
            // The check runs FIRST, so a password with a null character still costs its one hash operation.
            $passwordMatches = Hash::check($hashedValue, $user->password) && ! $containsNullCharacter;
        }

        $allowed = $user !== null
            && $passwordMatches
            && $user->canUseTheSystem()
            && $activeBranch->branchFor($user) !== null;

        if (! $allowed) {
            RateLimiter::hit($this->throttleKey(), 60);

            throw ValidationException::withMessages(['login' => self::FAILED_MESSAGE]);
        }

        RateLimiter::clear($this->throttleKey());

        Auth::login($user, $this->boolean('remember'));

        return $user;
    }

    private function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'login' => 'Too many sign-in attempts. Please try again in '.$seconds.' '.Str::plural('second', $seconds).'.',
        ])->status(429);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('identity')->toString()).'|'.$this->ip());
    }
}
