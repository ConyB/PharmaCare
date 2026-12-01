<?php

use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\MedicineBatch;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Services\PurchaseService;
use App\Support\PurchaseFieldRules;
use App\Support\PurchaseSaveToken;
use App\Support\ReceivingFieldRules;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;

function postReceive(Purchase $purchase, array $payload): TestResponse
{
    return test()->from(route('purchases.receive', $purchase))->post(route('purchases.receive.store', $purchase), $payload);
}

test('the page shows one card per item with the frozen layout, the ordered quantity in the first row and an EMPTY expiry', function () {
    [, $organization, $branch] = signedInAs('pharmacist');
    $purchase = draftToReceive($organization, $branch, [10, 4]);
    $purchase->forceFill(['purchase_reference' => 'PUR-2026-000042'])->save();
    [$first, $second] = $purchase->items->all();

    $html = $this->get(route('purchases.receive', $purchase))->assertOk()->getContent();

    expect($html)->toContain('<h1>Receive Stock</h1>')
        ->toContain('Receiving into <strong>Main Branch</strong>. Allocate each item across one or more physical batches.')
        ->toContain('PUR-2026-000042')
        ->toContain('Back to Purchase')
        ->toContain('data-confirm-title="Receive Purchase?"')
        ->toContain('data-confirm-message="This creates batches and stock-in movements for Main Branch."')
        ->toContain('data-confirm-label="Receive Stock"')
        ->toContain('<h2>'.e($first->medicine->name).'</h2>')
        ->toContain('500 mg · Tablet · Ordered: <strong data-ordered>10</strong>')
        ->toContain('Batch total: <strong data-total>10 / 10</strong>')
        ->toContain('Batch total: <strong data-total>4 / 4</strong>')
        ->toContain('name="items['.$first->id.'][batches][0][quantity_received]" type="number" min="1" step="1" inputmode="numeric" value="10"')
        ->toContain('name="items['.$second->id.'][batches][0][expiry_date]" type="date" min="'.now()->addDay()->toDateString().'" max="2099-12-31" value=""')
        ->toContain('<template id="receiveBatchTemplate">')
        ->toContain('assets/js/receive-form.js')
        ->toContain('type="button" data-confirm-trigger')
        ->not->toContain('type="submit"');

    expect(substr_count($html, 'class="app-card receiving-item"'))->toBe(2);

    // form_complete is the last field of the form.
    $form = substr($html, strpos($html, 'id="receiveForm"'));
    $form = substr($form, 0, strpos($form, '</form>'));
    expect(trim(substr($form, strrpos($form, '<input'))))->toStartWith('<input type="hidden" name="form_complete" value="1">');
});

test('the branch and medicine names are escaped', function () {
    [, $organization] = signedInAs('admin');
    $branch = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'A <b>"Branch"</b>']);
    $this->post(route('branch-context.update'), ['branch_id' => $branch->id]);
    $purchase = draftToReceive($organization, $branch, [2]);
    $purchase->items->first()->medicine->forceFill(['name' => '<script>x</script>'])->save();

    $html = $this->get(route('purchases.receive', $purchase))->getContent();

    expect($html)->toContain('Receiving into <strong>A &lt;b&gt;&quot;Branch&quot;&lt;/b&gt;</strong>')
        ->toContain('data-confirm-message="This creates batches and stock-in movements for A &lt;b&gt;&quot;Branch&quot;&lt;/b&gt;."')
        ->not->toContain('<script>x</script>');
});

test('the page warns before anything is typed when a medicine of the Draft is inactive', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [2, 3]);
    $medicine = $purchase->items->last()->medicine;
    $medicine->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->get(route('purchases.receive', $purchase))
        ->assertSee('This Draft contains an inactive medicine: '.$medicine->name.'. Receiving will be refused until an Administrator reactivates it or removes it from the Draft.');

    postReceive($purchase, receivePayload($purchase))->assertRedirect(route('purchases.receive', $purchase));

    $html = $this->get(route('purchases.receive', $purchase))->getContent();
    expect($html)->toContain(e(PurchaseService::inactiveMedicineMessage($medicine->name)));
    expect(MedicineBatch::count())->toBe(0);
});

