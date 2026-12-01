<?php

use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Exceptions\PurchaseRuleViolation;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
use App\Support\PurchaseFieldRules;
use Illuminate\Support\Facades\DB;

/**
 * An Administrator signed in with a supplier and two medicines, ready to post a purchase.
 *
 * @return array{0: User, 1: Organization, 2: Branch, 3: Supplier, 4: Medicine, 5: Medicine}
 */
function purchaseWorkspace(): array
{
    [$admin, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $first = Medicine::factory()->create(['organization_id' => $organization->id]);
    $second = Medicine::factory()->create(['organization_id' => $organization->id]);

    return [$admin, $organization, $branch, $supplier, $first, $second];
}

function postPurchase(array $payload)
{
    return test()->from(route('purchases.create'))->post(route('purchases.store'), $payload);
}

test('a valid purchase is saved as a Draft in the working branch, with exact totals and a server reference', function () {
    [$admin, $organization, $branch, $supplier, $first, $second] = purchaseWorkspace();

    $response = postPurchase(purchasePayload($supplier->id, [[$first->id, 3, '1500.50'], [$second->id, 1, '0.05']], $branch->id, ['notes' => "Line one\r\nLine two", 'supplier_invoice_number' => '  INV   99 ']));

    $purchase = Purchase::firstOrFail();
    $response->assertRedirect(route('purchases.show', $purchase))->assertSessionHas('toast', ['type' => 'success', 'message' => 'Draft purchase created successfully.']);

    expect($purchase->organization_id)->toBe($organization->id)
        ->and($purchase->branch_id)->toBe($branch->id)
        ->and($purchase->supplier_id)->toBe($supplier->id)
        ->and($purchase->created_by)->toBe($admin->id)
        ->and($purchase->received_by)->toBeNull()
        ->and($purchase->received_at)->toBeNull()
        ->and($purchase->status)->toBe(PurchaseStatus::Draft)
        ->and($purchase->purchase_reference)->toBe('PUR-'.now()->format('Y').'-000001')
        ->and($purchase->subtotal)->toBe('4501.55')
        ->and($purchase->total_amount)->toBe('4501.55')
        ->and($purchase->supplier_invoice_number)->toBe('INV 99')
        ->and($purchase->notes)->toBe("Line one\nLine two")
        ->and($purchase->purchase_date->toDateString())->toBe(now()->toDateString());

    $items = $purchase->items;
    expect($items)->toHaveCount(2)
        ->and($items[0]->medicine_id)->toBe($first->id)
        ->and($items[0]->quantity_ordered)->toBe(3)
        ->and($items[0]->quantity_received)->toBe(0)
        ->and($items[0]->unit_cost)->toBe('1500.50')
        ->and($items[0]->line_total)->toBe('4501.50')
        ->and($items[1]->line_total)->toBe('0.05')
        ->and($items[0]->batch_number)->toBeNull()
        ->and($items[0]->expiry_date)->toBeNull();
});

test('references are sequential within the organization and each organization has its own', function () {
    [, $organization, $branch, $supplier, $first] = purchaseWorkspace();

    postPurchase(purchasePayload($supplier->id, [[$first->id, 1, '10']], $branch->id));
    postPurchase(purchasePayload($supplier->id, [[$first->id, 1, '10']], $branch->id));

    expect(Purchase::forOrganization($organization)->orderBy('id')->pluck('purchase_reference')->all())
        ->toBe(['PUR-'.now()->format('Y').'-000001', 'PUR-'.now()->format('Y').'-000002']);

    // Another organization starts at 000001, even though the first has used 1 and 2.
    $other = Purchase::factory()->create(['purchase_reference' => 'PUR-'.now()->format('Y').'-000001']);

    expect($other->exists)->toBeTrue();
});

test('creating a purchase changes no medicine price and creates no stock, batch or movement', function () {
    [, , $branch, $supplier, $first] = purchaseWorkspace();
    $before = $first->fresh()->selling_price;

    postPurchase(purchasePayload($supplier->id, [[$first->id, 5, '123456.78']], $branch->id));

    // Only receiving (L10) creates stock: a Draft makes no batch and no movement.
    expect($first->fresh()->selling_price)->toBe($before)
        ->and(DB::table('medicine_batches')->count())->toBe(0)
        ->and(DB::table('stock_movements')->count())->toBe(0);
});

test('the unit cost is a snapshot: a later catalog change does not touch the saved purchase', function () {
    [, , $branch, $supplier, $first] = purchaseWorkspace();
    postPurchase(purchasePayload($supplier->id, [[$first->id, 2, '1000']], $branch->id));

    $first->forceFill(['selling_price' => '99999.00', 'name' => 'Renamed'])->save();

    $item = PurchaseItem::firstOrFail();
    expect($item->unit_cost)->toBe('1000.00')->and($item->line_total)->toBe('2000.00');
});

test('ownership fields, status, reference and totals sent by the browser are ignored', function () {
    [$admin, $organization, $branch, $supplier, $first] = purchaseWorkspace();
    $foreign = Branch::factory()->create();

    postPurchase(purchasePayload($supplier->id, [[$first->id, 2, '1000']], $branch->id, [
        'organization_id' => 999, 'branch_id' => $foreign->id, 'created_by' => 999, 'received_by' => $admin->id,
        'status' => 'Received', 'purchase_reference' => 'PUR-HACK-1', 'subtotal' => '1.00', 'total_amount' => '1.00', 'received_at' => '2020-01-01',
        'items' => [['medicine_id' => (string) $first->id, 'quantity' => '2', 'unit_cost' => '1000', 'line_total' => '1', 'quantity_received' => '2', 'batch_number' => 'B1', 'expiry_date' => '2030-01-01']],
    ]));

    $purchase = Purchase::firstOrFail();
    expect($purchase->organization_id)->toBe($organization->id)
        ->and($purchase->branch_id)->toBe($branch->id)
        ->and($purchase->created_by)->toBe($admin->id)
        ->and($purchase->received_by)->toBeNull()
        ->and($purchase->status)->toBe(PurchaseStatus::Draft)
        ->and($purchase->purchase_reference)->toStartWith('PUR-'.now()->format('Y'))
        ->and($purchase->total_amount)->toBe('2000.00')
        ->and($purchase->received_at)->toBeNull();

    $item = $purchase->items->first();
    expect($item->line_total)->toBe('2000.00')->and($item->quantity_received)->toBe(0)->and($item->batch_number)->toBeNull()->and($item->expiry_date)->toBeNull();
});

test('only the administrator may open or post the form', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    $this->get(route('purchases.create'))->assertForbidden();
    $this->post(route('purchases.store'), purchasePayload($supplier->id, [[$medicine->id, 1, '10']], $branch->id))->assertForbidden();

    expect(Purchase::count())->toBe(0);
})->with(['pharmacist', 'cashier']);

