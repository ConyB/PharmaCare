<?php

use App\Enums\ExpiryStatus;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineCategory;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Support\CurrentStock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala; 30 warning days by default: last day 15 July
    [, $this->organization, $this->branch] = signedInAs('pharmacist');
});

/**
 * A medicine of the signed-in organization.
 *
 * @param  array<string, mixed>  $attributes
 */
function expiryMedicine(object $test, string $name, array $attributes = []): Medicine
{
    return Medicine::factory()->create(['organization_id' => $test->organization->id, 'name' => $name, ...$attributes]);
}

test('expired yesterday, expiring today and on the last warning day are listed; the next day and depleted batches are not', function () {
    $medicine = expiryMedicine($this, 'Boundary Med');
    stockBatch($medicine, $this->branch, 2, '2026-06-14', ['batch_number' => 'YESTERDAY']);
    stockBatch($medicine, $this->branch, 3, '2026-06-15', ['batch_number' => 'TODAY']);
    stockBatch($medicine, $this->branch, 4, '2026-07-15', ['batch_number' => 'LAST-DAY']);
    stockBatch($medicine, $this->branch, 5, '2026-07-16', ['batch_number' => 'SAFE-DAY']);
    stockBatch($medicine, $this->branch, 0, '2026-06-01', ['batch_number' => 'DEPLETED-OLD']);
    stockBatch($medicine, $this->branch, 0, '2026-06-20', ['batch_number' => 'DEPLETED-SOON']);

    $html = $this->get(route('alerts.expiry'))->getContent();

    expect($html)->toMatch('/YESTERDAY.*?<span class="badge-status danger">Expired<\/span>/s')
        ->toMatch('/TODAY.*?<span class="badge-status warning">Expiring Soon<\/span>/s')
        ->toMatch('/LAST-DAY.*?<span class="badge-status warning">Expiring Soon<\/span>/s')
        ->not->toContain('SAFE-DAY')->not->toContain('DEPLETED-OLD')->not->toContain('DEPLETED-SOON')
        ->toContain('<span>3 alerts</span>');
});

test('an inactive medicine\'s expired and expiring batches are listed (they still need writing off)', function () {
    $inactive = expiryMedicine($this, 'Retired Med', ['status' => 'Inactive']);
    stockBatch($inactive, $this->branch, 7, '2026-06-01', ['batch_number' => 'RETIRED-OLD']);

    $this->get(route('alerts.expiry'))->assertSee('RETIRED-OLD')->assertSee('Retired Med');
});

test('a batch written off as Expired (L11B) to 0 leaves the list and the cards', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Written Off Med']);
    $batch = stockBatch($medicine, $branch, 6, '2026-06-10', ['batch_number' => 'WO-1', 'quantity_received' => 6]);

    expect($this->get(route('alerts.expiry'))->getContent())->toContain('WO-1')->toContain('<div><span>Expired Batches</span><strong>1</strong>');

    $this->post(route('stock.adjustments.store', $medicine), stockAdjustPayload($batch, 'EXPIRED', 6, ['notes' => '']))->assertSessionHas('toast.type', 'success');

    expect($batch->fresh()->quantity_remaining)->toBe(0)
        ->and($this->get(route('alerts.expiry'))->getContent())->not->toContain('<span class="reference">WO-1</span>')
        ->toContain('<div><span>Expired Batches</span><strong>0</strong>')->toContain('<div><span>Units at Risk</span><strong>0</strong>')
        ->toContain('<h2>No expiry alerts at the moment.</h2>');
});

test('the days label, under the date and again in Days to Expiry, as frozen', function (string $expiry, string $label, string $class) {
    stockBatch(expiryMedicine($this, 'Label Med'), $this->branch, 5, $expiry, ['batch_number' => 'LBL-1']);

    $date = Carbon::parse($expiry)->format('d M Y');

    expect($this->get(route('alerts.expiry'))->getContent())
        ->toContain('<td>'.$date.'<span class="alerts-days '.$class.'">'.$label.'</span></td>')
        ->toContain('<td>'.$label.'</td>');
})->with([
    'three days ago' => ['2026-06-12', 'Expired 3 days ago', 'danger'],
    'one day ago' => ['2026-06-14', 'Expired 1 day ago', 'danger'],
    'today' => ['2026-06-15', 'Expires today', ''],
    'tomorrow' => ['2026-06-16', 'Expires in 1 day', ''],
    'in two days' => ['2026-06-17', 'Expires in 2 days', ''],
]);

