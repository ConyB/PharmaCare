<?php

use App\Models\MedicineBatch;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala; no settings row: 30 warning days (until 15 Jul)
});

/** A report row without the batch number (the fixture's batch numbers come from the factory): the fifth cell from the end. */
function withoutBatchNumber(array $row): array
{
    unset($row[count($row) - 5]);

    return array_values($row);
}

test('Current Branch lists the branch\'s expired and expiring batches with stock, Expired first, 8 per page', function (string $role) {
    [, $organization, $main] = signedInAs($role);
    reportFixture($organization, $main);

    $html = $this->get(route('reports.expiry'))->assertOk()->getContent();
    $rows = array_map('withoutBatchNumber', rowsOfEveryPage('reports.expiry'));

    expect($html)->toContain('<div><h1>Expiry Report</h1><p>Review batch-level expiry risk and remaining units.</p></div>')
        ->toContain('<tr><th>Medicine</th><th>Batch Number</th><th class="report-numeric">Quantity Remaining</th><th>Expiry Date</th><th>Days to Expiry</th><th>Status</th></tr>')
        ->toContain('<h2>Batches requiring expiry review</h2><p>Expiry is batch-specific. Safe batches are excluded from this alert report.</p>')
        ->toContain('<span>24 results</span>')->toContain('Showing 1–8 of 24 records')
        ->toContain('<label class="form-label" for="reportStatus">Expiry Status</label>')
        ->toMatch('#<option value="all">All Alerts</option>\s*<option value="Expired"\s*>Expired</option>\s*<option value="Expiring Soon"\s*>Expiring Soon</option>\s*</select>#')
        ->not->toContain('Rec Foreign');

    // Rec Para's safe batch (2027) and its depleted one are never alerts; Rec Old is Inactive and still listed.
    expect($rows)->toBe([
        ['Rec Old', '4', '01 Jun 2026', 'Expired 14 days ago', 'Expired'],
        ['Rec Bulk A', '1', '10 Jun 2026', 'Expired 5 days ago', 'Expired'],
        ['Rec Bulk B', '2', '10 Jun 2026', 'Expired 5 days ago', 'Expired'],
        ['Rec Bulk C', '3', '11 Jun 2026', 'Expired 4 days ago', 'Expired'],
        ['Rec Bulk D', '4', '11 Jun 2026', 'Expired 4 days ago', 'Expired'],
        ['Rec Bulk E', '5', '12 Jun 2026', 'Expired 3 days ago', 'Expired'],
        ['Rec Bulk F', '6', '12 Jun 2026', 'Expired 3 days ago', 'Expired'],
        ['Rec Bulk G', '7', '13 Jun 2026', 'Expired 2 days ago', 'Expired'],
        ['Rec Bulk H', '8', '13 Jun 2026', 'Expired 2 days ago', 'Expired'],
        ['Rec Bulk I', '9', '14 Jun 2026', 'Expired 1 day ago', 'Expired'],
        ['Rec Bulk J', '10', '14 Jun 2026', 'Expired 1 day ago', 'Expired'],
        ['Rec Bulk A', '1', '15 Jun 2026', 'Expires today', 'Expiring Soon'],
        ['Rec Bulk B', '1', '15 Jun 2026', 'Expires today', 'Expiring Soon'],
        ['Rec Bulk C', '2', '16 Jun 2026', 'Expires in 1 day', 'Expiring Soon'],
        ['Rec Bulk D', '2', '16 Jun 2026', 'Expires in 1 day', 'Expiring Soon'],
        ['Rec Bulk E', '3', '17 Jun 2026', 'Expires in 2 days', 'Expiring Soon'],
        ['Rec Bulk F', '3', '17 Jun 2026', 'Expires in 2 days', 'Expiring Soon'],
        ['Rec Bulk G', '4', '18 Jun 2026', 'Expires in 3 days', 'Expiring Soon'],
        ['Rec Bulk H', '4', '18 Jun 2026', 'Expires in 3 days', 'Expiring Soon'],
        ['Rec Twin', '3', '18 Jun 2026', 'Expires in 3 days', 'Expiring Soon'],
        ['Rec Twin', '3', '18 Jun 2026', 'Expires in 3 days', 'Expiring Soon'],
        ['Rec Bulk I', '5', '19 Jun 2026', 'Expires in 4 days', 'Expiring Soon'],
        ['Rec Bulk J', '5', '19 Jun 2026', 'Expires in 4 days', 'Expiring Soon'],
        ['Rec Old', '6', '30 Jun 2026', 'Expires in 15 days', 'Expiring Soon'],
    ]);

    expect(statCardValue($html, 'Expired Batches'))->toBe('11')
        ->and(statCardValue($html, 'Expiring Soon'))->toBe('13')
        ->and(statCardValue($html, 'Units at Risk'))->toBe('101')->toBe((string) array_sum(array_column($rows, 1)))
        ->and(statCardValue($html, 'Affected Batches'))->toBe('24')
        ->and($html)->toContain('Remain physically traceable')->toContain('Shared expiry warning threshold')
        ->toContain('Sum of quantity remaining')->toContain('Batch-level alert records');
})->with(['admin', 'pharmacist']);

