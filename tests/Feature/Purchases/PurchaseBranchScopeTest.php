<?php

use App\Models\Branch;

test('the list shows only the purchases of the active branch', function () {
    [$admin, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    makePurchase($organization, $main, ['purchase_reference' => 'PUR-2026-000001']);
    makePurchase($organization, $second, ['purchase_reference' => 'PUR-2026-000002']);

    $this->get(route('purchases.index'))->assertSee('PUR-2026-000001')->assertDontSee('PUR-2026-000002')->assertSee('Manage medicine procurement for Main Branch.');

    $this->post(route('branch-context.update'), ['branch_id' => $second->id]);

    $this->get(route('purchases.index'))->assertSee('PUR-2026-000002')->assertDontSee('PUR-2026-000001')->assertSee('Manage medicine procurement for Second Branch.');
});

test('a pharmacist sees only the purchases of the assigned branch and a plain 404 for another branchs purchase', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    makePurchase($organization, $main, ['purchase_reference' => 'PUR-2026-000001']);
    $elsewhere = makePurchase($organization, $other, ['purchase_reference' => 'PUR-2026-000002']);

    $this->get(route('purchases.index'))->assertSee('PUR-2026-000001')->assertDontSee('PUR-2026-000002');

    $response = $this->get(route('purchases.show', $elsewhere))->assertNotFound();
    expect($response->getContent())->not->toContain('PUR-2026-000002')->not->toContain('belongs to another branch');
});

test('an administrator is told a purchase belongs to another branch, with no data of the record', function () {
    [, $organization, $main] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Hidden Branch Name']);
    $elsewhere = makePurchase($organization, $other, ['purchase_reference' => 'PUR-2026-000002', 'total_amount' => '123456.00']);

    $response = $this->get(route('purchases.show', $elsewhere))
        ->assertNotFound()
        ->assertSee('This purchase belongs to another branch. Switch branch context to view it.')
        ->assertSee('Back to Purchases');

    expect($response->getContent())->not->toContain('PUR-2026-000002')->not->toContain('Branch: Hidden Branch Name')->not->toContain('123,456');

    // After switching to that branch the same address opens the purchase.
    $this->post(route('branch-context.update'), ['branch_id' => $other->id]);
    $this->get(route('purchases.show', $elsewhere))->assertOk()->assertSee('PUR-2026-000002');
});

test('an inactive branch is never the working branch, so its purchases cannot be opened', function () {
    [, $organization, $main] = signedInAs('admin');
    $closed = Branch::factory()->inactive()->create(['organization_id' => $organization->id]);
    $purchase = makePurchase($organization, $closed);

    $this->post(route('branch-context.update'), ['branch_id' => $closed->id]);

    $this->get(route('purchases.show', $purchase))->assertNotFound()->assertSee('belongs to another branch');
});
