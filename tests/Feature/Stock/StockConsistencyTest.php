<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Sale;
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

test('after Opening Stock, an adjustment and both write-offs every page shows the new figures, and the ledger the new types (L11B)', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Adjusted Med', 'reorder_level' => 30]);
    $expired = stockBatch($medicine, $branch, 6, '2026-06-01', ['batch_number' => 'OLD-1', 'quantity_received' => 6]);

    $this->post(route('stock.opening-stock.store', $medicine), openingStockPayload($branch, ['batch_number' => 'NEW-1', 'quantity' => '40', 'expiry_date' => '2026-09-01']))->assertSessionHas('toast.type', 'success');
    $new = MedicineBatch::query()->where('batch_number', 'NEW-1')->sole();
    $this->post(route('stock.adjustments.store', $medicine), stockAdjustPayload($new, 'ADJUSTMENT_OUT', 5))->assertSessionHas('toast.type', 'success');
    $this->post(route('stock.adjustments.store', $medicine), stockAdjustPayload($new->fresh(), 'DAMAGED', 3, ['notes' => 'Crushed']))->assertSessionHas('toast.type', 'success');
    $this->post(route('stock.adjustments.store', $medicine), stockAdjustPayload($new->fresh(), 'ADJUSTMENT_IN', 1))->assertSessionHas('toast.type', 'success');
    $this->post(route('stock.adjustments.store', $medicine), stockAdjustPayload($expired, 'EXPIRED', 6, ['notes' => '']))->assertSessionHas('toast.type', 'success');

    // 40 - 5 - 3 + 1 = 33 saleable (In Stock above 30); the expired batch is written off to 0.
    expect($new->fresh()->quantity_remaining)->toBe(33)->and($expired->fresh()->quantity_remaining)->toBe(0)
        ->and($this->get(route('stock.index'))->getContent())->toMatch('/Adjusted Med.*?<td class="numeric">33<\/td>/s')
        ->and($this->get(route('stock.show', $medicine))->getContent())->toContain('<span>Saleable Stock</span><strong>33</strong>')
        ->toContain('<span>Physical Remaining Quantity</span><strong>33</strong>')->toContain('<span class="badge-status success">In Stock</span>')->not->toContain('excluded from saleable stock')
        ->and($this->get(route('medicines.index'))->getContent())->toMatch('/Adjusted Med.*?<td class="numeric">33<\/td>/s')
        ->and($this->get(route('medicines.show', $medicine))->getContent())->toContain('<span>Current Saleable Stock</span><strong>33</strong>');

    $ledger = $this->get(route('stock-movements.index'))->getContent();
    expect($ledger)->toContain('<span class="badge-status warning">Adjustment In</span>')->toContain('<span class="badge-status warning">Adjustment Out</span>')
        ->toContain('<span class="badge-status neutral">Expired Stock</span>')->toContain('<span class="badge-status neutral">Damaged Stock</span>')
        ->toContain('ADJ-2026-000005')->toContain('Opening Stock')->toContain('Count Correction: Shelf count')->toContain('Crushed')
        ->toContain('>Adjustment In</option>')->toContain('>Adjustment Out</option>')->toContain('>Expired Stock</option>')->toContain('>Damaged Stock</option>');
    expect($this->get(route('stock-movements.index', ['type' => 'EXPIRED']))->getContent())->toContain('Expired stock written off.')->not->toContain('Crushed');
});

test('after a checkout every page shows the old figure minus the quantity sold, and the ledger the Sale rows (L12)', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Sold Med', 'reorder_level' => 5, 'selling_price' => '1000.00']);
    stockBatch($medicine, $branch, 6, '2026-07-01', ['batch_number' => 'NEAR-1']);
    stockBatch($medicine, $branch, 30, '2026-09-01', ['batch_number' => 'FAR-1']);
    stockBatch($medicine, $branch, 9, '2026-06-14', ['batch_number' => 'OLD-1']);   // expired: never sold

    $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 10]]))->assertSessionHas('toast.type', 'success');

    // 36 saleable before, 10 sold through FEFO: 6 from NEAR-1, 4 from FAR-1, none from the expired batch.
    expect($this->get(route('stock.index'))->getContent())->toMatch('/Sold Med.*?<td class="numeric">26<\/td>/s')
        ->and($this->get(route('stock.show', $medicine))->getContent())->toContain('<span>Saleable Stock</span><strong>26</strong>')
        ->toContain('<span>Physical Remaining Quantity</span><strong>35</strong>')
        ->and($this->get(route('medicines.index'))->getContent())->toMatch('/Sold Med.*?<td class="numeric">26<\/td>/s')
        ->and($this->get(route('medicines.show', $medicine))->getContent())->toContain('<span>Current Saleable Stock</span><strong>26</strong>');

    $ledger = $this->get(route('stock-movements.index', ['type' => 'SALE']))->getContent();
    expect($ledger)->toContain('<span class="badge-status info">Sale</span>')
        ->toContain('SAL-2026-000001')
        ->toContain('Stock issued through FEFO POS sale.')
        ->toContain('>Sale</option>')
        ->toContain('NEAR-1')->toContain('FAR-1')->not->toContain('OLD-1</td>')
        ->and(substr_count($ledger, '<td><span class="badge-status info">Sale</span></td>'))->toBe(2);   // one row per batch (the modals repeat it)
});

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

test('after a checkout and its cancellation every page shows the figure from before the sale, and the ledger both sets of rows (L12B)', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Returned Med', 'reorder_level' => 5, 'selling_price' => '1000.00']);
    stockBatch($medicine, $branch, 6, '2026-07-01', ['batch_number' => 'NEAR-1', 'quantity_received' => 6]);
    stockBatch($medicine, $branch, 30, '2026-09-01', ['batch_number' => 'FAR-1', 'quantity_received' => 30]);
    stockBatch($medicine, $branch, 9, '2026-06-14', ['batch_number' => 'OLD-1']);   // expired: never sold, never returned to

    $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 10]]))->assertSessionHas('toast.type', 'success');
    $sale = Sale::query()->sole();
    expect($this->get(route('stock.show', $medicine))->getContent())->toContain('<span>Saleable Stock</span><strong>26</strong>');

    $this->patch(route('sales.cancel', $sale), ['_modal' => 'sale-cancel', 'reason' => 'Duplicate sale', 'note' => '', 'form_complete' => '1'])->assertSessionHas('toast.type', 'success');

    // 36 saleable and 45 physical again, exactly as before the sale.
    expect($this->get(route('stock.index'))->getContent())->toMatch('/Returned Med.*?<td class="numeric">36<\/td>/s')
        ->and($this->get(route('stock.show', $medicine))->getContent())->toContain('<span>Saleable Stock</span><strong>36</strong>')
        ->toContain('<span>Physical Remaining Quantity</span><strong>45</strong>')
        ->and($this->get(route('medicines.index'))->getContent())->toMatch('/Returned Med.*?<td class="numeric">36<\/td>/s')
        ->and($this->get(route('medicines.show', $medicine))->getContent())->toContain('<span>Current Saleable Stock</span><strong>36</strong>');

    $ledger = $this->get(route('stock-movements.index', ['search' => $sale->sale_reference]))->getContent();
    expect(substr_count($ledger, '<td><span class="badge-status info">Sale</span></td>'))->toBe(2)
        ->and(substr_count($ledger, '<td><span class="badge-status neutral">Sale Cancelled</span></td>'))->toBe(2)
        ->and($ledger)->toContain('NEAR-1')->toContain('FAR-1')->not->toContain('OLD-1</td>');
});
