<?php

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\PaymentMethod;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SaleStatus;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Models\StockMovement;
use App\Services\SaleCheckoutService;
use App\Support\SaleFieldRules;
use Database\Factories\RoleFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [$this->organization, $this->branch] = organizationWithMainBranch();
    $this->cashier = userWithRole('cashier', $this->organization, $this->branch);
    $this->service = app(SaleCheckoutService::class);
});

/** Nothing of a sale exists and the batches hold what they held. */
function expectNothingSold(MedicineBatch ...$batches): void
{
    expect(Sale::count())->toBe(0)->and(SaleItem::count())->toBe(0)->and(SaleItemBatch::count())->toBe(0)->and(Receipt::count())->toBe(0)
        ->and(StockMovement::query()->where('movement_type', MovementType::Sale->value)->count())->toBe(0);

    foreach ($batches as $batch) {
        expect($batch->fresh()->quantity_remaining)->toBe($batch->quantity_remaining);
    }
}

test('a Cash sale across two batches saves every column of the sale, its items, allocations, movements and receipt', function () {
    $paracetamol = saleMedicine($this->organization, '1500.50', ['name' => 'Paracetamol', 'strength' => '500mg']);
    $amoxicillin = saleMedicine($this->organization, '200.00');
    $nearest = stockBatch($paracetamol, $this->branch, 20, '2026-12-31');
    $next = stockBatch($paracetamol, $this->branch, 50, '2027-05-31');
    $single = stockBatch($amoxicillin, $this->branch, 10, '2027-01-31');
    $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);

    // Amoxicillin was added to the cart first: the items keep the cart order. 25 x 1,500.50 + 3 x 200 = 38,112.50.
    $sale = $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$amoxicillin, 3], [$paracetamol, 25]], [
        'customer_id' => (string) $customer->id, 'amount_paid' => '40000',
    ]));

    $sale = $sale->fresh();
    expect($sale->only(['organization_id', 'branch_id', 'customer_id', 'user_id', 'sale_reference', 'subtotal', 'total_amount', 'amount_paid', 'change_amount', 'notes']))->toBe([
        'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'customer_id' => $customer->id, 'user_id' => $this->cashier->id,
        'sale_reference' => 'SAL-2026-000001', 'subtotal' => '38112.50', 'total_amount' => '38112.50', 'amount_paid' => '40000.00', 'change_amount' => '1887.50', 'notes' => null,
    ])
        ->and($sale->sale_date->format('Y-m-d H:i:s'))->toBe('2026-06-15 10:00:00')
        ->and($sale->payment_method)->toBe(PaymentMethod::Cash)
        ->and($sale->status)->toBe(SaleStatus::Completed);

    $items = $sale->items()->get();
    expect($items->map->only(['medicine_id', 'quantity', 'unit_price', 'line_total'])->all())->toBe([
        ['medicine_id' => $amoxicillin->id, 'quantity' => 3, 'unit_price' => '200.00', 'line_total' => '600.00'],
        ['medicine_id' => $paracetamol->id, 'quantity' => 25, 'unit_price' => '1500.50', 'line_total' => '37512.50'],
    ]);

    expect(SaleItemBatch::query()->orderBy('id')->get()->map(fn (SaleItemBatch $row): array => [$row->sale_item_id, $row->medicine_batch_id, $row->quantity])->all())->toBe([
        [$items[0]->id, $single->id, 3],
        [$items[1]->id, $nearest->id, 20],
        [$items[1]->id, $next->id, 5],
    ])
        ->and([$nearest->fresh()->quantity_remaining, $next->fresh()->quantity_remaining, $single->fresh()->quantity_remaining])->toBe([0, 45, 7]);

    $movements = StockMovement::query()->orderBy('id')->get();
    expect($movements)->toHaveCount(3)
        ->and($movements->map(fn (StockMovement $movement): array => [$movement->medicine_batch_id, $movement->medicine_id, $movement->quantity])->all())->toBe([
            [$single->id, $amoxicillin->id, 3], [$nearest->id, $paracetamol->id, 20], [$next->id, $paracetamol->id, 5],
        ]);
    foreach ($movements as $movement) {
        expect($movement->only(['organization_id', 'branch_id', 'user_id', 'reference_type', 'reference_id', 'reference_number', 'notes']))->toBe([
            'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'user_id' => $this->cashier->id,
            'reference_type' => 'Sale', 'reference_id' => $sale->id, 'reference_number' => 'SAL-2026-000001', 'notes' => 'Stock issued through FEFO POS sale.',
        ])
            ->and($movement->movement_type)->toBe(MovementType::Sale)
            ->and($movement->direction)->toBe(MovementDirection::Out)
            ->and($movement->occurred_at->format('Y-m-d H:i:s'))->toBe('2026-06-15 10:00:00');
    }

    $receipt = Receipt::sole();
    expect($receipt->only(['organization_id', 'branch_id', 'sale_id', 'receipt_number', 'issued_by']))->toBe([
        'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'sale_id' => $sale->id, 'receipt_number' => 'RCP-2026-000001', 'issued_by' => $this->cashier->id,
    ])
        ->and($receipt->issued_at->format('Y-m-d H:i:s'))->toBe('2026-06-15 10:00:00');
});

