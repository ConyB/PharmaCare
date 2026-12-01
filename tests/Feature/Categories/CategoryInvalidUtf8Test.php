<?php

use App\Models\MedicineCategory;

// Bytes that are not valid UTF-8 are replaced by "?" before validation (as in Customers), so MySQL never refuses them (error 1366, a 500).
// The text is written out here on purpose: the constant of PurchaseInvalidUtf8Test only exists when that file has been loaded.

beforeEach(function () {
    [$this->admin, $this->organization] = signedInAdministrator();
});

test('Add Category with invalid UTF-8 in a text field is saved with the bad bytes replaced', function (string $field) {
    $this->from(route('categories.index'))->post(route('categories.store'), categoryPayload([$field => "bad\xFF\xFEbytes"]))
        ->assertSessionHasNoErrors()->assertRedirect(route('categories.index'));

    $saved = MedicineCategory::sole()->{$field};
    expect(mb_check_encoding($saved, 'UTF-8'))->toBeTrue()->and($saved)->toStartWith('bad')->toEndWith('bytes');
})->with(['name', 'description']);

test('Edit Category with invalid UTF-8 in a text field changes the record and replaces the bad bytes', function (string $field) {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Original name', 'description' => 'Original description']);

    $this->from(route('categories.index'))->put(route('categories.update', $category), categoryPayload([$field => "bad\xFF\xFEbytes"]))
        ->assertSessionHasNoErrors()->assertRedirect(route('categories.index'));

    $saved = $category->fresh()->{$field};
    expect(mb_check_encoding($saved, 'UTF-8'))->toBeTrue()->and($saved)->not->toStartWith('Original')->toStartWith('bad')->toEndWith('bytes');
})->with(['name', 'description']);

test('a name with bad bytes is still checked for a duplicate, on Add and on Edit', function () {
    MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Ac?me']);
    $other = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Other']);

    $this->post(route('categories.store'), categoryPayload(['name' => "Ac\xFFme"]))
        ->assertSessionHasErrors(['name' => 'A category with this name already exists.']);
    $this->put(route('categories.update', $other), categoryPayload(['name' => "Ac\xFFme"]))
        ->assertSessionHasErrors(['name' => 'A category with this name already exists.']);

    expect(MedicineCategory::count())->toBe(2)->and($other->fresh()->name)->toBe('Other');
});
