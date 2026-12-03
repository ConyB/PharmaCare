<?php

use App\Enums\PrescriptionStatus;
use App\Exceptions\PrescriptionRuleViolation;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\StockMovement;
use App\Services\PrescriptionService;
use App\Support\PrescriptionFieldRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** The Edit form body for a prescription as it is now (the fingerprint the Edit page would carry). */
function prescriptionEditPayload(Prescription $prescription, array $lines, array $overrides = []): array
{
    $prescription = $prescription->fresh('items');
    $payload = prescriptionPayload($prescription->branch, $lines, [
        'form_fingerprint' => PrescriptionFieldRules::fingerprint($prescription->customer_id, $prescription->items),
        'prescriber_name' => $prescription->prescriber_name,
        'prescription_date' => $prescription->prescription_date->toDateString(),
        ...$overrides,
    ]);
    unset($payload['form_token'], $payload['form_branch_id']);

    return $payload;
}

test('Add records a Pending prescription with its items in the active branch, and touches no stock', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    $customer = Customer::factory()->create(['organization_id' => $organization->id]);
    $first = Medicine::factory()->create(['organization_id' => $organization->id]);
    $second = Medicine::factory()->create(['organization_id' => $organization->id]);
    $batch = stockBatch($first, $branch, 10, now()->addYear()->toDateString());

    $response = $this->post(route('prescriptions.store'), prescriptionPayload($branch, [[$first, 3], [$second, 1]], [
        'customer_id' => (string) $customer->id,
        'notes' => "  Line one\n  line two ",
        'items' => [
            ['medicine_id' => (string) $first->id, 'quantity' => '3', 'dosage_instructions' => ' one   tablet ', 'duration' => '5 days', 'notes' => ''],
            ['medicine_id' => (string) $second->id, 'quantity' => '1', 'dosage_instructions' => '', 'duration' => '', 'notes' => 'With water'],
        ],
    ]));

    $prescription = Prescription::sole();
    $response->assertRedirect(route('prescriptions.show', $prescription))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Prescription recorded successfully.']);
    expect($prescription->organization_id)->toBe($organization->id)
        ->and($prescription->branch_id)->toBe($branch->id)
        ->and($prescription->created_by)->toBe($user->id)
        ->and($prescription->customer_id)->toBe($customer->id)
        ->and($prescription->status)->toBe(PrescriptionStatus::Pending)
        ->and($prescription->prescription_reference)->toBe('PRE-'.now()->format('Y').'-000001')
        ->and($prescription->notes)->toBe("Line one\n  line two");
    $this->assertDatabaseHas('prescription_items', ['prescription_id' => $prescription->id, 'medicine_id' => $first->id, 'quantity' => 3, 'dosage_instructions' => 'one tablet', 'duration' => '5 days', 'notes' => null]);
    $this->assertDatabaseHas('prescription_items', ['prescription_id' => $prescription->id, 'medicine_id' => $second->id, 'quantity' => 1, 'dosage_instructions' => null, 'duration' => null, 'notes' => 'With water']);
    expect($batch->fresh()->quantity_remaining)->toBe(10)
        ->and(StockMovement::count())->toBe(0);
})->with(['admin', 'pharmacist']);

test('ownership, reference and status are never read from the request', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $otherOrganization = Organization::factory()->create();
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    $this->post(route('prescriptions.store'), prescriptionPayload($branch, [[$medicine, 1]], [
        'organization_id' => (string) $otherOrganization->id,
        'branch_id' => (string) Branch::factory()->create(['organization_id' => $organization->id])->id,
        'created_by' => '1',
        'status' => 'Dispensed',
        'prescription_reference' => 'PRE-2026-999999',
    ]))->assertRedirect();

    expect(Prescription::sole())
        ->organization_id->toBe($organization->id)
        ->branch_id->toBe($branch->id)
        ->created_by->toBe($pharmacist->id)
        ->status->toBe(PrescriptionStatus::Pending)
        ->prescription_reference->not->toBe('PRE-2026-999999');
});

test('the Add form lists Active customers and medicines only, and shows the working branch', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Active Person']);
    Customer::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Former Person']);
    Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Usefulin']);
    Medicine::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Oldocillin']);

    $this->get(route('prescriptions.create'))
        ->assertSee('Active Person')
        ->assertDontSee('Former Person')
        ->assertSee('Usefulin')
        ->assertDontSee('Oldocillin')
        ->assertSee('Branch: '.$branch->name)
        ->assertSee('No linked customer')
        ->assertSee('name="form_complete" value="1"', false);
});

