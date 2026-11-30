<?php

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('guests are sent to the sign-in page', function () {
    $this->get(route('suppliers.index'))->assertRedirect(route('login'));
});

test('the administrator and the pharmacist may open the list, with the page title', function (string $role) {
    [, $organization] = signedInAs($role);
    Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Visible Supplier']);

    $this->get(route('suppliers.index'))->assertOk()->assertSee('Visible Supplier')->assertSee('Suppliers | ', false);
})->with(['admin', 'pharmacist']);

test('the cashier gets 403 and sees no suppliers sidebar item', function () {
    [, $organization] = signedInAs('cashier');
    Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Hidden Supplier']);

    $this->get(route('suppliers.index'))->assertForbidden()->assertDontSee('Hidden Supplier');
    $this->get(route('dashboard'))->assertDontSee('<span class="nav-link-label">Suppliers</span>', false);
});

test('the 403 answer carries the no-store header', function () {
    signedInAs('cashier');

    expect($this->get(route('suppliers.index'))->assertForbidden()->headers->get('Cache-Control'))->toContain('no-store');
});

test('another organizations suppliers are never listed, for any role', function (string $role) {
    signedInAs($role);
    Supplier::factory()->create(['name' => 'Foreign Supplier']);

    $this->get(route('suppliers.index'))->assertOk()->assertDontSee('Foreign Supplier');
})->with(['admin', 'pharmacist']);

test('the sidebar item Suppliers is a link for the administrator and the pharmacist', function (string $role) {
    signedInAs($role);

    $this->get(route('suppliers.index'))
        ->assertSee('href="'.route('suppliers.index').'"', false)
        ->assertDontSee('data-unavailable="Suppliers"', false);
})->with(['admin', 'pharmacist']);

test('the administrator dashboard shortcut Add Supplier is a link to the list', function () {
    signedInAs('admin');

    $html = $this->get(route('dashboard'))->getContent();

    expect($html)->toMatch('/<a href="'.preg_quote(route('suppliers.index'), '/').'" class="quick-action[^"]*">\s*<span class="quick-action-icon"><i data-lucide="truck"/')
        ->and($html)->not->toContain('data-unavailable="Suppliers"');
});

test('the policy follows the permission matrix', function () {
    [$organization, $main] = organizationWithMainBranch();
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $foreign = Supplier::factory()->create();

    $admin = userWithRole('admin', $organization, $main);
    $pharmacist = userWithRole('pharmacist', $organization, $main);
    $cashier = userWithRole('cashier', $organization, $main);

    expect(Gate::forUser($admin)->allows('viewAny', Supplier::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('create', Supplier::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $supplier))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('changeStatus', $supplier))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('update', $foreign))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('changeStatus', $foreign))->toBeFalse()
        ->and(Gate::forUser($pharmacist)->allows('viewAny', Supplier::class))->toBeTrue()
        ->and(Gate::forUser($pharmacist)->allows('create', Supplier::class))->toBeFalse()
        ->and(Gate::forUser($pharmacist)->allows('update', $supplier))->toBeFalse()
        ->and(Gate::forUser($pharmacist)->allows('changeStatus', $supplier))->toBeFalse()
        ->and(Gate::forUser($cashier)->allows('viewAny', Supplier::class))->toBeFalse()
        ->and(Gate::forUser($cashier)->allows('create', Supplier::class))->toBeFalse();
});

test('an inactive user is signed out before the role check', function () {
    [$organization, $main] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $main, ['status' => 'Inactive']);

    $this->actingAs($user)->get(route('suppliers.index'))->assertRedirect(route('login'));
    expect(User::find($user->id))->not->toBeNull();
});
