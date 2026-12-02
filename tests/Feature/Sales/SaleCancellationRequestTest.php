<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\SaleCheckoutService;
use App\Services\StockAdjustmentService;
use App\Support\Money;
use Database\Factories\RoleFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/**
 * A real sale of 3 units (UGX 1,000 each) by a Cashier of $branch, taken from one batch received with 10.
 *
 * @return array{0: Sale, 1: MedicineBatch}
 */
function cancellableSale(Organization $organization, Branch $branch): array
{
    $medicine = saleMedicine($organization, '1000.00', ['name' => 'Cetirizine', 'strength' => '10mg']);
    $batch = stockBatch($medicine, $branch, 10, '2026-12-01', ['batch_number' => 'CET-1', 'quantity_received' => 10]);
    $cashier = userWithRole('cashier', $organization, $branch);
    $sale = app(SaleCheckoutService::class)->checkout($cashier, $branch, salePayload($branch, [[$medicine, 3]]));

    return [$sale->fresh(), $batch];
}

/** The Cancel Sale modal body as the page posts it. */
function cancelPayload(array $overrides = []): array
{
    return ['_modal' => 'sale-cancel', 'reason' => 'Duplicate sale', 'note' => '', 'form_complete' => '1', ...$overrides];
}

test('the Administrator sees Cancel Sale on a Completed sale of today, and the modal with every element', function () {
    [, $organization, $branch] = signedInAs('admin');
    [$sale] = cancellableSale($organization, $branch);

    $html = $this->get(route('sales.show', $sale))->assertOk()->getContent();

    expect($html)->toMatch('/data-modal-open="sale-cancel"\s+class="btn btn-outline-danger"><i data-lucide="ban" aria-hidden="true"><\/i>Cancel Sale<\/button>/')
        ->toContain('Cancel Sale '.$sale->sale_reference.'?')
        ->toContain('action="'.route('sales.cancel', $sale).'"')
        ->toContain('<input type="hidden" name="_method" value="PATCH">')
        ->toContain('This returns every unit to the batches it was sold from, voids receipt '.$sale->receipt->receipt_number.' and cannot be undone.')
        ->toContain('1 item · 3 units · '.Money::ugx('3000.00'))
        ->toContain('Required when the reason is Other.')
        ->toContain('<button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Keep Sale</button>')
        ->toContain('<button type="submit" class="btn btn-danger">Cancel Sale</button>')
        ->not->toContain('Only a sale made today can be cancelled.')
        // The four reasons in order, and form_complete is the form's last field.
        ->and($html)->toMatch('/Choose a reason.*Wrong item or quantity.*Duplicate sale.*Payment not received.*>Other</s')
        ->and($html)->toMatch('/name="note".*name="form_complete" value="1"[^>]*>\s*<\/div>\s*<div class="modal-footer">/s');
});

test('a sale of an earlier day shows the button disabled with the reason, and no modal', function () {
    [, $organization, $branch] = signedInAs('admin');
    [$sale] = cancellableSale($organization, $branch);
    $this->travelTo(Carbon::parse('2026-06-16 08:00:00'));

    $this->get(route('sales.show', $sale))
        ->assertSee('<button class="btn btn-outline-danger" type="button" disabled aria-describedby="saleCancelUnavailable">', false)
        ->assertSee('<p class="form-text w-100 text-end m-0" id="saleCancelUnavailable">Only a sale made today can be cancelled.</p>', false)
        ->assertDontSee('data-modal-open="sale-cancel"', false)
        ->assertDontSee('id="sale-cancel"', false);
});

test('a Cancelled sale has no Cancel Sale button and no modal', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $sale = Sale::factory()->cancelled()->withReceipt()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);

    $this->get(route('sales.show', $sale))->assertOk()
        ->assertDontSee('data-modal-open="sale-cancel"', false)
        ->assertDontSee('id="sale-cancel"', false)
        ->assertDontSee('Only a sale made today can be cancelled.');
});

