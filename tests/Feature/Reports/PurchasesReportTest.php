<?php

use App\Models\Purchase;
use App\Support\ActiveBranch;
use Illuminate\Support\Carbon;

/*
 * The Purchases Report (L17B, plan D26): the scope's purchases whose purchase date is in the period, the frozen report's
 * search (with the invoice number), the Supplier and Purchase Status filters, the frozen columns, cards from the scope and
 * period (Purchase Value from Received purchases only).
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** A Purchases Report row without its reference (a random factory number). */
function purchaseRowWithoutReference(array $row): array
{
    return array_slice($row, 1);
}

test('the frozen columns, newest purchase date first, 8 per page; Created / Received By is the receiver once received', function (string $role) {
    [, $organization, $main] = signedInAs($role);
    periodReportFixture($organization, $main);

    $first = $this->get(route('reports.purchases'))->assertOk()->getContent();

    expect($first)->toContain('<div><h1>Purchases Report</h1><p>Review procurement activity and historical purchase totals.</p></div>')
        ->toContain('<tr><th>Purchase Reference</th><th>Invoice Number</th><th>Date</th><th>Supplier</th><th>Status</th><th class="report-numeric">Total</th><th>Created / Received By</th><th class="table-actions">Action</th></tr>')
        ->toContain('<div><h2>Purchase activity</h2><p>Purchase totals are historical values; current supplier or medicine changes do not alter them.</p></div>')
        ->toContain('<span>9 results</span>')
        // The Purchases page's badges (Draft is info; deliberate difference from the frozen report's warning).
        ->toContain('<span class="badge-status info">Draft</span>')
        ->toContain('<span class="badge-status success">Received</span>')
        ->toContain('<span class="badge-status danger">Cancelled</span>')
        ->and(array_map('purchaseRowWithoutReference', tableRows($first)))->toBe([
            ['INV-REC-1', '15 Jun 2026', 'Rec Supplier', 'Draft', 'UGX 10,000', 'Rec Creator', 'View'],
            ['INV-REC-2', '14 Jun 2026', 'Rec Supplier', 'Received', 'UGX 20,000.50', 'Rec Receiver', 'View'],
            ['—', '10 Jun 2026', 'Rec Supplier', 'Draft', 'UGX 2,000', 'Rec Creator', 'View'],
            ['—', '10 Jun 2026', 'Rec Supplier', 'Received', 'UGX 1,000', 'Rec Receiver', 'View'],
            ['—', '09 Jun 2026', 'Rec Old Supplier', 'Received', 'UGX 30,000', 'Rec Receiver', 'View'],
            ['—', '08 Jun 2026', 'Rec Supplier', 'Cancelled', 'UGX 40,000', 'Rec Creator', 'View'],
            ['—', '01 Jun 2026', 'Rec Supplier', 'Received', 'UGX 15,000', 'Rec Receiver', 'View'],
            ['—', '31 May 2026', 'Rec Supplier', 'Draft', 'UGX 5,000', 'Rec Creator', 'View'],
        ])
        ->and(array_map('purchaseRowWithoutReference', tableRows($this->get(route('reports.purchases', ['page' => 2]))->getContent())))->toBe([
            ['—', '17 May 2026', 'Rec Supplier', 'Received', 'UGX 7,000', 'Rec Receiver', 'View'],
        ]);
})->with(['admin', 'pharmacist']);

