<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\QueryException;

test('users belong to an organization, a branch and a role', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('pharmacist', $organization, $branch);

    expect($user->organization->is($organization))->toBeTrue()
        ->and($user->branch->is($branch))->toBeTrue()
        ->and($user->role->code)->toBe(RoleCode::Pharmacist)
        ->and($organization->users->modelKeys())->toBe([$user->id])
        ->and($branch->users->modelKeys())->toBe([$user->id])
        ->and($user->role->users->modelKeys())->toBe([$user->id])
        ->and($user->status)->toBe(RecordStatus::Active);
});

test('forOrganization returns only that organizations users', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $mine = userWithRole('cashier', $organization, $branch);
    userWithRole('cashier', ...organizationWithMainBranch('Other'));

    expect(User::forOrganization($organization)->pluck('id')->all())->toBe([$mine->id])
        ->and(User::forOrganization($organization->id)->count())->toBe(1);
});

test('ownership fields cannot be mass assigned', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $admin = Role::factory()->admin()->create();

    $user = new User([
        'name' => 'Mass Assign',
        'email' => 'mass@example.test',
        'username' => 'mass',
        'password' => 'secret-pass',
        'organization_id' => $organization->id,
        'branch_id' => $branch->id,
        'role_id' => $admin->id,
        'status' => 'Inactive',
        'last_login_at' => now(),
    ]);

    expect($user->organization_id)->toBeNull()
        ->and($user->branch_id)->toBeNull()
        ->and($user->role_id)->toBeNull()
        ->and($user->status)->toBeNull()
        ->and($user->last_login_at)->toBeNull()
        ->and($user->name)->toBe('Mass Assign');
});

test('the password is hashed and hidden', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch, ['password' => 'plain-text-pass']);

    expect($user->getRawOriginal('password'))->not->toBe('plain-text-pass')
        ->and(Hash::check('plain-text-pass', $user->password))->toBeTrue()
        ->and($user->toArray())->not->toHaveKey('password');
});

test('a branch from another organization cannot be assigned', function () {
    [$organization] = organizationWithMainBranch();
    [, $foreignBranch] = organizationWithMainBranch('Foreign');

    expect(fn () => userWithRole('cashier', $organization, $foreignBranch))
        ->toThrow(InvalidArgumentException::class);
});

test('an administrator may have no assigned branch', function () {
    [$organization] = organizationWithMainBranch();

    expect(userWithRole('admin', $organization, null)->branch_id)->toBeNull();
});

test('foreign keys restrict deleting an organization, branch or role that has users', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    expect(fn () => $branch->delete())->toThrow(QueryException::class)
        ->and(fn () => $user->role->delete())->toThrow(QueryException::class);

    $user->delete();
    expect(fn () => Organization::whereKey($organization->id)->delete())->toThrow(QueryException::class);
    expect(Branch::count())->toBe(1);
});

test('email and username are unique', function () {
    [$organization, $branch] = organizationWithMainBranch();
    userWithRole('cashier', $organization, $branch, ['email' => 'same@example.test', 'username' => 'same']);

    expect(fn () => userWithRole('cashier', $organization, $branch, ['email' => 'same@example.test']))->toThrow(QueryException::class)
        ->and(fn () => userWithRole('cashier', $organization, $branch, ['username' => 'same']))->toThrow(QueryException::class);
});

test('role codes and names are unique and cast to the enum', function () {
    $role = Role::factory()->admin()->create();

    expect($role->code)->toBe(RoleCode::Admin)
        ->and($role->getRawOriginal('code'))->toBe('ADMIN')
        ->and(fn () => Role::factory()->admin()->create())->toThrow(QueryException::class);
});

test('initials come from the first two words of the name', function () {
    [$organization, $branch] = organizationWithMainBranch();

    expect(userWithRole('cashier', $organization, $branch, ['name' => 'amina nakato kaye'])->initials())->toBe('AN');
});

test('the users table has no email verification or reset-token columns', function () {
    expect(Schema::hasColumns('users', ['organization_id', 'branch_id', 'role_id', 'status', 'last_login_at', 'remember_token']))->toBeTrue()
        ->and(Schema::hasColumn('users', 'email_verified_at'))->toBeFalse()
        ->and(Schema::hasTable('password_reset_tokens'))->toBeFalse();
});
