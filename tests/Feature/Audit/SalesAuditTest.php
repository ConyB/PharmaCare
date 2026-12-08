<?php

use App\Models\Customer;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Receipt;
use App\Models\StockMovement;
use App\Support\IntegrityAudit;
use Illuminate\Support\Facades\DB;

/*
 * L20A (plan D29): the sales and prescriptions checks, on the audit fixture (real services only). Each test breaks ONE
 * row with a plain query and asserts the WHOLE audit.
 */

beforeEach(function () {
    $this->f = auditFixture();
    $this->org = $this->f['organization']->id;
    [$this->other] = organizationWithMainBranch('Other Branch');
});

function lot(string $number): MedicineBatch
{
    return MedicineBatch::query()->where('batch_number', $number)->sole();
}

function saleMovement(int $saleId, int $batchId, string $type = 'SALE'): StockMovement
{
    return StockMovement::query()->where('reference_type', 'Sale')->where('reference_id', $saleId)->where('medicine_batch_id', $batchId)->where('movement_type', $type)->sole();
}

function receiptOf(int $saleId): Receipt
{
    return Receipt::query()->where('sale_id', $saleId)->sole();
}

function balanceOf(MedicineBatch $batch): int
{
    return (int) DB::table('medicine_batches')->where('id', $batch->id)->value('quantity_remaining');
}

// --- Sales ----------------------------------------------------------------------------------------------------------

it('reports a sale without its receipt', function () {
    $sale = $this->f['sale'];
    DB::table('receipts')->where('sale_id', $sale->id)->delete();

    expectAudit($this->org, ['Sales' => ["sale {$sale->sale_reference}: no receipt"]]);
});

it('reports a Completed sale whose receipt is void', function () {
    $sale = $this->f['sale'];
    DB::table('receipts')->where('sale_id', $sale->id)->update(['voided_at' => now()]);

    expectAudit($this->org, ['Sales' => ["sale {$sale->sale_reference}: Completed, but receipt ".receiptOf($sale->id)->receipt_number.' is void']]);
});

it('reports a Cancelled sale whose receipt is not void', function () {
    $sale = $this->f['cancelledSale'];
    DB::table('receipts')->where('sale_id', $sale->id)->update(['voided_at' => null]);

    expectAudit($this->org, ['Sales' => ["sale {$sale->sale_reference}: Cancelled, but receipt ".receiptOf($sale->id)->receipt_number.' is not void']]);
});

it('reports a receipt in another branch than its sale', function () {
    $sale = $this->f['sale'];
    DB::table('receipts')->where('sale_id', $sale->id)->update(['branch_id' => $this->f['second']->id]);

    expectAudit($this->org, ['Sales' => ['receipt '.receiptOf($sale->id)->receipt_number.": its organization or branch is not sale {$sale->sale_reference}'s"]]);
});

it('reports a sale item of another organization\'s medicine', function () {
    $sale = $this->f['customerSale'];
    $item = $sale->items()->sole();
    $foreign = Medicine::factory()->create(['organization_id' => $this->other->id]);
    $batch = MedicineBatch::findOrFail(DB::table('sale_item_batches')->where('sale_item_id', $item->id)->sole()->medicine_batch_id);
    DB::table('sale_items')->where('id', $item->id)->update(['medicine_id' => $foreign->id]);

    expectAudit($this->org, ['Sales' => [
        "sale {$sale->sale_reference} item {$item->id}: medicine {$foreign->id} belongs to another organization",
        "sale {$sale->sale_reference} item {$item->id}: batch {$batch->id} is not of the item's medicine",
    ]]);
});

it('reports a sale of another organization\'s customer or user', function () {
    $sale = $this->f['sale'];
    $customer = Customer::factory()->create(['organization_id' => $this->other->id]);
    $user = userWithRole('cashier', $this->other, null);
    DB::table('sales')->where('id', $sale->id)->update(['customer_id' => $customer->id, 'user_id' => $user->id]);

    expectAudit($this->org, ['Sales' => [
        "sale {$sale->sale_reference}: customer {$customer->id} belongs to another organization",
        "sale {$sale->sale_reference}: user {$user->id} belongs to another organization",
    ]]);
});

it('reports a sale whose subtotal is not its total', function () {
    $sale = $this->f['sale'];
    DB::table('sales')->where('id', $sale->id)->update(['subtotal' => DB::raw('subtotal + 1')]);

    expectAudit($this->org, ['Sales' => ["sale {$sale->sale_reference}: the subtotal is not the total"]]);
});

