<?php

use App\Enums\MovementType;
use App\Enums\PrescriptionStatus;
use App\Enums\RecordStatus;
use App\Enums\SaleStatus;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\MedicineBatch;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Services\SaleCheckoutService;
use App\Support\PrescriptionFieldRules;
use App\Support\SaleFieldRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/**
 * A batch of every prescribed medicine in this branch.
 *
 * @return list<MedicineBatch>
 */
function stockForPrescription(Prescription $prescription, Branch $branch, int $units = 20): array
{
    return $prescription->items->map(fn (PrescriptionItem $item): MedicineBatch => stockBatch($item->medicine, $branch, $units, '2027-01-01'))->all();
}

test('the dispensing page shows the frozen screen with the prescription\'s locked customer and lines', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Grace Achieng']);
    $prescription = prescriptionFor($user, [2, 3], ['customer_id' => $customer->id]);
    $prescription->items[0]->medicine->update(['name' => 'Amoxicillin', 'selling_price' => '1500.00']);
    stockForPrescription($prescription, $branch);

    $this->get(route('prescriptions.dispense', $prescription))
        ->assertOk()
        ->assertSee('<title>Prescription Dispensing | ', false)
        ->assertSeeInOrder(['Pharmacy', 'Prescriptions', 'Dispense', 'Prescription Dispensing', 'Complete this prescribed sale using the existing payment and FEFO checkout.'])
        ->assertSee('Dispensing '.$prescription->prescription_reference)
        ->assertSee('Prescribed medicines, quantities, and customer are locked. Completing this sale updates the prescription only after the existing POS transaction succeeds.')
        ->assertSee('value="Grace Achieng" readonly', false)
        ->assertSee('Customer selection is fixed to this prescription.')
        ->assertSeeInOrder(['Amoxicillin', 'UGX 1,500 each', 'Qty 2', 'UGX 3,000', 'Qty 3', 'UGX 3,000', 'Total', 'UGX 6,000'])
        ->assertSee('name="shown_total_cents" value="600000"', false)
        ->assertSee('Cancel Dispensing')
        ->assertDontSee('name="items[', false)
        ->assertDontSee('name="customer_id"', false)
        ->assertDontSee(PrescriptionFieldRules::DISPENSE_SHORT_MESSAGE);
})->with(['admin', 'pharmacist']);

test('a walk-in prescription is dispensed as Walk-in Customer', function () {
    [$pharmacist, , $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [1]);
    stockForPrescription($prescription, $branch);

    $this->get(route('prescriptions.dispense', $prescription))->assertSee('value="Walk-in Customer" readonly', false);
});

test('the dispensing page refuses, in the frozen order, a prescription that cannot be dispensed', function (Closure $setUp, string $message) {
    [$pharmacist, $organization] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2]);
    $setUp($prescription, $organization);

    $this->get(route('prescriptions.dispense', $prescription))
        ->assertRedirect(route('prescriptions.show', $prescription))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => $message]);
})->with([
    'dispensed' => [fn (Prescription $p) => DB::table('prescriptions')->where('id', $p->id)->update(['status' => 'Dispensed']), PrescriptionFieldRules::NOT_DISPENSABLE_MESSAGE],
    'cancelled' => [fn (Prescription $p) => DB::table('prescriptions')->where('id', $p->id)->update(['status' => 'Cancelled']), PrescriptionFieldRules::NOT_DISPENSABLE_MESSAGE],
    'already sold' => [fn (Prescription $p) => Sale::factory()->create(['organization_id' => $p->organization_id, 'branch_id' => $p->branch_id, 'prescription_id' => $p->id]), PrescriptionFieldRules::ALREADY_DISPENSED_MESSAGE],
    'no items' => [fn (Prescription $p) => DB::table('prescription_items')->where('prescription_id', $p->id)->delete(), PrescriptionFieldRules::NOTHING_TO_DISPENSE_MESSAGE],
    'inactive customer' => [fn (Prescription $p, $organization) => DB::table('prescriptions')->where('id', $p->id)->update(['customer_id' => Customer::factory()->inactive()->create(['organization_id' => $organization->id])->id]), PrescriptionFieldRules::DISPENSE_CUSTOMER_MESSAGE],
    'inactive medicine' => [fn (Prescription $p) => DB::table('medicines')->where('id', $p->items->sole()->medicine_id)->update(['status' => 'Inactive']), PrescriptionFieldRules::DISPENSE_MEDICINE_MESSAGE],
]);

