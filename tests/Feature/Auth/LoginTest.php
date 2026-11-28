<?php

use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\User;

const GENERIC_LOGIN_ERROR = 'The email or password you entered is incorrect.';

test('the login page renders without demo accounts or prototype data', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Welcome back')
        ->assertDontSee('Development demo accounts')
        ->assertDontSee('DemoPass123')
        ->assertDontSee('mock-data.js');
});

test('each role can sign in by email and by username', function (string $role) {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole($role, $organization, $branch, ['email' => $role.'@example.test', 'username' => $role.'name']);

    foreach ([$user->email, $user->username] as $identity) {
        $this->post('/login', ['identity' => $identity, 'password' => 'password'])
            ->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        auth()->logout();
    }
})->with(['admin', 'pharmacist', 'cashier']);

test('a successful login records last_login_at and shows a welcome toast', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    expect($user->last_login_at)->toBeNull();

    $this->post('/login', ['identity' => $user->email, 'password' => 'password'])
        ->assertSessionHas('toast.type', 'success');

    expect($user->fresh()->last_login_at)->not->toBeNull();
});

test('the session id changes on login', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    $this->get('/login');
    $before = session()->getId();

    $this->post('/login', ['identity' => $user->email, 'password' => 'password']);

    expect(session()->getId())->not->toBe($before);
});

test('a wrong password, an unknown user and a missing field are refused', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    $this->from('/login')->post('/login', ['identity' => $user->email, 'password' => 'wrong'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['login' => GENERIC_LOGIN_ERROR]);

    $this->from('/login')->post('/login', ['identity' => 'nobody@example.test', 'password' => 'password'])
        ->assertSessionHasErrors(['login' => GENERIC_LOGIN_ERROR]);

    $this->from('/login')->post('/login', ['identity' => '', 'password' => ''])
        ->assertSessionHasErrors(['identity', 'password']);

    $this->assertGuest();
});

test('an inactive user cannot sign in and gets the same generic message', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch, ['status' => RecordStatus::Inactive]);

    $this->from('/login')->post('/login', ['identity' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['login' => GENERIC_LOGIN_ERROR]);

    $this->assertGuest();
});

test('users whose organization, role or branch is inactive cannot sign in', function (string $case) {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('pharmacist', $organization, $branch);

    match ($case) {
        'organization' => $organization->forceFill(['status' => RecordStatus::Inactive])->save(),
        'role' => $user->role->forceFill(['is_active' => false])->save(),
        'branch' => $branch->forceFill(['status' => RecordStatus::Inactive])->save(),
        'no branch' => $user->forceFill(['branch_id' => null])->save(),
    };

    $this->from('/login')->post('/login', ['identity' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['login' => GENERIC_LOGIN_ERROR]);

    $this->assertGuest();
})->with(['organization', 'role', 'branch', 'no branch']);

test('an administrator with no active branch at all cannot sign in', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, null);
    $branch->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->from('/login')->post('/login', ['identity' => $admin->email, 'password' => 'password'])
        ->assertSessionHasErrors(['login' => GENERIC_LOGIN_ERROR]);
});

test('an administrator with an inactive assigned branch can sign in on the main branch', function () {
    [$organization, $main] = organizationWithMainBranch();
    $other = Branch::factory()->inactive()->create(['organization_id' => $organization->id]);
    $admin = userWithRole('admin', $organization, $other);

    $this->post('/login', ['identity' => $admin->email, 'password' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($admin);
});

test('logout is a POST that ends the session', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    $this->actingAs($user)->get('/logout')->assertStatus(405);

    $this->actingAs($user)->post('/logout')->assertRedirect('/login');

    $this->assertGuest();
});

test('the logout form in the shell carries a CSRF token', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('cashier', $organization, $branch))->get('/dashboard')
        ->assertSee('id="logoutForm" method="POST" action="'.route('logout').'"', false)
        ->assertSee('name="_token"', false);
});

test('remember me lasts seven days', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    $response = $this->post('/login', ['identity' => $user->email, 'password' => 'password', 'remember' => '1']);

    $cookie = collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));

    expect($cookie)->not->toBeNull()
        ->and($cookie->getExpiresTime())->toBeBetween(now()->addDays(7)->subMinute()->timestamp, now()->addDays(7)->addMinute()->timestamp)
        ->and($user->fresh()->remember_token)->not->toBeNull();
});

test('without remember me no remember cookie is set', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    $response = $this->post('/login', ['identity' => $user->email, 'password' => 'password']);

    expect(collect($response->headers->getCookies())->contains(fn ($c) => str_starts_with($c->getName(), 'remember_web_')))->toBeFalse();
});

test('five failed attempts lock the form for that identity, even with the right password', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    foreach (range(1, 5) as $attempt) {
        $this->from('/login')->post('/login', ['identity' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['login' => GENERIC_LOGIN_ERROR]);
    }

    $this->from('/login')->post('/login', ['identity' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('login');

    expect(session('errors')->first('login'))->toStartWith('Too many sign-in attempts. Please try again in');
    $this->assertGuest();
});

test('a successful login clears the failed-attempt counter', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    foreach (range(1, 4) as $attempt) {
        $this->post('/login', ['identity' => $user->email, 'password' => 'wrong']);
    }
    $this->post('/login', ['identity' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    auth()->logout();

    foreach (range(1, 4) as $attempt) {
        $this->from('/login')->post('/login', ['identity' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['login' => GENERIC_LOGIN_ERROR]);
    }
});

test('signed-in users are sent away from the login page', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('cashier', $organization, $branch))->get('/login')->assertRedirect('/dashboard');
});

test('guests are redirected to login and the home page follows', function () {
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/')->assertRedirect('/dashboard');

    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('cashier', $organization, $branch))->get('/')->assertRedirect('/dashboard');
});

test('a user deactivated while signed in is logged out on the next request', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    $this->actingAs($user)->get('/dashboard')->assertOk();

    $user->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

test('a pharmacist or cashier whose branch is deactivated is logged out', function (string $role) {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole($role, $organization, $branch);

    $this->actingAs($user)->get('/dashboard')->assertOk();

    $branch->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
})->with(['pharmacist', 'cashier']);

test('an administrator whose assigned branch is deactivated is not logged out and falls back to the main branch', function () {
    [$organization, $main] = organizationWithMainBranch('Main Branch');
    $assigned = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $admin = userWithRole('admin', $organization, $assigned);

    $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Second Branch');

    $assigned->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->get('/dashboard')->assertOk()->assertSee('Main Branch');
    $this->assertAuthenticatedAs($admin);
});

test('pages behind login are not cached by the browser', function () {
    [$organization, $branch] = organizationWithMainBranch();

    $response = $this->actingAs(userWithRole('cashier', $organization, $branch))->get('/dashboard');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('the user model never exposes the password', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    expect($user->toArray())->not->toHaveKeys(['password', 'remember_token'])
        ->and(User::first()->password)->not->toBe('password');
});

test('an unknown user costs one hash operation, the same as a wrong password', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    Hash::spy();
    $this->post('/login', ['identity' => 'nobody@example.test', 'password' => 'wrong']);
    Hash::shouldHaveReceived('make')->once();
    Hash::shouldNotHaveReceived('check');
});

test('a wrong password for a real user costs one hash operation', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    Hash::spy();
    $this->post('/login', ['identity' => $user->email, 'password' => 'wrong']);
    Hash::shouldHaveReceived('check')->once();
    Hash::shouldNotHaveReceived('make');
});