test('All Branches: every branch\'s alert batches by expiry date and id; the last warning day is included; the cards add up', function () {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);

    $rows = array_map('withoutBatchNumber', rowsOfEveryPage('reports.expiry', ['scope' => 'all']));
    $html = $this->get(route('reports.expiry', ['scope' => 'all']))->getContent();
    $third = 'Third Branch (Inactive)';

    expect($html)->toContain('<tr><th>Branch</th><th>Medicine</th>')
        ->and($rows)->toHaveCount(27)
        ->and(array_count_values(array_column($rows, 0)))->toBe(['Main Branch' => 24, $third => 2, 'Second Branch' => 1])
        ->and(array_slice($rows, 5, 3))->toBe([
            ['Main Branch', 'Rec Bulk E', '5', '12 Jun 2026', 'Expired 3 days ago', 'Expired'],
            ['Main Branch', 'Rec Bulk F', '6', '12 Jun 2026', 'Expired 3 days ago', 'Expired'],
            [$third, 'Rec Old', '8', '12 Jun 2026', 'Expired 3 days ago', 'Expired'],
        ])
        ->and(array_slice($rows, 12, 3))->toBe([
            ['Main Branch', 'Rec Bulk A', '1', '15 Jun 2026', 'Expires today', 'Expiring Soon'],
            ['Main Branch', 'Rec Bulk B', '1', '15 Jun 2026', 'Expires today', 'Expiring Soon'],
            ['Second Branch', 'Rec Para', '2', '15 Jun 2026', 'Expires today', 'Expiring Soon'],
        ])
        ->and(end($rows))->toBe([$third, 'Rec Para', '3', '15 Jul 2026', 'Expires in 30 days', 'Expiring Soon'])
        ->and(statCardValue($html, 'Expired Batches'))->toBe('12')
        ->and(statCardValue($html, 'Expiring Soon'))->toBe('15')
        ->and(statCardValue($html, 'Units at Risk'))->toBe('114')->toBe((string) array_sum(array_column($rows, 2)))
        ->and(statCardValue($html, 'Affected Batches'))->toBe('27');
});

test('a pharmacist\'s scope=all is ignored', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    reportFixture($organization, $main);

    $html = $this->get(route('reports.expiry', ['scope' => 'all']))->assertOk()->getContent();

    expect($html)->not->toContain('<th>Branch</th>')->toContain('<span>24 results</span>')
        ->and(statCardValue($html, 'Affected Batches'))->toBe('24');
});

test('the filters: the Expiry Alerts search (batch number, medicine name or generic name), category and the two statuses', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);
    MedicineBatch::query()->where('branch_id', $main->id)->where('expiry_date', '2026-06-30')->update(['batch_number' => 'LOT-SEARCH-77']);
    $rows = fn (array $query): array => array_map('withoutBatchNumber', rowsOfEveryPage('reports.expiry', $query));

    expect($rows(['search' => 'search-77']))->toBe([['Rec Old', '6', '30 Jun 2026', 'Expires in 15 days', 'Expiring Soon']])
        ->and(array_column($rows(['search' => 'twin']), 0))->toBe(['Rec Twin', 'Rec Twin'])
        ->and($rows(['status' => 'Expired']))->toHaveCount(11)
        ->and($rows(['status' => 'Expiring Soon']))->toHaveCount(13)
        ->and(array_column($rows(['category' => $fixture['categoryB']->id, 'status' => 'Expired']), 0))->toBe(['Rec Bulk B', 'Rec Bulk D', 'Rec Bulk F', 'Rec Bulk H', 'Rec Bulk J'])
        // "Safe" is not a filter here: no filter.
        ->and($rows(['status' => 'Safe']))->toHaveCount(24);
});

test('no batch is expired or expiring: the frozen empty state', function () {
    signedInAs('pharmacist');

    $html = $this->get(route('reports.expiry'))->assertOk()->getContent();

    expect($html)->toContain('No expiry alerts found.')->toContain('Showing 0–0 of 0 records')
        ->and(statCardValue($html, 'Units at Risk'))->toBe('0');
});
