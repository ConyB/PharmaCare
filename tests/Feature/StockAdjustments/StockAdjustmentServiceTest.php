<?php

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\RecordStatus;
use App\Enums\ReferenceType;
use App\Enums\RoleCode;
use App\Exceptions\PurchaseRuleViolation;
use App\Exceptions\StockAdjustmentRuleViolation;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Services\PurchaseService;
use App\Services\ReferenceNumberService;
use App\Services\StockAdjustmentService;
use App\Support\StockAdjustmentFieldRules;
use Database\Factories\RoleFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
    [$this->admin, $this->organization, $this->branch] = signedInAs('admin');
    $this->medicine = Medicine::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Panadol']);
    $this->service = app(StockAdjustmentService::class);
});

/** An Adjust / Write Off body for this batch, as the modal posts it (the page showed the batch's current balance). */
function adjustInput(MedicineBatch $batch, MovementType $type, int|string $quantity, array $overrides = []): array
{
    return [
        'type' => $type->value, 'batch_id' => (string) $batch->id, 'quantity' => (string) $quantity,
        'reason' => 'Count Correction', 'notes' => 'Shelf count', 'shown_remaining' => (string) $batch->quantity_remaining,
        ...$overrides,
    ];
}

/** A Record Opening Stock body. */
function openingInput(array $overrides = []): array
{
    return ['batch_number' => 'OPEN-1', 'quantity' => '50', 'manufacture_date' => '', 'expiry_date' => '2027-06-15', 'unit_cost' => '2500.50', 'notes' => '', ...$overrides];
}

/** A batch of the test medicine in the active branch: received 20, remaining 12, expires next year unless given. */
function adjustableBatch(object $test, array $attributes = []): MedicineBatch
{
    return stockBatch($test->medicine, $test->branch, 12, '2027-01-01', ['quantity_received' => 20, 'batch_number' => 'B-1', ...$attributes]);
}

test('an adjustment locks branch, user, organization FOR UPDATE, medicine and batch FOR UPDATE, in that order, before any plain read', function () {
    $batch = adjustableBatch($this);

    $statements = statementsOf(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Damaged, 2)));

    expect($statements[0])->toContain('from `branches`')->toEndWith('lock in share mode');

    $batchLock = statementPosition($statements, 'from `medicine_batches`', 'for update');
    $order = [
        statementPosition($statements, 'from `branches`', 'lock in share mode'),
        statementPosition($statements, 'from `users`', 'lock in share mode'),
        statementPosition($statements, 'from `organizations`', 'for update'),
        statementPosition($statements, 'from `medicines`', 'for update'),
        $batchLock,
        statementPosition($statements, 'order by `reference_number` desc limit 1'),   // the highest ADJ number (one index step since L12)
        statementPosition($statements, 'from `stock_movements`', '`reference_number` = ?', 'lock in share mode'),
        statementPosition($statements, 'update `medicine_batches`'),
        statementPosition($statements, 'insert into `stock_movements`'),
    ];

    expect($order)->each->not->toBeNull()->and($order)->toBe(collect($order)->sort()->values()->all());

    foreach (array_slice($statements, 0, $batchLock + 1) as $sql) {
        expect($sql)->toMatch('/(for update|lock in share mode)$/');
    }
});

test('Opening Stock locks branch, user, organization and medicine, then runs the lot check and the number, then inserts', function () {
    $statements = statementsOf(fn () => $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput()));

    $medicineLock = statementPosition($statements, 'from `medicines`', 'for update');
    $order = [
        statementPosition($statements, 'from `branches`', 'lock in share mode'),
        statementPosition($statements, 'from `users`', 'lock in share mode'),
        statementPosition($statements, 'from `organizations`', 'for update'),
        $medicineLock,
        statementPosition($statements, 'from `medicine_batches`', '`batch_number` = ?'),
        statementPosition($statements, 'order by `reference_number` desc limit 1'),   // the highest ADJ number (one index step since L12)
        statementPosition($statements, 'insert into `medicine_batches`'),
        statementPosition($statements, 'insert into `stock_movements`'),
    ];

    expect($statements[0])->toContain('from `branches`')
        ->and($order)->each->not->toBeNull()->and($order)->toBe(collect($order)->sort()->values()->all());

    foreach (array_slice($statements, 0, $medicineLock + 1) as $sql) {
        expect($sql)->toMatch('/(for update|lock in share mode)$/');
    }
});

