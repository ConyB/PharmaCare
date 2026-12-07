<?php

use Illuminate\Support\Facades\DB;

// After a password change the user's OTHER sessions end and the remember-me token changes; this browser stays signed in
// with a new session id (plan D27 decision 6). The suite runs with the array session driver; these tests use the real
// database driver, as production does, because what they prove is what is left in the `sessions` table.
//
// Each request below starts from a clean slate (no remembered guard user, no session kept in memory), so it is signed in
// ONLY by the cookies it sends: exactly what a real browser does.

beforeEach(function () {
    config(['session.driver' => 'database']);

    [$this->organization, $this->main] = organizationWithMainBranch();
    $this->user = userWithRole('cashier', $this->organization, $this->main, ['username' => 'till', 'remember_token' => 'old-remember-token']);
    $this->other = userWithRole('pharmacist', $this->organization, $this->main);
});

/**
 * Forgets the signed-in user and the session kept in memory, and the cookies earlier requests set (withCookie() keeps
 * them for every later request of the test), so the next request is signed in only by what it sends itself.
 */
function asNewRequest(object $test): void
{
    auth()->forgetGuards();
    // A fresh session object (and database handler) for the next request. The container's `session.store` and the
    // redirector keep their own reference to the old object, so both are pointed at the new one: otherwise the guard
    // would read the previous request's sign-in from memory and redirect()->with() would flash into the old object.
    app('session')->forgetDrivers();
    $store = app('session')->driver();
    app()->instance('session.store', $store);
    app('redirect')->setSession($store);
    (function (): void {
        $this->defaultCookies = [];
        $this->unencryptedCookies = [];
    })->call($test);
}

/** Signs in as a new browser would; returns that browser's session id and its remember-me cookie (if asked for). */
function browserSignIn(object $test, bool $remember = false): array
{
    asNewRequest($test);
    $response = $test->post(route('login.store'), ['identity' => 'till', 'password' => 'password', 'remember' => $remember ? '1' : null]);
    $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_web_'));

    return [session()->getId(), $cookie];
}

/** One request that carries only this session id (and, if given, a remember-me cookie as the browser stored it). */
function openProfileWith(object $test, string $sessionId, $rememberCookie = null)
{
    asNewRequest($test);
    $test->withCookie(config('session.cookie'), $sessionId);
    if ($rememberCookie !== null) {
        $test->withUnencryptedCookie($rememberCookie->getName(), $rememberCookie->getValue());
    }

    return $test->get(route('profile.edit'));
}

test('a password change ends the other sessions and the remember-me cookie, and keeps this browser signed in with a new id', function () {
    [$phone, $rememberCookie] = browserSignIn($this, remember: true);
    // Control: the phone's remember-me cookie signs in on its own (no valid session) before the change.
    openProfileWith($this, str_repeat('x', 40), $rememberCookie)->assertOk();

    [$thisBrowser] = browserSignIn($this);
    DB::table('sessions')->insert(['id' => 'other-users-session', 'user_id' => $this->other->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time()]);
    expect(DB::table('sessions')->where('user_id', $this->user->id)->count())->toBe(3);

    asNewRequest($this);
    $this->withCookie(config('session.cookie'), $thisBrowser)
        ->put(route('profile.password.update'), ['current_password' => 'password', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('toast.message', 'Password changed successfully.');
    $newId = session()->getId();

    expect($newId)->not->toBe($thisBrowser)
        ->and(DB::table('sessions')->where('user_id', $this->user->id)->pluck('id')->all())->toBe([$newId])
        ->and(DB::table('sessions')->where('id', 'other-users-session')->exists())->toBeTrue()
        ->and($this->user->fresh()->remember_token)->not->toBe('old-remember-token')->not->toBeNull();

    openProfileWith($this, $newId)->assertOk();
    openProfileWith($this, $thisBrowser)->assertRedirect(route('login'));
    openProfileWith($this, $phone)->assertRedirect(route('login'));
    openProfileWith($this, str_repeat('y', 40), $rememberCookie)->assertRedirect(route('login'));
});

test('a refused change ends nothing', function () {
    [$phone] = browserSignIn($this);
    [$thisBrowser] = browserSignIn($this);

    asNewRequest($this);
    $this->withCookie(config('session.cookie'), $thisBrowser)
        ->put(route('profile.password.update'), ['current_password' => 'wrong', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])
        ->assertRedirect(route('profile.edit').'#profileSecurity');

    expect(DB::table('sessions')->where('id', $phone)->exists())->toBeTrue()
        ->and($this->user->fresh()->remember_token)->toBe('old-remember-token');
});

test('saving the details form leaves the sessions and the remember-me token alone', function () {
    [$phone] = browserSignIn($this);
    [$thisBrowser] = browserSignIn($this);

    asNewRequest($this);
    $this->withCookie(config('session.cookie'), $thisBrowser)
        ->put(route('profile.update'), profilePayload($this->user, ['phone' => '0700 000 222']))
        ->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('id', $phone)->exists())->toBeTrue()
        ->and($this->user->fresh())->remember_token->toBe('old-remember-token')->phone->toBe('0700 000 222');
});
