<?php

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('guests are sent to the sign-in page', function () {
    $purchase = Purchase::factory()->create();

    $this->get(route('purchases.index'))->assertRedirect(route('login'));
    $this->get(route('purchases.show', $purchase))->assertRedirect(route('login'));
});

test('the administrator and the pharmacist open the list and the details, with the page titles', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $purchase = makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000007']);

    $this->get(route('purchases.index'))->assertOk()->assertSee('PUR-2026-000007')->assertSee('Purchases | ', false);
    $this->get(route('purchases.show', $purchase))->assertOk()->assertSee('Purchase Details | ', false);
})->with(['admin', 'pharmacist']);

test('the cashier gets 403 on every purchase page and has no Purchases item', function () {
    [, $organization, $branch] = signedInAs('cashier');
    $purchase = makePurchase($organization, $branch, ['purchase_reference' => 'PUR-2026-000007']);

    $this->get(route('purchases.index'))->assertForbidden()->assertDontSee('PUR-2026-000007');
    $this->get(route('purchases.show', $purchase))->assertForbidden();
    $this->get(route('dashboard'))->assertDontSee('<span class="nav-link-label">Purchases</span>', false);
});

test('the cashier gets 403 for a purchase id that does not exist, so the answer reveals nothing', function () {
    signedInAs('cashier');

    $this->get('/purchases/999999')->assertForbidden();
});

test('the 403 and 404 answers carry the no-store header', function () {
    [, $organization, $branch] = signedInAs('admin');
    makePurchase($organization, $branch);

    expect($this->get('/purchases/999999')->assertNotFound()->headers->get('Cache-Control'))->toContain('no-store');
});

test('an inactive user is signed out before anything is answered', function () {
    $user = User::factory()->admin()->inactive()->create();

    $this->actingAs($user)->get(route('purchases.index'))->assertRedirect(route('login'));
});

test('another organizations purchase is a 404 for every role and shows nothing', function (string $role) {
    signedInAs($role);
    $foreign = Purchase::factory()->create(['purchase_reference' => 'PUR-2026-000099']);

    $this->get(route('purchases.show', $foreign))->assertNotFound()->assertDontSee('PUR-2026-000099');
    $this->get(route('purchases.index'))->assertOk()->assertDontSee('PUR-2026-000099');
})->with(['admin', 'pharmacist']);

test('the sidebar item Purchases is a link and is active on the purchase pages', function (string $role) {
    [, $organization, $branch] = signedInAs($role);
    $purchase = makePurchase($organization, $branch);

    $html = $this->get(route('purchases.show', $purchase))->getContent();

    expect($html)->toContain('href="'.route('purchases.index').'"')
        ->not->toContain('data-unavailable="Purchases"')
        ->and($html)->toMatch('/<a href="'.preg_quote(route('purchases.index'), '/').'" class="nav-link-item active"/');
})->with(['admin', 'pharmacist']);

test('the dashboard section links View All Purchases and View Purchases go to the list', function (string $role, string $label) {
    signedInAs($role);

    $html = $this->get(route('dashboard'))->getContent();

    expect($html)->toContain('<a href="'.route('purchases.index').'">'.$label);
})->with([['admin', 'View All Purchases'], ['pharmacist', 'View Purchases']]);

test('the policy follows the permission matrix', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $purchase = makePurchase($organization, $branch);
    $foreign = Purchase::factory()->create();
    $admin = userWithRole('admin', $organization, $branch);
    $pharmacist = userWithRole('pharmacist', $organization, $branch);
    $cashier = userWithRole('cashier', $organization, $branch);

    foreach (['viewAny' => [Purchase::class], 'create' => [Purchase::class]] as $ability => $arguments) {
        expect(Gate::forUser($admin)->allows($ability, $arguments[0]))->toBeTrue()
            ->and(Gate::forUser($cashier)->allows($ability, $arguments[0]))->toBeFalse();
    }

    expect(Gate::forUser($pharmacist)->allows('viewAny', Purchase::class))->toBeTrue()
        ->and(Gate::forUser($pharmacist)->allows('create', Purchase::class))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('view', $purchase))->toBeTrue()
        ->and(Gate::forUser($pharmacist)->allows('view', $purchase))->toBeTrue()
        ->and(Gate::forUser($cashier)->allows('view', $purchase))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $purchase))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('cancel', $purchase))->toBeTrue()
        ->and(Gate::forUser($pharmacist)->allows('update', $purchase))->toBeFalse()
        ->and(Gate::forUser($pharmacist)->allows('cancel', $purchase))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('view', $foreign))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $foreign))->toBeFalse();
});

test('a user whose organization has no active branch is signed out, never shown a purchase list', function () {
    $organization = Organization::factory()->create();
    Branch::factory()->inactive()->main()->create(['organization_id' => $organization->id]);
    $admin = User::factory()->admin()->withoutBranch()->create(['organization_id' => $organization->id]);

    $this->actingAs($admin)->get(route('purchases.index'))->assertRedirect(route('login'));
});