test('a prescribed quantity above the saleable units is shown, and Complete Sale is disabled', function () {
    [$pharmacist, , $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [5]);
    stockForPrescription($prescription, $branch, 3);

    $this->get(route('prescriptions.dispense', $prescription))
        ->assertOk()
        ->assertSee('Only 3 saleable units are currently available.')
        ->assertSee(PrescriptionFieldRules::DISPENSE_SHORT_MESSAGE)
        ->assertSee('id="completeSale" disabled', false);
});

test('dispensing completes a normal sale of the prescription, opens the receipt and marks the prescription Dispensed', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $prescription = prescriptionFor($user, [2, 3], ['customer_id' => $customer->id, 'status' => 'Processing']);
    [$firstBatch, $secondBatch] = stockForPrescription($prescription, $branch, 10);

    $response = $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription));

    $sale = Sale::sole();
    $response->assertRedirect(route('receipts.show', Receipt::sole()))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Sale completed and receipt generated.']);

    expect($sale->only(['prescription_id', 'customer_id', 'user_id', 'branch_id', 'total_amount', 'sale_reference']))->toBe([
        'prescription_id' => $prescription->id, 'customer_id' => $customer->id, 'user_id' => $user->id, 'branch_id' => $branch->id,
        'total_amount' => '5000.00', 'sale_reference' => 'SAL-2026-000001',
    ])
        ->and($sale->status)->toBe(SaleStatus::Completed)
        ->and(SaleItem::orderBy('id')->get(['medicine_id', 'quantity'])->toArray())->toBe($prescription->items->map->only(['medicine_id', 'quantity'])->all())
        ->and([$firstBatch->fresh()->quantity_remaining, $secondBatch->fresh()->quantity_remaining])->toBe([8, 7])
        ->and(StockMovement::where('movement_type', MovementType::Sale->value)->count())->toBe(2)
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Dispensed);
})->with(['admin', 'pharmacist']);

test('a prescription is dispensed exactly once: a second Complete Sale sells nothing', function () {
    [$pharmacist, , $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2]);
    [$batch] = stockForPrescription($prescription, $branch, 10);
    $payload = dispensePayload($prescription);

    $this->post(route('prescriptions.dispense.store', $prescription), $payload);
    // The same page posted again with a new token (another tab): refused on the locked rows.
    $this->post(route('prescriptions.dispense.store', $prescription), [...$payload, 'form_token' => str_repeat('b', 40)])
        ->assertRedirect(route('prescriptions.dispense', $prescription))
        ->assertSessionHasErrors(['checkout' => PrescriptionFieldRules::ALREADY_DISPENSED_MESSAGE]);
    // The same token again (a double click): the first sale's receipt.
    $this->post(route('prescriptions.dispense.store', $prescription), $payload)
        ->assertRedirect(route('receipts.show', Receipt::sole()))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This sale was already completed.']);

    expect(Sale::count())->toBe(1)->and($batch->fresh()->quantity_remaining)->toBe(8);
});

