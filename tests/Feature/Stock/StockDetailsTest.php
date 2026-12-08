<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** A medicine of the signed-in user's organization. */
function detailsMedicine(Medicine|array $attributes = []): Medicine
{
    return Medicine::factory()->create(['organization_id' => auth()->user()->organization_id, 'reorder_level' => 10, ...$attributes]);
}

/** The batch table body of Stock Details. */
function batchTable(string $html): string
{
    $start = strpos($html, '<h2 class="h6">Batch Visibility</h2>');

    return substr($html, $start, strpos($html, '</table>', $start) - $start);
}

test('the page shows the frozen header, the summary aside and the expired units note', function () {
    [, $organization, $branch] = signedInAs('pharmacist');
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id, 'name' => 'Pain Relief']);
    $medicine = detailsMedicine(['name' => 'Panadol', 'medicine_category_id' => $category->id, 'reorder_level' => 12]);
    stockBatch($medicine, $branch, 20, '2026-09-01');
    stockBatch($medicine, $branch, 5, '2026-06-01');    // expired
    stockBatch($medicine, $branch, 0, '2026-08-01');    // depleted

    $html = $this->get(route('stock.show', $medicine))->assertOk()
        ->assertSee('Current Stock | ', false)
        ->assertSee('Panadol — Stock Details')
        ->assertSee('Batch visibility for Main Branch.')
        ->assertSee('href="'.route('stock.index').'"', false)
        ->assertSee('Back to Current Stock')
        ->getContent();

    expect($html)->toContain('<span>Branch</span><strong>Main Branch</strong>')
        ->toContain('<span>Category</span><strong>Pain Relief</strong>')
        ->toContain('<span>Saleable Stock</span><strong>20</strong>')
        ->toContain('<span>Physical Remaining Quantity</span><strong>25</strong>')
        ->toContain('<span>Reorder Level</span><strong>12</strong>')
        ->toContain('<span>Stock Status</span><strong><span class="badge-status success">In Stock</span></strong>')
        ->toContain('<span>Number of Batches</span><strong>3</strong>')
        ->toContain('<span>Nearest Valid Expiry</span><strong>01 Sep 2026</strong>')
        ->toContain('<p class="stock-note">5 expired units excluded from saleable stock.</p>')
        ->toContain('href="'.route('medicines.show', $medicine).'">View Medicine</a>');
});

test('the note is singular for one expired unit and absent when nothing has expired', function () {
    [, , $branch] = signedInAs('admin');
    $one = detailsMedicine();
    stockBatch($one, $branch, 1, '2026-06-14');
    $none = detailsMedicine();
    stockBatch($none, $branch, 4, '2027-01-01');

    $this->get(route('stock.show', $one))->assertSee('1 expired unit excluded from saleable stock.');
    $this->get(route('stock.show', $none))->assertDontSee('excluded from saleable stock');
});

test('batches are in the frozen order, expiry first and the id breaking ties, with their status and availability', function () {
    [, , $branch] = signedInAs('admin');
    $medicine = detailsMedicine();
    stockBatch($medicine, $branch, 3, '2026-09-01', ['batch_number' => 'LATE']);
    stockBatch($medicine, $branch, 0, '2026-06-15', ['batch_number' => 'TODAY-B']);
    stockBatch($medicine, $branch, 2, '2026-06-14', ['batch_number' => 'EXPIRED']);
    stockBatch($medicine, $branch, 4, '2026-06-15', ['batch_number' => 'TODAY-C']);

    $table = batchTable($this->get(route('stock.show', $medicine))->getContent());

    expect($table)->toMatch('/EXPIRED.*TODAY-B.*TODAY-C.*LATE/s')
        ->and(substr_count($table, '<span class="badge-status danger">Expired</span>'))->toBe(1)
        ->and(substr_count($table, '<span class="badge-status warning">Expiring Soon</span>'))->toBe(2)
        ->and(substr_count($table, '<span class="badge-status success">Safe</span>'))->toBe(1)
        ->and(substr_count($table, '<span class="badge-status neutral">Depleted</span>'))->toBe(1)
        ->and(substr_count($table, '<span class="badge-status success">Available</span>'))->toBe(3);
});