test('allocations of every item add up to its quantity and every allocated batch is in the sale branch', function () {
    $medicine = saleMedicine($this->organization);
    foreach ([['2026-07-01', 4], ['2026-08-01', 4], ['2026-09-01', 4]] as [$expiry, $quantity]) {
        stockBatch($medicine, $this->branch, $quantity, $expiry);
    }

    $sale = $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 10]]));

    $item = $sale->items()->sole();
    expect((int) $item->allocations()->sum('quantity'))->toBe(10)
        ->and($item->allocations()->with('batch')->get()->every(fn (SaleItemBatch $row): bool => $row->batch->branch_id === $this->branch->id))->toBeTrue()
        ->and(MedicineBatch::query()->where('medicine_id', $medicine->id)->orderBy('expiry_date')->pluck('quantity_remaining')->all())->toBe([0, 0, 2]);
});

test('Mobile Money ignores any posted amount: the amount paid is the total and the change 0', function () {
    $medicine = saleMedicine($this->organization, '2500.00');
    stockBatch($medicine, $this->branch, 10, '2027-01-01');

    $sale = $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 2]], ['payment_method' => 'Mobile Money', 'amount_paid' => 'not a number']));

    expect($sale->fresh()->only(['total_amount', 'amount_paid', 'change_amount']))->toBe(['total_amount' => '5000.00', 'amount_paid' => '5000.00', 'change_amount' => '0.00'])
        ->and($sale->fresh()->payment_method)->toBe(PaymentMethod::MobileMoney);
});

test('SAL and RCP numbers run per organization and year, independent of PUR and ADJ numbers and of other organizations', function () {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 10, '2027-01-01');
    Purchase::factory()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'purchase_reference' => 'PUR-2026-000009']);
    StockMovement::factory()->create(['medicine_batch_id' => stockBatch($medicine, $this->branch, 0, '2027-01-01')->id, 'reference_number' => 'ADJ-2026-000004']);
    Sale::factory()->withReceipt()->create(['sale_reference' => 'SAL-2026-000077']);   // another organization

    $first = $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 1]]));
    $second = $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 1]]));
    $this->travelTo(Carbon::parse('2027-01-01 00:00:05'));
    stockBatch($medicine, $this->branch, 5, '2028-01-01');
    $nextYear = $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 1]]));

    expect([$first->sale_reference, $second->sale_reference, $nextYear->sale_reference])->toBe(['SAL-2026-000001', 'SAL-2026-000002', 'SAL-2027-000001'])
        ->and([$first->receipt->receipt_number, $second->receipt->receipt_number, $nextYear->receipt->receipt_number])->toBe(['RCP-2026-000001', 'RCP-2026-000002', 'RCP-2027-000001']);
});