test('each type writes exactly one movement with the server values and moves the balance by exactly its quantity', function (MovementType $type, int $quantity, array $batchAttributes, int $expectedRemaining, ?string $expectedNotes, array $input) {
    $batch = adjustableBatch($this, $batchAttributes);

    $movement = $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, $type, $quantity, $input));

    expect(StockMovement::count())->toBe(1)
        ->and($batch->fresh()->quantity_remaining)->toBe($expectedRemaining)
        ->and($batch->fresh()->quantity_received)->toBe(20)
        ->and($movement->fresh()->only(['organization_id', 'branch_id', 'medicine_id', 'medicine_batch_id', 'user_id', 'quantity', 'reference_type', 'reference_id', 'reference_number', 'notes']))->toBe([
            'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'medicine_id' => $this->medicine->id,
            'medicine_batch_id' => $batch->id, 'user_id' => $this->admin->id, 'quantity' => $quantity, 'reference_type' => 'Adjustment',
            'reference_id' => null, 'reference_number' => 'ADJ-2026-000001', 'notes' => $expectedNotes,
        ])
        ->and($movement->fresh()->movement_type)->toBe($type)
        ->and($movement->fresh()->direction)->toBe($type->direction())
        ->and($movement->fresh()->occurred_at->toDateTimeString())->toBe('2026-06-15 10:00:00');
})->with([
    'adjustment in' => [MovementType::AdjustmentIn, 3, [], 15, 'Count Correction: Shelf count', []],
    'adjustment out with another reason' => [MovementType::AdjustmentOut, 2, [], 10, 'Other: Shelf count', ['reason' => 'Other']],
    'expired, full remaining, no note' => [MovementType::Expired, 12, ['expiry_date' => '2026-06-14'], 0, StockAdjustmentFieldRules::EXPIRED_NOTE, ['notes' => '', 'reason' => '']],
    'expired with a note' => [MovementType::Expired, 5, ['expiry_date' => '2026-06-14'], 7, 'Found on the shelf', ['notes' => '  Found on the shelf  ']],
    'damaged, the reason ignored' => [MovementType::Damaged, 1, [], 11, 'Broken bottle', ['notes' => 'Broken bottle', 'reason' => 'Other']],
]);

test('the limits hold at their boundaries', function (MovementType $type, int $received, int $remaining, int $quantity, bool $allowed) {
    $batch = adjustableBatch($this, ['quantity_received' => $received, 'quantity_remaining' => $remaining, 'expiry_date' => $type === MovementType::Expired ? '2026-06-01' : '2027-01-01']);
    $attempt = fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, $type, $quantity));

    if ($allowed) {
        $attempt();
        expect($batch->fresh()->quantity_remaining)->toBe($type === MovementType::AdjustmentIn ? $remaining + $quantity : $remaining - $quantity);
    } else {
        expect($attempt)->toThrow(StockAdjustmentRuleViolation::class);
        expect($batch->fresh()->quantity_remaining)->toBe($remaining)->and(StockMovement::count())->toBe(0);
    }
})->with([
    'out 1' => [MovementType::AdjustmentOut, 20, 12, 1, true],
    'out all remaining' => [MovementType::AdjustmentOut, 20, 12, 12, true],
    'out remaining + 1' => [MovementType::AdjustmentOut, 20, 12, 13, false],
    'damaged remaining' => [MovementType::Damaged, 20, 12, 12, true],
    'damaged remaining + 1' => [MovementType::Damaged, 20, 12, 13, false],
    'expired remaining' => [MovementType::Expired, 20, 12, 12, true],
    'expired remaining + 1' => [MovementType::Expired, 20, 12, 13, false],
    'out of a depleted batch' => [MovementType::AdjustmentOut, 20, 0, 1, false],
    'in up to received' => [MovementType::AdjustmentIn, 20, 12, 8, true],
    'in above received' => [MovementType::AdjustmentIn, 20, 12, 9, false],
    'in on a full batch' => [MovementType::AdjustmentIn, 20, 20, 1, false],
    'in on a depleted batch' => [MovementType::AdjustmentIn, 20, 0, 20, true],
]);

