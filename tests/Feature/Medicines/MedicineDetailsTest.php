<?php

use App\Models\Medicine;
use App\Models\MedicineCategory;

test('the details page shows the catalog information with money formatted', function () {
    [, $organization] = signedInAs('pharmacist');
    $category = MedicineCategory::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Old Category']);
    $medicine = Medicine::factory()->create([
        'organization_id' => $organization->id, 'medicine_category_id' => $category->id, 'name' => 'Panadol', 'generic_name' => 'Paracetamol',
        'dosage_form' => 'Syrup', 'strength' => '120 mg/5 ml', 'unit' => 'Bottle', 'selling_price' => '25000.50', 'reorder_level' => 12, 'description' => 'For pain & fever',
    ]);

    $this->get(route('medicines.show', $medicine))->assertOk()
        ->assertSee('Panadol')->assertSee('Paracetamol')->assertSee('Old Category')->assertSee('Syrup')->assertSee('120 mg/5 ml')->assertSee('Bottle')
        ->assertSee('UGX 25,000.50')->assertSee('12')->assertSee('For pain &amp; fever', false)->assertSee('Medicine Details | ', false);
});

test('the details page has no stock numbers and says the batch details are not available yet', function () {
    [, $organization] = signedInAs('cashier');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'description' => null]);

    $html = $this->get(route('medicines.show', $medicine))->assertOk()
        ->assertSee('Batch details will appear once stock receiving is available.')->assertSee('No description')->getContent();

    expect(substr_count($html, '<strong>—</strong>'))->toBe(4)
        ->and($html)->not->toContain('No stock batches')
        ->and($html)->toContain('data-unavailable="Current Stock"');
});

test('the details page escapes the description', function () {
    [, $organization] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'description' => '<script>alert(1)</script>']);

    $this->get(route('medicines.show', $medicine))->assertDontSee('<script>alert(1)</script>', false);
});
