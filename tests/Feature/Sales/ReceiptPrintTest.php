<?php

use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** The receipt card alone, white space collapsed. */
function printedCard(string $html): string
{
    preg_match('/<article class="app-card receipt">.*?<\/article>/s', $html, $card);

    return preg_replace('/\s+/', ' ', $card[0] ?? '');
}

test('the print page has its own layout: no shell, the receipt, the Printed line with who printed it, and one print script', function (string $role, string $label) {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $receipt = saleWithReceipt($cashier, receiptAttributes: ['receipt_number' => 'RCP-2026-000042']);
    $printer = $role === 'cashier' ? $cashier : userWithRole($role, $organization, $branch, ['name' => 'Printing Person']);
    $this->actingAs($printer);
    $this->travelTo(Carbon::parse('2026-06-16 08:05:00'));

    $response = $this->get(route('receipts.print', $receipt))
        ->assertOk()
        ->assertSee('<title>Receipt RCP-2026-000042 | PharmaCare Pharmacy</title>', false)
        ->assertSee('<body class="print-body">', false)
        ->assertSee('href="'.asset('assets/css/receipt-print.css').'"', false)
        ->assertSee('<script src="'.asset('assets/js/receipt-print.js').'"></script>', false)
        ->assertSeeInOrder(['<a class="btn btn-secondary" href="'.route('receipts.show', $receipt).'">Back to Receipt</a>', 'Receipt RCP-2026-000042',
            '<p class="receipt-printed">Printed 16 Jun 2026 8:05 AM by '.e($printer->name).' ('.$label.')</p>', '</article>'], false);

    foreach (['app-shell', 'app-sidebar', 'app-topbar', 'app-footer', 'id="activeBranch"', 'toast-stack', 'shell.js', 'lucide', 'data-bs-toggle="modal"'] as $shellPart) {
        $response->assertDontSee($shellPart, false);
    }
    expect(substr_count($response->getContent(), '<script'))->toBe(1)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
})->with([['cashier', 'Cashier'], ['pharmacist', 'Pharmacist'], ['admin', 'Administrator']]);

test('the print page draws exactly the receipt page\'s card, plus the Printed line', function () {
    [$cashier] = signedInAs('cashier');
    $receipt = saleWithReceipt($cashier);

    $shown = printedCard($this->get(route('receipts.show', $receipt))->getContent());
    $printed = printedCard($this->get(route('receipts.print', $receipt))->getContent());

    expect($shown)->not->toBe('')
        ->and(preg_replace('/ ?<p class="receipt-printed">.*?<\/p>/', '', $printed))->toBe($shown);
});

test('a voided receipt is never printed: its print page goes back to the receipt page with a warning toast', function (string $role) {
    [$user] = signedInAs($role);
    $receipt = saleWithReceipt($user, ['status' => 'Cancelled', 'sale_date' => '2026-06-15 09:30:00']);

    $this->get(route('receipts.print', $receipt))
        ->assertRedirect(route('receipts.show', $receipt))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'A voided receipt cannot be printed.']);

    $this->followingRedirects()->get(route('receipts.print', $receipt))
        ->assertOk()
        ->assertSee('<strong>VOID</strong>', false)
        ->assertSee('A voided receipt cannot be printed.')
        ->assertDontSee('receipt-printed');
})->with(['admin', 'pharmacist', 'cashier']);

test('a cancelled sale\'s receipt that was never voided (broken data) is not printed either', function () {
    [$admin] = signedInAs('admin');
    $receipt = saleWithReceipt($admin, ['status' => 'Cancelled', 'sale_date' => '2026-06-15 09:30:00'], receiptAttributes: ['voided_at' => null]);

    expect($receipt->isVoided())->toBeFalse();

    $this->get(route('receipts.print', $receipt))->assertRedirect(route('receipts.show', $receipt));
    $this->get(route('receipts.show', $receipt))->assertSee('disabled aria-describedby="receiptPrintUnavailable"', false);
});
