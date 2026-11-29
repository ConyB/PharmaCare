<?php

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;

beforeEach(function () {
    [$this->user, $this->organization] = signedInAs('admin');
    $this->medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Status Test']);
});

test('deactivating saves the status and flashes the success toast only afterwards', function () {
    $this->from(route('medicines.index'))->patch(route('medicines.deactivate', $this->medicine))
        ->assertRedirect(route('medicines.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Medicine deactivated successfully.']);

    expect($this->medicine->fresh()->status)->toBe(RecordStatus::Inactive);
});

test('activating saves the status and flashes the success toast', function () {
    $this->medicine->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->patch(route('medicines.activate', $this->medicine))->assertSessionHas('toast', ['type' => 'success', 'message' => 'Medicine activated successfully.']);

    expect($this->medicine->fresh()->status)->toBe(RecordStatus::Active);
});

test('repeating a status action changes nothing and says so instead of flipping it back', function () {
    $this->patch(route('medicines.deactivate', $this->medicine));
    $this->patch(route('medicines.deactivate', $this->medicine))->assertSessionHas('toast', ['type' => 'info', 'message' => 'This medicine is already inactive.']);
    expect($this->medicine->fresh()->status)->toBe(RecordStatus::Inactive);

    $this->patch(route('medicines.activate', $this->medicine));
    $this->patch(route('medicines.activate', $this->medicine))->assertSessionHas('toast', ['type' => 'info', 'message' => 'This medicine is already active.']);
    expect($this->medicine->fresh()->status)->toBe(RecordStatus::Active);
});

test('the confirmation dialogs use the prototype texts', function () {
    $this->medicine->forceFill(['status' => RecordStatus::Inactive])->save();
    $active = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Active One']);

    $this->get(route('medicines.index'))
        ->assertSee('Deactivate Medicine?')->assertSee('This medicine will no longer be available for new sales. Existing stock and historical records will remain unchanged.')
        ->assertSee('Activate Medicine?')->assertSee('This medicine will be available for future sales when stock is available.')
        ->assertSee(route('medicines.deactivate', $active), false)->assertSee(route('medicines.activate', $this->medicine), false);
});

test('the details page has the edit and status buttons for the administrator', function () {
    $this->get(route('medicines.show', $this->medicine))->assertSee('Edit Medicine')->assertSee('Deactivate')->assertSee(route('medicines.edit', $this->medicine), false);
});

test('deactivating a medicine does not touch its category or other medicines', function () {
    $other = Medicine::factory()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $this->medicine->medicine_category_id]);

    $this->patch(route('medicines.deactivate', $this->medicine));

    expect($other->fresh()->status)->toBe(RecordStatus::Active)->and($this->medicine->category->fresh()->status)->toBe(RecordStatus::Active);
});

test('deactivating a category leaves its medicines unchanged', function () {
    $category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'medicine_category_id' => $category->id, 'name' => 'Stays Active']);
    $before = $medicine->fresh()->only(['name', 'status', 'medicine_category_id', 'selling_price', 'updated_at']);

    $this->patch(route('categories.deactivate', $category))->assertSessionHas('toast.type', 'success');

    expect($category->fresh()->status)->toBe(RecordStatus::Inactive)->and($medicine->fresh()->only(['name', 'status', 'medicine_category_id', 'selling_price', 'updated_at']))->toEqual($before);
});