test('an empty form shows the frozen required messages and saves nothing', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');

    $this->from(route('prescriptions.create'))->post(route('prescriptions.store'), [
        'form_token' => Str::random(40), 'form_branch_id' => (string) $branch->id, 'form_complete' => '1',
    ])->assertSessionHasErrors([
        'prescriber_name' => 'Prescriber name is required.',
        'prescription_date' => 'Prescription date is required.',
        'items' => 'Add at least one prescription item.',
    ]);

    expect(Prescription::count())->toBe(0);
});

test('each header field rule gives its own message', function (string $field, mixed $value, string $message) {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $value = $value instanceof Closure ? $value($organization) : $value;

    $this->post(route('prescriptions.store'), prescriptionPayload($branch, [[$medicine, 1]], [$field => $value]))
        ->assertSessionHasErrors([$field => $message]);

    expect(Prescription::count())->toBe(0);
})->with([
    'a future date' => ['prescription_date', fn () => now()->addDay()->toDateString(), 'Prescription date cannot be in the future.'],
    'a date before 2000' => ['prescription_date', '1999-12-31', 'Prescription date cannot be before 1 January 2000.'],
    'a date that does not exist' => ['prescription_date', '2026-02-30', 'Enter a valid prescription date.'],
    'a date that is not text' => ['prescription_date', ['2026-01-01'], 'Enter a valid prescription date.'],
    'a long prescriber name' => ['prescriber_name', str_repeat('a', 151), 'Prescriber name must not exceed 150 characters.'],
    'long notes' => ['notes', str_repeat('a', 1001), 'Notes must not exceed 1000 characters.'],
    'an inactive customer' => ['customer_id', fn (Organization $organization) => (string) Customer::factory()->inactive()->create(['organization_id' => $organization->id])->id, 'Choose a valid customer.'],
    'another organization\'s customer' => ['customer_id', fn () => (string) Customer::factory()->create()->id, 'Choose a valid customer.'],
    'a customer id that is not a number' => ['customer_id', 'abc', 'Choose a valid customer.'],
]);

test('a prescription dated today in Kampala is accepted even when it is still yesterday in UTC', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $this->travelTo(Carbon::parse('2026-12-03 01:30:00', 'Africa/Kampala'));

    $this->post(route('prescriptions.store'), prescriptionPayload($branch, [[$medicine, 1]], ['prescription_date' => '2026-12-03']))->assertSessionHasNoErrors();

    expect(Prescription::sole()->prescription_date->toDateString())->toBe('2026-12-03');
});

test('each item rule marks its cell, with the summary line under the items', function (Closure $row, string $cell, string $message) {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $good = Medicine::factory()->create(['organization_id' => $organization->id]);
    $payload = prescriptionPayload($branch, [[$good, 1]]);
    $payload['items'][] = $row($organization, $good);

    $this->post(route('prescriptions.store'), $payload)->assertSessionHasErrors([
        'items' => PrescriptionFieldRules::ITEMS_MESSAGE,
        'items.1.'.$cell => $message,
    ]);

    expect(Prescription::count())->toBe(0);
})->with([
    'no medicine chosen' => [fn () => ['medicine_id' => '', 'quantity' => '1'], 'medicine_id', 'Choose a valid medicine.'],
    'the same medicine twice' => [fn ($organization, Medicine $good) => ['medicine_id' => (string) $good->id, 'quantity' => '1'], 'medicine_id', 'A medicine can appear only once in a prescription.'],
    'an inactive medicine' => [fn ($organization) => ['medicine_id' => (string) Medicine::factory()->inactive()->create(['organization_id' => $organization->id])->id, 'quantity' => '1'], 'medicine_id', 'Choose a valid medicine.'],
    'another organization\'s medicine' => [fn () => ['medicine_id' => (string) Medicine::factory()->create()->id, 'quantity' => '1'], 'medicine_id', 'Choose a valid medicine.'],
    'a quantity of 0' => [fn ($organization) => ['medicine_id' => (string) Medicine::factory()->create(['organization_id' => $organization->id])->id, 'quantity' => '0'], 'quantity', 'Enter a whole quantity of at least 1.'],
    'a decimal quantity' => [fn ($organization) => ['medicine_id' => (string) Medicine::factory()->create(['organization_id' => $organization->id])->id, 'quantity' => '1.5'], 'quantity', 'Enter a whole quantity of at least 1.'],
    'a quantity above 10,000' => [fn ($organization) => ['medicine_id' => (string) Medicine::factory()->create(['organization_id' => $organization->id])->id, 'quantity' => '10001'], 'quantity', 'Quantity is too large. A prescription item can have at most 10,000 units.'],
    'long dosage instructions' => [fn ($organization) => ['medicine_id' => (string) Medicine::factory()->create(['organization_id' => $organization->id])->id, 'quantity' => '1', 'dosage_instructions' => str_repeat('d', 256)], 'dosage_instructions', 'Dosage instructions must not exceed 255 characters.'],
    'a long duration' => [fn ($organization) => ['medicine_id' => (string) Medicine::factory()->create(['organization_id' => $organization->id])->id, 'quantity' => '1', 'duration' => str_repeat('d', 101)], 'duration', 'Duration must not exceed 100 characters.'],
    'long item notes' => [fn ($organization) => ['medicine_id' => (string) Medicine::factory()->create(['organization_id' => $organization->id])->id, 'quantity' => '1', 'notes' => str_repeat('n', 1001)], 'notes', 'Notes must not exceed 1000 characters.'],
    'a row that is not a row' => [fn () => 'x', 'medicine_id', 'Choose a valid medicine.'],
]);