test('the frozen columns, the medicine line and the three row buttons: Batch, Medicine, Stock', function () {
    $medicine = expiryMedicine($this, 'Amoxi Caps', ['strength' => '250 mg', 'dosage_form' => 'Capsule']);
    $batch = stockBatch($medicine, $this->branch, 12, '2026-06-20', ['batch_number' => 'AMX-7']);

    $html = $this->get(route('alerts.expiry'))->getContent();

    expect($html)->toContain('<tr><th>Medicine</th><th>Batch Number</th><th class="numeric">Quantity Remaining</th><th>Expiry Date</th><th>Days to Expiry</th><th>Expiry Status</th><th class="table-actions">Actions</th></tr>')
        ->toContain('<td><strong>Amoxi Caps</strong><span class="medicine-secondary">250 mg · Capsule</span></td>')
        ->toContain('<td><span class="reference">AMX-7</span></td>')
        ->toContain('<td class="numeric"><strong>12</strong></td>')
        ->toMatch('#<span class="alert-row-actions">\s*'
            .preg_quote('<button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#batch-'.$batch->id.'" aria-label="View batch AMX-7"><i data-lucide="boxes" aria-hidden="true"></i>Batch</button>', '#').'\s*'
            .preg_quote('<a class="btn btn-outline-primary btn-sm" href="'.route('medicines.show', $medicine).'" aria-label="View Amoxi Caps"><i data-lucide="pill" aria-hidden="true"></i>Medicine</a>', '#').'\s*'
            .preg_quote('<a class="btn btn-outline-primary btn-sm" href="'.route('stock.show', $medicine).'" aria-label="View Amoxi Caps stock"><i data-lucide="boxes" aria-hidden="true"></i>Stock</a>', '#').'#')
        ->toMatch('#<article class="app-card table-card alerts-table">\s*<div class="alerts-table-heading">\s*<div><h2>Batches requiring expiry review</h2><p>Expiry status is derived from batch expiry date and the shared warning threshold\.</p></div>\s*<span>1 alert</span>#')
        ->not->toContain('Awareness only');
});

test('each row has its Batch Details modal with the receiving details for the staff, and the queries do not grow with the rows', function () {
    $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Modal Supplier']);
    $medicine = expiryMedicine($this, 'Modal Med');
    $batch = stockBatch($medicine, $this->branch, 5, '2026-06-20', ['batch_number' => 'MOD-1', 'purchase_cost' => '450.00', 'supplier_id' => $supplier->id]);

    // The first request of a test also loads the signed-in user's role, organization and branch; warm up first.
    $html = $this->get(route('alerts.expiry'))->getContent();
    $one = statementsOf(fn () => $this->get(route('alerts.expiry'))->assertOk());

    expect($html)->toContain('id="batch-'.$batch->id.'"')->toContain('Modal Med · MOD-1')
        ->toContain('<dt>Supplier</dt><dd>Modal Supplier</dd>')
        ->toContain('<dt>Purchase Cost</dt><dd>UGX 450</dd>')->toContain('<dt>Saleability</dt>');

    foreach (range(2, 6) as $number) {
        stockBatch(expiryMedicine($this, 'Modal Med '.$number), $this->branch, 5, '2026-06-2'.$number, ['supplier_id' => Supplier::factory()->create(['organization_id' => $this->organization->id])->id]);
    }
    $four = statementsOf(fn () => $this->get(route('alerts.expiry'))->assertOk());

    expect(substr_count($this->get(route('alerts.expiry'))->getContent(), 'class="modal fade" id="batch-'))->toBe(4)
        ->and(count($four))->toBe(count($one));
});

test('search covers medicine name, generic name and batch number', function (string $search, string $found) {
    stockBatch(expiryMedicine($this, 'Panadol Extra', ['generic_name' => 'Paracetamol']), $this->branch, 5, '2026-06-20', ['batch_number' => 'PAN-001']);
    stockBatch(expiryMedicine($this, 'Coartem', ['generic_name' => 'Artemether']), $this->branch, 5, '2026-06-21', ['batch_number' => 'COA-777']);

    $html = $this->get(route('alerts.expiry', ['search' => $search]))->getContent();

    expect($html)->toContain($found)->and(substr_count($html, '<span class="reference">'))->toBe(1);
})->with([
    'name' => ['panadol', 'PAN-001'],
    'generic name' => ['ARTEMETHER', 'COA-777'],
    'batch number' => ['coa-7', 'COA-777'],
]);

test('the category and status filters narrow the rows; the cards never change', function () {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Vaccines']);
    $inCategory = expiryMedicine($this, 'Cat Med', ['medicine_category_id' => $category->id]);
    stockBatch($inCategory, $this->branch, 2, '2026-06-01', ['batch_number' => 'CAT-OLD']);
    stockBatch($inCategory, $this->branch, 3, '2026-06-20', ['batch_number' => 'CAT-SOON']);
    stockBatch(expiryMedicine($this, 'Other Med'), $this->branch, 4, '2026-06-20', ['batch_number' => 'OTHER-SOON']);

    $byCategory = $this->get(route('alerts.expiry', ['category' => $category->id]))->getContent();
    $expired = $this->get(route('alerts.expiry', ['status' => 'Expired']))->getContent();
    $soonInCategory = $this->get(route('alerts.expiry', ['status' => 'Expiring Soon', 'category' => $category->id]))->getContent();

    expect($byCategory)->toContain('CAT-OLD')->toContain('CAT-SOON')->not->toContain('OTHER-SOON')
        ->and($expired)->toContain('CAT-OLD')->not->toContain('CAT-SOON')->not->toContain('OTHER-SOON')
        ->toContain('<option value="Expired" selected>Expired</option>')
        ->and($soonInCategory)->toContain('CAT-SOON')->not->toContain('CAT-OLD')->not->toContain('OTHER-SOON');

    foreach ([$byCategory, $expired, $soonInCategory] as $html) {
        expect($html)->toContain('<div><span>Expired Batches</span><strong>1</strong>')
            ->toContain('<div><span>Expiring Soon</span><strong>2</strong>')
            ->toContain('<div><span>Units at Risk</span><strong>9</strong>');
    }
});

