<?php

use App\Models\Medicine;
use App\Models\MedicineCategory;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [, $this->organization, $this->branch] = signedInAs('pharmacist');
});

/**
 * A medicine of the signed-in organization with this much saleable stock in the main branch (none when 0).
 *
 * @param  array<string, mixed>  $attributes
 */
function lowMedicine(object $test, string $name, int $saleable, int $reorderLevel = 10, array $attributes = []): Medicine
{
    $medicine = Medicine::factory()->create(['organization_id' => $test->organization->id, 'name' => $name, 'reorder_level' => $reorderLevel, ...$attributes]);
    if ($saleable > 0) {
        stockBatch($medicine, $test->branch, $saleable, '2027-01-01');
    }

    return $medicine;
}

test('the status follows the reorder level at its boundaries; only expired stock is Out of Stock', function () {
    lowMedicine($this, 'At Level', 10);
    lowMedicine($this, 'Above Level', 11);
    lowMedicine($this, 'No Stock', 0);
    $expiredOnly = lowMedicine($this, 'Expired Only', 0);
    stockBatch($expiredOnly, $this->branch, 50, '2026-06-14');   // expired yesterday: never saleable

    $html = $this->get(route('alerts.low-stock'))->getContent();

    expect($html)->toMatch('/At Level.*?<strong>10<\/strong><\/td>\s*<td class="numeric">10<\/td>\s*<td><span class="badge-status warning">Low Stock<\/span><\/td>/s')
        ->toMatch('/No Stock.*?<strong>0<\/strong>.*?<span class="badge-status danger">Out of Stock<\/span>.*?<td>No valid batch<\/td>/s')
        ->toMatch('/Expired Only.*?<strong>0<\/strong>.*?<span class="badge-status danger">Out of Stock<\/span>/s')
        ->not->toContain('Above Level')
        ->toContain('<span>3 alerts</span>');
});

test('inactive medicines are never listed or counted', function () {
    lowMedicine($this, 'Inactive Low', 2, 10, ['status' => 'Inactive']);
    lowMedicine($this, 'Active Low', 2);

    $html = $this->get(route('alerts.low-stock'))->getContent();

    expect($html)->toContain('Active Low')->not->toContain('Inactive Low')
        ->toContain('<div><span>Low Stock Medicines</span><strong>1</strong><small>At or below reorder level</small></div>')
        ->toContain('<div><span>Out of Stock Medicines</span><strong>0</strong><small>No valid units available to sell</small></div>');
});

test('the frozen columns, the medicine line, the nearest valid expiry and the row buttons', function () {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Antibiotics']);
    $medicine = lowMedicine($this, 'Amoxi Caps', 0, 10, ['strength' => '250 mg', 'dosage_form' => 'Capsule', 'medicine_category_id' => $category->id]);
    stockBatch($medicine, $this->branch, 3, '2026-08-01');
    stockBatch($medicine, $this->branch, 2, '2026-07-01');
    lowMedicine($this, 'Plain Med', 1, 10, ['strength' => null, 'dosage_form' => 'Syrup']);

    $html = $this->get(route('alerts.low-stock'))->getContent();

    expect($html)->toContain('<tr><th>Medicine</th><th>Category</th><th class="numeric">Saleable Stock</th><th class="numeric">Reorder Level</th><th>Status</th><th>Nearest Valid Expiry</th><th class="table-actions">Actions</th></tr>')
        ->toContain('<td><strong>Amoxi Caps</strong><span class="medicine-secondary">250 mg · Capsule</span></td>')
        ->toContain('<td>Antibiotics</td>')
        ->toMatch('/Amoxi Caps.*?<strong>5<\/strong>.*?<td>01 Jul 2026<\/td>/s')
        ->toContain('<td><strong>Plain Med</strong><span class="medicine-secondary">Syrup</span></td>')
        ->toContain('<a class="btn btn-outline-primary btn-sm" href="'.route('medicines.show', $medicine).'" aria-label="View Amoxi Caps medicine"><i data-lucide="pill" aria-hidden="true"></i>Medicine</a>')
        ->toContain('<a class="btn btn-outline-primary btn-sm" href="'.route('stock.show', $medicine).'" aria-label="View Amoxi Caps stock"><i data-lucide="boxes" aria-hidden="true"></i>Stock</a>')
        ->not->toContain('Awareness only');
});

test('the heading, its text and the alert count sit inside the table card', function () {
    lowMedicine($this, 'Only One', 0);

    $html = $this->get(route('alerts.low-stock'))->getContent();

    expect($html)->toMatch('#<article class="app-card table-card alerts-table">\s*<div class="alerts-table-heading">\s*<div><h2>Medicines requiring attention</h2><p>Saleable stock is derived from valid, unexpired batches only\.</p></div>\s*<span>1 alert</span>\s*</div>\s*<div class="table-responsive">#');
});