test('more than 50 items and a cut-off form are refused whole', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $tooMany = prescriptionPayload($branch, [[$medicine, 1]]);
    $tooMany['items'] = array_fill(0, 51, ['medicine_id' => (string) $medicine->id, 'quantity' => '1']);
    $cutOff = prescriptionPayload($branch, [[$medicine, 1]]);
    unset($cutOff['form_complete']);

    $this->post(route('prescriptions.store'), $tooMany)->assertSessionHasErrors(['items' => 'A prescription can have at most 50 items.']);
    $this->post(route('prescriptions.store'), $cutOff)->assertSessionHasErrors(['items' => PrescriptionFieldRules::CUT_OFF_MESSAGE]);

    expect(Prescription::count())->toBe(0);
});

test('a double submit of one Add form records one prescription and leads the second request to it', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $payload = prescriptionPayload($branch, [[Medicine::factory()->create(['organization_id' => $organization->id]), 1]]);

    $this->post(route('prescriptions.store'), $payload)->assertRedirect();
    $prescription = Prescription::sole();

    $this->post(route('prescriptions.store'), $payload)
        ->assertRedirect(route('prescriptions.show', $prescription))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This prescription was already saved.']);
    expect(Prescription::count())->toBe(1);
});

test('a form opened in another branch is refused, and a missing token is refused', function () {
    [$admin, $organization, $branch] = signedInAdministrator();
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    $this->post(route('prescriptions.store'), prescriptionPayload($branch, [[$medicine, 1]], ['form_branch_id' => (string) $other->id]))
        ->assertSessionHasErrors(['form' => 'The working branch changed after you opened this form. It is now '.$branch->name.'. Check the branch, then save again.']);
    $this->post(route('prescriptions.store'), prescriptionPayload($branch, [[$medicine, 1]], ['form_token' => 'short']))
        ->assertSessionHasErrors(['form_token' => PrescriptionFieldRules::TOKEN_MESSAGE]);

    expect(Prescription::count())->toBe(0);
});

test('bytes that are not UTF-8 are replaced, never a server error', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');

    $this->post(route('prescriptions.store'), prescriptionPayload($branch, [[Medicine::factory()->create(['organization_id' => $organization->id]), 1]], ['prescriber_name' => "Dr. \xC3\x28 Broken"]))
        ->assertRedirect();

    expect(Prescription::sole()->prescriber_name)->toBe('Dr. ?( Broken');
});

test('Edit replaces the header and every item, and touches no stock', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [2, 5], ['status' => 'Processing']);
    $oldIds = $prescription->items->pluck('id')->all();
    $kept = $prescription->items->first()->medicine;
    $added = Medicine::factory()->create(['organization_id' => $organization->id]);

    $this->put(route('prescriptions.update', $prescription), prescriptionEditPayload($prescription, [[$kept, 7], [$added, 1]], ['prescriber_name' => 'Dr. Updated']))
        ->assertRedirect(route('prescriptions.show', $prescription))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Prescription updated successfully.']);

    $fresh = $prescription->fresh('items');
    expect($fresh->prescriber_name)->toBe('Dr. Updated')
        ->and($fresh->status)->toBe(PrescriptionStatus::Processing)
        ->and($fresh->items->map(fn (PrescriptionItem $item): array => [$item->medicine_id, $item->quantity])->all())->toBe([[$kept->id, 7], [$added->id, 1]])
        ->and(array_intersect($oldIds, $fresh->items->pluck('id')->all()))->toBe([])
        ->and(StockMovement::count())->toBe(0);
});

