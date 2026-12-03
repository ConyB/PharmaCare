<?php

use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleCheckoutService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/**
 * A real two-batch sale by a Cashier of the branch (6 from NEAR-1, 4 from FAR-1), cancelled through the route by an
 * Administrator at 4:45 PM with the given note. The test is left signed in as $viewer.
 *
 * @return array{0: Sale, 1: Medicine, 2: User}
 */
function cancelledThroughThePage(string $viewer, string $note = 'Wrong strength rung up'): array
{
    [$user, $organization, $branch] = signedInAs($viewer);
    $medicine = saleMedicine($organization, '1000.00', ['name' => 'Ibuprofen', 'strength' => '400mg', 'reorder_level' => 5]);
    stockBatch($medicine, $branch, 6, '2026-07-01', ['batch_number' => 'NEAR-1', 'quantity_received' => 6]);
    stockBatch($medicine, $branch, 30, '2026-09-01', ['batch_number' => 'FAR-1', 'quantity_received' => 30]);
    $seller = $viewer === 'cashier' ? $user : userWithRole('cashier', $organization, $branch);
    $sale = app(SaleCheckoutService::class)->checkout($seller, $branch, salePayload($branch, [[$medicine, 10]]));

    $admin = userWithRole('admin', $organization, null, ['name' => 'Ruth Admin']);
    test()->actingAs($admin);
    test()->travelTo(Carbon::parse('2026-06-15 16:45:00'));
    test()->patch(route('sales.cancel', $sale), ['_modal' => 'sale-cancel', 'reason' => 'Other', 'note' => $note, 'form_complete' => '1'])
        ->assertSessionHas('toast.type', 'success');
    test()->actingAs($user);

    return [$sale->fresh(), $medicine, $admin];
}

test('Sale Details of a cancelled sale: the badge, the Cancellation Information card, the voided receipt and the allocation modal', function () {
    [$sale] = cancelledThroughThePage('admin', "Rang up 10 instead of 1.\nCustomer <b>returned</b> at once");

    $html = $this->get(route('sales.show', $sale))->assertOk()->getContent();

    expect($html)->toContain('<span class="badge-status danger">Cancelled</span>')
        ->toContain('<h2>Cancellation Information</h2>')
        ->toContain('<div><dt>Cancelled By</dt><dd>Ruth Admin<span>Administrator</span></dd></div>')
        ->toContain('<div><dt>Cancelled At</dt><dd>15 Jun 2026 4:45 PM</dd></div>')
        ->toContain('<div><dt>Reason</dt><dd>Other</dd></div>')
        // The note is escaped and keeps its line break (white-space: pre-line).
        ->toContain('<dd class="sale-cancellation-note">Rang up 10 instead of 1.'."\n".'Customer &lt;b&gt;returned&lt;/b&gt; at once</dd>')
        ->not->toContain('<b>returned</b>')
        ->toContain('Receipt '.$sale->receipt->receipt_number.' was voided on 15 Jun 2026 4:45 PM.')
        // L13: the voided receipt can still be viewed (marked VOID), never printed.
        ->toContain('<a class="btn btn-outline-primary" href="'.route('receipts.show', $sale->receipt).'"><i data-lucide="receipt" aria-hidden="true"></i>View Receipt</a>')
        ->not->toContain('href="'.route('receipts.print', $sale->receipt).'"')
        ->not->toContain('Print Receipt')
        ->not->toContain('No receipt is available for this cancelled sale.')
        ->not->toContain('Receipt record unavailable.')
        // No button any more; the Batch Allocation modal still shows what the sale took.
        ->not->toContain('data-modal-open="sale-cancel"')
        ->not->toContain('Only a sale made today can be cancelled.')
        ->toContain('id="allocation-'.$sale->items->first()->id.'"')
        ->toContain('NEAR-1')->toContain('FAR-1');

    // The Cancellation Information card comes after Payment Information.
    expect(strpos($html, 'Cancellation Information'))->toBeGreaterThan(strpos($html, 'Payment Information'));
});

