<?php

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SaleCancellationReason;
use App\Enums\SaleStatus;
use App\Exceptions\SaleCancellationRuleViolation;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\MedicineBatch;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\SaleItemBatch;
use App\Models\StockMovement;
use App\Services\SaleCancellationService;
use App\Services\SaleCheckoutService;
use App\Services\StockAdjustmentService;
use App\Support\CurrentStock;
use App\Support\SaleCancellationFieldRules;
use Carbon\CarbonImmutable;
use Database\Factories\RoleFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [$this->organization, $this->branch] = organizationWithMainBranch();
    $this->admin = userWithRole('admin', $this->organization, null);
    $this->cashier = userWithRole('cashier', $this->organization, $this->branch);
    $this->service = app(SaleCancellationService::class);
});

/** A real sale (the L12 checkout, FEFO and all) by the Cashier in the main branch. */
function soldNow(object $test, array $lines, array $overrides = []): Sale
{
    return app(SaleCheckoutService::class)->checkout($test->cashier, $test->branch, salePayload($test->branch, $lines, $overrides))->fresh();
}

/** A valid Cancel Sale modal body. */
function cancelInput(array $overrides = []): array
{
    return ['reason' => 'Wrong item or quantity', 'note' => 'Rang up the wrong strength', 'form_complete' => '1', ...$overrides];
}

/** Everything a refused cancellation must leave exactly as it was. */
function cancellationSnapshot(): array
{
    return [
        DB::table('sales')->orderBy('id')->get()->toArray(),
        DB::table('receipts')->orderBy('id')->get()->toArray(),
        DB::table('medicine_batches')->orderBy('id')->get()->toArray(),
        DB::table('stock_movements')->orderBy('id')->get()->toArray(),
        DB::table('sale_items')->orderBy('id')->get()->toArray(),
        DB::table('sale_item_batches')->orderBy('id')->get()->toArray(),
    ];
}

test('a cancellation sets every column, gives each batch back exactly its allocation and writes one SALE_CANCELLED movement per allocation', function () {
    $medicine = saleMedicine($this->organization, '1000.00', ['name' => 'Paracetamol', 'strength' => '500mg']);
    $near = stockBatch($medicine, $this->branch, 6, '2026-07-01', ['batch_number' => 'NEAR-1', 'quantity_received' => 6]);
    $far = stockBatch($medicine, $this->branch, 30, '2026-09-01', ['batch_number' => 'FAR-1', 'quantity_received' => 30]);
    $sale = soldNow($this, [[$medicine, 10]]);
    $before = cancellationSnapshot();
    $saleMovements = StockMovement::query()->where('movement_type', 'SALE')->orderBy('id')->get()->toArray();

    $this->travelTo(Carbon::parse('2026-06-15 16:45:10'));
    $cancelled = $this->service->cancel($this->admin, $this->branch, $sale, cancelInput());

    $fresh = $sale->fresh();
    expect($cancelled->is($sale))->toBeTrue()
        ->and($fresh->status)->toBe(SaleStatus::Cancelled)
        ->and($fresh->cancelled_by)->toBe($this->admin->id)
        ->and($fresh->cancelled_at->format('Y-m-d H:i:s'))->toBe('2026-06-15 16:45:10')
        ->and($fresh->cancellation_reason)->toBe(SaleCancellationReason::WrongItemOrQuantity)
        ->and($fresh->cancellation_note)->toBe('Rang up the wrong strength')
        ->and($fresh->notes)->toBeNull()
        // Nothing else of the sale changed.
        ->and(collect((array) DB::table('sales')->find($sale->id))->except(['status', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'cancellation_note', 'updated_at'])->all())
        ->toBe(collect((array) $before[0][0])->except(['status', 'cancelled_by', 'cancelled_at', 'cancellation_reason', 'cancellation_note', 'updated_at'])->all())
        ->and($fresh->receipt->voided_at->format('Y-m-d H:i:s'))->toBe('2026-06-15 16:45:10')
        ->and($fresh->receipt->receipt_number)->toBe($before[1][0]->receipt_number)
        // Back to exactly what the batches held before the sale.
        ->and($near->fresh()->quantity_remaining)->toBe(6)
        ->and($far->fresh()->quantity_remaining)->toBe(30)
        // The sale's lines, allocations and SALE movements are untouched.
        ->and(DB::table('sale_items')->orderBy('id')->get()->toArray())->toEqual($before[4])
        ->and(DB::table('sale_item_batches')->orderBy('id')->get()->toArray())->toEqual($before[5])
        ->and(StockMovement::query()->where('movement_type', 'SALE')->orderBy('id')->get()->toArray())->toEqual($saleMovements);

    $reversal = StockMovement::query()->where('movement_type', 'SALE_CANCELLED')->orderBy('id')->get();
    $allocations = SaleItemBatch::query()->orderBy('id')->get();

    expect($reversal)->toHaveCount(2)
        ->and($reversal->pluck('medicine_batch_id')->all())->toBe($allocations->pluck('medicine_batch_id')->all())
        ->and($reversal->pluck('quantity')->all())->toBe([6, 4]);

    foreach ($reversal as $movement) {
        expect($movement->only(['organization_id', 'branch_id', 'medicine_id', 'user_id', 'reference_type', 'reference_id', 'reference_number', 'notes']))->toBe([
            'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'medicine_id' => $medicine->id, 'user_id' => $this->admin->id,
            'reference_type' => 'Sale', 'reference_id' => $sale->id, 'reference_number' => $sale->sale_reference, 'notes' => 'Stock returned by sale cancellation.',
        ])
            ->and($movement->direction)->toBe(MovementDirection::In)
            ->and($movement->occurred_at->format('Y-m-d H:i:s'))->toBe('2026-06-15 16:45:10');
    }
});

