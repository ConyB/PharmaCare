<?php

use App\Models\Supplier;

// Bytes that are not valid UTF-8 are replaced by "?" before validation (as in Customers), so MySQL never refuses them (error 1366, a 500).
// The text is written out here on purpose: the constant of PurchaseInvalidUtf8Test only exists when that file has been loaded.

beforeEach(function () {
    [$this->admin, $this->organization] = signedInAdministrator();
});

test('Add Supplier with invalid UTF-8 in a text field is saved with the bad bytes replaced', function (string $field) {
    $this->from(route('suppliers.index'))->post(route('suppliers.store'), supplierPayload([$field => "bad\xFF\xFEbytes"]))
        ->assertSessionHasNoErrors()->assertRedirect(route('suppliers.index'));

    $saved = Supplier::sole()->{$field};
    expect(mb_check_encoding($saved, 'UTF-8'))->toBeTrue()->and($saved)->toStartWith('bad')->toEndWith('bytes');
})->with(['name', 'contact_person', 'address', 'notes']);

test('Edit Supplier with invalid UTF-8 in a text field changes the record and replaces the bad bytes', function (string $field) {
    $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Original name', $field => 'Original value']);

    $this->from(route('suppliers.index'))->put(route('suppliers.update', $supplier), supplierPayload([$field => "bad\xFF\xFEbytes"]))
        ->assertSessionHasNoErrors()->assertRedirect(route('suppliers.index'));

    $saved = $supplier->fresh()->{$field};
    expect(mb_check_encoding($saved, 'UTF-8'))->toBeTrue()->and($saved)->not->toBe('Original value')->toStartWith('bad')->toEndWith('bytes');
})->with(['name', 'contact_person', 'address', 'notes']);

test('a name with bad bytes is still checked for a duplicate, on Add and on Edit', function () {
    Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Ac?me']);
    $other = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Other']);

    $this->post(route('suppliers.store'), supplierPayload(['name' => "Ac\xFFme"]))
        ->assertSessionHasErrors(['name' => 'A supplier with this name already exists.']);
    $this->put(route('suppliers.update', $other), supplierPayload(['name' => "Ac\xFFme"]))
        ->assertSessionHasErrors(['name' => 'A supplier with this name already exists.']);

    expect(Supplier::count())->toBe(2)->and($other->fresh()->name)->toBe('Other');
});

test('a phone number with a bad byte is still refused with the normal message', function () {
    $this->post(route('suppliers.store'), supplierPayload(['phone' => "+256\xFF700000"]))
        ->assertSessionHasErrors(['phone' => 'Enter a valid business phone number.']);

    expect(Supplier::count())->toBe(0);
});

test('an email with a bad byte is saved with a question mark in its place, on Add and on Edit', function () {
    $this->post(route('suppliers.store'), supplierPayload(['email' => "a\xFFb@acme.test"]))->assertSessionHasNoErrors();
    expect(Supplier::sole()->email)->toBe('a?b@acme.test');

    $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Second', 'email' => 'old@acme.test']);
    $this->put(route('suppliers.update', $supplier), supplierPayload(['name' => 'Second', 'email' => "c\xFFd@acme.test"]))->assertSessionHasNoErrors();
    expect($supplier->fresh()->email)->toBe('c?d@acme.test');
});