test('Expired first, then the earliest expiry, and the id breaks a tie', function () {
    $medicine = expiryMedicine($this, 'Order Med');
    stockBatch($medicine, $this->branch, 1, '2026-06-20', ['batch_number' => 'SOON-20']);
    stockBatch($medicine, $this->branch, 1, '2026-06-15', ['batch_number' => 'TODAY-15']);
    stockBatch($medicine, $this->branch, 1, '2026-06-14', ['batch_number' => 'OLD-14']);
    stockBatch($medicine, $this->branch, 1, '2026-05-01', ['batch_number' => 'OLD-01']);
    $twinA = stockBatch($medicine, $this->branch, 1, '2026-06-18', ['batch_number' => 'TWIN-A']);
    $twinB = stockBatch($medicine, $this->branch, 1, '2026-06-18', ['batch_number' => 'TWIN-B']);

    $this->get(route('alerts.expiry'))->assertSeeInOrder(['OLD-01', 'OLD-14', 'TODAY-15', 'TWIN-A']);
    $this->get(route('alerts.expiry', ['page' => 2]))->assertSeeInOrder(['TWIN-B', 'SOON-20']);
    expect($twinA->id)->toBeLessThan($twinB->id);
});

test('four rows per page, the frozen numbered pager, a page past the end goes to the last page', function () {
    $medicine = expiryMedicine($this, 'Paged Med');
    foreach (range(1, 6) as $number) {
        stockBatch($medicine, $this->branch, 1, '2026-06-0'.$number, ['batch_number' => 'PG-'.$number]);
    }

    $first = $this->get(route('alerts.expiry', ['status' => 'Expired']))->getContent();

    expect(substr_count($first, '<span class="reference">'))->toBe(4)
        ->and($first)->toContain('Showing 1–4 of 6 alerts')
        ->toContain('href="'.e(route('alerts.expiry', ['status' => 'Expired', 'page' => 2])).'"')
        ->and($this->get(route('alerts.expiry', ['status' => 'Expired', 'page' => 2]))->getContent())->toContain('Showing 5–6 of 6 alerts')->toContain('PG-6');

    $this->get(route('alerts.expiry', ['status' => 'Expired', 'page' => 7]))->assertRedirect(route('alerts.expiry', ['status' => 'Expired', 'page' => 2]));
});

test('the empty states: no expiry alert at all, and alerts hidden by the filters', function () {
    stockBatch(expiryMedicine($this, 'Safe Med'), $this->branch, 9, '2027-01-01');

    expect($this->get(route('alerts.expiry'))->getContent())
        ->toContain('<h2>No expiry alerts at the moment.</h2>')->toContain('No batches are expired or within the configured warning period.');

    stockBatch(expiryMedicine($this, 'Soon Med'), $this->branch, 9, '2026-06-20');

    expect($this->get(route('alerts.expiry', ['status' => 'Expired']))->getContent())
        ->toContain('<h2>No expiry alerts match these filters.</h2>')->toContain('Try another search or reset the filters.');
});

test('the warning days come from system_settings: a longer period lists more batches', function () {
    stockBatch(expiryMedicine($this, 'Day 40 Med'), $this->branch, 5, '2026-07-25', ['batch_number' => 'DAY-40']);

    expect($this->get(route('alerts.expiry'))->getContent())->not->toContain('DAY-40');

    SystemSetting::factory()->create(['organization_id' => $this->organization->id, 'expiry_warning_days' => 45]);

    expect($this->get(route('alerts.expiry'))->getContent())->toContain('DAY-40')
        ->toContain('<div><span>Expiring Soon</span><strong>1</strong>')
        ->toContain('<div><span>Units at Risk</span><strong>5</strong>');
});

test('the expiry list helper never lists a Safe batch, even when asked for Safe', function () {
    stockBatch(expiryMedicine($this, 'Safe Helper'), $this->branch, 5, '2027-01-01');

    $stock = new CurrentStock($this->organization->id, $this->branch, CarbonImmutable::today(), 30);

    expect($stock->expiryAlerts(ExpiryStatus::Safe)->count())->toBe(0)
        ->and($stock->expiryAlerts()->count())->toBe(0)
        ->and(MedicineBatch::query()->count())->toBe(1);
});