test('a sale of several medicines and batches: each batch gets back exactly its own allocation, and no other batch changes', function () {
    $first = saleMedicine($this->organization, '500.00');
    $second = saleMedicine($this->organization, '200.00');
    $a = stockBatch($first, $this->branch, 3, '2026-07-01', ['quantity_received' => 10]);
    $b = stockBatch($first, $this->branch, 20, '2026-08-01', ['quantity_received' => 20]);
    $c = stockBatch($second, $this->branch, 9, '2026-07-15', ['quantity_received' => 9]);
    $untouched = stockBatch($first, $this->branch, 40, '2027-01-01', ['quantity_received' => 40]);
    $otherSale = soldNow($this, [[$second, 2]]);   // takes 2 from c; never cancelled
    $sale = soldNow($this, [[$first, 5], [$second, 4]]);

    expect([$a->fresh()->quantity_remaining, $b->fresh()->quantity_remaining, $c->fresh()->quantity_remaining])->toBe([0, 18, 3]);

    $this->service->cancel($this->admin, $this->branch, $sale, cancelInput());

    expect([$a->fresh()->quantity_remaining, $b->fresh()->quantity_remaining, $c->fresh()->quantity_remaining, $untouched->fresh()->quantity_remaining])->toBe([3, 20, 7, 40])
        ->and(StockMovement::query()->where('movement_type', 'SALE_CANCELLED')->orderBy('id')->get(['medicine_batch_id', 'quantity'])->map->only(['medicine_batch_id', 'quantity'])->all())
        ->toBe([['medicine_batch_id' => $a->id, 'quantity' => 3], ['medicine_batch_id' => $b->id, 'quantity' => 2], ['medicine_batch_id' => $c->id, 'quantity' => 4]])
        ->and($otherSale->fresh()->status)->toBe(SaleStatus::Completed);
});

test('an already cancelled sale is refused with a toast and nothing changes (a second submit never writes twice)', function () {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 10, '2026-09-01');
    $sale = soldNow($this, [[$medicine, 4]]);
    $this->service->cancel($this->admin, $this->branch, $sale, cancelInput());
    $before = cancellationSnapshot();

    try {
        $this->service->cancel($this->admin, $this->branch, $sale, cancelInput(['reason' => 'Other', 'note' => 'again']));
        $this->fail('The second cancellation was not refused.');
    } catch (SaleCancellationRuleViolation $violation) {
        expect($violation->getMessage())->toBe('This sale is already cancelled.')->and($violation->toast)->toBeTrue();
    }

    expect(cancellationSnapshot())->toEqual($before);
});

test('the same Kampala day: a sale at 23:59 cannot be cancelled at 00:01, a sale at 00:01 can be at 23:59', function () {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 50, '2026-12-01');

    $this->travelTo(Carbon::parse('2026-06-15 23:59:00'));
    $late = soldNow($this, [[$medicine, 1]]);
    $this->travelTo(Carbon::parse('2026-06-16 00:01:00'));
    $before = cancellationSnapshot();

    expect(fn () => $this->service->cancel($this->admin, $this->branch, $late, cancelInput()))
        ->toThrow(SaleCancellationRuleViolation::class, 'Only a sale made today can be cancelled.')
        ->and(cancellationSnapshot())->toEqual($before);

    $early = soldNow($this, [[$medicine, 1]]);
    $this->travelTo(Carbon::parse('2026-06-16 23:59:00'));
    $this->service->cancel($this->admin, $this->branch, $early, cancelInput());

    expect($early->fresh()->status)->toBe(SaleStatus::Cancelled)->and($late->fresh()->status)->toBe(SaleStatus::Completed);
});