test('the Cashier sees the cancellation card on their own sale, Cancelled By with name and role', function () {
    [$sale] = cancelledThroughThePage('cashier');

    $this->get(route('sales.show', $sale))->assertOk()
        ->assertSee('<div><dt>Cancelled By</dt><dd>Ruth Admin<span>Administrator</span></dd></div>', false)
        ->assertSee('Wrong strength rung up')
        ->assertDontSee('data-modal-open="sale-cancel"', false);
});

test('a cancelled sale whose receipt was somehow not voided shows the integrity warning', function () {
    [, $organization, $branch] = signedInAs('admin');
    $sale = Sale::factory()->cancelled()->withReceipt()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);
    DB::table('receipts')->where('sale_id', $sale->id)->update(['voided_at' => null]);

    $this->get(route('sales.show', $sale))
        ->assertSee('Receipt record not voided.')
        ->assertSee("This cancelled sale's receipt ".$sale->receipt->receipt_number.' is not marked void.', false);
});

test('Sales History shows the red Cancelled badge and the Status filter finds the cancelled sale', function () {
    [$sale, $medicine] = cancelledThroughThePage('admin');
    $completed = app(SaleCheckoutService::class)->checkout(userWithRole('cashier', $sale->organization, $sale->branch), $sale->branch, salePayload($sale->branch, [[$medicine, 1]]));

    $this->get(route('sales.index', ['status' => 'Cancelled']))
        ->assertSee($sale->sale_reference)->assertDontSee($completed->sale_reference)
        ->assertSee('<span class="badge-status danger">Cancelled</span>', false);
    $this->get(route('sales.index', ['status' => 'Completed']))->assertSee($completed->sale_reference)->assertDontSee($sale->sale_reference);
});

test('the ledger shows the Sale Cancelled rows, offers the type, and the SAL number finds the sale and its reversal together', function () {
    [$sale] = cancelledThroughThePage('admin');

    $filtered = $this->get(route('stock-movements.index', ['type' => 'SALE_CANCELLED']))->getContent();
    expect($filtered)->toContain('>Sale Cancelled</option>')
        ->and(substr_count($filtered, '<td><span class="badge-status neutral">Sale Cancelled</span></td>'))->toBe(2)
        ->and($filtered)->toContain('Stock returned by sale cancellation.')
        ->not->toContain('<td><span class="badge-status info">Sale</span></td>');

    $searched = $this->get(route('stock-movements.index', ['search' => $sale->sale_reference]))->getContent();
    expect(substr_count($searched, '<td><span class="badge-status info">Sale</span></td>'))->toBe(2)
        ->and(substr_count($searched, '<td><span class="badge-status neutral">Sale Cancelled</span></td>'))->toBe(2);
});

test('Customers: the cancelled sale leaves the figures but stays in the customer\'s table, with a dash for the receipt', function () {
    [$user, $organization, $branch] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    $medicine = saleMedicine($organization, '1000.00');
    stockBatch($medicine, $branch, 20, '2026-09-01', ['quantity_received' => 20]);
    $sale = app(SaleCheckoutService::class)->checkout($user, $branch, salePayload($branch, [[$medicine, 2]], ['customer_id' => (string) $customer->id]));

    $this->get(route('customers.index'))->assertSee('<td class="numeric"><strong>1</strong><span class="customer-spend">UGX 2,000</span></td>', false);

    $this->actingAs(userWithRole('admin', $organization, null));
    $this->patch(route('sales.cancel', $sale), ['_modal' => 'sale-cancel', 'reason' => 'Duplicate sale', 'note' => '', 'form_complete' => '1'])->assertSessionHas('toast.type', 'success');
    $this->actingAs($user);

    $this->get(route('customers.index'))
        ->assertSee('<td class="numeric"><strong>0</strong><span class="customer-spend">UGX 0</span></td>', false)
        ->assertSee('No completed sales')
        ->assertSee('<span>Sales</span>', false);
    $this->get(route('customers.show', $customer))
        ->assertSee('<span>Completed Purchases</span><strong>0</strong>', false)
        ->assertSee($sale->sale_reference)
        ->assertSee('<td>—</td>', false)
        ->assertDontSee('<td>'.$sale->receipt->receipt_number.'</td>', false)
        ->assertDontSee('href="'.route('receipts.show', $sale->receipt).'"', false);
});
