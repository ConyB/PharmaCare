<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Exceptions\PurchaseRuleViolation;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\PurchaseService;
use Database\Factories\RoleFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The SQL a callback runs, in order (transaction control statements are not queries and are not listed).
 *
 * @return list<string>
 */
function statementsOf(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $queries = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();

    return $queries;
}

/** The position of the first statement matching every pattern, or null. */
function statementPosition(array $statements, string ...$patterns): ?int
{
    foreach ($statements as $position => $sql) {
        if (collect($patterns)->every(fn (string $pattern): bool => str_contains($sql, $pattern))) {
            return $position;
        }
    }

    return null;
}

function headerFor(Supplier $supplier): array
{
    return ['supplier_id' => $supplier->id, 'supplier_invoice_number' => null, 'purchase_date' => now()->toDateString(), 'notes' => null];
}

test('create locks all branch rows FIRST, then the user, the organization, the supplier and the medicines, then reads the highest number', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicines = Medicine::factory()->count(2)->create(['organization_id' => $organization->id]);
    $items = $medicines->map(fn (Medicine $medicine) => ['medicine_id' => $medicine->id, 'quantity' => 1, 'unit_cost' => '10.00'])->all();

    $statements = statementsOf(fn () => app(PurchaseService::class)->create($admin, $branch, headerFor($supplier), $items));

    expect($statements[0])->toContain('from `branches`')->toContain('order by `id` asc')->toEndWith('for update');

    $order = [
        statementPosition($statements, 'from `branches`', 'for update'),
        statementPosition($statements, 'from `users`', 'lock in share mode'),
        statementPosition($statements, 'from `organizations`', 'lock in share mode'),
        statementPosition($statements, 'from `suppliers`', 'lock in share mode'),
        statementPosition($statements, 'from `medicines`', 'lock in share mode'),
        statementPosition($statements, 'max(`purchase_reference`)'),
        statementPosition($statements, 'insert into `purchases`'),
        statementPosition($statements, 'insert into `purchase_items`'),
    ];

    expect($order)->each->not->toBeNull()->and($order)->toBe(collect($order)->sort()->values()->all());
});

test('edit locks the one branch row FIRST, then the user, the organization, the purchase, the supplier and the medicines, with no plain read before the purchase lock', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = Purchase::factory()->withItems([[1, '10']])->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'created_by' => $admin->id]);
    $items = [['medicine_id' => $purchase->items()->first()->medicine_id, 'quantity' => 3, 'unit_cost' => '10.00']];
    $version = $purchase->updated_at->getTimestamp();
    $header = headerFor($purchase->supplier);

    $statements = statementsOf(fn () => app(PurchaseService::class)->update($admin, $branch, $purchase, $header, $items, $version));

    expect($statements[0])->toContain('from `branches`')->toContain('`id` = ?')->toEndWith('lock in share mode');

    $lock = statementPosition($statements, 'from `purchases`', 'for update');
    $order = [
        statementPosition($statements, 'from `branches`', 'lock in share mode'),
        statementPosition($statements, 'from `users`', 'lock in share mode'),
        statementPosition($statements, 'from `organizations`', 'lock in share mode'),
        $lock,
        statementPosition($statements, 'from `suppliers`', 'lock in share mode'),
        statementPosition($statements, 'from `medicines`', 'lock in share mode'),
        statementPosition($statements, 'update `purchases`'),
    ];

    expect($order)->each->not->toBeNull()->and($order)->toBe(collect($order)->sort()->values()->all());

    // Nothing but locking reads comes before the purchase row is locked.
    foreach (array_slice($statements, 0, $lock + 1) as $sql) {
        expect($sql)->toMatch('/(for update|lock in share mode)$/');
    }
});

test('the acting administrator must still be an active administrator under the lock', function (string $change) {
    [$admin, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $items = [['medicine_id' => $medicine->id, 'quantity' => 1, 'unit_cost' => '10.00']];
    $purchase = Purchase::factory()->withItems([[1, '10']])->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'created_by' => $admin->id]);

    // Another Administrator demotes or deactivates this one after the request began (the $admin object is the stale copy).
    if ($change === 'deactivated') {
        $admin->newQuery()->whereKey($admin->id)->update(['status' => RecordStatus::Inactive->value]);
    } else {
        $admin->newQuery()->whereKey($admin->id)->update(['role_id' => RoleFactory::findOrCreate(RoleCode::Pharmacist)->id]);
    }

    $service = app(PurchaseService::class);

    expect(fn () => $service->create($admin, $branch, headerFor($supplier), $items))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->update($admin, $branch, $purchase, headerFor($supplier), $items, 0))->toThrow(AuthorizationException::class);

    expect(Purchase::count())->toBe(1);
})->with(['deactivated', 'demoted']);

test('the service refuses no items, too many items and a duplicate medicine on its own', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $service = app(PurchaseService::class);
    $line = ['medicine_id' => $medicine->id, 'quantity' => 1, 'unit_cost' => '10.00'];

    expect(fn () => $service->create($admin, $branch, headerFor($supplier), []))->toThrow(PurchaseRuleViolation::class)
        ->and(fn () => $service->create($admin, $branch, headerFor($supplier), array_fill(0, 101, $line)))->toThrow(PurchaseRuleViolation::class)
        ->and(fn () => $service->create($admin, $branch, headerFor($supplier), [$line, $line]))->toThrow(PurchaseRuleViolation::class);

    expect(Purchase::count())->toBe(0);
});

test('a supplier or medicine deactivated after validation is refused under the lock', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $items = [['medicine_id' => $medicine->id, 'quantity' => 1, 'unit_cost' => '10.00']];
    $service = app(PurchaseService::class);

    $medicine->forceFill(['status' => RecordStatus::Inactive])->save();
    expect(fn () => $service->create($admin, $branch, headerFor($supplier), $items))->toThrow(PurchaseRuleViolation::class, 'valid, unique medicine');

    $medicine->forceFill(['status' => RecordStatus::Active])->save();
    $supplier->forceFill(['status' => RecordStatus::Inactive])->save();
    expect(fn () => $service->create($admin, $branch, headerFor($supplier), $items))->toThrow(PurchaseRuleViolation::class, 'valid supplier');

    expect(Purchase::count())->toBe(0);
});

test('the service refuses a total too large for the column without a database error', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    expect(fn () => app(PurchaseService::class)->create($admin, $branch, headerFor($supplier), [['medicine_id' => $medicine->id, 'quantity' => 4294967295, 'unit_cost' => '9999999999999.99']]))
        ->toThrow(PurchaseRuleViolation::class, 'too large');

    expect(Purchase::count())->toBe(0);
});