test('the batch limit: after an Adjustment In refilled a batch, the whole cancellation is refused with the batch named', function () {
    $medicine = saleMedicine($this->organization, '1000.00', ['name' => 'Amoxicillin', 'strength' => '250mg']);
    $first = stockBatch($medicine, $this->branch, 2, '2026-07-01', ['batch_number' => 'AMX-1', 'quantity_received' => 2]);
    $second = stockBatch($medicine, $this->branch, 100, '2026-08-01', ['batch_number' => 'AMX-7', 'quantity_received' => 100]);
    $sale = soldNow($this, [[$medicine, 7]]);   // 2 from AMX-1, 5 from AMX-7 (95 left)
    app(StockAdjustmentService::class)->adjust($this->admin, $this->branch, $medicine, [
        'type' => 'ADJUSTMENT_IN', 'batch_id' => (string) $second->id, 'quantity' => '2', 'reason' => 'Count Correction', 'notes' => 'Found two', 'shown_remaining' => '95',
    ]);
    $before = cancellationSnapshot();

    expect(fn () => $this->service->cancel($this->admin, $this->branch, $sale, cancelInput()))
        ->toThrow(SaleCancellationRuleViolation::class, 'Batch AMX-7 of Amoxicillin 250mg can take back only 3 units (received 100, remaining 97), but this sale returns 5. Correct the batch with Adjustment Out first, then cancel the sale.')
        ->and(cancellationSnapshot())->toEqual($before)
        ->and($first->fresh()->quantity_remaining)->toBe(0);
});

test('an inactive branch refuses the cancellation and nothing changes', function () {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 10, '2026-09-01');
    $sale = soldNow($this, [[$medicine, 1]]);
    DB::table('branches')->where('id', $this->branch->id)->update(['status' => RecordStatus::Inactive->value]);
    $before = cancellationSnapshot();

    expect(fn () => $this->service->cancel($this->admin, $this->branch, $sale, cancelInput()))
        ->toThrow(SaleCancellationRuleViolation::class, SaleCancellationFieldRules::BRANCH_INACTIVE_MESSAGE)
        ->and(cancellationSnapshot())->toEqual($before);
});

test('a missing reason, an Other without a note, a long note or a cut-off form refuses before anything is locked', function (array $input, ?string $field, string $message) {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 10, '2026-09-01');
    $sale = soldNow($this, [[$medicine, 1]]);
    $before = cancellationSnapshot();

    try {
        $this->service->cancel($this->admin, $this->branch, $sale, cancelInput($input));
        $this->fail('Not refused.');
    } catch (SaleCancellationRuleViolation $violation) {
        expect($violation->field)->toBe($field)->and($violation->getMessage())->toBe($message);
    }

    expect(cancellationSnapshot())->toEqual($before);
})->with([
    'no reason' => [['reason' => ''], 'reason', 'Choose a reason.'],
    'unknown reason' => [['reason' => 'Customer changed mind'], 'reason', 'Choose a reason.'],
    'Other without a note' => [['reason' => 'Other', 'note' => "  \n "], 'note', 'Add a note explaining this change.'],
    'note too long' => [['note' => str_repeat('a', 1001)], 'note', 'Note must not exceed 1000 characters.'],
    'cut-off form' => [['form_complete' => null], null, 'The form was not received completely. Nothing was changed. Try again.'],
]);

test('an acting Administrator who was deactivated or demoted is refused and nothing changes', function (string $change) {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 10, '2026-09-01');
    $sale = soldNow($this, [[$medicine, 1]]);
    DB::table('users')->where('id', $this->admin->id)->update($change === 'deactivated'
        ? ['status' => RecordStatus::Inactive->value]
        : ['role_id' => RoleFactory::findOrCreate(RoleCode::Pharmacist)->id, 'branch_id' => $this->branch->id]);
    $before = cancellationSnapshot();

    expect(fn () => $this->service->cancel($this->admin, $this->branch, $sale, cancelInput()))->toThrow(AuthorizationException::class)
        ->and(cancellationSnapshot())->toEqual($before);
})->with(['deactivated', 'demoted']);

test('an expired batch gets its units back and stays unsaleable; an inactive medicine or customer does not block', function () {
    $medicine = saleMedicine($this->organization);
    $batch = stockBatch($medicine, $this->branch, 10, '2026-06-15', ['quantity_received' => 10]);   // expires today: saleable now
    $customer = Customer::factory()->create(['organization_id' => $this->organization->id]);
    $sale = soldNow($this, [[$medicine, 4]], ['customer_id' => (string) $customer->id]);
    DB::table('medicines')->where('id', $medicine->id)->update(['status' => RecordStatus::Inactive->value]);
    DB::table('customers')->where('id', $customer->id)->update(['status' => RecordStatus::Inactive->value]);

    // Later the same day the cancellation runs; the next morning the batch is expired and unsaleable.
    $this->travelTo(Carbon::parse('2026-06-15 21:00:00'));
    $this->service->cancel($this->admin, $this->branch, $sale, cancelInput());
    $this->travelTo(Carbon::parse('2026-06-16 08:00:00'));

    $figures = (new CurrentStock($this->organization->id, $this->branch, CarbonImmutable::today(), 30))->forMedicine($medicine->fresh());

    expect($batch->fresh()->quantity_remaining)->toBe(10)
        ->and($sale->fresh()->status)->toBe(SaleStatus::Cancelled)
        ->and((int) $figures->saleable_stock)->toBe(0)
        ->and((int) $figures->physical_stock)->toBe(10);
});