test('a guest is sent to sign in', function () {
    $this->get(route('purchases.create'))->assertRedirect(route('login'));
    $this->post(route('purchases.store'), [])->assertRedirect(route('login'));
});

test('the purchase is created in the branch the administrator works in now', function () {
    [, $organization, , $supplier, $first] = purchaseWorkspace();
    $second = Branch::factory()->create(['organization_id' => $organization->id]);

    $this->post(route('branch-context.update'), ['branch_id' => $second->id]);
    postPurchase(purchasePayload($supplier->id, [[$first->id, 1, '10']], $second->id));

    expect(Purchase::firstOrFail()->branch_id)->toBe($second->id);
});

test('a form opened in one branch cannot save into another after the branch was switched', function () {
    [, $organization, $main, $supplier, $first] = purchaseWorkspace();
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);

    // The form was opened while working in the main branch; then the Administrator switched branch in another tab.
    $this->post(route('branch-context.update'), ['branch_id' => $second->id]);

    $response = postPurchase(purchasePayload($supplier->id, [[$first->id, 1, '10']], $main->id));

    $response->assertRedirect(route('purchases.create'))->assertSessionHasErrors('form');
    expect(session('errors')->first('form'))->toContain('Second Branch');
    expect(Purchase::count())->toBe(0);

    // The new form shows the new branch.
    $this->get(route('purchases.create'))->assertSee('value="Second Branch"', false);
});

test('a missing, array or foreign branch marker is refused and saves nothing', function (mixed $marker) {
    [, , $branch, $supplier, $first] = purchaseWorkspace();
    $payload = purchasePayload($supplier->id, [[$first->id, 1, '10']], $branch->id, ['form_branch_id' => $marker]);
    if ($marker === 'REMOVE') {
        unset($payload['form_branch_id']);
    }

    postPurchase($payload)->assertSessionHasErrors('form');

    expect(Purchase::count())->toBe(0);
})->with(['REMOVE', [['1']], '0', 'abc']);

test('a branch deactivated before the save is refused inside the transaction', function () {
    [$admin, $organization, , $supplier, $first] = purchaseWorkspace();
    $closed = Branch::factory()->create(['organization_id' => $organization->id]);
    $closed->forceFill(['status' => RecordStatus::Inactive])->save();

    expect(fn () => app(PurchaseService::class)->create($admin, $closed, ['supplier_id' => $supplier->id, 'supplier_invoice_number' => null, 'purchase_date' => now()->toDateString(), 'notes' => null], [['medicine_id' => $first->id, 'quantity' => 1, 'unit_cost' => '10.00']]))
        ->toThrow(PurchaseRuleViolation::class, 'no longer active');

    expect(Purchase::count())->toBe(0);
});

