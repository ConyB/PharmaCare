<?php

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // The same middleware is exercised on test-only routes here; the real /users route is tested below and in Users/UserAccessTest.
    Route::middleware(['web', 'auth', 'active', 'role:ADMIN'])->get('/_test/admin-only', fn () => 'admin area');
    Route::middleware(['web', 'auth', 'active', 'role:ADMIN,PHARMACIST'])->get('/_test/staff-only', fn () => 'staff area');
});

test('role middleware allows and forbids by the role in the database', function (string $role, string $path, int $status) {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole($role, $organization, $branch))->get($path)->assertStatus($status);
})->with([
    ['admin', '/_test/admin-only', 200],
    ['pharmacist', '/_test/admin-only', 403],
    ['cashier', '/_test/admin-only', 403],
    ['admin', '/_test/staff-only', 200],
    ['pharmacist', '/_test/staff-only', 200],
    ['cashier', '/_test/staff-only', 403],
    ['admin', '/users', 200],
    ['pharmacist', '/users', 403],
    ['cashier', '/users', 403],
]);

test('a guest is sent to login, not shown a 403', function () {
    $this->get('/_test/admin-only')->assertRedirect('/login');
});

test('a request cannot claim a role', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $cashier = userWithRole('cashier', $organization, $branch);

    $this->actingAs($cashier)->get('/_test/admin-only?role=ADMIN&role_id=1', ['X-Role' => 'ADMIN'])->assertForbidden();
});

test('gates follow the role', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, $branch);
    $cashier = userWithRole('cashier', $organization, $branch);

    expect(Gate::forUser($admin)->allows('is-admin'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('is-cashier'))->toBeFalse()
        ->and(Gate::forUser($cashier)->allows('is-cashier'))->toBeTrue()
        ->and(Gate::forUser($cashier)->allows('is-admin'))->toBeFalse();
});

test('an unknown role code in the middleware allows nobody', function () {
    Route::middleware(['web', 'auth', 'role:SUPERUSER'])->get('/_test/nobody', fn () => 'x');
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('admin', $organization, $branch))->get('/_test/nobody')->assertForbidden();
});