test('a successful receive goes to the details with the frozen toast', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $purchase = draftToReceive($organization, $branch, [10, 4]);

    postReceive($purchase, receivePayload($purchase))
        ->assertRedirect(route('purchases.show', $purchase))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Stock received successfully.']);

    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Received)->and(MedicineBatch::count())->toBe(2)->and(StockMovement::count())->toBe(2);
})->with(['admin', 'pharmacist']);

test('a failed save keeps every row typed, shows the first message per item and overall, and marks the bad cell', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [10, 4]);
    [$first, $second] = $purchase->items->all();
    $payload = receivePayload($purchase, [
        $first->id => [['A-1', 6, '', '2030-01-01'], ['<b>A-2</b>', 4, '2026-01-01', now()->toDateString()]],
        $second->id => [['B-1', 4, '', '2030-01-01']],
    ]);

    // (A session-error assertion here would keep the errors from reaching the next page in this test: JSON sessions.)
    postReceive($purchase, $payload)->assertRedirect(route('purchases.receive', $purchase));

    $html = $this->get(route('purchases.receive', $purchase))->getContent();

    expect($html)->toContain('value="A-1"')
        ->toContain('value="&lt;b&gt;A-2&lt;/b&gt;"')
        ->not->toContain('<b>A-2</b>')
        ->toContain('value="2026-01-01"')
        ->toContain('value="B-1"')
        ->toContain('<div class="invalid-feedback d-block" data-item-error>'.ReceivingFieldRules::EXPIRY_MESSAGE.'</div>')
        ->toContain('<div class="invalid-feedback d-block" data-error>'.ReceivingFieldRules::EXPIRY_MESSAGE.'</div>')
        ->toContain('<div class="invalid-feedback d-none" data-item-error></div>')
        ->toContain('class="form-control is-invalid" name="items['.$first->id.'][batches][1][expiry_date]"')
        ->toContain('Batch total: <strong data-total>10 / 10</strong>')
        // The shared error toast for a full-page form.
        ->toContain('Please correct the highlighted fields.');

    expect(substr_count($html, 'data-batch-row'))->toBe(3 + 1);   // three typed rows and the template
    expect(MedicineBatch::count())->toBe(0);
});

test('the save token is used up only after a successful receive: a corrected form can be sent again with the same token', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $item = $purchase->items->first();
    MedicineBatch::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'medicine_id' => $item->medicine_id, 'batch_number' => 'LOT-9', 'expiry_date' => '2029-01-31']);
    $token = str_repeat('a', 40);

    // 1. Refused by the Form Request (wrong total).
    postReceive($purchase, receivePayload($purchase, [$item->id => [['LOT-1', 4, null, '2030-01-01']]], ['form_token' => $token]))->assertSessionHasErrors('receive');
    // 2. Refused by the service under the lock (another expiry for a known lot).
    postReceive($purchase, receivePayload($purchase, [$item->id => [['LOT-9', 5, null, '2030-01-01']]], ['form_token' => $token]))
        ->assertSessionHasErrors(['items.'.$item->id, 'receive']);
    // 3. Corrected: the same token still works.
    postReceive($purchase, receivePayload($purchase, [$item->id => [['LOT-9', 5, null, '2029-01-31']]], ['form_token' => $token]))
        ->assertRedirect(route('purchases.show', $purchase));

    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Received)->and(MedicineBatch::count())->toBe(2);
});

test('the same form sent twice receives once: the repeat is sent to the purchase', function () {
    [, $organization, $branch] = signedInAs('pharmacist');
    $purchase = draftToReceive($organization, $branch, [5, 2]);
    $payload = receivePayload($purchase);

    postReceive($purchase, $payload)->assertRedirect(route('purchases.show', $purchase));
    postReceive($purchase, $payload)
        ->assertRedirect(route('purchases.show', $purchase))
        ->assertSessionHas('toast', ['type' => 'info', 'message' => 'This purchase was already received.']);

    expect(MedicineBatch::count())->toBe(2)->and(StockMovement::count())->toBe(2);
});

