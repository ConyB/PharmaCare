<?php

use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\SystemSetting;
use Illuminate\Database\QueryException;

test('an organization has branches and one settings row', function () {
    $organization = Organization::factory()->create();
    $branch = Branch::factory()->for($organization)->create();
    $settings = SystemSetting::factory()->for($organization)->create();

    expect($organization->branches->modelKeys())->toBe([$branch->id])
        ->and($organization->systemSetting->is($settings))->toBeTrue()
        ->and($branch->organization->is($organization))->toBeTrue()
        ->and($settings->organization->is($organization))->toBeTrue();
});

test('status is stored as Active or Inactive and cast to the enum', function () {
    $organization = Organization::factory()->inactive()->create();

    expect($organization->fresh()->status)->toBe(RecordStatus::Inactive)
        ->and($organization->getRawOriginal('status'))->toBe('Inactive');
});

test('organization slugs are unique', function () {
    Organization::factory()->create(['slug' => 'same-slug']);

    Organization::factory()->create(['slug' => 'same-slug']);
})->throws(QueryException::class);

test('a branch code is unique within an organization but may repeat in another', function () {
    $organization = Organization::factory()->create();
    Branch::factory()->for($organization)->create(['code' => 'ABC']);

    Branch::factory()->create(['code' => 'ABC']);
    expect(Branch::where('code', 'ABC')->count())->toBe(2);

    Branch::factory()->for($organization)->create(['code' => 'ABC']);
})->throws(QueryException::class);

test('an organization can have only one settings row', function () {
    $organization = Organization::factory()->create();
    SystemSetting::factory()->for($organization)->create();

    SystemSetting::factory()->for($organization)->create();
})->throws(QueryException::class);

test('an organization with a branch cannot be deleted', function () {
    $organization = Organization::factory()->create();
    Branch::factory()->for($organization)->create();

    $organization->delete();
})->throws(QueryException::class);

test('an organization with a settings row cannot be deleted', function () {
    $organization = Organization::factory()->create();
    SystemSetting::factory()->for($organization)->create();

    $organization->delete();
})->throws(QueryException::class);

test('ownership fields cannot be mass assigned', function () {
    $organization = Organization::factory()->create();
    $other = Organization::factory()->create();

    $branch = new Branch([
        'name' => 'Mass Branch',
        'code' => 'MASS',
        'organization_id' => $other->id,
        'status' => RecordStatus::Inactive,
        'is_main' => true,
    ]);
    $newOrganization = new Organization(['name' => 'Mass Org', 'slug' => 'mass-org', 'status' => RecordStatus::Inactive]);
    $settings = new SystemSetting(['pharmacy_name' => 'Mass', 'organization_id' => $other->id]);

    expect($branch->organization_id)->toBeNull()
        ->and($branch->status)->toBeNull()
        ->and($branch->is_main)->toBeNull()
        ->and($branch->name)->toBe('Mass Branch')
        ->and($newOrganization->status)->toBeNull()
        ->and($settings->organization_id)->toBeNull()
        ->and($organization->id)->not->toBe($other->id);
});

test('forOrganization only returns that organization\'s branches', function () {
    $organization = Organization::factory()->create();
    $other = Organization::factory()->create();
    $own = Branch::factory()->for($organization)->create();
    Branch::factory()->for($other)->create();

    expect(Branch::forOrganization($organization)->pluck('id')->all())->toBe([$own->id])
        ->and(Branch::forOrganization($organization->id)->count())->toBe(1);
});

test('forOrganization only returns that organization\'s settings', function () {
    $organization = Organization::factory()->create();
    $other = Organization::factory()->create();
    $own = SystemSetting::factory()->for($organization)->create();
    SystemSetting::factory()->for($other)->create();

    expect(SystemSetting::forOrganization($organization)->pluck('id')->all())->toBe([$own->id]);
});
