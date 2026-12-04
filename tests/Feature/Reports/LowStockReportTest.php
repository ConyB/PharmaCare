<?php

use App\Models\Medicine;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala; no settings row: 30 warning days
});

test('Current Branch lists the branch\'s Active low and out of stock medicines, Out of Stock first, 8 per page', function (string $role) {
    [, $organization, $main] = signedInAs($role);
    reportFixture($organization, $main);

    $first = $this->get(route('reports.low-stock'))->assertOk()->getContent();
    $second = $this->get(route('reports.low-stock', ['page' => 2]))->assertOk()->getContent();

    expect($first)->toContain('<div><h1>Low Stock Report</h1><p>Review medicines requiring replenishment by branch.</p></div>')
        ->toContain('<tr><th>Medicine</th><th>Category</th><th class="report-numeric">Saleable Stock</th><th class="report-numeric">Reorder Level</th><th>Status</th><th>Nearest Valid Expiry</th></tr>')
        ->toContain('<h2>Low-stock medicines</h2><p>Each medicine is evaluated independently within its physical branch; quantities are never combined for status.</p>')
        ->toContain('<span>13 results</span>')
        ->toMatch('#<a class="report-tab text-decoration-none is-active" href="'.preg_quote(route('reports.low-stock'), '#').'" aria-current="page">#')
        // Rec Old is Inactive (never an alert) and Rec Para is In Stock in Main.
        ->not->toContain('Rec Old')->not->toContain('Rec Para')->not->toContain('Rec Foreign');

    expect(tableRows($first))->toBe([
        ['Rec Empty', 'Category B', '0', '1', 'Out of Stock', 'No valid batch'],
        ['Rec Bulk A', 'Category A', '1', '10', 'Low Stock', '15 Jun 2026'],
        ['Rec Bulk B', 'Category B', '1', '10', 'Low Stock', '15 Jun 2026'],
        ['Rec Bulk C', 'Category A', '2', '10', 'Low Stock', '16 Jun 2026'],
        ['Rec Bulk D', 'Category B', '2', '10', 'Low Stock', '16 Jun 2026'],
        ['Rec Bulk E', 'Category A', '3', '10', 'Low Stock', '17 Jun 2026'],
        ['Rec Bulk F', 'Category B', '3', '10', 'Low Stock', '17 Jun 2026'],
        ['Rec Twin', 'Category A', '3', '10', 'Low Stock', '18 Jun 2026'],
    ])->and(tableRows($second))->toBe([
        ['Rec Twin', 'Category A', '3', '10', 'Low Stock', '18 Jun 2026'],
        ['Rec Bulk G', 'Category A', '4', '10', 'Low Stock', '18 Jun 2026'],
        ['Rec Bulk H', 'Category B', '4', '10', 'Low Stock', '18 Jun 2026'],
        ['Rec Bulk I', 'Category A', '5', '10', 'Low Stock', '19 Jun 2026'],
        ['Rec Bulk J', 'Category B', '5', '10', 'Low Stock', '19 Jun 2026'],
    ]);

    expect(statCardValue($first, 'Low Stock'))->toBe('12')
        ->and(statCardValue($first, 'Out of Stock'))->toBe('1')
        ->and(statCardValue($first, 'Affected Branches'))->toBe('1')
        ->and(statCardValue($first, 'Calculation'))->toBe('Shared')
        ->and($first)->toContain('At or below reorder level')->toContain('No valid saleable units')
        ->toContain('Independent branch conditions')->toContain('Same helper as Low Stock Alerts');
})->with(['admin', 'pharmacist']);