test('the locks are taken in the documented order and nothing but locking reads comes before the last batch lock', function () {
    $first = saleMedicine($this->organization);
    $second = saleMedicine($this->organization);
    stockBatch($first, $this->branch, 5, '2027-01-01');
    stockBatch($second, $this->branch, 5, '2027-01-01');
    $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
    $payload = salePayload($this->branch, [[$second, 1], [$first, 1]], ['customer_id' => (string) $customer->id]);
    $this->cashier->load('role');   // the role is read before the transaction (in a request, by the middleware)

    $statements = statementsOf(fn () => $this->service->checkout($this->cashier, $this->branch, $payload));

    expect($statements[0])->toContain('from `branches`')->toEndWith('lock in share mode');

    $batchLocks = array_keys(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'from `medicine_batches`') && str_ends_with($sql, 'for update')));
    $lastLock = max($batchLocks);
    $order = [
        statementPosition($statements, 'from `branches`', 'lock in share mode'),
        statementPosition($statements, 'from `users`', 'lock in share mode'),
        statementPosition($statements, 'from `organizations`', 'for update'),
        statementPosition($statements, 'from `customers`', 'lock in share mode'),
        statementPosition($statements, 'from `medicines`', 'order by `id` asc', 'for update'),
        min($batchLocks),
        $lastLock,
        statementPosition($statements, 'order by `sale_reference` desc limit 1'),
        statementPosition($statements, 'order by `receipt_number` desc limit 1'),
        statementPosition($statements, 'insert into `sales`'),
        statementPosition($statements, 'insert into `sale_items`'),
        statementPosition($statements, 'insert into `sale_item_batches`'),
        statementPosition($statements, 'update `medicine_batches`'),
        statementPosition($statements, 'insert into `stock_movements`'),
        statementPosition($statements, 'insert into `receipts`'),
    ];

    expect($order)->each->not->toBeNull()->and($order)->toBe(collect($order)->sort()->values()->all())
        ->and($batchLocks)->toHaveCount(2);

    foreach (array_slice($statements, 0, $lastLock + 1) as $sql) {
        expect($sql)->toMatch('/(for update|lock in share mode)$/');
    }
});

test('a refused checkout saves nothing and says why', function (Closure $arrange, string $message) {
    $medicine = saleMedicine($this->organization, '1000.00', ['name' => 'Cetirizine', 'strength' => '10mg']);
    $batch = stockBatch($medicine, $this->branch, 5, '2027-01-01');
    [$payload, $batches] = $arrange($this, $medicine, $batch);

    expect(fn () => $this->service->checkout($this->cashier, $this->branch, $payload))->toThrow(SaleRuleViolation::class, $message);

    expectNothingSold($batch, ...$batches);
})->with([
    'short stock: the message shows what is available' => [fn ($test, $medicine) => [salePayload($test->branch, [[$medicine, 6]]), []], 'Only 5 saleable units of Cetirizine 10mg are currently available.'],
    'inactive medicine' => [function ($test, $medicine) {
        $payload = salePayload($test->branch, [[$medicine, 1]]);
        Medicine::query()->whereKey($medicine->id)->update(['status' => RecordStatus::Inactive->value]);

        return [$payload, []];
    }, 'Cetirizine 10mg is inactive and can no longer be sold. Remove it from the cart.'],
    'medicine priced 0' => [function ($test, $medicine) {
        Medicine::query()->whereKey($medicine->id)->update(['selling_price' => '0.00']);

        return [salePayload($test->branch, [[$medicine, 1]]), []];
    }, 'Cetirizine 10mg has no selling price and cannot be sold. Ask an Administrator or Pharmacist to set its price.'],
    'another organization\'s medicine' => [function ($test) {
        $foreign = saleMedicine(Organization::factory()->create());

        return [salePayload($test->branch, [[$foreign, 1]]), []];
    }, SaleFieldRules::MEDICINE_GONE_MESSAGE],
    'price changed after the page was loaded' => [function ($test, $medicine) {
        $payload = salePayload($test->branch, [[$medicine, 2]]);
        Medicine::query()->whereKey($medicine->id)->update(['selling_price' => '1250.00']);

        return [[...$payload, 'amount_paid' => '5000'], []];
    }, 'Prices changed after the Point of Sale was opened. The new total is UGX 2,500. Check the cart and complete the sale again.'],
    'cash below the total' => [fn ($test, $medicine) => [salePayload($test->branch, [[$medicine, 2]], ['amount_paid' => '1999.99']), []], SaleFieldRules::CASH_SHORT_MESSAGE],
    'cash more than UGX 1,000,000 above the total' => [fn ($test, $medicine) => [salePayload($test->branch, [[$medicine, 2]], ['amount_paid' => '1002000.01']), []], SaleFieldRules::CASH_TOO_MUCH_MESSAGE],
    'inactive customer' => [function ($test, $medicine) {
        $customer = Customer::factory()->inactive()->create(['organization_id' => $test->organization->id]);

        return [salePayload($test->branch, [[$medicine, 1]], ['customer_id' => (string) $customer->id]), []];
    }, SaleFieldRules::CUSTOMER_MESSAGE],
    'another organization\'s customer' => [function ($test, $medicine) {
        $customer = Customer::factory()->create();

        return [salePayload($test->branch, [[$medicine, 1]], ['customer_id' => (string) $customer->id]), []];
    }, SaleFieldRules::CUSTOMER_MESSAGE],
    'inactive branch' => [function ($test, $medicine) {
        Branch::query()->whereKey($test->branch->id)->update(['status' => RecordStatus::Inactive->value]);

        return [salePayload($test->branch, [[$medicine, 1]]), []];
    }, SaleFieldRules::BRANCH_INACTIVE_MESSAGE],
    'a total that does not fit DECIMAL(15,2)' => [function ($test, $medicine) {
        Medicine::query()->whereKey($medicine->id)->update(['selling_price' => '9999999999999.99']);
        $payload = salePayload($test->branch, [[$medicine, 2]]);

        return [[...$payload, 'payment_method' => 'Mobile Money', 'shown_total_cents' => '1'], []];
    }, SaleFieldRules::TOTAL_TOO_LARGE_MESSAGE],
    'one short line refuses the whole sale' => [function ($test, $medicine) {
        $other = saleMedicine($test->organization);
        $otherBatch = stockBatch($other, $test->branch, 9, '2027-01-01');

        return [salePayload($test->branch, [[$other, 2], [$medicine, 6]]), [$otherBatch]];
    }, 'Only 5 saleable units of Cetirizine 10mg are currently available.'],
]);

