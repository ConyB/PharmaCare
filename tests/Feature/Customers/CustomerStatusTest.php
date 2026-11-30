<?php

use App\Enums\RecordStatus;
use App\Models\Customer;

test('the administrator deactivates and activates a customer, each with its own success toast', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);

    $this->from(route('customers.index'))->patch(route('customers.deactivate', $customer))
        ->assertRedirect(route('customers.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Customer deactivated successfully.']);
    expect($customer->fresh()->status)->toBe(RecordStatus::Inactive);

    $this->from(route('customers.index'))->patch(route('customers.activate', $customer))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Customer activated successfully.']);
    expect($customer->fresh()->status)->toBe(RecordStatus::Active);
});

test('repeating an activate or deactivate is safe and says so', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->inactive()->create(['organization_id' => $organization->id]);

    $this->patch(route('customers.deactivate', $customer))->assertSessionHas('toast.type', 'info')->assertSessionHas('toast.message', 'This customer is already inactive.');
    expect($customer->fresh()->status)->toBe(RecordStatus::Inactive);

    $this->patch(route('customers.activate', $customer));
    $this->patch(route('customers.activate', $customer))->assertSessionHas('toast.message', 'This customer is already active.');
    expect($customer->fresh()->status)->toBe(RecordStatus::Active);
});

test('the pharmacist and the cashier get 403 on activate and deactivate, whether or not the customer exists', function (string $role) {
    [, $organization] = signedInAs($role);
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $foreign = Customer::factory()->create();

    foreach ([$customer->id, $foreign->id, 999999] as $id) {
        $this->patch('/customers/'.$id.'/deactivate')->assertForbidden();
        $this->patch('/customers/'.$id.'/activate')->assertForbidden();
    }

    expect($customer->fresh()->status)->toBe(RecordStatus::Active)->and($foreign->fresh()->status)->toBe(RecordStatus::Active);
})->with(['pharmacist', 'cashier']);

test('another organizations customer is a 404 for the administrator', function () {
    signedInAs('admin');
    $foreign = Customer::factory()->create();

    $this->patch(route('customers.deactivate', $foreign))->assertNotFound();
    expect($foreign->fresh()->status)->toBe(RecordStatus::Active);
});

test('guests are sent to the sign-in page', function () {
    $customer = Customer::factory()->create();

    $this->patch(route('customers.deactivate', $customer))->assertRedirect(route('login'));
    $this->patch(route('customers.activate', $customer))->assertRedirect(route('login'));
});

test('only the administrator sees the activate and deactivate buttons, with the frozen confirmation texts', function () {
    [, $organization, $main] = signedInAs('admin');
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Active One']);
    Customer::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Inactive One']);

    $html = $this->get(route('customers.index'))->getContent();

    expect($html)->toContain('data-confirm-title="Deactivate Customer?"')
        ->and($html)->toContain('This customer will not be available for selection in new POS sales. Their existing sales, receipts, and prescriptions remain unchanged.')
        ->and($html)->toContain('data-confirm-title="Activate Customer?"')
        ->and($html)->toContain('This customer will be available for selection in new POS sales.')
        ->and($html)->toContain('aria-label="Deactivate Active One"')
        ->and($html)->toContain('aria-label="Activate Inactive One"');

    foreach (['pharmacist', 'cashier'] as $role) {
        $this->actingAs(userWithRole($role, $organization, $main));

        $this->get(route('customers.index'))->assertDontSee('data-confirm-title', false)->assertDontSee('Deactivate');
    }
});

test('the status buttons are not on the details page', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('customers.show', $customer))->assertDontSee('data-confirm-title', false);
});

test('customer text in a button label is escaped', function () {
    [, $organization] = signedInAs('admin');
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => '"><script>alert(1)</script>']);

    $this->get(route('customers.index'))->assertDontSee('<script>alert(1)</script>', false);
});

test('deactivating keeps the customer listed, and the status filter finds it', function () {
    [, $organization] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Paused Pat']);

    $this->patch(route('customers.deactivate', $customer));

    $this->get(route('customers.index', ['status' => 'Inactive']))->assertSee('Paused Pat');
    $this->get(route('customers.index', ['status' => 'Active']))->assertDontSee('Paused Pat');
});
