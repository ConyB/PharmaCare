<?php

use App\Models\Customer;
use App\Support\CustomerFieldRules;

test('the administrator and the pharmacist can add, change and clear notes', function (string $role) {
    [, $organization] = signedInAs($role);

    $this->post(route('customers.store'), customerPayload(['notes' => 'First note']))->assertSessionHasNoErrors();
    $customer = Customer::sole();
    expect($customer->notes)->toBe('First note');

    $this->put(route('customers.update', $customer), customerPayload(['notes' => 'Second note']));
    expect($customer->fresh()->notes)->toBe('Second note');

    $this->put(route('customers.update', $customer), customerPayload(['notes' => '']));
    expect($customer->fresh()->notes)->toBeNull();

    expect($customer->organization_id)->toBe($organization->id);
})->with(['admin', 'pharmacist']);

test('the administrator and the pharmacist see the notes field with the stored notes on the add and edit pages', function (string $role) {
    [, $organization] = signedInAs($role);
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'notes' => 'Stored note text']);

    $this->get(route('customers.create'))->assertSee('name="notes"', false)->assertSee('customer-form-wide', false);
    $this->get(route('customers.edit', $customer))->assertSee('name="notes"', false)->assertSee('Stored note text');
})->with(['admin', 'pharmacist']);

test('the cashier has no notes field on the add or the edit page and never receives the stored notes', function () {
    [, $organization] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'notes' => 'Stored note text']);

    foreach ([route('customers.create'), route('customers.edit', $customer)] as $url) {
        $html = $this->get($url)->assertOk()->getContent();

        expect($html)->not->toContain('name="notes"')
            ->and($html)->not->toContain('Stored note text')
            ->and($html)->not->toContain('customer-form-wide');
    }
});

test('a cashier add never sets notes, even when a notes value is crafted by hand', function (mixed $crafted) {
    signedInAs('cashier');

    $this->post(route('customers.store'), customerPayload(['notes' => $crafted]))->assertSessionHasNoErrors()->assertRedirect();

    expect(Customer::sole()->notes)->toBeNull();
})->with(['text' => 'Smuggled note', 'empty' => '', 'too long' => str_repeat('n', 5000), 'array' => [['x']]]);

test('a cashier edit keeps the stored notes, with and without a crafted notes value', function (array $extra) {
    [, $organization] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Before', 'notes' => 'Original note']);

    $body = customerPayload(['name' => 'After']);
    unset($body['notes']);

    $this->put(route('customers.update', $customer), [...$body, ...$extra])->assertSessionHasNoErrors()->assertRedirect(route('customers.show', $customer));

    $fresh = $customer->fresh();
    expect($fresh->name)->toBe('After')->and($fresh->notes)->toBe('Original note');
})->with([
    'no notes key' => [[]],
    'crafted text' => [['notes' => 'Overwritten']],
    'crafted empty value (would clear them if it were read)' => [['notes' => '']],
    'crafted null' => [['notes' => null]],
    'crafted very long value (no error either)' => [['notes' => str_repeat('n', 5000)]],
    'crafted array' => [['notes' => ['x']]],
]);

test('a cashier edit never even touches the notes column: the saved change lists only the edited fields', function () {
    [, $organization] = signedInAs('cashier');
    $same = customerPayload();
    $customer = Customer::factory()->create([
        'organization_id' => $organization->id, 'name' => 'Before', 'phone' => $same['phone'], 'email' => $same['email'],
        'address' => $same['address'], 'notes' => 'Original note',
    ]);
    $dirty = null;
    Customer::updating(function (Customer $model) use (&$dirty) {
        $dirty = array_keys($model->getDirty());
    });

    $this->put(route('customers.update', $customer), customerPayload(['name' => 'After', 'notes' => 'Crafted']));

    expect($dirty)->toBe(['name']);
});

test('a failed cashier edit does not show the stored or the crafted notes anywhere', function () {
    [, $organization] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'notes' => 'Stored note text']);

    $this->from(route('customers.edit', $customer))
        ->put(route('customers.update', $customer), customerPayload(['name' => '', 'notes' => 'Crafted note text']))
        ->assertRedirect(route('customers.edit', $customer));

    $this->get(route('customers.edit', $customer))
        ->assertSee('Customer name is required.')
        ->assertDontSee('Stored note text')
        ->assertDontSee('Crafted note text');
});

test('without the right to see notes the cleaned input and the rules contain no notes key at all, not even null', function () {
    $input = ['name' => 'Ann', 'notes' => 'Crafted', 'status' => 'Inactive', 'organization_id' => 9];

    $without = CustomerFieldRules::clean($input, false);
    $with = CustomerFieldRules::clean($input, true);

    expect(array_keys($without))->toBe(['name', 'phone', 'email', 'address'])
        ->and(array_key_exists('notes', $without))->toBeFalse()
        ->and(array_key_exists('notes', CustomerFieldRules::rules(false)))->toBeFalse()
        ->and(array_keys($with))->toBe(['name', 'phone', 'email', 'address', 'notes'])
        ->and($with['notes'])->toBe('Crafted');
});

test('notes are not on the list and are not searched', function () {
    [, $organization] = signedInAs('admin');
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Noted Person', 'notes' => 'zebra-note']);

    $this->get(route('customers.index', ['search' => 'zebra']))->assertSee('No customers match your search.');
    $this->get(route('customers.index'))->assertSee('Noted Person')->assertDontSee('zebra-note');
});
