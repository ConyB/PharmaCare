<?php

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\StockMovement;
use App\Support\ActiveBranch;

test('guests are sent to the sign-in page', function () {
    $medicine = Medicine::factory()->create();

    $this->get(route('stock.index'))->assertRedirect(route('login'));
    $this->get(route('stock.show', $medicine))->assertRedirect(route('login'));
});

test('every role may open Current Stock and Stock Details', function (string $role) {
    [, $organization] = signedInAs($role);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Visible Medicine']);

    $this->get(route('stock.index'))->assertOk()->assertSee('Current Stock | ', false)->assertSee('href="'.route('stock.show', $medicine).'"', false);
    $this->get(route('stock.show', $medicine))->assertOk()->assertSee('Visible Medicine — Stock Details');
})->with(['admin', 'pharmacist', 'cashier']);

test('another organization medicine is a 404 for every role, and a missing one too', function (string $role) {
    signedInAs($role);
    $foreign = Medicine::factory()->create(['name' => 'Foreign Medicine']);

    $this->get(route('stock.show', $foreign))->assertNotFound();
    $this->get('/stock/999999')->assertNotFound();
    $this->get(route('stock.index'))->assertDontSee('Foreign Medicine');
})->with(['admin', 'pharmacist', 'cashier']);

test('the administrator and the pharmacist may open Stock Movements; guests sign in first', function (string $role) {
    signedInAs($role);

    $this->get(route('stock-movements.index'))->assertOk()->assertSee('Stock Movements | ', false);
})->with(['admin', 'pharmacist']);

test('a guest opening Stock Movements is sent to sign in', function () {
    $this->get(route('stock-movements.index'))->assertRedirect(route('login'));
});

test('the cashier gets 403 on Stock Movements before any movement is read', function () {
    [, $organization, $branch] = signedInAs('cashier');
    StockMovement::factory()->create(['medicine_batch_id' => stockBatch(Medicine::factory()->create(['organization_id' => $organization->id]), $branch, 5, '2027-01-01')->id]);

    $sql = statementsOf(fn () => $this->get(route('stock-movements.index'))->assertForbidden());

    expect(collect($sql)->filter(fn (string $query): bool => str_contains($query, 'stock_movements')))->toBeEmpty();
});

test('the policies decide the stock abilities per role', function (string $role, bool $stock, bool $receiving, bool $ledger, bool $adjust) {
    [$user] = signedInAs($role);

    expect($user->can('viewAny', MedicineBatch::class))->toBe($stock)
        ->and($user->can('viewReceivingDetails', MedicineBatch::class))->toBe($receiving)
        ->and($user->can('viewAny', StockMovement::class))->toBe($ledger)
        ->and($user->can('adjust', MedicineBatch::class))->toBe($adjust);
})->with([
    'administrator' => ['admin', true, true, true, true],
    'pharmacist' => ['pharmacist', true, true, true, false],
    'cashier' => ['cashier', true, false, false, false],
]);

test('the sidebar links Current Stock for every role and Stock Movements for the staff only, active on nested pages', function (string $role, bool $ledger) {
    [, $organization] = signedInAs($role);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id]);

    $html = $this->get(route('stock.show', $medicine))->getContent();

    expect($html)->toMatch('#<a href="'.preg_quote(route('stock.index'), '#').'" class="nav-link-item active" title="Current Stock"\s+aria-current="page"#')
        ->not->toContain('data-unavailable="Current Stock"')
        ->not->toContain('data-unavailable="Stock Movements"')
        ->and(str_contains($html, 'href="'.route('stock-movements.index').'"'))->toBe($ledger);

    if ($ledger) {
        expect($this->get(route('stock-movements.index'))->getContent())
            ->toMatch('#<a href="'.preg_quote(route('stock-movements.index'), '#').'" class="nav-link-item active" title="Stock Movements"\s+aria-current="page"#')
            ->toContain('<a href="'.route('stock.index').'" class="nav-link-item " title="Current Stock"');
    }
})->with([
    'administrator' => ['admin', true],
    'pharmacist' => ['pharmacist', true],
    'cashier' => ['cashier', false],
]);

test('an inactive user is signed out instead of seeing stock', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $this->actingAs(userWithRole('pharmacist', $organization, $branch, ['status' => 'Inactive']));

    $this->get(route('stock.index'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('the administrator sees the branch chosen in the shell, and a switch changes every figure', function () {
    [, $organization, $main] = signedInAs('admin');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'name' => 'Switch Medicine', 'reorder_level' => 1]);
    stockBatch($medicine, $main, 7, now()->addYear()->toDateString());
    stockBatch($medicine, $second, 70, now()->addYear()->toDateString());

    $this->get(route('stock.index'))->assertSee('for Main Branch.')->assertSee('<strong class="stat-value">7</strong>', false)->assertDontSee('<td class="numeric">70</td>', false);

    $this->post(route('branch-context.update'), ['branch_id' => $second->id]);

    $this->get(route('stock.index'))->assertSee('for Second Branch.')->assertSee('<strong class="stat-value">70</strong>', false)->assertDontSee('<td class="numeric">7</td>', false);
});

test('a pharmacist always sees the assigned branch, whatever the session says', function () {
    [, $organization, $main] = signedInAs('pharmacist');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $medicine = Medicine::factory()->create(['organization_id' => $organization->id, 'reorder_level' => 1]);
    stockBatch($medicine, $second, 70, now()->addYear()->toDateString());

    $this->withSession([ActiveBranch::SESSION_KEY => $second->id])->get(route('stock.index'))
        ->assertSee('for Main Branch.')->assertDontSee('Second Branch')->assertDontSee('<td class="numeric">70</td>', false);
    $this->post(route('branch-context.update'), ['branch_id' => $second->id])->assertForbidden();
});