test('a medicine without batches in this branch shows the frozen empty text', function (string $role, int $columns) {
    signedInAs($role);
    $medicine = detailsMedicine();

    $this->get(route('stock.show', $medicine))->assertOk()
        ->assertSee('<td colspan="'.$columns.'" class="text-center py-4 text-secondary">No stock batches have been recorded for this medicine at this branch.</td>', false)
        ->assertSee('<span>Saleable Stock</span><strong>0</strong>', false)
        ->assertSee('<span>Nearest Valid Expiry</span><strong>—</strong>', false)
        ->assertSee('<span class="badge-status danger">Out of Stock</span>', false);
})->with([
    'administrator' => ['admin', 9],
    'cashier' => ['cashier', 6],
]);

test('the receiving and cost details are in the HTML for the administrator and the pharmacist, and absent for the cashier', function (string $role, bool $sees) {
    [, $organization, $branch] = signedInAs($role);
    $medicine = detailsMedicine();
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Visible Supplier Ltd']);
    $purchase = Purchase::factory()->withItems([[777, '4321.50']])->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'supplier_id' => $supplier->id]);
    stockBatch($medicine, $branch, 500, '2027-01-01', [
        'quantity_received' => 777, 'purchase_cost' => '4321.50', 'received_date' => '2026-03-03', 'manufacture_date' => '2025-02-02',
        'supplier_id' => $supplier->id, 'purchase_item_id' => $purchase->items()->first()->id,
    ]);

    $html = $this->get(route('stock.show', $medicine))->assertOk()->getContent();

    // The received quantity is looked for in its own cell and modal line: a bare "777" also matched random factory
    // names ("Sample Medicine 47771") and the CSRF token, which failed the Cashier's case now and then (F3).
    foreach (['Quantity Received', 'Received Date', 'Purchase Cost', '<td class="numeric">777</td>', '<dt>Quantity Received</dt><dd>777</dd>', '03 Mar 2026', 'Manufacture Date', '02 Feb 2025', 'Visible Supplier Ltd', $purchase->purchase_reference, 'UGX 4,321.50'] as $value) {
        expect(str_contains($html, $value))->toBe($sees, $value);
    }
    // Everyone sees the rest of the batch.
    expect($html)->toContain('<dt>Quantity Remaining</dt><dd>500</dd>')->toContain('<dt>Saleability</dt>');
})->with([
    'administrator' => ['admin', true],
    'pharmacist' => ['pharmacist', true],
    'cashier' => ['cashier', false],
]);

test('the batch modal follows the frozen fields, with a dash for a batch without supplier, purchase or manufacture date', function () {
    [, , $branch] = signedInAs('admin');
    $medicine = detailsMedicine(['name' => 'Amoxil']);
    $batch = stockBatch($medicine, $branch, 6, '2026-06-20', ['batch_number' => 'LOT-9', 'quantity_received' => 10, 'received_date' => '2026-05-01']);

    $html = $this->get(route('stock.show', $medicine))->getContent();
    $modal = substr($html, strpos($html, 'id="batch-'.$batch->id.'"'));

    expect($html)->toContain('data-bs-target="#batch-'.$batch->id.'"')
        ->and($modal)->toContain('<h2 class="modal-title h5" id="batch-'.$batch->id.'-title">Batch Details</h2>')
        ->toContain('<p class="small text-secondary mb-3">Amoxil · LOT-9</p>')
        ->toMatch('/<dt>Medicine<\/dt><dd>Amoxil<\/dd>.*<dt>Batch Number<\/dt><dd>LOT-9<\/dd>.*<dt>Branch<\/dt><dd>Main Branch<\/dd>.*<dt>Quantity Received<\/dt><dd>10<\/dd>.*<dt>Received Date<\/dt><dd>01 May 2026<\/dd>.*<dt>Manufacture Date<\/dt><dd>—<\/dd>.*<dt>Quantity Remaining<\/dt><dd>6<\/dd>.*<dt>Expiry Date<\/dt><dd>20 Jun 2026<\/dd>.*Expiring Soon.*Available.*>Saleable<.*<dt>Supplier<\/dt><dd>—<\/dd>.*<dt>Purchase Reference<\/dt><dd>—<\/dd>.*<dt>Purchase Cost<\/dt><dd>UGX 1,000<\/dd>/s');
});

