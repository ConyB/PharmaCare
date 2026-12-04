<?php

use App\Enums\ExpiryRisk;
use App\Enums\ExpiryStatus;
use App\Enums\StockStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Support\CurrentStock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [$this->organization, $this->branch] = organizationWithMainBranch();
    $this->medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'reorder_level' => 10]);
});

function stockFor(object $test, int $warningDays = 30): CurrentStock
{
    return new CurrentStock($test->organization->id, $test->branch, CarbonImmutable::today(), $warningDays);
}

function figuresOf(CurrentStock $stock, Medicine $medicine): Medicine
{
    return $stock->forMedicine($medicine);
}

test('saleable stock counts batches expiring today or later; physical stock also counts the expired ones', function () {
    stockBatch($this->medicine, $this->branch, 5, '2026-06-14');   // expired yesterday
    stockBatch($this->medicine, $this->branch, 7, '2026-06-15');   // expires today: still saleable
    stockBatch($this->medicine, $this->branch, 11, '2026-06-16');  // tomorrow
    stockBatch($this->medicine, $this->branch, 0, '2026-12-31');   // depleted

    $figures = figuresOf(stockFor($this), $this->medicine);

    expect($figures->saleable_stock)->toBe(18)
        ->and($figures->physical_stock)->toBe(23)
        ->and($figures->batch_count)->toBe(4)
        ->and($figures->nearest_expiry->toDateString())->toBe('2026-06-15');
});

test('another branch and another organization never count', function () {
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    stockBatch($this->medicine, $this->branch, 3, '2027-01-01');
    stockBatch($this->medicine, $other, 40, '2027-01-01');
    MedicineBatch::factory()->create(['quantity_remaining' => 99]);   // another organization

    $mine = figuresOf(stockFor($this), $this->medicine);
    $theirs = (new CurrentStock($this->organization->id, $other, CarbonImmutable::today(), 30))->forMedicine($this->medicine);

    expect($mine->saleable_stock)->toBe(3)->and($mine->batch_count)->toBe(1)
        ->and($theirs->saleable_stock)->toBe(40);
});

test('the stock status follows the reorder level', function (int $saleable, StockStatus $expected) {
    if ($saleable > 0) {
        stockBatch($this->medicine, $this->branch, $saleable, '2027-01-01');
    }
    stockBatch($this->medicine, $this->branch, 50, '2026-06-01');   // expired stock never lifts the status

    expect(figuresOf(stockFor($this), $this->medicine)->stock_status)->toBe($expected);
})->with([
    'nothing saleable' => [0, StockStatus::OutOfStock],
    'one unit' => [1, StockStatus::LowStock],
    'at the reorder level' => [10, StockStatus::LowStock],
    'one above the reorder level' => [11, StockStatus::InStock],
]);

test('a reorder level of 0 makes any saleable stock In Stock', function () {
    $medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'reorder_level' => 0]);
    stockBatch($medicine, $this->branch, 1, '2027-01-01');

    expect(figuresOf(stockFor($this), $medicine)->stock_status)->toBe(StockStatus::InStock);
});

test('a medicine without any batch is Out of Stock with No Stock risk and no nearest expiry', function () {
    $figures = figuresOf(stockFor($this), $this->medicine);

    expect($figures->saleable_stock)->toBe(0)
        ->and($figures->physical_stock)->toBe(0)
        ->and($figures->batch_count)->toBe(0)
        ->and($figures->nearest_expiry)->toBeNull()
        ->and($figures->stock_status)->toBe(StockStatus::OutOfStock)
        ->and($figures->expiry_risk)->toBe(ExpiryRisk::NoStock);
});

test('the nearest valid expiry skips depleted and expired batches', function () {
    stockBatch($this->medicine, $this->branch, 0, '2026-06-20');    // depleted
    stockBatch($this->medicine, $this->branch, 4, '2026-06-10');    // expired
    stockBatch($this->medicine, $this->branch, 4, '2026-09-01');
    stockBatch($this->medicine, $this->branch, 4, '2026-08-01');

    expect(figuresOf(stockFor($this), $this->medicine)->nearest_expiry->toDateString())->toBe('2026-08-01');
});

test('the expiry risk looks at batches with stock only', function (array $batches, ExpiryRisk $expected) {
    foreach ($batches as [$remaining, $expiry]) {
        stockBatch($this->medicine, $this->branch, $remaining, $expiry);
    }

    expect(figuresOf(stockFor($this), $this->medicine)->expiry_risk)->toBe($expected);
})->with([
    'only depleted batches' => [[[0, '2026-06-20'], [0, '2026-01-01']], ExpiryRisk::NoStock],
    'an expired batch with stock' => [[[2, '2026-06-14'], [9, '2027-01-01']], ExpiryRisk::ExpiredStockPresent],
    'expired but depleted is ignored' => [[[0, '2026-06-14'], [9, '2027-01-01']], ExpiryRisk::Safe],
    'expiring today' => [[[2, '2026-06-15'], [9, '2027-01-01']], ExpiryRisk::ExpiringSoon],
    'expired wins over expiring' => [[[2, '2026-06-14'], [9, '2026-06-20']], ExpiryRisk::ExpiredStockPresent],
    'all safe' => [[[9, '2027-01-01']], ExpiryRisk::Safe],
]);

