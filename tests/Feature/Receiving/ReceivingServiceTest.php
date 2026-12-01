<?php

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Exceptions\PurchaseRuleViolation;
use App\Models\Branch;
use App\Models\MedicineBatch;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Services\PurchaseService;
use App\Support\ReceivingFieldRules;
use Database\Factories\RoleFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Nothing about stock or the purchase changed. */
function expectNothingReceived(Purchase $purchase): void
{
    $fresh = $purchase->fresh();

    expect(MedicineBatch::count())->toBe(0)
        ->and(StockMovement::count())->toBe(0)
        ->and($fresh->status)->toBe($purchase->status)
        ->and($fresh->received_by)->toBe($purchase->received_by)
        ->and($fresh->received_at?->toIso8601String())->toBe($purchase->received_at?->toIso8601String())
        ->and($fresh->items()->sum('quantity_received'))->toEqual(0);
}

test('a receive creates exactly one batch and one movement per row with every column right, then marks the purchase Received', function (string $role) {
    $this->travelTo(Carbon::parse('2026-06-15 21:30:00'));   // Africa/Kampala: still the 15th
    [$user, $organization, $branch] = signedInAs($role);
    $purchase = draftToReceive($organization, $branch, [10, 4]);
    [$first, $second] = $purchase->items->all();

    $payload = receivePayload($purchase, [
        $first->id => [['  A-100 ', '6', '', '2027-01-31'], ['A-200', '4', '2026-01-10', '2027-03-31']],
        $second->id => [['B-1', '4', '2026-06-15', '2026-06-16']],
    ]);

    $received = app(PurchaseService::class)->receive($user, $branch, $purchase, $payload);

    $batches = MedicineBatch::orderBy('id')->get();
    $movements = StockMovement::orderBy('id')->get();

    expect($batches)->toHaveCount(3)->and($movements)->toHaveCount(3);

    expect($batches->map(fn (MedicineBatch $batch) => [
        $batch->organization_id, $batch->branch_id, $batch->medicine_id, $batch->purchase_item_id, $batch->supplier_id, $batch->batch_number,
        $batch->quantity_received, $batch->quantity_remaining, $batch->purchase_cost, $batch->manufacture_date?->toDateString(),
        $batch->expiry_date->toDateString(), $batch->received_date->toDateString(),
    ])->all())->toBe([
        [$organization->id, $branch->id, $first->medicine_id, $first->id, $purchase->supplier_id, 'A-100', 6, 6, '1000.50', null, '2027-01-31', '2026-06-15'],
        [$organization->id, $branch->id, $first->medicine_id, $first->id, $purchase->supplier_id, 'A-200', 4, 4, '1000.50', '2026-01-10', '2027-03-31', '2026-06-15'],
        [$organization->id, $branch->id, $second->medicine_id, $second->id, $purchase->supplier_id, 'B-1', 4, 4, '1000.50', '2026-06-15', '2026-06-16', '2026-06-15'],
    ]);

    foreach ($movements as $index => $movement) {
        $batch = $batches[$index];

        expect($movement->organization_id)->toBe($organization->id)
            ->and($movement->branch_id)->toBe($branch->id)
            ->and($movement->medicine_id)->toBe($batch->medicine_id)
            ->and($movement->medicine_batch_id)->toBe($batch->id)
            ->and($movement->user_id)->toBe($user->id)
            ->and($movement->movement_type)->toBe(MovementType::PurchaseReceipt)
            ->and($movement->direction)->toBe(MovementDirection::In)
            ->and($movement->quantity)->toBe($batch->quantity_received)
            ->and($movement->reference_type)->toBe('Purchase')
            ->and($movement->reference_id)->toBe($purchase->id)
            ->and($movement->reference_number)->toBe($purchase->purchase_reference)
            ->and($movement->notes)->toBe('Stock received through controlled purchase receiving.')
            ->and($movement->occurred_at->toDateTimeString())->toBe('2026-06-15 21:30:00');
    }

    $fresh = $purchase->fresh();

    expect($received->id)->toBe($purchase->id)
        ->and($fresh->status)->toBe(PurchaseStatus::Received)
        ->and($fresh->received_by)->toBe($user->id)
        ->and($fresh->received_at->toDateTimeString())->toBe('2026-06-15 21:30:00')
        ->and($fresh->branch_id)->toBe($branch->id)
        ->and($fresh->items->pluck('quantity_received')->all())->toBe([10, 4])
        // The item's own batch columns stay empty: the batch facts live on medicine_batches only (plan D17).
        ->and($fresh->items->pluck('batch_number')->filter()->all())->toBe([])
        ->and($fresh->items->pluck('expiry_date')->filter()->all())->toBe([]);
})->with(['admin', 'pharmacist']);