test('the Pharmacist and the Cashier get no button or modal, and a 403 on the cancellation before any lookup', function (string $role) {
    [$user, $organization, $branch] = signedInAs($role);
    [$sale, $batch] = cancellableSale($organization, $branch);
    $own = $role === 'cashier' ? Sale::factory()->withReceipt()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $user->id]) : $sale;

    $this->get(route('sales.show', $own))->assertOk()
        ->assertDontSee('data-modal-open="sale-cancel"', false)->assertDontSee('id="sale-cancel"', false)->assertDontSee('Cancel Sale');

    $this->patch(route('sales.cancel', $own), cancelPayload())->assertForbidden();
    $this->patch(route('sales.cancel', $sale), cancelPayload())->assertForbidden();
    $this->patch('/sales/999999999/cancel', cancelPayload())->assertForbidden();

    expect($sale->fresh()->status)->toBe(SaleStatus::Completed)->and($batch->fresh()->quantity_remaining)->toBe(7);
})->with(['pharmacist', 'cashier']);

test('a guest is sent to sign in and an inactive Administrator is signed out; nothing changes', function () {
    [$organization, $branch] = organizationWithMainBranch();
    [$sale, $batch] = cancellableSale($organization, $branch);

    $this->patch(route('sales.cancel', $sale), cancelPayload())->assertRedirect(route('login'));

    $this->actingAs(userWithRole('admin', $organization, null, ['status' => RecordStatus::Inactive]));
    $this->patch(route('sales.cancel', $sale), cancelPayload())->assertRedirect(route('login'));
    $this->assertGuest();

    expect($sale->fresh()->status)->toBe(SaleStatus::Completed)->and($batch->fresh()->quantity_remaining)->toBe(7);
});

test('another organization\'s sale is a 404', function () {
    signedInAs('admin');
    [$organization, $branch] = organizationWithMainBranch();
    [$foreign, $batch] = cancellableSale($organization, $branch);

    $this->patch(route('sales.cancel', $foreign), cancelPayload())->assertNotFound();

    expect($foreign->fresh()->status)->toBe(SaleStatus::Completed)->and($batch->fresh()->quantity_remaining)->toBe(7);
});

test('another branch\'s sale gets the SaleBranchGuard page, before the fields are even checked, and nothing changes', function (array $payload) {
    [, $organization] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    [$sale, $batch] = cancellableSale($organization, $other);

    $this->patch(route('sales.cancel', $sale), $payload)->assertNotFound()
        ->assertSee('This sale belongs to another branch. Switch branch context to view it.')
        ->assertDontSee($sale->sale_reference);

    expect($sale->fresh()->status)->toBe(SaleStatus::Completed)->and($batch->fresh()->quantity_remaining)->toBe(7);
})->with([
    'a valid form' => [cancelPayload()],
    'an empty form' => [[]],
]);

test('the Administrator cancels: Post/Redirect/Get to Sale Details with the success toast, the stock is back', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    [$sale, $batch] = cancellableSale($organization, $branch);

    $this->from(route('sales.show', $sale))->patch(route('sales.cancel', $sale), cancelPayload(['reason' => 'Other', 'note' => 'Customer left before paying']))
        ->assertRedirect(route('sales.show', $sale))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Sale cancelled. Stock returned to its batches.']);

    $fresh = $sale->fresh();
    expect($fresh->status)->toBe(SaleStatus::Cancelled)
        ->and($fresh->cancelled_by)->toBe($admin->id)
        ->and($fresh->cancellation_note)->toBe('Customer left before paying')
        ->and($batch->fresh()->quantity_remaining)->toBe(10);
});

