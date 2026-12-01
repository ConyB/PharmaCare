<?php

use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Exceptions\PurchaseRuleViolation;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Services\PurchaseService;
use Illuminate\Auth\Access\AuthorizationException;

test('the administrator cancels a Draft: it is kept, with its items and totals, and only the status changes', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = Purchase::factory()->withItems([[2, '1000'], [1, '500.50']])->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'created_by' => $admin->id]);
    $before = $purchase->fresh()->only(['purchase_reference', 'branch_id', 'supplier_id', 'created_by', 'total_amount', 'subtotal', 'purchase_date']);

    $this->patch(route('purchases.cancel', $purchase))
        ->assertRedirect(route('purchases.show', $purchase))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Purchase cancelled successfully.']);

    $fresh = $purchase->fresh();
    expect($fresh->status)->toBe(PurchaseStatus::Cancelled)
        ->and($fresh->only(['purchase_reference', 'branch_id', 'supplier_id', 'created_by', 'total_amount', 'subtotal', 'purchase_date']))->toEqual($before)
        ->and(PurchaseItem::where('purchase_id', $purchase->id)->count())->toBe(2)
        ->and($fresh->received_by)->toBeNull();
});

test('cancelling twice is safe: an info toast and nothing changes', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = Purchase::factory()->cancelled()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);
    $stamp = $purchase->fresh()->updated_at;

    $this->travelTo(now()->addMinutes(5));
    $this->patch(route('purchases.cancel', $purchase))
        ->assertRedirect(route('purchases.show', $purchase))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This purchase is already cancelled.']);

    expect($purchase->fresh()->updated_at->equalTo($stamp))->toBeTrue();
});

test('a received purchase cannot be cancelled', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = Purchase::factory()->received()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);

    $this->patch(route('purchases.cancel', $purchase))
        ->assertRedirect(route('purchases.show', $purchase))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => PurchaseService::CANCEL_NOT_DRAFT_MESSAGE]);

    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Received);
});

test('a cancelled purchase shows the danger badge and the note, and offers no Edit, Cancel or Receive', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = Purchase::factory()->withItems()->cancelled()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);

    $html = $this->get(route('purchases.show', $purchase))->assertOk()->getContent();

    expect($html)->toContain('<span class="badge-status danger">Cancelled</span>')
        ->toContain('This purchase was cancelled. No stock was received.')
        ->not->toContain('Edit Draft')
        ->not->toContain('Cancel Draft')
        ->not->toContain(route('purchases.receive', $purchase));

    $this->get(route('purchases.edit', $purchase))->assertRedirect(route('purchases.show', $purchase));
    $this->get(route('purchases.index', ['status' => 'Cancelled']))->assertSee($purchase->purchase_reference);
});

test('only the administrator sees Cancel Draft, only on a Draft, asking for confirmation first', function () {
    [, $organization, $branch] = signedInAs('admin');
    $draft = makePurchase($organization, $branch);

    $html = $this->get(route('purchases.show', $draft))->getContent();

    expect($html)->toContain('data-confirm-title="Cancel this Draft purchase?"')
        ->toContain('data-confirm-label="Cancel Draft"')
        ->toContain('action="'.route('purchases.cancel', $draft).'"')
        ->toContain('name="_method" value="PATCH"');
});

test('the pharmacist and the cashier cannot cancel and see no button', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $purchase = makePurchase($organization, $branch);

    $this->patch(route('purchases.cancel', $purchase))->assertForbidden();
    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Draft);

    if ($role === 'pharmacist') {
        $this->get(route('purchases.show', $purchase))->assertDontSee('Cancel Draft');
    }
})->with(['pharmacist', 'cashier']);

test('a guest is sent to sign in', function () {
    $purchase = Purchase::factory()->create();

    $this->patch(route('purchases.cancel', $purchase))->assertRedirect(route('login'));
});

test('another organizations purchase cannot be cancelled: 404', function () {
    signedInAs('admin');
    $foreign = Purchase::factory()->create();

    $this->patch(route('purchases.cancel', $foreign))->assertNotFound();
    expect($foreign->fresh()->status)->toBe(PurchaseStatus::Draft);
});

test('a purchase of another branch cannot be cancelled and nothing about it is shown', function () {
    [, $organization] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $purchase = makePurchase($organization, $other, ['purchase_reference' => 'PUR-2026-000077']);

    $response = $this->patch(route('purchases.cancel', $purchase))->assertNotFound()->assertSee('This purchase belongs to another branch.');

    expect($response->getContent())->not->toContain('PUR-2026-000077')
        ->and($purchase->fresh()->status)->toBe(PurchaseStatus::Draft);
});

test('a stale page from another branch cannot cancel after the branch was switched', function () {
    [, $organization, $main] = signedInAs('admin');
    $purchase = makePurchase($organization, $main);
    $second = Branch::factory()->create(['organization_id' => $organization->id]);

    $this->post(route('branch-context.update'), ['branch_id' => $second->id]);
    $this->patch(route('purchases.cancel', $purchase))->assertNotFound();

    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Draft);
});

test('the service refuses a cancel when the branch is no longer active or the actor may no longer act', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = makePurchase($organization, $branch, ['created_by' => $admin->id]);
    $service = app(PurchaseService::class);

    $branch->forceFill(['status' => RecordStatus::Inactive])->save();
    expect(fn () => $service->cancel($admin, $branch, $purchase))->toThrow(PurchaseRuleViolation::class, 'no longer active');

    $branch->forceFill(['status' => RecordStatus::Active])->save();
    $admin->newQuery()->whereKey($admin->id)->update(['status' => RecordStatus::Inactive->value]);
    expect(fn () => $service->cancel($admin, $branch, $purchase))->toThrow(AuthorizationException::class);

    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Draft);
});

test('cancel locks the branch row first and reads nothing plain before the purchase row is locked', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = makePurchase($organization, $branch, ['created_by' => $admin->id]);

    $statements = statementsOf(fn () => app(PurchaseService::class)->cancel($admin, $branch, $purchase));

    $lock = statementPosition($statements, 'from `purchases`', 'for update');

    expect($statements[0])->toContain('from `branches`')->toEndWith('lock in share mode')
        ->and($lock)->not->toBeNull()
        ->and(statementPosition($statements, 'from `users`', 'lock in share mode'))->toBeLessThan($lock)
        ->and(statementPosition($statements, 'from `organizations`', 'lock in share mode'))->toBeLessThan($lock);

    foreach (array_slice($statements, 0, $lock + 1) as $sql) {
        expect($sql)->toMatch('/(for update|lock in share mode)$/');
    }
});
