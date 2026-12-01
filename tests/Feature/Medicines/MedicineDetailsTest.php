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

test('a medicine with no batches shows the frozen empty table, no stock, Out of Stock and a View Stock link', function () {
    [, $organization] = signedInAs('cashier');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'description' => null]);

    $html = $this->get(route('medicines.show', $medicine))->assertOk()
        ->assertSee('No stock batches')->assertSee('No description')->getContent();

    // Nothing in this branch: 0 saleable, Out of Stock, 0 batches, and only Nearest Valid Expiry is a dash.
    expect(substr_count($html, '<strong>—</strong>'))->toBe(1)
        ->and($html)->toContain('<span>Current Saleable Stock</span><strong>0</strong>')
        ->and($html)->toContain('<span>Stock Status</span><strong><span class="badge-status danger">Out of Stock</span></strong>')
        ->and($html)->toContain('<span>Number of Batches</span><strong>0</strong>')
        ->and($html)->not->toContain('Batch details will appear')
        ->and($html)->toContain('href="'.route('stock.show', $medicine).'"><i data-lucide="boxes" aria-hidden="true"></i>View Stock</a>')
        ->and($html)->not->toContain('type="button" data-unavailable="Current Stock"><i data-lucide="boxes"');
});

test('the details page escapes the description', function () {
    [, $organization] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'description' => '<script>alert(1)</script>']);

    $this->get(route('medicines.show', $medicine))->assertDontSee('<script>alert(1)</script>', false);
});
