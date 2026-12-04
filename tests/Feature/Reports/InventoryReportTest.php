<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\Organization;
use App\Support\CurrentStock;
use App\Support\ExpiryWarning;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala; no settings row: 30 warning days
});

/** The CurrentStock of a branch for the test's "today" (2026-06-15) and the default 30 warning days. */
function reportStock(Branch $branch): CurrentStock
{
    return new CurrentStock($branch->organization_id, $branch, CarbonImmutable::today(), ExpiryWarning::DEFAULT_DAYS);
}

test('Current Branch lists every medicine of the organization, Active and Inactive, in name order, 8 per page', function (string $role) {
    [, $organization, $main] = signedInAs($role);
    reportFixture($organization, $main);

    $first = $this->get(route('reports.inventory'))->assertOk()->getContent();
    $second = $this->get(route('reports.inventory', ['page' => 2]))->assertOk()->getContent();

    expect($first)->toContain('<tr><th>Medicine</th><th>Category</th><th class="report-numeric">Physical</th><th class="report-numeric">Saleable</th><th class="report-numeric">Reorder Level</th><th>Status</th><th>Nearest Valid Expiry</th><th class="table-actions">Action</th></tr>')
        ->not->toContain('<th>Branch</th>')
        ->toContain('<h2>Inventory snapshot</h2>')
        ->toContain('<span>15 results</span>')
        ->toContain('Showing 1–8 of 15 records')
        ->not->toContain('Rec Foreign');

    expect(tableRows($first))->toBe([
        ['Rec Bulk A', 'Category A', '2', '1', '10', 'Low Stock', '15 Jun 2026', 'View'],
        ['Rec Bulk B', 'Category B', '3', '1', '10', 'Low Stock', '15 Jun 2026', 'View'],
        ['Rec Bulk C', 'Category A', '5', '2', '10', 'Low Stock', '16 Jun 2026', 'View'],
        ['Rec Bulk D', 'Category B', '6', '2', '10', 'Low Stock', '16 Jun 2026', 'View'],
        ['Rec Bulk E', 'Category A', '8', '3', '10', 'Low Stock', '17 Jun 2026', 'View'],
        ['Rec Bulk F', 'Category B', '9', '3', '10', 'Low Stock', '17 Jun 2026', 'View'],
        ['Rec Bulk G', 'Category A', '11', '4', '10', 'Low Stock', '18 Jun 2026', 'View'],
        ['Rec Bulk H', 'Category B', '12', '4', '10', 'Low Stock', '18 Jun 2026', 'View'],
    ])->and(tableRows($second))->toBe([
        ['Rec Bulk I', 'Category A', '14', '5', '10', 'Low Stock', '19 Jun 2026', 'View'],
        ['Rec Bulk J', 'Category B', '15', '5', '10', 'Low Stock', '19 Jun 2026', 'View'],
        ['Rec Empty', 'Category B', '0', '0', '1', 'Out of Stock', 'No valid batch', 'View'],
        // Inactive, listed as Current Stock lists it; its expired batch is physical, not saleable.
        ['Rec Old', 'Category A', '10', '6', '5', 'In Stock', '30 Jun 2026', 'View'],
        // The depleted batch adds nothing and is never the nearest expiry.
        ['Rec Para', 'Category B', '30', '30', '5', 'In Stock', '01 Jan 2027', 'View'],
        ['Rec Twin', 'Category A', '3', '3', '10', 'Low Stock', '18 Jun 2026', 'View'],
        ['Rec Twin', 'Category A', '3', '3', '10', 'Low Stock', '18 Jun 2026', 'View'],
    ]);
})->with(['admin', 'pharmacist']);

