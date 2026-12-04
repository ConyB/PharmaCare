<?php

use App\Enums\ExpiryStatus;
use App\Enums\StockStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Support\ActiveBranch;
use App\Support\CurrentStock;
use App\Support\ExpiryWarning;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/*
 * The reports never compute a figure of their own (L17A, plan D26): every Current Branch row equals the module page's row,
 * in the same order, page after page, and an All Branches report is exactly each branch's rows put together.
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala; no settings row: 30 warning days
});

/** An Inventory Report row as the Current Stock columns it shares: medicine, category, saleable, reorder, status, nearest expiry. */
function inventoryAsStockRow(array $row): array
{
    return [$row[0], $row[1], $row[3], $row[4], $row[5], $row[6] === 'No valid batch' ? '—' : $row[6]];
}

/** A Current Stock row reduced to the same columns. */
function stockAsInventoryRow(array $row): array
{
    return [$row[0], $row[1], $row[2], $row[3], $row[4], $row[6]];
}

test('Current Branch Inventory equals Current Stock row for row, in the same order, on every page, with and without filters', function (string $role) {
    [, $organization, $main] = signedInAs($role);
    $fixture = reportFixture($organization, $main);

    $queries = [
        [[], []],
        [['search' => 'Rec', 'category' => $fixture['categoryB']->id, 'status' => 'Low Stock'], ['search' => 'Rec', 'category' => $fixture['categoryB']->id, 'stock' => 'Low Stock']],
        [['status' => 'In Stock'], ['stock' => 'In Stock']],
    ];

    foreach ($queries as [$reportQuery, $stockQuery]) {
        $report = rowsOfEveryPage('reports.inventory', $reportQuery);
        $stock = rowsOfEveryPage('stock.index', $stockQuery);

        expect($report)->not->toBe([])
            ->and(array_map('inventoryAsStockRow', $report))->toBe(array_map('stockAsInventoryRow', $stock));
    }

    // Page 1 and page 2 of the report (8 rows each) are the first 16 Current Stock rows (5 per page) in order.
    $stock = array_map('stockAsInventoryRow', rowsOfEveryPage('stock.index'));
    $pageOne = array_map('inventoryAsStockRow', tableRows($this->get(route('reports.inventory'))->getContent()));
    $pageTwo = array_map('inventoryAsStockRow', tableRows($this->get(route('reports.inventory', ['page' => 2]))->getContent()));
    expect($pageOne)->toBe(array_slice($stock, 0, 8))->and($pageTwo)->toBe(array_slice($stock, 8, 8));

    // Physical is CurrentStock::addTo()'s physical_stock (Current Stock shows it on Stock Details).
    $physical = (new CurrentStock($organization->id, $main, CarbonImmutable::today(), ExpiryWarning::DEFAULT_DAYS))
        ->addTo(Medicine::forOrganization($organization->id))->orderBy('medicines.name')->orderBy('medicines.id')->pluck('physical_stock')->map(fn ($units): string => (string) $units)->all();
    expect(array_column(rowsOfEveryPage('reports.inventory'), 2))->toBe($physical);
})->with(['admin', 'pharmacist']);

test('All Branches Inventory is every branch\'s Current Stock, each with its own filter bindings, in name, id and branch order', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);
    $reportQuery = ['scope' => 'all', 'search' => 'Rec', 'category' => $fixture['categoryB']->id, 'status' => 'Low Stock'];
    $stockQuery = ['search' => 'Rec', 'category' => $fixture['categoryB']->id, 'stock' => 'Low Stock'];

    $report = rowsOfEveryPage('reports.inventory', $reportQuery);
    $byBranch = collect($report)->groupBy(0)->map(fn ($rows) => $rows->map(fn (array $row): array => inventoryAsStockRow(array_slice($row, 1)))->all());

    // Main and Second through the Current Stock page itself (the Administrator switches branch); the Inactive Third
    // branch cannot be the active branch, so its Current Stock rows come from CurrentStock with the same filters.
    $current = function (Branch $branch) use ($stockQuery): array {
        $this->withSession([ActiveBranch::SESSION_KEY => $branch->id]);

        return array_map('stockAsInventoryRow', rowsOfEveryPage('stock.index', $stockQuery));
    };
    $mainRows = $current($main);
    $secondRows = $current($fixture['second']);
    $thirdStock = new CurrentStock($organization->id, $fixture['third'], CarbonImmutable::today(), ExpiryWarning::DEFAULT_DAYS);
    $thirdRows = $thirdStock->whereStatus($thirdStock->addTo(Medicine::forOrganization($organization->id))
        ->where('medicines.name', 'like', '%Rec%')->where('medicines.medicine_category_id', $fixture['categoryB']->id), StockStatus::LowStock)
        ->with('category:id,name')->orderBy('medicines.name')->orderBy('medicines.id')->get()
        ->map(fn (Medicine $medicine): array => [$medicine->name, $medicine->category->name, (string) $medicine->saleable_stock, (string) $medicine->reorder_level, $medicine->stock_status->value, $medicine->nearest_expiry?->format('d M Y') ?? '—'])->all();

    expect($mainRows)->not->toBe([])->and($secondRows)->not->toBe([])->and($thirdRows)->not->toBe([])
        ->and($byBranch->all())->toBe(['Main Branch' => $mainRows, 'Second Branch' => $secondRows, 'Third Branch (Inactive)' => $thirdRows])
        // The filters narrowed every branch (the unfiltered report has 15 rows per branch).
        ->and(count($report))->toBeLessThan(45);

    // The order: medicine name, then medicine id, then the branch (Main, Second, Third by name).
    $expected = Medicine::forOrganization($organization->id)->orderBy('name')->orderBy('id')->get()
        ->flatMap(fn (Medicine $medicine) => collect(['Main Branch' => $mainRows, 'Second Branch' => $secondRows, 'Third Branch (Inactive)' => $thirdRows])
            ->filter(fn (array $rows) => in_array($medicine->name, array_column($rows, 0), true))->keys()->map(fn (string $branch): array => [$branch, $medicine->name]))
        ->all();
    expect(array_map(fn (array $row): array => [$row[0], $row[1]], $report))->toBe($expected);
});

