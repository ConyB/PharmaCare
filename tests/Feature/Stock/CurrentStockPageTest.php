<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [$this->user, $this->organization, $this->branch] = signedInAs('pharmacist');
});

function stockMedicine(object $test, array $attributes = []): Medicine
{
    return Medicine::factory()->create(['organization_id' => $test->organization->id, 'reorder_level' => 10, ...$attributes]);
}

test('the page shows the frozen header for the active branch and the five cards', function () {
    $low = stockMedicine($this, ['name' => 'Low One']);
    stockBatch($low, $this->branch, 4, '2026-06-20');          // saleable, expiring soon
    stockBatch($low, $this->branch, 6, '2026-06-01');          // expired: 6 units
    $inactive = stockMedicine($this, ['status' => 'Inactive']);
    stockBatch($inactive, $this->branch, 30, '2027-01-01');    // an inactive medicine's units are not "saleable units"

    $html = $this->get(route('stock.index'))->assertOk()
        ->assertSee('Current Stock | ', false)
        ->assertSee('Monitor availability, batches and expiry risk for Main Branch.')
        ->getContent();

    expect($html)->toContain('<span class="stat-label">Total Saleable Units</span><strong class="stat-value">4</strong>')
        ->toContain('<span class="stat-label">Low Stock Medicines</span><strong class="stat-value">1</strong>')
        ->toContain('<span class="stat-label">Out of Stock Medicines</span><strong class="stat-value">0</strong>')
        ->toContain('<span class="stat-label">Expiring Batches</span><strong class="stat-value">1</strong>')
        ->toContain('<span class="stat-label">Expired Quantity</span><strong class="stat-value">6</strong>');
});

test('a row shows the frozen columns from the active branch batches', function () {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Pain Relief']);
    $medicine = stockMedicine($this, ['name' => 'Panadol', 'generic_name' => 'Paracetamol', 'medicine_category_id' => $category->id, 'reorder_level' => 12]);
    stockBatch($medicine, $this->branch, 20, '2026-09-01');
    stockBatch($medicine, $this->branch, 5, '2026-06-01');     // expired
    stockBatch($medicine, $this->branch, 0, '2026-07-01');     // depleted

    $this->get(route('stock.index'))->assertSeeInOrder([
        '<strong>Panadol</strong><span class="medicine-secondary">Paracetamol</span>',
        'Pain Relief',
        '<td class="numeric">20</td>',
        '<td class="numeric">12</td>',
        '<span class="badge-status success">In Stock</span>',
        '<td class="numeric">3</td>',
        '01 Sep 2026',
        '<span class="badge-status danger">Expired Stock Present</span>',
        'href="'.route('stock.show', $medicine).'" title="View stock details"',
        'href="'.route('medicines.show', $medicine).'" title="View medicine"',
    ], false);
});

test('a medicine without batches is Out of Stock with No Stock and a dash for the expiry', function () {
    stockMedicine($this, ['name' => 'Empty One']);

    $this->get(route('stock.index'))->assertSeeInOrder([
        'Empty One', '<td class="numeric">0</td>', '<span class="badge-status danger">Out of Stock</span>', '<td class="numeric">0</td>', '<td>—</td>', '<span class="badge-status neutral">No Stock</span>',
    ], false);
});

test('the list is ordered by name, shows 5 per page with Previous and Next, and lists inactive medicines', function () {
    foreach (['Zinc', 'Amoxil', 'Brufen', 'Cetrine', 'Dolo', 'Eno'] as $name) {
        stockMedicine($this, ['name' => $name]);
    }
    stockMedicine($this, ['name' => 'Folic', 'status' => 'Inactive']);

    $this->get(route('stock.index'))
        ->assertSeeInOrder(['Amoxil', 'Brufen', 'Cetrine', 'Dolo', 'Eno'])->assertDontSee('Folic')
        ->assertSee('Showing 1–5 of 7 records')->assertSee('rel="next"', false);
    $this->get(route('stock.index', ['page' => 2]))->assertSeeInOrder(['Folic', 'Zinc'])->assertSee('Showing 6–7 of 7 records');
});

