<?php

use App\Enums\ExpiryStatus;
use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('medicine_batches and stock_movements use restrictive foreign keys', function (string $table, array $parents) {
    $foreignKeys = collect(Schema::getForeignKeys($table));

    expect($foreignKeys)->toHaveCount(count($parents));

    foreach ($parents as $column => $parent) {
        $foreignKey = $foreignKeys->firstWhere('columns', [$column]);

        expect($foreignKey['foreign_table'])->toBe($parent)
            ->and($foreignKey['on_delete'])->toBe('restrict');
    }
})->with([
    'medicine_batches' => ['medicine_batches', ['organization_id' => 'organizations', 'branch_id' => 'branches', 'medicine_id' => 'medicines', 'purchase_item_id' => 'purchase_items', 'supplier_id' => 'suppliers']],
    'stock_movements' => ['stock_movements', ['organization_id' => 'organizations', 'branch_id' => 'branches', 'medicine_id' => 'medicines', 'medicine_batch_id' => 'medicine_batches', 'user_id' => 'users']],
]);

test('medicine_batches has no unique index: the same lot may arrive twice as two rows', function () {
    $uniques = collect(Schema::getIndexes('medicine_batches'))->filter(fn (array $index): bool => $index['unique'] && ! $index['primary']);

    expect($uniques)->toBeEmpty();

    $first = MedicineBatch::factory()->create(['batch_number' => 'LOT-1']);
    $second = MedicineBatch::factory()->create([
        'organization_id' => $first->organization_id, 'branch_id' => $first->branch_id, 'medicine_id' => $first->medicine_id,
        'batch_number' => 'LOT-1', 'expiry_date' => $first->expiry_date,
    ]);

    expect($second->exists)->toBeTrue();
});

test('the batch indexes serve Medicine Details and the lot check', function () {
    $indexes = collect(Schema::getIndexes('medicine_batches'))->keyBy('name');

    expect($indexes['medicine_batches_stock_index']['columns'])->toBe(['organization_id', 'branch_id', 'medicine_id', 'expiry_date'])
        ->and($indexes['medicine_batches_lot_index']['columns'])->toBe(['organization_id', 'medicine_id', 'batch_number']);
});

test('the ledger indexes serve the Stock Movements page and its type options, and none is unique', function () {
    $indexes = collect(Schema::getIndexes('stock_movements'))->keyBy('name');

    expect($indexes['stock_movements_ledger_index']['columns'])->toBe(['organization_id', 'branch_id', 'occurred_at'])
        ->and($indexes['stock_movements_type_index']['columns'])->toBe(['organization_id', 'branch_id', 'movement_type'])
        ->and($indexes->filter(fn (array $index): bool => $index['unique'] && ! $index['primary']))->toBeEmpty();
});

test('the ADJ sequence has its (organization_id, reference_number) index, and it is not unique (L11B)', function () {
    $index = collect(Schema::getIndexes('stock_movements'))->keyBy('name')['stock_movements_reference_index'];

    expect($index['columns'])->toBe(['organization_id', 'reference_number'])
        ->and($index['unique'])->toBeFalse();
});

test('every movement type has one fixed direction, the frozen label and the frozen badge', function () {
    $expected = [
        'PURCHASE_RECEIPT' => ['IN', 'Purchase Receipt', 'neutral'],
        'SALE' => ['OUT', 'Sale', 'info'],
        'SALE_CANCELLED' => ['IN', 'Sale Cancelled', 'neutral'],
        'ADJUSTMENT_IN' => ['IN', 'Adjustment In', 'warning'],
        'ADJUSTMENT_OUT' => ['OUT', 'Adjustment Out', 'warning'],
        'EXPIRED' => ['OUT', 'Expired Stock', 'neutral'],
        'DAMAGED' => ['OUT', 'Damaged Stock', 'neutral'],
    ];

    expect(collect(MovementType::cases())->mapWithKeys(fn (MovementType $type): array => [$type->value => [$type->direction()->value, $type->label(), $type->badgeClass()]])->all())->toBe($expected)
        ->and(array_map(fn (MovementType $type): string => $type->value, MovementType::adjustable()))->toBe(['ADJUSTMENT_IN', 'ADJUSTMENT_OUT', 'EXPIRED', 'DAMAGED']);
});

test('no application code updates, deletes or truncates stock movements, sales, sale items, allocations or receipts, not even through the query builder', function () {
    $offenders = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        // The code without its comments (StockMovement's own docblock quotes the forbidden call as a warning).
        $code = collect(token_get_all(file_get_contents($file->getPathname())))
            ->reject(fn (array|string $token): bool => is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true))
            ->map(fn (array|string $token): string => is_array($token) ? $token[1] : $token)
            ->implode('');

        // A statement that names the ledger or a sale record (the model, the table or the relationship) and then updates,
        // deletes or truncates. There is no exception: the L12B cancellation changes a sale and its receipt only through
        // Sale::markCancelled() and Receipt::markVoided() (scanned below). (->items() is not listed: a Draft purchase's
        // items are legitimately replaced; SaleItem:: and 'sale_items' are.)
        $records = 'StockMovement::|Sale::|SaleItem::|SaleItemBatch::|Receipt::|[\'"](stock_movements|sales|sale_items|sale_item_batches|receipts)[\'"]|->(movements|sales|allocations|receipt)\(\)';
        if (preg_match('/('.$records.')[^;]*->(update|delete|forceDelete|truncate|increment|decrement|upsert)\(/s', $code)) {
            $offenders[] = $file->getFilename();
        }
    }

    expect($offenders)->toBe([]);
});

