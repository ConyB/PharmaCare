<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * An export's file name and its zero-row path (L17C, plan D26): "<report>-<scope>[-<period>]-<Kampala date>.csv"; with no
 * rows, back to the report with the same query string and the frozen warning toast, and no file.
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** The file name of an export, from its attachment header. */
function exportFileName(string $route, array $query = []): string
{
    $disposition = test()->get(route($route, $query))->assertOk()->headers->get('Content-Disposition');
    expect(preg_match('/^attachment; filename="([^"]+)"$/', (string) $disposition, $match))->toBe(1);

    return $match[1];
}

test('each tab names its file by report, scope and Kampala date; the stock tabs have no period part', function (string $route, array $query, string $name) {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);
    periodReportFixture($organization, $main);

    expect(exportFileName($route, $query))->toBe($name);
})->with([
    'sales, current branch' => ['reports.sales.export', [], 'sales-current-branch-last-30-days-2026-06-15.csv'],
    'sales, all branches' => ['reports.sales.export', ['scope' => 'all'], 'sales-all-branches-last-30-days-2026-06-15.csv'],
    'inventory, current branch' => ['reports.inventory.export', [], 'inventory-current-branch-2026-06-15.csv'],
    'inventory, all branches (the period is ignored)' => ['reports.inventory.export', ['scope' => 'all', 'period' => 'today'], 'inventory-all-branches-2026-06-15.csv'],
    'purchases, current branch' => ['reports.purchases.export', ['period' => 'today'], 'purchases-current-branch-today-2026-06-15.csv'],
    'purchases, all branches' => ['reports.purchases.export', ['scope' => 'all', 'period' => 'month'], 'purchases-all-branches-this-month-2026-06-15.csv'],
    'low stock, current branch' => ['reports.low-stock.export', [], 'low-stock-current-branch-2026-06-15.csv'],
    'low stock, all branches' => ['reports.low-stock.export', ['scope' => 'all'], 'low-stock-all-branches-2026-06-15.csv'],
    'expiry, current branch' => ['reports.expiry.export', [], 'expiry-current-branch-2026-06-15.csv'],
    'expiry, all branches' => ['reports.expiry.export', ['scope' => 'all'], 'expiry-all-branches-2026-06-15.csv'],
    'movements, current branch' => ['reports.movements.export', ['period' => 'last7'], 'movements-current-branch-last-7-days-2026-06-15.csv'],
    'movements, all branches' => ['reports.movements.export', ['scope' => 'all', 'period' => 'last30'], 'movements-all-branches-last-30-days-2026-06-15.csv'],
]);

test('a custom range names both dates, one of them, or all dates', function (array $query, string $period) {
    [, $organization, $main] = signedInAs('admin');
    periodReportFixture($organization, $main);

    expect(exportFileName('reports.sales.export', ['period' => 'custom', ...$query]))->toBe('sales-current-branch-'.$period.'-2026-06-15.csv');
})->with([
    'both dates' => [['from' => '2026-06-01', 'to' => '2026-06-10'], '2026-06-01-to-2026-06-10'],
    'a start only' => [['from' => '2026-06-01'], 'from-2026-06-01'],
    'an end only' => [['to' => '2026-06-10'], 'up-to-2026-06-10'],
    'no date' => [[], 'all-dates'],
]);

test('a pharmacist\'s scope=all is still the current branch in the file name', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    reportFixture($organization, $main);

    expect(exportFileName('reports.inventory.export', ['scope' => 'all']))->toBe('inventory-current-branch-2026-06-15.csv');
});