test('All Branches cards are the sum of each branch\'s Current Stock cards', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);
    $card = fn (string $html, string $label): int => (int) statCardValue($html, $label);

    $all = $this->get(route('reports.inventory', ['scope' => 'all']))->getContent();
    $stocks = collect([$main, $fixture['second'], $fixture['third']])->map(fn (Branch $branch): CurrentStock => new CurrentStock($organization->id, $branch, CarbonImmutable::today(), ExpiryWarning::DEFAULT_DAYS));
    $mainPage = $this->withSession([ActiveBranch::SESSION_KEY => $main->id])->get(route('stock.index'))->getContent();
    $secondPage = $this->withSession([ActiveBranch::SESSION_KEY => $fixture['second']->id])->get(route('stock.index'))->getContent();

    expect($card($all, 'Saleable Units'))->toBe($card($mainPage, 'Total Saleable Units') + $card($secondPage, 'Total Saleable Units') + $stocks[2]->summary()['saleableUnits'])
        ->and($card($all, 'Low Stock'))->toBe($card($mainPage, 'Low Stock Medicines') + $card($secondPage, 'Low Stock Medicines') + $stocks[2]->summary()['lowStock'])
        ->and($card($all, 'Out of Stock'))->toBe($card($mainPage, 'Out of Stock Medicines') + $card($secondPage, 'Out of Stock Medicines') + $stocks[2]->summary()['outOfStock'])
        ->and($card($all, 'Physical Units'))->toBe($stocks->sum(fn (CurrentStock $stock): int => $stock->physicalUnits()));
});

/** A Low Stock Alerts row without its Actions cell: the Low Stock Report's columns, in the same order. */
function alertWithoutActions(array $row): array
{
    return array_slice($row, 0, -1);
}

test('Current Branch Low Stock equals Low Stock Alerts row for row, in the same order, with and without filters', function (string $role) {
    [, $organization, $main] = signedInAs($role);
    $fixture = reportFixture($organization, $main);

    foreach ([[], ['search' => 'Rec', 'category' => $fixture['categoryA']->id, 'status' => 'Low Stock'], ['status' => 'Out of Stock']] as $query) {
        $report = rowsOfEveryPage('reports.low-stock', $query);

        expect($report)->not->toBe([])
            ->and($report)->toBe(array_map('alertWithoutActions', rowsOfEveryPage('alerts.low-stock', $query)));
    }
})->with(['admin', 'pharmacist']);

// The report re-sorts the combined branch queries itself (StockReports::lowStock() copies lowStockAlerts()'s ORDER BY).
// This fails if the two orders ever differ: 14 rows with ties on saleable stock (two or three medicines at each of 1 to 5
// units, one of them created last but first by name) and two medicines with the same name and the same stock, which only
// the id separates. Checked by mutation: a descending id, name before saleable stock, and id before name each fail it.
test('the Low Stock Report keeps lowStockAlerts()\'s order exactly, ties included, across its pages', function () {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);
    // The second twin gets reorder level 11 (still Low Stock at 3 units), so the id order of the twins shows in the rows.
    $twinIds = Medicine::forOrganization($organization->id)->where('name', 'Rec Twin')->orderBy('id')->pluck('id')->all();
    Medicine::query()->whereKey($twinIds[1])->update(['reorder_level' => 11]);
    // Created last (the highest id) but first by name among the medicines with 1 unit: the name must decide before the id.
    stockBatch(Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Rec Aaa', 'reorder_level' => 10]), $main, 1, '2026-06-20');

    $report = rowsOfEveryPage('reports.low-stock');
    $alerts = array_map('alertWithoutActions', rowsOfEveryPage('alerts.low-stock'));
    $saleable = array_map('intval', array_column($report, 2));

    expect(count($report))->toBeGreaterThanOrEqual(9)
        ->and(count($saleable))->toBeGreaterThan(count(array_unique($saleable)))
        ->and(collect($report)->where(0, 'Rec Twin')->pluck(3)->values()->all())->toBe(['10', '11'])
        ->and(array_column(array_slice($report, 1, 3), 0))->toBe(['Rec Aaa', 'Rec Bulk A', 'Rec Bulk B'])
        ->and($report)->toBe($alerts);
});