test('the cards are the Current Stock figures of the branch, whatever the filters; Physical Units is the Physical column', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);
    $summary = reportStock($main)->summary();

    foreach ([[], ['search' => 'Twin', 'category' => $fixture['categoryA']->id, 'status' => 'Low Stock'], ['search' => 'nothing matches']] as $query) {
        $html = $this->get(route('reports.inventory', $query))->assertOk()->getContent();

        expect(statCardValue($html, 'Physical Units'))->toBe('131')
            ->and(statCardValue($html, 'Saleable Units'))->toBe('66')->toBe((string) $summary['saleableUnits'])
            ->and(statCardValue($html, 'Low Stock'))->toBe('12')->toBe((string) $summary['lowStock'])
            ->and(statCardValue($html, 'Out of Stock'))->toBe('1')->toBe((string) $summary['outOfStock']);
    }

    expect(array_sum(array_column(rowsOfEveryPage('reports.inventory'), 2)))->toBe(131)
        ->and($html)->toContain('All remaining units in scope')->toContain('Excludes expired batches')
        ->toContain('Evaluated per branch')->toContain('No saleable units');
});

test('All Branches lists every branch, the Inactive one labelled, with the Branch column first and View only for the active branch', function () {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);

    $rows = rowsOfEveryPage('reports.inventory', ['scope' => 'all']);
    $html = $this->get(route('reports.inventory', ['scope' => 'all']))->getContent();

    expect($html)->toContain('<tr><th>Branch</th><th>Medicine</th>')->toContain('Showing 1–8 of 45 records')
        ->and($rows)->toHaveCount(45)
        ->and(array_count_values(array_column($rows, 0)))->toBe(['Main Branch' => 15, 'Second Branch' => 15, 'Third Branch (Inactive)' => 15])
        ->and(array_slice($rows, 0, 3))->toBe([
            ['Main Branch', 'Rec Bulk A', 'Category A', '2', '1', '10', 'Low Stock', '15 Jun 2026', 'View'],
            ['Second Branch', 'Rec Bulk A', 'Category A', '20', '20', '10', 'In Stock', '01 Jan 2027', 'Branch-aware'],
            ['Third Branch (Inactive)', 'Rec Bulk A', 'Category A', '0', '0', '10', 'Out of Stock', 'No valid batch', 'Branch-aware'],
        ]);

    foreach ($rows as $row) {
        expect($row[8])->toBe($row[0] === 'Main Branch' ? 'View' : 'Branch-aware');
    }
    // The links all open the ACTIVE branch's Stock Details.
    preg_match_all('#href="([^"]+)"[^>]*aria-label="View stock details#', $html, $links);
    expect($links[1])->each->toStartWith(route('stock.index').'/');

    // The cards add up the three branches: each branch's own summary(), never a status of combined quantities.
    expect(statCardValue($html, 'Physical Units'))->toBe('1244')->toBe((string) array_sum(array_column($rows, 3)))
        ->and(statCardValue($html, 'Saleable Units'))->toBe('1171')
        ->and(statCardValue($html, 'Low Stock'))->toBe('14')
        ->and(statCardValue($html, 'Out of Stock'))->toBe('17');
});

test('a medicine in stock in one branch and out of stock in another keeps each branch\'s own status', function () {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);

    $twins = collect(rowsOfEveryPage('reports.inventory', ['scope' => 'all', 'search' => 'Rec Bulk A']))->map(fn (array $row): array => [$row[0], $row[6]])->all();

    expect($twins)->toBe([['Main Branch', 'Low Stock'], ['Second Branch', 'In Stock'], ['Third Branch (Inactive)', 'Out of Stock']]);
});

test('a pharmacist\'s scope=all is ignored: only the assigned branch', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    reportFixture($organization, $main);

    $html = $this->get(route('reports.inventory', ['scope' => 'all']))->assertOk()->getContent();

    expect($html)->not->toContain('<th>Branch</th>')->toContain('Showing 1–8 of 15 records')
        ->toContain('<span><strong>Scope:</strong> Main Branch</span>')
        ->and(statCardValue($html, 'Physical Units'))->toBe('131');
});