test('the last warning day is Expiring Soon and the next day is Safe, in the risk, the cards and the batch badge alike', function () {
    // 45 warning days from 15 June 2026: 30 July is the last Expiring Soon day, 31 July is Safe.
    $lastDay = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Last Day']);
    $nextDay = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Next Day']);
    $onLastDay = stockBatch($lastDay, $this->branch, 5, '2026-07-30');
    $onNextDay = stockBatch($nextDay, $this->branch, 5, '2026-07-31');
    $stock = stockFor($this, 45);

    expect($stock->warningUntil()->toDateString())->toBe('2026-07-30')
        ->and(figuresOf($stock, $lastDay)->expiry_risk)->toBe(ExpiryRisk::ExpiringSoon)
        ->and(figuresOf($stock, $nextDay)->expiry_risk)->toBe(ExpiryRisk::Safe)
        ->and($stock->expiryStatusOf($onLastDay))->toBe(ExpiryStatus::ExpiringSoon)
        ->and($stock->expiryStatusOf($onNextDay))->toBe(ExpiryStatus::Safe)
        ->and($stock->summary()['expiringBatches'])->toBe(1);
});

test('the cards count active medicines for the medicine figures and every batch with stock for the batch figures', function () {
    $low = Medicine::factory()->create(['organization_id' => $this->organization->id, 'reorder_level' => 10]);
    $inactive = Medicine::factory()->create(['organization_id' => $this->organization->id, 'status' => 'Inactive', 'reorder_level' => 10]);
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    stockBatch($low, $this->branch, 4, '2026-06-20');          // expiring soon, low
    stockBatch($low, $this->branch, 6, '2026-06-10');          // expired, 6 units
    stockBatch($inactive, $this->branch, 3, '2026-06-01');     // expired, 3 units of an inactive medicine
    stockBatch($inactive, $this->branch, 20, '2026-06-25');    // expiring soon, inactive: counted as a batch only
    stockBatch($low, $other, 500, '2026-06-20');               // another branch
    stockBatch($low, $this->branch, 0, '2026-06-20');          // depleted: never a card

    expect(stockFor($this)->summary())->toBe([
        'saleableUnits' => 4,      // active medicines only: $low has 4, $this->medicine has none
        'lowStock' => 1,
        'outOfStock' => 1,         // $this->medicine (no batch); the inactive one is not counted
        'expiringBatches' => 2,
        'expiredQuantity' => 9,
        'expiredBatches' => 2,     // L15: 6 units of $low and 3 of the inactive medicine
        'unitsAtRisk' => 33,       // L15: expired 6 + 3, expiring 4 + 20
    ]);
});

test('expired batches and units at risk use the same today and last warning day as the other cards (L15)', function () {
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    stockBatch($this->medicine, $this->branch, 2, '2026-06-14');    // expired yesterday
    stockBatch($this->medicine, $this->branch, 3, '2026-06-15');    // expires today: Expiring Soon
    stockBatch($this->medicine, $this->branch, 5, '2026-07-15');    // the last warning day (30 days)
    stockBatch($this->medicine, $this->branch, 7, '2026-07-16');    // Safe: never at risk
    stockBatch($this->medicine, $this->branch, 0, '2026-06-01');    // expired but depleted (written off): not counted
    stockBatch($this->medicine, $other, 40, '2026-06-01');          // another branch
    MedicineBatch::factory()->create(['quantity_remaining' => 50, 'expiry_date' => '2026-06-01']);   // another organization

    $summary = stockFor($this)->summary();

    expect($summary['expiredBatches'])->toBe(1)
        ->and($summary['expiringBatches'])->toBe(2)
        ->and($summary['unitsAtRisk'])->toBe(10)
        ->and($summary['expiredQuantity'])->toBe(2);
});

test('a longer warning period widens units at risk exactly like Expiring Soon (L15)', function () {
    stockBatch($this->medicine, $this->branch, 7, '2026-07-16');    // day 31

    expect(stockFor($this, 30)->summary())->toMatchArray(['expiringBatches' => 0, 'unitsAtRisk' => 0])
        ->and(stockFor($this, 31)->summary())->toMatchArray(['expiringBatches' => 1, 'unitsAtRisk' => 7]);
});