test('a second form after the purchase was received is refused by the Draft check, not by the token', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);

    postReceive($purchase, receivePayload($purchase))->assertRedirect(route('purchases.show', $purchase));
    postReceive($purchase, receivePayload($purchase))
        ->assertRedirect(route('purchases.show', $purchase))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'This purchase is not eligible for stock receiving.']);

    expect(MedicineBatch::count())->toBe(1);
});

test('a token still being saved by another request is not used again', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $payload = receivePayload($purchase);
    expect((new PurchaseSaveToken($admin, $payload['form_token']))->claim())->toBeTrue();

    postReceive($purchase, $payload)->assertRedirect(route('purchases.receive', $purchase))->assertSessionHasErrors('form');

    expect(MedicineBatch::count())->toBe(0);
});

test('a missing or malformed token is refused', function (mixed $token) {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);

    postReceive($purchase, receivePayload($purchase, [], ['form_token' => $token]))->assertSessionHasErrors(['form_token' => PurchaseFieldRules::TOKEN_MESSAGE]);

    expect(MedicineBatch::count())->toBe(0);
})->with([null, '', 'short', [['x']]]);

test('a cut-off form is refused with nothing saved', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $payload = receivePayload($purchase);
    unset($payload['form_complete']);

    postReceive($purchase, $payload)->assertSessionHasErrors(['receive' => ReceivingFieldRules::CUT_OFF_MESSAGE]);
    expect(MedicineBatch::count())->toBe(0);
});

test('forged or stale item keys are refused as stale', function (string $case) {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5, 2]);
    $other = draftToReceive($organization, $branch, [5]);
    $payload = receivePayload($purchase);
    $ids = array_keys($payload['items']);

    match ($case) {
        'missing item' => array_pop($payload['items']),
        'extra item' => $payload['items'][$other->items->first()->id] = $payload['items'][$ids[0]],
        'another purchase\'s item' => $payload['items'] = [$other->items->first()->id => $payload['items'][$ids[0]], $ids[1] => $payload['items'][$ids[1]]],
    };

    postReceive($purchase, $payload)->assertRedirect(route('purchases.receive', $purchase));
    $this->get(route('purchases.receive', $purchase))->assertSee('<div class="alert alert-danger" role="alert">'.ReceivingFieldRules::STALE_MESSAGE.'</div>', false);

    expect(MedicineBatch::count())->toBe(0)->and($other->fresh()->status)->toBe(PurchaseStatus::Draft);
})->with(['missing item', 'extra item', 'another purchase\'s item']);

test('injected ownership, status, user and cost values are ignored', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $purchase = draftToReceive($organization, $branch, [5]);
    $otherBranch = Branch::factory()->create(['organization_id' => $organization->id]);
    $payload = receivePayload($purchase, [], [
        'organization_id' => 999, 'branch_id' => $otherBranch->id, 'status' => 'Cancelled', 'received_by' => 1, 'user_id' => 1, 'supplier_id' => 1,
    ]);
    $id = array_key_first($payload['items']);
    $payload['items'][$id]['batches'][0] += ['purchase_cost' => '1.00', 'branch_id' => $otherBranch->id, 'medicine_id' => 1, 'quantity_remaining' => '999'];
    $payload['items'][$id]['unit_cost'] = '1.00';

    postReceive($purchase, $payload)->assertRedirect(route('purchases.show', $purchase));

    $batch = MedicineBatch::sole();
    $movement = StockMovement::sole();
    expect($batch->organization_id)->toBe($organization->id)->and($batch->branch_id)->toBe($branch->id)
        ->and($batch->purchase_cost)->toBe('1000.50')->and($batch->quantity_remaining)->toBe(5)
        ->and($batch->medicine_id)->toBe($purchase->items->first()->medicine_id)
        ->and($batch->supplier_id)->toBe($purchase->supplier_id)
        ->and($movement->user_id)->toBe($pharmacist->id)
        ->and($purchase->fresh()->status)->toBe(PurchaseStatus::Received)
        ->and($purchase->fresh()->received_by)->toBe($pharmacist->id);
});

