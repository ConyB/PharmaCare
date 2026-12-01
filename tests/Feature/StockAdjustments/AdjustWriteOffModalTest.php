<?php

use App\Enums\MovementType;
use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\StockMovement;
use App\Support\ActiveBranch;
use App\Support\PurchaseFieldRules;
use App\Support\StockAdjustmentFieldRules;
use App\Support\StockAdjustmentToken;
use Database\Factories\RoleFactory;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

/** An Administrator (or another role) signed in, with a medicine and one batch (received 20, remaining 12) in the main branch. */
function adjustWorld(object $test, string $role = 'admin', array $batch = []): void
{
    [$test->user, $test->organization, $test->branch] = signedInAs($role);
    $test->medicine = Medicine::factory()->create(['organization_id' => $test->organization->id, 'name' => 'Panadol']);
    $test->batch = stockBatch($test->medicine, $test->branch, 12, '2027-01-01', ['quantity_received' => 20, 'batch_number' => 'B-1', ...$batch]);
}

test('only the administrator gets the Adjust / Write Off button, the modal and a token', function (string $role, bool $sees) {
    adjustWorld($this, $role);

    $html = $this->get(route('stock.show', $this->medicine))->assertOk()->getContent();

    expect(str_contains($html, 'data-modal-open="stock-adjust"'))->toBe($sees)
        ->and(str_contains($html, 'id="stock-adjust"'))->toBe($sees)
        ->and(str_contains($html, 'name="form_token"'))->toBe($sees)
        ->and(str_contains($html, route('stock.adjustments.store', $this->medicine)))->toBe($sees)
        ->and(str_contains($html, 'stock-adjustment.js'))->toBe($sees);
})->with([
    'administrator' => ['admin', true],
    'pharmacist' => ['pharmacist', false],
    'cashier' => ['cashier', false],
]);

test('guests sign in first; the pharmacist and the cashier get 403 before any lookup', function () {
    adjustWorld($this);
    $url = route('stock.adjustments.store', $this->medicine);
    $payload = stockAdjustPayload($this->batch, 'DAMAGED', 1);
    auth()->logout();

    $this->post($url, $payload)->assertRedirect(route('login'));

    foreach (['pharmacist', 'cashier'] as $role) {
        $this->actingAs(userWithRole($role, $this->organization, $this->branch));
        $this->post($url, $payload)->assertForbidden();
        $this->post(route('stock.adjustments.store', 999999), $payload)->assertForbidden();
    }

    expect($this->batch->fresh()->quantity_remaining)->toBe(12)->and(StockMovement::count())->toBe(0);
});

test('an inactive administrator is signed out, and one demoted while the modal was open gets 403', function () {
    adjustWorld($this);
    $payload = stockAdjustPayload($this->batch, 'DAMAGED', 1);

    $this->user->forceFill(['role_id' => RoleFactory::findOrCreate(RoleCode::Pharmacist)->id])->save();
    $this->post(route('stock.adjustments.store', $this->medicine), $payload)->assertForbidden();

    $this->user->forceFill(['role_id' => RoleFactory::findOrCreate(RoleCode::Admin)->id, 'status' => RecordStatus::Inactive])->save();
    $this->post(route('stock.adjustments.store', $this->medicine), $payload)->assertRedirect(route('login'));
    $this->assertGuest();

    expect(StockMovement::count())->toBe(0);
});

test('another organization medicine is a 404', function () {
    adjustWorld($this);
    $theirs = MedicineBatch::factory()->create();

    $this->post(route('stock.adjustments.store', $theirs->medicine_id), stockAdjustPayload($theirs, 'DAMAGED', 1, ['form_branch_id' => (string) $this->branch->id]))->assertNotFound();

    expect($theirs->fresh()->quantity_remaining)->toBe(50);
});

test('a save redirects to Stock Details on the same page with the success toast, and the figures follow', function (string $type, int $quantity, array $overrides, string $toast, int $remaining) {
    adjustWorld($this, 'admin', $type === 'EXPIRED' ? ['expiry_date' => '2026-06-01'] : []);

    $this->post(route('stock.adjustments.store', $this->medicine), stockAdjustPayload($this->batch, $type, $quantity, ['page' => '2', ...$overrides]))
        ->assertRedirect(route('stock.show', ['medicine' => $this->medicine, 'page' => 2]))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => $toast]);

    expect($this->batch->fresh()->quantity_remaining)->toBe($remaining);
    $this->get(route('stock.show', $this->medicine))->assertSee('<span>Physical Remaining Quantity</span><strong>'.$remaining.'</strong>', false);
})->with([
    'in' => ['ADJUSTMENT_IN', 2, [], 'Adjustment In recorded: batch B-1, +2 units (ADJ-2026-000001).', 14],
    'out' => ['ADJUSTMENT_OUT', 1, ['reason' => 'Other'], 'Adjustment Out recorded: batch B-1, −1 unit (ADJ-2026-000001).', 11],
    'expired' => ['EXPIRED', 12, ['notes' => '', 'reason' => ''], 'Expired stock written off: batch B-1, 12 units (ADJ-2026-000001).', 0],
    'damaged' => ['DAMAGED', 3, [], 'Damaged stock written off: batch B-1, 3 units (ADJ-2026-000001).', 9],
]);

