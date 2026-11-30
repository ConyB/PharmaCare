<?php

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\Organization;
use Illuminate\Database\QueryException;

test('the factory makes an active customer of its own organization', function () {
    $customer = Customer::factory()->create();

    expect($customer->status)->toBe(RecordStatus::Active)
        ->and($customer->organization)->toBeInstanceOf(Organization::class)
        ->and(Customer::factory()->inactive()->make()->status)->toBe(RecordStatus::Inactive);
});

test('organization and status are not mass assignable and addTo makes an active customer', function () {
    $organization = Organization::factory()->create();

    $customer = new Customer(['organization_id' => 99, 'status' => 'Inactive', 'name' => 'X', 'phone' => '+256 700 000000']);

    expect($customer->organization_id)->toBeNull()
        ->and($customer->status)->toBeNull()
        ->and($customer->name)->toBe('X');

    $saved = Customer::addTo($organization->id, ['name' => 'Y']);

    expect($saved->fresh()->organization_id)->toBe($organization->id)
        ->and($saved->fresh()->status)->toBe(RecordStatus::Active)
        ->and($saved->fresh()->notes)->toBeNull();
});

test('forOrganization returns only that organizations customers', function () {
    $mine = Customer::factory()->create();
    Customer::factory()->create();

    expect(Customer::forOrganization($mine->organization_id)->pluck('id')->all())->toBe([$mine->id])
        ->and(Customer::forOrganization($mine->organization)->count())->toBe(1);
});

test('two customers may share the same name, phone and email', function () {
    $organization = Organization::factory()->create();
    $same = ['name' => 'Same Person', 'phone' => '+256 700 000000', 'email' => 'same@example.test'];

    Customer::addTo($organization->id, $same);
    Customer::addTo($organization->id, $same);

    expect(Customer::forOrganization($organization->id)->count())->toBe(2);
});

test('a customer cannot outlive its organization row (restrictive foreign key)', function () {
    $customer = Customer::factory()->create();

    expect(fn () => $customer->organization->delete())->toThrow(QueryException::class);
});

test('the tel link removes every kind of space and the hyphens and keeps the plus and the parentheses', function () {
    $customer = new Customer(['phone' => "+256 (700)\u{00A0}123-456\t7"]);

    expect($customer->telHref())->toBe('tel:+256(700)1234567')
        ->and((new Customer(['phone' => null]))->telHref())->toBeNull();
});

test('the mailto link percent-encodes the address but keeps the at sign, so a query tail adds no mail header', function () {
    expect((new Customer(['email' => 'Jane@Example.test']))->mailtoHref())->toBe('mailto:Jane@Example.test')
        ->and((new Customer(['email' => 'a@b.c?bcc=x']))->mailtoHref())->toBe('mailto:a@b.c%3Fbcc%3Dx')
        ->and((new Customer(['email' => null]))->mailtoHref())->toBeNull();
});
