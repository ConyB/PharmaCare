<?php

use App\Models\Branch;
use App\Models\Medicine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;

/**
 * Who may export a report (L17C, plan D26): the routes and the policies of the report pages. The Cashier gets 403 before
 * anything is read; a Pharmacist exports its own branch only; another organization's rows never appear.
 */
beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** Every export route (L17C): the six report tabs, never the Overview. */
dataset('report export routes', ['reports.sales.export', 'reports.inventory.export', 'reports.purchases.export', 'reports.low-stock.export', 'reports.expiry.export', 'reports.movements.export']);

test('the cashier gets 403 on every export before any stock, sale, purchase, movement or category is read', function (string $route) {
    signedInAs('cashier');

    // The only branch reads are the active-user middleware checking the cashier's own branch; nothing of a report runs.
    $statements = statementsOf(fn () => $this->get(route($route, ['scope' => 'all', 'period' => 'today']))->assertForbidden());

    expect(collect($statements)->filter(fn (string $sql): bool => preg_match('/`(medicines|medicine_batches|medicine_categories|system_settings|sales|purchases|suppliers|stock_movements|customers)`/', $sql) === 1)->all())->toBe([])
        ->and(collect($statements)->filter(fn (string $sql): bool => str_contains($sql, '`branches`') && ! str_contains($sql, '`branches`.`id` = ?'))->all())->toBe([]);
})->with('report export routes');

test('a guest is sent to the sign-in page', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with('report export routes');

test('there is no Overview export', function () {
    expect(Route::has('reports.index.export'))->toBeFalse()
        ->and(Route::has('reports.export'))->toBeFalse();
});

test('a pharmacist asking for All Branches exports its own branch only, like the page', function (string $route, array $query) {
    [, $organization, $main] = signedInAs('pharmacist');
    reportFixture($organization, $main);
    periodReportFixture($organization, $main);

    $rows = csvExportRows($this->get(route($route, [...$query, 'scope' => 'all'])));

    expect(array_unique(array_column(array_slice($rows, 1), 0)))->toBe([$main->name])
        ->and(count($rows) - 1)->toBe(count(csvExportRows($this->get(route($route, $query)))) - 1);
})->with([
    'sales' => ['reports.sales.export', ['period' => 'custom']],
    'inventory' => ['reports.inventory.export', []],
    'purchases' => ['reports.purchases.export', ['period' => 'custom']],
    'low stock' => ['reports.low-stock.export', []],
    'expiry' => ['reports.expiry.export', []],
    'movements' => ['reports.movements.export', ['period' => 'custom']],
]);

test('another organization\'s rows never appear, not even with All Branches', function (string $route) {
    [, $organization, $main] = signedInAs('admin');
    reportFixture($organization, $main);
    periodReportFixture($organization, $main);

    $content = $this->get(route($route, ['scope' => 'all', 'period' => 'custom']))->streamedContent();

    // The other organizations' records are all named "...Foreign..." (branch, medicine, invoice number) by the fixtures.
    expect($content)->not->toContain('Foreign')->not->toContain('99999.00');
})->with('report export routes');

test('the administrator\'s All Branches export holds every branch of the organization, Inactive ones too, and changes no active branch', function () {
    [, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $third = Branch::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Third Branch']);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Export Med']);
    foreach ([$main, $second, $third] as $branch) {
        stockBatch($medicine, $branch, 3, '2027-01-01');
    }

    $rows = csvExportRows($this->get(route('reports.inventory.export', ['scope' => 'all'])));

    expect(array_column(array_slice($rows, 1), 0))->toBe([$main->name, 'Second Branch', 'Third Branch (Inactive)'])
        ->and(session('active_branch_id'))->toBeNull();
});