test('only SaleCancellationService calls the one approved change to a sale and a receipt (L12B)', function () {
    $callers = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        $code = collect(token_get_all(file_get_contents($file->getPathname())))
            ->reject(fn (array|string $token): bool => is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true))
            ->map(fn (array|string $token): string => is_array($token) ? $token[1] : $token)
            ->implode('');

        if (preg_match('/->(markCancelled|markVoided)\(/', $code)) {
            $callers[] = $file->getFilename();
        }
    }

    expect(array_diff($callers, ['SaleCancellationService.php']))->toBe([]);
});

test('quantities are unsigned: a negative balance is refused by the database', function () {
    $batch = MedicineBatch::factory()->create();

    expect(fn () => DB::table('medicine_batches')->where('id', $batch->id)->update(['quantity_remaining' => -1]))->toThrow(QueryException::class);
});

test('a medicine with a batch cannot be deleted', function () {
    $batch = MedicineBatch::factory()->create();

    expect(fn () => Medicine::query()->whereKey($batch->medicine_id)->delete())->toThrow(QueryException::class);
});

test('nothing on a batch or a movement is mass assignable', function () {
    expect(fn () => new MedicineBatch(['organization_id' => 1, 'branch_id' => 1, 'quantity_remaining' => 5, 'purchase_cost' => '1.00']))->toThrow(MassAssignmentException::class)
        ->and(fn () => new StockMovement(['organization_id' => 1, 'user_id' => 1, 'quantity' => 5]))->toThrow(MassAssignmentException::class)
        ->and((new MedicineBatch)->getFillable())->toBe([])
        ->and((new StockMovement)->getFillable())->toBe([]);
});

test('a stock movement is never changed or deleted through Eloquent', function () {
    $movement = StockMovement::factory()->create();

    expect(fn () => $movement->forceFill(['quantity' => 1])->save())->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class)
        ->and($movement->fresh()->quantity)->toBe(50);
});

test('the factories keep the organization consistent and cast the columns', function () {
    $movement = StockMovement::factory()->create();
    $batch = $movement->batch;

    expect($batch->medicine->organization_id)->toBe($batch->organization_id)
        ->and($batch->branch->organization_id)->toBe($batch->organization_id)
        ->and($movement->organization_id)->toBe($batch->organization_id)
        ->and($movement->branch_id)->toBe($batch->branch_id)
        ->and($movement->movement_type)->toBe(MovementType::PurchaseReceipt)
        ->and($movement->direction)->toBe(MovementDirection::In)
        ->and($batch->purchase_cost)->toBe('1000.00')
        ->and($batch->medicine->batches->pluck('id')->all())->toBe([$batch->id])
        ->and($batch->movements->pluck('id')->all())->toBe([$movement->id]);
});

test('the scopes limit batches and movements to an organization and a branch', function () {
    $mine = MedicineBatch::factory()->create();
    MedicineBatch::factory()->create();
    MedicineBatch::factory()->create(['organization_id' => $mine->organization_id]);

    expect(MedicineBatch::forOrganization($mine->organization_id)->count())->toBe(2)
        ->and(MedicineBatch::forOrganization($mine->organization_id)->inBranch($mine->branch_id)->pluck('id')->all())->toBe([$mine->id]);

    $movement = StockMovement::factory()->create(['medicine_batch_id' => $mine->id]);
    StockMovement::factory()->create();

    expect(StockMovement::forOrganization($mine->organization_id)->inBranch($mine->branch_id)->pluck('id')->all())->toBe([$movement->id]);
});

test('the expiry status follows section 30: today is Expiring Soon, the warning boundary is inclusive', function (string $expiry, ExpiryStatus $expected) {
    $today = Carbon::parse('2026-06-15');

    expect(ExpiryStatus::of(Carbon::parse($expiry), $today, 30))->toBe($expected);
})->with([
    'yesterday' => ['2026-06-14', ExpiryStatus::Expired],
    'today' => ['2026-06-15', ExpiryStatus::ExpiringSoon],
    'last warning day' => ['2026-07-15', ExpiryStatus::ExpiringSoon],
    'after the window' => ['2026-07-16', ExpiryStatus::Safe],
]);

test('the expiry status badges use the frozen colours', function () {
    expect(ExpiryStatus::Expired->badgeClass())->toBe('danger')
        ->and(ExpiryStatus::ExpiringSoon->badgeClass())->toBe('warning')
        ->and(ExpiryStatus::Safe->badgeClass())->toBe('success');
});
