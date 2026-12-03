<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Services\SaleCheckoutService;
use App\Support\ActiveBranch;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** A real sale (through the checkout) of 25 Paracetamol across two batches and 3 Amoxicillin, by $user in $branch. */
function detailedSale($test, $user, $organization, $branch, ?Customer $customer = null): Sale
{
    $paracetamol = saleMedicine($organization, '1500.50', ['name' => 'Paracetamol', 'strength' => '500mg', 'dosage_form' => 'Tablet', 'unit' => 'Tablets']);
    $amoxicillin = saleMedicine($organization, '200.00', ['name' => 'Amoxicillin', 'strength' => '250mg', 'dosage_form' => 'Capsule']);
    stockBatch($paracetamol, $branch, 20, '2026-12-31', ['batch_number' => 'PARA-A', 'purchase_cost' => '777.77']);
    stockBatch($paracetamol, $branch, 50, '2027-05-31', ['batch_number' => 'PARA-B']);
    stockBatch($amoxicillin, $branch, 10, '2027-01-31', ['batch_number' => 'AMOX-1']);

    return app(SaleCheckoutService::class)->checkout($user, $branch, salePayload($branch, [[$paracetamol, 25], [$amoxicillin, 3]], [
        'customer_id' => $customer ? (string) $customer->id : '', 'amount_paid' => '40000',
    ]));
}

test('Sale Details shows the transaction, payment, items, allocations and receipt of a checkout', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Nakato']);
    $sale = detailedSale($this, $cashier, $organization, $branch, $customer);

    $this->get(route('sales.show', $sale))
        ->assertSee('<title>Sales History | PharmaCare Pharmacy</title>', false)
        ->assertSeeInOrder(['Sales', 'Sales History', 'SAL-2026-000001', 'Sale Details', 'Completed', 'Review transaction, payment and inventory allocation details.'])
        ->assertSee('<span class="badge-status neutral">Branch: '.e($branch->name).'</span>', false)
        ->assertSee('href="'.route('sales.index').'"', false)
        ->assertSeeInOrder(['Transaction Information', 'Sale Reference', 'SAL-2026-000001', 'Date / Time', '15 Jun 2026 10:00 AM', 'Customer', 'Grace Nakato', 'Processed By', e($cashier->name), 'Cashier'], false)
        ->assertSeeInOrder(['Payment Information', 'Cash', 'Subtotal', 'UGX 38,112.50', 'Total', 'UGX 38,112.50', 'Amount Paid', 'UGX 40,000', 'Change', 'UGX 1,887.50'])
        ->assertSeeInOrder(['Sale Items', 'Historical medicine prices and committed physical batch allocations.', '2 items'])
        ->assertSeeInOrder(['Paracetamol', '500mg · Tablet', '<td class="numeric">25</td>', 'UGX 1,500.50', 'UGX 37,512.50', '2 Batches', 'View Allocation'], false)
        ->assertSeeInOrder(['Amoxicillin', '<td class="numeric">3</td>', 'UGX 200', 'UGX 600', '1 Batch', 'View Allocation'], false)
        ->assertSeeInOrder(['Receipt Information', 'Receipt RCP-2026-000001 &middot; issued 15 Jun 2026 10:00 AM'], false)
        // L13: the frozen View Receipt and Print Receipt (the print page, in a new tab) after Back to Sales History.
        ->assertSeeInOrder(['Back to Sales History',
            '<a class="btn btn-outline-primary" href="'.route('receipts.show', $sale->receipt).'"><i data-lucide="receipt" aria-hidden="true"></i>View Receipt</a>',
            '<a class="btn btn-primary" href="'.route('receipts.print', $sale->receipt).'" target="_blank" rel="noopener"><i data-lucide="printer" aria-hidden="true"></i>Print Receipt</a>',
            'Transaction Information'], false)
        ->assertDontSee('mismatch')
        ->assertDontSee('Receipt record unavailable.');
});

test('the Batch Allocation modal lists each batch FEFO took, and View Batch opens the Batch Details modal', function () {
    [$cashier, $organization, $branch] = signedInAs('pharmacist');
    $sale = detailedSale($this, $cashier, $organization, $branch);
    $item = $sale->items()->where('quantity', 25)->sole();
    $allocations = $item->allocations()->with('batch')->get();

    $html = $this->get(route('sales.show', $sale))->getContent();

    expect($html)->toContain('data-bs-target="#allocation-'.$item->id.'"')
        ->toContain('id="allocation-'.$item->id.'"')
        ->toMatch('/id="allocation-'.$item->id.'".*?Batch Allocation.*?Paracetamol.*?Sale Item quantity: 25.*?PARA-A.*?20 Tablets.*?31 Dec 2026.*?data-bs-target="#batch-'.$allocations[0]->batch->id.'".*?PARA-B.*?5 Tablets.*?31 May 2027/s')
        ->toContain('id="batch-'.$allocations[0]->batch->id.'"')
        ->toContain('id="batch-'.$allocations[1]->batch->id.'"')
        ->toContain('<dt>Purchase Cost</dt><dd>UGX 777.77</dd>');
});

