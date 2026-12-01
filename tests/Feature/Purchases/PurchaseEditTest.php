<?php

use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
use App\Support\PurchaseFieldRules;
use Illuminate\Support\Facades\Schema;

/**
 * An Administrator and a Draft with two lines, ready to be edited.
 *
 * @return array{0: User, 1: Organization, 2: Branch, 3: Purchase}
 */
function draftWorkspace(): array
{
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = Purchase::factory()->withItems([[2, '1000'], [1, '500.50']])->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'created_by' => $admin->id]);

    return [$admin, $organization, $branch, $purchase];
}

/**
 * The form body an edit posts: the Draft's own values with a few overrides, the version it was opened with, no token.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function editPayload(Purchase $purchase, array $overrides = []): array
{
    $payload = purchasePayload($purchase->supplier_id, $purchase->items->map(fn (PurchaseItem $item) => [$item->medicine_id, $item->quantity_ordered, $item->unit_cost])->all(), $purchase->branch_id, [
        'purchase_date' => $purchase->purchase_date->toDateString(),
        'form_version' => (string) $purchase->updated_at->getTimestamp(),
        ...$overrides,
    ]);
    unset($payload['form_token'], $payload['form_branch_id']);

    return $payload;
}

function putPurchase(Purchase $purchase, array $payload)
{
    return test()->from(route('purchases.edit', $purchase))->put(route('purchases.update', $purchase), $payload);
}

test('the edit page shows the Draft with its values, its rows, the branch and the version', function () {
    [, , , $purchase] = draftWorkspace();
    $purchase->forceFill(['supplier_invoice_number' => 'INV-5', 'notes' => 'Careful'])->save();

    $html = $this->get(route('purchases.edit', $purchase->fresh()))->assertOk()->getContent();

    expect($html)->toContain('Edit Purchase | ')
        ->toContain('value="INV-5"')
        ->toContain('Careful')
        ->toContain('value="Main Branch"')
        ->toContain('name="form_version" value="'.$purchase->fresh()->updated_at->getTimestamp().'"')
        ->toContain('name="items[1][unit_cost]" type="number" min="0" step="0.01" inputmode="decimal" value="500.50"')
        ->toContain('name="items[0][unit_cost]" type="number" min="0" step="0.01" inputmode="decimal" value="1000"')
        ->not->toContain('name="form_token"')
        ->and(substr_count($html, 'data-purchase-item'))->toBeGreaterThanOrEqual(3);
});

test('the form ends with form_complete, the last named field', function () {
    [, , , $purchase] = draftWorkspace();

    $html = $this->get(route('purchases.edit', $purchase))->getContent();
    $start = strpos($html, '<form id="purchaseForm"');
    $form = substr($html, $start, strpos($html, '</form>', $start) - $start);
    preg_match_all('/<(?:input|select|textarea)[^>]*\sname="([^"]+)"/', $form, $names);

    expect(last($names[1]))->toBe('form_complete');
});

test('an edit replaces the header and all the items and keeps reference, branch, creator and status', function () {
    [$admin, $organization, $branch, $purchase] = draftWorkspace();
    $reference = $purchase->purchase_reference;
    $newSupplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    $this->travelTo(now()->addMinutes(5));
    putPurchase($purchase, editPayload($purchase, [
        'supplier_id' => (string) $newSupplier->id, 'supplier_invoice_number' => 'NEW', 'notes' => 'Changed', 'purchase_date' => '2026-01-02',
        'items' => [['medicine_id' => (string) $medicine->id, 'quantity' => '4', 'unit_cost' => '250.25']],
    ]))->assertRedirect(route('purchases.show', $purchase))->assertSessionHas('toast', ['type' => 'success', 'message' => 'Purchase updated successfully.']);

    $fresh = $purchase->fresh();
    expect($fresh->purchase_reference)->toBe($reference)
        ->and($fresh->branch_id)->toBe($branch->id)
        ->and($fresh->created_by)->toBe($admin->id)
        ->and($fresh->status)->toBe(PurchaseStatus::Draft)
        ->and($fresh->supplier_id)->toBe($newSupplier->id)
        ->and($fresh->supplier_invoice_number)->toBe('NEW')
        ->and($fresh->purchase_date->toDateString())->toBe('2026-01-02')
        ->and($fresh->total_amount)->toBe('1001.00')
        ->and($fresh->subtotal)->toBe('1001.00')
        ->and($fresh->items)->toHaveCount(1)
        ->and($fresh->items->first()->medicine_id)->toBe($medicine->id)
        ->and($fresh->items->first()->line_total)->toBe('1001.00')
        ->and(PurchaseItem::count())->toBe(1);
});

test('the edit ignores ownership, status, reference and total fields sent by the browser', function () {
    [$admin, $organization, $branch, $purchase] = draftWorkspace();
    $reference = $purchase->purchase_reference;
    $foreign = Branch::factory()->create();

    $this->travelTo(now()->addMinutes(5));
    putPurchase($purchase, editPayload($purchase, ['organization_id' => 99, 'branch_id' => $foreign->id, 'created_by' => 99, 'status' => 'Received', 'purchase_reference' => 'PUR-X', 'total_amount' => '1.00', 'received_by' => $admin->id]));

    $fresh = $purchase->fresh();
    expect($fresh->organization_id)->toBe($organization->id)->and($fresh->branch_id)->toBe($branch->id)->and($fresh->created_by)->toBe($admin->id)
        ->and($fresh->status)->toBe(PurchaseStatus::Draft)->and($fresh->purchase_reference)->toBe($reference)
        ->and($fresh->received_by)->toBeNull()->and($fresh->total_amount)->toBe('2500.50');
});

test('an edit never changes a medicine price and creates no batch or movement', function () {
    [, , , $purchase] = draftWorkspace();
    $medicine = $purchase->items->first()->medicine;
    $price = $medicine->selling_price;

    $this->travelTo(now()->addMinutes(5));
    putPurchase($purchase, editPayload($purchase));

    expect($medicine->fresh()->selling_price)->toBe($price)
        ->and(Schema::hasTable('medicine_batches'))->toBeFalse()
        ->and(Schema::hasTable('stock_movements'))->toBeFalse();
});

test('only a Draft can be edited: a received or cancelled purchase is sent to its details with a warning', function (PurchaseStatus $status) {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = Purchase::factory()->withItems()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'status' => $status]);

    $this->get(route('purchases.edit', $purchase))
        ->assertRedirect(route('purchases.show', $purchase))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => PurchaseService::NOT_DRAFT_MESSAGE]);

    putPurchase($purchase->load('items'), editPayload($purchase, ['notes' => 'Sneaky']))
        ->assertRedirect(route('purchases.show', $purchase))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => PurchaseService::NOT_DRAFT_MESSAGE]);

    expect($purchase->fresh()->notes)->not->toBe('Sneaky')->and($purchase->fresh()->status)->toBe($status);
})->with([PurchaseStatus::Received, PurchaseStatus::Cancelled]);

test('a stale edit page is refused and the later save does not win', function () {
    [, , , $purchase] = draftWorkspace();
    $opened = editPayload($purchase);

    $this->travelTo(now()->addMinutes(5));
    putPurchase($purchase, editPayload($purchase, ['notes' => 'First person']))->assertRedirect(route('purchases.show', $purchase));

    $this->travelTo(now()->addMinutes(10));
    putPurchase($purchase->fresh()->load('items'), [...$opened, 'notes' => 'Second person'])
        ->assertRedirect(route('purchases.edit', $purchase))
        ->assertSessionHasErrors(['form' => PurchaseService::STALE_MESSAGE]);

    expect($purchase->fresh()->notes)->toBe('First person');
});

test('an edit that changes only the items still moves the version', function () {
    [, , , $purchase] = draftWorkspace();
    $before = $purchase->updated_at->getTimestamp();

    $this->travelTo(now()->addMinutes(5));
    $payload = editPayload($purchase);
    $payload['items'][0]['quantity'] = '9';
    putPurchase($purchase, $payload);

    expect($purchase->fresh()->updated_at->getTimestamp())->toBeGreaterThan($before);
});

test('a missing or malformed version is refused', function (mixed $version) {
    [, , , $purchase] = draftWorkspace();
    $payload = editPayload($purchase, ['form_version' => $version]);
    if ($version === 'REMOVE') {
        unset($payload['form_version']);
    }

    putPurchase($purchase, $payload)->assertSessionHasErrors('form_version');
})->with(['REMOVE', '', 'abc', '-1', [['1']], '1e5']);

test('the current supplier and medicines stay allowed after they were deactivated, but a new inactive one is refused', function () {
    [, $organization, , $purchase] = draftWorkspace();
    $purchase->supplier->forceFill(['status' => RecordStatus::Inactive])->save();
    $purchase->items->each(fn (PurchaseItem $item) => $item->medicine->forceFill(['status' => RecordStatus::Inactive])->save());

    $this->get(route('purchases.edit', $purchase))->assertOk()->assertSee($purchase->supplier->name);

    $this->travelTo(now()->addMinutes(5));
    putPurchase($purchase, editPayload($purchase, ['notes' => 'Still editable']))->assertSessionHasNoErrors();
    expect($purchase->fresh()->notes)->toBe('Still editable');

    $newInactive = Medicine::factory()->inactive()->create(['organization_id' => $organization->id]);
    $payload = editPayload($purchase->fresh()->load('items'));
    $payload['items'][] = ['medicine_id' => (string) $newInactive->id, 'quantity' => '1', 'unit_cost' => '10'];
    $this->travelTo(now()->addMinutes(10));
    putPurchase($purchase->fresh(), $payload)->assertSessionHasErrors(['items' => PurchaseFieldRules::ITEMS_MESSAGE]);

    $otherInactive = Supplier::factory()->inactive()->create(['organization_id' => $organization->id]);
    putPurchase($purchase->fresh()->load('items'), editPayload($purchase->fresh()->load('items'), ['supplier_id' => (string) $otherInactive->id]))
        ->assertSessionHasErrors(['supplier_id' => 'Choose a valid supplier.']);
});

test('a failed edit changes nothing, keeps the typed rows and the version it was opened with', function () {
    [, , , $purchase] = draftWorkspace();
    $before = $purchase->fresh()->load('items');

    $payload = editPayload($purchase, ['notes' => 'Typed note']);
    $payload['items'][1]['quantity'] = '0';
    putPurchase($purchase, $payload)->assertSessionHasErrors('items');

    $fresh = $purchase->fresh()->load('items');
    expect($fresh->notes)->toBe($before->notes)->and($fresh->items->pluck('quantity_ordered')->all())->toBe($before->items->pluck('quantity_ordered')->all());

    $html = $this->get(route('purchases.edit', $purchase))->getContent();
    expect($html)->toContain('Typed note')->toContain('name="form_version" value="'.$payload['form_version'].'"');
});

test('header and items are replaced together or not at all', function () {
    [, , , $purchase] = draftWorkspace();
    $saved = 0;
    PurchaseItem::creating(function () use (&$saved): void {
        if (++$saved === 2) {
            throw new RuntimeException('the second line cannot be saved');
        }
    });

    $this->travelTo(now()->addMinutes(5));
    expect(fn () => $this->withoutExceptionHandling()->put(route('purchases.update', $purchase), editPayload($purchase, ['notes' => 'Half saved'])))->toThrow(RuntimeException::class);

    $fresh = $purchase->fresh()->load('items');
    expect($fresh->notes)->not->toBe('Half saved')->and($fresh->items)->toHaveCount(2)->and($fresh->total_amount)->toBe('2500.50');
});

test('the pharmacist and the cashier get 403 on edit and update', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $purchase = Purchase::factory()->withItems()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);

    $this->get(route('purchases.edit', $purchase->fresh()))->assertForbidden();
    $this->put(route('purchases.update', $purchase), editPayload($purchase->load('items'), ['notes' => 'Nope']))->assertForbidden();

    expect($purchase->fresh()->notes)->not->toBe('Nope');
})->with(['pharmacist', 'cashier']);

test('another organizations purchase cannot be edited: 404', function () {
    signedInAs('admin');
    $foreign = Purchase::factory()->withItems()->create();

    $this->get(route('purchases.edit', $foreign))->assertNotFound();
    $this->put(route('purchases.update', $foreign), editPayload($foreign->load('items')))->assertNotFound();
});

test('a purchase of another branch cannot be edited: the administrator is told, nothing is validated or changed', function () {
    [, $organization] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $purchase = Purchase::factory()->withItems()->create(['organization_id' => $organization->id, 'branch_id' => $other->id]);

    $this->get(route('purchases.edit', $purchase))->assertNotFound()->assertSee('This purchase belongs to another branch.');
    $this->put(route('purchases.update', $purchase), editPayload($purchase->load('items'), ['notes' => 'Wrong branch']))
        ->assertNotFound()->assertSee('This purchase belongs to another branch.');

    expect($purchase->fresh()->notes)->not->toBe('Wrong branch');
});

test('a stale edit form from another branch cannot change a purchase after the branch was switched', function () {
    [, $organization, $main, $purchase] = draftWorkspace();
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $payload = editPayload($purchase, ['notes' => 'From the old tab']);

    $this->post(route('branch-context.update'), ['branch_id' => $second->id]);
    $this->put(route('purchases.update', $purchase), $payload)->assertNotFound();

    expect($purchase->fresh()->notes)->not->toBe('From the old tab')->and($purchase->fresh()->branch_id)->toBe($main->id);
});

test('the edit page escapes the notes and the medicine names', function () {
    [, , , $purchase] = draftWorkspace();
    $purchase->forceFill(['notes' => '</textarea><script>alert(1)</script>'])->save();
    $purchase->items->first()->medicine->forceFill(['name' => '<img src=x onerror=alert(2)>'])->save();

    $html = $this->get(route('purchases.edit', $purchase))->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')->not->toContain('<img src=x')->toContain('&lt;/textarea&gt;');
});
