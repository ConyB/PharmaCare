<?php

use App\Enums\MovementDirection;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Support\ActiveBranch;
use App\Support\Money;
use Illuminate\Support\Carbon;

/*
 * The period reports never compute a figure of their own (L17B, plan D26 decision 8): for one branch every row equals the
 * module page's row for the same window and filters, in the same order, and the cards equal the module page's figures;
 * an All Branches report is exactly the branch reports put together.
 */

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/**
 * The same window on the report (Period) and on a module page with Sales History's Date select. "This Month" has no
 * module preset: it is the module page's Custom Range from the 1st with no end (the report's This Month has no end).
 */
dataset('sales windows', [
    'today' => [['period' => 'today'], ['date' => 'today']],
    'last 7 days' => [['period' => 'last7'], ['date' => '7']],
    'last 30 days' => [['period' => 'last30'], ['date' => '30']],
    'this month' => [['period' => 'month'], ['date' => 'custom', 'from' => '2026-06-01']],
    'custom range' => [['period' => 'custom', 'from' => '2026-05-16', 'to' => '2026-06-09'], ['date' => 'custom', 'from' => '2026-05-16', 'to' => '2026-06-09']],
    'every date' => [['period' => 'custom'], ['date' => 'all']],
]);

/** A Sales Report row as the Sales History columns it shares: reference, date, customer, seller, total, payment, status. */
function salesReportAsHistoryRow(array $row): array
{
    return [$row[0], substr($row[1], 0, 11), $row[2], $row[3], $row[5], $row[4], $row[6]];
}

/** A Sales History row reduced to the same columns (its Date cell reads "15 Jun 2026", the time is a second element). */
function historyAsSalesReportRow(array $row): array
{
    return [$row[0], $row[1], $row[2], $row[3], $row[5], $row[6], $row[7]];
}

/** The total of the "UGX ..." texts of some rows' column, in cents. */
function rowsMoneyCents(array $rows, int $column): int
{
    return array_sum(array_map(fn (array $row): int => Money::toCents(str_replace(['UGX ', ','], '', $row[$column])), $rows));
}

test('Current Branch Sales equals Sales History row for row, for every window, with and without filters', function (array $period, array $window) {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    foreach ([[], ['search' => 'Rec'], ['payment' => 'Mobile Money'], ['status' => 'Cancelled'], ['search' => 'walk-in', 'payment' => 'Cash', 'status' => 'Completed']] as $filters) {
        $report = array_map('salesReportAsHistoryRow', rowsOfEveryPage('reports.sales', [...$period, ...$filters]));
        $history = array_map('historyAsSalesReportRow', rowsOfEveryPage('sales.index', [...$window, ...$filters]));

        expect($report)->toBe($history);
    }
    expect(rowsOfEveryPage('reports.sales', $period))->not->toBe([]);
})->with('sales windows');

test('the pharmacist\'s Sales Report equals its Sales History (every seller of the branch)', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);

    expect(array_map('salesReportAsHistoryRow', rowsOfEveryPage('reports.sales')))
        ->toBe(array_map('historyAsSalesReportRow', rowsOfEveryPage('sales.index', ['date' => '30'])))
        ->toHaveCount(11);
});

test('the Sales cards equal Sales History\'s Completed rows for the same window', function (array $period, array $window) {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.sales', $period))->getContent();
    $completed = rowsOfEveryPage('sales.index', [...$window, 'status' => 'Completed']);
    $mobile = rowsOfEveryPage('sales.index', [...$window, 'status' => 'Completed', 'payment' => 'Mobile Money']);
    $revenue = rowsMoneyCents($completed, 5);

    expect(statCardValue($html, 'Sales Revenue'))->toBe(Money::ugx(Money::fromCents($revenue)))
        ->and(statCardValue($html, 'Completed Transactions'))->toBe((string) count($completed))
        ->and(statCardValue($html, 'Average Sale Value'))->toBe(Money::ugx(Money::averageToShilling(Money::fromCents($revenue), count($completed))))
        ->and(statCardValue($html, 'Mobile Money'))->toBe(Money::ugx(Money::fromCents(rowsMoneyCents($mobile, 5))));
})->with('sales windows');

test('with Today, the Sales cards equal the dashboard\'s Today\'s Sales', function (string $role, string $label) {
    [, $organization, $main] = signedInAs($role);
    periodReportFixture($organization, $main);

    $report = $this->get(route('reports.sales', ['period' => 'today']))->getContent();
    $dashboard = $this->get(route('dashboard'))->getContent();

    expect(statCardValue($report, 'Sales Revenue'))->toBe(statCardValue($dashboard, $label))->toBe('UGX 3,500.50')
        ->and($dashboard)->toContain(statCardValue($report, 'Completed Transactions').' completed transactions');
})->with([['admin', "Today's Sales"], ['pharmacist', "Today's Pharmacy Sales"]]);

