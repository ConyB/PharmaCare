<?php

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Support\ActiveBranch;
use Illuminate\Support\Carbon;

/*
 * The Stock Movement Report (L17B, plan D26): the scope's ledger rows that occurred in the period, the Stock Movements
 * page's search, all seven movement types, "In" / "Out" badges, a plain-text reference, no Action column; cards from the
 * scope and period (SALE and SALE_CANCELLED both count).
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('the frozen columns, newest first, 8 per page; a movement without batch, reference or user shows dashes and Unavailable', function (string $role) {
    [, $organization, $main] = signedInAs($role);
    periodReportFixture($organization, $main);

    $first = $this->get(route('reports.movements'))->assertOk()->getContent();

    expect($first)->toContain('<div><h1>Stock Movement Report</h1><p>Review the immutable inventory movement ledger.</p></div>')
        ->toContain('<tr><th>Date / Time</th><th>Medicine</th><th>Batch</th><th>Movement</th><th>Direction</th><th class="report-numeric">Quantity</th><th>Reference</th><th>User</th></tr>')
        ->toContain('<div><h2>Stock movement ledger</h2><p>Movement records are immutable audit entries created by receiving, sales, and controlled adjustments.</p></div>')
        ->toContain('<span>10 results</span>')
        ->toContain('<span class="badge-status success">In</span>')
        ->toContain('<span class="badge-status danger">Out</span>')
        // No reference link (D26) and no Action column: the table body has no link at all.
        ->and(preg_match('#<tbody>(.*?)</tbody>#s', $first, $body))->toBe(1)
        ->and($body[1])->not->toContain('<a ')
        ->and(tableRows($first))->toBe([
            ['15 Jun 2026 9:00 AM', 'Rec Movement Med', 'MV-Main Branch', 'Sale', 'Out', '2', 'REF-SALE', 'Rec Seller'],
            ['15 Jun 2026 12:00 AM', 'Rec Movement Med', 'MV-Main Branch', 'Sale Cancelled', 'In', '2', 'REF-SALE_CANCELLED', 'Rec Seller'],
            ['14 Jun 2026 11:59 PM', 'Rec Movement Med', 'MV-Main Branch', 'Purchase Receipt', 'In', '50', 'REF-PURCHASE_RECEIPT', 'Rec Receiver'],
            ['11 Jun 2026 10:00 AM', 'Rec Movement Med', '—', 'Adjustment In', 'In', '9', '—', 'Unavailable'],
            ['10 Jun 2026 12:00 PM', 'Rec Movement Med', 'MV-Main Branch', 'Sale', 'Out', '1', 'REF-SALE', 'Rec Seller'],
            ['09 Jun 2026 12:00 AM', 'Rec Movement Med', 'MV-Main Branch', 'Adjustment In', 'In', '5', 'REF-ADJUSTMENT_IN', 'Rec Seller'],
            ['08 Jun 2026 11:59 PM', 'Rec Movement Med', 'MV-Main Branch', 'Adjustment Out', 'Out', '3', 'REF-ADJUSTMENT_OUT', 'Rec Seller'],
            ['01 Jun 2026 12:00 AM', 'Rec Movement Med', 'MV-Main Branch', 'Expired Stock', 'Out', '4', 'REF-EXPIRED', 'Rec Seller'],
        ])
        ->and(tableRows($this->get(route('reports.movements', ['page' => 2]))->getContent()))->toBe([
            ['31 May 2026 11:59 PM', 'Rec Movement Med', 'MV-Main Branch', 'Damaged Stock', 'Out', '1', 'REF-DAMAGED', 'Rec Seller'],
            ['17 May 2026 12:00 AM', 'Rec Movement Med', 'MV-Main Branch', 'Sale', 'Out', '6', 'REF-SALE', 'Rec Cashier'],
        ]);
})->with(['admin', 'pharmacist']);

test('the cards: units In and Out (Sale and Sale Cancelled included) and the records; the filters never change them', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);
    $cards = fn (string $html): array => array_map(fn (string $label): string => statCardValue($html, $label), ['Stock In', 'Stock Out', 'Movement Records', 'Ledger Status']);

    $html = $this->get(route('reports.movements'))->getContent();

    // In: 2 (Sale Cancelled) + 50 + 9 + 5; Out: 2 + 1 + 3 + 4 + 1 + 6 (two Sales on 15 June and 10 June, one on 17 May).
    expect($cards($html))->toBe(['66', '17', '10', 'Read-only'])
        ->and($html)->toContain('<span class="stat-note">Immutable ledger entries</span>')
        ->toContain('<span class="stat-note">Filtered ledger records</span>')
        ->toContain('<span class="stat-note">No report actions alter stock</span>');

    foreach ([['search' => 'Rec Cashier'], ['type' => 'SALE']] as $query) {
        $filtered = $this->get(route('reports.movements', $query))->getContent();
        expect($cards($filtered))->toBe(['66', '17', '10', 'Read-only'])->and(listFooterTotal($filtered))->toBeLessThan(10);
    }
});

test('the filters: the Stock Movements page\'s search and the Movement Type', function (array $query, int $rows) {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);

    expect(count(rowsOfEveryPage('reports.movements', $query)))->toBe($rows);
})->with([
    'a medicine name' => [['search' => 'movement med'], 10],
    'a batch number (the movement without a batch is not found)' => [['search' => 'MV-Main'], 9],
    'a reference number' => [['search' => 'REF-SALE'], 4],
    'a user name' => [['search' => 'Rec Cashier'], 1],
    'Sale' => [['type' => 'SALE'], 3],
    'Sale Cancelled' => [['type' => 'SALE_CANCELLED'], 1],
    'Adjustment In' => [['type' => 'ADJUSTMENT_IN'], 2],
    'Damaged Stock' => [['type' => 'DAMAGED'], 1],
    'an unknown type is no filter' => [['type' => 'RETURN_IN'], 10],
    'all' => [['type' => 'all'], 10],
]);

test('the search finds a movement by the medicine\'s generic name', function () {
    [, $organization, $main] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Brand Name', 'generic_name' => 'Unusual Generic']);
    StockMovement::factory()->create(['medicine_batch_id' => stockBatch($medicine, $main, 5, '2027-01-01')->id, 'occurred_at' => '2026-06-15 09:00:00']);
    StockMovement::factory()->create(['medicine_batch_id' => stockBatch(Medicine::factory()->create(['organization_id' => $organization->id, 'generic_name' => 'Other']), $main, 5, '2027-01-01')->id, 'occurred_at' => '2026-06-15 09:00:00']);

    expect(array_column(rowsOfEveryPage('reports.movements', ['search' => 'unusual generic']), 1))->toBe(['Brand Name']);
});

test('the Movement Type select offers all seven types, labelled, in MovementType\'s order', function () {
    signedInAs('admin');

    $html = $this->get(route('reports.movements', ['type' => 'EXPIRED']))->getContent();
    $options = collect(MovementType::cases())->map(fn (MovementType $type): string => '<option value="'.$type->value.'"'.($type === MovementType::Expired ? ' selected' : '\s*').'>'.$type->label().'</option>')->implode('\s*');

    expect(MovementType::cases())->toHaveCount(7)
        ->and($html)->toMatch('#<label class="form-label" for="reportMovement">Movement Type</label>\s*<select id="reportMovement" class="form-select" name="type" data-auto-submit>\s*<option value="all">All Movement Types</option>\s*(?:<!--.*?-->\s*)?'.$options.'\s*</select>#s');
});

test('each period is whole Kampala days: from 00:00, up to the next day 00:00 (exclusive)', function (array $query, array $times) {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    expect(array_column(rowsOfEveryPage('reports.movements', $query), 0))->toBe($times);
})->with([
    'today: not yesterday 23:59:59' => [['period' => 'today'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM']],
    'last 7 days: from 9 June 00:00, not 8 June 23:59:59' => [['period' => 'last7'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM', '14 Jun 2026 11:59 PM', '11 Jun 2026 10:00 AM', '10 Jun 2026 12:00 PM', '09 Jun 2026 12:00 AM']],
    'this month: from 1 June 00:00, not 31 May 23:59:59' => [['period' => 'month'], ['15 Jun 2026 9:00 AM', '15 Jun 2026 12:00 AM', '14 Jun 2026 11:59 PM', '11 Jun 2026 10:00 AM', '10 Jun 2026 12:00 PM', '09 Jun 2026 12:00 AM', '08 Jun 2026 11:59 PM', '01 Jun 2026 12:00 AM']],
    'custom: both days whole' => [['period' => 'custom', 'from' => '2026-05-16', 'to' => '2026-05-31'], ['31 May 2026 11:59 PM', '17 May 2026 12:00 AM', '16 May 2026 11:59 PM']],
]);

test('an impossible custom range shows its message, no rows and zero cards', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.movements', ['period' => 'custom', 'from' => '1999-12-31']))->getContent();

    expect($html)->toContain('<p class="report-validation" role="alert">')
        ->toContain('No stock movements found for the selected period and scope.')
        ->and(tableRows($html))->toBe([])
        ->and(array_map(fn (string $label): string => statCardValue($html, $label), ['Stock In', 'Stock Out', 'Movement Records', 'Ledger Status']))->toBe(['0', '0', '0', 'Read-only']);
});

test('All Branches: the Branch column after Date / Time, the inactive branch marked, newest id first at the same time', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.movements', ['scope' => 'all', 'period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-10']))->getContent();

    expect($html)->toContain('<tr><th>Date / Time</th><th>Branch</th><th>Medicine</th>')
        ->and(tableRows($html))->toBe([
            ['10 Jun 2026 12:00 PM', 'Third Branch (Inactive)', 'Rec Movement Med', 'MV-Third Branch', 'Expired Stock', 'Out', '7', 'REF-EXPIRED', 'Rec Seller'],
            ['10 Jun 2026 12:00 PM', 'Second Branch', 'Rec Movement Med', 'MV-Second Branch', 'Sale', 'Out', '3', 'REF-SALE', 'Rec Seller'],
            ['10 Jun 2026 12:00 PM', 'Main Branch', 'Rec Movement Med', 'MV-Main Branch', 'Sale', 'Out', '1', 'REF-SALE', 'Rec Seller'],
        ])
        ->and(statCardValue($html, 'Stock Out'))->toBe('11');
});

test('the Administrator in another branch sees that branch\'s ledger', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = periodReportFixture($organization, $main);

    $html = $this->withSession([ActiveBranch::SESSION_KEY => $fixture['second']->id])->get(route('reports.movements'))->getContent();

    expect(array_column(tableRows($html), 2))->toBe(['MV-Second Branch', 'MV-Second Branch']);
});

test('another organization\'s movements never appear, in either scope', function () {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    foreach ([[], ['scope' => 'all'], ['scope' => 'all', 'search' => 'Rec']] as $query) {
        expect($this->get(route('reports.movements', $query))->getContent())->not->toContain('Rec Foreign Med');
    }
});

test('shortLabel() is the report\'s "In" / "Out"', function () {
    expect(MovementDirection::In->shortLabel())->toBe('In')->and(MovementDirection::Out->shortLabel())->toBe('Out');
});
