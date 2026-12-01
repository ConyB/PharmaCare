<?php

use App\Models\Branch;
use App\Models\Medicine;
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