test('search covers name, generic name and strength', function (string $search, string $found) {
    lowMedicine($this, 'Panadol Extra', 1, 10, ['generic_name' => 'Paracetamol', 'strength' => '500 mg']);
    lowMedicine($this, 'Coartem', 1, 10, ['generic_name' => 'Artemether', 'strength' => '20/120 mg']);

    $html = $this->get(route('alerts.low-stock', ['search' => $search]))->getContent();

    expect($html)->toContain($found)->and(substr_count($html, '<td><strong>'))->toBe(1);
})->with([
    'name' => ['panadol', 'Panadol Extra'],
    'generic name' => ['ARTEMETHER', 'Coartem'],
    'strength' => ['20/120', 'Coartem'],
]);

test('the category and status filters narrow the rows; the cards never change', function () {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Analgesics']);
    lowMedicine($this, 'Cat Low', 2, 10, ['medicine_category_id' => $category->id]);
    lowMedicine($this, 'Cat Out', 0, 10, ['medicine_category_id' => $category->id]);
    lowMedicine($this, 'Other Low', 2);

    $byCategory = $this->get(route('alerts.low-stock', ['category' => $category->id]))->getContent();
    $outOnly = $this->get(route('alerts.low-stock', ['status' => 'Out of Stock']))->getContent();
    $lowInCategory = $this->get(route('alerts.low-stock', ['status' => 'Low Stock', 'category' => $category->id]))->getContent();

    expect($byCategory)->toContain('Cat Low')->toContain('Cat Out')->not->toContain('Other Low')
        ->toContain('<option value="'.$category->id.'" selected>Analgesics</option>')
        ->and($outOnly)->toContain('Cat Out')->not->toContain('Cat Low')->not->toContain('Other Low')
        ->toContain('<option value="Out of Stock" selected>Out of Stock</option>')
        ->and($lowInCategory)->toContain('Cat Low')->not->toContain('Cat Out')->not->toContain('Other Low');

    foreach ([$byCategory, $outOnly, $lowInCategory] as $html) {
        expect($html)->toContain('<div><span>Low Stock Medicines</span><strong>2</strong>')->toContain('<div><span>Out of Stock Medicines</span><strong>1</strong>');
    }
});

test('Reset Filters shows only while a filter is active and returns to the plain list', function () {
    lowMedicine($this, 'Any Med', 0);

    expect($this->get(route('alerts.low-stock'))->getContent())->not->toContain('Reset Filters')
        ->and($this->get(route('alerts.low-stock', ['status' => 'Low Stock']))->getContent())
        ->toContain('<a class="btn btn-outline-primary" href="'.route('alerts.low-stock').'"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</a>');
});

test('Out of Stock first, then the lowest saleable stock, then the name, and the id breaks a full tie', function () {
    lowMedicine($this, 'Bravo Low', 5);
    lowMedicine($this, 'Alpha Low', 5);
    lowMedicine($this, 'Zulu Out', 0);
    lowMedicine($this, 'Charlie Low', 1);
    $twinA = lowMedicine($this, 'Twin', 3, 10, ['strength' => 'first']);
    $twinB = lowMedicine($this, 'Twin', 3, 10, ['strength' => 'second']);

    $this->get(route('alerts.low-stock'))->assertSeeInOrder(['Zulu Out', 'Charlie Low', 'Twin', 'first', 'Twin', 'second']);
    $this->get(route('alerts.low-stock', ['page' => 2]))->assertSeeInOrder(['Alpha Low', 'Bravo Low']);
    expect($twinA->id)->toBeLessThan($twinB->id);
});

test('four rows per page with the frozen numbered pager, and the filters kept on every page link', function () {
    foreach (range(1, 6) as $number) {
        lowMedicine($this, 'Out '.$number, 0);
    }

    $first = $this->get(route('alerts.low-stock', ['status' => 'Out of Stock']))->getContent();
    $second = $this->get(route('alerts.low-stock', ['status' => 'Out of Stock', 'page' => 2]))->getContent();

    expect(substr_count($first, '<td><strong>Out '))->toBe(4)
        ->and($first)->toContain('Showing 1–4 of 6 alerts')->toContain('<span>6 alerts</span>')
        ->toContain('href="'.e(route('alerts.low-stock', ['status' => 'Out of Stock', 'page' => 2])).'"')
        ->and($second)->toContain('Showing 5–6 of 6 alerts')->toContain('Out 5')->toContain('Out 6')->not->toContain('Out 1<');
});

test('a page past the end goes to the last page', function () {
    foreach (range(1, 5) as $number) {
        lowMedicine($this, 'Out '.$number, 0);
    }

    $this->get(route('alerts.low-stock', ['page' => 9]))->assertRedirect(route('alerts.low-stock', ['page' => 2]));
});

test('the empty states: healthy stock, and alerts hidden by the filters', function () {
    lowMedicine($this, 'Healthy', 50);

    expect($this->get(route('alerts.low-stock'))->getContent())
        ->toContain('<h2>Stock levels are healthy.</h2>')->toContain('No medicines currently require low-stock attention.')->toContain('<span>0 alerts</span>');

    lowMedicine($this, 'Low One', 1);

    expect($this->get(route('alerts.low-stock', ['search' => 'nothing like this']))->getContent())
        ->toContain('<h2>No low-stock alerts match these filters.</h2>')->toContain('Try another search or reset the filters.')
        ->not->toContain('Stock levels are healthy.');
});
