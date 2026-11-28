<?php

use App\Enums\RecordStatus;
use App\Models\MedicineCategory;

beforeEach(function () {
    [$this->admin, $this->organization] = signedInAdministrator();
    $this->category = MedicineCategory::factory()->create(['organization_id' => $this->organization->id]);
});

test('deactivating and activating change the status and flash the success toasts', function () {
    $this->from(route('categories.index'))->patch(route('categories.deactivate', $this->category))
        ->assertRedirect(route('categories.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Category deactivated successfully.']);
    expect($this->category->fresh()->status)->toBe(RecordStatus::Inactive);

    $this->patch(route('categories.activate', $this->category))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Category activated successfully.']);
    expect($this->category->fresh()->status)->toBe(RecordStatus::Active);
});

test('repeating deactivate or activate never flips the status back', function () {
    $this->patch(route('categories.activate', $this->category))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This category is already active.']);
    expect($this->category->fresh()->status)->toBe(RecordStatus::Active);

    $this->patch(route('categories.deactivate', $this->category));
    $this->patch(route('categories.deactivate', $this->category))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This category is already inactive.']);
    expect($this->category->fresh()->status)->toBe(RecordStatus::Inactive);
});

test('a repeat does not touch the last updated time', function () {
    $this->patch(route('categories.deactivate', $this->category));
    $stamp = $this->category->fresh()->updated_at;

    $this->travel(5)->minutes();
    $this->patch(route('categories.deactivate', $this->category));

    expect($this->category->fresh()->updated_at->equalTo($stamp))->toBeTrue();
});

test('the confirmation texts and the right button are on the page', function () {
    $inactive = MedicineCategory::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => 'Zzz Retired']);

    $this->get(route('categories.index'))
        ->assertSee('Deactivate Category?')
        ->assertSee('This category will no longer be available for new medicine assignments. Existing medicine records will remain unchanged.')
        ->assertSee('Activate Category?')
        ->assertSee('This category will be available for future medicine assignments.')
        ->assertSee(route('categories.activate', $inactive), false)
        ->assertSee(route('categories.deactivate', $this->category), false);
});