test('a header and its items are saved together or not at all', function () {
    [, , $branch, $supplier, $first, $second] = purchaseWorkspace();
    $saved = 0;
    PurchaseItem::creating(function () use (&$saved): void {
        if (++$saved === 2) {
            throw new RuntimeException('the second line cannot be saved');
        }
    });

    expect(fn () => $this->withoutExceptionHandling()->post(route('purchases.store'), purchasePayload($supplier->id, [[$first->id, 1, '10'], [$second->id, 1, '10']], $branch->id)))
        ->toThrow(RuntimeException::class);

    expect(Purchase::count())->toBe(0)->and(PurchaseItem::count())->toBe(0);
});

test('a failed save keeps everything typed, every item row and the message under the table', function () {
    [, , $branch, $supplier, $first, $second] = purchaseWorkspace();

    postPurchase(purchasePayload($supplier->id, [[$first->id, 2, '10'], [$second->id, 0, '5.5']], $branch->id, ['notes' => 'Keep me', 'supplier_invoice_number' => 'INV-KEEP']))
        ->assertRedirect(route('purchases.create'));

    $html = $this->get(route('purchases.create'))->assertOk()->getContent();

    expect($html)->toContain('Keep me')
        ->toContain('value="INV-KEEP"')
        ->toContain('name="items[0][quantity]" type="number" min="1" step="1" inputmode="numeric" value="2"')
        ->toContain('name="items[1][quantity]" type="number" min="1" step="1" inputmode="numeric" value="0"')
        ->toContain('value="5.5"')
        ->toContain('data-form-error>'.e(PurchaseFieldRules::ITEMS_MESSAGE).'</div>')
        ->toContain('Please correct the highlighted fields.');
    // Only the bad cell is marked.
    expect(substr_count($html, 'is-invalid'))->toBeGreaterThanOrEqual(1)
        ->and($html)->toMatch('/class="form-control\s+is-invalid\s*" name="items\[1\]\[quantity\]"/');
});

test('the same form sent twice makes ONE purchase and sends the second request to it', function () {
    [, , $branch, $supplier, $first] = purchaseWorkspace();
    $payload = purchasePayload($supplier->id, [[$first->id, 1, '10']], $branch->id);

    postPurchase($payload);
    $again = postPurchase($payload);

    expect(Purchase::count())->toBe(1);
    $again->assertRedirect(route('purchases.show', Purchase::first()))->assertSessionHas('toast.type', 'info');
});

test('a failed save releases the token so the corrected form can be sent again', function () {
    [, , $branch, $supplier, $first] = purchaseWorkspace();
    $payload = purchasePayload($supplier->id, [[$first->id, 1, '10']], $branch->id);

    // Fails in the SERVICE (after the token was taken): the supplier is deactivated between the form and the lock.
    $supplier->forceFill(['status' => RecordStatus::Inactive])->save();
    postPurchase($payload)->assertSessionHasErrors();
    expect(Purchase::count())->toBe(0);

    $supplier->forceFill(['status' => RecordStatus::Active])->save();
    postPurchase($payload);

    expect(Purchase::count())->toBe(1);
});

test('a token of one user never sends another user to a purchase', function () {
    [, $organization, $branch, $supplier, $first] = purchaseWorkspace();
    $payload = purchasePayload($supplier->id, [[$first->id, 1, '10']], $branch->id);
    postPurchase($payload);

    $other = userWithRole('admin', $organization, $branch);
    $this->actingAs($other);
    postPurchase($payload);

    expect(Purchase::count())->toBe(2);
});

test('a missing or malformed save token is refused and saves nothing', function (mixed $token) {
    [, , $branch, $supplier, $first] = purchaseWorkspace();
    $payload = purchasePayload($supplier->id, [[$first->id, 1, '10']], $branch->id, ['form_token' => $token]);
    if ($token === 'REMOVE') {
        unset($payload['form_token']);
    }

    postPurchase($payload)->assertSessionHasErrors('form_token');

    expect(Purchase::count())->toBe(0);
})->with(['REMOVE', '', 'short', [['x']], str_repeat('a', 41), str_repeat('!', 40)]);

test('the New Purchase button and the dashboard shortcut link to the form for the administrator only', function () {
    purchaseWorkspace();

    $this->get(route('purchases.index'))->assertSee('href="'.route('purchases.create').'"', false);
    expect($this->get(route('dashboard'))->getContent())->toMatch('/<a href="'.preg_quote(route('purchases.create'), '/').'" class="quick-action/');
});

test('the pharmacist sees no New Purchase button and no Edit Draft button', function () {
    [, $organization, $branch] = signedInAs('pharmacist');
    $purchase = makePurchase($organization, $branch);

    $this->get(route('purchases.index'))->assertDontSee(route('purchases.create'), false);
    $this->get(route('purchases.show', $purchase))->assertDontSee('Edit Draft');
});