test('a prescription edited, cancelled or re-linked since the page was opened is refused as a changed context', function (Closure $change, array $overrides = []) {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2]);
    [$batch] = stockForPrescription($prescription, $branch, 10);
    $payload = dispensePayload($prescription, $overrides);
    $change($prescription, $organization);

    $this->post(route('prescriptions.dispense.store', $prescription), $payload)
        ->assertRedirect(route('prescriptions.dispense', $prescription))
        ->assertSessionHasErrors(['checkout' => PrescriptionFieldRules::CONTEXT_CHANGED_MESSAGE]);

    expect(Sale::count())->toBe(0)->and($batch->fresh()->quantity_remaining)->toBe(10);
})->with([
    'quantity edited' => [fn (Prescription $p) => DB::table('prescription_items')->where('prescription_id', $p->id)->update(['quantity' => 3])],
    'items replaced' => [function (Prescription $p) {
        $item = $p->items->sole();
        DB::table('prescription_items')->where('id', $item->id)->delete();
        DB::table('prescription_items')->insert(['prescription_id' => $p->id, 'medicine_id' => $item->medicine_id, 'quantity' => 2, 'created_at' => now(), 'updated_at' => now()]);
    }],
    'customer linked' => [fn (Prescription $p, $organization) => DB::table('prescriptions')->where('id', $p->id)->update(['customer_id' => Customer::factory()->create(['organization_id' => $organization->id])->id])],
    'cancelled' => [fn (Prescription $p) => DB::table('prescriptions')->where('id', $p->id)->update(['status' => 'Cancelled'])],
    'fingerprint missing' => [fn () => null, ['items_fingerprint' => '']],
]);

test('a fingerprint that is not one is refused before anything is read under a lock', function () {
    [$pharmacist, , $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2]);
    stockForPrescription($prescription, $branch);

    $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription, ['items_fingerprint' => ['x']]))
        ->assertSessionHasErrors(['checkout' => PrescriptionFieldRules::CONTEXT_CHANGED_MESSAGE]);

    expect(Sale::count())->toBe(0);
});

test('a customer or medicine deactivated since the page was opened refuses the dispense with the frozen texts', function (string $table, string $message) {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $prescription = prescriptionFor($pharmacist, [2], ['customer_id' => $customer->id]);
    stockForPrescription($prescription, $branch);
    $payload = dispensePayload($prescription);
    DB::table($table)->where('id', $table === 'customers' ? $customer->id : $prescription->items->sole()->medicine_id)->update(['status' => RecordStatus::Inactive->value]);

    $this->post(route('prescriptions.dispense.store', $prescription), $payload)->assertSessionHasErrors(['checkout' => $message]);

    expect(Sale::count())->toBe(0)->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Pending);
})->with([
    'customer' => ['customers', PrescriptionFieldRules::DISPENSE_CUSTOMER_MESSAGE],
    'medicine' => ['medicines', PrescriptionFieldRules::DISPENSE_MEDICINE_MESSAGE],
]);

test('stock below a prescribed quantity, a short cash amount or a changed price sells nothing', function (Closure $change, string $message) {
    [$pharmacist, , $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [4]);
    $prescription->items->sole()->medicine->update(['name' => 'Cetirizine', 'strength' => '10mg']);
    [$batch] = stockForPrescription($prescription, $branch, 10);
    $payload = dispensePayload($prescription);
    $payload = $change($payload, $batch, $prescription) ?? $payload;

    $this->post(route('prescriptions.dispense.store', $prescription), $payload)->assertSessionHasErrors(['checkout' => $message]);

    expect(Sale::count())->toBe(0)->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Pending);
})->with([
    'stock' => [fn ($payload, MedicineBatch $batch) => tap(null, fn () => DB::table('medicine_batches')->where('id', $batch->id)->update(['quantity_remaining' => 3])), 'Only 3 saleable units of Cetirizine 10mg are currently available.'],
    'cash' => [fn (array $payload) => [...$payload, 'amount_paid' => '3999'], SaleFieldRules::CASH_SHORT_MESSAGE],
    'price' => [fn ($payload, $batch, Prescription $p) => tap(null, fn () => DB::table('medicines')->where('id', $p->items->sole()->medicine_id)->update(['selling_price' => '1250.00'])), 'Prices changed after the dispensing page was opened. The new total is UGX 5,000. Check the total and complete the sale again.'],
]);