test('All Branches Sales is exactly the branch reports put together; its cards are their sum', function (array $period, array $window) {
    [, $organization, $main] = signedInAs('admin');
    $fixture = periodReportFixture($organization, $main);

    $all = rowsOfEveryPage('reports.sales', ['scope' => 'all', ...$period]);
    $byBranch = collect($all)->groupBy(2)->map(fn ($rows) => $rows->map(fn (array $row): array => salesReportAsHistoryRow([$row[0], $row[1], ...array_slice($row, 3)]))->all());

    // Main and Second through Sales History itself (the Administrator switches branch); the Inactive Third branch cannot
    // be the active branch, so its rows are its Completed and Cancelled sales of the window, newest first.
    $history = function (Branch $branch) use ($window): array {
        $this->withSession([ActiveBranch::SESSION_KEY => $branch->id]);

        return array_map('historyAsSalesReportRow', rowsOfEveryPage('sales.index', $window));
    };
    $expected = array_filter([
        'Main Branch' => $history($main),
        'Second Branch' => $history($fixture['second']),
        'Third Branch (Inactive)' => Sale::forOrganization($organization)->inBranch($fixture['third'])->with('user')->orderByDesc('sale_date')->orderByDesc('id')->get()
            ->filter(fn (Sale $sale): bool => periodContains($period, $sale->sale_date))
            ->map(fn (Sale $sale): array => [$sale->sale_reference, $sale->sale_date->format('d M Y'), $sale->customerName(), $sale->user->name, Money::ugx($sale->total_amount), $sale->payment_method->value, $sale->status->value])->values()->all(),
    ]);
    expect($byBranch->sortKeys()->all())->toBe($expected);

    // The cards: the sum of each branch's Completed sales in the window.
    $this->withSession([ActiveBranch::SESSION_KEY => $main->id]);
    $html = $this->get(route('reports.sales', ['scope' => 'all', ...$period]))->getContent();
    $completed = collect($expected)->flatten(1)->where(6, SaleStatus::Completed->value);
    expect(statCardValue($html, 'Sales Revenue'))->toBe(Money::ugx(Money::fromCents(rowsMoneyCents($completed->all(), 4))))
        ->and(statCardValue($html, 'Completed Transactions'))->toBe((string) $completed->count())
        ->and(statCardValue($html, 'Mobile Money'))->toBe(Money::ugx(Money::fromCents(rowsMoneyCents($completed->where(5, 'Mobile Money')->all(), 4))));
})->with('sales windows');

/**
 * The same window on the Purchases Report (Period) and on the Purchases list (From / To; the list has no presets).
 */
dataset('purchase windows', [
    'today' => [['period' => 'today'], ['from' => '2026-06-15', 'to' => '2026-06-15']],
    'last 7 days' => [['period' => 'last7'], ['from' => '2026-06-09']],
    'last 30 days' => [['period' => 'last30'], ['from' => '2026-05-17']],
    'this month' => [['period' => 'month'], ['from' => '2026-06-01']],
    'custom range' => [['period' => 'custom', 'from' => '2026-05-16', 'to' => '2026-06-09'], ['from' => '2026-05-16', 'to' => '2026-06-09']],
    'every date' => [['period' => 'custom'], []],
]);

/** A Purchases Report row as the Purchases list columns it shares: reference, supplier, date, total, status. */
function purchaseReportAsListRow(array $row): array
{
    return [$row[0], $row[3], $row[2], $row[5], $row[4]];
}

/** A Purchases list row reduced to the same columns. */
function purchaseListAsReportRow(array $row): array
{
    return [$row[0], $row[1], $row[2], $row[4], $row[5]];
}

/** Every row of the Purchases list; an empty list is the empty state, with no table or footer. */
function purchaseListRows(array $query): array
{
    if (str_contains(test()->get(route('purchases.index', $query))->assertOk()->getContent(), 'No purchases found.')) {
        return [];
    }

    return rowsOfEveryPage('purchases.index', $query);
}

