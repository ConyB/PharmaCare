<?php

use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Sale;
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