test('the medicines, quantities, customer, batches and prescription come from the server, never from the request', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2]);
    [$batch] = stockForPrescription($prescription, $branch, 10);
    $other = prescriptionFor($pharmacist, [1]);
    $otherMedicine = saleMedicine($organization);
    stockBatch($otherMedicine, $branch, 10, '2027-01-01');
    $intruder = Customer::factory()->create(['organization_id' => $organization->id]);

    $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription, [
        'items' => [['medicine_id' => (string) $otherMedicine->id, 'quantity' => '9']],
        'customer_id' => (string) $intruder->id,
        'prescription_id' => (string) $other->id,
        'branch_id' => '999',
    ]))->assertSessionHas('toast.type', 'success');

    expect(Sale::sole()->only(['prescription_id', 'customer_id', 'branch_id']))->toBe(['prescription_id' => $prescription->id, 'customer_id' => null, 'branch_id' => $branch->id])
        ->and(SaleItem::sole()->only(['medicine_id', 'quantity']))->toBe(['medicine_id' => $prescription->items->sole()->medicine_id, 'quantity' => 2])
        ->and($batch->fresh()->quantity_remaining)->toBe(8)
        ->and($other->fresh()->status)->toBe(PrescriptionStatus::Pending);
});

test('another branch\'s prescription cannot be dispensed: a 404 for the Pharmacist, the switch page for the Administrator', function (string $role) {
    [$user, $organization] = signedInAs($role);
    $otherBranch = Branch::factory()->create(['organization_id' => $organization->id]);
    $prescription = Prescription::factory()->withItems([1])->create(['organization_id' => $organization->id, 'branch_id' => $otherBranch->id])->load('items');
    stockForPrescription($prescription, $otherBranch);

    $this->get(route('prescriptions.dispense', $prescription))->assertNotFound();
    $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription))->assertNotFound();

    expect(Sale::count())->toBe(0)->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Pending);
})->with(['admin', 'pharmacist']);

test('the service refuses a prescription of another branch than the one it sells in', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $admin = userWithRole('admin', $organization, $branch);
    $otherBranch = Branch::factory()->create(['organization_id' => $organization->id]);
    $prescription = Prescription::factory()->withItems([1])->create(['organization_id' => $organization->id, 'branch_id' => $otherBranch->id])->load('items');
    stockForPrescription($prescription, $branch);

    expect(fn () => app(SaleCheckoutService::class)->dispense($admin, $branch, $prescription, dispensePayload($prescription)))
        ->toThrow(SaleRuleViolation::class, PrescriptionFieldRules::NOT_DISPENSABLE_MESSAGE)
        ->and(Sale::count())->toBe(0);
});

test('the dispense locks: branch, user, organization, customer, prescription, its Completed sale, its items, medicines, batches; no plain read inside before the last lock; the prescription is written last', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $prescription = prescriptionFor($pharmacist, [1, 1], ['customer_id' => $customer->id]);
    stockForPrescription($prescription, $branch);
    $payload = dispensePayload($prescription);
    $pharmacist->load('role');

    $statements = statementsOf(fn () => app(SaleCheckoutService::class)->dispense($pharmacist, $branch, $prescription, $payload));
    $at = fn (string ...$patterns): ?int => statementPosition($statements, ...$patterns);
    $batchLocks = array_keys(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'from `medicine_batches`') && str_ends_with($sql, 'for update')));
    $order = [
        $at('from `branches`', 'lock in share mode'),
        $at('from `users`', 'lock in share mode'),
        $at('from `organizations`', 'for update'),
        $at('from `customers`', 'lock in share mode'),
        $at('from `prescriptions`', 'for update'),
        $at('from `sales`', 'lock in share mode'),
        $at('from `prescription_items`', 'lock in share mode'),
        $at('from `medicines`', 'for update'),
        min($batchLocks),
        max($batchLocks),
        $at('insert into `sales`'),
        $at('insert into `receipts`'),
        $at('update `prescriptions`'),
    ];

    expect($order)->each->not->toBeNull()
        ->and($order)->toBe(collect($order)->sort()->values()->all())
        ->and($order[12])->toBe(count($statements) - 1);

    foreach (array_slice($statements, $order[0], max($batchLocks) - $order[0] + 1) as $sql) {
        expect(str_contains($sql, 'for update') || str_contains($sql, 'lock in share mode'))->toBeTrue("A plain read before the last lock: $sql");
    }
});

