<?php

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\PaymentMethod;
use App\Enums\ReferenceType;
use App\Enums\SaleCancellationReason;
use App\Enums\SaleStatus;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Services\ReferenceNumberService;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('the sale tables have the columns of DATABASE_DESIGN.md sections 24 to 27, with no discount column', function () {
    // The four cancellation columns and receipts.voided_at were added by L12B (plan D21), prescription_id by L14 (plan D23).
    expect(Schema::getColumnListing('sales'))->toEqualCanonicalizing([
        'id', 'organization_id', 'branch_id', 'customer_id', 'user_id', 'prescription_id', 'sale_reference', 'sale_date', 'subtotal', 'total_amount',
        'payment_method', 'amount_paid', 'change_amount', 'status', 'cancelled_by', 'cancelled_at', 'cancellation_reason',
        'cancellation_note', 'notes', 'created_at', 'updated_at',
    ])
        ->and(Schema::getColumnListing('sale_items'))->toEqualCanonicalizing(['id', 'sale_id', 'medicine_id', 'quantity', 'unit_price', 'line_total', 'created_at', 'updated_at'])
        ->and(Schema::getColumnListing('sale_item_batches'))->toEqualCanonicalizing(['id', 'sale_item_id', 'medicine_batch_id', 'quantity', 'created_at', 'updated_at'])
        ->and(Schema::getColumnListing('receipts'))->toEqualCanonicalizing(['id', 'organization_id', 'branch_id', 'sale_id', 'receipt_number', 'issued_by', 'issued_at', 'voided_at', 'created_at', 'updated_at']);
});

test('money is DECIMAL(15,2), quantities are unsigned and the times are timestamps', function () {
    $types = fn (string $table): array => collect(Schema::getColumns($table))->mapWithKeys(fn (array $column): array => [$column['name'] => $column['type']])->all();

    expect($types('sales'))->toMatchArray([
        'subtotal' => 'decimal(15,2)', 'total_amount' => 'decimal(15,2)', 'amount_paid' => 'decimal(15,2)', 'change_amount' => 'decimal(15,2)',
        'sale_date' => 'timestamp', 'sale_reference' => 'varchar(80)', 'payment_method' => 'varchar(30)', 'status' => 'varchar(30)',
    ])
        ->and($types('sale_items'))->toMatchArray(['quantity' => 'int unsigned', 'unit_price' => 'decimal(15,2)', 'line_total' => 'decimal(15,2)'])
        ->and($types('sale_item_batches'))->toMatchArray(['quantity' => 'int unsigned'])
        ->and($types('receipts'))->toMatchArray(['receipt_number' => 'varchar(80)', 'issued_at' => 'timestamp']);
});

test('every foreign key of the sale tables is restrictive', function (string $table, array $parents) {
    $foreignKeys = collect(Schema::getForeignKeys($table));

    expect($foreignKeys)->toHaveCount(count($parents));

    foreach ($parents as $column => $parent) {
        $foreignKey = $foreignKeys->firstWhere('columns', [$column]);

        expect($foreignKey['foreign_table'])->toBe($parent)
            ->and($foreignKey['on_delete'])->toBe('restrict');
    }
})->with([
    'sales' => ['sales', ['organization_id' => 'organizations', 'branch_id' => 'branches', 'customer_id' => 'customers', 'user_id' => 'users', 'cancelled_by' => 'users', 'prescription_id' => 'prescriptions']],
    'sale_items' => ['sale_items', ['sale_id' => 'sales', 'medicine_id' => 'medicines']],
    'sale_item_batches' => ['sale_item_batches', ['sale_item_id' => 'sale_items', 'medicine_batch_id' => 'medicine_batches']],
    'receipts' => ['receipts', ['organization_id' => 'organizations', 'branch_id' => 'branches', 'sale_id' => 'sales', 'issued_by' => 'users']],
]);

