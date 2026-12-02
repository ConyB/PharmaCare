<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Services\FefoAllocationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [$this->organization, $this->branch] = organizationWithMainBranch();
    $this->medicine = Medicine::factory()->create(['organization_id' => $this->organization->id]);
});

/**
 * The batch ids and quantities FEFO takes, run inside a transaction as the checkout does.
 *
 * @return array{available: int, taken: list<array{0: int, 1: int}>|null}
 */
function fefoTake(int $organizationId, int $branchId, int $medicineId, int $quantity, string $today = '2026-06-15'): array
{
    $result = DB::transaction(fn (): array => app(FefoAllocationService::class)->allocate($organizationId, $branchId, $medicineId, $quantity, $today));

    return [
        'available' => $result['available'],
        'taken' => $result['allocations'] === null ? null : array_map(fn (array $row): array => [$row['batch']->id, $row['quantity']], $result['allocations']),
    ];
}

test('FEFO takes the nearest expiry first, then the oldest received date, then the lowest id', function () {
    $later = stockBatch($this->medicine, $this->branch, 5, '2026-09-01', ['received_date' => '2026-01-01']);
    $newerDelivery = stockBatch($this->medicine, $this->branch, 5, '2026-07-01', ['received_date' => '2026-06-10']);
    $olderFirst = stockBatch($this->medicine, $this->branch, 5, '2026-07-01', ['received_date' => '2026-06-05']);
    $olderSecond = stockBatch($this->medicine, $this->branch, 5, '2026-07-01', ['received_date' => '2026-06-05']);

    expect(fefoTake($this->organization->id, $this->branch->id, $this->medicine->id, 20)['taken'])
        ->toBe([[$olderFirst->id, 5], [$olderSecond->id, 5], [$newerDelivery->id, 5], [$later->id, 5]]);
});

test('one line spans several batches: 25 units take 20 from the nearest expiry and 5 from the next', function () {
    $nearest = stockBatch($this->medicine, $this->branch, 20, '2026-12-31');
    $next = stockBatch($this->medicine, $this->branch, 50, '2027-05-31');

    expect(fefoTake($this->organization->id, $this->branch->id, $this->medicine->id, 25))
        ->toBe(['available' => 70, 'taken' => [[$nearest->id, 20], [$next->id, 5]]]);
});

test('a batch expiring today is saleable; one that expired yesterday is not', function () {
    $today = stockBatch($this->medicine, $this->branch, 5, '2026-06-15');
    stockBatch($this->medicine, $this->branch, 10, '2026-06-14');

    expect(fefoTake($this->organization->id, $this->branch->id, $this->medicine->id, 5))->toBe(['available' => 5, 'taken' => [[$today->id, 5]]])
        ->and(fefoTake($this->organization->id, $this->branch->id, $this->medicine->id, 6))->toBe(['available' => 5, 'taken' => null]);
});

test('the date is the one given: a batch expiring on the 15th is excluded once the checkout runs on the 16th', function () {
    stockBatch($this->medicine, $this->branch, 5, '2026-06-15');

    expect(fefoTake($this->organization->id, $this->branch->id, $this->medicine->id, 1, '2026-06-16'))->toBe(['available' => 0, 'taken' => null]);
});

test('another branch, another organization, another medicine and depleted batches are never taken or counted', function () {
    $mine = stockBatch($this->medicine, $this->branch, 3, '2026-08-01');
    stockBatch($this->medicine, $this->branch, 0, '2026-07-01');
    stockBatch($this->medicine, Branch::factory()->create(['organization_id' => $this->organization->id]), 900, '2026-07-01');
    stockBatch(Medicine::factory()->create(['organization_id' => $this->organization->id]), $this->branch, 900, '2026-07-01');
    $foreign = Organization::factory()->create();
    MedicineBatch::factory()->create(['organization_id' => $foreign->id, 'medicine_id' => Medicine::factory()->create(['organization_id' => $foreign->id])->id, 'quantity_remaining' => 900]);

    expect(fefoTake($this->organization->id, $this->branch->id, $this->medicine->id, 3))->toBe(['available' => 3, 'taken' => [[$mine->id, 3]]])
        ->and(fefoTake($this->organization->id, $this->branch->id, $this->medicine->id, 4))->toBe(['available' => 3, 'taken' => null]);
});

test('the allocation changes no balance by itself', function () {
    $batch = stockBatch($this->medicine, $this->branch, 8, '2026-08-01');

    fefoTake($this->organization->id, $this->branch->id, $this->medicine->id, 8);

    expect($batch->fresh()->quantity_remaining)->toBe(8);
});

test('the FEFO read is a locking read through the stock index with the date bound as a value', function () {
    stockBatch($this->medicine, $this->branch, 8, '2026-08-01');
    DB::flushQueryLog();
    DB::enableQueryLog();

    fefoTake($this->organization->id, $this->branch->id, $this->medicine->id, 2);

    $query = collect(DB::getQueryLog())->first(fn (array $entry): bool => str_contains($entry['query'], 'from `medicine_batches`'));
    DB::disableQueryLog();

    expect($query['query'])->toContain('force index (medicine_batches_stock_index)')
        ->toContain('`expiry_date` >= ?')->toContain('`quantity_remaining` > ?')
        ->toContain('order by `expiry_date` asc, `received_date` asc, `id` asc')->toEndWith('for update')
        ->not->toContain('CURDATE')
        ->and($query['bindings'])->toContain('2026-06-15');
});