test('the policy lets the administrator and the pharmacist receive, never the cashier or another organization', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $purchase = draftToReceive($organization, $branch, [1]);
    $foreign = Purchase::factory()->create();

    expect(userWithRole('admin', $organization, $branch)->can('receive', $purchase))->toBeTrue()
        ->and(userWithRole('pharmacist', $organization, $branch)->can('receive', $purchase))->toBeTrue()
        ->and(userWithRole('cashier', $organization, $branch)->can('receive', $purchase))->toBeFalse()
        ->and(userWithRole('admin', $organization, $branch)->can('receive', $foreign))->toBeFalse();
});

test('a receive never changes the medicine price or the purchase money', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [3]);
    $medicine = $purchase->items->first()->medicine;

    app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase));

    expect($medicine->fresh()->selling_price)->toBe($medicine->selling_price)
        ->and($purchase->fresh()->total_amount)->toBe($purchase->total_amount)
        ->and($purchase->fresh()->items->first()->unit_cost)->toBe('1000.50');
});

test('the same lot with the same expiry is allowed and becomes its own batch row', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $item = $purchase->items->first();
    MedicineBatch::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'medicine_id' => $item->medicine_id, 'batch_number' => 'LOT-7', 'expiry_date' => '2027-05-31']);

    app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase, [$item->id => [['lot-7', 5, null, '2027-05-31']]]));

    expect(MedicineBatch::where('medicine_id', $item->medicine_id)->count())->toBe(2);
});

test('the same medicine and batch number with a different expiry is refused, in any branch, ignoring case', function (bool $otherBranch) {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $item = $purchase->items->first();
    $batchBranch = $otherBranch ? Branch::factory()->create(['organization_id' => $organization->id]) : $branch;
    MedicineBatch::factory()->create(['organization_id' => $organization->id, 'branch_id' => $batchBranch->id, 'medicine_id' => $item->medicine_id, 'batch_number' => 'LOT-7', 'expiry_date' => '2027-05-31']);

    $receive = fn () => app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase, [$item->id => [['lot-7', 5, null, '2027-06-30']]]));

    expect($receive)->toThrow(PurchaseRuleViolation::class, 'Batch lot-7 of '.$item->medicine->name.' was received before with expiry date 31 May 2027. Check the expiry date or the batch number.');
    expect(MedicineBatch::count())->toBe(1)->and(StockMovement::count())->toBe(0)->and($purchase->fresh()->status)->toBe(PurchaseStatus::Draft);
})->with(['same branch' => false, 'another branch' => true]);

test('the same batch number on another medicine is allowed, and another organization\'s batches never count', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $item = $purchase->items->first();
    MedicineBatch::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'batch_number' => 'LOT-7', 'expiry_date' => '2027-05-31']);
    MedicineBatch::factory()->create(['batch_number' => 'LOT-7', 'expiry_date' => '2027-05-31']);

    app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase, [$item->id => [['LOT-7', 5, null, '2028-01-31']]]));

    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Received);
});

test('a medicine deactivated since the Draft was made refuses the whole receive', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5, 2]);
    $medicine = $purchase->items->last()->medicine;
    $medicine->forceFill(['status' => RecordStatus::Inactive])->save();

    expect(fn () => app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase)))
        ->toThrow(PurchaseRuleViolation::class, $medicine->name.' is inactive and cannot be received. Ask an Administrator to reactivate it or to remove it from this Draft.');

    expectNothingReceived($purchase);
});

test('an inactive supplier does not block receiving', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $purchase->supplier->forceFill(['status' => RecordStatus::Inactive])->save();

    app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase));

    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Received)->and(MedicineBatch::first()->supplier_id)->toBe($purchase->supplier_id);
});