test('a zero, negative or malformed quantity is refused before anything is locked', function (string $quantity) {
    $batch = adjustableBatch($this);

    expect(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::AdjustmentOut, $quantity)))
        ->toThrow(StockAdjustmentRuleViolation::class, StockAdjustmentFieldRules::QUANTITY_MESSAGE);
})->with(['0', '-1', '1e3', '2.5', '4294967296', '']);

test('Expired needs a batch that expired before today in Kampala: yesterday yes, today and tomorrow no', function (string $expiry, bool $allowed) {
    $batch = adjustableBatch($this, ['expiry_date' => $expiry, 'batch_number' => 'EXP-9']);
    $attempt = fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Expired, 1, ['notes' => '']));

    if ($allowed) {
        expect($attempt()->movement_type)->toBe(MovementType::Expired);
    } else {
        expect($attempt)->toThrow(StockAdjustmentRuleViolation::class, 'Batch EXP-9 has not expired (expiry '.Carbon::parse($expiry)->format('d M Y').'). Only an expired batch can be written off as Expired Stock.');
    }
})->with([
    'yesterday' => ['2026-06-14', true],
    'today' => ['2026-06-15', false],
    'tomorrow' => ['2026-06-16', false],
]);

test('Kampala decides today: at 23:30 on the 14th a batch expiring on the 14th has not expired yet', function () {
    $this->travelTo(Carbon::parse('2026-06-14 23:30:00'));
    $batch = adjustableBatch($this, ['expiry_date' => '2026-06-14']);

    expect(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Expired, 1)))->toThrow(StockAdjustmentRuleViolation::class);
});

test('Adjustment In may correct an expired batch, up to what it received (plan D19)', function () {
    $batch = adjustableBatch($this, ['expiry_date' => '2026-06-01']);

    $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::AdjustmentIn, 8));

    expect($batch->fresh()->quantity_remaining)->toBe(20);
});

test('reason and note rules per type', function (MovementType $type, array $input, string $field, string $message) {
    $batch = adjustableBatch($this, ['expiry_date' => '2026-06-01']);

    try {
        $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, $type, 1, $input));
        $this->fail('The adjustment was not refused.');
    } catch (StockAdjustmentRuleViolation $violation) {
        expect($violation->field)->toBe($field)->and($violation->getMessage())->toBe($message);
    }
})->with([
    'in without reason' => [MovementType::AdjustmentIn, ['reason' => ''], 'reason', StockAdjustmentFieldRules::REASON_MESSAGE],
    'out with an unknown reason' => [MovementType::AdjustmentOut, ['reason' => 'Theft'], 'reason', StockAdjustmentFieldRules::REASON_MESSAGE],
    'in without note' => [MovementType::AdjustmentIn, ['notes' => '   '], 'notes', StockAdjustmentFieldRules::NOTE_REQUIRED_MESSAGE],
    'out without note' => [MovementType::AdjustmentOut, ['notes' => ''], 'notes', StockAdjustmentFieldRules::NOTE_REQUIRED_MESSAGE],
    'damaged without note' => [MovementType::Damaged, ['notes' => ''], 'notes', StockAdjustmentFieldRules::NOTE_REQUIRED_MESSAGE],
    'note too long' => [MovementType::Damaged, ['notes' => str_repeat('a', 1001)], 'notes', StockAdjustmentFieldRules::NOTE_LENGTH_MESSAGE],
    'unknown type' => [MovementType::PurchaseReceipt, [], 'type', StockAdjustmentFieldRules::TYPE_MESSAGE],
]);

test('a note of exactly 1000 characters is kept, with Windows line breaks counted once', function () {
    $batch = adjustableBatch($this);
    $note = str_repeat('a', 499)."\r\n".str_repeat('b', 500);

    $movement = $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Damaged, 1, ['notes' => $note]));

    expect($movement->notes)->toBe(str_repeat('a', 499)."\n".str_repeat('b', 500));
});

