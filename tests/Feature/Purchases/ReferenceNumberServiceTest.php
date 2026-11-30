<?php

use App\Enums\ReferenceType;
use App\Exceptions\ReferenceSequenceFull;
use App\Models\Organization;
use App\Models\Purchase;
use App\Services\ReferenceNumberService;
use Illuminate\Support\Carbon;

function nextPurchaseReference(Organization|int $organization, ?Carbon $at = null): string
{
    return app(ReferenceNumberService::class)->next($organization instanceof Organization ? $organization->id : $organization, ReferenceType::Purchase, $at);
}

test('the first number of an organization and year is 000001, in the PUR-YYYY-NNNNNN format', function () {
    $organization = Organization::factory()->create();

    expect(nextPurchaseReference($organization, Carbon::parse('2026-03-01')))->toBe('PUR-2026-000001');
});

test('the next number is the highest saved one plus one, even with gaps', function () {
    $organization = Organization::factory()->create();
    Purchase::factory()->create(['organization_id' => $organization->id, 'purchase_reference' => 'PUR-2026-000009']);
    Purchase::factory()->create(['organization_id' => $organization->id, 'purchase_reference' => 'PUR-2026-000010']);

    expect(nextPurchaseReference($organization, Carbon::parse('2026-06-01')))->toBe('PUR-2026-000011');
});

test('each organization and each year has its own sequence', function () {
    $mine = Organization::factory()->create();
    $other = Organization::factory()->create();
    Purchase::factory()->create(['organization_id' => $mine->id, 'purchase_reference' => 'PUR-2026-000005']);
    Purchase::factory()->create(['organization_id' => $other->id, 'purchase_reference' => 'PUR-2026-000040']);

    expect(nextPurchaseReference($mine, Carbon::parse('2026-01-01')))->toBe('PUR-2026-000006')
        ->and(nextPurchaseReference($other, Carbon::parse('2026-01-01')))->toBe('PUR-2026-000041')
        ->and(nextPurchaseReference($mine, Carbon::parse('2027-01-01')))->toBe('PUR-2027-000001');
});

test('the year is the year of creation: the clock decides it', function () {
    $organization = Organization::factory()->create();

    $this->travelTo(Carbon::parse('2031-12-31 23:30:00', 'Africa/Kampala'));

    expect(nextPurchaseReference($organization))->toBe('PUR-2031-000001');
});

test('after 999999 the number is refused, never widened to seven digits', function () {
    $organization = Organization::factory()->create();
    Purchase::factory()->create(['organization_id' => $organization->id, 'purchase_reference' => 'PUR-2026-999999']);

    expect(fn () => nextPurchaseReference($organization, Carbon::parse('2026-06-01')))->toThrow(ReferenceSequenceFull::class)
        ->and(nextPurchaseReference($organization, Carbon::parse('2027-01-01')))->toBe('PUR-2027-000001');
});

test('a saved reference of an unexpected shape is reported, not guessed', function () {
    $organization = Organization::factory()->create();
    Purchase::factory()->create(['organization_id' => $organization->id, 'purchase_reference' => 'PUR-2026-12']);

    expect(fn () => nextPurchaseReference($organization, Carbon::parse('2026-06-01')))->toThrow(LogicException::class);
});
