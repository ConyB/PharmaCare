<?php

use App\Enums\ReferenceType;
use App\Exceptions\ReferenceSequenceFull;
use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\StockMovement;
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

test('ADJ numbers come from the movements of the organization and year, apart from PUR numbers (L11B)', function () {
    $mine = Organization::factory()->create();
    $other = Organization::factory()->create();
    $next = fn (Organization $organization, string $at): string => app(ReferenceNumberService::class)->next($organization->id, ReferenceType::Adjustment, Carbon::parse($at));

    expect($next($mine, '2026-06-01'))->toBe('ADJ-2026-000001');

    // A receipt movement carries a PUR number in the same column; it never counts as an ADJ number, and the reverse.
    $batch = MedicineBatch::factory()->create(['organization_id' => $mine->id]);
    StockMovement::factory()->create(['medicine_batch_id' => $batch->id, 'reference_number' => 'PUR-2026-000500']);
    StockMovement::factory()->create(['medicine_batch_id' => $batch->id, 'reference_number' => 'ADJ-2026-000007']);
    StockMovement::factory()->create(['medicine_batch_id' => MedicineBatch::factory()->create(['organization_id' => $other->id])->id, 'reference_number' => 'ADJ-2026-000090']);

    expect($next($mine, '2026-06-01'))->toBe('ADJ-2026-000008')
        ->and($next($other, '2026-06-01'))->toBe('ADJ-2026-000091')
        ->and($next($mine, '2027-01-01'))->toBe('ADJ-2027-000001')
        ->and(nextPurchaseReference($mine, Carbon::parse('2026-06-01')))->toBe('PUR-2026-000001');
});

test('a saved reference of an unexpected shape is reported, not guessed', function () {
    $organization = Organization::factory()->create();
    Purchase::factory()->create(['organization_id' => $organization->id, 'purchase_reference' => 'PUR-2026-12']);

    expect(fn () => nextPurchaseReference($organization, Carbon::parse('2026-06-01')))->toThrow(LogicException::class);
});
