<?php

use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\MedicineBatch;
use App\Models\Purchase;
use App\Models\User;

test('guests are sent to the sign-in page', function () {
    $purchase = Purchase::factory()->withItems()->create();

    $this->get(route('purchases.receive', $purchase))->assertRedirect(route('login'));
    $this->post(route('purchases.receive.store', $purchase), [])->assertRedirect(route('login'));
});

test('the administrator and the pharmacist open the Receive Stock page', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $purchase = draftToReceive($organization, $branch);

    $this->get(route('purchases.receive', $purchase))->assertOk()->assertSee('Receive Stock | ', false);
})->with(['admin', 'pharmacist']);

test('the cashier gets 403 on the page and the save, whether or not the purchase exists', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $purchase = draftToReceive($organization, $branch);

    $this->get(route('purchases.receive', $purchase))->assertForbidden();
    $this->post(route('purchases.receive.store', $purchase), receivePayload($purchase))->assertForbidden();
    $this->get('/purchases/999999/receive')->assertForbidden();
    $this->post('/purchases/999999/receive', [])->assertForbidden();

    expect(MedicineBatch::count())->toBe(0)->and($purchase->fresh()->status)->toBe(PurchaseStatus::Draft);
});

test('an inactive user is signed out before anything is answered', function () {
    $user = User::factory()->pharmacist()->inactive()->create();
    $purchase = Purchase::factory()->withItems()->create();

    $this->actingAs($user)->get(route('purchases.receive', $purchase))->assertRedirect(route('login'));
});

test('another organization\'s purchase is a 404 and nothing is received', function (string $role) {
    signedInAs($role);
    $foreign = Purchase::factory()->withItems()->create();

    $this->get(route('purchases.receive', $foreign))->assertNotFound();
    $this->post(route('purchases.receive.store', $foreign), receivePayload($foreign))->assertNotFound();

    expect(MedicineBatch::count())->toBe(0)->and($foreign->fresh()->status)->toBe(PurchaseStatus::Draft);
})->with(['admin', 'pharmacist']);

test('another branch\'s purchase: a plain 404 for the pharmacist, the switch-branch message without data for the administrator', function (string $role) {
    [, $organization] = signedInAs($role);
    $other = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Hidden Branch Name']);
    $elsewhere = draftToReceive($organization, $other);
    $elsewhere->forceFill(['purchase_reference' => 'PUR-2026-000777'])->save();

    $page = $this->get(route('purchases.receive', $elsewhere))->assertNotFound()->getContent();
    $save = $this->post(route('purchases.receive.store', $elsewhere), receivePayload($elsewhere))->assertNotFound()->getContent();

    // (The Administrator's branch switcher lists every active branch by name; the page itself shows nothing of the purchase.)
    foreach ([$page, $save] as $html) {
        expect($html)->not->toContain('PUR-2026-000777')->not->toContain('Receiving into')->not->toContain('receiving-item');

        if ($role === 'admin') {
            expect($html)->toContain('This purchase belongs to another branch. Switch to its branch before receiving.');
        } else {
            expect($html)->not->toContain('belongs to another branch');
        }
    }

    expect(MedicineBatch::count())->toBe(0);
})->with(['admin', 'pharmacist']);

test('a form opened in one branch cannot be saved after the administrator switched branch', function () {
    [, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $purchase = draftToReceive($organization, $main);
    $payload = receivePayload($purchase);

    $this->get(route('purchases.receive', $purchase))->assertOk();
    $this->post(route('branch-context.update'), ['branch_id' => $second->id]);

    $this->post(route('purchases.receive.store', $purchase), $payload)->assertNotFound()->assertSee('Switch to its branch before receiving.');

    expect(MedicineBatch::count())->toBe(0)->and($purchase->fresh()->status)->toBe(PurchaseStatus::Draft);

    // Back in the purchase's branch, the same form saves.
    $this->post(route('branch-context.update'), ['branch_id' => $main->id]);
    $this->post(route('purchases.receive.store', $purchase), $payload)->assertRedirect(route('purchases.show', $purchase));
    expect($purchase->fresh()->status)->toBe(PurchaseStatus::Received);
});

test('the purchase of an inactive branch cannot be received', function () {
    [, $organization] = signedInAs('admin');
    $closed = Branch::factory()->inactive()->create(['organization_id' => $organization->id]);
    $purchase = draftToReceive($organization, $closed);

    $this->post(route('branch-context.update'), ['branch_id' => $closed->id]);

    $this->get(route('purchases.receive', $purchase))->assertNotFound();
    $this->post(route('purchases.receive.store', $purchase), receivePayload($purchase))->assertNotFound();

    expect(MedicineBatch::count())->toBe(0);
});

test('a received or cancelled purchase sends the page to its details with the frozen warning', function (PurchaseStatus $status) {
    [, $organization, $branch] = signedInAs('pharmacist');
    $purchase = makePurchase($organization, $branch, ['status' => $status]);

    $this->get(route('purchases.receive', $purchase))
        ->assertRedirect(route('purchases.show', $purchase))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'This purchase is not eligible for stock receiving.']);
})->with([PurchaseStatus::Received, PurchaseStatus::Cancelled]);

test('the pharmacist dashboard Receive Stock shortcut opens the unfiltered purchase list', function () {
    signedInAs('pharmacist');

    $html = $this->get(route('dashboard'))->assertOk()->getContent();

    expect($html)->toMatch('/<a href="'.preg_quote(route('purchases.index'), '/').'" class="quick-action[^"]*">\s*<span class="quick-action-icon"><i data-lucide="package-check"[^>]*><\/i><\/span>\s*<span><strong>Receive Stock<\/strong>/')
        ->not->toContain('data-unavailable="Receive Stock"');
});

test('the sidebar keeps Purchases active on the Receive Stock page', function () {
    [, $organization, $branch] = signedInAs('pharmacist');
    $purchase = draftToReceive($organization, $branch);

    $html = $this->get(route('purchases.receive', $purchase))->getContent();

    expect($html)->toContain('<a href="'.route('purchases.index').'" class="nav-link-item active"');
});