test('search (name or generic name), category and status filter the rows; together they narrow every branch', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);
    Medicine::query()->where('name', 'Rec Para')->update(['generic_name' => 'Paracetamol']);
    $names = fn (array $query): array => array_column(rowsOfEveryPage('reports.inventory', $query), 0);

    expect($names(['search' => 'paracet']))->toBe(['Rec Para'])
        ->and($names(['search' => 'twin']))->toBe(['Rec Twin', 'Rec Twin'])
        ->and($names(['category' => $fixture['categoryA']->id, 'status' => 'In Stock']))->toBe(['Rec Old'])
        ->and($names(['status' => 'Out of Stock']))->toBe(['Rec Empty'])
        ->and(rowsOfEveryPage('reports.inventory', ['scope' => 'all', 'search' => 'Rec', 'category' => $fixture['categoryB']->id, 'status' => 'Low Stock']))
        ->toBe([
            ['Main Branch', 'Rec Bulk B', 'Category B', '3', '1', '10', 'Low Stock', '15 Jun 2026', 'View'],
            ['Main Branch', 'Rec Bulk D', 'Category B', '6', '2', '10', 'Low Stock', '16 Jun 2026', 'View'],
            ['Main Branch', 'Rec Bulk F', 'Category B', '9', '3', '10', 'Low Stock', '17 Jun 2026', 'View'],
            ['Main Branch', 'Rec Bulk H', 'Category B', '12', '4', '10', 'Low Stock', '18 Jun 2026', 'View'],
            ['Main Branch', 'Rec Bulk J', 'Category B', '15', '5', '10', 'Low Stock', '19 Jun 2026', 'View'],
            ['Second Branch', 'Rec Para', 'Category B', '2', '2', '5', 'Low Stock', '15 Jun 2026', 'Branch-aware'],
            ['Third Branch (Inactive)', 'Rec Para', 'Category B', '3', '3', '5', 'Low Stock', '15 Jul 2026', 'Branch-aware'],
        ]);
});

test('an unknown category or status, another organization\'s category and a search with LIKE characters are no filter or a literal search', function () {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);
    $foreign = MedicineCategory::factory()->create(['organization_id' => Organization::factory()->create()->id]);

    foreach ([['category' => $foreign->id], ['category' => 'abc'], ['category' => '999999'], ['status' => 'Expired'], ['status' => 'low stock '], ['status' => ['In Stock']]] as $query) {
        expect(listFooterTotal($this->get(route('reports.inventory', $query))->assertOk()->getContent()))->toBe(15);
    }
    expect(listFooterTotal($this->get(route('reports.inventory', ['search' => '%']))->getContent()))->toBe(0)
        ->and(listFooterTotal($this->get(route('reports.inventory', ['search' => 'Rec_Twin']))->getContent()))->toBe(0);
});

test('the filters and the scope survive the pager; a page past the end goes to the last page with them', function () {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);
    $query = ['scope' => 'all', 'search' => 'Rec', 'status' => 'Low Stock'];

    $html = $this->get(route('reports.inventory', $query))->getContent();

    expect($html)->toContain(e(route('reports.inventory', [...$query, 'page' => 2])));
    $this->get(route('reports.inventory', [...$query, 'page' => 99]))
        ->assertRedirect(route('reports.inventory', [...$query, 'page' => 2]));
});

test('no row matches: the frozen empty state, and the cards still show the branch', function () {
    signedInAs('pharmacist');

    $html = $this->get(route('reports.inventory', ['search' => 'nothing']))->assertOk()->getContent();

    expect($html)->toContain('No inventory records found for the selected scope.')
        ->toContain('Try another scope, period, search, or filter.')
        ->toContain('Showing 0–0 of 0 records')
        ->and(tableRows($html))->toBe([])
        ->and(statCardValue($html, 'Physical Units'))->toBe('0');
});
