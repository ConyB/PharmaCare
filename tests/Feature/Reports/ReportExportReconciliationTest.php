<?php

use Illuminate\Support\Carbon;

/**
 * The file is the report (L17C, plan D26 decision 8): for every tab, scope, role and filter, the export's data rows are
 * EXACTLY the rows of every page of the report (same order, same count) with the page's values in the file's formats.
 *
 * The expected rows are built from the page HTML only (rowsOfEveryPage() and pageRowsAsCsv()), never from the export's
 * columns or CsvExport, so this test cannot prove the export with its own code.
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('the file holds exactly the rows of every page of the report, in the page\'s order, with the page\'s values', function (string $tab, string $role, array $query) {
    [, $organization, $main] = signedInAs($role);
    $stock = reportFixture($organization, $main);
    $period = periodReportFixture($organization, $main);
    // Filter values that are ids come from the fixtures.
    $query = array_map(fn (mixed $value): mixed => match ($value) {
        ':categoryA' => (string) $stock['categoryA']->id,
        ':supplier' => (string) $period['supplier']->id,
        default => $value,
    }, $query);
    $allBranches = $role === 'admin' && ($query['scope'] ?? '') === 'all';

    $page = rowsOfEveryPage('reports.'.$tab, $query);
    $expected = pageRowsAsCsv($tab, $page, $allBranches ? null : $main->name, $tab === 'inventory' ? inventoryStrengthsOfEveryPage($query) : []);
    $file = csvExportRows($this->get(route('reports.'.$tab.'.export', $query)));

    expect($page)->not->toBe([])
        ->and($file[0])->toBe(pageHeadersAsCsv($this->get(route('reports.'.$tab, $query))->getContent(), $tab))
        ->and(array_slice($file, 1))->toBe($expected);
    if ($allBranches) {
        // Every branch of the organization appears, Inactive ones too: the file is the union of the branch reports.
        expect(array_unique(array_column($expected, 0)))->toContain($main->name, 'Second Branch', 'Third Branch (Inactive)');
    }
})->with([
    'sales, administrator, current branch' => ['sales', 'admin', []],
    'sales, pharmacist, filtered' => ['sales', 'pharmacist', ['period' => 'last7', 'payment' => 'Cash']],
    'sales, administrator, all branches, custom period' => ['sales', 'admin', ['scope' => 'all', 'period' => 'custom', 'from' => '2026-05-17', 'to' => '2026-06-14']],
    'sales, administrator, all branches, searched' => ['sales', 'admin', ['scope' => 'all', 'search' => 'walk-in', 'status' => 'Completed']],
    'inventory, administrator, current branch' => ['inventory', 'admin', []],
    'inventory, pharmacist, filtered' => ['inventory', 'pharmacist', ['category' => ':categoryA', 'status' => 'Low Stock']],
    'inventory, administrator, all branches' => ['inventory', 'admin', ['scope' => 'all']],
    'inventory, administrator, all branches, searched' => ['inventory', 'admin', ['scope' => 'all', 'search' => 'Rec Para']],
    'purchases, administrator, current branch' => ['purchases', 'admin', ['period' => 'custom']],
    'purchases, pharmacist, filtered' => ['purchases', 'pharmacist', ['period' => 'month', 'supplier' => ':supplier', 'status' => 'Received']],
    'purchases, administrator, all branches, custom period' => ['purchases', 'admin', ['scope' => 'all', 'period' => 'custom', 'from' => '2026-05-20']],
    'low stock, administrator, current branch' => ['low-stock', 'admin', []],
    'low stock, pharmacist, filtered' => ['low-stock', 'pharmacist', ['status' => 'Low Stock', 'search' => 'Rec']],
    'low stock, administrator, all branches' => ['low-stock', 'admin', ['scope' => 'all']],
    'expiry, administrator, current branch' => ['expiry', 'admin', []],
    'expiry, pharmacist, filtered' => ['expiry', 'pharmacist', ['status' => 'Expired', 'category' => ':categoryA']],
    'expiry, administrator, all branches' => ['expiry', 'admin', ['scope' => 'all']],
    'movements, administrator, current branch' => ['movements', 'admin', ['period' => 'custom']],
    'movements, pharmacist, filtered' => ['movements', 'pharmacist', ['period' => 'last30', 'type' => 'SALE']],
    'movements, administrator, all branches, custom period' => ['movements', 'admin', ['scope' => 'all', 'period' => 'custom', 'to' => '2026-06-10']],
    'movements, administrator, all branches, searched' => ['movements', 'admin', ['scope' => 'all', 'period' => 'custom', 'search' => 'MV-']],
]);

test('a pharmacist\'s scope=all exports the same rows as its plain report, every one in its own branch', function (string $tab) {
    [, $organization, $main] = signedInAs('pharmacist');
    reportFixture($organization, $main);
    periodReportFixture($organization, $main);

    $expected = pageRowsAsCsv($tab, rowsOfEveryPage('reports.'.$tab, ['period' => 'custom']), $main->name, $tab === 'inventory' ? inventoryStrengthsOfEveryPage() : []);
    $file = csvExportRows($this->get(route('reports.'.$tab.'.export', ['scope' => 'all', 'period' => 'custom'])));

    expect(array_slice($file, 1))->toBe($expected);
})->with(['sales', 'inventory', 'purchases', 'low-stock', 'expiry', 'movements']);