test('a stale balance is refused with the current quantity and nothing is saved', function () {
    $batch = adjustableBatch($this, ['batch_number' => 'STALE-1']);
    $input = adjustInput($batch, MovementType::AdjustmentOut, 2);
    $batch->forceFill(['quantity_remaining' => 9])->save();   // changed after the page was loaded

    expect(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, $input))
        ->toThrow(StockAdjustmentRuleViolation::class, 'Batch STALE-1 changed after you opened this form: it now has 9 units remaining. Check the quantity and try again.')
        ->and($batch->fresh()->quantity_remaining)->toBe(9)->and(StockMovement::count())->toBe(0)
        ->and(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, [...$input, 'shown_remaining' => '']))->toThrow(StockAdjustmentRuleViolation::class);
});

test('a batch of another branch, another medicine or another organization is refused without revealing it', function (string $owner) {
    $batch = match ($owner) {
        'branch' => stockBatch($this->medicine, Branch::factory()->create(['organization_id' => $this->organization->id]), 12, '2027-01-01'),
        'medicine' => stockBatch(Medicine::factory()->create(['organization_id' => $this->organization->id]), $this->branch, 12, '2027-01-01'),
        'organization' => MedicineBatch::factory()->create(['quantity_remaining' => 12]),
        'missing' => tap(adjustableBatch($this), fn (MedicineBatch $made) => $made->id = 999999),
    };

    expect(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Damaged, 1)))
        ->toThrow(StockAdjustmentRuleViolation::class, StockAdjustmentFieldRules::BATCH_MESSAGE);
    expect(StockMovement::count())->toBe(0)->and(MedicineBatch::query()->where('quantity_remaining', '<>', 12)->count())->toBe(0);
})->with(['branch', 'medicine', 'organization', 'missing']);

test('an inactive branch is refused under the lock', function () {
    $batch = adjustableBatch($this);
    Branch::query()->whereKey($this->branch->id)->update(['status' => RecordStatus::Inactive->value]);

    expect(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Damaged, 1)))
        ->toThrow(StockAdjustmentRuleViolation::class, StockAdjustmentFieldRules::BRANCH_INACTIVE_MESSAGE);
});

test('the acting administrator must still be an active administrator under the lock', function (string $change) {
    $batch = adjustableBatch($this);
    match ($change) {
        'deactivated' => $this->admin->newQuery()->whereKey($this->admin->id)->update(['status' => RecordStatus::Inactive->value]),
        'demoted' => $this->admin->newQuery()->whereKey($this->admin->id)->update(['role_id' => RoleFactory::findOrCreate(RoleCode::Pharmacist)->id]),
    };

    expect(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Damaged, 1)))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput()))->toThrow(AuthorizationException::class)
        ->and(StockMovement::count())->toBe(0)->and($batch->fresh()->quantity_remaining)->toBe(12)->and(MedicineBatch::count())->toBe(1);
})->with(['deactivated', 'demoted']);

test('an inactive medicine refuses Opening Stock and Adjustment In and allows the three outgoing types', function () {
    $this->medicine->forceFill(['status' => RecordStatus::Inactive])->save();
    $batch = adjustableBatch($this, ['expiry_date' => '2026-06-01']);
    $message = 'Panadol is inactive. Opening Stock and Adjustment In are not possible until an Administrator reactivates it.';

    expect(fn () => $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput()))->toThrow(StockAdjustmentRuleViolation::class, $message)
        ->and(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::AdjustmentIn, 1)))->toThrow(StockAdjustmentRuleViolation::class, $message);

    foreach ([MovementType::AdjustmentOut, MovementType::Expired, MovementType::Damaged] as $type) {
        $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch->fresh(), $type, 1));
    }

    expect($batch->fresh()->quantity_remaining)->toBe(9)->and(StockMovement::count())->toBe(3);
});