test('odd input never causes a server error', function (mixed $items) {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);

    postReceive($purchase, ['_page_form' => 'receive', 'form_token' => str_repeat('b', 40), 'items' => $items, 'form_complete' => '1'])->assertRedirect();
    $this->get(route('purchases.receive', $purchase))->assertOk();

    expect(MedicineBatch::count())->toBe(0);
})->with([
    'text' => ['items'],
    'nested arrays' => [[['batches' => [['batch_number' => ['a' => ['b']], 'quantity_received' => [[1]], 'expiry_date' => [], 'manufacture_date' => ['x']]]]]],
    'huge number' => fn () => [[PurchaseItem::query()->value('id') => ['batches' => [['batch_number' => 'X', 'quantity_received' => str_repeat('9', 400), 'manufacture_date' => '', 'expiry_date' => '2030-01-01']]]]],
    'exponent' => fn () => [[PurchaseItem::query()->value('id') => ['batches' => [['batch_number' => 'X', 'quantity_received' => '5e0', 'manufacture_date' => '', 'expiry_date' => '2030-01-01']]]]],
    'rows as text' => fn () => [[PurchaseItem::query()->value('id') => ['batches' => 'x']]],
    'invalid UTF-8' => fn () => [[PurchaseItem::query()->value('id') => ['batches' => [['batch_number' => "LOT\xC3\x28", 'quantity_received' => '4', 'manufacture_date' => "\xFF", 'expiry_date' => '2030-01-01']]]]],
]);

test('a query string cannot add rows to the form', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $id = $purchase->items->first()->id;
    $payload = receivePayload($purchase, [$id => [['A', 3, null, '2030-01-01']]]);

    $this->from(route('purchases.receive', $purchase))
        ->post(route('purchases.receive.store', $purchase).'?items['.$id.'][batches][1][batch_number]=B&items['.$id.'][batches][1][quantity_received]=2&items['.$id.'][batches][1][expiry_date]=2030-01-01', $payload)
        ->assertSessionHasErrors('receive');

    expect(MedicineBatch::count())->toBe(0);
});

test('invalid UTF-8 in a batch number is saved as a replacement character, never a server error', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $id = $purchase->items->first()->id;

    postReceive($purchase, receivePayload($purchase, [$id => [["LOT\xC3\x28", 5, null, '2030-01-01']]]))->assertRedirect(route('purchases.show', $purchase));

    expect(mb_check_encoding(MedicineBatch::sole()->batch_number, 'UTF-8'))->toBeTrue();
});

test('a lot received before with another expiry is shown under its item and under the cards, with every row kept', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $item = $purchase->items->first();
    MedicineBatch::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'medicine_id' => $item->medicine_id, 'batch_number' => 'LOT-9', 'expiry_date' => '2029-01-31']);

    postReceive($purchase, receivePayload($purchase, [$item->id => [['LOT-9', 5, null, '2030-01-01']]]));

    $message = e(PurchaseService::lotMessage('LOT-9', $item->medicine->name, '2029-01-31'));
    $html = $this->get(route('purchases.receive', $purchase))->getContent();

    expect($html)->toContain('data-item-error>'.$message.'</div>')->toContain('data-error>'.$message.'</div>')->toContain('value="LOT-9"')->toContain('value="2030-01-01"');
});

test('the token is remembered for this user only', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [5]);
    $payload = receivePayload($purchase);

    postReceive($purchase, $payload);

    expect(Cache::get('purchase-save:'.$organization->id.':'.$admin->id.':'.hash('sha256', $payload['form_token'])))->toBe($purchase->id);
});