test('Current Branch Purchases equals the Purchases list row for row, for every window, with and without filters', function (string $role, array $period, array $window) {
    [, $organization, $main] = signedInAs($role);
    $fixture = periodReportFixture($organization, $main);

    // The searches avoid the invoice number, which only the report searches (deliberate difference, PurchasesReportTest).
    foreach ([[], ['search' => 'Old Supplier'], ['status' => 'Received'], ['supplier' => $fixture['supplier']->id, 'status' => 'Draft']] as $filters) {
        $report = array_map('purchaseReportAsListRow', rowsOfEveryPage('reports.purchases', [...$period, ...$filters]));
        $list = array_map('purchaseListAsReportRow', purchaseListRows([...$window, ...$filters]));

        expect($report)->toBe($list);
    }
    expect(rowsOfEveryPage('reports.purchases', $period))->not->toBe([]);
})->with(['admin', 'pharmacist'])->with('purchase windows');

test('the Purchases cards equal the Purchases list for the same window', function (array $period, array $window) {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.purchases', $period))->getContent();
    $received = purchaseListRows([...$window, 'status' => 'Received']);

    expect(statCardValue($html, 'Total Purchases'))->toBe((string) count(purchaseListRows($window)))
        ->and(statCardValue($html, 'Received Purchases'))->toBe((string) count($received))
        ->and(statCardValue($html, 'Purchase Value'))->toBe(Money::ugx(Money::fromCents(rowsMoneyCents($received, 4))))
        ->and(statCardValue($html, 'Draft Purchases'))->toBe((string) count(purchaseListRows([...$window, 'status' => 'Draft'])));
})->with('purchase windows');

test('All Branches Purchases is exactly the branch reports put together; its cards are their sum', function (array $period, array $window) {
    [, $organization, $main] = signedInAs('admin');
    $fixture = periodReportFixture($organization, $main);

    $all = rowsOfEveryPage('reports.purchases', ['scope' => 'all', ...$period]);
    $byBranch = collect($all)->groupBy(3)->map(fn ($rows) => $rows->map(fn (array $row): array => purchaseReportAsListRow([...array_slice($row, 0, 3), ...array_slice($row, 4)]))->all());

    $list = function (Branch $branch) use ($window): array {
        $this->withSession([ActiveBranch::SESSION_KEY => $branch->id]);

        return array_map('purchaseListAsReportRow', purchaseListRows($window));
    };
    // The Inactive Third branch cannot be the active branch: its rows are its purchases of the window, newest first.
    $expected = array_filter([
        'Main Branch' => $list($main),
        'Second Branch' => $list($fixture['second']),
        'Third Branch (Inactive)' => Purchase::forOrganization($organization)->inBranch($fixture['third'])->with('supplier')->orderByDesc('purchase_date')->orderByDesc('id')->get()
            ->filter(fn (Purchase $purchase): bool => periodContains($period, $purchase->purchase_date))
            ->map(fn (Purchase $purchase): array => [$purchase->purchase_reference, $purchase->supplier->name, $purchase->purchase_date->format('d M Y'), Money::ugx($purchase->total_amount), $purchase->status->value])->values()->all(),
    ]);
    expect($byBranch->sortKeys()->all())->toBe($expected);

    $this->withSession([ActiveBranch::SESSION_KEY => $main->id]);
    $html = $this->get(route('reports.purchases', ['scope' => 'all', ...$period]))->getContent();
    $rows = collect($expected)->flatten(1);
    expect(statCardValue($html, 'Total Purchases'))->toBe((string) $rows->count())
        ->and(statCardValue($html, 'Received Purchases'))->toBe((string) $rows->where(4, 'Received')->count())
        ->and(statCardValue($html, 'Purchase Value'))->toBe(Money::ugx(Money::fromCents(rowsMoneyCents($rows->where(4, 'Received')->all(), 3))))
        ->and(statCardValue($html, 'Draft Purchases'))->toBe((string) $rows->where(4, 'Draft')->count());
})->with('purchase windows');

/**
 * A Stock Movement Report row as the Stock Movements page's columns: date, medicine, batch, type, direction, quantity,
 * reference, user (the page's Date cell reads "15 Jun 2026", its time is a second element).
 */
function movementReportAsLedgerRow(array $row): array
{
    return [substr($row[0], 0, 11), ...array_slice($row, 1, 7)];
}

/** A Stock Movements page row in the report's words: its missing batch and user texts and its IN / OUT. */
function ledgerAsMovementReportRow(array $row): array
{
    return [$row[0], $row[1], $row[2] === 'Unavailable batch' ? '—' : $row[2], $row[3], MovementDirection::from($row[4])->shortLabel(), $row[5], $row[6], $row[7] === 'Unattributed' ? 'Unavailable' : $row[7]];
}

/** The units of some report-shaped rows (direction at $direction, quantity next to it) moved in one direction. */
function rowsUnits(array $rows, string $wanted, int $direction): int
{
    return array_sum(array_map(fn (array $row): int => $row[$direction] === $wanted ? (int) $row[$direction + 1] : 0, $rows));
}