test('Opening Stock creates one batch without supplier or purchase and one Adjustment In movement', function () {
    $movement = $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput(['manufacture_date' => '2026-01-10', 'notes' => 'Counted at go-live']));
    $batch = MedicineBatch::sole();

    expect($batch->only(['organization_id', 'branch_id', 'medicine_id', 'purchase_item_id', 'supplier_id', 'batch_number', 'quantity_received', 'quantity_remaining', 'purchase_cost']))->toBe([
        'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'medicine_id' => $this->medicine->id,
        'purchase_item_id' => null, 'supplier_id' => null, 'batch_number' => 'OPEN-1', 'quantity_received' => 50, 'quantity_remaining' => 50, 'purchase_cost' => '2500.50',
    ])
        ->and($batch->manufacture_date->toDateString())->toBe('2026-01-10')
        ->and($batch->expiry_date->toDateString())->toBe('2027-06-15')
        ->and($batch->received_date->toDateString())->toBe('2026-06-15')
        ->and(StockMovement::sole()->id)->toBe($movement->id)
        ->and($movement->movement_type)->toBe(MovementType::AdjustmentIn)
        ->and($movement->direction)->toBe(MovementDirection::In)
        ->and($movement->only(['medicine_batch_id', 'quantity', 'reference_type', 'reference_number', 'notes', 'user_id']))->toBe([
            'medicine_batch_id' => $batch->id, 'quantity' => 50, 'reference_type' => 'Adjustment', 'reference_number' => 'ADJ-2026-000001',
            'notes' => 'Opening Stock: Counted at go-live', 'user_id' => $this->admin->id,
        ]);
});

test('Opening Stock without a note stores the fixed reason only', function () {
    expect($this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput())->notes)->toBe('Opening Stock');
});

test('the lot rule holds for Opening Stock across branches and against depleted batches', function () {
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    stockBatch($this->medicine, $other, 0, '2027-03-01', ['batch_number' => 'LOT-7']);   // depleted, another branch

    expect(fn () => $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput(['batch_number' => 'lot-7', 'expiry_date' => '2027-06-15'])))
        ->toThrow(StockAdjustmentRuleViolation::class, PurchaseService::lotMessage('lot-7', 'Panadol', '2027-03-01'));

    // The same lot with the same expiry is a new row; the same number on another medicine is allowed.
    $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput(['batch_number' => 'LOT-7', 'expiry_date' => '2027-03-01']));
    $otherMedicine = Medicine::factory()->create(['organization_id' => $this->organization->id]);
    $this->service->recordOpeningStock($this->admin, $this->branch, $otherMedicine, openingInput(['batch_number' => 'LOT-7', 'expiry_date' => '2028-01-01']));

    expect(MedicineBatch::query()->where('batch_number', 'LOT-7')->count())->toBe(3)->and(StockMovement::count())->toBe(2);
});

test('the lot rule binds receiving to an Opening Stock lot too', function () {
    $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput(['batch_number' => 'SHARED', 'expiry_date' => '2027-06-15']));
    $draft = Purchase::factory()->withItems([[5, '10.00']])->create(['organization_id' => $this->organization->id, 'branch_id' => $this->branch->id]);
    $draft->items()->update(['medicine_id' => $this->medicine->id]);
    $item = $draft->items()->first();

    expect(fn () => app(PurchaseService::class)->receive($this->admin, $this->branch, $draft, receivePayload($draft, [$item->id => [['SHARED', 5, null, '2027-09-01']]])))
        ->toThrow(PurchaseRuleViolation::class, PurchaseService::lotMessage('SHARED', 'Panadol', '2027-06-15'));
});

