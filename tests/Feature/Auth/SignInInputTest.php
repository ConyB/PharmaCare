<?php

use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/*
 * L20B (plan D30, findings F6 and F12): odd input at /login and /forgot-password is an ordinary refusal with the frozen
 * messages, never a server error, and it reveals nothing about which accounts exist.
 */

/** The sign-in limiter key of LoginRequest::throttleKey() for this identity (tests post from 127.0.0.1). */
function signInKey(string $identity): string
{
    return Str::transliterate(Str::lower($identity).'|127.0.0.1');
}

/** Nobody is signed in and the session holds no sign-in key. */
function expectNoSignIn(): void
{
    test()->assertGuest();
    expect(collect(session()->all())->keys()->filter(fn (string $key): bool => str_starts_with($key, 'login_')))->toBeEmpty();
}

function signInCashier(): User
{
    [$organization, $branch] = organizationWithMainBranch();

    return userWithRole('cashier', $organization, $branch, ['email' => 'cashier@example.test', 'username' => 'cashiername']);
}

test('a list as identity shows the frozen message on both pages, and the next page load shows an empty field', function (string $page) {
    $this->from($page)->post($page, ['identity' => ['x'], 'password' => 'password'])
        ->assertRedirect($page)
        ->assertSessionHasErrors(['identity' => 'Enter your email address or username.']);

    expectNoSignIn();
    // The list is still saved as old input (Handler::invalid() saves the original request), so the page must not print it.
    $this->get($page)->assertOk()->assertSee('name="identity" type="text" value=""', false);
})->with(['/login', '/forgot-password']);

test('a list as password shows the frozen message, for a known and an unknown identity, and hits no limiter', function (string $identity) {
    signInCashier();

    $this->from('/login')->post('/login', ['identity' => $identity, 'password' => ['password']])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['password' => 'Enter your password.']);

    expectNoSignIn();
    expect(RateLimiter::attempts(signInKey($identity)))->toBe(0);
    $this->get('/login')->assertOk()->assertSee('value="'.e($identity).'"', false);
})->with(['known' => 'cashier@example.test', 'unknown' => 'nobody@example.test']);

test('lists never lock the form: after five of them the right password still signs in', function () {
    $user = signInCashier();

    foreach (range(1, 5) as $attempt) {
        $this->post('/login', ['identity' => [$user->email], 'password' => 'password'])->assertSessionHasErrors('identity');
        $this->post('/login', ['identity' => $user->email, 'password' => ['password']])->assertSessionHasErrors('password');
    }

    $this->post('/login', ['identity' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

test('a list as remember counts as unchecked', function () {
    $user = signInCashier();

    $response = $this->post('/login', ['identity' => $user->email, 'password' => 'password', 'remember' => ['1']]);

    $response->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    expect(collect($response->headers->getCookies())->contains(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_')))->toBeFalse();
});

test('a null character in the password is a wrong password, for a known and an unknown account', function (string $identity, string $password) {
    signInCashier();

    $this->from('/login')->post('/login', ['identity' => $identity, 'password' => $password])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['login' => LoginRequest::FAILED_MESSAGE]);

    expectNoSignIn();
    expect(RateLimiter::attempts(signInKey($identity)))->toBe(1);
    $this->get('/login')->assertOk();
})->with([
    // F12: password_verify() stops reading at the null byte, so this signed in before L20B.
    'known, the right password then a null character' => ['cashier@example.test', "password\0anything"],
    'known, a wrong password with a null character' => ['cashier@example.test', "wro\0ng"],
    // F6: password_hash() threw a ValueError here, a 500 that told an attacker the account does not exist.
    'unknown' => ['nobody@example.test', "pass\0word"],
]);

test('a null character costs one hash operation on a value without it, like any wrong password', function (string $identity, string $operation) {
    signInCashier();
    Hash::spy();

    $this->post('/login', ['identity' => $identity, 'password' => "password\0x"]);

    Hash::shouldHaveReceived($operation)->once()->withArgs(fn (string $value): bool => $value === 'passwordx');
    Hash::shouldNotHaveReceived($operation === 'check' ? 'make' : 'check');
})->with([
    'known account: one check' => ['cashier@example.test', 'check'],
    'unknown account: one make' => ['nobody@example.test', 'make'],
]);

test('five null-character attempts lock the form exactly like five wrong passwords', function () {
    $user = signInCashier();

    foreach (range(1, 5) as $attempt) {
        $this->from('/login')->post('/login', ['identity' => $user->email, 'password' => "password\0"])
            ->assertSessionHasErrors(['login' => LoginRequest::FAILED_MESSAGE]);
    }

    $this->from('/login')->post('/login', ['identity' => $user->email, 'password' => 'password'])->assertSessionHasErrors('login');

    expect(session('errors')->first('login'))->toStartWith('Too many sign-in attempts. Please try again in');
    expectNoSignIn();
});

test('a null character inside the identity is a wrong sign-in, even with the right password', function () {
    signInCashier();

    $this->from('/login')->post('/login', ['identity' => "cash\0ier@example.test", 'password' => 'password'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['login' => LoginRequest::FAILED_MESSAGE]);

    expectNoSignIn();
    // Str::transliterate() drops the null character, so the attempt counts against the account it resembles.
    expect(RateLimiter::attempts(signInKey('cashier@example.test')))->toBe(1);
});

test('a null character at either end of the identity is trimmed like a space, before the request sees it', function (string $identity) {
    $user = signInCashier();

    // The framework's TrimStrings middleware (Str::trim) removes " \n\r\t\v\0" at both ends, as for "cashier@example.test ".
    $this->post('/login', ['identity' => $identity, 'password' => 'password'])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
})->with(['at the end' => "cashier@example.test\0", 'at the start' => "\0cashier@example.test"]);
