<?php

use App\Models\User;

test('guests are sent to the sign-in page', function () {
    $this->get(route('users.index'))->assertRedirect(route('login'));
});

test('the administrator opens the list, with the page title', function () {
    signedInAs('admin');

    $this->get(route('users.index'))->assertOk()->assertSee('Users & Staff | ')->assertSee('Manage pharmacy staff accounts, roles and branch assignments.');
});

test('the pharmacist and the cashier get 403 on the real /users route and never see the users', function (string $role) {
    [, $organization, $main] = signedInAs($role);
    User::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'name' => 'Hidden Colleague']);

    $this->get('/users')->assertForbidden()->assertDontSee('Hidden Colleague');
})->with(['pharmacist', 'cashier']);

test('the 403 answer carries the no-store header', function () {
    signedInAs('cashier');

    expect($this->get(route('users.index'))->assertForbidden()->headers->get('Cache-Control'))->toContain('no-store');
});

test('an inactive administrator is signed out instead of seeing the list', function () {
    [$organization, $main] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, $main, ['status' => 'Inactive']);

    $this->actingAs($admin)->get(route('users.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('another organizations users are never listed', function () {
    signedInAs('admin');
    User::factory()->create(['name' => 'Foreign Person']);

    $this->get(route('users.index'))->assertOk()->assertDontSee('Foreign Person');
});

test('the sidebar item Users is a link for the administrator and absent for the others', function () {
    signedInAs('admin');
    $this->get(route('dashboard'))
        ->assertSee('href="'.route('users.index').'"', false)
        ->assertDontSee('data-unavailable="Users"', false);

    foreach (['pharmacist', 'cashier'] as $role) {
        signedInAs($role);
        $this->get(route('dashboard'))->assertDontSee('<span class="nav-link-label">Users</span>', false);
    }
});

test('the sidebar item stays active on the users page', function () {
    signedInAs('admin');

    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toMatch('/<a[^>]*class="nav-link-item active"[^>]*href="'.preg_quote(route('users.index'), '/').'"|href="'.preg_quote(route('users.index'), '/').'"[^>]*class="nav-link-item active"/');
});

test('the administrator dashboard shortcut Manage Users is a link to the list', function () {
    signedInAs('admin');

    $html = $this->get(route('dashboard'))->getContent();

    expect($html)->toContain('href="'.route('users.index').'"')->not->toContain('data-unavailable="Users"');
});

test('there is no create or details page and no csv import for users', function () {
    [$admin] = signedInAs('admin');

    $this->get('/users/create')->assertNotFound();
    $this->get('/users/'.$admin->id)->assertStatus(405);
    $this->get('/imports/users/template')->assertNotFound();
});