it('reports a sale whose total is not the sum of its line totals', function () {
    $sale = $this->f['sale'];
    DB::table('sales')->where('id', $sale->id)->update(['subtotal' => DB::raw('subtotal + 1'), 'total_amount' => DB::raw('total_amount + 1'), 'amount_paid' => DB::raw('amount_paid + 1')]);

    expectAudit($this->org, ['Sales' => ["sale {$sale->sale_reference}: the total is not the sum of its line totals"]]);
});

it('reports a line total that is not quantity x unit price', function () {
    $sale = $this->f['sale'];
    $item = $sale->items()->sole();
    DB::table('sale_items')->where('id', $item->id)->update(['unit_price' => '999.99']);

    expectAudit($this->org, ['Sales' => ["sale {$sale->sale_reference} item {$item->id}: the line total is not quantity x unit price"]]);
});

it('reports a change that is not amount paid - total', function () {
    $sale = $this->f['sale'];
    DB::table('sales')->where('id', $sale->id)->update(['change_amount' => '0.01']);

    expectAudit($this->org, ['Sales' => ["sale {$sale->sale_reference}: the change is not amount paid - total"]]);
});

it('reports a Mobile Money sale not paid exactly its total', function () {
    $sale = $this->f['mobileSale'];
    DB::table('sales')->where('id', $sale->id)->update(['amount_paid' => DB::raw('total_amount + 100'), 'change_amount' => '100.00']);

    expectAudit($this->org, ['Sales' => ["sale {$sale->sale_reference}: a Mobile Money sale must be paid exactly its total"]]);
});

it('reports allocations that do not add up to the item, nor match the SALE movements', function () {
    $sale = $this->f['sale'];
    $item = $sale->items()->sole();
    $batch = lot('LOT-A1');
    DB::table('sale_item_batches')->where('sale_item_id', $item->id)->where('medicine_batch_id', $batch->id)->update(['quantity' => 3]);

    expectAudit($this->org, ['Sales' => [
        "sale {$sale->sale_reference} item {$item->id}: the allocations add up to 5, the item sold 6",
        "sale {$sale->sale_reference}: batch {$batch->id} has 1 SALE movement for 4 units, the allocations took 3 in 1",
    ]]);
});

it('reports a SALE movement that does not match its allocation (and so the batch ledger)', function () {
    $sale = $this->f['sale'];
    $batch = lot('LOT-A1');
    DB::table('stock_movements')->where('id', saleMovement($sale->id, $batch->id)->id)->update(['quantity' => 3]);

    expectAudit($this->org, [
        'Batch ledger' => ["batch {$batch->id}: the movements give 1, the batch holds 0"],
        'Sales' => ["sale {$sale->sale_reference}: batch {$batch->id} has 1 SALE movement for 3 units, the allocations took 4 in 1"],
    ]);
});

it('reports a cancelled sale that did not give back what it took', function () {
    $sale = $this->f['cancelledSale'];
    $allocation = DB::table('sale_item_batches')->where('sale_item_id', $sale->items()->sole()->id)->sole();
    $batch = MedicineBatch::findOrFail($allocation->medicine_batch_id);
    DB::table('stock_movements')->where('id', saleMovement($sale->id, $batch->id, 'SALE_CANCELLED')->id)->update(['quantity' => 1]);

    expectAudit($this->org, [
        'Batch ledger' => ["batch {$batch->id}: the movements give ".(balanceOf($batch) - 1).', the batch holds '.balanceOf($batch)],
        'Sales' => ["sale {$sale->sale_reference} (Cancelled): batch {$batch->id} was given back 1 in 1 SALE_CANCELLED movement, the allocations took 2 in 1"],
    ]);
});

it('reports a Completed sale with a SALE_CANCELLED movement', function () {
    $sale = $this->f['sale'];
    $batch = lot('LOT-A2');
    DB::table('stock_movements')->insert([
        'organization_id' => $this->org, 'branch_id' => $batch->branch_id, 'medicine_id' => $batch->medicine_id, 'medicine_batch_id' => $batch->id,
        'user_id' => $this->f['admin']->id, 'movement_type' => 'SALE_CANCELLED', 'direction' => 'IN', 'quantity' => 1, 'reference_type' => 'Sale',
        'reference_id' => $sale->id, 'reference_number' => $sale->sale_reference, 'occurred_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    expectAudit($this->org, [
        'Batch ledger' => ["batch {$batch->id}: the movements give ".(balanceOf($batch) + 1).', the batch holds '.balanceOf($batch)],
        'Sales' => ["sale {$sale->sale_reference} (Completed): batch {$batch->id} has 1 SALE_CANCELLED movement"],
    ]);
});