test('stock of another branch is never consumed, even when this branch is short', function () {
    $medicine = saleMedicine($this->organization, '1000.00', ['name' => 'Zinc', 'strength' => '20mg']);
    $mine = stockBatch($medicine, $this->branch, 2, '2027-01-01');
    $theirs = stockBatch($medicine, Branch::factory()->create(['organization_id' => $this->organization->id]), 500, '2026-07-01');

    expect(fn () => $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 3]])))
        ->toThrow(SaleRuleViolation::class, 'Only 2 saleable units of Zinc 20mg are currently available.');

    $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 2]]));

    expect($mine->fresh()->quantity_remaining)->toBe(0)->and($theirs->fresh()->quantity_remaining)->toBe(500)
        ->and(SaleItemBatch::sole()->medicine_batch_id)->toBe($mine->id);
});

test('expired stock cannot be sold: a batch expiring today is saleable, one that expired yesterday is not', function () {
    $medicine = saleMedicine($this->organization, '1000.00', ['name' => 'Ors', 'strength' => '']);
    $today = stockBatch($medicine, $this->branch, 3, '2026-06-15');
    $expired = stockBatch($medicine, $this->branch, 40, '2026-06-14');

    expect(fn () => $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 4]])))
        ->toThrow(SaleRuleViolation::class, 'Only 3 saleable units of Ors are currently available.');

    $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 3]]));

    expect($today->fresh()->quantity_remaining)->toBe(0)->and($expired->fresh()->quantity_remaining)->toBe(40);
});

test('a batch that expires between building the cart and the checkout is excluded at checkout', function () {
    $this->travelTo(Carbon::parse('2026-06-15 23:59:30'));
    $medicine = saleMedicine($this->organization, '1000.00', ['name' => 'Midnight', 'strength' => '1mg']);
    $expiresToday = stockBatch($medicine, $this->branch, 5, '2026-06-15');
    $later = stockBatch($medicine, $this->branch, 2, '2026-09-01');
    $payload = salePayload($this->branch, [[$medicine, 5]]);   // 7 saleable when the cart was built

    $this->travelTo(Carbon::parse('2026-06-16 00:00:10'));

    expect(fn () => $this->service->checkout($this->cashier, $this->branch, $payload))
        ->toThrow(SaleRuleViolation::class, 'Only 2 saleable units of Midnight 1mg are currently available.');
    expectNothingSold($expiresToday, $later);
});