test('the sale and receipt indexes serve the references, the lists and the customer figures', function () {
    $sales = collect(Schema::getIndexes('sales'))->keyBy('name');
    $receipts = collect(Schema::getIndexes('receipts'))->keyBy('name');

    expect($sales['sales_reference_unique'])->toMatchArray(['columns' => ['organization_id', 'sale_reference'], 'unique' => true])
        ->and($sales['sales_history_index'])->toMatchArray(['columns' => ['organization_id', 'branch_id', 'sale_date'], 'unique' => false])
        ->and($sales['sales_user_history_index'])->toMatchArray(['columns' => ['organization_id', 'branch_id', 'user_id', 'sale_date'], 'unique' => false])
        ->and($sales['sales_customer_index'])->toMatchArray(['columns' => ['customer_id', 'status', 'sale_date'], 'unique' => false])
        // The dispensing "exactly once" check and the prescription's sale card (L14, plan D23).
        ->and($sales['sales_prescription_index'])->toMatchArray(['columns' => ['prescription_id', 'status'], 'unique' => false])
        ->and($receipts['receipts_number_unique'])->toMatchArray(['columns' => ['organization_id', 'receipt_number'], 'unique' => true])
        ->and($receipts['receipts_sale_unique'])->toMatchArray(['columns' => ['sale_id'], 'unique' => true])
        // The Receipts list (L13, plan D22): the active branch, newest first.
        ->and($receipts['receipts_list_index'])->toMatchArray(['columns' => ['organization_id', 'branch_id', 'issued_at'], 'unique' => false]);
});

test('a sale reference and a receipt number are unique within an organization only, and a sale has one receipt', function () {
    $sale = Sale::factory()->withReceipt()->create(['sale_reference' => 'SAL-2026-000001']);
    $receipt = $sale->receipt;
    $other = Sale::factory()->create(['sale_reference' => 'SAL-2026-000001']);
    Receipt::factory()->create(['sale_id' => $other->id, 'receipt_number' => $receipt->receipt_number]);

    expect(fn () => Sale::factory()->create(['organization_id' => $sale->organization_id, 'branch_id' => $sale->branch_id, 'sale_reference' => 'SAL-2026-000001']))->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => Receipt::factory()->create(['sale_id' => Sale::factory()->create(['organization_id' => $sale->organization_id, 'branch_id' => $sale->branch_id])->id, 'receipt_number' => $receipt->receipt_number]))->toThrow(UniqueConstraintViolationException::class)
        ->and(fn () => Receipt::factory()->create(['sale_id' => $sale->id]))->toThrow(UniqueConstraintViolationException::class);
});