it('reports a sale that took a batch of another branch', function () {
    $sale = $this->f['secondSale'];
    $own = lot('OPEN-S1');
    $main = lot('LOT-A2');
    DB::table('sale_item_batches')->where('sale_item_id', $sale->items()->sole()->id)->update(['medicine_batch_id' => $main->id]);
    $reference = $sale->sale_reference;
    // Per batch, in batch id order (Main's batch was received before Second's Opening Stock).
    expect($main->id)->toBeLessThan($own->id);

    expectAudit($this->org, ['Sales' => [
        "sale $reference: batch {$main->id} has 0 SALE movements for 0 units, the allocations took 1 in 1",
        "sale $reference: batch {$own->id} has 1 SALE movement for 1 unit, the allocations took 0 in 0",
        "sale $reference: batch {$main->id} is in another branch",
    ]]);
});

// --- Prescriptions --------------------------------------------------------------------------------------------------

it('reports a prescription whose status does not match its Completed sales', function () {
    $prescription = $this->f['dispensed'];
    DB::table('prescriptions')->where('id', $prescription->id)->update(['status' => 'Pending']);

    expectAudit($this->org, ['Prescriptions' => ["prescription {$prescription->prescription_reference}: Pending with 1 Completed sale"]]);
});

it('reports a prescription of an unknown status', function () {
    $prescription = $this->f['pending'];
    DB::table('prescriptions')->where('id', $prescription->id)->update(['status' => 'Lost']);

    expectAudit($this->org, ['Prescriptions' => ["prescription {$prescription->prescription_reference}: unknown status Lost"]]);
});

it('reports a dispensed prescription whose sale did not sell exactly its items', function () {
    $prescription = $this->f['dispensed'];
    DB::table('prescription_items')->where('prescription_id', $prescription->id)->update(['quantity' => 2]);

    expectAudit($this->org, ['Prescriptions' => ["prescription {$prescription->prescription_reference}: its dispensing sale {$this->f['dispensingSale']->sale_reference} does not sell exactly its items"]]);
});

it('reports a dispensed prescription whose sale is for another customer', function () {
    $prescription = $this->f['dispensed'];
    DB::table('prescriptions')->where('id', $prescription->id)->update(['customer_id' => Customer::factory()->create(['organization_id' => $this->org])->id]);

    expectAudit($this->org, ['Prescriptions' => ["prescription {$prescription->prescription_reference}: its dispensing sale {$this->f['dispensingSale']->sale_reference} is for another customer"]]);
});

it('reports a dispensing sale whose prescription is in another branch', function () {
    $prescription = $this->f['dispensed'];
    DB::table('prescriptions')->where('id', $prescription->id)->update(['branch_id' => $this->f['second']->id]);

    expectAudit($this->org, ['Prescriptions' => ["sale {$this->f['dispensingSale']->sale_reference}: dispenses prescription {$prescription->prescription_reference} of another organization or branch"]]);
});

it('reports a prescription of another organization\'s customer or medicine', function () {
    $prescription = $this->f['pending'];
    $customer = Customer::factory()->create(['organization_id' => $this->other->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $this->other->id]);
    DB::table('prescriptions')->where('id', $prescription->id)->update(['customer_id' => $customer->id]);
    DB::table('prescription_items')->where('prescription_id', $prescription->id)->update(['medicine_id' => $medicine->id]);

    expectAudit($this->org, ['Prescriptions' => [
        "prescription {$prescription->prescription_reference}: customer {$customer->id} belongs to another organization",
        "prescription {$prescription->prescription_reference}: medicine {$medicine->id} belongs to another organization",
    ]]);
});

it('reports broken sales and prescriptions of another organization only under that organization', function () {
    $other = auditFixture();
    DB::table('receipts')->where('sale_id', $other['sale']->id)->delete();
    DB::table('prescriptions')->where('id', $other['dispensed']->id)->update(['status' => 'Pending']);

    expectAudit($this->org);
    expect(collect(app(IntegrityAudit::class)->run($other['organization']->id))->filter()->keys()->all())->toBe(['Sales', 'Prescriptions']);
});
