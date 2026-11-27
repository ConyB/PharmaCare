<?php

use App\Enums\RecordStatus;
use App\Models\Branch;
use App\Support\ActiveBranch;

test('an administrator can switch to another active branch of their organization', function () {
    [$organization, $main] = organizationWithMainBranch();
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $admin = userWithRole('admin', $organization, $main);

    $this->actingAs($admin)->get('/dashboard')->assertSee('Main Branch');

    $this->post('/branch-context', ['branch_id' => $second->id])
        ->assertRedirect()
        ->assertSessionHas(ActiveBranch::SESSION_KEY, $second->id)
        ->assertSessionHas('toast.type', 'success');

    $this->get('/dashboard')->assertSee('Second Branch');
});

test('the switch never rewrites the users own assigned branch', function () {
    [$organization, $main] = organizationWithMainBranch();
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $admin = userWithRole('admin', $organization, $main);

    $this->actingAs($admin)->post('/branch-context', ['branch_id' => $second->id]);

    expect($admin->fresh()->branch_id)->toBe($main->id);
});

test('another organizations branch is rejected', function () {
    [$organization, $main] = organizationWithMainBranch();
    [, $foreign] = organizationWithMainBranch('Foreign Main');
    $admin = userWithRole('admin', $organization, $main);

    $this->actingAs($admin)->from('/dashboard')->post('/branch-context', ['branch_id' => $foreign->id])
        ->assertSessionHasErrors('branch_id')
        ->assertSessionMissing(ActiveBranch::SESSION_KEY);
});

test('an inactive branch is rejected', function () {
    [$organization, $main] = organizationWithMainBranch();
    $inactive = Branch::factory()->inactive()->create(['organization_id' => $organization->id]);
    $admin = userWithRole('admin', $organization, $main);

    $this->actingAs($admin)->from('/dashboard')->post('/branch-context', ['branch_id' => $inactive->id])
        ->assertSessionHasErrors('branch_id');
});

test('"all" is not a branch', function () {
    [$organization, $main] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, $main);

    $this->actingAs($admin)->from('/dashboard')->post('/branch-context', ['branch_id' => 'all'])
        ->assertSessionHasErrors('branch_id');
});

test('pharmacists and cashiers cannot switch branches', function (string $role) {
    [$organization, $main] = organizationWithMainBranch();
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $user = userWithRole($role, $organization, $main);

    $this->actingAs($user)->post('/branch-context', ['branch_id' => $second->id])->assertForbidden();

    $this->get('/dashboard')->assertDontSee('id="activeBranch"', false)->assertSee('topbar-branch-readonly', false);
})->with(['pharmacist', 'cashier']);

test('a submitted branch_id never moves a pharmacist off their assigned branch', function () {
    [$organization, $main] = organizationWithMainBranch('Main Branch');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $pharmacist = userWithRole('pharmacist', $organization, $main);

    $this->actingAs($pharmacist)->withSession([ActiveBranch::SESSION_KEY => $second->id])
        ->get('/dashboard?branch_id='.$second->id)
        ->assertSee('Main Branch')
        ->assertDontSee('Second Branch');
});

test('if the chosen branch becomes inactive the administrator falls back to the active main branch', function () {
    [$organization, $main] = organizationWithMainBranch('Main Branch');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $admin = userWithRole('admin', $organization, $main);

    $this->actingAs($admin)->post('/branch-context', ['branch_id' => $second->id]);
    $this->get('/dashboard')->assertSee('Second Branch');

    $second->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->get('/dashboard')->assertOk()->assertSee('Main Branch');
});

test('a session value pointing at another organizations branch is ignored', function () {
    [$organization, $main] = organizationWithMainBranch('Main Branch');
    [, $foreign] = organizationWithMainBranch('Foreign Main');
    $admin = userWithRole('admin', $organization, $main);

    $this->actingAs($admin)->withSession([ActiveBranch::SESSION_KEY => $foreign->id])
        ->get('/dashboard')
        ->assertSee('Main Branch')
        ->assertDontSee('Foreign Main');
});

test('the administrator starts on their assigned active branch, else the main branch, after login', function () {
    [$organization, $main] = organizationWithMainBranch('Main Branch');
    $second = Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Second Branch']);
    $admin = userWithRole('admin', $organization, $second);

    $this->post('/login', ['identity' => $admin->email, 'password' => 'password']);

    $this->get('/dashboard')->assertSee('Second Branch');

    $admin->forceFill(['branch_id' => null])->save();
    auth()->logout();
    $this->post('/login', ['identity' => $admin->email, 'password' => 'password']);

    $this->get('/dashboard')->assertSee('Main Branch');
});

test('the branch switcher lists only active branches of the organization', function () {
    [$organization, $main] = organizationWithMainBranch('Main Branch');
    Branch::factory()->create(['organization_id' => $organization->id, 'name' => 'Open Branch']);
    Branch::factory()->inactive()->create(['organization_id' => $organization->id, 'name' => 'Closed Branch']);
    [, $foreign] = organizationWithMainBranch('Foreign Main');
    $admin = userWithRole('admin', $organization, $main);

    $this->actingAs($admin)->get('/dashboard')
        ->assertSee('Open Branch')
        ->assertDontSee('Closed Branch')
        ->assertDontSee('Foreign Main')
        ->assertDontSee('All Branches');
});