test('Opening Stock field rules use the receiving messages; the unit cost must be above 0 with at most two decimals', function (array $input, string $field, string $message) {
    try {
        $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput($input));
        $this->fail('Opening Stock was not refused.');
    } catch (StockAdjustmentRuleViolation $violation) {
        expect($violation->field)->toBe($field)->and($violation->getMessage())->toBe($message);
    }

    expect(MedicineBatch::count())->toBe(0);
})->with([
    'no batch number' => [['batch_number' => '  '], 'batch_number', 'Every batch needs a number.'],
    'batch number 101' => [['batch_number' => str_repeat('x', 101)], 'batch_number', 'Batch number must not exceed 100 characters.'],
    'quantity 0' => [['quantity' => '0'], 'quantity', 'Batch quantity must be a whole number greater than zero.'],
    'quantity above the column' => [['quantity' => '4294967296'], 'quantity', 'Batch quantity must be a whole number greater than zero.'],
    'no expiry' => [['expiry_date' => ''], 'expiry_date', 'Every batch needs a future expiry date.'],
    'expiry today' => [['expiry_date' => '2026-06-15'], 'expiry_date', 'Every batch needs a future expiry date.'],
    'expiry after 2099' => [['expiry_date' => '2100-01-01'], 'expiry_date', 'Expiry date cannot be after 31 December 2099.'],
    'manufacture not a date' => [['manufacture_date' => '2026-02-30'], 'manufacture_date', 'Enter a valid manufacture date.'],
    'manufacture before 2000' => [['manufacture_date' => '1999-12-31'], 'manufacture_date', 'Manufacture date cannot be before 1 January 2000.'],
    'manufacture tomorrow' => [['manufacture_date' => '2026-06-16'], 'manufacture_date', 'Manufacture date cannot be in the future.'],
    'cost 0' => [['unit_cost' => '0'], 'unit_cost', StockAdjustmentFieldRules::COST_ZERO_MESSAGE],
    'cost 0.00' => [['unit_cost' => '0.00'], 'unit_cost', StockAdjustmentFieldRules::COST_ZERO_MESSAGE],
    'cost three decimals' => [['unit_cost' => '1.234'], 'unit_cost', StockAdjustmentFieldRules::COST_MESSAGE],
    'cost negative' => [['unit_cost' => '-5'], 'unit_cost', StockAdjustmentFieldRules::COST_MESSAGE],
    'cost too large' => [['unit_cost' => '10000000000000'], 'unit_cost', StockAdjustmentFieldRules::COST_MESSAGE],
    'cost with a comma' => [['unit_cost' => '2,500'], 'unit_cost', StockAdjustmentFieldRules::COST_MESSAGE],
]);

test('Opening Stock boundaries that are allowed', function (array $input, string $cost) {
    $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput($input));

    expect(MedicineBatch::sole()->purchase_cost)->toBe($cost);
})->with([
    'cost 0.01, expiry tomorrow' => [['unit_cost' => '0.01', 'expiry_date' => '2026-06-16'], '0.01'],
    'cost 1, expiry 31 Dec 2099' => [['unit_cost' => '1', 'expiry_date' => '2099-12-31'], '1.00'],
    'the largest cost' => [['unit_cost' => '9999999999999.99'], '9999999999999.99'],
    'manufacture today, 1 Jan 2000 would also do' => [['manufacture_date' => '2026-06-15', 'unit_cost' => '7.5'], '7.50'],
    'manufacture 1 Jan 2000' => [['manufacture_date' => '2000-01-01'], '2500.50'],
    'quantity at the column limit' => [['quantity' => '4294967295'], '2500.50'],
]);

test('when the movement insert fails, nothing survives: no batch, no quantity change, no movement', function () {
    $batch = adjustableBatch($this);
    StockMovement::creating(fn () => throw new RuntimeException('insert failed'));

    expect(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Damaged, 5)))->toThrow(RuntimeException::class)
        ->and(fn () => $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput()))->toThrow(RuntimeException::class)
        ->and($batch->fresh()->quantity_remaining)->toBe(12)
        ->and(MedicineBatch::count())->toBe(1)
        ->and(StockMovement::count())->toBe(0);
});

