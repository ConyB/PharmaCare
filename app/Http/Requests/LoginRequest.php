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
     * Check the credentials and sign the user in, or throw one generic error.
     * Only an active user (with an active role, organization and usable branch)
     * can sign in. Five failures per minute per identity and IP lock the form.
     */
    public function authenticate(ActiveBranch $activeBranch): User
    {
        $this->ensureIsNotRateLimited();

        $identity = trim($this->string('identity')->toString());
        $user = User::query()
            ->where('email', $identity)
            ->orWhere('username', $identity)
            ->first();

        // An unknown user must cost the same as a wrong password: one hash operation either way
        // (hashing the submitted password costs the same as checking it), so timing does not reveal accounts.
        $submittedPassword = $this->string('password')->toString();

        if ($user === null) {
            Hash::make($submittedPassword);
            $passwordMatches = false;
        } else {
            $passwordMatches = Hash::check($submittedPassword, $user->password);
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
