<?php

use App\Enums\RecordStatus;
use App\Models\Organization;
use App\Models\Supplier;
use Illuminate\Database\QueryException;

test('the factory makes an active supplier of its own organization', function () {
    $supplier = Supplier::factory()->create();

    expect($supplier->status)->toBe(RecordStatus::Active)
        ->and($supplier->organization)->toBeInstanceOf(Organization::class)
        ->and(Supplier::factory()->inactive()->make()->status)->toBe(RecordStatus::Inactive);
});

test('organization and status are not mass assignable', function () {
    $organization = Organization::factory()->create();

    $supplier = new Supplier(['organization_id' => 99, 'status' => 'Inactive', 'name' => 'X', 'phone' => '+256 700 000000']);

    expect($supplier->organization_id)->toBeNull()
        ->and($supplier->status)->toBeNull()
        ->and($supplier->name)->toBe('X')
        ->and($supplier->phone)->toBe('+256 700 000000');

    $saved = Supplier::addTo($organization->id, ['name' => 'Y', 'contact_person' => null, 'phone' => null, 'email' => null, 'address' => null, 'notes' => null], RecordStatus::Inactive);

    expect($saved->fresh()->organization_id)->toBe($organization->id)->and($saved->fresh()->status)->toBe(RecordStatus::Inactive);
});

test('forOrganization returns only that organizations suppliers', function () {
    $mine = Supplier::factory()->create();
    Supplier::factory()->create();

    expect(Supplier::forOrganization($mine->organization_id)->pluck('id')->all())->toBe([$mine->id])
        ->and(Supplier::forOrganization($mine->organization)->count())->toBe(1);
});

test('the duplicate check ignores case, accents and the record itself and counts inactive suppliers', function () {
    $supplier = Supplier::factory()->inactive()->create(['name' => 'Café Pharma']);
    $org = $supplier->organization_id;

    expect(Supplier::duplicateExists($org, 'CAFE PHARMA'))->toBeTrue()
        ->and(Supplier::duplicateExists($org, 'Café Pharma', $supplier->id))->toBeFalse()
        ->and(Supplier::duplicateExists($org, 'Café Pharma Two'))->toBeFalse()
        ->and(Supplier::duplicateExists($org + 1, 'Café Pharma'))->toBeFalse();
});

test('a supplier cannot outlive its organization row (restrictive foreign key)', function () {
    $supplier = Supplier::factory()->create();

    expect(fn () => $supplier->organization->delete())->toThrow(QueryException::class);
});
