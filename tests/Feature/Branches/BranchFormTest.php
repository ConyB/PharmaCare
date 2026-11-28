<?php

use App\Models\Branch;
use App\Models\Organization;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
});

function addBranch(object $test, array $overrides = []): TestResponse
{
    return $test->from(route('branches.index'))->post(route('branches.store'), ['_modal' => 'branch-add', ...branchPayload($overrides)]);
}

function editBranch(object $test, Branch $branch, array $overrides = []): TestResponse
{
    return $test->from(route('branches.index'))->put(route('branches.update', $branch), [
        '_modal' => 'branch-edit', '_record' => $branch->id, ...branchPayload($overrides),
    ]);
}

test('adding a branch normalises the values and sets ownership on the server', function () {
    $other = Organization::factory()->create();

    addBranch($this, [
        'name' => '  Ntinda   Road  ', 'code' => ' ab 12 ', 'email' => 'Hello@Example.TEST',
        'organization_id' => $other->id, 'status' => 'Inactive',
    ])->assertRedirect(route('branches.index'))->assertSessionHas('toast', ['type' => 'success', 'message' => 'Branch added successfully.']);

    $branch = Branch::query()->where('code', 'AB 12')->firstOrFail();
    expect($branch->name)->toBe('Ntinda Road')
        ->and($branch->email)->toBe('hello@example.test')
        ->and($branch->organization_id)->toBe($this->organization->id)
        ->and($branch->status->value)->toBe('Active')
        ->and($branch->is_main)->toBeFalse();
});

test('phone and email are optional', function () {
    addBranch($this, ['phone' => '', 'email' => ''])->assertSessionHasNoErrors();

    $branch = Branch::query()->where('code', 'TB1')->firstOrFail();
    expect($branch->phone)->toBeNull()->and($branch->email)->toBeNull();
});

test('required fields and their messages', function () {
    addBranch($this, ['name' => '   ', 'code' => '', 'address' => ''])
        ->assertSessionHasErrors(['name' => 'Branch name is required.', 'code' => 'Branch code is required.', 'address' => 'Branch address is required.'])
        ->assertSessionMissing('toast');
    expect(Branch::query()->count())->toBe(1);
});

test('maximum lengths, phone pattern and email format', function () {
    addBranch($this, ['name' => str_repeat('a', 151), 'code' => str_repeat('b', 21), 'address' => str_repeat('c', 501), 'email' => str_repeat('d', 150).'@x.test', 'phone' => '+'.str_repeat('1', 30)])
        ->assertSessionHasErrors([
            'name' => 'Branch name must not exceed 150 characters.',
            'code' => 'Branch code must not exceed 20 characters.',
            'address' => 'Branch address must not exceed 500 characters.',
            'phone' => 'Enter a valid phone number.',
        ]);
    addBranch($this, ['email' => str_repeat('d', 150).'@x.test'])->assertSessionHasErrors('email');
    addBranch($this, ['email' => 'not-an-email', 'phone' => 'abc'])->assertSessionHasErrors(['email' => 'Enter a valid email address.', 'phone' => 'Enter a valid phone number.']);
    addBranch($this, ['name' => 'Exact', 'code' => str_repeat('b', 20), 'phone' => '0700 000-000'])->assertSessionHasNoErrors();
});

test('non-text values are rejected without an error page', function () {
    addBranch($this, ['name' => ['x'], 'code' => ['y']])->assertRedirect()->assertSessionHasErrors(['name', 'code']);
});

test('the code is unique within the organization, whatever its case, but may repeat in another organization', function () {
    Branch::factory()->create(['organization_id' => $this->organization->id, 'code' => 'DUP']);
    Branch::factory()->create(['code' => 'ELSEWHERE']);

    addBranch($this, ['code' => 'dup'])->assertSessionHasErrors(['code' => 'Branch code must be unique.']);
    addBranch($this, ['code' => 'elsewhere'])->assertSessionHasNoErrors();
});

test('editing keeps the branch own code, rejects another branchs code, and ignores organization and status', function () {
    $branch = Branch::factory()->create(['organization_id' => $this->organization->id, 'code' => 'KEEP']);
    Branch::factory()->create(['organization_id' => $this->organization->id, 'code' => 'TAKEN']);
    $other = Organization::factory()->create();

    editBranch($this, $branch, ['code' => 'keep', 'name' => 'Renamed', 'organization_id' => $other->id, 'status' => 'Inactive'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Branch updated successfully.']);
    editBranch($this, $branch, ['code' => 'taken'])->assertSessionHasErrors(['code' => 'Branch code must be unique.']);

    $branch->refresh();
    expect($branch->name)->toBe('Renamed')
        ->and($branch->organization_id)->toBe($this->organization->id)
        ->and($branch->status->value)->toBe('Active');
});

test('editing never changes the branch of a user', function () {
    $branch = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $staff = userWithRole('pharmacist', $this->organization, $branch);

    editBranch($this, $branch, ['code' => 'NEWCODE'])->assertSessionHasNoErrors();
    $this->patch(route('branches.deactivate', $branch))->assertSessionHas('toast.type', 'warning');

    expect($staff->fresh()->branch_id)->toBe($branch->id);
});