test('a bad form never causes a server error: the modal reopens with the message and nothing changes', function (array $payload, string $field, string $message) {
    [, $organization, $branch] = signedInAs('admin');
    [$sale, $batch] = cancellableSale($organization, $branch);

    $this->from(route('sales.show', $sale))->patch(route('sales.cancel', $sale), cancelPayload($payload))
        ->assertRedirect(route('sales.show', $sale))
        ->assertSessionHasErrors([$field => $message])
        ->assertSessionHasInput('_modal', 'sale-cancel');

    expect($sale->fresh()->status)->toBe(SaleStatus::Completed)->and($batch->fresh()->quantity_remaining)->toBe(7)
        ->and(StockMovement::query()->where('movement_type', 'SALE_CANCELLED')->count())->toBe(0);
})->with([
    'no reason' => [['reason' => ''], 'reason', 'Choose a reason.'],
    'reason missing entirely' => [['reason' => null], 'reason', 'Choose a reason.'],
    'unknown reason' => [['reason' => 'Changed my mind'], 'reason', 'Choose a reason.'],
    'reason as an array' => [['reason' => ['Other']], 'reason', 'Choose a reason.'],
    'reason as a nested array' => [['reason' => [['Other']]], 'reason', 'Choose a reason.'],
    'Other without a note' => [['reason' => 'Other', 'note' => '   '], 'note', 'Add a note explaining this change.'],
    'a note of 1,001 characters' => [['note' => str_repeat('n', 1001)], 'note', 'Note must not exceed 1000 characters.'],
    'a huge note' => [['note' => str_repeat('n', 200000)], 'note', 'Note must not exceed 1000 characters.'],
    'note as an array' => [['note' => ['a' => ['b']]], 'note', 'Note must not exceed 1000 characters.'],
    'no form_complete' => [['form_complete' => null], 'form', 'The form was not received completely. Nothing was changed. Try again.'],
    'form_complete as an array' => [['form_complete' => ['1']], 'form', 'The form was not received completely. Nothing was changed. Try again.'],
]);

test('the page reopens the modal after a refused cancellation, with the reason kept and the message shown', function () {
    [, $organization, $branch] = signedInAs('admin');
    [$sale] = cancellableSale($organization, $branch);

    $this->from(route('sales.show', $sale))->patch(route('sales.cancel', $sale), cancelPayload(['reason' => 'Other', 'note' => '']));

    $html = $this->get(route('sales.show', $sale))->getContent();

    expect($html)->toContain('id="sale-cancel" tabindex="-1" aria-labelledby="sale-cancel-title" aria-hidden="true" data-form-modal  data-reopen')
        ->toContain('Add a note explaining this change.')
        ->toMatch('/<option value="Other"\s+selected/');
});

test('invalid UTF-8 in the note is replaced, never a server error', function () {
    [, $organization, $branch] = signedInAs('admin');
    [$sale] = cancellableSale($organization, $branch);

    $this->patch(route('sales.cancel', $sale), cancelPayload(['reason' => 'Other', 'note' => "Bad \xFF byte"]))->assertRedirect(route('sales.show', $sale));

    expect($sale->fresh()->cancellation_note)->toBe('Bad ? byte');
});

test('injected status, organization, branch, user, time, quantity, batch and reference values are ignored', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    [$sale, $batch] = cancellableSale($organization, $branch);
    $intruder = userWithRole('admin', $organization, null);
    $otherBatch = stockBatch($batch->medicine, $branch, 1, '2026-12-01', ['quantity_received' => 50]);

    $this->patch(route('sales.cancel', $sale), cancelPayload([
        'status' => 'Completed', 'organization_id' => '999', 'branch_id' => (string) Branch::factory()->create()->id,
        'user_id' => (string) $intruder->id, 'cancelled_by' => (string) $intruder->id, 'cancelled_at' => '2020-01-01 00:00:00',
        'cancellation_reason' => 'Other', 'quantity' => '500', 'medicine_batch_id' => (string) $otherBatch->id,
        'items' => [['batch_id' => (string) $otherBatch->id, 'quantity' => '40']], 'reference_number' => 'SAL-1999-000001', 'voided_at' => '2020-01-01',
    ]))->assertRedirect(route('sales.show', $sale));

    $fresh = $sale->fresh();
    expect($fresh->status)->toBe(SaleStatus::Cancelled)
        ->and($fresh->cancelled_by)->toBe($admin->id)
        ->and($fresh->cancelled_at->format('Y-m-d H:i:s'))->toBe('2026-06-15 10:00:00')
        ->and($fresh->cancellation_reason->value)->toBe('Duplicate sale')
        ->and($fresh->receipt->voided_at->format('Y-m-d H:i:s'))->toBe('2026-06-15 10:00:00')
        ->and($batch->fresh()->quantity_remaining)->toBe(10)
        ->and($otherBatch->fresh()->quantity_remaining)->toBe(1)
        ->and(StockMovement::query()->where('movement_type', 'SALE_CANCELLED')->get(['medicine_batch_id', 'quantity', 'user_id', 'reference_number'])->map->only(['medicine_batch_id', 'quantity', 'user_id', 'reference_number'])->all())
        ->toBe([['medicine_batch_id' => $batch->id, 'quantity' => 3, 'user_id' => $admin->id, 'reference_number' => $sale->sale_reference]]);
});