test('Edit keeps the current inactive customer and medicine, and shows them as such', function () {
    [$pharmacist, $organization] = signedInAs('pharmacist');
    $customer = Customer::factory()->create(['organization_id' => $organization->id, 'name' => 'Gone Customer']);
    $prescription = prescriptionFor($pharmacist, [3], ['customer_id' => $customer->id]);
    $medicine = $prescription->items->first()->medicine;
    $customer->forceFill(['status' => 'Inactive'])->save();
    $medicine->forceFill(['status' => 'Inactive', 'name' => 'Paused Medicine', 'strength' => '5 mg'])->save();

    $this->get(route('prescriptions.edit', $prescription))
        ->assertSee('Gone Customer (Inactive — current link)')
        ->assertSee('Paused Medicine · 5 mg (Inactive)');

    $this->put(route('prescriptions.update', $prescription), prescriptionEditPayload($prescription, [[$medicine, 4]], ['customer_id' => (string) $customer->id]))
        ->assertSessionHasNoErrors();

    expect($prescription->fresh()->customer_id)->toBe($customer->id)
        ->and($prescription->fresh('items')->items->sole()->quantity)->toBe(4);
});

test('Edit refuses a newly chosen inactive customer or medicine', function () {
    [$pharmacist, $organization] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [3]);
    $inactiveCustomer = Customer::factory()->inactive()->create(['organization_id' => $organization->id]);
    $inactiveMedicine = Medicine::factory()->inactive()->create(['organization_id' => $organization->id]);

    $this->put(route('prescriptions.update', $prescription), prescriptionEditPayload($prescription, [[$inactiveMedicine, 1]], ['customer_id' => (string) $inactiveCustomer->id]))
        ->assertSessionHasErrors(['customer_id' => 'Choose a valid customer.', 'items.0.medicine_id' => 'Choose a valid medicine.']);

    expect($prescription->fresh('items')->items->sole()->medicine_id)->toBe($prescription->items->sole()->medicine_id);
});

test('two edits from the same opened form: the second is refused as stale and the first stays', function () {
    [$pharmacist] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [3]);
    $medicine = $prescription->items->sole()->medicine;
    // Both requests carry the fingerprint the Edit page showed when it was opened (within the same second).
    $opened = prescriptionEditPayload($prescription, [[$medicine, 8]]);

    $this->put(route('prescriptions.update', $prescription), $opened)->assertSessionHasNoErrors();
    $this->put(route('prescriptions.update', $prescription), [...$opened, 'items' => [['medicine_id' => (string) $medicine->id, 'quantity' => '9']]])
        ->assertSessionHasErrors(['form' => 'This prescription was changed by someone else after you opened it. Reload to see the latest version.']);

    expect($prescription->fresh('items')->items->sole()->quantity)->toBe(8);
});

test('a fingerprint that is missing or malformed is refused', function () {
    [$pharmacist] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [3]);

    $this->put(route('prescriptions.update', $prescription), prescriptionEditPayload($prescription, [[$prescription->items->sole()->medicine, 1]], ['form_fingerprint' => 'abc']))
        ->assertSessionHasErrors(['form_fingerprint' => PrescriptionFieldRules::TOKEN_MESSAGE]);
});

test('a dispensed or cancelled prescription cannot be edited: the frozen page, and an error toast on save', function (string $status) {
    [$pharmacist] = signedInAs('pharmacist');
    $prescription = prescriptionFor($pharmacist, [3], ['status' => $status]);

    $this->get(route('prescriptions.edit', $prescription))
        ->assertSee('Prescription cannot be edited.')
        ->assertSee('Dispensed and cancelled prescriptions are retained as historical records.')
        ->assertDontSee('id="prescriptionForm"', false);
    $this->put(route('prescriptions.update', $prescription), prescriptionEditPayload($prescription, [[$prescription->items->sole()->medicine, 1]]))
        ->assertRedirect(route('prescriptions.show', $prescription))
        ->assertSessionHas('toast', ['type' => 'error', 'message' => 'This prescription is no longer eligible for editing.']);

    expect($prescription->fresh('items')->items->sole()->quantity)->toBe(3);
})->with(['Dispensed', 'Cancelled']);

test('a duplicate medicine that slips past validation is the frozen message, never a server error', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);
    $line = ['medicine_id' => $medicine->id, 'quantity' => 1, 'dosage_instructions' => null, 'duration' => null, 'notes' => null];
    $header = ['customer_id' => null, 'prescriber_name' => 'Dr. X', 'prescription_date' => now()->toDateString(), 'notes' => null];

    expect(fn () => app(PrescriptionService::class)->create($pharmacist, $branch, $header, [$line, $line]))
        ->toThrow(PrescriptionRuleViolation::class, 'A medicine can appear only once in a prescription.')
        ->and(Prescription::count())->toBe(0);
});
