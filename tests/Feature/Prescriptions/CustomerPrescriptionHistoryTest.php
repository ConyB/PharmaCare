<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Prescription;

test('the Pharmacist sees the customer\'s prescriptions of the active branch, newest first, linked to the prescription', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $older = prescriptionFor($pharmacist, [1], ['customer_id' => $customer->id, 'prescription_date' => '2026-10-01', 'prescriber_name' => 'Dr. Older']);
    $newer = prescriptionFor($pharmacist, [1], ['customer_id' => $customer->id, 'prescription_date' => '2026-11-01', 'status' => 'Dispensed']);
    $elsewhere = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id, 'customer_id' => $customer->id]);
    prescriptionFor($pharmacist, [1]);

    $this->get(route('customers.show', $customer))
        ->assertSeeInOrder(['Prescription History', $newer->prescription_reference, '01 Nov 2026', 'Dispensed', $older->prescription_reference, '01 Oct 2026', 'Dr. Older', 'Pending'])
        ->assertSee('href="'.route('prescriptions.show', $newer).'"', false)
        ->assertDontSee($elsewhere->prescription_reference)
        ->assertDontSee('No prescription records are linked to this customer.');
});

test('the Administrator sees the customer\'s prescriptions of every branch of the organization', function () {
    [$admin, $organization] = signedInAdministrator();
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $here = prescriptionFor($admin, [1], ['customer_id' => $customer->id]);
    $elsewhere = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id, 'customer_id' => $customer->id]);

    $this->get(route('customers.show', $customer))
        ->assertSee($here->prescription_reference)
        ->assertSee($elsewhere->prescription_reference);
});

test('a customer without prescriptions keeps the frozen empty text, and the history is paged at 10', function () {
    [$pharmacist, $organization] = signedInAs('pharmacist');
    $none = Customer::factory()->create(['organization_id' => $organization->id]);
    $many = Customer::factory()->create(['organization_id' => $organization->id]);
    foreach (range(1, 11) as $n) {
        prescriptionFor($pharmacist, [], ['customer_id' => $many->id, 'prescription_reference' => sprintf('PRE-2026-%06d', $n), 'prescription_date' => now()->subDays($n)->toDateString()]);
    }

    $this->get(route('customers.show', $none))->assertSee('No prescription records are linked to this customer.');
    $this->get(route('customers.show', $many))->assertSee('PRE-2026-000010')->assertDontSee('PRE-2026-000011')->assertSee('Showing 1–10 of 11 prescriptions');
    $this->get(route('customers.show', ['customer' => $many, 'prescriptions_page' => 2]))->assertSee('PRE-2026-000011');
});

test('the Cashier gets no Prescription History at all', function () {
    [$cashier, $organization] = signedInAs('cashier');
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $prescription = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $cashier->branch_id, 'customer_id' => $customer->id]);

    $this->get(route('customers.show', $customer))
        ->assertDontSee('Prescription History')
        ->assertDontSee($prescription->prescription_reference);
});
