<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Receipt;
use App\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('a completed checkout lands on its receipt page with the success toast', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization, '1500.00', ['name' => 'Paracetamol']);
    stockBatch($medicine, $branch, 10, '2027-01-01');

    $this->followingRedirects()->post(route('pos.checkout'), salePayload($branch, [[$medicine, 2]], ['amount_paid' => '5000']))
        ->assertOk()
        ->assertSee('Sale completed and receipt generated.')
        ->assertSee('<p>Receipt RCP-2026-000001</p>', false)
        ->assertSee('Paracetamol &times; 2', false)
        ->assertSee('href="'.route('receipts.print', Receipt::sole()).'"', false);
});

test('a completed sale without a receipt row (broken data) goes back to Sale Details instead, never an error', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization, '1000.00');
    stockBatch($medicine, $branch, 10, '2027-01-01');
    $payload = salePayload($branch, [[$medicine, 1]]);

    $this->post(route('pos.checkout'), $payload)->assertSessionHas('toast.type', 'success');
    DB::table('receipts')->delete();

    $this->post(route('pos.checkout'), $payload)
        ->assertRedirect(route('sales.show', Sale::sole()))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This sale was already completed.']);
});

test('Sale Details has no receipt button for a sale without a receipt or with one that was never voided', function (string $status) {
    [$admin, $organization, $branch] = signedInAs('admin');
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'status' => $status, 'sale_date' => '2026-06-14 09:00:00']);

    $this->get(route('sales.show', $sale))->assertOk()->assertDontSee('View Receipt')->assertDontSee('Print Receipt');

    if ($status === 'Cancelled') {
        $receipt = Receipt::factory()->create(['sale_id' => $sale->id, 'voided_at' => null]);
        $this->get(route('sales.show', $sale))->assertSee('Receipt record not voided.')->assertDontSee('href="'.route('receipts.show', $receipt).'"', false);
    }
})->with(['Completed', 'Cancelled']);

test('the Administrator\'s organization-wide customer table links another branch\'s receipt, which opens the switch-branch page', function () {
    [$admin, $organization] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $receipt = saleWithReceipt($admin, ['branch_id' => $other->id, 'customer_id' => $customer->id]);

    $this->get(route('customers.show', $customer))->assertSee('href="'.route('receipts.show', $receipt).'">'.$receipt->receipt_number.'</a>', false);
    $this->get(route('receipts.show', $receipt))->assertNotFound()->assertSee('This receipt belongs to another branch. Switch branch context to view it.');
});
