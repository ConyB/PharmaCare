<?php

use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Support\IntegrityAudit;
use Illuminate\Support\Facades\DB;

/*
 * L20A (plan D29): the batch ledger, movements and purchases checks. Each test builds the audit fixture through the real
 * services, breaks ONE row with a plain query (the models refuse such writes; the query builder fires no model event),
 * and asserts the WHOLE audit: exactly the problems that row breaks, every other check empty.
 */

beforeEach(function () {
    $this->f = auditFixture();
    $this->org = $this->f['organization']->id;
});

/** The ADJUSTMENT_IN that created this batch by Opening Stock. */
function openingMovementOf(MedicineBatch $batch): StockMovement
{
    return StockMovement::query()->where('medicine_batch_id', $batch->id)->where('movement_type', 'ADJUSTMENT_IN')->orderBy('id')->firstOrFail();
}

function remainingNow(MedicineBatch $batch): int
{
    return (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');
}

function batchNamed(string $number): MedicineBatch
{
    return MedicineBatch::query()->where('batch_number', $number)->sole();
}

function receiptMovementOf(MedicineBatch $batch): StockMovement
{
    return StockMovement::query()->where('medicine_batch_id', $batch->id)->where('movement_type', 'PURCHASE_RECEIPT')->sole();
}

/** A movement inserted directly, with what the adjustment writer would store unless overridden. */
function insertMovement(array $values): int
{
    return DB::table('stock_movements')->insertGetId([
        'movement_type' => 'ADJUSTMENT_OUT', 'direction' => 'OUT', 'quantity' => 1, 'reference_type' => 'Adjustment', 'reference_id' => null,
        'reference_number' => 'ADJ-'.now()->format('Y').'-900001', 'notes' => 'Inserted by the test', 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ...$values,
    ]);
}

// --- Batch ledger ---------------------------------------------------------------------------------------------------

it('reports a batch whose Opening Stock movement no longer reads as Opening Stock', function () {
    $batch = $this->f['openingM3'];
    DB::table('stock_movements')->where('id', openingMovementOf($batch)->id)->update(['notes' => 'Count Correction: renamed']);

    expectAudit($this->org, ['Batch ledger' => ["batch {$batch->id}: 0 creating movements, expected exactly one (a purchase receipt or Opening Stock)"]]);
});

it('reports a batch with a second movement that reads as Opening Stock', function () {
    $batch = $this->f['openingM3'];
    DB::table('stock_movements')->where('id', $this->f['adjustmentIn']->id)->update(['notes' => 'Opening Stock']);

    expectAudit($this->org, ['Batch ledger' => ["batch {$batch->id}: 2 creating movements, expected exactly one (a purchase receipt or Opening Stock)"]]);
});

it('reports a balance that its movements do not give', function () {
    $batch = $this->f['openingM3'];
    $remaining = remainingNow($batch);
    DB::table('medicine_batches')->where('id', $batch->id)->update(['quantity_remaining' => $remaining - 1]);

    expectAudit($this->org, ['Batch ledger' => ["batch {$batch->id}: the movements give $remaining, the batch holds ".($remaining - 1)]]);
});

it('reports a received quantity that its creating movement did not move', function () {
    $batch = $this->f['openingM3'];
    DB::table('medicine_batches')->where('id', $batch->id)->update(['quantity_received' => 30]);

    expectAudit($this->org, ['Batch ledger' => ["batch {$batch->id}: its creating movement moved 20, the batch received 30"]]);
});

it('reports a balance above what was received', function () {
    $batch = $this->f['openingM3'];
    $remaining = remainingNow($batch);
    DB::table('medicine_batches')->where('id', $batch->id)->update(['quantity_received' => $remaining - 4]);

    expectAudit($this->org, ['Batch ledger' => [
        "batch {$batch->id}: its creating movement moved 20, the batch received ".($remaining - 4),
        "batch {$batch->id}: holds $remaining, more than the ".($remaining - 4).' received',
    ]]);
});

it('lets only a batch given a starting balance start without a creating movement, from that balance', function () {
    $audit = app(IntegrityAudit::class);
    $made = stockBatch($this->f['m2'], $this->f['main'], 5, now()->addYear()->toDateString());
    $opening = $this->f['openingM3'];

    expect($audit->batchLedger($this->org))->toBe(["batch {$made->id}: 0 creating movements, expected exactly one (a purchase receipt or Opening Stock)"])
        ->and($audit->batchLedger($this->org, [$made->id => 5]))->toBe([])
        ->and($audit->batchLedger($this->org, [$made->id => 4]))->toBe(["batch {$made->id}: the movements give 4, the batch holds 5"])
        ->and($audit->batchLedger($this->org, [$made->id => 5, $opening->id => remainingNow($opening)]))
        ->toBe(["batch {$opening->id}: 1 creating movement, expected none (it has a starting balance)"]);
});

// --- Movements ------------------------------------------------------------------------------------------------------

it('reports a movement without a batch', function () {
    $id = insertMovement(['organization_id' => $this->org, 'branch_id' => $this->f['main']->id, 'medicine_id' => $this->f['m3']->id, 'medicine_batch_id' => null]);

    expectAudit($this->org, ['Movements' => ["movement $id: has no batch"]]);
});

it('reports a movement in another branch than its batch', function () {
    $movement = $this->f['adjustmentOut'];
    DB::table('stock_movements')->where('id', $movement->id)->update(['branch_id' => $this->f['second']->id]);

    expectAudit($this->org, ['Movements' => ["movement {$movement->id}: its organization, branch or medicine is not its batch {$movement->medicine_batch_id}'s"]]);
});

it('reports a movement of no units', function () {
    $batch = $this->f['openingM3'];
    $id = insertMovement(['organization_id' => $this->org, 'branch_id' => $batch->branch_id, 'medicine_id' => $batch->medicine_id, 'medicine_batch_id' => $batch->id, 'quantity' => 0]);

    expectAudit($this->org, ['Movements' => ["movement $id: quantity is 0"]]);
});

it('reports a movement of an unknown type', function () {
    $movement = $this->f['adjustmentOut'];
    DB::table('stock_movements')->where('id', $movement->id)->update(['movement_type' => 'WRONG_TYPE']);

    expectAudit($this->org, ['Movements' => ["movement {$movement->id}: unknown type WRONG_TYPE"]]);
});

it('reports a movement whose direction is not its type\'s', function () {
    $movement = $this->f['adjustmentOut'];
    DB::table('stock_movements')->where('id', $movement->id)->update(['movement_type' => 'ADJUSTMENT_IN']);

    expectAudit($this->org, ['Movements' => ["movement {$movement->id}: ADJUSTMENT_IN must be IN, it is OUT"]]);
});

it('reports a movement that refers to the wrong kind of record', function () {
    $movement = $this->f['adjustmentOut'];
    DB::table('stock_movements')->where('id', $movement->id)->update(['reference_type' => 'Sale']);

    expectAudit($this->org, ['Movements' => ["movement {$movement->id}: ADJUSTMENT_OUT must refer to Adjustment (reference id empty), it refers to Sale (reference id empty)"]]);
});

it('reports a purchase receipt that refers to a purchase that is not its own', function () {
    $batch = batchNamed('LOT-A1');
    $movement = receiptMovementOf($batch);
    DB::table('stock_movements')->where('id', $movement->id)->update(['reference_id' => 999999]);

    expectAudit($this->org, [
        'Movements' => ["movement {$movement->id}: refers to purchase 999999, which is not a purchase of its organization and branch"],
        'Purchases' => ["batch {$batch->id} of purchase {$this->f['received']->purchase_reference}: its PURCHASE_RECEIPT movement refers to another purchase"],
    ]);
});

it('reports a movement whose reference number is not its record\'s', function () {
    $movement = receiptMovementOf(batchNamed('LOT-A1'));
    $purchase = $this->f['received'];
    DB::table('stock_movements')->where('id', $movement->id)->update(['reference_number' => 'PUR-2026-999999']);

    expectAudit($this->org, ['Movements' => ["movement {$movement->id}: reference number PUR-2026-999999 is not purchase {$purchase->id}'s number {$purchase->purchase_reference}"]]);
});

// --- Purchases ------------------------------------------------------------------------------------------------------

it('reports an item whose received quantity is not what it ordered', function () {
    $item = $this->f['received']->items()->orderBy('id')->get()[1];
    DB::table('purchase_items')->where('id', $item->id)->update(['quantity_received' => 5]);

    expectAudit($this->org, ['Purchases' => ["purchase {$this->f['received']->purchase_reference} item {$item->id}: quantity_received is 5, expected 6"]]);
});

it('reports a received item whose batches did not receive what it ordered', function () {
    $purchase = $this->f['received'];
    $item = $purchase->items()->orderBy('id')->first();
    $batch = batchNamed('LOT-A2');
    // The batch and its receipt movement both say 5 instead of 6: the ledger still balances, the line does not.
    DB::table('medicine_batches')->where('id', $batch->id)->update(['quantity_received' => 5, 'quantity_remaining' => remainingNow($batch) - 1]);
    DB::table('stock_movements')->where('id', receiptMovementOf($batch)->id)->update(['quantity' => 5]);

    expectAudit($this->org, ['Purchases' => ["purchase {$purchase->purchase_reference} item {$item->id}: its batches received 9, it ordered 10"]]);
});

it('reports a batch whose supplier is not its purchase\'s', function () {
    $batch = batchNamed('LOT-A1');
    DB::table('medicine_batches')->where('id', $batch->id)->update(['supplier_id' => Supplier::factory()->create(['organization_id' => $this->org])->id]);

    expectAudit($this->org, ['Purchases' => ["batch {$batch->id} of purchase {$this->f['received']->purchase_reference}: its supplier is not the purchase's"]]);
});

it('reports a batch whose cost is not its item\'s unit cost', function () {
    $batch = batchNamed('LOT-A1');
    DB::table('medicine_batches')->where('id', $batch->id)->update(['purchase_cost' => '400.01']);

    expectAudit($this->org, ['Purchases' => ["batch {$batch->id} of purchase {$this->f['received']->purchase_reference}: its cost is not the item's unit cost"]]);
});

it('reports a batch whose medicine is not its item\'s', function () {
    $batch = batchNamed('LOT-A1');
    $receipt = receiptMovementOf($batch);
    $sold = StockMovement::query()->where('medicine_batch_id', $batch->id)->where('movement_type', 'SALE')->sole();
    $sale = $this->f['sale'];
    $item = $sale->items()->sole();
    DB::table('medicine_batches')->where('id', $batch->id)->update(['medicine_id' => $this->f['m4']->id]);

    expectAudit($this->org, [
        'Movements' => [
            "movement {$receipt->id}: its organization, branch or medicine is not its batch {$batch->id}'s",
            "movement {$sold->id}: its organization, branch or medicine is not its batch {$batch->id}'s",
        ],
        'Sales' => ["sale {$sale->sale_reference} item {$item->id}: batch {$batch->id} is not of the item's medicine"],
        'Purchases' => ["batch {$batch->id} of purchase {$this->f['received']->purchase_reference}: its medicine is not the item's"],
    ]);
});

it('reports a Received purchase without its receiver or receiving time', function () {
    DB::table('purchases')->where('id', $this->f['received']->id)->update(['received_at' => null]);

    expectAudit($this->org, ['Purchases' => ["purchase {$this->f['received']->purchase_reference}: Received with received_by or received_at missing"]]);
});

it('reports a purchase marked Cancelled after it was received', function () {
    $purchase = $this->f['received'];
    [$first, $second] = $purchase->items()->orderBy('id')->get()->all();
    $batches = MedicineBatch::query()->whereIn('purchase_item_id', [$first->id, $second->id])->orderBy('id')->pluck('id');
    DB::table('purchases')->where('id', $purchase->id)->update(['status' => 'Cancelled']);
    $reference = $purchase->purchase_reference;

    expectAudit($this->org, ['Purchases' => [
        "purchase $reference: Cancelled with received_by or received_at set",
        "purchase $reference item {$first->id}: quantity_received is 10, expected 0",
        "purchase $reference item {$second->id}: quantity_received is 6, expected 0",
        ...$batches->map(fn (int $id): string => "purchase $reference: Cancelled but has batch $id")->all(),
    ]]);
});

it('reports a Draft purchase that has a batch', function () {
    $batch = $this->f['openingM3'];
    $draft = $this->f['draft'];
    DB::table('medicine_batches')->where('id', $batch->id)->update(['purchase_item_id' => $draft->items()->sole()->id]);
    $reference = $draft->purchase_reference;

    expectAudit($this->org, ['Purchases' => [
        "batch {$batch->id} of purchase $reference: its supplier is not the purchase's",
        "batch {$batch->id} of purchase $reference: its cost is not the item's unit cost",
        "purchase $reference: Draft but has batch {$batch->id}",
        "batch {$batch->id} of purchase $reference: 0 PURCHASE_RECEIPT movements, expected exactly one",
    ]]);
});

it('reports a purchase receipt on a batch that no purchase line made', function () {
    $batch = $this->f['openingM3'];
    $movement = openingMovementOf($batch);
    DB::table('stock_movements')->where('id', $movement->id)->update(['movement_type' => 'PURCHASE_RECEIPT']);

    expectAudit($this->org, [
        'Movements' => ["movement {$movement->id}: PURCHASE_RECEIPT must refer to Purchase (reference id required), it refers to Adjustment (reference id empty)"],
        'Purchases' => ["batch {$batch->id}: a PURCHASE_RECEIPT movement but no purchase line"],
    ]);
});

it('reports a purchase whose money does not add up', function () {
    $draft = $this->f['draft'];
    $received = $this->f['received'];
    DB::table('purchases')->where('id', $received->id)->update(['subtotal' => DB::raw('subtotal + 1')]);
    DB::table('purchase_items')->where('id', $draft->items()->sole()->id)->update(['unit_cost' => '100.01']);
    DB::table('purchases')->where('id', $this->f['cancelledPurchase']->id)->update(['subtotal' => DB::raw('subtotal + 1'), 'total_amount' => DB::raw('total_amount + 1')]);

    expectAudit($this->org, ['Purchases' => [
        "purchase {$received->purchase_reference}: the subtotal is not the total",
        "purchase {$draft->purchase_reference} item {$draft->items()->sole()->id}: the line total is not quantity x unit cost",
        "purchase {$this->f['cancelledPurchase']->purchase_reference}: the total is not the sum of its line totals",
    ]]);
});

// --- Organization isolation -----------------------------------------------------------------------------------------

it('reports a broken row of another organization only under that organization', function () {
    $other = auditFixture();
    $batch = $other['openingM3'];
    DB::table('medicine_batches')->where('id', $batch->id)->update(['quantity_remaining' => remainingNow($batch) - 1]);
    DB::table('stock_movements')->where('id', $other['adjustmentOut']->id)->update(['quantity' => 0]);
    DB::table('purchases')->where('id', $other['draft']->id)->update(['subtotal' => '1.00']);

    expectAudit($this->org);
    expect(collect(app(IntegrityAudit::class)->run($other['organization']->id))->filter()->keys()->all())->toBe(['Batch ledger', 'Movements', 'Purchases'])
        ->and(Organization::query()->count())->toBe(2);
});
