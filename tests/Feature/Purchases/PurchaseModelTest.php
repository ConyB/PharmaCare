<?php

use App\Enums\PurchaseStatus;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;

test('purchases and purchase_items use restrictive foreign keys', function (string $table, array $parents) {
    $foreignKeys = collect(Schema::getForeignKeys($table));

    foreach ($parents as $column => $parent) {
        $foreignKey = $foreignKeys->firstWhere('columns', [$column]);

        expect($foreignKey['foreign_table'])->toBe($parent)
            ->and($foreignKey['on_delete'])->toBe('restrict');
    }
})->with([
    'purchases' => ['purchases', ['organization_id' => 'organizations', 'branch_id' => 'branches', 'supplier_id' => 'suppliers', 'created_by' => 'users', 'received_by' => 'users']],
    'purchase_items' => ['purchase_items', ['purchase_id' => 'purchases', 'medicine_id' => 'medicines']],
]);

test('a reference is unique within an organization but may repeat in another', function () {
    $purchase = Purchase::factory()->create(['purchase_reference' => 'PUR-2026-000001']);

    expect(fn () => Purchase::factory()->create(['organization_id' => $purchase->organization_id, 'purchase_reference' => 'PUR-2026-000001']))
        ->toThrow(UniqueConstraintViolationException::class);

    expect(Purchase::factory()->create(['purchase_reference' => 'PUR-2026-000001'])->exists)->toBeTrue();
});

test('a supplier or a medicine with purchase history cannot be deleted', function () {
    $purchase = Purchase::factory()->withItems()->create();

    expect(fn () => Supplier::query()->whereKey($purchase->supplier_id)->delete())->toThrow(QueryException::class)
        ->and(fn () => PurchaseItem::query()->where('purchase_id', $purchase->id)->first()->medicine()->delete())->toThrow(QueryException::class);
});

test('only the typed header fields are mass assignable', function () {
    $purchase = new Purchase([
        'supplier_invoice_number' => 'INV-1', 'purchase_date' => '2026-01-05', 'notes' => 'n',
        'organization_id' => 99, 'branch_id' => 99, 'supplier_id' => 99, 'created_by' => 99, 'received_by' => 99,
        'purchase_reference' => 'PUR-X', 'status' => 'Received', 'subtotal' => '5.00', 'total_amount' => '5.00',
    ]);

    expect($purchase->supplier_invoice_number)->toBe('INV-1')
        ->and($purchase->getAttributes())->not->toHaveKeys(['organization_id', 'branch_id', 'supplier_id', 'created_by', 'received_by', 'purchase_reference', 'status', 'subtotal', 'total_amount']);
});

test('the factory states build drafts, received and cancelled purchases with exact totals', function () {
    $draft = Purchase::factory()->withItems([[3, '1500.50'], [1, '0.05']])->create();

    expect($draft->status)->toBe(PurchaseStatus::Draft)->and($draft->isDraft())->toBeTrue()
        ->and($draft->fresh()->total_amount)->toBe('4501.55')
        ->and($draft->fresh()->subtotal)->toBe('4501.55')
        ->and($draft->items)->toHaveCount(2)
        ->and($draft->items->first()->quantity_received)->toBe(0)
        ->and($draft->items->first()->batch_number)->toBeNull();

    expect(Purchase::factory()->received()->create()->status)->toBe(PurchaseStatus::Received)
        ->and(Purchase::factory()->received()->create()->received_by)->not->toBeNull()
        ->and(Purchase::factory()->cancelled()->create()->status)->toBe(PurchaseStatus::Cancelled);
});

test('scopes limit purchases to an organization and a branch', function () {
    $mine = Purchase::factory()->create();
    Purchase::factory()->create();
    Purchase::factory()->create(['organization_id' => $mine->organization_id]);

    expect(Purchase::forOrganization($mine->organization_id)->count())->toBe(2)
        ->and(Purchase::forOrganization($mine->organization_id)->inBranch($mine->branch_id)->pluck('id')->all())->toBe([$mine->id]);
});