test('the first page is a plain Stock Details link', function () {
    adjustWorld($this);

    $this->post(route('stock.adjustments.store', $this->medicine), stockAdjustPayload($this->batch, 'DAMAGED', 1, ['page' => ['x']]))
        ->assertRedirect(route('stock.show', $this->medicine));
});

test('a refused save goes back with the typed values and the errors, and the same modal reopens', function () {
    adjustWorld($this);
    $show = route('stock.show', $this->medicine);

    // Followed like a browser: back to the page the form was on.
    $html = $this->from($show)->followingRedirects()
        ->post(route('stock.adjustments.store', $this->medicine), stockAdjustPayload($this->batch, 'ADJUSTMENT_OUT', 13, ['notes' => 'Typed note']))
        ->assertOk()->getContent();
    $modal = substr($html, strpos($html, 'id="stock-adjust"'));

    expect($modal)->toContain('data-reopen')
        ->toContain('value="13"')
        ->toContain('Typed note')
        ->toContain('<option value="ADJUSTMENT_OUT" selected>')
        ->toContain('<option value="'.$this->batch->id.'" selected')
        ->toContain('Batch B-1 has only 12 units remaining.')
        ->and($html)->toContain('Please correct the highlighted fields.');
    expect(StockMovement::count())->toBe(0);
});

test('every field message reaches the modal', function (array $overrides, string $field, string $message) {
    adjustWorld($this, 'admin', ['expiry_date' => '2026-06-16']);

    $this->post(route('stock.adjustments.store', $this->medicine), stockAdjustPayload($this->batch, 'ADJUSTMENT_OUT', 1, $overrides))
        ->assertSessionHasErrors([$field => $message]);
})->with([
    'no type' => [['type' => ''], 'type', StockAdjustmentFieldRules::TYPE_MESSAGE],
    'purchase receipt is not a choice' => [['type' => 'PURCHASE_RECEIPT'], 'type', StockAdjustmentFieldRules::TYPE_MESSAGE],
    'no batch' => [['batch_id' => ''], 'batch_id', StockAdjustmentFieldRules::BATCH_MESSAGE],
    'quantity 0' => [['quantity' => '0'], 'quantity', StockAdjustmentFieldRules::QUANTITY_MESSAGE],
    'quantity negative' => [['quantity' => '-2'], 'quantity', StockAdjustmentFieldRules::QUANTITY_MESSAGE],
    'quantity with an exponent' => [['quantity' => '1e2'], 'quantity', StockAdjustmentFieldRules::QUANTITY_MESSAGE],
    'no reason' => [['reason' => ''], 'reason', StockAdjustmentFieldRules::REASON_MESSAGE],
    'no note' => [['notes' => ''], 'notes', StockAdjustmentFieldRules::NOTE_REQUIRED_MESSAGE],
    'note 1001' => [['notes' => str_repeat('n', 1001)], 'notes', StockAdjustmentFieldRules::NOTE_LENGTH_MESSAGE],
    'not expired' => [['type' => 'EXPIRED', 'notes' => ''], 'batch_id', 'Batch B-1 has not expired (expiry 16 Jun 2026). Only an expired batch can be written off as Expired Stock.'],
    'in above received' => [['type' => 'ADJUSTMENT_IN', 'quantity' => '9'], 'quantity', 'Adjustment In can add at most 8 to batch B-1 (received 20, remaining 12).'],
    'bad token' => [['form_token' => 'short'], 'form_token', PurchaseFieldRules::TOKEN_MESSAGE],
]);

test('a batch of another branch or medicine is refused without revealing it', function () {
    adjustWorld($this);
    $other = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $theirs = stockBatch($this->medicine, $other, 30, '2027-01-01');
    $otherMedicine = stockBatch(Medicine::factory()->create(['organization_id' => $this->organization->id]), $this->branch, 30, '2027-01-01');

    foreach ([$theirs, $otherMedicine] as $batch) {
        $this->post(route('stock.adjustments.store', $this->medicine), stockAdjustPayload($batch, 'DAMAGED', 1, ['form_branch_id' => (string) $this->branch->id]))
            ->assertSessionHasErrors(['batch_id' => StockAdjustmentFieldRules::BATCH_MESSAGE]);
    }

    expect(MedicineBatch::query()->where('quantity_remaining', 30)->count())->toBe(2)->and(StockMovement::count())->toBe(0);
});

