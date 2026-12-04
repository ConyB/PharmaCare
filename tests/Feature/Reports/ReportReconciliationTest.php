<?php

use App\Enums\StockStatus;
use App\Models\Branch;
use App\Models\Medicine;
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
