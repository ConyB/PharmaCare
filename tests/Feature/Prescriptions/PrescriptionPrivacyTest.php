<?php

use App\Models\Customer;
use App\Models\Prescription;
use App\Models\Receipt;
use App\Models\Sale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** A dispensed prescription with notes, dosage, duration and item notes that must never leave the prescription pages. */
function privatePrescription(Prescription $prescription): Prescription
{
    DB::table('prescriptions')->where('id', $prescription->id)->update(['notes' => 'Private header note']);
    DB::table('prescription_items')->where('prescription_id', $prescription->id)->update([
        'dosage_instructions' => 'Private dosage', 'duration' => 'Private duration', 'notes' => 'Private item note',
    ]);

    return $prescription->fresh('items');
}

test('Sale Details of a dispensed sale shows only the PRE number, as a link, and nothing else of the prescription', function (string $role) {
    [$user, , $branch] = signedInAs($role);
    $prescription = privatePrescription(prescriptionFor($user, [1]));
    stockBatch($prescription->items->sole()->medicine, $branch, 5, '2027-01-01');
    $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription));

    $this->get(route('sales.show', Sale::sole()))
        ->assertOk()
        ->assertSee('<a href="'.route('prescriptions.show', $prescription).'">'.$prescription->prescription_reference.'</a>', false)
        ->assertDontSee('Private header note')
        ->assertDontSee('Private dosage')
        ->assertDontSee('Private duration')
        ->assertDontSee('Private item note')
        ->assertDontSee($prescription->prescriber_name);
})->with(['admin', 'pharmacist']);

test('the receipt and its print page of a dispensed sale show nothing of the prescription', function () {
    [$pharmacist, , $branch] = signedInAs('pharmacist');
    $prescription = privatePrescription(prescriptionFor($pharmacist, [1]));
    stockBatch($prescription->items->sole()->medicine, $branch, 5, '2027-01-01');
    $this->post(route('prescriptions.dispense.store', $prescription), dispensePayload($prescription));
    $receipt = Receipt::sole();

    foreach ([route('receipts.show', $receipt), route('receipts.print', $receipt)] as $url) {
        $this->get($url)->assertOk()
            ->assertDontSee($prescription->prescription_reference)
            ->assertDontSee('Private')
            ->assertDontSee($prescription->prescriber_name);
    }
});

test('a Cashier who can open a sale linked to a prescription sees the PRE number as plain text only', function () {
    // Only dispensing links a sale to a prescription, and the Cashier never dispenses; this hand-made row only proves
    // what Sale Details would show the Cashier.
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $prescription = privatePrescription(prescriptionFor(userWithRole('pharmacist', $organization, $branch), [1]));
    $sale = Sale::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $cashier->id, 'prescription_id' => $prescription->id]);

    $this->get(route('sales.show', $sale))
        ->assertOk()
        ->assertSee($prescription->prescription_reference)
        ->assertDontSee('href="'.route('prescriptions.show', $prescription).'"', false)
        ->assertDontSee('Private');
});

test('the Cashier has no Prescriptions link, no dispensing button and no Prescription History anywhere', function () {
    [$cashier, $organization] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);

    foreach ([route('dashboard'), route('pos.index'), route('customers.show', $customer)] as $url) {
        $this->get($url)->assertOk()
            ->assertDontSee('href="'.route('prescriptions.index').'"', false)
            ->assertDontSee('Dispense')
            ->assertDontSee('Prescription History');
    }
});