test('the acting user must still be allowed to sell in this branch under the lock', function (string $role, Closure $change) {
    $user = userWithRole($role, $this->organization, $this->branch);
    $user->load('role');
    $medicine = saleMedicine($this->organization);
    $batch = stockBatch($medicine, $this->branch, 5, '2027-01-01');
    $change($user, $this->organization);

    expect(fn () => $this->service->checkout($user, $this->branch, salePayload($this->branch, [[$medicine, 1]])))->toThrow(AuthorizationException::class);
    expectNothingSold($batch);
})->with([
    'deactivated cashier' => ['cashier', fn ($user) => $user->newQuery()->whereKey($user->id)->update(['status' => RecordStatus::Inactive->value])],
    'demoted pharmacist' => ['pharmacist', fn ($user) => $user->newQuery()->whereKey($user->id)->update(['role_id' => RoleFactory::findOrCreate(RoleCode::Cashier)->id])],
    'cashier moved to another branch while the POS was open' => ['cashier', fn ($user, $organization) => $user->newQuery()->whereKey($user->id)->update(['branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id])],
]);

test('an Administrator sells in whichever active branch they work in', function () {
    $admin = userWithRole('admin', $this->organization, null);
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $other, 5, '2027-01-01');

    $sale = $this->service->checkout($admin, $other, salePayload($other, [[$medicine, 2]]));

    expect($sale->fresh()->branch_id)->toBe($other->id)->and($sale->receipt->branch_id)->toBe($other->id);
});

test('the price is a snapshot: a later price change never touches the sale', function () {
    $medicine = saleMedicine($this->organization, '1000.00');
    stockBatch($medicine, $this->branch, 5, '2027-01-01');
    $sale = $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 2]]));

    $medicine->forceFill(['selling_price' => '4000.00'])->save();

    expect($sale->items()->sole()->only(['unit_price', 'line_total']))->toBe(['unit_price' => '1000.00', 'line_total' => '2000.00'])
        ->and($sale->fresh()->total_amount)->toBe('2000.00');
});

test('no balance ever goes below 0: selling exactly what is left empties the batch, one more unit is refused', function () {
    $medicine = saleMedicine($this->organization);
    $batch = stockBatch($medicine, $this->branch, 4, '2027-01-01');

    $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 4]]));

    expect($batch->fresh()->quantity_remaining)->toBe(0)
        ->and(fn () => $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 1]])))->toThrow(SaleRuleViolation::class)
        ->and($batch->fresh()->quantity_remaining)->toBe(0)
        ->and(Sale::count())->toBe(1);
});

test('when an insert fails, everything rolls back: no sale, item, allocation, movement, receipt or balance change survives', function () {
    $medicine = saleMedicine($this->organization);
    $batch = stockBatch($medicine, $this->branch, 5, '2027-01-01');
    Receipt::creating(fn (): never => throw new RuntimeException('simulated receipt failure'));

    expect(fn () => $this->service->checkout($this->cashier, $this->branch, salePayload($this->branch, [[$medicine, 3]])))
        ->toThrow(RuntimeException::class, 'simulated receipt failure');

    expectNothingSold($batch);
});

test('a malformed request is refused before anything is locked', function () {
    $medicine = saleMedicine($this->organization);
    $batch = stockBatch($medicine, $this->branch, 5, '2027-01-01');
    $payload = salePayload($this->branch, [[$medicine, 1]], ['items' => []]);

    $statements = statementsOf(function () use ($payload) {
        expect(fn () => $this->service->checkout($this->cashier, $this->branch, $payload))
            ->toThrow(SaleRuleViolation::class, SaleFieldRules::EMPTY_CART_MESSAGE);
    });

    expect($statements)->toBe([]);
    expectNothingSold($batch);
});
