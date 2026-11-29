<?php

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Organization;

test('the factory makes an active medicine whose category belongs to the same organization', function () {
    $medicine = Medicine::factory()->create();

    expect($medicine->status)->toBe(RecordStatus::Active)
        ->and($medicine->category->organization_id)->toBe($medicine->organization_id)
        ->and($medicine->selling_price)->toBe('1000.00');
});

test('organization, category and status are not mass assignable', function () {
    $organization = Organization::factory()->create();
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id]);

    $medicine = new Medicine(['organization_id' => 99, 'medicine_category_id' => 98, 'status' => 'Inactive', 'name' => 'X']);

    expect($medicine->organization_id)->toBeNull()
        ->and($medicine->medicine_category_id)->toBeNull()
        ->and($medicine->status)->toBeNull()
        ->and($medicine->name)->toBe('X');

    $saved = Medicine::addTo($organization->id, $category->id, ['name' => 'Y', 'generic_name' => null, 'dosage_form' => 'Tablet', 'strength' => '5 mg', 'unit' => 'Tablet', 'selling_price' => '25000.50', 'reorder_level' => 3, 'description' => null], RecordStatus::Inactive);

    expect($saved->fresh()->organization_id)->toBe($organization->id)
        ->and($saved->fresh()->status)->toBe(RecordStatus::Inactive)
        ->and($saved->fresh()->selling_price)->toBe('25000.50');
});

test('a category lists all its medicines whatever their status', function () {
    $category = MedicineCategory::factory()->create();
    Medicine::factory()->create(['organization_id' => $category->organization_id, 'medicine_category_id' => $category->id]);
    Medicine::factory()->inactive()->create(['organization_id' => $category->organization_id, 'medicine_category_id' => $category->id]);

    expect($category->medicines)->toHaveCount(2);
});

test('forOrganization returns only that organizations medicines', function () {
    $mine = Medicine::factory()->create();
    Medicine::factory()->create();

    expect(Medicine::forOrganization($mine->organization_id)->pluck('id')->all())->toBe([$mine->id]);
});

test('the duplicate check ignores case, accents and the record itself and counts inactive medicines', function () {
    $medicine = Medicine::factory()->inactive()->create(['name' => 'Café Tonic', 'strength' => '5 mg', 'dosage_form' => 'Syrup']);
    $org = $medicine->organization_id;

    expect(Medicine::duplicateExists($org, 'CAFE TONIC', '5 MG', 'Syrup'))->toBeTrue()
        ->and(Medicine::duplicateExists($org, 'Café Tonic', '5 mg', 'Syrup', $medicine->id))->toBeFalse()
        ->and(Medicine::duplicateExists($org, 'Café Tonic', '10 mg', 'Syrup'))->toBeFalse()
        ->and(Medicine::duplicateExists($org, 'Café Tonic', '5 mg', 'Tablet'))->toBeFalse()
        ->and(Medicine::duplicateExists($org + 1, 'Café Tonic', '5 mg', 'Syrup'))->toBeFalse();
});