test('a normal Point of Sale checkout never reads or writes a prescription', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $branch, 5, '2027-01-01');
    $payload = salePayload($branch, [[$medicine, 1]]);
    $cashier->load('role');

    $statements = statementsOf(fn () => app(SaleCheckoutService::class)->checkout($cashier, $branch, $payload));

    // (The sale insert names the prescription_id column, with NULL.)
    expect(collect($statements)->filter(fn (string $sql): bool => preg_match('/(from|update|into) `prescription/', $sql) === 1)->all())->toBe([])
        ->and(Sale::sole()->prescription_id)->toBeNull();
});

test('prescription details: Dispense while open; after dispensing the Dispensing Sale card with its sale and receipt', function () {
    [$pharmacist, , $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2]);
    stockForPrescription($prescription, $branch);

    $this->get(route('prescriptions.show', $prescription))
        ->assertSee('href="'.route('prescriptions.dispense', $prescription).'"', false)
        ->assertSee('Dispense Prescription')
        ->assertSee('No completed sale is linked yet. Dispensing remains available while the prescription is eligible.');

    $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription));
    $sale = Sale::sole();

    $this->get(route('prescriptions.show', $prescription))
        ->assertDontSee('Dispense Prescription')
        ->assertDontSee('Edit Prescription')
        ->assertDontSee('Cancel Prescription')
        ->assertSeeInOrder(['Dispensing Sale', $sale->sale_reference.' · Completed', $sale->receipt->receipt_number, 'View Sale'])
        ->assertSee('href="'.route('receipts.show', $sale->receipt).'"', false)
        ->assertSee('href="'.route('sales.show', $sale).'"', false);
});

test('the list shows the dispensing sale under the reference and Dispense between Process and Cancel for open prescriptions', function () {
    [$pharmacist, , $branch] = signedInAs('pharmacist');
    $pending = prescriptionFor($pharmacist, [1], ['prescription_date' => '2026-06-14']);
    $dispensed = prescriptionFor($pharmacist, [1], ['prescription_date' => '2026-06-13']);
    stockForPrescription($dispensed, $branch);
    $this->post(route('prescriptions.dispense.store', $dispensed), dispensePayload($dispensed));

    $this->get(route('prescriptions.index'))
        ->assertSeeInOrder([$pending->prescription_reference, '<span>Process</span>', 'href="'.route('prescriptions.dispense', $pending).'"', '<span>Dispense</span>', '<span>Cancel</span>', $dispensed->prescription_reference, Sale::sole()->sale_reference], false)
        ->assertDontSee('href="'.route('prescriptions.dispense', $dispensed).'"', false);
});

test('Sale Details of a dispensing sale shows the Prescription row first, linked to the prescription', function (string $role) {
    [$user, , $branch] = signedInAs($role);
    $prescription = prescriptionFor($user, [1]);
    stockForPrescription($prescription, $branch);
    $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription));

    $this->get(route('sales.show', Sale::sole()))
        ->assertSeeInOrder(['Transaction Information', '<dt>Prescription</dt>', 'href="'.route('prescriptions.show', $prescription).'"', $prescription->prescription_reference, '<dt>Sale Reference</dt>'], false);
})->with(['admin', 'pharmacist']);

test('a normal sale\'s details have no Prescription row', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $branch, 5, '2027-01-01');
    $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 1]]));

    $this->get(route('sales.show', Sale::sole()))->assertOk()->assertDontSee('<dt>Prescription</dt>', false);
});