test('a branch switch after the page was opened is refused, and the other branch is untouched', function () {
    adjustWorld($this);
    $second = Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Second Branch']);
    $payload = stockAdjustPayload($this->batch, 'DAMAGED', 1);

    $this->withSession([ActiveBranch::SESSION_KEY => $second->id])->post(route('stock.adjustments.store', $this->medicine), $payload)
        ->assertSessionHasErrors(['form' => StockAdjustmentFieldRules::branchChangedMessage('Second Branch')]);

    expect($this->batch->fresh()->quantity_remaining)->toBe(12)->and(StockMovement::count())->toBe(0);
});

test('a stale balance is refused with the current quantity and saves nothing', function () {
    adjustWorld($this);
    $payload = stockAdjustPayload($this->batch, 'DAMAGED', 1);
    $this->batch->forceFill(['quantity_remaining' => 4])->save();

    $this->post(route('stock.adjustments.store', $this->medicine), $payload)
        ->assertSessionHasErrors(['form' => 'Batch B-1 changed after you opened this form: it now has 4 units remaining. Check the quantity and try again.']);

    expect($this->batch->fresh()->quantity_remaining)->toBe(4)->and(StockMovement::count())->toBe(0);
});

test('the same form sent twice saves once; the repeat is told it was already saved', function () {
    adjustWorld($this);
    $payload = stockAdjustPayload($this->batch, 'DAMAGED', 2);

    $this->post(route('stock.adjustments.store', $this->medicine), $payload)->assertSessionHas('toast.type', 'success');
    $this->post(route('stock.adjustments.store', $this->medicine), $payload)
        ->assertRedirect(route('stock.show', $this->medicine))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This stock change was already saved.']);

    expect(StockMovement::count())->toBe(1)->and($this->batch->fresh()->quantity_remaining)->toBe(10);
});

test('a form still being saved is not saved again, and a refused form can be corrected with the same token', function () {
    adjustWorld($this);
    $payload = stockAdjustPayload($this->batch, 'DAMAGED', 13);

    $this->post(route('stock.adjustments.store', $this->medicine), $payload)->assertSessionHasErrors('quantity');
    $this->post(route('stock.adjustments.store', $this->medicine), [...$payload, 'quantity' => '2'])->assertSessionHas('toast.type', 'success');

    $pending = stockAdjustPayload($this->batch->fresh(), 'DAMAGED', 1);
    (new StockAdjustmentToken($this->user, $pending['form_token']))->claim();
    $this->post(route('stock.adjustments.store', $this->medicine), $pending)->assertSessionHasErrors(['form' => StockAdjustmentFieldRules::IN_PROGRESS_MESSAGE]);

    expect(StockMovement::count())->toBe(1);
});

test('an inactive medicine shows the warning to the administrator, refuses Adjustment In and allows write-offs', function () {
    adjustWorld($this);
    $this->medicine->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->get(route('stock.show', $this->medicine))->assertSee('data-inactive-warning', false)
        ->assertSee('This medicine is inactive. Opening Stock and Adjustment In are not possible until an Administrator reactivates it; Adjustment Out and write-offs are still possible.');
    $this->post(route('stock.adjustments.store', $this->medicine), stockAdjustPayload($this->batch, 'ADJUSTMENT_IN', 1))
        ->assertSessionHasErrors(['form' => StockAdjustmentFieldRules::inactiveMedicineMessage('Panadol')]);
    $this->post(route('stock.adjustments.store', $this->medicine), stockAdjustPayload($this->batch, 'DAMAGED', 1))->assertSessionHas('toast.type', 'success');

    $this->actingAs(userWithRole('pharmacist', $this->organization, $this->branch));
    $this->get(route('stock.show', $this->medicine))->assertDontSee('data-inactive-warning', false);
});

