<?php

use App\Enums\PaymentMethod;
use App\Enums\PrescriptionStatus;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Prescription;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Support\ActiveBranch;
use App\Support\PurchaseFieldRules;
use App\Support\SaleCheckoutToken;
use App\Support\SaleFieldRules;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

test('every role completes a sale: the receipt page opens with the success toast and the stock leaves the batch', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $medicine = saleMedicine($organization, '1500.00');
    $batch = stockBatch($medicine, $branch, 10, '2027-01-01');

    $response = $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 4]], ['amount_paid' => '10000']));

    $sale = Sale::sole();
    $response->assertRedirect(route('receipts.show', Receipt::sole()))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Sale completed and receipt generated.']);
    expect($sale->user_id)->toBe($user->id)
        ->and($sale->only(['total_amount', 'amount_paid', 'change_amount']))->toBe(['total_amount' => '6000.00', 'amount_paid' => '10000.00', 'change_amount' => '4000.00'])
        ->and($batch->fresh()->quantity_remaining)->toBe(6)
        ->and(Receipt::sole()->sale_id)->toBe($sale->id);
})->with(['admin', 'pharmacist', 'cashier']);

test('a refused checkout goes back to the Point of Sale with the cart refilled and saves nothing', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization, '1000.00', ['name' => 'Cetirizine', 'strength' => '10mg']);
    $batch = stockBatch($medicine, $branch, 2, '2027-01-01');
    $payload = salePayload($branch, [[$medicine, 3]]);

    $this->post(route('pos.checkout'), $payload)
        ->assertRedirect(route('pos.index'))
        ->assertSessionHasErrors(['checkout' => 'Only 2 saleable units of Cetirizine 10mg are currently available.'])
        ->assertSessionHasInput('items', $payload['items'])
        ->assertSessionHasInput('payment_method', 'Cash')
        ->assertSessionMissing('_old_input.form_token')
        ->assertSessionMissing('toast');

    expect(Sale::count())->toBe(0)->and($batch->fresh()->quantity_remaining)->toBe(2);
});

test('a refused checkout releases its token: the corrected cart with the same token completes the sale', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization, '1000.00');
    stockBatch($medicine, $branch, 2, '2027-01-01');
    $refused = salePayload($branch, [[$medicine, 3]]);

    $this->post(route('pos.checkout'), $refused)->assertSessionHasErrors('checkout');
    $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 2]], ['form_token' => $refused['form_token']]))
        ->assertSessionHas('toast.type', 'success');

    expect(Sale::count())->toBe(1);
});

test('a double submit sells once: the second request is told the sale was already completed', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization, '1000.00');
    $batch = stockBatch($medicine, $branch, 10, '2027-01-01');
    $payload = salePayload($branch, [[$medicine, 3]]);

    $this->post(route('pos.checkout'), $payload)->assertSessionHas('toast.type', 'success');
    $this->post(route('pos.checkout'), $payload)
        ->assertRedirect(route('receipts.show', Receipt::sole()))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This sale was already completed.']);

    expect(Sale::count())->toBe(1)
        ->and($batch->fresh()->quantity_remaining)->toBe(7)
        ->and(StockMovement::query()->where('movement_type', 'SALE')->count())->toBe(1);
});

test('while the same token is still being completed, a second submit is refused and sells nothing', function () {
    [$user, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization, '1000.00');
    $batch = stockBatch($medicine, $branch, 10, '2027-01-01');
    $payload = salePayload($branch, [[$medicine, 3]]);
    (new SaleCheckoutToken($user, $payload['form_token']))->claim();

    $this->post(route('pos.checkout'), $payload)->assertSessionHasErrors(['checkout' => SaleFieldRules::IN_PROGRESS_MESSAGE]);

    expect(Sale::count())->toBe(0)->and($batch->fresh()->quantity_remaining)->toBe(10);
});

test('a missing or malformed token is refused', function (mixed $token) {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $branch, 10, '2027-01-01');

    $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 1]], ['form_token' => $token]))
        ->assertRedirect(route('pos.index'))
        ->assertSessionHasErrors(['form_token' => PurchaseFieldRules::TOKEN_MESSAGE]);

    expect(Sale::count())->toBe(0);
})->with(['missing' => [null], 'too short' => ['abc'], 'an array' => [['x']]]);

test('a malformed request gets its message, never a server error, and saves nothing', function (Closure $payload, string $message) {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $branch, 10, '2027-01-01');

    $this->post(route('pos.checkout'), $payload($branch, $medicine))->assertSessionHasErrors(['checkout' => $message]);

    expect(Sale::count())->toBe(0);
})->with([
    'nested arrays for the lines' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, 1]], ['items' => [[['x']]]]), SaleFieldRules::ITEM_MESSAGE],
    'exponent notation' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, '1e3']]), SaleFieldRules::ITEM_MESSAGE],
    'a zero quantity' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, 0]]), SaleFieldRules::ITEM_MESSAGE],
    'a negative quantity' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, -2]]), SaleFieldRules::ITEM_MESSAGE],
    'a huge number' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, '9999999999999999999999']]), SaleFieldRules::ITEM_MESSAGE],
    'invalid UTF-8' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, "2\xC3"]]), SaleFieldRules::ITEM_MESSAGE],
    'a cut-off form' => [fn ($branch, $medicine) => array_diff_key(salePayload($branch, [[$medicine, 1]]), ['form_complete' => true]), PurchaseFieldRules::CUT_OFF_MESSAGE],
    'an empty cart' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, 1]], ['items' => []]), SaleFieldRules::EMPTY_CART_MESSAGE],
    'the same medicine twice' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, 1], [$medicine, 2]]), SaleFieldRules::DUPLICATE_MESSAGE],
    'a nested customer' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, 1]], ['customer_id' => ['1']]), SaleFieldRules::CUSTOMER_MESSAGE],
    'a nested payment method' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, 1]], ['payment_method' => ['Cash']]), SaleFieldRules::PAYMENT_MESSAGE],
    'a nested amount' => [fn ($branch, $medicine) => salePayload($branch, [[$medicine, 1]], ['amount_paid' => ['5']]), SaleFieldRules::AMOUNT_MESSAGE],
]);