test('the Cashier gets no receiving or cost details in the Batch Details modals', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $sale = detailedSale($this, $cashier, $organization, $branch);

    $html = $this->get(route('sales.show', $sale))->getContent();

    expect($html)->toContain('Batch Details')
        ->not->toContain('Purchase Cost')->not->toContain('777.77')->not->toContain('Quantity Received')->not->toContain('Purchase Reference');
});

test('a Pharmacist and an Administrator open any sale of the active branch; a Cashier only their own', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $own = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $cashier->id]);
    $colleagues = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'sale_reference' => 'SAL-2026-000777']);

    $this->get(route('sales.show', $own))->assertOk();
    $this->get(route('sales.show', $colleagues))
        ->assertForbidden()
        ->assertSee('Access Denied')
        ->assertSee('You do not have permission to view this sale.')
        ->assertSee('Back to Sales History')
        ->assertDontSee('SAL-2026-000777');

    foreach (['pharmacist', 'admin'] as $role) {
        $this->actingAs(userWithRole($role, $organization, $branch))->get(route('sales.show', $colleagues))->assertOk()->assertSee('SAL-2026-000777');
    }
});

test('another branch\'s sale is a 404: the Administrator is told to switch branch, without any data of the sale', function () {
    [$admin, $organization] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Far Branch']);
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $other->id, 'sale_reference' => 'SAL-2026-000555', 'total_amount' => '12345.00']);

    $this->get(route('sales.show', $sale))
        ->assertNotFound()
        ->assertSee('Sale unavailable.')
        ->assertSee('This sale belongs to another branch. Switch branch context to view it.')
        ->assertDontSee('SAL-2026-000555')
        ->assertDontSee('Branch: Far Branch')   // (the topbar switcher lists every branch anyway)
        ->assertDontSee('12,345');

    $this->withSession([ActiveBranch::SESSION_KEY => $other->id])->get(route('sales.show', $sale))->assertOk()->assertSee('SAL-2026-000555');
});

test('another branch\'s sale is a plain 404 for the Pharmacist and the Cashier, like a sale that does not exist', function (string $role) {
    [, $organization] = signedInAs($role);
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id]);

    $this->get(route('sales.show', $sale))->assertNotFound()->assertDontSee('belongs to another branch');
    $this->get(route('sales.show', 999999))->assertNotFound();
})->with(['pharmacist', 'cashier']);

test('another organization\'s sale is a 404 for every role', function (string $role) {
    signedInAs($role);

    $this->get(route('sales.show', Sale::factory()->create()))->assertNotFound()->assertDontSee('belongs to another branch');
})->with(['admin', 'pharmacist', 'cashier']);

test('guests are sent to sign in', function () {
    $this->get(route('sales.show', Sale::factory()->create()))->assertRedirect(route('login'));
    $this->get(route('sales.index'))->assertRedirect(route('login'));
});

test('the frozen integrity warnings appear for a sale whose saved rows do not agree', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'subtotal' => '30000.00', 'total_amount' => '30000.00']);
    $unallocated = SaleItem::factory()->create(['sale_id' => $sale->id, 'quantity' => 2, 'unit_price' => '5000.00', 'line_total' => '10000.00']);
    $short = SaleItem::factory()->create(['sale_id' => $sale->id, 'quantity' => 4, 'unit_price' => '1000.00', 'line_total' => '5000.00']);
    SaleItemBatch::factory()->create(['sale_item_id' => $short->id, 'quantity' => 3]);

    $this->get(route('sales.show', $sale))
        ->assertSee('Sale total mismatch detected.')
        ->assertSee('Sale Item totals equal UGX 15,000, but the committed subtotal is UGX 30,000.')
        ->assertSee('Batch allocation unavailable for this historical record.')
        ->assertSee('Allocation mismatch detected.')
        ->assertSee('Sale Item quantity is 4, while committed allocations total 3.')
        ->assertSee('Line total mismatch.')
        ->assertSee('Receipt record unavailable.');

    expect($unallocated->allocations()->count())->toBe(0);
});

test('a cancelled sale shows that no receipt is available', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    // Since L12B a cancelled sale with a receipt row says the receipt was voided (SaleCancellationDisplayTest); the frozen
    // text stays for a cancelled sale that truly has no receipt row.
    $sale = Sale::factory()->cancelled()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);

    $this->get(route('sales.show', $sale))
        ->assertSee('<span class="badge-status danger">Cancelled</span>', false)
        ->assertSee('No receipt is available for this cancelled sale.')
        ->assertDontSee('Receipt record unavailable.');
});

test('names on Sale Details are escaped', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => '<script>alert(1)</script>']);
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id]);
    SaleItem::factory()->create(['sale_id' => $sale->id, 'medicine_id' => saleMedicine($organization, '5000.00', ['name' => '<b>Med</b>'])->id]);

    $html = $this->get(route('sales.show', $sale))->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')->not->toContain('<b>Med</b>')->toContain('&lt;b&gt;Med&lt;/b&gt;');
});