test('ADJ numbers run on per organization, one per action, never shared with PUR numbers', function () {
    $batch = adjustableBatch($this);
    $first = $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Damaged, 1));
    $second = $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, openingInput());
    $third = $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch->fresh(), MovementType::AdjustmentOut, 1));

    [$otherOrganization, $otherBranch] = organizationWithMainBranch();
    $otherAdmin = userWithRole('admin', $otherOrganization, $otherBranch);
    $otherMedicine = Medicine::factory()->create(['organization_id' => $otherOrganization->id]);
    $theirs = $this->service->recordOpeningStock($otherAdmin, $otherBranch, $otherMedicine, openingInput());

    expect([$first->reference_number, $second->reference_number, $third->reference_number])->toBe(['ADJ-2026-000001', 'ADJ-2026-000002', 'ADJ-2026-000003'])
        ->and($theirs->reference_number)->toBe('ADJ-2026-000001')
        ->and(app(ReferenceNumberService::class)->next($this->organization->id, ReferenceType::Purchase))->toBe('PUR-2026-000001');
});

test('the locking-read guard refuses a number that is already used, and nothing is saved', function () {
    $batch = adjustableBatch($this);
    StockMovement::factory()->create(['medicine_batch_id' => $batch->id, 'reference_number' => 'ADJ-2026-000004']);
    $this->app->instance(ReferenceNumberService::class, new class extends ReferenceNumberService
    {
        public function next(int $organizationId, ReferenceType $type, ?Carbon $at = null): string
        {
            return 'ADJ-2026-000004';   // as if the snapshot had missed the movement above
        }
    });

    expect(fn () => app(StockAdjustmentService::class)->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Damaged, 1)))
        ->toThrow(StockAdjustmentRuleViolation::class, StockAdjustmentService::NUMBER_MESSAGE)
        ->and($batch->fresh()->quantity_remaining)->toBe(12)->and(StockMovement::count())->toBe(1);
});

test('injected ownership, direction, user and reference values change nothing', function () {
    $batch = adjustableBatch($this);
    $other = organizationWithMainBranch()[0];

    $movement = $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::AdjustmentOut, 2, [
        'organization_id' => $other->id, 'branch_id' => 999, 'medicine_id' => 999, 'direction' => 'IN', 'user_id' => 999,
        'reference_number' => 'ADJ-2026-999999', 'reference_type' => 'Purchase', 'movement_type' => 'ADJUSTMENT_IN', 'quantity_remaining' => 500,
    ]))->fresh();

    expect($movement->organization_id)->toBe($this->organization->id)->and($movement->branch_id)->toBe($this->branch->id)
        ->and($movement->direction)->toBe(MovementDirection::Out)->and($movement->user_id)->toBe($this->admin->id)
        ->and($movement->reference_number)->toBe('ADJ-2026-000001')->and($movement->reference_type)->toBe('Adjustment')
        ->and($batch->fresh()->quantity_remaining)->toBe(10);
});

test('bad shapes never cause a server error', function (array $input) {
    $batch = adjustableBatch($this);

    expect(fn () => $this->service->adjust($this->admin, $this->branch, $this->medicine, [...adjustInput($batch, MovementType::Damaged, 1), ...$input]))->toThrow(StockAdjustmentRuleViolation::class)
        ->and(fn () => $this->service->recordOpeningStock($this->admin, $this->branch, $this->medicine, [...openingInput(), ...$input]))->toThrow(StockAdjustmentRuleViolation::class);
})->with([
    'nested arrays' => [['type' => ['x'], 'batch_id' => ['1'], 'quantity' => [['1']], 'batch_number' => ['a'], 'unit_cost' => ['1']]],
    'missing keys' => [['type' => null, 'batch_id' => null, 'quantity' => null, 'expiry_date' => null]],
    'huge numbers' => [['batch_id' => str_repeat('9', 40), 'quantity' => str_repeat('9', 40)]],
    'invalid UTF-8' => [['quantity' => "\xFF", 'notes' => "\xFF\xFE", 'batch_number' => '', 'reason' => "\xC3"]],
]);

test('invalid UTF-8 in a note is replaced, not refused', function () {
    $batch = adjustableBatch($this);

    $movement = $this->service->adjust($this->admin, $this->branch, $this->medicine, adjustInput($batch, MovementType::Damaged, 1, ['notes' => "Broken \xFF lid"]));

    expect(mb_check_encoding($movement->fresh()->notes, 'UTF-8'))->toBeTrue()->and($movement->notes)->toStartWith('Broken');
});
