<?php

use App\Enums\RecordStatus;
use App\Exceptions\BranchRuleViolation;
use App\Models\Branch;
use App\Services\BranchService;
use App\Support\ActiveBranch;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    $this->second = Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Second']);
});

function mainBranchIds(int $organizationId): array
{
    return Branch::forOrganization($organizationId)->where('is_main', true)->pluck('id')->all();
}

function submitEdit(object $test, Branch $branch, array $overrides = []): TestResponse
{
    return $test->from(route('branches.index'))->put(route('branches.update', $branch), [
        '_modal' => 'branch-edit', '_record' => $branch->id, ...branchPayload(['code' => $branch->code, 'name' => $branch->name]), ...$overrides,
    ]);
}

test('adding with the main box ticked transfers the designation and leaves exactly one main branch', function () {
    $this->from(route('branches.index'))->post(route('branches.store'), ['_modal' => 'branch-add', ...branchPayload(['is_main' => '1'])])
        ->assertSessionHas('toast.message', 'Branch added successfully.');

    $created = Branch::query()->where('code', 'TB1')->firstOrFail();
    expect(mainBranchIds($this->organization->id))->toBe([$created->id]);
});

test('adding without the box keeps the current main branch', function () {
    $this->post(route('branches.store'), branchPayload());

    expect(mainBranchIds($this->organization->id))->toBe([$this->main->id]);
});

test('ticking the box on an edit transfers main and says so', function () {
    submitEdit($this, $this->second, ['is_main' => '1'])
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Main branch updated successfully.']);

    expect(mainBranchIds($this->organization->id))->toBe([$this->second->id]);
});

test('an unticked or absent box on another branch changes nothing', function () {
    submitEdit($this, $this->second)->assertSessionHas('toast.message', 'Branch updated successfully.');
    submitEdit($this, $this->second, ['is_main' => '0'])->assertSessionHasNoErrors();

    expect(mainBranchIds($this->organization->id))->toBe([$this->main->id]);
});

test('the main designation cannot simply be unticked, but a disabled box (absent) changes nothing', function () {
    submitEdit($this, $this->main, ['is_main' => '0'])
        ->assertSessionHasErrors(['status' => 'Designate another active branch as Main instead of unsetting the only Main Branch.'])
        ->assertSessionMissing('toast');
    submitEdit($this, $this->main)->assertSessionHasNoErrors();

    expect(mainBranchIds($this->organization->id))->toBe([$this->main->id]);
});

test('only an active branch can become main', function () {
    $this->second->forceFill(['status' => RecordStatus::Inactive])->save();

    submitEdit($this, $this->second, ['is_main' => '1'])->assertSessionHasErrors(['status' => 'The Main Branch must remain active.']);

    expect(mainBranchIds($this->organization->id))->toBe([$this->main->id]);
});

test('the main branch cannot be deactivated', function () {
    $this->patch(route('branches.deactivate', $this->main))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'Assign another active branch as the Main Branch before deactivating this branch.']);

    expect($this->main->fresh()->status)->toBe(RecordStatus::Active);
});

test('a branch with active staff cannot be deactivated, but inactive staff do not block it', function () {
    $staff = userWithRole('cashier', $this->organization, $this->second);

    $this->patch(route('branches.deactivate', $this->second))
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => 'Reassign active staff before deactivating this branch.']);
    expect($this->second->fresh()->status)->toBe(RecordStatus::Active);

    $staff->forceFill(['status' => RecordStatus::Inactive])->save();
    $this->patch(route('branches.deactivate', $this->second))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Branch deactivated successfully.']);
    expect($this->second->fresh()->status)->toBe(RecordStatus::Inactive)
        ->and($staff->fresh()->branch_id)->toBe($this->second->id);
});

test('activate and deactivate are safe to repeat', function () {
    $this->patch(route('branches.deactivate', $this->second))->assertSessionHas('toast.type', 'success');
    $this->patch(route('branches.deactivate', $this->second))->assertSessionHas('toast', ['type' => 'info', 'message' => 'This branch is already inactive.']);
    expect($this->second->fresh()->status)->toBe(RecordStatus::Inactive);

    $this->patch(route('branches.activate', $this->second))->assertSessionHas('toast', ['type' => 'success', 'message' => 'Branch activated successfully.']);
    $this->patch(route('branches.activate', $this->second))->assertSessionHas('toast', ['type' => 'info', 'message' => 'This branch is already active.']);
    expect($this->second->fresh()->status)->toBe(RecordStatus::Active);
});

test('the service reads the branch under the lock, so a stale copy cannot break a rule', function () {
    $service = app(BranchService::class);
    $staleMain = Branch::query()->find($this->second->id); // loaded while it was not main
    $this->second->forceFill(['is_main' => true])->save();
    $this->main->forceFill(['is_main' => false])->save();

    expect(fn () => $service->deactivate($staleMain))->toThrow(BranchRuleViolation::class);

    $staleActive = Branch::query()->find($this->main->id);
    $this->main->forceFill(['status' => RecordStatus::Inactive])->save();
    expect($service->deactivate($staleActive))->toBeFalse();
});

test('an administrator working in a deactivated branch falls back to the main branch', function () {
    $active = app(ActiveBranch::class);
    expect($active->branchFor($this->admin, $this->second->id)->is($this->second))->toBeTrue();

    $this->withSession([ActiveBranch::SESSION_KEY => $this->second->id])->patch(route('branches.deactivate', $this->second));

    expect($active->branchFor($this->admin, $this->second->id)->is($this->main))->toBeTrue();
    $this->withSession([ActiveBranch::SESSION_KEY => $this->second->id])->get(route('dashboard'))
        ->assertOk()->assertSee('<option value="'.$this->main->id.'" selected>', false);
});
