<?php

use App\Enums\RecordStatus;
use App\Models\Supplier;

beforeEach(function () {
    [$this->admin, $this->organization] = signedInAdministrator();
});

test('deactivating saves first and the success toast follows', function () {
    $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Keep Me']);

    $this->from(route('suppliers.index'))->patch(route('suppliers.deactivate', $supplier))
        ->assertRedirect(route('suppliers.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Supplier deactivated successfully.']);

    // The supplier is retired, never deleted, and nothing else about it changes.
    expect($supplier->fresh())->status->toBe(RecordStatus::Inactive)->name->toBe('Keep Me');
});

test('activating saves first and the success toast follows', function () {
    $supplier = Supplier::factory()->inactive()->create(['organization_id' => $this->organization->id]);

    $this->from(route('suppliers.index'))->patch(route('suppliers.activate', $supplier))
        ->assertRedirect(route('suppliers.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Supplier activated successfully.']);

    expect($supplier->fresh()->status)->toBe(RecordStatus::Active);
});

test('repeating a status change is safe and says so without flipping the status back', function () {
    $supplier = Supplier::factory()->create(['organization_id' => $this->organization->id]);

    $this->patch(route('suppliers.deactivate', $supplier));
    $this->patch(route('suppliers.deactivate', $supplier))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This supplier is already inactive.']);
    expect($supplier->fresh()->status)->toBe(RecordStatus::Inactive);

    $this->patch(route('suppliers.activate', $supplier));
    $this->patch(route('suppliers.activate', $supplier))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This supplier is already active.']);
    expect($supplier->fresh()->status)->toBe(RecordStatus::Active);
});

test('a status change touches only that supplier of this organization', function () {
    $mine = Supplier::factory()->create(['organization_id' => $this->organization->id]);
    $sibling = Supplier::factory()->create(['organization_id' => $this->organization->id]);
    $foreign = Supplier::factory()->create();

    $this->patch(route('suppliers.deactivate', $mine));

    expect($sibling->fresh()->status)->toBe(RecordStatus::Active)->and($foreign->fresh()->status)->toBe(RecordStatus::Active);
});

test('the list shows deactivate for an active supplier and activate for an inactive one, with the prototype texts', function () {
    $active = Supplier::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Is Active']);
    $inactive = Supplier::factory()->inactive()->create(['organization_id' => $this->organization->id, 'name' => 'Is Retired']);

    $html = $this->get(route('suppliers.index'))->getContent();

    expect($html)->toContain(route('suppliers.deactivate', $active))
        ->not->toContain(route('suppliers.activate', $active))
        ->toContain(route('suppliers.activate', $inactive))
        ->not->toContain(route('suppliers.deactivate', $inactive))
        ->toContain('data-confirm-title="Deactivate Supplier?"')
        ->toContain('data-confirm-message="This supplier will no longer be available for new procurement transactions. Existing purchase and stock history will remain unchanged."')
        ->toContain('data-confirm-title="Activate Supplier?"')
        ->toContain('data-confirm-message="This supplier will be available for future procurement transactions."');
});
