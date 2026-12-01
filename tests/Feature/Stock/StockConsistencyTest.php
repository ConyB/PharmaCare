<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\SystemSetting;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('the same medicine shows the same figures on Current Stock, Stock Details, the Medicines list and Medicine Details', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Consistent Med', 'reorder_level' => 30]);
    stockBatch($medicine, $branch, 7, '2026-06-15');     // expires today: counted
    stockBatch($medicine, $branch, 11, '2026-09-01');
    stockBatch($medicine, $branch, 40, '2026-06-14');    // expired: never saleable
    stockBatch($medicine, $branch, 0, '2026-06-20');     // depleted
    stockBatch($medicine, $other, 900, '2027-01-01');    // another branch

    $currentStock = $this->get(route('stock.index'))->getContent();
    $details = $this->get(route('stock.show', $medicine))->getContent();
    $list = $this->get(route('medicines.index'))->getContent();
    $medicineDetails = $this->get(route('medicines.show', $medicine))->getContent();

    // 7 + 11 = 18 saleable, Low Stock (<= 30), 4 batches, nearest valid expiry today.
    expect($currentStock)->toContain('<td class="numeric">18</td>')->toContain('<span class="badge-status warning">Low Stock</span>')
        ->toContain('<td class="numeric">4</td>')->toContain('<td>15 Jun 2026</td>')
        ->and($details)->toContain('<span>Saleable Stock</span><strong>18</strong>')->toContain('<span class="badge-status warning">Low Stock</span>')
        ->toContain('<span>Number of Batches</span><strong>4</strong>')->toContain('<span>Nearest Valid Expiry</span><strong>15 Jun 2026</strong>')
        ->and($list)->toContain('<td class="numeric">18</td>')->toContain('<span class="badge-status warning">Low Stock</span>')
        ->and($medicineDetails)->toContain('<span>Current Saleable Stock</span><strong>18</strong>')->toContain('<span class="badge-status warning">Low Stock</span>')
        ->toContain('<span>Number of Batches</span><strong>4</strong>')->toContain('<span>Nearest Valid Expiry</span><strong>15 Jun 2026</strong>');

    // And the cards agree: Current Stock and Medicines count the same Low Stock medicine and expiring batch.
    expect($currentStock)->toContain('<span class="stat-label">Low Stock Medicines</span><strong class="stat-value">1</strong>')
        ->toContain('<span class="stat-label">Expiring Batches</span><strong class="stat-value">1</strong>')
        ->and($list)->toContain('<span class="stat-label">Low Stock Medicines</span><strong class="stat-value">1</strong>')
        ->toContain('<span class="stat-label">Expiring Batches</span><strong class="stat-value">1</strong>');
})->with(['admin', 'pharmacist', 'cashier']);

test('the Medicines stock status filter and Current Stock give the same rows and totals across pages', function () {
    [, $organization, $branch] = signedInAs('pharmacist');
    foreach (range(1, 7) as $number) {
        $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Out '.$number, 'reorder_level' => 5]);
        stockBatch($medicine, $branch, 9, '2026-06-01');   // only expired stock: Out of Stock
    }
    stockBatch(Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Stocked', 'reorder_level' => 5]), $branch, 9, '2027-01-01');

    $this->get(route('medicines.index', ['stock' => 'Out of Stock']))->assertSee('Showing 1–5 of 7 medicines')->assertDontSee('Stocked');
    $this->get(route('medicines.index', ['stock' => 'Out of Stock', 'page' => 2]))->assertSeeInOrder(['Out 6', 'Out 7'])->assertSee('Showing 6–7 of 7 medicines');
    $this->get(route('stock.index', ['stock' => 'Out of Stock']))->assertSee('Showing 1–5 of 7 records')->assertDontSee('Stocked');
});

test('the last warning day counts as Expiring Soon in the risk column, both Expiring Batches cards and the batch badge; the next day does not', function () {
    [, $organization, $branch] = signedInAs('admin');
    SystemSetting::factory()->create(['organization_id' => $organization->id, 'expiry_warning_days' => 45]);
    $lastDay = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Last Day Med']);
    $nextDay = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Next Day Med']);
    stockBatch($lastDay, $branch, 5, '2026-07-30');    // 15 June + 45 days
    stockBatch($nextDay, $branch, 5, '2026-07-31');

    $currentStock = $this->get(route('stock.index'))->getContent();

    expect($currentStock)->toMatch('/Last Day Med.*?Expiring Soon<\/span><\/td>/s')
        ->toMatch('/Next Day Med.*?badge-status success">Safe<\/span><\/td>/s')
        ->toContain('<span class="stat-label">Expiring Batches</span><strong class="stat-value">1</strong>')
        ->and($this->get(route('medicines.index'))->getContent())->toContain('<span class="stat-label">Expiring Batches</span><strong class="stat-value">1</strong><span class="stat-note">Within 45 days</span>')
        ->and($this->get(route('stock.show', $lastDay))->getContent())->toContain('<span class="badge-status warning">Expiring Soon</span>')
        ->and($this->get(route('stock.show', $nextDay))->getContent())->toContain('<td><span class="badge-status success">Safe</span></td>');
});