test('All Branches Low Stock is every branch\'s Low Stock Alerts, each with its own filter bindings', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);
    $query = ['search' => 'Rec', 'category' => $fixture['categoryB']->id, 'status' => 'Out of Stock'];

    $report = rowsOfEveryPage('reports.low-stock', ['scope' => 'all', ...$query]);
    // Grouped by branch (in branch name order), each branch's rows keep the report's order.
    $byBranch = collect($report)->groupBy(0)->sortKeys()->map(fn ($rows) => $rows->map(fn (array $row): array => array_slice($row, 1))->all());

    $alerts = function (Branch $branch) use ($query): array {
        $this->withSession([ActiveBranch::SESSION_KEY => $branch->id]);

        return array_map('alertWithoutActions', rowsOfEveryPage('alerts.low-stock', $query));
    };
    $mainRows = $alerts($main);
    $secondRows = $alerts($fixture['second']);
    // The Inactive Third branch cannot be the active branch: its rows come from lowStockAlerts() with the same filters.
    $thirdRows = (new CurrentStock($organization->id, $fixture['third'], CarbonImmutable::today(), ExpiryWarning::DEFAULT_DAYS))
        ->lowStockAlerts(StockStatus::OutOfStock)->where('medicines.name', 'like', '%Rec%')->where('medicines.medicine_category_id', $fixture['categoryB']->id)
        ->with('category:id,name')->get()
        ->map(fn (Medicine $medicine): array => [$medicine->name, $medicine->category->name, (string) $medicine->saleable_stock, (string) $medicine->reorder_level, $medicine->stock_status->value, $medicine->nearest_expiry?->format('d M Y') ?? 'No valid batch'])->all();

    expect($mainRows)->not->toBe([])->and($secondRows)->not->toBe([])->and($thirdRows)->not->toBe([])
        ->and($byBranch->all())->toBe(['Main Branch' => $mainRows, 'Second Branch' => $secondRows, 'Third Branch (Inactive)' => $thirdRows])
        ->and(count($report))->toBeLessThan(count(rowsOfEveryPage('reports.low-stock', ['scope' => 'all'])));
});

test('the Low Stock Report cards are the Low Stock Alerts cards, branch by branch', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);

    $report = $this->get(route('reports.low-stock', ['search' => 'Twin']))->getContent();
    $alerts = $this->get(route('alerts.low-stock'))->getContent();
    // The alert pages' own card markup (alerts/_card).
    $alertCard = fn (string $html, string $label): string => preg_match('#<span>'.preg_quote($label, '#').'</span><strong>(\d+)</strong>#', $html, $match) === 1 ? $match[1] : 'missing';

    expect(statCardValue($report, 'Low Stock'))->toBe($alertCard($alerts, 'Low Stock Medicines'))->toBe('12')
        ->and(statCardValue($report, 'Out of Stock'))->toBe($alertCard($alerts, 'Out of Stock Medicines'))->toBe('1');

    $all = $this->get(route('reports.low-stock', ['scope' => 'all']))->getContent();
    $sum = collect([$main, $fixture['second'], $fixture['third']])
        ->map(fn (Branch $branch): array => (new CurrentStock($organization->id, $branch, CarbonImmutable::today(), ExpiryWarning::DEFAULT_DAYS))->summary());
    expect((int) statCardValue($all, 'Low Stock'))->toBe($sum->sum('lowStock'))
        ->and((int) statCardValue($all, 'Out of Stock'))->toBe($sum->sum('outOfStock'));
});

test('Current Branch Expiry equals Expiry Alerts row for row, in the same order, with and without filters', function (string $role) {
    [, $organization, $main] = signedInAs($role);
    $fixture = reportFixture($organization, $main);

    foreach ([[], ['search' => 'Rec', 'category' => $fixture['categoryA']->id, 'status' => 'Expiring Soon'], ['status' => 'Expired']] as $query) {
        $report = rowsOfEveryPage('reports.expiry', $query);

        expect($report)->not->toBe([])
            ->and($report)->toBe(array_map('alertWithoutActions', rowsOfEveryPage('alerts.expiry', $query)));
    }
})->with(['admin', 'pharmacist']);