test('the cards: every status counted, Purchase Value from Received purchases only; the filters never change them', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);
    $cards = fn (string $html): array => array_map(fn (string $label): string => statCardValue($html, $label), ['Total Purchases', 'Received Purchases', 'Purchase Value', 'Draft Purchases']);

    $html = $this->get(route('reports.purchases'))->getContent();

    // Received in Last 30 Days: 20,000.50 + 1,000 + 30,000 + 15,000 + 7,000; the Draft and Cancelled totals never count.
    expect($cards($html))->toBe(['9', '5', 'UGX 73,000.50', '3'])
        ->and($html)->toContain('<span class="stat-note">All statuses in selected period</span>')
        ->toContain('<span class="stat-note">Receipt transactions</span>')
        ->toContain('<span class="stat-note">Historical received purchase totals</span>')
        ->toContain('<span class="stat-note">Awaiting receiving</span>');

    foreach ([['search' => 'INV-REC-1'], ['status' => 'Draft'], ['supplier' => Purchase::query()->where('purchase_date', '2026-06-09')->value('supplier_id')]] as $query) {
        $filtered = $this->get(route('reports.purchases', $query))->getContent();
        expect($cards($filtered))->toBe(['9', '5', 'UGX 73,000.50', '3'])->and(listFooterTotal($filtered))->toBeLessThan(9);
    }
});

test('the filters: the frozen search (reference, invoice number, supplier), Supplier and Purchase Status', function (Closure $query, int $rows) {
    [, $organization, $main] = signedInAs('pharmacist');
    $fixture = periodReportFixture($organization, $main);

    expect(count(rowsOfEveryPage('reports.purchases', $query($fixture))))->toBe($rows);
})->with([
    'an invoice number (not searched by the Purchases list: deliberate difference)' => [fn () => ['search' => 'inv-rec-2'], 1],
    'every invoice number of the branch' => [fn () => ['search' => 'INV-REC'], 2],
    'a supplier name' => [fn () => ['search' => 'Old Supplier'], 1],
    'an Inactive supplier is offered and filters' => [fn (array $fixture) => ['supplier' => $fixture['oldSupplier']->id], 1],
    'Received' => [fn () => ['status' => 'Received'], 5],
    'Draft' => [fn () => ['status' => 'Draft'], 3],
    'Cancelled' => [fn () => ['status' => 'Cancelled'], 1],
    'an unknown supplier and status are no filter' => [fn () => ['supplier' => '999999', 'status' => 'Ordered'], 9],
    'all' => [fn () => ['supplier' => 'all', 'status' => 'all'], 9],
]);

test('the search finds a purchase by its reference', function () {
    [$admin, , $main] = signedInAs('admin');
    Purchase::factory()->create(['organization_id' => $admin->organization_id, 'branch_id' => $main->id, 'purchase_reference' => 'PUR-2026-123456']);
    Purchase::factory()->create(['organization_id' => $admin->organization_id, 'branch_id' => $main->id, 'purchase_reference' => 'PUR-2026-654321']);

    expect(array_column(rowsOfEveryPage('reports.purchases', ['search' => '123456']), 0))->toBe(['PUR-2026-123456']);
});

test('the toolbar: Supplier lists the organization\'s suppliers, Inactive included, and Purchase Status the frozen order', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = periodReportFixture($organization, $main);

    $html = $this->get(route('reports.purchases', ['supplier' => $fixture['oldSupplier']->id, 'status' => 'Draft']))->getContent();

    // The whole Supplier list: another organization's supplier (the fixture's foreign purchase has one) is never offered.
    expect($html)->toMatch('#<select id="reportSupplier" class="form-select" name="supplier" data-auto-submit>\s*<option value="all">All Suppliers</option>\s*<option value="'.$fixture['oldSupplier']->id.'" selected>Rec Old Supplier</option>\s*<option value="'.$fixture['supplier']->id.'"\s*>Rec Supplier</option>\s*</select>#')
        ->toMatch('#<label class="form-label" for="reportStatus">Purchase Status</label>\s*<select id="reportStatus" class="form-select" name="status" data-auto-submit>\s*<option value="all">All Statuses</option>\s*<option value="Received"\s*>Received</option>\s*<option value="Draft" selected>Draft</option>\s*<option value="Cancelled"\s*>Cancelled</option>#');
});

