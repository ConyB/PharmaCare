<?php

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** The L17A report pages, with a few filter combinations each. */
dataset('report pages', [
    'inventory' => ['reports.inventory', [[], ['status' => 'Low Stock'], ['search' => 'x', 'page' => 1]]],
    'low stock' => ['reports.low-stock', [[], ['status' => 'Out of Stock'], ['search' => 'x', 'page' => 1]]],
    'expiry' => ['reports.expiry', [[], ['status' => 'Expired'], ['search' => 'x', 'page' => 1]]],
    'sales' => ['reports.sales', [[], ['period' => 'today', 'status' => 'Cancelled'], ['period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-01'], ['search' => 'x', 'payment' => 'Cash', 'page' => 1]]],
    'purchases' => ['reports.purchases', [[], ['period' => 'month', 'status' => 'Draft'], ['period' => 'custom', 'from' => '1999-12-31'], ['search' => 'INV', 'supplier' => '1', 'page' => 1]]],
    'overview' => ['reports.index', [[], ['period' => 'today'], ['period' => 'custom', 'from' => '2026-06-10', 'to' => '2026-06-01']]],
    'movements' => ['reports.movements', [[], ['period' => 'last7', 'type' => 'SALE'], ['period' => 'custom', 'from' => '2026-06-16'], ['search' => 'MV-', 'type' => 'unknown', 'page' => 1]]],
]);

// The test environment keeps sessions and the cache in memory (phpunit.xml: SESSION_DRIVER and CACHE_STORE are `array`),
// so a page request writes no session or cache row; nothing is excluded from the statement check below.
test('a report writes nothing, in either scope, for both roles', function (string $route, array $queries, string $role) {
    [, $organization, $main] = signedInAs($role);
    reportFixture($organization, $main);
    periodReportFixture($organization, $main);

    $tables = ['branches', 'medicines', 'medicine_categories', 'medicine_batches', 'stock_movements', 'purchases', 'sales', 'receipts', 'prescriptions', 'system_settings', 'customers', 'suppliers', 'users'];
    $snapshot = fn (): array => collect($tables)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])->all();
    $before = $snapshot();

    $statements = statementsOf(function () use ($route, $queries) {
        foreach ($queries as $query) {
            $this->get(route($route, $query))->assertOk();
            $this->get(route($route, [...$query, 'scope' => 'all']))->assertOk();
        }
    });

    expect($snapshot())->toBe($before)
        ->and(collect($statements)->filter(fn (string $sql): bool => preg_match('/^\s*(insert|update|delete|replace)\b/i', $sql) === 1)->all())->toBe([])
        ->and(collect($statements)->filter(fn (string $sql): bool => preg_match('/for update|for share|lock in share mode/i', $sql) === 1)->all())->toBe([]);
})->with('report pages')->with(['admin', 'pharmacist']);

test('the report classes and views never write, lock or cache', function (string $path) {
    $source = file_get_contents(base_path($path));

    expect($source)->not->toMatch('/->(save|update|delete|forceDelete|create|insert|increment|decrement|forceFill|markVoided)\s*\(/')
        ->not->toMatch('/::(create|insert|update|query\(\)->update)\s*\(/')
        ->not->toMatch('/lockForUpdate|sharedLock|Cache::|cache\(/');
})->with([
    'app/Http/Controllers/ReportController.php',
    'app/Support/ReportScope.php',
    'app/Support/StockReports.php',
    'app/Support/ReportPeriod.php',
    'app/Support/PeriodReports.php',
    // Every report view (the dataset is built before the application boots, hence the plain path).
    ...array_map(fn (string $file): string => 'resources/views/reports/'.basename($file), glob(__DIR__.'/../../../resources/views/reports/*.blade.php')),
]);