// The report re-sorts the combined branch queries itself (StockReports::expiry() copies expiryAlerts()'s ORDER BY). This
// fails if the two orders ever differ: 24 rows, two batches on each expiry date from 10 to 19 June (four on the 18th), and
// the earliest batch created after most of the others, so id order is not expiry order. Checked by mutation: a descending
// id and id before expiry date each fail it.
test('the Expiry Report keeps expiryAlerts()\'s order exactly, ties included, across its pages', function () {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);

    $report = rowsOfEveryPage('reports.expiry');
    $dates = array_column($report, 3);

    expect(count($report))->toBeGreaterThanOrEqual(9)
        ->and(count($dates))->toBeGreaterThan(count(array_unique($dates)))
        ->and($report[0][0])->toBe('Rec Old')
        ->and($report)->toBe(array_map('alertWithoutActions', rowsOfEveryPage('alerts.expiry')));
});

test('All Branches Expiry is every branch\'s Expiry Alerts, each with its own filter bindings', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);
    $query = ['search' => 'Rec', 'category' => $fixture['categoryB']->id, 'status' => 'Expiring Soon'];

    $report = rowsOfEveryPage('reports.expiry', ['scope' => 'all', ...$query]);
    $byBranch = collect($report)->groupBy(0)->sortKeys()->map(fn ($rows) => $rows->map(fn (array $row): array => array_slice($row, 1))->all());

    $alerts = function (Branch $branch) use ($query): array {
        $this->withSession([ActiveBranch::SESSION_KEY => $branch->id]);

        return array_map('alertWithoutActions', rowsOfEveryPage('alerts.expiry', $query));
    };
    $mainRows = $alerts($main);
    $secondRows = $alerts($fixture['second']);
    // The Inactive Third branch cannot be the active branch: its rows come from expiryAlerts() with the same filters.
    $thirdStock = new CurrentStock($organization->id, $fixture['third'], CarbonImmutable::today(), ExpiryWarning::DEFAULT_DAYS);
    $thirdRows = $thirdStock->expiryAlerts(ExpiryStatus::ExpiringSoon)->with('medicine')
        ->whereHas('medicine', fn ($medicine) => $medicine->where('name', 'like', '%Rec%')->where('medicine_category_id', $fixture['categoryB']->id))->get()
        ->map(fn (MedicineBatch $batch): array => [$batch->medicine->name, $batch->batch_number, (string) $batch->quantity_remaining, $batch->expiry_date->format('d M Y'), $thirdStock->expiryDaysLabel($batch), $thirdStock->expiryStatusOf($batch)->value])->all();

    expect($mainRows)->not->toBe([])->and($secondRows)->not->toBe([])->and($thirdRows)->not->toBe([])
        ->and($byBranch->all())->toBe(['Main Branch' => $mainRows, 'Second Branch' => $secondRows, 'Third Branch (Inactive)' => $thirdRows])
        ->and(count($report))->toBeLessThan(count(rowsOfEveryPage('reports.expiry', ['scope' => 'all'])));
});

test('the Expiry Report cards are the Expiry Alerts cards, branch by branch', function () {
    [, $organization, $main] = signedInAs('admin');
    $fixture = reportFixture($organization, $main);
    $alertCard = fn (string $html, string $label): string => preg_match('#<span>'.preg_quote($label, '#').'</span><strong>(\d+)</strong>#', $html, $match) === 1 ? $match[1] : 'missing';

    $report = $this->get(route('reports.expiry', ['status' => 'Expired']))->getContent();
    $alerts = $this->get(route('alerts.expiry'))->getContent();

    expect(statCardValue($report, 'Expired Batches'))->toBe($alertCard($alerts, 'Expired Batches'))->toBe('11')
        ->and(statCardValue($report, 'Expiring Soon'))->toBe($alertCard($alerts, 'Expiring Soon'))->toBe('13')
        ->and(statCardValue($report, 'Units at Risk'))->toBe($alertCard($alerts, 'Units at Risk'))->toBe('101');

    $all = $this->get(route('reports.expiry', ['scope' => 'all']))->getContent();
    $sum = collect([$main, $fixture['second'], $fixture['third']])
        ->map(fn (Branch $branch): array => (new CurrentStock($organization->id, $branch, CarbonImmutable::today(), ExpiryWarning::DEFAULT_DAYS))->summary());
    expect((int) statCardValue($all, 'Expired Batches'))->toBe($sum->sum('expiredBatches'))
        ->and((int) statCardValue($all, 'Expiring Soon'))->toBe($sum->sum('expiringBatches'))
        ->and((int) statCardValue($all, 'Units at Risk'))->toBe($sum->sum('unitsAtRisk'));
});
