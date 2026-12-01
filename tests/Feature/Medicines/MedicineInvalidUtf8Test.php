<?php

use App\Models\Medicine;
use App\Models\MedicineCategory;

// Bytes that are not valid UTF-8 are replaced by "?" before validation (as in Customers), so MySQL never refuses them (error 1366, a 500).
// The text is written out here on purpose: the constant of PurchaseInvalidUtf8Test only exists when that file has been loaded.

/** A valid Add / Edit Medicine body for the category (a local helper: medicinePayload() lives in another test file). */
function utf8MedicinePayload(MedicineCategory $category, array $overrides = []): array
{
    return [
        'name' => 'Panadol',
        'generic_name' => 'Paracetamol',
        'medicine_category_id' => $category->id,
        'dosage_form' => 'Tablet',
        'strength' => '500 mg',
        'unit' => 'Pack',
        'selling_price' => '25000',
        'reorder_level' => '20',
        'description' => 'For pain and fever.',
        'status' => 'Active',
        ...$overrides,
    ];
}

beforeEach(function () {
    [$this->admin, $this->organization] = signedInAdministrator();
    $this->category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);
});

test('Add Medicine with invalid UTF-8 in a text field is saved with the bad bytes replaced', function (string $field) {
    $this->post(route('medicines.store'), utf8MedicinePayload($this->category, [$field => "bad\xFF\xFEbytes"]))->assertSessionHasNoErrors()->assertRedirect();

    $saved = Medicine::sole()->{$field};
    expect(mb_check_encoding($saved, 'UTF-8'))->toBeTrue()->and($saved)->toStartWith('bad')->toEndWith('bytes');
})->with(['name', 'generic_name', 'strength', 'description']);

test('Edit Medicine with invalid UTF-8 in a text field changes the record and replaces the bad bytes', function (string $field) {
    $medicine = Medicine::factory()->create([
        'organization_id' => $this->organization->id, 'medicine_category_id' => $this->category->id,
        'name' => 'Original name', 'generic_name' => 'Original generic', 'strength' => '1 mg', 'description' => 'Original description',
    ]);

    $this->put(route('medicines.update', $medicine), utf8MedicinePayload($this->category, [$field => "bad\xFF\xFEbytes"]))->assertSessionHasNoErrors()->assertRedirect(route('medicines.show', $medicine));

    $saved = $medicine->fresh()->{$field};
    expect(mb_check_encoding($saved, 'UTF-8'))->toBeTrue()->and($saved)->not->toStartWith('Original')->toStartWith('bad')->toEndWith('bytes');
})->with(['name', 'generic_name', 'strength', 'description']);

test('a pharmacist can add and edit with invalid UTF-8 too: the same cleaning runs for both roles', function () {
    [, $organization] = signedInAs('pharmacist');
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id]);

    $this->post(route('medicines.store'), utf8MedicinePayload($category, ['name' => "bad\xFF\xFEbytes", 'strength' => "5\xFF mg"]))->assertSessionHasNoErrors()->assertRedirect();
    $medicine = Medicine::sole();
    expect(mb_check_encoding($medicine->name, 'UTF-8'))->toBeTrue()->and($medicine->name)->toStartWith('bad')->toEndWith('bytes')->and($medicine->strength)->toBe('5? mg');

    $this->put(route('medicines.update', $medicine), utf8MedicinePayload($category, ['name' => "worse\xFFname"]))->assertSessionHasNoErrors()->assertRedirect(route('medicines.show', $medicine));
    expect($medicine->fresh()->name)->toBe('worse?name');
});

test('a name with bad bytes is still checked for a duplicate (same strength and dosage form), on Add and on Edit', function () {
    Medicine::factory()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $this->category->id, 'name' => 'Ac?me', 'strength' => '500 mg', 'dosage_form' => 'Tablet']);
    $other = Medicine::factory()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $this->category->id, 'name' => 'Other', 'strength' => '500 mg', 'dosage_form' => 'Tablet']);
    $message = 'A medicine with this name, strength and dosage form already exists.';

    $this->post(route('medicines.store'), utf8MedicinePayload($this->category, ['name' => "Ac\xFFme"]))->assertSessionHasErrors(['name' => $message]);
    $this->put(route('medicines.update', $other), utf8MedicinePayload($this->category, ['name' => "Ac\xFFme"]))->assertSessionHasErrors(['name' => $message]);

    expect(Medicine::count())->toBe(2)->and($other->fresh()->name)->toBe('Other');
});