test('saleability needs stock, no expiry and an active medicine', function () {
    [, , $branch] = signedInAs('pharmacist');
    $active = detailsMedicine();
    $inactive = detailsMedicine(['status' => 'Inactive']);
    $good = stockBatch($active, $branch, 3, '2026-06-15');
    $expired = stockBatch($active, $branch, 3, '2026-06-14');
    $onInactive = stockBatch($inactive, $branch, 3, '2027-01-01');

    $saleability = function (string $html, int $batchId): string {
        $modal = substr($html, strpos($html, 'id="batch-'.$batchId.'"'));
        preg_match('/<dt>Saleability<\/dt><dd><span class="badge-status (\w+)">([^<]+)</', $modal, $match);

        return $match[1].' '.$match[2];
    };
    $activeHtml = $this->get(route('stock.show', $active))->getContent();

    expect($saleability($activeHtml, $good->id))->toBe('success Saleable')
        ->and($saleability($activeHtml, $expired->id))->toBe('danger Not Saleable')
        ->and($saleability($this->get(route('stock.show', $inactive))->getContent(), $onInactive->id))->toBe('danger Not Saleable');
});

test('10 batches per page with the numbered pager; the summary always covers every batch', function () {
    [, , $branch] = signedInAs('admin');
    $medicine = detailsMedicine();
    foreach (range(1, 12) as $day) {
        stockBatch($medicine, $branch, 1, '2027-01-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT), ['batch_number' => 'B'.str_pad((string) $day, 2, '0', STR_PAD_LEFT)]);
    }

    $first = $this->get(route('stock.show', $medicine))->getContent();
    expect(batchTable($first))->toContain('B10')->not->toContain('B11')
        ->and($first)->toContain('Showing 1–10 of 12 batches')->toContain('aria-label="Page 2"')
        ->toContain('<span>Number of Batches</span><strong>12</strong>')->toContain('<span>Saleable Stock</span><strong>12</strong>')
        ->and(substr_count($first, 'class="modal fade" id="batch-'))->toBe(10);

    expect(batchTable($this->get(route('stock.show', [$medicine, 'page' => 2]))->getContent()))->toContain('B11')->toContain('B12')->not->toContain('B10');
    $this->get(route('stock.show', [$medicine, 'page' => 7]))->assertRedirect(route('stock.show', [$medicine, 'page' => 2]));
});

test('a single page of batches has no pager, as frozen', function () {
    [, , $branch] = signedInAs('admin');
    $medicine = detailsMedicine();
    stockBatch($medicine, $branch, 1, '2027-01-01');

    $this->get(route('stock.show', $medicine))->assertDontSee('table-footer', false);
});

test('another branch batches never appear in a row, a modal or a figure', function () {
    [, $organization, $branch] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = detailsMedicine();
    stockBatch($medicine, $branch, 2, '2027-01-01', ['batch_number' => 'MINE']);
    $theirs = stockBatch($medicine, $other, 90, '2027-01-01', ['batch_number' => 'THEIRS']);

    $this->get(route('stock.show', $medicine))
        ->assertSee('MINE')->assertDontSee('THEIRS')->assertDontSee('id="batch-'.$theirs->id.'"', false)
        ->assertSee('<span>Physical Remaining Quantity</span><strong>2</strong>', false);
});

test('batch numbers and names are escaped in the table and the modal', function () {
    [, , $branch] = signedInAs('admin');
    $medicine = detailsMedicine(['name' => '<b>Bold</b>']);
    stockBatch($medicine, $branch, 2, '2027-01-01', ['batch_number' => '<script>x</script>']);

    $this->get(route('stock.show', $medicine))
        ->assertDontSee('<script>x</script>', false)->assertDontSee('<b>Bold</b>', false)
        ->assertSee('&lt;script&gt;x&lt;/script&gt;', false);
});

test('malformed page numbers are no server error', function (string $query) {
    [, , $branch] = signedInAs('admin');
    $medicine = detailsMedicine();
    stockBatch($medicine, $branch, 2, '2027-01-01');

    $this->get('/stock/'.$medicine->id.'?'.$query)->assertOk();
})->with(['page[]=2', 'page=99999999999999999999999', 'page=%FF']);

test('the page runs the same number of queries for one batch and for five', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = detailsMedicine();
    $purchase = Purchase::factory()->withItems([[5, '10.00']])->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);
    $line = ['supplier_id' => $purchase->supplier_id, 'purchase_item_id' => $purchase->items()->first()->id];
    stockBatch($medicine, $branch, 1, '2027-01-01', $line);
    $this->get(route('stock.show', $medicine));
    DB::enableQueryLog();
    $this->get(route('stock.show', $medicine));
    $one = count(DB::getQueryLog());

    foreach (range(1, 4) as $ignored) {
        stockBatch($medicine, $branch, 1, '2027-01-01', $line);
    }
    DB::flushQueryLog();
    $this->get(route('stock.show', $medicine));

    expect(count(DB::getQueryLog()))->toBe($one);
});