test('the filters in SQL agree with the figures', function () {
    $in = Medicine::factory()->create(['organization_id' => $this->organization->id, 'reorder_level' => 1]);
    stockBatch($in, $this->branch, 9, '2027-01-01');
    $expired = Medicine::factory()->create(['organization_id' => $this->organization->id, 'reorder_level' => 1]);
    stockBatch($expired, $this->branch, 9, '2026-01-01');
    stockBatch($expired, $this->branch, 1, '2027-01-01');
    $stock = stockFor($this);
    $ids = fn (callable $filter): array => $filter($stock->addTo(Medicine::forOrganization($this->organization->id)))->orderBy('medicines.id')->pluck('medicines.id')->all();

    expect($ids(fn ($query) => $stock->whereStatus($query, StockStatus::InStock)))->toBe([$in->id])
        ->and($ids(fn ($query) => $stock->whereStatus($query, StockStatus::LowStock)))->toBe([$expired->id])
        ->and($ids(fn ($query) => $stock->whereStatus($query, StockStatus::OutOfStock)))->toBe([$this->medicine->id])
        ->and($ids(fn ($query) => $stock->whereRisk($query, ExpiryRisk::ExpiredStockPresent)))->toBe([$expired->id])
        ->and($ids(fn ($query) => $stock->whereRisk($query, ExpiryRisk::Safe)))->toBe([$in->id])
        ->and($ids(fn ($query) => $stock->whereRisk($query, ExpiryRisk::NoStock)))->toBe([$this->medicine->id]);
});

test('today is fixed when the object is made: a page built across midnight uses one date', function () {
    $this->travelTo(Carbon::parse('2026-06-15 23:59:59'));
    stockBatch($this->medicine, $this->branch, 8, '2026-06-15');   // expires today
    $stock = stockFor($this);

    $this->travelTo(Carbon::parse('2026-06-16 00:00:01'));

    expect(figuresOf($stock, $this->medicine)->saleable_stock)->toBe(8)
        ->and(figuresOf(stockFor($this), $this->medicine)->saleable_stock)->toBe(0);
});

test('saleability needs stock, no expiry and an active medicine; availability needs stock only', function () {
    $stock = stockFor($this);
    $good = stockBatch($this->medicine, $this->branch, 3, '2026-06-15');
    $expired = stockBatch($this->medicine, $this->branch, 3, '2026-06-14');
    $depleted = stockBatch($this->medicine, $this->branch, 0, '2027-01-01');
    $inactive = Medicine::factory()->create(['organization_id' => $this->organization->id, 'status' => 'Inactive']);

    expect($stock->isSaleable($good, $this->medicine))->toBeTrue()
        ->and($stock->isSaleable($expired, $this->medicine))->toBeFalse()
        ->and($stock->isSaleable($depleted, $this->medicine))->toBeFalse()
        ->and($stock->isSaleable($good, $inactive))->toBeFalse()
        ->and($stock->isAvailable($expired))->toBeTrue()
        ->and($stock->isAvailable($depleted))->toBeFalse();
});

test('forBranch() measures another branch of the organization on the same day with the same warning days (L17A)', function () {
    $this->travelTo(Carbon::parse('2026-06-15 23:59:59'));
    $other = Branch::factory()->inactive()->create(['organization_id' => $this->organization->id]);
    stockBatch($this->medicine, $other, 8, '2026-06-15');   // its last day
    stockBatch($this->medicine, $this->branch, 2, '2026-06-15');
    $stock = stockFor($this, 45);

    $this->travelTo(Carbon::parse('2026-06-16 00:00:01'));
    $branchStock = $stock->forBranch($other);

    expect($branchStock->branch->is($other))->toBeTrue()
        ->and($branchStock->organizationId)->toBe($this->organization->id)
        ->and($branchStock->today->toDateString())->toBe('2026-06-15')
        ->and($branchStock->warningDays)->toBe(45)
        ->and(figuresOf($branchStock, $this->medicine)->saleable_stock)->toBe(8)
        ->and(figuresOf($stock, $this->medicine)->saleable_stock)->toBe(2);
});

test('forBranch() refuses another organization\'s branch (L17A)', function () {
    stockFor($this)->forBranch(Branch::factory()->create());
})->throws(InvalidArgumentException::class);

test('physicalUnits() is every remaining unit of the branch, expired and inactive included, equal to the Physical figures (L17A)', function () {
    $inactive = Medicine::factory()->create(['organization_id' => $this->organization->id, 'status' => 'Inactive']);
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    stockBatch($this->medicine, $this->branch, 5, '2026-06-14');   // expired
    stockBatch($this->medicine, $this->branch, 7, '2027-01-01');
    stockBatch($this->medicine, $this->branch, 0, '2027-01-01');   // depleted
    stockBatch($inactive, $this->branch, 3, '2027-01-01');         // an inactive medicine
    stockBatch($this->medicine, $other, 100, '2027-01-01');        // another branch
    MedicineBatch::factory()->create(['quantity_remaining' => 50]);   // another organization
    $stock = stockFor($this);

    $column = $stock->addTo(Medicine::forOrganization($this->organization->id))->get()->sum('physical_stock');

    expect($stock->physicalUnits())->toBe(15)->toBe($column)
        ->and(stockFor($this)->forBranch(Branch::factory()->create(['organization_id' => $this->organization->id]))->physicalUnits())->toBe(0);
});

test('the batch totals read through the stock index', function () {
    $sql = statementsOf(fn () => stockFor($this)->forMedicine($this->medicine));

    expect(implode("\n", $sql))->toContain('force index (medicine_batches_stock_index)')
        ->not->toContain('curdate')->not->toContain('now()');
});
