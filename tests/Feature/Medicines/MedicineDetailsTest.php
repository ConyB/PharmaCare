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

test('a medicine with no batches shows the frozen empty table, 0 batches and dashes for the stock figures L11 fills', function () {
    [, $organization] = signedInAs('cashier');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'description' => null]);

    $html = $this->get(route('medicines.show', $medicine))->assertOk()
        ->assertSee('No stock batches')->assertSee('No description')->getContent();

    // Current Saleable Stock, Stock Status and Nearest Valid Expiry are dashes; Number of Batches is 0.
    expect(substr_count($html, '<strong>—</strong>'))->toBe(3)
        ->and($html)->toContain('<span>Number of Batches</span><strong>0</strong>')
        ->and($html)->not->toContain('Batch details will appear')
        ->and($html)->toContain('data-unavailable="Current Stock"');
});

test('the details page escapes the description', function () {
    [, $organization] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'description' => '<script>alert(1)</script>']);

    $this->get(route('medicines.show', $medicine))->assertDontSee('<script>alert(1)</script>', false);
});
