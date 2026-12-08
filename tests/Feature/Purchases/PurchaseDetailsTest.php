<?php

use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Models\Purchase;
use App\Models\Supplier;

test('the details show the summary, the items, the supplier and the exact totals', function (string $creatorName) {
    [$organization, $branch] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, $branch, ['name' => $creatorName]);
    $this->actingAs($admin);
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id, 'name' => 'Kampala Wholesale', 'contact_person' => 'Jane', 'phone' => '+256 700 000000']);
    $purchase = Purchase::factory()->withItems([[3, '1500.50'], [1, '0.05']])->create([
        'organization_id' => $organization->id, 'branch_id' => $branch->id, 'supplier_id' => $supplier->id, 'created_by' => $admin->id,
        'purchase_reference' => 'PUR-2026-000001', 'supplier_invoice_number' => 'INV-77', 'purchase_date' => '2026-03-05',
    ]);

    $html = $this->get(route('purchases.show', $purchase))->assertOk()->getContent();

    expect($html)->toContain('PUR-2026-000001')
        ->toContain('Branch: Main Branch')
        ->toContain('05 Mar 2026')
        ->toContain('INV-77')
        ->toContain(e($admin->name))   // the page prints it escaped: O&#039;Connell
        ->toContain('Not yet received')
        ->toContain('Kampala Wholesale')
        ->toContain('Jane · +256 700 000000')
        ->toContain('UGX 1,500.50')
        ->toContain('UGX 4,501.50')
        ->toContain('UGX 0.05')
        ->toContain('UGX 4,501.55');
})->with([
    'a plain name' => 'Grace Nakato',
    // Faker gives a name with an apostrophe about once in 60 runs (O'Connell, D'Amore); Blade prints it escaped.
    'a name with an apostrophe' => "Sean O'Connell",
]);

test('a Draft has the Receive Stock link, 0 Batches and a View Batches modal that says none were received', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $purchase = Purchase::factory()->withItems()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);
    $item = $purchase->items->first();

    $html = $this->get(route('purchases.show', $purchase))->getContent();

    expect($html)->toContain('<a class="btn btn-primary" href="'.route('purchases.receive', $purchase).'"><i data-lucide="package-check" aria-hidden="true"></i>Receive Stock</a>')
        ->toContain('<td>0 Batches</td>')
        ->toContain('data-bs-target="#item-batches-'.$item->id.'"')
        ->toContain('id="item-batches-'.$item->id.'-title">'.e($item->medicine->name).' Batches</h2>')
        ->toContain('No batches have been received for this item.')
        ->not->toContain('data-unavailable="Receive Stock"')
        ->not->toContain('data-unavailable="Batch details"');
})->with(['admin', 'pharmacist']);

test('a received or cancelled purchase has no Receive Stock link', function (PurchaseStatus $status) {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = makePurchase($organization, $branch, ['status' => $status]);

    $this->get(route('purchases.show', $purchase))->assertOk()->assertDontSee(route('purchases.receive', $purchase), false)->assertSee($status->value);
})->with([PurchaseStatus::Received, PurchaseStatus::Cancelled]);

test('the notes are escaped and keep their line breaks', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = makePurchase($organization, $branch, ['notes' => "Line one\nLine <b>two</b>"]);

    $html = $this->get(route('purchases.show', $purchase))->getContent();

    expect($html)->toContain('Line one<br />')->toContain('Line &lt;b&gt;two&lt;/b&gt;')->not->toContain('<b>two</b>');
});

test('a purchase without notes or invoice shows dashes', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = makePurchase($organization, $branch);

    $html = $this->get(route('purchases.show', $purchase))->getContent();

    expect($html)->toContain('<dt>Invoice Number</dt><dd>—</dd>')->toContain('<dt>Notes</dt><dd>—</dd>');
});

test('a received purchase shows who received it', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = makePurchase($organization, $branch, ['status' => PurchaseStatus::Received, 'received_by' => $admin->id, 'received_at' => now()]);

    $this->get(route('purchases.show', $purchase))->assertSee('<dt>Received By</dt><dd>'.e($admin->name).'</dd>', false);
});

test('the details page opens the purchase of a medicine that was deactivated later, unchanged', function () {
    [, $organization, $branch] = signedInAs('admin');
    $purchase = Purchase::factory()->withItems([[2, '1000.00']])->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);
    $purchase->items->first()->medicine->forceFill(['status' => RecordStatus::Inactive, 'selling_price' => '99999.00'])->save();

    $this->get(route('purchases.show', $purchase))->assertOk()->assertSee('UGX 1,000')->assertSee('UGX 2,000');
});
