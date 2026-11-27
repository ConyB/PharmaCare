<?php

use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;

// The preview page and its demo routes exist only in local and testing.

dataset('previewRoutes', [
    'page' => ['get', fn () => route('preview.components')],
    'add' => ['post', fn () => route('preview.store')],
    'edit' => ['put', fn () => route('preview.update', 1)],
    'toggle' => ['patch', fn () => route('preview.toggle', 1)],
]);

it('is unavailable in production, even for a signed-in Administrator', function (string $method, Closure $url) {
    [$organization, $branch] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, $branch);

    $target = $url();
    app()->detectEnvironment(fn () => 'production');

    // A real CSRF token, so the 404 comes from the environment check and not from a 419.
    $this->actingAs($admin)->withSession(['_token' => 'csrf'])
        ->call($method, $target, ['name' => 'X', 'status' => 'Active', '_token' => 'csrf'])
        ->assertNotFound();
})->with('previewRoutes');

it('is unavailable in production for guests, with no redirect to sign in', function (string $method, Closure $url) {
    $target = $url();
    app()->detectEnvironment(fn () => 'production');

    $this->withSession(['_token' => 'csrf'])->call($method, $target, ['_token' => 'csrf'])->assertNotFound();
})->with('previewRoutes');

it('sends guests to sign in in testing', function (string $method, Closure $url) {
    $this->call($method, $url())->assertRedirect('/login');
})->with('previewRoutes');

it('refuses a pharmacist and a cashier with 403', function (string $role) {
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole($role, $organization, $branch))->get(route('preview.components'))->assertForbidden();
})->with(['pharmacist', 'cashier']);

test('the demo forms never write to the database', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, $branch);
    $before = [User::count(), Branch::count(), Organization::count()];

    $this->actingAs($admin)->post(route('preview.store'), ['name' => 'X', 'status' => 'Active']);
    $this->actingAs($admin)->put(route('preview.update', 1), ['name' => 'X', 'status' => 'Active']);
    $this->actingAs($admin)->patch(route('preview.toggle', 1));

    expect([User::count(), Branch::count(), Organization::count()])->toBe($before);
});
