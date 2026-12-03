<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\PrescriptionItem;

test('the list shows only the active branch\'s prescriptions, newest date first, five per page with numbered pages', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    foreach (range(1, 6) as $day) {
        prescriptionFor($pharmacist, [1], ['prescription_reference' => 'PRE-2026-00000'.$day, 'prescription_date' => '2026-11-0'.$day]);
    }
    $otherBranch = Branch::factory()->create(['organization_id' => $organization->id]);
    Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $otherBranch->id, 'prescription_reference' => 'PRE-2026-000999']);

    $response = $this->get(route('prescriptions.index'));

    $response->assertSeeInOrder(['PRE-2026-000006', 'PRE-2026-000005', 'PRE-2026-000004', 'PRE-2026-000003', 'PRE-2026-000002'])
        ->assertDontSee('PRE-2026-000001')
        ->assertDontSee('PRE-2026-000999')
        ->assertSee('Showing 1–5 of 6 prescriptions');
    $this->get(route('prescriptions.index', ['page' => 2]))->assertSee('PRE-2026-000001')->assertSee('Showing 6–6 of 6 prescriptions');
});

test('a row shows the customer (or Walk-in / unlinked), prescriber, date, item count and the frozen badge', function () {
    [$pharmacist, $organization] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Amina Test']);
    prescriptionFor($pharmacist, [1, 2, 3], ['customer_id' => $customer->id, 'prescriber_name' => 'Dr. Okello', 'prescription_date' => '2026-11-20', 'status' => 'Processing']);
    prescriptionFor($pharmacist, [1]);

    $this->get(route('prescriptions.index'))
        ->assertSee('Amina Test')
        ->assertSee('Walk-in / unlinked')
        ->assertSee('Dr. Okello')
        ->assertSee('20 Nov 2026')
        ->assertSee('<td class="numeric">3</td>', false)
        ->assertSee('<span class="badge-status info"><i data-lucide="loader-circle" aria-hidden="true"></i>Processing</span>', false);
});

test('the row actions follow the status: Edit and Cancel while open, Process while Pending, View always', function (string $status, bool $edit, bool $process, bool $cancel) {
    [$pharmacist] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [1], ['status' => $status]);

    $html = $this->get(route('prescriptions.index'))->getContent();

    expect($html)->toContain('href="'.route('prescriptions.show', $prescription).'"')
        ->and(str_contains($html, 'href="'.route('prescriptions.edit', $prescription).'"'))->toBe($edit)
        ->and(str_contains($html, 'action="'.route('prescriptions.process', $prescription).'"'))->toBe($process)
        ->and(str_contains($html, 'action="'.route('prescriptions.cancel', $prescription).'"'))->toBe($cancel);
})->with([
    'Pending' => ['Pending', true, true, true],
    'Processing' => ['Processing', true, false, true],
    'Dispensed' => ['Dispensed', false, false, false],
    'Cancelled' => ['Cancelled', false, false, false],
]);