test('a second receive, or a receive of a cancelled purchase, is refused and changes nothing', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $service = app(PurchaseService::class);
    $service->receive($admin, $branch, $purchase, receivePayload($purchase));
    $snapshot = [MedicineBatch::count(), StockMovement::count(), $purchase->fresh()->received_at->toIso8601String()];

    expect(fn () => $service->receive($admin, $branch, $purchase, receivePayload($purchase)))->toThrow(PurchaseRuleViolation::class, 'This purchase is not eligible for stock receiving.');
    expect([MedicineBatch::count(), StockMovement::count(), $purchase->fresh()->received_at->toIso8601String()])->toBe($snapshot);

    $cancelled = draftToReceive($organization, $branch, [5]);
    $service->cancel($admin, $branch, $cancelled);

    expect(fn () => $service->receive($admin, $branch, $cancelled, receivePayload($cancelled)))->toThrow(PurchaseRuleViolation::class, 'not eligible');
    expect(MedicineBatch::count())->toBe($snapshot[0])->and($cancelled->fresh()->status)->toBe(PurchaseStatus::Cancelled);
});

test('a Received purchase can never be edited or cancelled', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $service = app(PurchaseService::class);
    $service->receive($admin, $branch, $purchase, receivePayload($purchase));
    $received = $purchase->fresh();
    $header = ['supplier_id' => $received->supplier_id, 'supplier_invoice_number' => null, 'purchase_date' => now()->toDateString(), 'notes' => 'changed'];
    $items = [['medicine_id' => $received->items->first()->medicine_id, 'quantity' => 9, 'unit_cost' => '1.00']];

    expect(fn () => $service->update($admin, $branch, $received, $header, $items, $received->updated_at->getTimestamp()))->toThrow(PurchaseRuleViolation::class, PurchaseService::NOT_DRAFT_MESSAGE)
        ->and(fn () => $service->cancel($admin, $branch, $received))->toThrow(PurchaseRuleViolation::class, PurchaseService::CANCEL_NOT_DRAFT_MESSAGE);

    $after = $purchase->fresh();
    expect($after->status)->toBe(PurchaseStatus::Received)->and($after->notes)->toBe($received->notes)
        ->and($after->items->pluck('id')->all())->toBe($received->items->pluck('id')->all());
});

test('a form opened before ANY edit of the Draft is stale, even an edit of the notes only', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $payload = receivePayload($purchase);
    $service = app(PurchaseService::class);

    $this->travel(5)->minutes();
    $header = ['supplier_id' => $purchase->supplier_id, 'supplier_invoice_number' => null, 'purchase_date' => now()->toDateString(), 'notes' => 'Only the notes changed'];
    $items = $purchase->items->map(fn ($item) => ['medicine_id' => $item->medicine_id, 'quantity' => $item->quantity_ordered, 'unit_cost' => $item->unit_cost])->all();
    $service->update($admin, $branch, $purchase, $header, $items, $purchase->fresh()->updated_at->getTimestamp());

    expect(fn () => $service->receive($admin, $branch, $purchase, $payload))->toThrow(PurchaseRuleViolation::class, ReceivingFieldRules::STALE_MESSAGE);
    expectNothingReceived($purchase->fresh());
});

test('the service checks the rows again on its own: a wrong total or a forged item key saves nothing', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $item = $purchase->items->first();
    $service = app(PurchaseService::class);

    expect(fn () => $service->receive($admin, $branch, $purchase, receivePayload($purchase, [$item->id => [['X', 4, null, '2030-01-01']]])))
        ->toThrow(PurchaseRuleViolation::class, 'Batch quantities must total exactly 5.');

    $forged = receivePayload($purchase);
    $forged['items'][$item->id + 1000] = $forged['items'][$item->id];

    expect(fn () => $service->receive($admin, $branch, $purchase, $forged))->toThrow(PurchaseRuleViolation::class, ReceivingFieldRules::STALE_MESSAGE);
    expectNothingReceived($purchase);
});

test('the branch must still be active, and a purchase of another branch is refused', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $service = app(PurchaseService::class);

    expect(fn () => $service->receive($admin, $other, $purchase, receivePayload($purchase)))->toThrow(PurchaseRuleViolation::class, PurchaseService::OTHER_BRANCH_MESSAGE);

    $branch->forceFill(['status' => RecordStatus::Inactive])->save();

    expect(fn () => $service->receive($admin, $branch, $purchase, receivePayload($purchase)))->toThrow(PurchaseRuleViolation::class, PurchaseService::BRANCH_INACTIVE_MESSAGE);
    expectNothingReceived($purchase);
});