test('a sale without its receipt or with allocations that do not match its items is refused, never half-reversed', function (string $break) {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 10, '2026-09-01');
    $sale = soldNow($this, [[$medicine, 4]]);

    // Broken records only a hand-made database change could produce (L12 always writes them whole).
    DB::statement('SET FOREIGN_KEY_CHECKS = 0');
    match ($break) {
        'no receipt' => DB::table('receipts')->where('sale_id', $sale->id)->delete(),
        'short allocation' => DB::table('sale_item_batches')->update(['quantity' => 3]),
        'no allocation' => DB::table('sale_item_batches')->delete(),
    };
    DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    $before = cancellationSnapshot();

    expect(fn () => $this->service->cancel($this->admin, $this->branch, $sale, cancelInput()))
        ->toThrow(SaleCancellationRuleViolation::class, $break === 'no receipt' ? SaleCancellationFieldRules::NO_RECEIPT_MESSAGE : SaleCancellationFieldRules::ALLOCATION_MESSAGE)
        ->and(cancellationSnapshot())->toEqual($before);
})->with(['no receipt', 'short allocation', 'no allocation']);

test('when one write fails, nothing of the cancellation survives', function () {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 3, '2026-07-01', ['quantity_received' => 3]);
    stockBatch($medicine, $this->branch, 10, '2026-08-01', ['quantity_received' => 10]);
    $sale = soldNow($this, [[$medicine, 5]]);
    $before = cancellationSnapshot();

    // The second SALE_CANCELLED movement fails: the first batch update and movement must roll back too.
    $written = 0;
    StockMovement::creating(function (StockMovement $movement) use (&$written): void {
        if ($movement->movement_type === MovementType::SaleCancelled && ++$written === 2) {
            throw new RuntimeException('disk full');
        }
    });

    expect(fn () => $this->service->cancel($this->admin, $this->branch, $sale, cancelInput()))->toThrow(RuntimeException::class, 'disk full')
        ->and(cancellationSnapshot())->toEqual($before);
});

test('the locks: branch first FOR SHARE (lock in share mode), then user, organization, sale, receipt, items, allocations, medicines, batches; no plain read before the last', function () {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 10, '2026-09-01');
    $sale = soldNow($this, [[$medicine, 2]]);

    $statements = statementsOf(fn () => $this->service->cancel($this->admin, $this->branch, $sale, cancelInput()));
    $at = fn (string ...$patterns): ?int => statementPosition($statements, ...$patterns);
    $order = [
        $at('from `branches`', 'lock in share mode'),
        $at('from `users`', 'lock in share mode'),
        $at('from `organizations`', 'for update'),
        $at('from `sales`', 'for update'),
        $at('from `receipts`', 'for update'),
        $at('from `sale_items`', 'lock in share mode'),
        $at('from `sale_item_batches`', 'lock in share mode'),
        $at('from `medicines`', 'for update'),
        $at('from `medicine_batches`', 'for update'),
        $at('update `medicine_batches`'),
    ];

    expect($order[0])->toBe(0)
        ->and($order)->not->toContain(null)
        ->and($order)->toBe(collect($order)->sort()->values()->all());

    // Every statement before the first write is a locking read.
    foreach (array_slice($statements, 0, $order[9]) as $sql) {
        expect(str_contains($sql, 'for update') || str_contains($sql, 'lock in share mode'))->toBeTrue("A plain read before the last lock: $sql");
    }
});

test('another branch of the organization cannot be reached through the service: its sale is not found', function () {
    $medicine = saleMedicine($this->organization);
    stockBatch($medicine, $this->branch, 10, '2026-09-01');
    $sale = soldNow($this, [[$medicine, 1]]);
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);

    expect(fn () => $this->service->cancel($this->admin, $other, $sale, cancelInput()))->toThrow(ModelNotFoundException::class)
        ->and($sale->fresh()->status)->toBe(SaleStatus::Completed)
        ->and(Receipt::query()->whereNotNull('voided_at')->count())->toBe(0)
        ->and((int) MedicineBatch::query()->sum('quantity_remaining'))->toBe(9);
});