test('search finds the reference, customer, prescriber, a prescribed medicine and walk-in / unlinked', function (string $term, array $found) {
    [$pharmacist, $organization] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Zawadi Search']);
    $linked = prescriptionFor($pharmacist, [], ['prescription_reference' => 'PRE-2026-000101', 'customer_id' => $customer->id, 'prescriber_name' => 'Dr. Alpha']);
    $unlinked = prescriptionFor($pharmacist, [], ['prescription_reference' => 'PRE-2026-000102', 'prescriber_name' => 'Dr. Beta']);
    PrescriptionItem::factory()->create(['prescription_id' => $unlinked->id, 'medicine_id' => Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Rarecillin'])->id]);
    $references = ['linked' => $linked->prescription_reference, 'unlinked' => $unlinked->prescription_reference];

    $response = $this->get(route('prescriptions.index', ['search' => $term]));

    foreach ($references as $key => $reference) {
        in_array($key, $found, true) ? $response->assertSee($reference) : $response->assertDontSee($reference);
    }
})->with([
    'reference' => ['000101', ['linked']],
    'customer' => ['zawadi', ['linked']],
    'prescriber' => ['Beta', ['unlinked']],
    'medicine' => ['rarecil', ['unlinked']],
    'walk-in / unlinked' => ['unlinked', ['unlinked']],
    'a LIKE wildcard is literal' => ['%', []],
]);

test('the Status and From / To filters narrow the list; From after To shows the message and no rows', function () {
    [$pharmacist] = signedInAs('pharmacist');
    prescriptionFor($pharmacist, [1], ['prescription_reference' => 'PRE-2026-000201', 'prescription_date' => '2026-10-01']);
    prescriptionFor($pharmacist, [1], ['prescription_reference' => 'PRE-2026-000202', 'prescription_date' => '2026-11-15', 'status' => 'Cancelled']);

    $this->get(route('prescriptions.index', ['status' => 'Cancelled']))->assertSee('PRE-2026-000202')->assertDontSee('PRE-2026-000201');
    $this->get(route('prescriptions.index', ['from' => '2026-11-01', 'to' => '2026-11-30']))->assertSee('PRE-2026-000202')->assertDontSee('PRE-2026-000201');
    $this->get(route('prescriptions.index', ['from' => '2026-12-01', 'to' => '2026-11-01']))
        ->assertSee('From Date must not be later than To Date.')
        ->assertSee('No prescriptions match the current filters.')
        ->assertDontSee('PRE-2026-000201');
    // A value that is not a status or a date is no filter, never an error.
    $this->get(route('prescriptions.index', ['status' => 'Refunded', 'from' => '2026-02-30', 'search' => ['x']]))->assertSee('PRE-2026-000201')->assertSee('PRE-2026-000202');
});

test('the frozen empty states: none recorded yet, or none matching the filters', function () {
    [$pharmacist] = signedInAs('pharmacist');

    $this->get(route('prescriptions.index'))
        ->assertSee('No prescriptions have been recorded yet.')
        ->assertSee('Record prescriptions with one or more medicine items.')
        ->assertSee('href="'.route('prescriptions.create').'"', false);

    prescriptionFor($pharmacist);

    $this->get(route('prescriptions.index', ['search' => 'nothing-like-this']))
        ->assertSee('No prescriptions match the current filters.')
        ->assertSee('Try another search or reset the filters.')
        ->assertSee('Reset Filters');
});

test('a page past the end goes to the last page', function () {
    [$pharmacist] = signedInAs('pharmacist');
    prescriptionFor($pharmacist);

    $this->get(route('prescriptions.index', ['page' => 9]))->assertRedirect(route('prescriptions.index', ['page' => 1]));
});

test('details show the frozen information, the items with dosage and the active branch\'s saleable stock', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Brenda Patient', 'phone' => '0700 111222']);
    $prescription = prescriptionFor($pharmacist, [], ['customer_id' => $customer->id, 'prescriber_name' => 'Dr. Kato', 'notes' => 'Allergic to penicillin.']);
    $stocked = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Stockedol', 'strength' => '250 mg', 'dosage_form' => 'Capsule']);
    $inactive = Medicine::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Retiredine']);
    PrescriptionItem::factory()->create(['prescription_id' => $prescription->id, 'medicine_id' => $stocked->id, 'quantity' => 4, 'dosage_instructions' => 'One capsule at night', 'duration' => '7 days', 'notes' => 'After meals']);
    PrescriptionItem::factory()->create(['prescription_id' => $prescription->id, 'medicine_id' => $inactive->id, 'quantity' => 1]);
    stockBatch($stocked, $branch, 6, now()->addYear()->toDateString());
    stockBatch($stocked, Branch::factory()->create(['organization_id' => $organization->id]), 50, now()->addYear()->toDateString());

    $this->get(route('prescriptions.show', $prescription))
        ->assertSee($prescription->prescription_reference)
        ->assertSee('Branch: '.$branch->name)
        ->assertSee('Dr. Kato')
        ->assertSee('Allergic to penicillin.')
        ->assertSee($pharmacist->name)
        ->assertSee('0700 111222')
        ->assertSee('250 mg · Capsule')
        ->assertSeeInOrder(['Stockedol', '4', 'One capsule at night', '7 days', 'After meals', '6', 'Available'])
        ->assertSeeInOrder(['Retiredine', 'Inactive medicine — cannot dispense.', 'Unavailable'])
        ->assertSee('2 items')
        ->assertSee('Edit Prescription')
        ->assertSee('Cancel Prescription');
});

test('a dispensed or cancelled prescription has no Edit or Cancel on its details', function (string $status) {
    [$pharmacist] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [1], ['status' => $status]);

    $this->get(route('prescriptions.show', $prescription))
        ->assertDontSee('href="'.route('prescriptions.edit', $prescription).'"', false)
        ->assertDontSee('action="'.route('prescriptions.cancel', $prescription).'"', false);
})->with(['Dispensed', 'Cancelled']);

test('typed values are escaped on the list and the details page', function () {
    [$pharmacist] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [1], ['prescriber_name' => '<script>alert(1)</script>', 'notes' => '<b>bold</b>']);

    $this->get(route('prescriptions.index'))->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
    $this->get(route('prescriptions.show', $prescription))->assertSee('&lt;b&gt;bold&lt;/b&gt;', false)->assertDontSee('<b>bold</b>', false);
});
