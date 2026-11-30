<?php

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

test('guests are sent to the sign-in page on every customer route', function () {
    $customer = Customer::factory()->create();

    $this->get(route('customers.index'))->assertRedirect(route('login'));
    $this->get(route('customers.show', $customer))->assertRedirect(route('login'));
});

test('every role may open the list and the details, with the page title', function (string $role) {
    [, $organization] = signedInAs($role);
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Visible Customer']);

    $this->get(route('customers.index'))->assertOk()->assertSee('Visible Customer')->assertSee('Customers | ', false);
    $this->get(route('customers.show', $customer))->assertOk()->assertSee('Visible Customer')->assertSee('<title>Customers | ', false);
})->with(['admin', 'pharmacist', 'cashier']);

test('another organizations customers are never listed and their details are a 404, for every role', function (string $role) {
    signedInAs($role);
    $foreign = Customer::factory()->create(['name' => 'Foreign Customer']);

    $this->get(route('customers.index'))->assertOk()->assertDontSee('Foreign Customer');
    $this->get(route('customers.show', $foreign))->assertNotFound();
})->with(['admin', 'pharmacist', 'cashier']);

test('a customer that does not exist is a 404', function () {
    signedInAs('admin');

    $this->get('/customers/999999')->assertNotFound();
});

test('an inactive user is signed out instead of getting the page', function () {
    [$user] = signedInAs('cashier');
    $user->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->get(route('customers.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('the answers carry the no-store header', function () {
    [, $organization] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);

    expect($this->get(route('customers.show', $customer))->headers->get('Cache-Control'))->toContain('no-store');
    expect($this->get('/customers/999999')->assertNotFound()->headers->get('Cache-Control'))->toContain('no-store');
});

test('the sidebar item Customers is a link for every role', function (string $role) {
    signedInAs($role);

    $this->get(route('dashboard'))
        ->assertSee('href="'.route('customers.index').'"', false)
        ->assertDontSee('<button type="button" class="nav-link-item" data-unavailable="Customers"', false);
})->with(['admin', 'pharmacist', 'cashier']);

test('the sidebar item stays active on the details page', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('customers.show', $customer))->assertSee('class="nav-link-item active"', false);
});

test('there is no delete route and no way to change the data with GET-only roles other than the planned ones', function () {
    $methodsByUri = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'customers'))
        ->mapWithKeys(fn ($route) => [$route->uri() => $route->methods()]);

    expect($methodsByUri->flatten()->contains('DELETE'))->toBeFalse();
});

test('the policy follows the permission matrix', function () {
    [$organization, $main] = organizationWithMainBranch();
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $foreign = Customer::factory()->create();

    foreach (['admin', 'pharmacist', 'cashier'] as $role) {
        $user = userWithRole($role, $organization, $main);

        expect(Gate::forUser($user)->allows('viewAny', Customer::class))->toBeTrue()
            ->and(Gate::forUser($user)->allows('view', $customer))->toBeTrue()
            ->and(Gate::forUser($user)->allows('view', $foreign))->toBeFalse()
            ->and(Gate::forUser($user)->allows('create', Customer::class))->toBeTrue()
            ->and(Gate::forUser($user)->allows('update', $customer))->toBeTrue()
            ->and(Gate::forUser($user)->allows('update', $foreign))->toBeFalse()
            ->and(Gate::forUser($user)->allows('changeStatus', $customer))->toBe($role === 'admin')
            ->and(Gate::forUser($user)->allows('viewNotes', Customer::class))->toBe($role !== 'cashier')
            ->and(Gate::forUser($user)->allows('viewPrescriptionHistory', Customer::class))->toBe($role !== 'cashier');
    }

    expect(User::count())->toBe(3);
});