test('each period compares purchase dates (a DATE column) with whole days', function (array $query, array $dates) {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    expect(array_column(rowsOfEveryPage('reports.purchases', $query), 2))->toBe($dates);
})->with([
    'today' => [['period' => 'today'], ['15 Jun 2026']],
    'last 7 days: from 9 June, not 8 June' => [['period' => 'last7'], ['15 Jun 2026', '14 Jun 2026', '10 Jun 2026', '10 Jun 2026', '09 Jun 2026']],
    'this month: from 1 June, not 31 May' => [['period' => 'month'], ['15 Jun 2026', '14 Jun 2026', '10 Jun 2026', '10 Jun 2026', '09 Jun 2026', '08 Jun 2026', '01 Jun 2026']],
    'custom: both ends included' => [['period' => 'custom', 'from' => '2026-05-16', 'to' => '2026-05-31'], ['31 May 2026', '17 May 2026', '16 May 2026']],
    'custom: a single day' => [['period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-10'], ['10 Jun 2026', '10 Jun 2026']],
]);

test('an impossible custom range shows its message, no rows and zero cards', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.purchases', ['period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-01']))->getContent();

    expect($html)->toContain('<p class="report-validation" role="alert">Start date cannot be after end date.</p>')
        ->toContain('No purchases found for the selected period and scope.')
        ->and(tableRows($html))->toBe([])
        ->and(array_map(fn (string $label): string => statCardValue($html, $label), ['Total Purchases', 'Received Purchases', 'Purchase Value', 'Draft Purchases']))->toBe(['0', '0', 'UGX 0', '0']);
});

test('All Branches: the Branch column after Date, the inactive branch marked, View only on the active branch\'s rows', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.purchases', ['scope' => 'all', 'period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-10']))->getContent();
    $mainIds = Purchase::query()->where('branch_id', $main->id)->where('purchase_date', '2026-06-10')->orderByDesc('id')->pluck('id');

    expect($html)->toContain('<tr><th>Purchase Reference</th><th>Invoice Number</th><th>Date</th><th>Branch</th><th>Supplier</th>')
        // Newest id first on the same date (the Purchases list's order); the Third branch's was created last.
        ->and(array_map(fn (array $row): array => [$row[3], $row[8]], tableRows($html)))->toBe([
            ['Third Branch (Inactive)', 'Branch-aware'],
            ['Second Branch', 'Branch-aware'],
            ['Main Branch', 'View'],
            ['Main Branch', 'View'],
        ]);
    foreach ($mainIds as $id) {
        expect($html)->toContain('href="'.route('purchases.show', $id).'"');
    }
    // The rows are whole purchases rows, so the View link's PurchasePolicy::view() (organization_id) lets it open.
    $this->get(route('purchases.show', $mainIds[0]))->assertOk();
});

test('the View link opens Purchase Details for the pharmacist too', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);
    $draft = Purchase::query()->where('branch_id', $main->id)->where('purchase_date', '2026-06-15')->sole();

    expect($this->get(route('reports.purchases', ['period' => 'today']))->getContent())->toContain('href="'.route('purchases.show', $draft).'" aria-label="View purchase '.$draft->purchase_reference.'"');
    $this->get(route('purchases.show', $draft))->assertOk();
});

test('the Administrator in another branch sees that branch\'s purchases with View', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = periodReportFixture($organization, $main);

    $html = $this->withSession([ActiveBranch::SESSION_KEY => $fixture['second']->id])->get(route('reports.purchases', ['scope' => 'all', 'search' => 'INV-SECOND']))->getContent();

    expect(array_map(fn (array $row): array => [$row[3], $row[8]], tableRows($html)))->toBe([['Second Branch', 'View']]);
});

test('another organization\'s purchases never appear, in either scope', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    foreach ([[], ['scope' => 'all'], ['scope' => 'all', 'search' => 'INV-REC']] as $query) {
        expect($this->get(route('reports.purchases', $query))->getContent())->not->toContain('INV-REC-FOREIGN')->not->toContain('99,999');
    }
});