test('All Branches: each branch\'s own alerts, in saleable stock, name, id and branch order; the cards add the branches up', function () {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);

    $rows = rowsOfEveryPage('reports.low-stock', ['scope' => 'all']);
    $html = $this->get(route('reports.low-stock', ['scope' => 'all']))->getContent();
    $third = 'Third Branch (Inactive)';

    expect($html)->toContain('<tr><th>Branch</th><th>Medicine</th>')
        ->and(array_map(fn (array $row): array => [$row[0], $row[1], $row[3]], $rows))->toBe([
            ...array_map(fn (string $letter): array => [$third, 'Rec Bulk '.$letter, '0'], range('A', 'J')),
            ['Main Branch', 'Rec Empty', '0'], ['Second Branch', 'Rec Empty', '0'], [$third, 'Rec Empty', '0'],
            ['Second Branch', 'Rec Twin', '0'], [$third, 'Rec Twin', '0'], ['Second Branch', 'Rec Twin', '0'], [$third, 'Rec Twin', '0'],
            ['Main Branch', 'Rec Bulk A', '1'], ['Main Branch', 'Rec Bulk B', '1'],
            ['Main Branch', 'Rec Bulk C', '2'], ['Main Branch', 'Rec Bulk D', '2'], ['Second Branch', 'Rec Para', '2'],
            ['Main Branch', 'Rec Bulk E', '3'], ['Main Branch', 'Rec Bulk F', '3'], [$third, 'Rec Para', '3'], ['Main Branch', 'Rec Twin', '3'], ['Main Branch', 'Rec Twin', '3'],
            ['Main Branch', 'Rec Bulk G', '4'], ['Main Branch', 'Rec Bulk H', '4'],
            ['Main Branch', 'Rec Bulk I', '5'], ['Main Branch', 'Rec Bulk J', '5'],
        ])
        // Rec Bulk A is In Stock in Second: never a Second Branch row, though Main and Third list it.
        ->and(collect($rows)->where(1, 'Rec Bulk A')->pluck(0)->all())->toBe([$third, 'Main Branch'])
        ->and(statCardValue($html, 'Low Stock'))->toBe('14')
        ->and(statCardValue($html, 'Out of Stock'))->toBe('17')
        ->and(statCardValue($html, 'Affected Branches'))->toBe('3');
});

test('a pharmacist\'s scope=all is ignored; Affected Branches counts only branches with an alert', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    reportFixture($organization, $main);

    $html = $this->get(route('reports.low-stock', ['scope' => 'all']))->assertOk()->getContent();

    expect($html)->not->toContain('<th>Branch</th>')->toContain('<span>13 results</span>')
        ->and(statCardValue($html, 'Affected Branches'))->toBe('1');
});

test('the filters: the Low Stock Alerts search (name, generic name, strength), category and the two alert statuses', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);
    Medicine::query()->where('name', 'Rec Bulk C')->update(['generic_name' => 'Amoxicillin']);
    Medicine::query()->where('name', 'Rec Bulk D')->update(['strength' => '250 mcg']);
    $names = fn (array $query): array => array_column(rowsOfEveryPage('reports.low-stock', $query), 0);

    expect($names(['search' => 'amoxi']))->toBe(['Rec Bulk C'])
        ->and($names(['search' => '250 mcg']))->toBe(['Rec Bulk D'])
        ->and($names(['status' => 'Out of Stock']))->toBe(['Rec Empty'])
        ->and($names(['category' => $fixture['categoryB']->id, 'status' => 'Low Stock']))->toBe(['Rec Bulk B', 'Rec Bulk D', 'Rec Bulk F', 'Rec Bulk H', 'Rec Bulk J'])
        // "In Stock" is not offered here (D26): no filter, never the In Stock medicines.
        ->and($names(['status' => 'In Stock']))->toHaveCount(13);

    expect($this->get(route('reports.low-stock'))->getContent())
        ->toMatch('#<option value="all">All Statuses</option>\s*<option value="Low Stock"\s*>Low Stock</option>\s*<option value="Out of Stock"\s*>Out of Stock</option>\s*</select>#');
});

test('no alert matches: the frozen empty state', function () {
    signedInAs('admin');

    $html = $this->get(route('reports.low-stock', ['scope' => 'all']))->assertOk()->getContent();

    expect($html)->toContain('No low-stock medicines found.')->toContain('Showing 0–0 of 0 records')
        ->and(statCardValue($html, 'Affected Branches'))->toBe('0');
});
