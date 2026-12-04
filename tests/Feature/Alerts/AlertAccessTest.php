<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Organization;
use App\Support\ActiveBranch;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));   // Africa/Kampala
});

dataset('alert pages', ['alerts.low-stock', 'alerts.expiry']);

test('guests are sent to sign in and an inactive user is signed out', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));

    [$cashier] = signedInAs('cashier');
    $cashier->forceFill(['status' => 'Inactive'])->save();

    $this->get(route($route))->assertRedirect(route('login'));
    $this->assertGuest();
})->with('alert pages');

test('every role may open the alert page, with its browser title', function (string $route, string $role) {
    signedInAs($role);

    $title = ['alerts.low-stock' => 'Low Stock Alerts', 'alerts.expiry' => 'Expiry Alerts'][$route];

    $this->get(route($route))->assertOk()->assertSee('<title>'.$title.' | ', false);
})->with('alert pages')->with(['admin', 'pharmacist', 'cashier']);

test('only the active branch appears: another branch and another organization never do, and a branch id from the browser is ignored', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $mine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Main Low Med', 'reorder_level' => 10]);
    stockBatch($mine, $branch, 4, '2027-01-01');
    stockBatch($mine, $other, 500, '2027-01-01');              // plenty in the other branch: still Low Stock here
    $theirs = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Other Branch Med', 'reorder_level' => 10]);
    stockBatch($theirs, $branch, 50, '2027-01-01');            // In Stock here
    stockBatch($theirs, $other, 1, '2027-01-01');              // Low Stock only in the other branch
    $foreign = Medicine::factory()->create(['organization_id' => Organization::factory()->create()->id, 'name' => 'Foreign Med']);

    $html = $this->get(route('alerts.low-stock', ['branch_id' => $other->id]))->getContent();

    expect($html)->toContain('Main Low Med')->not->toContain('Other Branch Med')->not->toContain('Foreign Med')
        ->toMatch('/Main Low Med.*?<td class="numeric"><strong>4<\/strong><\/td>/s');
})->with(['admin', 'pharmacist', 'cashier']);

test('Expiry Alerts lists the active branch only: another branch and another organization never appear', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Shared Med']);
    stockBatch($medicine, $branch, 4, '2026-06-20', ['batch_number' => 'MAIN-SOON']);
    stockBatch($medicine, $other, 9, '2026-06-20', ['batch_number' => 'OTHER-SOON']);
    stockBatch($medicine, $other, 9, '2026-06-01', ['batch_number' => 'OTHER-OLD']);
    $foreign = Medicine::factory()->create(['organization_id' => Organization::factory()->create()->id, 'name' => 'Foreign Med']);
    stockBatch($foreign, Branch::factory()->create(['organization_id' => $foreign->organization_id]), 9, '2026-06-20', ['batch_number' => 'FOREIGN-SOON']);

    $html = $this->get(route('alerts.expiry', ['branch_id' => $other->id]))->getContent();

    expect($html)->toContain('MAIN-SOON')->not->toContain('OTHER-SOON')->not->toContain('OTHER-OLD')
        ->not->toContain('FOREIGN-SOON')->not->toContain('Foreign Med')
        ->toContain('<div><span>Expired Batches</span><strong>0</strong>')
        ->toContain('<div><span>Expiring Soon</span><strong>1</strong>')
        ->toContain('<div><span>Units at Risk</span><strong>4</strong>');
})->with(['admin', 'pharmacist', 'cashier']);

test('the cashier gets the expiry rows with "Awareness only": no buttons, no Batch Details modals, no receiving or cost data', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Cashier Exp Med']);
    stockBatch($medicine, $branch, 5, '2026-06-10', ['batch_number' => 'CASH-OLD', 'purchase_cost' => '777.00']);
    stockBatch($medicine, $branch, 6, '2026-06-20', ['batch_number' => 'CASH-SOON']);

    $html = $this->get(route('alerts.expiry'))->getContent();

    expect($html)->toContain('CASH-OLD')->toContain('CASH-SOON')
        ->and(substr_count($html, '<span class="text-secondary small">Awareness only</span>'))->toBe(2)
        ->and($html)->not->toContain('alert-row-actions')->not->toContain('data-bs-target="#batch-')->not->toContain('id="batch-')
        ->not->toContain('href="'.route('medicines.show', $medicine).'"')->not->toContain('href="'.route('stock.show', $medicine).'"');

    foreach (['Quantity Received', 'Received Date', 'Manufacture Date', 'Supplier', 'Purchase Reference', 'Purchase Cost', 'UGX', '777'] as $hidden) {
        expect($html)->not->toContain($hidden);
    }
});

test('the administrator sees another branch only after switching to it', function () {
    [, $organization] = signedInAs('admin');
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Switched Med', 'reorder_level' => 10]);
    stockBatch($medicine, $other, 2, '2027-01-01');
    stockBatch($medicine, Branch::query()->where('is_main', true)->where('organization_id', $organization->id)->sole(), 90, '2027-01-01');

    $this->get(route('alerts.low-stock'))->assertDontSee('Switched Med');

    $this->withSession([ActiveBranch::SESSION_KEY => $other->id])->get(route('alerts.low-stock'))->assertSee('Switched Med');
});

test('the cashier sees the same rows with "Awareness only": no row buttons, no Go to Purchases', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Cashier Low Med', 'reorder_level' => 10]);
    stockBatch($medicine, $branch, 3, '2027-01-01');
    Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Cashier Out Med']);

    $html = $this->get(route('alerts.low-stock'))->getContent();

    expect(substr_count($html, '<span class="text-secondary small">Awareness only</span>'))->toBe(2)
        ->and($html)->not->toContain('alert-row-actions')
        ->not->toContain('href="'.route('medicines.show', $medicine).'"')
        ->not->toContain('href="'.route('stock.show', $medicine).'"')
        ->not->toContain('Go to Purchases')
        ->not->toContain('href="'.route('purchases.index').'"');
});

test('Go to Purchases is for the administrator only and opens the Purchases list', function (string $role, bool $shown) {
    signedInAs($role);

    $html = $this->get(route('alerts.low-stock'))->getContent();

    expect(str_contains($html, '<a class="btn btn-primary" href="'.route('purchases.index').'"><i data-lucide="shopping-cart" aria-hidden="true"></i>Go to Purchases</a>'))->toBe($shown);
})->with([
    'administrator' => ['admin', true],
    'pharmacist' => ['pharmacist', false],
    'cashier' => ['cashier', false],
]);