test('quantities are unsigned: a negative sale quantity is refused by the database', function () {
    $allocation = SaleItemBatch::factory()->create();

    expect(fn () => DB::table('sale_item_batches')->where('id', $allocation->id)->update(['quantity' => -1]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('sale_items')->where('id', $allocation->sale_item_id)->update(['quantity' => -1]))->toThrow(QueryException::class);
});

test('a customer, medicine or batch with a sale cannot be deleted', function () {
    $customer = Customer::factory()->create();
    $sale = Sale::factory()->create(['organization_id' => $customer->organization_id, 'customer_id' => $customer->id]);
    $allocation = SaleItemBatch::factory()->create(['sale_item_id' => SaleItem::factory()->create(['sale_id' => $sale->id])->id]);

    expect(fn () => DB::table('customers')->where('id', $customer->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('medicines')->where('id', $allocation->saleItem->medicine_id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('medicine_batches')->where('id', $allocation->medicine_batch_id)->delete())->toThrow(QueryException::class);
});

test('nothing on a sale, item, allocation or receipt is mass assignable', function (string $class) {
    expect(fn () => new $class(['organization_id' => 1, 'status' => 'Completed', 'quantity' => 1]))->toThrow(MassAssignmentException::class)
        ->and((new $class)->getFillable())->toBe([]);
})->with([Sale::class, SaleItem::class, SaleItemBatch::class, Receipt::class]);

test('a sale, its items, allocations and receipt are never changed or deleted through Eloquent', function () {
    $allocation = SaleItemBatch::factory()->create();
    $item = $allocation->saleItem;
    $sale = $item->sale;
    $receipt = Receipt::factory()->create(['sale_id' => $sale->id]);

    expect(fn () => $sale->forceFill(['status' => SaleStatus::Cancelled])->save())->toThrow(LogicException::class)
        ->and(fn () => $sale->delete())->toThrow(LogicException::class)
        ->and(fn () => $item->forceFill(['quantity' => 9])->save())->toThrow(LogicException::class)
        ->and(fn () => $item->delete())->toThrow(LogicException::class)
        ->and(fn () => $allocation->forceFill(['quantity' => 9])->save())->toThrow(LogicException::class)
        ->and(fn () => $allocation->delete())->toThrow(LogicException::class)
        ->and(fn () => $receipt->forceFill(['receipt_number' => 'X'])->save())->toThrow(LogicException::class)
        ->and(fn () => $receipt->delete())->toThrow(LogicException::class)
        ->and($sale->fresh()->status)->toBe(SaleStatus::Completed)
        ->and($item->fresh()->quantity)->toBe(2);
});

test('the factories keep one organization and branch through the sale, item, batch and receipt, and cast the columns', function () {
    $allocation = SaleItemBatch::factory()->create();
    $sale = $allocation->saleItem->sale;
    $receipt = Receipt::factory()->create(['sale_id' => $sale->id]);

    expect($allocation->batch->organization_id)->toBe($sale->organization_id)
        ->and($allocation->batch->branch_id)->toBe($sale->branch_id)
        ->and($allocation->batch->medicine_id)->toBe($allocation->saleItem->medicine_id)
        ->and($sale->user->branch_id)->toBe($sale->branch_id)
        ->and($receipt->branch_id)->toBe($sale->branch_id)
        ->and($receipt->issued_by)->toBe($sale->user_id)
        ->and($sale->payment_method)->toBe(PaymentMethod::Cash)
        ->and($sale->status)->toBe(SaleStatus::Completed)
        ->and($sale->total_amount)->toBe('10000.00')
        ->and($sale->items->pluck('id')->all())->toBe([$allocation->sale_item_id])
        ->and($allocation->saleItem->allocations->pluck('id')->all())->toBe([$allocation->id])
        ->and($sale->fresh()->receipt->is($receipt))->toBeTrue()
        ->and($sale->customerName())->toBe('Walk-in Customer')
        ->and($sale->prescription_id)->toBeNull();
});

test('the scopes limit sales and receipts to an organization and a branch', function () {
    $mine = Sale::factory()->withReceipt()->create();
    Sale::factory()->withReceipt()->create();
    $otherBranch = Sale::factory()->withReceipt()->create(['organization_id' => $mine->organization_id]);

    expect(Sale::forOrganization($mine->organization_id)->pluck('id')->sort()->values()->all())->toBe(collect([$mine->id, $otherBranch->id])->sort()->values()->all())
        ->and(Sale::forOrganization($mine->organization_id)->inBranch($mine->branch_id)->pluck('id')->all())->toBe([$mine->id])
        ->and(Receipt::forOrganization($mine->organization_id)->inBranch($mine->branch_id)->pluck('sale_id')->all())->toBe([$mine->id]);
});

test('a sale is an OUT movement labelled Sale with the frozen info badge', function () {
    expect(MovementType::Sale->value)->toBe('SALE')
        ->and(MovementType::Sale->direction())->toBe(MovementDirection::Out)
        ->and(MovementType::Sale->label())->toBe('Sale')
        ->and(MovementType::Sale->badgeClass())->toBe('info')
        ->and(MovementType::adjustable())->not->toContain(MovementType::Sale);
});

test('the sale statuses and payment methods are exactly the approved ones', function () {
    expect(array_map(fn (SaleStatus $status): string => $status->value, SaleStatus::cases()))->toBe(['Completed', 'Cancelled'])
        ->and(SaleStatus::Completed->badgeClass())->toBe('success')
        ->and(SaleStatus::Cancelled->badgeClass())->toBe('danger')
        ->and(array_map(fn (PaymentMethod $method): string => $method->value, PaymentMethod::cases()))->toBe(['Cash', 'Mobile Money']);
});

test('the highest number is read as one step backwards along the reference index, not a MAX() over the year', function () {
    $sale = Sale::factory()->create(['sale_reference' => 'SAL-2026-000009']);

    $statements = statementsOf(fn () => DB::transaction(fn (): string => app(ReferenceNumberService::class)->next($sale->organization_id, ReferenceType::Sale, Carbon::parse('2026-06-15'))));

    expect($statements)->toBe(['select `sale_reference` from `sales` where `organization_id` = ? and `sale_reference` like ? order by `sale_reference` desc limit 1']);
});

test('SAL and RCP numbers have their own sequence per organization and year, read from their own tables', function () {
    $sale = Sale::factory()->create(['sale_reference' => 'SAL-2026-000041']);
    Receipt::factory()->create(['sale_id' => $sale->id, 'receipt_number' => 'RCP-2026-000007']);
    $at = Carbon::parse('2026-06-15 10:00:00');

    $numbers = DB::transaction(fn (): array => [
        app(ReferenceNumberService::class)->next($sale->organization_id, ReferenceType::Sale, $at),
        app(ReferenceNumberService::class)->next($sale->organization_id, ReferenceType::Receipt, $at),
        app(ReferenceNumberService::class)->next($sale->organization_id, ReferenceType::Sale, Carbon::parse('2027-01-01 00:00:00')),
        app(ReferenceNumberService::class)->next(Organization::factory()->create()->id, ReferenceType::Sale, $at),
    ]);

    expect($numbers)->toBe(['SAL-2026-000042', 'RCP-2026-000008', 'SAL-2027-000001', 'SAL-2026-000001']);
});

test('the cancellation columns: a restrictive key to users, a timestamp, a short reason and a text note; receipts.voided_at a timestamp (L12B)', function () {
    $types = fn (string $table): array => collect(Schema::getColumns($table))->mapWithKeys(fn (array $column): array => [$column['name'] => [$column['type'], $column['nullable']]])->all();

    expect($types('sales'))->toMatchArray([
        'cancelled_by' => ['bigint unsigned', true], 'cancelled_at' => ['timestamp', true],
        'cancellation_reason' => ['varchar(40)', true], 'cancellation_note' => ['text', true],
    ])
        ->and($types('receipts'))->toMatchArray(['voided_at' => ['timestamp', true]]);
});

test('the database refuses a half-cancelled sale, a cancelled Completed sale and an unknown status or reason (CHECK, L12B)', function () {
    $sale = Sale::factory()->create();
    $admin = userWithRole('admin', $sale->organization, null);
    $update = fn (array $columns) => DB::table('sales')->where('id', $sale->id)->update($columns);
    $full = ['status' => 'Cancelled', 'cancelled_by' => $admin->id, 'cancelled_at' => now(), 'cancellation_reason' => 'Other', 'cancellation_note' => 'x'];

    expect(fn () => $update(['status' => 'Cancelled']))->toThrow(QueryException::class)
        ->and(fn () => $update([...$full, 'cancelled_at' => null]))->toThrow(QueryException::class)
        ->and(fn () => $update([...$full, 'cancellation_reason' => 'Changed my mind']))->toThrow(QueryException::class)
        ->and(fn () => $update(['cancelled_by' => $admin->id]))->toThrow(QueryException::class)
        ->and(fn () => $update(['cancellation_note' => 'a note on a Completed sale']))->toThrow(QueryException::class)
        ->and(fn () => $update(['status' => 'Refunded']))->toThrow(QueryException::class)
        ->and($sale->fresh()->status)->toBe(SaleStatus::Completed);

    // The one valid change goes through (the note is optional for the database; the form requires it for Other).
    $update([...$full, 'cancellation_note' => null]);

    expect($sale->fresh()->status)->toBe(SaleStatus::Cancelled);
});

test('markCancelled() is the one change a sale accepts: Completed to Cancelled with who, when and why, and nothing else', function () {
    $sale = Sale::factory()->create();
    $admin = userWithRole('admin', $sale->organization, null);
    $at = Carbon::parse('2026-06-15 11:30:00');

    // Anything else in the same save is refused, and nothing is written.
    $sale->total_amount = '1.00';
    expect(fn () => $sale->markCancelled($admin, SaleCancellationReason::Other, 'note', $at))->toThrow(LogicException::class)
        ->and($sale->fresh()->status)->toBe(SaleStatus::Completed);

    $sale = $sale->fresh();
    $sale->markCancelled($admin, SaleCancellationReason::DuplicateSale, null, $at);
    $fresh = $sale->fresh();

    expect($fresh->status)->toBe(SaleStatus::Cancelled)
        ->and($fresh->cancelled_by)->toBe($admin->id)
        ->and($fresh->cancelledBy->is($admin))->toBeTrue()
        ->and($fresh->cancelled_at->format('Y-m-d H:i:s'))->toBe('2026-06-15 11:30:00')
        ->and($fresh->cancellation_reason)->toBe(SaleCancellationReason::DuplicateSale)
        ->and($fresh->cancellation_note)->toBeNull()
        ->and($fresh->total_amount)->toBe('10000.00')
        // Never twice, never back, never any other edit, never a delete.
        ->and(fn () => $fresh->markCancelled($admin, SaleCancellationReason::Other, 'again', $at))->toThrow(LogicException::class)
        ->and(fn () => $fresh->forceFill(['status' => SaleStatus::Completed, 'cancelled_by' => null, 'cancelled_at' => null, 'cancellation_reason' => null])->save())->toThrow(LogicException::class)
        ->and(fn () => $sale->fresh()->forceFill(['cancellation_note' => 'changed later'])->save())->toThrow(LogicException::class)
        ->and(fn () => $sale->fresh()->delete())->toThrow(LogicException::class);
});

test('markVoided() is the one change a receipt accepts: voided_at once, nothing else', function () {
    $receipt = Receipt::factory()->create();
    $at = Carbon::parse('2026-06-15 11:30:00');

    $receipt->receipt_number = 'RCP-2026-999999';
    expect(fn () => $receipt->markVoided($at))->toThrow(LogicException::class)
        ->and($receipt->fresh()->voided_at)->toBeNull();

    $receipt = $receipt->fresh();
    $receipt->markVoided($at);

    expect($receipt->fresh()->voided_at->format('Y-m-d H:i:s'))->toBe('2026-06-15 11:30:00')
        ->and($receipt->fresh()->isVoided())->toBeTrue()
        ->and(fn () => $receipt->fresh()->markVoided($at))->toThrow(LogicException::class)
        ->and(fn () => $receipt->fresh()->forceFill(['voided_at' => null])->save())->toThrow(LogicException::class)
        ->and(fn () => $receipt->fresh()->delete())->toThrow(LogicException::class);
});

test('the cancellation reasons are exactly the approved four, in the modal order', function () {
    expect(array_map(fn (SaleCancellationReason $reason): string => $reason->value, SaleCancellationReason::cases()))
        ->toBe(['Wrong item or quantity', 'Duplicate sale', 'Payment not received', 'Other']);
});

test('a factory Cancelled sale carries the columns the CHECK requires, and its receipt is void; a Completed one has none', function () {
    $cancelled = Sale::factory()->cancelled()->withReceipt()->create();
    $byStatus = Sale::factory()->create(['status' => 'Cancelled']);
    $completed = Sale::factory()->withReceipt()->create();

    expect($cancelled->cancelledBy->isAdministrator())->toBeTrue()
        ->and($cancelled->cancelledBy->organization_id)->toBe($cancelled->organization_id)
        ->and($cancelled->cancellation_reason)->toBe(SaleCancellationReason::DuplicateSale)
        ->and($cancelled->receipt->isVoided())->toBeTrue()
        ->and($byStatus->cancelled_by)->not->toBeNull()
        ->and($completed->cancelled_by)->toBeNull()
        ->and($completed->receipt->voided_at)->toBeNull();
});