test('one "today" per request: an export built across midnight is named after the day its rows were measured for', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 10]);
    stockBatch($medicine, $main, 4, '2026-06-14');
    stockBatch($medicine, $second, 3, '2026-06-14');
    $this->get(route('reports.inventory'));   // loads the user's role and organization before the clock trick
    $this->travelTo(Carbon::parse('2026-06-14 23:59:59'));

    // As in ReportTodayTest: right after CurrentStock reads the warning days (it has read "today" just before), the clock
    // moves past midnight once. The name, the period and every branch must still use the 14th.
    $moved = false;
    DB::listen(function ($query) use (&$moved) {
        if (! $moved && str_contains($query->sql, 'expiry_warning_days')) {
            $moved = true;
            $this->travelTo(Carbon::parse('2026-06-15 00:00:01'));
        }
    });

    $response = $this->get(route('reports.inventory.export', ['scope' => 'all']));

    // Both batches expire on the 14th: still saleable that day in BOTH branches (on the 15th they would be 0).
    expect($moved)->toBeTrue()
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="inventory-all-branches-2026-06-14.csv"')
        ->and(array_column(array_slice(csvExportRows($response), 1), 5))->toBe(['4', '3']);
});

test('a sale made late on the 14th is in the "today" export named after the 14th, across midnight', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id, 'user_id' => $admin->id, 'sale_date' => '2026-06-14 23:00:00', 'sale_reference' => 'SAL-2026-000014']);
    $this->get(route('reports.sales'));
    $this->travelTo(Carbon::parse('2026-06-14 23:59:59'));

    $moved = false;
    DB::listen(function ($query) use (&$moved) {
        if (! $moved && str_contains($query->sql, 'expiry_warning_days')) {
            $moved = true;
            $this->travelTo(Carbon::parse('2026-06-15 00:00:01'));
        }
    });

    $response = $this->get(route('reports.sales.export', ['period' => 'today']));

    expect($moved)->toBeTrue()
        ->and($response->headers->get('Content-Disposition'))->toBe('attachment; filename="sales-current-branch-today-2026-06-14.csv"')
        ->and(array_column(array_slice(csvExportRows($response), 1), 1))->toBe(['SAL-2026-000014']);
});

test('a direct request with no rows goes back to the report with the same query string and the warning toast, and sends no file', function (string $route, string $page, array $query) {
    signedInAs('admin');

    $response = $this->get(route($route, $query));

    $response->assertRedirect(route($page, $query))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'There are no filtered report rows to export.'])
        ->assertHeaderMissing('Content-Disposition');
})->with([
    'sales' => ['reports.sales.export', 'reports.sales', ['scope' => 'all', 'period' => 'month', 'search' => 'nothing', 'payment' => 'Cash']],
    'inventory' => ['reports.inventory.export', 'reports.inventory', ['search' => 'nothing', 'category' => 'all', 'status' => 'Low Stock']],
    'purchases' => ['reports.purchases.export', 'reports.purchases', ['period' => 'today', 'supplier' => 'all']],
    'low stock' => ['reports.low-stock.export', 'reports.low-stock', ['scope' => 'all']],
    'expiry' => ['reports.expiry.export', 'reports.expiry', ['status' => 'Expired']],
    'movements' => ['reports.movements.export', 'reports.movements', ['type' => 'SALE', 'period' => 'last7']],
]);

test('an invalid period exports nothing: back to the report with its message, the warning toast and no file', function (string $route, string $page, array $query) {
    [, $organization, $main] = signedInAs('pharmacist');
    periodReportFixture($organization, $main);

    $response = $this->get(route($route, $query));

    $response->assertRedirect(route($page, $query))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'There are no filtered report rows to export.'])
        ->assertHeaderMissing('Content-Disposition');
    $this->followRedirects($response)->assertSee('There are no filtered report rows to export.');
})->with([
    'start after end' => ['reports.sales.export', 'reports.sales', ['period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-01']],
    'after today' => ['reports.purchases.export', 'reports.purchases', ['period' => 'custom', 'to' => '2026-06-16']],
    'before 2000' => ['reports.movements.export', 'reports.movements', ['period' => 'custom', 'from' => '1999-12-31']],
]);

test('the export ignores the page number: every row, not one page', function () {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);

    $rows = csvExportRows($this->get(route('reports.inventory.export', ['page' => 2])));

    // The fixture's Main branch has 15 medicines (8 on page 1, 7 on page 2).
    expect(count($rows) - 1)->toBe(Medicine::where('organization_id', $organization->id)->count());
});