test('search finds a name or a generic name, ignoring case, and wildcards are literal', function () {
    stockMedicine($this, ['name' => 'Alpha Tonic', 'generic_name' => 'Vitamin Blend', 'strength' => '10 mg']);
    stockMedicine($this, ['name' => '100% Pure', 'generic_name' => null]);

    $this->get(route('stock.index', ['search' => 'VITAMIN']))->assertSee('Alpha Tonic')->assertDontSee('100% Pure');
    $this->get(route('stock.index', ['search' => 'alpha']))->assertSee('Alpha Tonic');
    $this->get(route('stock.index', ['search' => '10 mg']))->assertDontSee('Alpha Tonic');   // strength is not searched (frozen)
    $this->get(route('stock.index', ['search' => '%']))->assertSee('100% Pure')->assertDontSee('Alpha Tonic');
});

test('the category filter lists every category of the organization and filters', function () {
    $pain = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Pain Relief']);
    $old = MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => 'Retired Cat']);
    MedicineCategory::factory()->create(['name' => 'Foreign Cat']);
    stockMedicine($this, ['name' => 'In Pain', 'medicine_category_id' => $pain->id]);
    stockMedicine($this, ['name' => 'In Retired', 'medicine_category_id' => $old->id]);

    $this->get(route('stock.index'))->assertSee('Pain Relief</option>', false)->assertSee('Retired Cat</option>', false)->assertDontSee('Foreign Cat');
    $this->get(route('stock.index', ['category' => $old->id]))->assertSee('In Retired')->assertDontSee('In Pain');
});

test('the stock status filter combined with pagination gives the right rows and totals', function () {
    foreach (range(1, 7) as $number) {
        stockBatch(stockMedicine($this, ['name' => 'Low '.$number]), $this->branch, 3, '2027-01-01');
    }
    stockBatch(stockMedicine($this, ['name' => 'Full']), $this->branch, 50, '2027-01-01');
    stockMedicine($this, ['name' => 'Gone']);

    $this->get(route('stock.index', ['stock' => 'Low Stock']))
        ->assertSee('Showing 1–5 of 7 records')->assertDontSee('Full')->assertDontSee('Gone')
        ->assertSee('stock=Low%20Stock&amp;page=2', false);
    $this->get(route('stock.index', ['stock' => 'Low Stock', 'page' => 2]))->assertSeeInOrder(['Low 6', 'Low 7'])->assertSee('Showing 6–7 of 7 records');
    $this->get(route('stock.index', ['stock' => 'In Stock']))->assertSee('Full')->assertSee('Showing 1–1 of 1 records');
    $this->get(route('stock.index', ['stock' => 'Out of Stock']))->assertSee('Gone')->assertSee('Showing 1–1 of 1 records');
});

test('the expiry state filter uses the expiry risk and combines with search and status', function () {
    stockBatch(stockMedicine($this, ['name' => 'Alpha Safe']), $this->branch, 50, '2027-01-01');
    stockBatch(stockMedicine($this, ['name' => 'Alpha Soon']), $this->branch, 50, '2026-06-15');
    $expired = stockMedicine($this, ['name' => 'Beta Expired']);
    stockBatch($expired, $this->branch, 2, '2026-06-14');
    stockBatch($expired, $this->branch, 2, '2027-01-01');

    $this->get(route('stock.index', ['expiry' => 'Expiring Soon']))->assertSee('Alpha Soon')->assertDontSee('Alpha Safe')->assertDontSee('Beta Expired');
    $this->get(route('stock.index', ['expiry' => 'Expired Stock Present', 'stock' => 'Low Stock']))->assertSee('Beta Expired')->assertDontSee('Alpha');
    $this->get(route('stock.index', ['expiry' => 'Safe', 'search' => 'alpha']))->assertSee('Alpha Safe')->assertDontSee('Alpha Soon');
});

