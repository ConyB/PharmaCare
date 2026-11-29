<?php

use App\Models\Medicine;
use Illuminate\Support\Facades\Route;

// Route model binding normally runs before route middleware. bootstrap/app.php puts EnsureUserIsActive, NoStore and
// EnsureRole in front of it; these tests use a test-only route with an ordinary implicit binding to prove it.
beforeEach(function () {
    Route::middleware(['web', 'auth', 'active', 'no-store', 'role:ADMIN'])
        ->get('/_test/ordered/{record}', fn (Medicine $record) => 'found '.$record->id);
});

test('a wrong role gets 403 for an existing record and for a missing one', function (string $role, bool $exists) {
    [$organization, $branch] = organizationWithMainBranch();
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $id = $exists ? $medicine->id : 999999;

    $this->actingAs(userWithRole($role, $organization, $branch))->get('/_test/ordered/'.$id)->assertForbidden();
})->with([
    'pharmacist, existing' => ['pharmacist', true],
    'pharmacist, missing' => ['pharmacist', false],
    'cashier, existing' => ['cashier', true],
    'cashier, missing' => ['cashier', false],
]);

test('the allowed role gets the record, or 404 when it is missing', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $this->actingAs(userWithRole('admin', $organization, $branch));

    $this->get('/_test/ordered/'.$medicine->id)->assertOk()->assertSee('found '.$medicine->id);
    $this->get('/_test/ordered/999999')->assertNotFound();
});

test('an inactive user on a role-protected route with an id is signed out and sent to login, not given 403 or 404', function (string $role, bool $exists) {
    [$organization, $branch] = organizationWithMainBranch();
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $user = userWithRole($role, $organization, $branch, ['status' => 'Inactive']);

    $this->actingAs($user)
        ->get('/_test/ordered/'.($exists ? $medicine->id : 999999))
        ->assertRedirect(route('login'));

    $this->assertGuest();
})->with([
    'admin, existing' => ['admin', true],
    'admin, missing' => ['admin', false],
    'pharmacist, existing' => ['pharmacist', true],
    'cashier, missing' => ['cashier', false],
]);

test('403 and 404 answers on signed-in routes carry the no-store header', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $cashier = userWithRole('cashier', $organization, $branch);
    $admin = userWithRole('admin', $organization, $branch);

    $forbidden = $this->actingAs($cashier)->get('/_test/ordered/999999')->assertForbidden();
    $notFound = $this->actingAs($admin)->get('/_test/ordered/999999')->assertNotFound();

    expect($forbidden->headers->get('Cache-Control'))->toContain('no-store')
        ->and($notFound->headers->get('Cache-Control'))->toContain('no-store');
});
