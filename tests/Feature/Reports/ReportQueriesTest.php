<?php

use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** The SQL of one report page request. */
function reportStatements(string $route, array $query = []): array
{
    return statementsOf(fn () => test()->get(route($route, $query))->assertOk());
}

test('summary() runs once per branch of the scope, however many cards read it', function (string $route) {
    [, $organization, $main] = signedInAs('admin');
    Branch::factory()->count(2)->create(['organization_id' => $organization->id]);
    stockBatch(Medicine::factory()->create(['organization_id' => $organization->id]), $main, 3, '2026-06-20');
    $summaries = fn (array $statements): int => collect($statements)->filter(fn (string $sql): bool => str_contains($sql, 'AS saleable_units'))->count();

    expect($summaries(reportStatements($route)))->toBe(1)
        ->and($summaries(reportStatements($route, ['scope' => 'all'])))->toBe(3);
})->with(['reports.inventory', 'reports.low-stock', 'reports.expiry', 'reports.index']);

test('each period report\'s cards are ONE query over the union of the branches; the Overview runs each of them once', function (string $route, array $markers) {
    [, $organization] = signedInAs('admin');
    Branch::factory()->count(2)->create(['organization_id' => $organization->id]);

    foreach ([[], ['scope' => 'all']] as $query) {
        $statements = collect(reportStatements($route, $query));

        foreach ($markers as $marker) {
            expect($statements->filter(fn (string $sql): bool => str_contains($sql, $marker))->values()->all())->toHaveCount(1);
        }
    }
})->with([
    'sales' => ['reports.sales', ['AS transactions']],
    'purchases' => ['reports.purchases', ['AS drafts']],
    'movements' => ['reports.movements', ['AS units_out']],
    'overview' => ['reports.index', ['AS transactions', 'AS drafts']],
]);

test('a page of 9 rows runs the same number of queries as a page of 1 row, in both scopes', function (string $route, array $query) {
    [, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $add = function () use ($organization, $main, $second): void {
        $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 50]);
        stockBatch($medicine, $main, 3, '2026-06-20');
        stockBatch($medicine, $second, 2, '2026-06-01');
    };

    $add();
    $this->get(route($route, $query));   // loads the user's role and organization once, as on every later request
    $one = count(reportStatements($route, $query));
    foreach (range(2, 9) as $ignored) {
        $add();
    }

    expect(count(reportStatements($route, $query)))->toBe($one);
})->with(['reports.inventory', 'reports.low-stock', 'reports.expiry'])->with([
    'current branch' => [[]],
    'all branches' => [['scope' => 'all']],
]);

/**
 * One more row of a period report in each of the two branches, with every name the row shows (customer, seller, supplier,
 * creator, receiver, medicine, batch, user) a different record, so a missing eager load would add a query per row.
 */
function addPeriodReportRow(string $route, Branch $main, Branch $second): void
{
    $organizationId = $main->organization_id;

    foreach ([$main, $second] as $branch) {
        $user = User::factory()->pharmacist()->create(['organization_id' => $organizationId, 'branch_id' => $branch->id]);

        match ($route) {
            'reports.sales' => Sale::factory()->create(['organization_id' => $organizationId, 'branch_id' => $branch->id, 'user_id' => $user->id,
                'customer_id' => Customer::factory()->create(['organization_id' => $organizationId])->id, 'sale_date' => '2026-06-15 09:00:00']),
            // A Draft in Main (the row names its creator) and a Received purchase in Second (the row names its receiver).
            'reports.purchases' => Purchase::factory()->state($branch->is($main) ? [] : ['status' => PurchaseStatus::Received,
                'received_by' => User::factory()->pharmacist()->create(['organization_id' => $organizationId, 'branch_id' => $branch->id])->id, 'received_at' => '2026-06-15 09:30:00'])
                ->create(['organization_id' => $organizationId, 'branch_id' => $branch->id, 'created_by' => $user->id, 'purchase_date' => '2026-06-15',
                    'supplier_id' => Supplier::factory()->create(['organization_id' => $organizationId])->id]),
            'reports.movements' => StockMovement::factory()->create(['user_id' => $user->id, 'occurred_at' => '2026-06-15 09:00:00',
                'medicine_batch_id' => stockBatch(Medicine::factory()->create(['organization_id' => $organizationId]), $branch, 5, '2027-01-01')->id]),
        };
    }
}

/**
 * The SQL of one CSV export (L17C): the request and the whole streamed file.
 *
 * @param  array<string, mixed>  $query
 * @return list<string>
 */
function exportStatements(string $route, array $query = []): array
{
    return statementsOf(fn () => test()->get(route($route, $query))->assertOk()->streamedContent());
}

test('an export\'s queries grow only with the number of 500-row chunks, never with the rows: 9, 501 and 1,200 rows', function (string $route, Closure $add, array $query) {
    [$admin, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $context = ['admin' => $admin, 'organization' => $organization, 'main' => $main, 'second' => $second];

    $add($context, 9);
    $this->get(route($route, $query))->streamedContent();   // loads the user's role and organization once
    $nine = count(exportStatements($route, $query));
    $add($context, 492);
    $twoChunks = count(exportStatements($route, $query));
    $add($context, 699);
    $threeChunks = count(exportStatements($route, $query));

    // Each further chunk of 500 rows adds only its eager loads (the names: one query per relation), never a query per row.
    $perChunk = $twoChunks - $nine;
    expect($perChunk)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(3)
        ->and($threeChunks - $nine)->toBe(2 * $perChunk);
})->with([
    // Every sale has its own customer and seller, so a missing eager load would add a query per row.
    'sales' => ['reports.sales.export', function (array $context, int $count): void {
        $customers = Customer::factory()->count($count)->create(['organization_id' => $context['organization']->id]);
        $sellers = User::factory()->pharmacist()->count($count)->create(['organization_id' => $context['organization']->id, 'branch_id' => $context['main']->id]);
        foreach (range(0, $count - 1) as $i) {
            Sale::factory()->create(['organization_id' => $context['organization']->id, 'branch_id' => $i % 2 ? $context['second']->id : $context['main']->id,
                'user_id' => $sellers[$i]->id, 'customer_id' => $customers[$i]->id, 'sale_date' => '2026-06-15 09:00:00']);
        }
    }, ['scope' => 'all', 'period' => 'today']],
    // Every medicine has its own category.
    'inventory' => ['reports.inventory.export', function (array $context, int $count): void {
        Medicine::factory()->count($count)->create(['organization_id' => $context['organization']->id]);
    }, []],
]);

test('a period report page of 9 rows runs the same number of queries as a page of 1 row, in both scopes', function (string $route, array $query) {
    [, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id]);

    addPeriodReportRow($route, $main, $second);
    $this->get(route($route, $query));   // loads the user's role and organization once, as on every later request
    $one = count(reportStatements($route, $query));
    foreach (range(2, 9) as $ignored) {
        addPeriodReportRow($route, $main, $second);
    }

    expect(count(reportStatements($route, $query)))->toBe($one);
})->with(['reports.sales', 'reports.purchases', 'reports.movements'])->with([
    'current branch' => [[]],
    'all branches' => [['scope' => 'all']],
    'all branches, searched' => [['scope' => 'all', 'search' => 'a', 'period' => 'month']],
]);
