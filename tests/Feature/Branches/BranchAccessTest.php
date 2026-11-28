<?php

use App\Models\Branch;

/** @return list<array{string, string}> every branch route as [method, url] for an existing branch */
function branchRoutesFor(Branch $branch): array
{
    return [
        ['get', route('branches.index')],
        ['post', route('branches.store')],
        ['put', route('branches.update', $branch)],
        ['patch', route('branches.activate', $branch)],
        ['patch', route('branches.deactivate', $branch)],
    ];
}

test('guests are sent to the sign-in page on every branch route', function () {
    [, $main] = organizationWithMainBranch();

    foreach (branchRoutesFor($main) as [$method, $url]) {
        $this->{$method}($url)->assertRedirect(route('login'));
    }
});

test('a pharmacist and a cashier get 403 on every branch route', function (string $role) {
    [$organization, $main] = organizationWithMainBranch();
    $other = Branch::factory()->create(['organization_id' => $organization->id]);
    $this->actingAs(userWithRole($role, $organization, $main));

    foreach (branchRoutesFor($other) as [$method, $url]) {
        $this->{$method}($url, branchPayload())->assertForbidden();
    }
})->with(['pharmacist', 'cashier']);

test('the administrator can open the list', function () {
    signedInAdministrator();

    $this->get(route('branches.index'))->assertOk()->assertSee('Branches | ', false)->assertSee('Main Branch');
});

test('another organizations branch is a 404 on update, activate and deactivate', function () {
    signedInAdministrator();
    $foreign = Branch::factory()->create();

    $this->put(route('branches.update', $foreign), branchPayload())->assertNotFound();
    $this->patch(route('branches.activate', $foreign))->assertNotFound();
    $this->patch(route('branches.deactivate', $foreign))->assertNotFound();
    expect($foreign->fresh()->status->value)->toBe('Active')->and($foreign->fresh()->name)->toBe($foreign->name);
});

test('there is no delete route and no details page', function () {
    [, , $main] = signedInAdministrator();

    $this->delete(route('branches.update', $main))->assertStatus(405);
    $this->get(route('branches.update', $main))->assertStatus(405);
    expect(Branch::query()->count())->toBe(1);
});

test('the sidebar item links to the branches page and stays active there', function () {
    signedInAdministrator();

    $this->get(route('branches.index'))
        ->assertSee('href="'.route('branches.index').'"', false)
        ->assertSee('nav-link-item active', false);
});
