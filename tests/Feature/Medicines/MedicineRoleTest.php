<?php

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;

/** @return list<array{string, string}> every write route of the medicines as [method, url] for an existing medicine */
function medicineWriteRoutes(Medicine $medicine): array
{
    return [
        ['get', route('medicines.create')],
        ['post', route('medicines.store')],
        ['get', route('medicines.edit', $medicine)],
        ['put', route('medicines.update', $medicine)],
        ['patch', route('medicines.activate', $medicine)],
        ['patch', route('medicines.deactivate', $medicine)],
    ];
}

function rolePayload(MedicineCategory $category, array $overrides = []): array
{
    return ['name' => 'Role Test', 'generic_name' => '', 'medicine_category_id' => $category->id, 'dosage_form' => 'Tablet', 'strength' => '5 mg', 'unit' => 'Tablet',
        'selling_price' => '100', 'reorder_level' => '1', 'description' => '', ...$overrides];
}

test('guests are sent to the sign-in page on every medicine write route', function () {
    $medicine = Medicine::factory()->create();

    foreach (medicineWriteRoutes($medicine) as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }
});

test('a cashier gets 403 on every write route, whether or not the record exists', function () {
    [, $organization] = signedInAs('cashier');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    foreach (medicineWriteRoutes($medicine) as [$method, $url]) {
        $this->{$method}($url, rolePayload($medicine->category))->assertForbidden();
    }
    $this->get('/medicines/999999/edit')->assertForbidden();
    $this->put('/medicines/999999', [])->assertForbidden();
    $this->patch('/medicines/999999/deactivate')->assertForbidden();
    $this->patch('/medicines/999999/activate')->assertForbidden();
    expect(Medicine::count())->toBe(1)->and($medicine->fresh()->status)->toBe(RecordStatus::Active);
});

test('a pharmacist may add and edit but gets 403 on activate and deactivate, whether or not the record exists', function () {
    [, $organization] = signedInAs('pharmacist');
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'medicine_category_id' => $category->id]);

    $this->get(route('medicines.create'))->assertOk();
    $this->get(route('medicines.edit', $medicine))->assertOk();
    $this->patch(route('medicines.deactivate', $medicine))->assertForbidden();
    $this->patch(route('medicines.activate', $medicine))->assertForbidden();
    $this->patch('/medicines/999999/deactivate')->assertForbidden();
    expect($medicine->fresh()->status)->toBe(RecordStatus::Active);
});

test('another organizations medicine is a 404 on every write route for the roles that may use them', function (string $role) {
    signedInAs($role);
    $foreign = Medicine::factory()->create();

    $this->get(route('medicines.edit', $foreign))->assertNotFound();
    $this->put(route('medicines.update', $foreign), [])->assertNotFound();
    if ($role === 'admin') {
        $this->patch(route('medicines.deactivate', $foreign))->assertNotFound();
        $this->patch(route('medicines.activate', $foreign))->assertNotFound();
    }
    expect($foreign->fresh()->status)->toBe(RecordStatus::Active);
})->with(['admin', 'pharmacist']);

test('a pharmacists new medicine is always active, whatever the request says', function () {
    [, $organization] = signedInAs('pharmacist');
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id]);

    $this->post(route('medicines.store'), rolePayload($category, ['status' => 'Inactive']))->assertSessionHasNoErrors();

    expect(Medicine::sole()->status)->toBe(RecordStatus::Active);
});

test('a pharmacists edit never changes the status, whatever the request says', function (string $status) {
    [, $organization] = signedInAs('pharmacist');
    $category = MedicineCategory::factory()->create(['organization_id' => $organization->id]);
    $active = Medicine::factory()->create(['organization_id' => $organization->id, 'medicine_category_id' => $category->id]);
    $inactive = Medicine::factory()->inactive()->create(['organization_id' => $organization->id, 'medicine_category_id' => $category->id]);

    $this->put(route('medicines.update', $active), rolePayload($category, ['name' => 'Edited A', 'status' => $status]))->assertSessionHasNoErrors();
    $this->put(route('medicines.update', $inactive), rolePayload($category, ['name' => 'Edited B', 'status' => $status]))->assertSessionHasNoErrors();

    expect($active->fresh()->name)->toBe('Edited A')->and($active->fresh()->status)->toBe(RecordStatus::Active)
        ->and($inactive->fresh()->name)->toBe('Edited B')->and($inactive->fresh()->status)->toBe(RecordStatus::Inactive);
})->with(['Active', 'Inactive', 'Banana']);

test('a pharmacists form shows the status read-only with the administrator note and no status field', function () {
    [, $organization] = signedInAs('pharmacist');
    MedicineCategory::factory()->create(['organization_id' => $organization->id]);

    $html = $this->get(route('medicines.create'))->assertOk()->assertSee('Medicine status is managed by an Administrator.')->getContent();

    expect($html)->not->toContain('name="status"');
});

test('an administrators form has the status select', function () {
    [, $organization] = signedInAs('admin');
    MedicineCategory::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('medicines.create'))->assertOk()->assertSee('name="status"', false)->assertDontSee('managed by an Administrator');
});

test('the add and edit buttons show only for the roles that may use them', function () {
    [, $organization] = signedInAs('cashier');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Button Test']);

    $this->get(route('medicines.index'))->assertDontSee('Add Medicine')->assertDontSee('Edit Button Test')->assertDontSee('Deactivate Button Test');
    $this->get(route('medicines.show', $medicine))->assertDontSee('Edit Medicine')->assertDontSee('Deactivate');
});

test('a pharmacist sees add and edit but no activate or deactivate button', function () {
    [, $organization] = signedInAs('pharmacist');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Button Test']);

    $this->get(route('medicines.index'))->assertSee('Add Medicine')->assertSee('Edit Button Test')->assertDontSee('Deactivate Button Test');
    $this->get(route('medicines.show', $medicine))->assertSee('Edit Medicine')->assertDontSee('Deactivate');
});

test('the dashboard add medicine shortcut links to the form for the administrator and the pharmacist only', function (string $role, bool $linked) {
    signedInAs($role);

    $html = $this->get('/dashboard')->assertOk()->getContent();

    expect(str_contains($html, 'href="'.route('medicines.create').'"'))->toBe($linked);
})->with([['admin', true], ['pharmacist', true], ['cashier', false]]);