test('a second submit gets "This sale is already cancelled." as a warning toast, and no second set of movements', function () {
    [, $organization, $branch] = signedInAs('admin');
    [$sale, $batch] = cancellableSale($organization, $branch);

    $this->patch(route('sales.cancel', $sale), cancelPayload())->assertSessionHas('toast.type', 'success');
    $this->from(route('sales.show', $sale))->patch(route('sales.cancel', $sale), cancelPayload())
        ->assertRedirect(route('sales.show', $sale))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'This sale is already cancelled.'])
        ->assertSessionHasNoErrors();

    expect(StockMovement::query()->where('movement_type', 'SALE_CANCELLED')->count())->toBe(1)
        ->and($batch->fresh()->quantity_remaining)->toBe(10);
});

test('a sale that turned into yesterday while the modal was open gets the warning toast', function () {
    [, $organization, $branch] = signedInAs('admin');
    [$sale, $batch] = cancellableSale($organization, $branch);
    $this->travelTo(Carbon::parse('2026-06-16 00:01:00'));

    $this->patch(route('sales.cancel', $sale), cancelPayload())
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'Only a sale made today can be cancelled.']);

    expect($sale->fresh()->status)->toBe(SaleStatus::Completed)->and($batch->fresh()->quantity_remaining)->toBe(7);
});

test('the batch limit reopens the modal with the batch named at the top', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    [$sale, $batch] = cancellableSale($organization, $branch);
    app(StockAdjustmentService::class)->adjust($admin, $branch, $batch->medicine, [
        'type' => 'ADJUSTMENT_IN', 'batch_id' => (string) $batch->id, 'quantity' => '2', 'reason' => 'Count Correction', 'notes' => 'Recount', 'shown_remaining' => '7',
    ]);
    $message = 'Batch CET-1 of Cetirizine 10mg can take back only 1 unit (received 10, remaining 9), but this sale returns 3. Correct the batch with Adjustment Out first, then cancel the sale.';

    $this->from(route('sales.show', $sale))->patch(route('sales.cancel', $sale), cancelPayload())
        ->assertRedirect(route('sales.show', $sale));

    // The reopened page shows the message (checked on the page: asserting the session errors here would keep them from
    // reaching the next request in the test client).

    $this->get(route('sales.show', $sale))->assertSee('<div class="alert alert-danger" role="alert" data-form-error>'.e($message).'</div>', false);

    expect($sale->fresh()->status)->toBe(SaleStatus::Completed)->and($batch->fresh()->quantity_remaining)->toBe(9);
});

test('an Administrator deactivated or demoted between the page and the submit is refused, and nothing changes', function (string $change) {
    [$admin, $organization, $branch] = signedInAs('admin');
    [$sale, $batch] = cancellableSale($organization, $branch);
    $this->get(route('sales.show', $sale))->assertSee('data-modal-open="sale-cancel"', false);

    DB::table('users')->where('id', $admin->id)->update($change === 'deactivated'
        ? ['status' => RecordStatus::Inactive->value]
        : ['role_id' => RoleFactory::findOrCreate(RoleCode::Pharmacist)->id, 'branch_id' => $branch->id]);

    // The signed-in user object still says active Administrator, so the middleware lets the request through; the locked
    // user row (ActingUser) is what refuses it. (A real next request reloads the user: deactivated is signed out.)
    $this->patch(route('sales.cancel', $sale), cancelPayload())->assertForbidden();

    expect($sale->fresh()->status)->toBe(SaleStatus::Completed)->and($batch->fresh()->quantity_remaining)->toBe(7);
})->with(['deactivated', 'demoted']);
