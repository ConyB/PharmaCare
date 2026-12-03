<?php

use App\Enums\PrescriptionStatus;
use App\Exceptions\PrescriptionRuleViolation;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\PrescriptionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

test('Process makes a Pending prescription Processing, back on the page it was clicked on, and touches no stock', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $prescription = prescriptionFor($user, [2]);
    $batch = stockBatch($prescription->items->sole()->medicine, $branch, 9, now()->addYear()->toDateString());

    $this->from(route('prescriptions.index', ['status' => 'Pending']))->patch(route('prescriptions.process', $prescription))
        ->assertRedirect(route('prescriptions.index', ['status' => 'Pending']))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Prescription marked as processing.']);

    expect($prescription->fresh()->status)->toBe(PrescriptionStatus::Processing)
        ->and($batch->fresh()->quantity_remaining)->toBe(9)
        ->and(StockMovement::count())->toBe(0);
})->with(['admin', 'pharmacist']);

test('Process of a prescription that is no longer Pending is a warning toast and changes nothing', function (string $status) {
    [$pharmacist] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2], ['status' => $status]);

    $this->from(route('prescriptions.show', $prescription))->patch(route('prescriptions.process', $prescription))
        ->assertRedirect(route('prescriptions.show', $prescription))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'This prescription is no longer pending.']);

    expect($prescription->fresh()->status)->toBe(PrescriptionStatus::from($status));
})->with(['Processing', 'Dispensed', 'Cancelled']);

test('Cancel makes a Pending or Processing prescription Cancelled for good, and touches no stock', function (string $status) {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2], ['status' => $status]);
    $batch = stockBatch($prescription->items->sole()->medicine, $branch, 9, now()->addYear()->toDateString());

    $this->from(route('prescriptions.show', $prescription))->patch(route('prescriptions.cancel', $prescription))
        ->assertRedirect(route('prescriptions.show', $prescription))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Prescription cancelled.']);

    expect($prescription->fresh()->status)->toBe(PrescriptionStatus::Cancelled)
        ->and($batch->fresh()->quantity_remaining)->toBe(9)
        ->and(StockMovement::count())->toBe(0);
})->with(['Pending', 'Processing']);

test('a second Cancel, or a Cancel of a dispensed prescription, is a warning toast and changes nothing', function (string $status) {
    [$pharmacist] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2], ['status' => $status]);

    $this->from(route('prescriptions.show', $prescription))->patch(route('prescriptions.cancel', $prescription))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'This prescription is no longer eligible for cancellation.']);

    expect($prescription->fresh()->status)->toBe(PrescriptionStatus::from($status));
})->with(['Cancelled', 'Dispensed']);

test('the confirmations use the frozen texts', function () {
    [$pharmacist] = signedInAs('pharmacist');
    prescriptionFor($pharmacist, [2]);

    $this->get(route('prescriptions.index'))
        ->assertSee('data-confirm-title="Start processing prescription?"', false)
        ->assertSee('data-confirm-message="This updates the prescription workflow status only. No stock or sales records will change."', false)
        ->assertSee('data-confirm-label="Start Processing"', false)
        ->assertSee('data-confirm-title="Cancel prescription?"', false)
        ->assertSee('data-confirm-message="This cancels the prescription before dispensing. No stock or sales records will change."', false)
        ->assertSee('data-confirm-label="Cancel Prescription"', false);
});

test('a status change in a branch that is no longer active is refused with the frozen branch message', function () {
    [$admin, $organization] = signedInAdministrator();
    $closed = Branch::factory()->create(['organization_id' => $organization->id, 'status' => 'Inactive']);
    $prescription = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $closed->id]);

    expect(fn () => app(PrescriptionService::class)->process($admin, $closed, $prescription))
        ->toThrow(PrescriptionRuleViolation::class, 'Select an active authorized branch before saving this prescription.')
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Pending);
});

test('a Pharmacist moved to another branch since the page was opened may no longer act on this branch\'s prescription', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2]);
    DB::table('users')->where('id', $pharmacist->id)->update(['branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id]);

    expect(fn () => app(PrescriptionService::class)->process($pharmacist, $branch, $prescription))->toThrow(AuthorizationException::class)
        ->and($prescription->fresh()->status)->toBe(PrescriptionStatus::Pending);
});
test('recording, editing, processing and cancelling never write a stock movement or a sale', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    $this->post(route('prescriptions.store'), prescriptionPayload($branch, [[$medicine, 2]]));
    $prescription = Prescription::sole();
    $this->patch(route('prescriptions.process', $prescription));
    $this->patch(route('prescriptions.cancel', $prescription));

    expect($prescription->fresh()->status)->toBe(PrescriptionStatus::Cancelled)
        ->and(StockMovement::count())->toBe(0)
        ->and(Sale::count())->toBe(0);
});
