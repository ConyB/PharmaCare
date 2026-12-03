<?php

use App\Models\Branch;
use App\Models\Receipt;
use App\Models\Sale;
use App\Support\ActiveBranch;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('guests are sent to sign in and an inactive user is signed out, on the receipt page and the print page', function (string $route) {
    $receipt = Receipt::factory()->create();
    $this->get(route($route, $receipt))->assertRedirect(route('login'));

    [$cashier] = signedInAs('cashier');
    $own = saleWithReceipt($cashier);
    $cashier->forceFill(['status' => 'Inactive'])->save();

    $this->get(route($route, $own))->assertRedirect(route('login'));
    $this->assertGuest();
})->with(['receipts.show', 'receipts.print']);

test('the receipt page: in the shell, Back to Receipts, New Sale, Print Receipt in a new tab, and no View Sale button', function () {
    [$cashier] = signedInAs('cashier');
    $receipt = saleWithReceipt($cashier, ['sale_reference' => 'SAL-2026-000004'], receiptAttributes: ['receipt_number' => 'RCP-2026-000004']);

    $response = $this->get(route('receipts.show', $receipt))
        ->assertOk()
        ->assertSee('<title>Receipts | PharmaCare Pharmacy</title>', false)
        ->assertSee('class="app-sidebar', false)
        ->assertSeeInOrder([
            'href="'.route('receipts.index').'"', 'Back to Receipts',
            'href="'.route('pos.index').'"', 'New Sale',
            'href="'.route('receipts.print', $receipt).'" target="_blank" rel="noopener"', 'Print Receipt',
            'Receipt RCP-2026-000004',
        ], false)
        ->assertDontSee('View Sale')
        ->assertDontSee('href="'.route('sales.show', $receipt->sale).'"', false)
        ->assertDontSee('receipt-printed')
        ->assertDontSee('VOID');

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('a voided receipt is still shown, marked VOID inside the card, with Print Receipt disabled and the reason', function () {
    [$admin] = signedInAs('admin');
    $receipt = saleWithReceipt($admin, ['sale_reference' => 'SAL-2026-000009', 'status' => 'Cancelled', 'sale_date' => '2026-06-15 09:30:00', 'cancelled_at' => '2026-06-15 09:45:00']);

    expect($receipt->isVoided())->toBeTrue();

    $this->get(route('receipts.show', $receipt))
        ->assertOk()
        ->assertSeeInOrder(['<article class="app-card receipt">', '<strong>VOID</strong> — Sale SAL-2026-000009 was cancelled on 15 Jun 2026 9:45 AM. This receipt is no longer valid.', '</article>'], false)
        ->assertSee('<button class="btn btn-primary" type="button" disabled aria-describedby="receiptPrintUnavailable">', false)
        ->assertSee('<p class="form-text m-0" id="receiptPrintUnavailable">A voided receipt cannot be printed.</p>', false)
        ->assertDontSee('href="'.route('receipts.print', $receipt).'"', false);
});

test('the Cashier opens the receipts of their own sales only: another user\'s is the 403 Access Denied page, without its data', function (string $route) {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $colleagues = saleWithReceipt($cashier, ['sale_reference' => 'SAL-2026-000777'], userWithRole('cashier', $organization, $branch), ['receipt_number' => 'RCP-2026-000777']);

    $this->get(route($route, $colleagues))
        ->assertForbidden()
        ->assertSee('<title>Receipts | PharmaCare Pharmacy</title>', false)
        ->assertSee('Access Denied')
        ->assertSee('You do not have permission to view this receipt.')
        ->assertSee('href="'.route('receipts.index').'"', false)
        ->assertSee('Back to Receipts')
        ->assertDontSee('RCP-2026-000777')
        ->assertDontSee('SAL-2026-000777');
})->with(['receipts.show', 'receipts.print']);

test('the Pharmacist and the Administrator open any receipt of the active branch', function (string $role) {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $receipt = saleWithReceipt($cashier, receiptAttributes: ['receipt_number' => 'RCP-2026-000321']);

    $this->actingAs(userWithRole($role, $organization, $branch));

    $this->get(route('receipts.show', $receipt))->assertOk()->assertSee('Receipt RCP-2026-000321');
    $this->get(route('receipts.print', $receipt))->assertOk()->assertSee('Receipt RCP-2026-000321');
})->with(['pharmacist', 'admin']);

test('another branch\'s receipt is a 404: the Administrator is told to switch branch, without any data of the receipt', function (string $route) {
    [$admin, $organization] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Far Branch']);
    $receipt = saleWithReceipt($admin, ['branch_id' => $other->id, 'sale_reference' => 'SAL-2026-000555', 'total_amount' => '12345.00'], receiptAttributes: ['receipt_number' => 'RCP-2026-000555']);

    $this->get(route($route, $receipt))
        ->assertNotFound()
        ->assertSee('<title>Receipts | PharmaCare Pharmacy</title>', false)
        ->assertSee('Receipt unavailable.')
        ->assertSee('This receipt belongs to another branch. Switch branch context to view it.')
        ->assertSee('Back to Receipts')
        ->assertDontSee('RCP-2026-000555')
        ->assertDontSee('SAL-2026-000555')
        ->assertDontSee('12,345');

    $this->withSession([ActiveBranch::SESSION_KEY => $other->id])->get(route($route, $receipt))->assertOk()->assertSee('RCP-2026-000555');
})->with(['receipts.show', 'receipts.print']);

test('another branch\'s receipt is a plain 404 for the Pharmacist and the Cashier, like one that does not exist', function (string $role) {
    [$user, $organization] = signedInAs($role);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $receipt = saleWithReceipt($user, ['branch_id' => $other->id]);

    foreach (['receipts.show', 'receipts.print'] as $route) {
        $this->get(route($route, $receipt))->assertNotFound()->assertDontSee('belongs to another branch');
        $this->get(route($route, 999999))->assertNotFound();
    }
    $this->get('/receipts/abc')->assertNotFound();
})->with(['pharmacist', 'cashier']);

test('a receipt whose branch is not its sale\'s (broken data) is never shown', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $other->id, 'user_id' => $user->id]);
    $receipt = Receipt::factory()->create(['sale_id' => $sale->id, 'branch_id' => $branch->id, 'receipt_number' => 'RCP-2026-000888']);

    $this->get(route('receipts.show', $receipt))->assertNotFound()->assertDontSee('RCP-2026-000888');
})->with(['admin', 'pharmacist', 'cashier']);

test('another organization\'s receipt is a 404 for every role', function (string $role) {
    signedInAs($role);
    $receipt = Receipt::factory()->create();

    $this->get(route('receipts.show', $receipt))->assertNotFound()->assertDontSee('belongs to another branch');
    $this->get(route('receipts.print', $receipt))->assertNotFound()->assertDontSee('belongs to another branch');
})->with(['admin', 'pharmacist', 'cashier']);
