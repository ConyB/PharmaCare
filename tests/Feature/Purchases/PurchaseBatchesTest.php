<?php

use App\Models\MedicineBatch;
use App\Services\PurchaseService;

test('after receiving, the details show the received quantities, the batch count, who received it and the batches of each item', function () {
    [$pharmacist, $organization, $branch] = signedInAs('pharmacist');
    $purchase = draftToReceive($organization, $branch, [10, 4]);
    [$first, $second] = $purchase->items->all();
    app(PurchaseService::class)->receive($pharmacist, $branch, $purchase, receivePayload($purchase, [
        $first->id => [['A-1', 6, null, '2027-01-31'], ['A-2', 4, null, '2027-03-31']],
        $second->id => [['B-1', 4, null, '2028-12-01']],
    ]));

    $html = $this->get(route('purchases.show', $purchase))->assertOk()->getContent();

    expect($html)->toContain('<dt>Received By</dt><dd>'.e($pharmacist->name).'</dd>')
        ->toContain('<td class="numeric">10</td>')
        ->toContain('<td>2 Batches</td>')
        ->toContain('<td>1 Batch</td>')
        ->toContain('<span class="badge-status success">Received</span>')
        ->toContain('<div><strong>A-1</strong><span>6 units · Main Branch · Expiry: 31 Jan 2027</span></div>')
        ->toContain('<div><strong>A-2</strong><span>4 units · Main Branch · Expiry: 31 Mar 2027</span></div>')
        ->toContain('<div><strong>B-1</strong><span>4 units · Main Branch · Expiry: 01 Dec 2028</span></div>')
        ->not->toContain('No batches have been received for this item.')
        ->not->toContain(route('purchases.receive', $purchase));

    // The received quantity cell of each item: 10 then 4.
    preg_match_all('/<td class="numeric">(\d+)<\/td><td class="numeric">(\d+)<\/td>/', str_replace(["\n", '  '], '', $html), $cells);
    expect($cells[2])->toBe(['10', '4']);
});

test('batch numbers in the View Batches modal are escaped', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [2]);
    $item = $purchase->items->first();
    app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase, [$item->id => [['<script>alert(1)</script>', 2, null, '2030-01-01']]]));

    $html = $this->get(route('purchases.show', $purchase))->getContent();

    expect($html)->toContain('<strong>&lt;script&gt;alert(1)&lt;/script&gt;</strong>')->not->toContain('<script>alert(1)</script>');
});

test('the View Batches modal lists only the item\'s own batches', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [2]);
    $item = $purchase->items->first();
    MedicineBatch::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'medicine_id' => $item->medicine_id, 'batch_number' => 'NOT-THIS-PURCHASE']);
    app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase));

    $this->get(route('purchases.show', $purchase))->assertSee('<td>1 Batch</td>', false)->assertDontSee('NOT-THIS-PURCHASE');
});

test('a real receive makes the supplier history count the purchase, with no change to its query', function () {
    [$admin, $organization, $branch] = signedInAs('admin');
    $purchase = draftToReceive($organization, $branch, [2]);
    $purchase->supplier->forceFill(['name' => 'Received Supplier'])->save();
    $purchase->forceFill(['purchase_date' => '2026-03-05'])->save();

    app(PurchaseService::class)->receive($admin, $branch, $purchase, receivePayload($purchase));

    preg_match('/data-supplier-details="([^"]*Received Supplier[^"]*)"/', $this->get(route('suppliers.index'))->getContent(), $match);
    $history = json_decode(html_entity_decode($match[1]), true)['purchases'];

    expect($history['total'])->toBe('UGX 2,001')->and($history['last_date'])->toBe('05 Mar 2026');
});