test('51 lines are refused', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $lines = array_map(fn (): array => [saleMedicine($organization), 1], range(1, 51));

    $this->post(route('pos.checkout'), salePayload($branch, $lines))->assertSessionHasErrors(['checkout' => SaleFieldRules::TOO_MANY_MESSAGE]);

    expect(Sale::count())->toBe(0);
});

test('another organization\'s customer is refused like an inactive one', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $branch, 10, '2027-01-01');

    $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 1]], ['customer_id' => (string) Customer::factory()->create()->id]))
        ->assertSessionHasErrors(['checkout' => SaleFieldRules::CUSTOMER_MESSAGE]);

    expect(Sale::count())->toBe(0);
});

test('Mobile Money ignores the posted amount', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization, '750.00');
    stockBatch($medicine, $branch, 10, '2027-01-01');

    $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 2]], ['payment_method' => 'Mobile Money', 'amount_paid' => '999999']))
        ->assertSessionHas('toast.type', 'success');

    expect(Sale::sole()->only(['amount_paid', 'change_amount']))->toBe(['amount_paid' => '1500.00', 'change_amount' => '0.00'])
        ->and(Sale::sole()->payment_method)->toBe(PaymentMethod::MobileMoney);
});

test('injected ownership, price, total, batch, status, reference and date values change nothing', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = saleMedicine($organization, '1000.00');
    $batch = stockBatch($medicine, $branch, 10, '2027-01-01');
    $foreignBatch = stockBatch($medicine, $other, 10, '2026-07-01');
    $admin = userWithRole('admin', $organization, null);
    $payload = salePayload($branch, [[$medicine, 2]]);
    $payload['items'][0] += ['unit_price' => '1', 'line_total' => '1', 'medicine_batch_id' => (string) $foreignBatch->id, 'batch_id' => (string) $foreignBatch->id];
    // A real Pending prescription of this organization and branch (L14): only dispensing may link a sale to it.
    $prescription = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);

    $this->post(route('pos.checkout'), [...$payload,
        'organization_id' => '999', 'branch_id' => (string) $other->id, 'user_id' => (string) $admin->id, 'unit_price' => '1', 'subtotal' => '1',
        'total_amount' => '1', 'change_amount' => '5', 'status' => 'Cancelled', 'sale_reference' => 'SAL-1999-999999', 'receipt_number' => 'RCP-X',
        'sale_date' => '2020-01-01 00:00:00', 'prescription_id' => (string) $prescription->id, 'notes' => 'injected',
    ])->assertSessionHas('toast.type', 'success');

    $sale = Sale::sole();
    expect($sale->only(['organization_id', 'branch_id', 'user_id', 'prescription_id', 'total_amount', 'change_amount', 'sale_reference', 'notes']))->toBe([
        'organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $cashier->id, 'prescription_id' => null, 'total_amount' => '2000.00',
        'change_amount' => '0.00', 'sale_reference' => 'SAL-2026-000001', 'notes' => null,
    ])
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Pending)
        ->and($sale->status)->toBe(SaleStatus::Completed)
        ->and($sale->sale_date->format('Y-m-d H:i:s'))->toBe('2026-06-15 10:00:00')
        ->and(SaleItem::sole()->unit_price)->toBe('1000.00')
        ->and(Receipt::sole()->receipt_number)->toBe('RCP-2026-000001')
        ->and($batch->fresh()->quantity_remaining)->toBe(8)
        ->and($foreignBatch->fresh()->quantity_remaining)->toBe(10);
});

test('a checkout posted for another branch than the working one sells nothing and clears the cart', function () {
    [, $organization, $main] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $main, 10, '2027-01-01');
    stockBatch($medicine, $other, 10, '2027-01-01');

    $this->withSession([ActiveBranch::SESSION_KEY => $other->id])
        ->post(route('pos.checkout'), salePayload($main, [[$medicine, 1]]))
        ->assertRedirect(route('pos.index'))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'The uncommitted sale was cleared when the branch changed.'])
        ->assertSessionMissing('_old_input')
        ->assertSessionHasNoErrors();

    expect(Sale::count())->toBe(0);
});

test('a Cashier moved to another branch while the POS was open sells nothing in either branch', function () {
    [$cashier, $organization, $main] = signedInAs('cashier');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = saleMedicine($organization);
    $batch = stockBatch($medicine, $main, 10, '2027-01-01');
    $payload = salePayload($main, [[$medicine, 1]]);
    $cashier->forceFill(['branch_id' => $other->id])->save();

    $this->post(route('pos.checkout'), $payload)->assertSessionHas('toast.message', SaleFieldRules::BRANCH_CHANGED_MESSAGE);

    expect(Sale::count())->toBe(0)->and($batch->fresh()->quantity_remaining)->toBe(10);
});

test('a user deactivated while the POS was open is signed out and sells nothing', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $branch, 10, '2027-01-01');
    $payload = salePayload($branch, [[$medicine, 1]]);
    $cashier->forceFill(['status' => 'Inactive'])->save();

    $this->post(route('pos.checkout'), $payload)->assertRedirect(route('login'));

    $this->assertGuest();
    expect(Sale::count())->toBe(0);
});