test('the batch select lists every batch of the medicine in the branch, not only this page, with the option data', function () {
    adjustWorld($this);
    foreach (range(1, 11) as $day) {
        stockBatch($this->medicine, $this->branch, 1, '2027-02-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT), ['batch_number' => 'P'.$day]);
    }
    $expired = stockBatch($this->medicine, $this->branch, 5, '2026-06-01', ['batch_number' => 'OLD', 'quantity_received' => 9]);
    $elsewhere = stockBatch($this->medicine, Branch::factory()->create(['organization_id' => $this->organization->id]), 5, '2027-01-01', ['batch_number' => 'ELSEWHERE']);

    $html = $this->get(route('stock.show', $this->medicine))->getContent();
    $start = strpos($html, 'name="batch_id"');
    $select = substr($html, $start, strpos($html, '</select>', $start) - $start);

    expect(substr_count($select, '<option value="'))->toBe(14)   // "Choose a batch" + 13 batches
        ->and($select)->toMatch('/<option value="'.$expired->id.'"\s+data-remaining="5" data-received="9" data-expired="1" data-number="OLD">OLD · Exp 01 Jun 2026 · 5 left · Expired<\/option>/u')
        ->toContain('>P11 · Exp 11 Feb 2027 · 1 left</option>')
        ->not->toContain('data-number="ELSEWHERE"')
        ->and($html)->not->toContain('ELSEWHERE')
        ->and($elsewhere->exists)->toBeTrue();
});

test('the button is disabled when the branch has no batch of the medicine', function () {
    [, $organization] = signedInAs('admin');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    $html = $this->get(route('stock.show', $medicine))->getContent();
    preg_match('/<button type="button" data-modal-open="stock-adjust"[^>]*>/', $html, $button);

    expect($button[0])->toContain('title="There is no batch of this medicine in this branch to adjust."')->toMatch('/\sdisabled/');
});

test('batch numbers and notes are escaped in the options, the toast and the ledger', function () {
    adjustWorld($this, 'admin', ['batch_number' => '<b>B</b>']);

    $this->get(route('stock.show', $this->medicine))->assertDontSee('<b>B</b>', false)->assertSee('&lt;b&gt;B&lt;/b&gt;', false);
    $this->post(route('stock.adjustments.store', $this->medicine), stockAdjustPayload($this->batch, 'DAMAGED', 1, ['notes' => '<script>alert(1)</script>']));

    // The toast is a JSON-escaped script string (assertSee would decode the < escapes, so compare the raw text).
    expect($this->get(route('stock.show', $this->medicine))->assertDontSee('<b>B</b>', false)->getContent())
        ->toContain("'Damaged stock written off: batch \\u003Cb\\u003EB\\u003C\\/b\\u003E, 1 unit (ADJ-2026-000001).'");
    $this->get(route('stock-movements.index'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

test('bad input never causes a server error', function (array $overrides) {
    adjustWorld($this);

    $response = $this->post(route('stock.adjustments.store', $this->medicine), [...stockAdjustPayload($this->batch, 'DAMAGED', 1), ...$overrides]);

    expect($response->status())->toBe(302);
    $this->get(route('stock.show', $this->medicine))->assertOk();
    expect(StockMovement::count())->toBe(0);
})->with([
    'nested arrays' => [['type' => ['a' => ['b']], 'batch_id' => [1], 'quantity' => ['1'], 'reason' => [[]], 'notes' => ['x'], 'shown_remaining' => ['12'], 'form_branch_id' => ['1'], 'form_token' => ['x']]],
    'missing keys' => [['type' => null, 'batch_id' => null, 'quantity' => null, 'form_branch_id' => null]],
    'huge numbers' => [['batch_id' => str_repeat('9', 30), 'quantity' => str_repeat('9', 30), 'shown_remaining' => str_repeat('9', 30)]],
    'invalid UTF-8' => [['type' => "\xFF", 'quantity' => "1\xFF", 'notes' => "\xC3\x28", 'reason' => "\xFE"]],
]);

test('injected ownership fields change nothing', function () {
    adjustWorld($this);
    $other = organizationWithMainBranch()[1];

    $this->post(route('stock.adjustments.store', $this->medicine), stockAdjustPayload($this->batch, 'ADJUSTMENT_OUT', 2, [
        'organization_id' => (string) $other->organization_id, 'branch_id' => (string) $other->id, 'medicine_id' => '999', 'user_id' => '999',
        'direction' => 'IN', 'movement_type' => 'ADJUSTMENT_IN', 'reference_number' => 'ADJ-1999-000001', 'quantity_remaining' => '99',
    ]))->assertSessionHas('toast.type', 'success');

    $movement = StockMovement::sole();
    expect($movement->only(['organization_id', 'branch_id', 'medicine_id', 'user_id', 'reference_number']))->toBe([
        'organization_id' => $this->organization->id, 'branch_id' => $this->branch->id, 'medicine_id' => $this->medicine->id,
        'user_id' => $this->user->id, 'reference_number' => 'ADJ-2026-000001',
    ])->and($movement->movement_type)->toBe(MovementType::AdjustmentOut)->and($this->batch->fresh()->quantity_remaining)->toBe(10);
});