// The Stock Movements page takes the same Date select, From and To as Sales History, so the sales windows apply.
test('Current Branch Stock Movement equals the Stock Movements page row for row, for every window, with and without filters', function (string $role, array $period, array $window) {
    [, $organization, $main] = signedInAs($role);
    periodReportFixture($organization, $main);

    foreach ([[], ['search' => 'Rec Cashier'], ['search' => 'REF-SALE'], ['type' => 'SALE'], ['search' => 'MV-', 'type' => 'ADJUSTMENT_IN']] as $filters) {
        $report = array_map('movementReportAsLedgerRow', rowsOfEveryPage('reports.movements', [...$period, ...$filters]));
        $ledger = array_map('ledgerAsMovementReportRow', rowsOfEveryPage('stock-movements.index', [...$window, ...$filters]));

        expect($report)->toBe($ledger);
    }
    expect(rowsOfEveryPage('reports.movements', $period))->not->toBe([]);
})->with(['admin', 'pharmacist'])->with('sales windows');

test('the Stock Movement cards equal the Stock Movements page\'s rows for the same window', function (array $period, array $window) {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);

    $html = $this->get(route('reports.movements', $period))->getContent();
    $ledger = array_map('ledgerAsMovementReportRow', rowsOfEveryPage('stock-movements.index', $window));

    expect(statCardValue($html, 'Stock In'))->toBe((string) rowsUnits($ledger, 'In', 4))
        ->and(statCardValue($html, 'Stock Out'))->toBe((string) rowsUnits($ledger, 'Out', 4))
        ->and(statCardValue($html, 'Movement Records'))->toBe((string) count($ledger));
})->with('sales windows');

test('All Branches Stock Movement is exactly the branch reports put together; its cards are their sum', function (array $period, array $window) {
    [, $organization, $main] = signedInAs('admin');
    $fixture = periodReportFixture($organization, $main);

    $all = rowsOfEveryPage('reports.movements', ['scope' => 'all', ...$period]);
    $byBranch = collect($all)->groupBy(1)->map(fn ($rows) => $rows->map(fn (array $row): array => movementReportAsLedgerRow([$row[0], ...array_slice($row, 2)]))->all());

    $ledger = function (Branch $branch) use ($window): array {
        $this->withSession([ActiveBranch::SESSION_KEY => $branch->id]);

        return array_map('ledgerAsMovementReportRow', rowsOfEveryPage('stock-movements.index', $window));
    };
    // The Inactive Third branch cannot be the active branch: its rows are its movements of the window, newest first.
    $expected = array_filter([
        'Main Branch' => $ledger($main),
        'Second Branch' => $ledger($fixture['second']),
        'Third Branch (Inactive)' => StockMovement::forOrganization($organization)->inBranch($fixture['third'])->with(['medicine', 'batch', 'user'])->orderByDesc('occurred_at')->orderByDesc('id')->get()
            ->filter(fn (StockMovement $movement): bool => periodContains($period, $movement->occurred_at))
            ->map(fn (StockMovement $movement): array => [$movement->occurred_at->format('d M Y'), $movement->medicine->name, $movement->batch?->batch_number ?? '—', $movement->movement_type->label(),
                $movement->direction->shortLabel(), (string) $movement->quantity, $movement->reference_number ?? '—', $movement->user?->name ?? 'Unavailable'])->values()->all(),
    ]);
    expect($byBranch->sortKeys()->all())->toBe($expected);

    $this->withSession([ActiveBranch::SESSION_KEY => $main->id]);
    $html = $this->get(route('reports.movements', ['scope' => 'all', ...$period]))->getContent();
    $rows = collect($expected)->flatten(1)->all();
    expect(statCardValue($html, 'Stock In'))->toBe((string) rowsUnits($rows, 'In', 4))
        ->and(statCardValue($html, 'Stock Out'))->toBe((string) rowsUnits($rows, 'Out', 4))
        ->and(statCardValue($html, 'Movement Records'))->toBe((string) count($rows));
})->with('sales windows');

/** Whether a date-time is inside a report window of the fixture's clock (2026-06-15), for rows read without a page. */
function periodContains(array $period, Carbon $at): bool
{
    $day = $at->toDateString();

    return match ($period['period']) {
        'today' => $day === '2026-06-15',
        'last7' => $day >= '2026-06-09',
        'last30' => $day >= '2026-05-17',
        'month' => $day >= '2026-06-01',
        default => (! isset($period['from']) || $day >= $period['from']) && (! isset($period['to']) || $day <= $period['to']),
    };
}
