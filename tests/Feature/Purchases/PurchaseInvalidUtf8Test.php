<?php

use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Supplier;

// Bytes that are not valid UTF-8 must be replaced (as Customers and Users do), never reach MySQL, never cause a 500.
const BROKEN = "bad\xFF\xFEbytes";

test('a New Purchase with invalid UTF-8 in the invoice number or notes is saved with the bad bytes replaced', function (string $field) {
    [, $organization, $branch] = signedInAs('admin');
    $supplier = Supplier::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    $response = $this->from(route('purchases.create'))
        ->post(route('purchases.store'), purchasePayload($supplier->id, [[$medicine->id, 1, '10']], $branch->id, [$field => BROKEN]));

    $purchase = Purchase::firstOrFail();
    $response->assertRedirect(route('purchases.show', $purchase));

    expect(mb_check_encoding((string) $purchase->{$field}, 'UTF-8'))->toBeTrue()
        ->and($purchase->{$field})->toStartWith('bad')->toEndWith('bytes');
})->with(['supplier_invoice_number', 'notes']);

test('an Edit with invalid UTF-8 in the invoice number or notes is saved with the bad bytes replaced', function (string $field) {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = Purchase::factory()->withItems([[1, '10']])->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'created_by' => $admin->id]);
    $payload = purchasePayload($purchase->supplier_id, [[$purchase->items()->first()->medicine_id, 1, '10']], $branch->id, [
        $field => BROKEN,
        'purchase_date' => $purchase->purchase_date->toDateString(),
        'form_version' => (string) $purchase->updated_at->getTimestamp(),
    ]);
    unset($payload['form_token'], $payload['form_branch_id']);

    $this->travelTo(now()->addMinutes(5));
    $response = $this->from(route('purchases.edit', $purchase))->put(route('purchases.update', $purchase), $payload);

    $response->assertRedirect(route('purchases.show', $purchase));

    $saved = $purchase->fresh();
    expect(mb_check_encoding((string) $saved->{$field}, 'UTF-8'))->toBeTrue()
        ->and($saved->{$field})->toStartWith('bad')->toEndWith('bytes');
})->with(['supplier_invoice_number', 'notes']);