test('unknown filter values, No Stock and malformed input are no filter and never a server error', function (string $query) {
    stockMedicine($this, ['name' => 'First One']);
    stockBatch(stockMedicine($this, ['name' => 'Second One']), $this->branch, 50, '2027-01-01');

    $this->get('/stock?'.$query)->assertOk()->assertSee('First One')->assertSee('Second One');
})->with([
    'unknown status' => ['stock=Banana'],
    'No Stock as expiry' => ['expiry=No%20Stock'],
    'unknown category' => ['category=999999'],
    'text category' => ['category=1%27%20or%201%3D1'],
    'nested arrays' => ['search[]=a&category[x]=1&stock[]=Low%20Stock&expiry[][]=Safe&page[]=2'],
    'huge page number' => ['page=99999999999999999999999'],
]);

test('invalid UTF-8 in the search is no server error', function () {
    stockMedicine($this, ['name' => 'Some Medicine']);

    $this->get('/stock?search=%FF%FEbad&category=%FF&stock=%FF&expiry=%C3')->assertOk();
});

test('a page past the end goes to the last page and keeps the filters', function () {
    foreach (range(1, 6) as $number) {
        stockMedicine($this, ['name' => 'Alpha '.$number]);
    }

    $this->get(route('stock.index', ['search' => 'alpha', 'page' => 9]))->assertRedirect(route('stock.index', ['search' => 'alpha', 'page' => 2]));
});

test('the empty row differs for no medicines and no matches', function () {
    $this->get(route('stock.index'))->assertSee('No medicines have been added yet.')->assertDontSee('Reset Filters');

    stockMedicine($this, ['name' => 'Something']);
    $this->get(route('stock.index', ['search' => 'nothing-like-it']))
        ->assertSee('No medicines match the selected filters.')->assertSee('Reset Filters');
    $this->get(route('stock.index', ['stock' => 'In Stock']))->assertSee('No medicines match the selected filters.');
});

test('names, generic names and categories are escaped', function () {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => '<i>cat</i>']);
    stockMedicine($this, ['name' => '<script>alert(1)</script>', 'generic_name' => '<b>x</b>', 'medicine_category_id' => $category->id]);

    $this->get(route('stock.index'))
        ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<b>x</b>', false)->assertDontSee('<i>cat</i>', false);
});

test('another branch and another organization never appear in a figure or a row', function () {
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    // A category whose name holds the other branch's quantity: the page may print "500" here, but never as a figure.
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Sample Category 500']);
    $medicine = stockMedicine($this, ['name' => 'Shared Medicine', 'medicine_category_id' => $category->id]);
    stockBatch($medicine, $other, 500, '2026-06-20');
    stockBatch(Medicine::factory()->create(['name' => 'Foreign Medicine']), $other, 9, '2027-01-01');

    $html = $this->get(route('stock.index'))->assertDontSee('Foreign Medicine')->getContent();

    // Every figure is read from its own card or cell: a raw "500" search also hit random factory names (F3).
    expect(statCardValue($html, 'Total Saleable Units'))->toBe('0')
        ->and(statCardValue($html, 'Low Stock Medicines'))->toBe('0')
        ->and(statCardValue($html, 'Out of Stock Medicines'))->toBe('1')
        ->and(statCardValue($html, 'Expiring Batches'))->toBe('0')
        ->and(statCardValue($html, 'Expired Quantity'))->toBe('0');

    $rows = tableRows($html);
    expect($rows)->toHaveCount(1)
        ->and($rows[0][0])->toBe('Shared Medicine')
        ->and($rows[0][2])->toBe('0')                 // Saleable Stock: the other branch's 500 units are not here
        ->and($rows[0][4])->toBe('Out of Stock')
        ->and($rows[0][5])->toBe('0')                 // Batches
        ->and($rows[0][6])->toBe('—');                // Nearest Valid Expiry
});

test('the page runs the same number of queries for one medicine and for five', function () {
    stockBatch(stockMedicine($this), $this->branch, 5, '2027-01-01');
    $this->get(route('stock.index'));
    DB::enableQueryLog();
    $this->get(route('stock.index'));
    $one = count(DB::getQueryLog());

    foreach (range(1, 4) as $ignored) {
        stockBatch(stockMedicine($this), $this->branch, 5, '2027-01-01');
    }
    DB::flushQueryLog();
    $this->get(route('stock.index'));

    expect(count(DB::getQueryLog()))->toBe($one);
});
