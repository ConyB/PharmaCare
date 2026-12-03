<?php

use App\Enums\MovementType;
use App\Enums\PrescriptionStatus;
use App\Enums\SaleStatus;
use App\Exceptions\SaleCancellationRuleViolation;
use App\Models\Branch;
use App\Models\MedicineBatch;
use App\Models\Prescription;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\SaleCancellationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/**
 * The Administrator dispenses a one-item prescription of 2 units from a batch of 10.
 *
 * @return array{0: User, 1: Branch, 2: Prescription, 3: MedicineBatch, 4: Sale}
 */
function dispensedByAdministrator(object $test): array
{
    [$admin, , $branch] = signedInAs('admin');
    $prescription = prescriptionFor($admin, [2]);
    $batch = stockBatch($prescription->items->sole()->medicine, $branch, 10, '2027-01-01');
    $test->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription));

    return [$admin, $branch, $prescription, $batch, Sale::sole()];
}

/** A valid Cancel Sale modal body. */
function prescriptionSaleCancelInput(): array
{
    return ['reason' => 'Wrong item or quantity', 'note' => '', 'form_complete' => '1'];
}

test('cancelling a dispensing sale returns the stock and the prescription to Pending, and it can be dispensed again', function () {
    [, , $prescription, $batch, $sale] = dispensedByAdministrator($this);

    $this->patch(route('sales.cancel', $sale), prescriptionSaleCancelInput())
        ->assertRedirect(route('sales.show', $sale))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Sale cancelled. Stock returned to its batches.']);

    expect($sale->fresh()->status)->toBe(SaleStatus::Cancelled)
        ->and($batch->fresh()->quantity_remaining)->toBe(10)
        ->and(StockMovement::where('movement_type', MovementType::SaleCancelled->value)->count())->toBe(1)
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Pending);

    $this->get(route('prescriptions.show', $prescription))
        ->assertSee('Dispense Prescription')
        ->assertSee('No completed sale is linked yet.')
        ->assertSee('Sale <a href="'.route('sales.show', $sale).'">'.$sale->sale_reference.'</a> was cancelled on 15 Jun 2026 10:00 AM.', false);

    $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Sale completed and receipt generated.']);

    $again = Sale::where('status', SaleStatus::Completed->value)->sole();
    expect($again->prescription_id)->toBe($prescription->id)
        ->and($again->id)->not->toBe($sale->id)
        ->and($batch->fresh()->quantity_remaining)->toBe(8)
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Dispensed);
});

test('the cancel modal of a dispensing sale says the prescription returns to Pending', function () {
    [, , $prescription, , $sale] = dispensedByAdministrator($this);

    $this->get(route('sales.show', $sale))
        ->assertSee('Prescription '.$prescription->prescription_reference.' returns to Pending and can be dispensed again.');
});

test('a normal sale\'s cancel modal is unchanged', function () {
    [, $organization, $branch] = signedInAs('admin');
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $branch, 5, '2027-01-01');
    $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 1]]));
    $sale = Sale::sole();

    $this->get(route('sales.show', $sale))
        ->assertSeeInOrder([
            'This returns every unit to the batches it was sold from, voids receipt '.Receipt::sole()->receipt_number.' and cannot be undone.</p>',
            '<p class="small text-secondary">1 item · 1 unit · UGX 1,000</p>',
        ], false)
        ->assertDontSee('returns to Pending');
});

test('a dispensing sale whose prescription is not Dispensed is not cancelled, and nothing changes', function (string $status) {
    [$admin, $branch, $prescription, $batch, $sale] = dispensedByAdministrator($this);
    DB::table('prescriptions')->where('id', $prescription->id)->update(['status' => $status]);

    expect(fn () => app(SaleCancellationService::class)->cancel($admin, $branch, $sale, prescriptionSaleCancelInput()))
        ->toThrow(SaleCancellationRuleViolation::class, 'Prescription '.$prescription->prescription_reference.' of this sale is not marked Dispensed, so the sale cannot be cancelled. Nothing was changed.')
        ->and($sale->fresh()->status)->toBe(SaleStatus::Completed)
        ->and(Receipt::sole()->voided_at)->toBeNull()
        ->and($batch->fresh()->quantity_remaining)->toBe(8)
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::from($status));
})->with(['Pending', 'Processing', 'Cancelled']);

test('the cancellation locks the prescription after the receipt and before the sale lines, and writes it last', function () {
    [$admin, $branch, , , $sale] = dispensedByAdministrator($this);
    $admin->load('role');

    $statements = statementsOf(fn () => app(SaleCancellationService::class)->cancel($admin, $branch, $sale, prescriptionSaleCancelInput()));
    $at = fn (string ...$patterns): ?int => statementPosition($statements, ...$patterns);
    $order = [
        $at('from `organizations`', 'for update'),
        $at('from `sales`', 'for update'),
        $at('from `receipts`', 'for update'),
        $at('from `prescriptions`', 'for update'),
        $at('from `sale_items`', 'lock in share mode'),
        $at('from `medicine_batches`', 'for update'),
        $at('update `receipts`'),
        $at('update `prescriptions`'),
    ];

    expect($order)->each->not->toBeNull()
        ->and($order)->toBe(collect($order)->sort()->values()->all())
        ->and($order[7])->toBe(count($statements) - 1);
});

test('a normal sale\'s cancellation never reads or writes a prescription', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $medicine = saleMedicine($organization);
    stockBatch($medicine, $branch, 5, '2027-01-01');
    $this->post(route('pos.checkout'), salePayload($branch, [[$medicine, 1]]));
    $admin->load('role');

    $statements = statementsOf(fn () => app(SaleCancellationService::class)->cancel($admin, $branch, Sale::sole(), prescriptionSaleCancelInput()));

    expect(collect($statements)->filter(fn (string $sql): bool => preg_match('/(from|update|into) `prescription/', $sql) === 1)->all())->toBe([]);
});
