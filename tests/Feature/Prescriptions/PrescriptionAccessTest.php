<?php

use App\Models\Branch;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\Sale;
use App\Policies\PrescriptionPolicy;
use Illuminate\Support\Facades\Gate;

/** Every prescription route of L14. */
dataset('prescription routes', [
    'dispense page' => ['get', 'prescriptions.dispense', true],
    'dispense' => ['post', 'prescriptions.dispense.store', true],
    'list' => ['get', 'prescriptions.index', false],
    'add page' => ['get', 'prescriptions.create', false],
    'add' => ['post', 'prescriptions.store', false],
    'details' => ['get', 'prescriptions.show', true],
    'edit page' => ['get', 'prescriptions.edit', true],
    'edit' => ['put', 'prescriptions.update', true],
    'process' => ['patch', 'prescriptions.process', true],
    'cancel' => ['patch', 'prescriptions.cancel', true],
]);

test('a guest is sent to the sign-in page', function (string $method, string $route, bool $withRecord) {
    $prescription = Prescription::factory()->create();

    $this->{$method}(route($route, $withRecord ? $prescription : []))->assertRedirect(route('login'));
})->with('prescription routes');

test('the Cashier gets 403 on every prescription route, before any lookup and whether or not the record exists', function (string $method, string $route, bool $withRecord) {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    $mine = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);

    $this->{$method}(route($route, $withRecord ? $mine : []))->assertForbidden();
    if ($withRecord) {
        $this->{$method}(route($route, 999999))->assertForbidden();
    }

    expect($mine->fresh()->status->value)->toBe('Pending')
        ->and(Prescription::count())->toBe(1);
})->with('prescription routes');

test('the Cashier gets the Access Denied page at /prescriptions, without any prescription data', function () {
    [$cashier, $organization, $branch] = signedInAs('cashier');
    Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'prescription_reference' => 'PRE-2026-000123']);

    $this->get(route('prescriptions.index'))->assertForbidden()->assertDontSee('PRE-2026-000123');
});

test('another organization\'s prescription is a 404 for every role that may use prescriptions', function (string $role) {
    signedInAs($role);
    $other = Prescription::factory()->create();

    $this->get(route('prescriptions.show', $other))->assertNotFound();
    $this->get(route('prescriptions.edit', $other))->assertNotFound();
    $this->patch(route('prescriptions.process', $other))->assertNotFound();
    $this->patch(route('prescriptions.cancel', $other))->assertNotFound();
    $this->get(route('prescriptions.dispense', $other))->assertNotFound();
    $this->post(route('prescriptions.dispense.store', $other))->assertNotFound();

    expect($other->fresh()->status->value)->toBe('Pending')
        ->and(Sale::count())->toBe(0);
})->with(['admin', 'pharmacist']);

test('another branch\'s prescription is a plain 404 for the Pharmacist and changes nothing', function () {
    [$pharmacist, $organization] = signedInAs('pharmacist');
    $otherBranch = Branch::factory()->create(['organization_id' => $organization->id]);
    $other = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $otherBranch->id, 'prescription_reference' => 'PRE-2026-000777']);

    $this->get(route('prescriptions.show', $other))->assertNotFound()->assertDontSee('PRE-2026-000777');
    $this->patch(route('prescriptions.cancel', $other))->assertNotFound();
    $this->put(route('prescriptions.update', $other), ['prescriber_name' => 'X'])->assertNotFound();

    expect($other->fresh()->status->value)->toBe('Pending');
});

test('the Administrator is told another branch\'s prescription belongs to another branch, with none of its data', function () {
    [$admin, $organization] = signedInAdministrator();
    $otherBranch = Branch::factory()->create(['organization_id' => $organization->id]);
    $other = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $otherBranch->id, 'prescription_reference' => 'PRE-2026-000778', 'prescriber_name' => 'Dr. Hidden']);

    // (The branch's name is in the topbar's branch switcher, so it is not checked here.)
    $this->get(route('prescriptions.show', $other))
        ->assertNotFound()
        ->assertSee('Prescription unavailable.')
        ->assertSee('This prescription belongs to another branch. Switch branch context to view it.')
        ->assertSee('Back to Prescriptions')
        ->assertDontSee('PRE-2026-000778')
        ->assertDontSee('Dr. Hidden');
});

test('the policy: the Administrator and the Pharmacist may use prescriptions of their organization, the Cashier never', function (string $role, bool $allowed) {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole($role, $organization, $branch);
    $mine = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $branch->id]);
    $foreign = Prescription::factory()->create();

    foreach (['view', 'update', 'changeStatus', 'dispense'] as $ability) {
        expect(Gate::forUser($user)->allows($ability, $mine))->toBe($allowed, $ability)
            ->and(Gate::forUser($user)->allows($ability, $foreign))->toBeFalse();
    }
    expect(Gate::forUser($user)->allows('viewAny', Prescription::class))->toBe($allowed)
        ->and(Gate::forUser($user)->allows('create', Prescription::class))->toBe($allowed);
})->with([
    'administrator' => ['admin', true],
    'pharmacist' => ['pharmacist', true],
    'cashier' => ['cashier', false],
]);

test('limitToVisible: the Administrator sees the organization, the Pharmacist the active branch, the Cashier nothing', function () {
    [$organization, $main] = organizationWithMainBranch();
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $here = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $main->id]);
    $there = Prescription::factory()->create(['organization_id' => $organization->id, 'branch_id' => $second->id]);
    Prescription::factory()->create(['organization_id' => Organization::factory()->create()->id]);
    $visible = fn (string $role): array => PrescriptionPolicy::limitToVisible(Prescription::query(), userWithRole($role, $organization, $main), $main)->orderBy('id')->pluck('id')->all();

    expect($visible('admin'))->toBe([$here->id, $there->id])
        ->and($visible('pharmacist'))->toBe([$here->id])
        ->and($visible('cashier'))->toBe([]);
});

test('the sidebar links Prescriptions for the Administrator and the Pharmacist, and stays active on its pages', function (string $role) {
    [$user] = signedInAs($role);
    $prescription = prescriptionFor($user);

    $this->get(route('prescriptions.show', $prescription))
        ->assertSee('href="'.route('prescriptions.index').'"', false)
        ->assertSee('<span class="nav-link-label">Prescriptions</span>', false)
        ->assertDontSee('data-unavailable="Prescriptions"', false);
})->with(['admin', 'pharmacist']);