test('the acting user must still be active, in the same role and, for a pharmacist, in the purchase branch', function (string $role, string $change) {
    [$user, $organization, $branch] = signedInAs($role);
    $purchase = draftToReceive($organization, $branch, [5]);
    $user->loadMissing('role');   // the request had loaded it: the stale copy below keeps the old role

    match ($change) {
        'deactivated' => $user->newQuery()->whereKey($user->id)->update(['status' => RecordStatus::Inactive->value]),
        'role changed' => $user->newQuery()->whereKey($user->id)->update(['role_id' => RoleFactory::findOrCreate(RoleCode::Cashier)->id]),
        'reassigned' => $user->newQuery()->whereKey($user->id)->update(['branch_id' => Branch::factory()->create(['organization_id' => $organization->id])->id]),
    };

    expect(fn () => app(PurchaseService::class)->receive($user, $branch, $purchase, receivePayload($purchase)))->toThrow(AuthorizationException::class);
    expectNothingReceived($purchase);
})->with([
    ['admin', 'deactivated'], ['admin', 'role changed'], ['pharmacist', 'deactivated'], ['pharmacist', 'role changed'], ['pharmacist', 'reassigned'],
]);

test('an administrator is never refused for their own assigned branch', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $admin->newQuery()->whereKey($admin->id)->update(['branch_id' => null]);

    app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase));

    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Received);
});

test('a failure on the last batch rolls everything back: no batch, movement, quantity or status change survives', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5, 2]);
    [$first, $last] = $purchase->items->all();

    MedicineBatch::creating(function (MedicineBatch $batch): void {
        if ($batch->batch_number === 'FAIL-LAST') {
            throw new RuntimeException('simulated failure');
        }
    });

    $payload = receivePayload($purchase, [$first->id => [['OK-1', 3, null, '2030-01-01'], ['OK-2', 2, null, '2030-01-01']], $last->id => [['FAIL-LAST', 2, null, '2030-01-01']]]);

    expect(fn () => app(PurchaseService::class)->receive($admin, $branch, $purchase, $payload))->toThrow(RuntimeException::class, 'simulated failure');
    expectNothingReceived($purchase);
});

test('receive locks the branch FIRST, then the user, the organization, the purchase, its items, the supplier and the medicines, and reads batches only after the last lock', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5, 2]);
    $admin->loadMissing('role');
    $payload = receivePayload($purchase);
    $service = app(PurchaseService::class);

    $statements = statementsOf(fn () => $service->receive($admin, $branch, $purchase, $payload));

    expect($statements[0])->toContain('from `branches`')->toContain('`id` = ?')->toEndWith('lock in share mode');

    $medicines = statementPosition($statements, 'from `medicines`', 'for update');
    $order = [
        statementPosition($statements, 'from `branches`', 'lock in share mode'),
        statementPosition($statements, 'from `users`', 'lock in share mode'),
        statementPosition($statements, 'from `organizations`', 'lock in share mode'),
        statementPosition($statements, 'from `purchases`', 'for update'),
        statementPosition($statements, 'from `purchase_items`', 'for update'),
        statementPosition($statements, 'from `suppliers`', 'lock in share mode'),
        $medicines,
        statementPosition($statements, 'from `medicine_batches`'),
        statementPosition($statements, 'insert into `medicine_batches`'),
        statementPosition($statements, 'insert into `stock_movements`'),
        statementPosition($statements, 'update `purchase_items`'),
        statementPosition($statements, 'update `purchases`'),
    ];

    expect($order)->each->not->toBeNull()->and($order)->toBe(collect($order)->sort()->values()->all());
    expect($statements[$medicines])->toContain('order by `id` asc');

    // Nothing but locking reads comes before the last lock (REPEATABLE READ takes its snapshot at the first plain read).
    foreach (array_slice($statements, 0, $medicines + 1) as $sql) {
        expect($sql)->toMatch('/(for update|lock in share mode)$/');
    }
});

test('receiving runs inside one transaction that the caller does not have to open', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $levels = [];
    MedicineBatch::creating(function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    });

    app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase));

    // RefreshDatabase holds level 1; the receive adds its own.
    expect($levels)->toBe([2]);
});
