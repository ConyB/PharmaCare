<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Exceptions\UserRuleViolation;
use App\Models\Branch;
use App\Models\User;
use App\Services\UserService;
use Database\Factories\RoleFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

const LAST_ADMIN = 'At least one active Administrator must remain.';
const OWN_ACCOUNT = 'You cannot deactivate or change the role of your current account.';

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    foreach (RoleCode::cases() as $code) {
        RoleFactory::findOrCreate($code);
    }
});

function rulesAdminEdit(object $test, User $user, array $overrides = []): TestResponse
{
    return $test->from(route('users.index'))->put(route('users.update', $user), userPayload([
        '_modal' => 'user-edit', '_record' => $user->id, 'password' => null,
        'name' => $user->name, 'email' => $user->email, 'username' => $user->username, 'phone' => $user->phone,
        'role' => $user->roleCode()->value, 'branch_id' => $user->branch_id,
        ...$overrides,
    ]));
}

function anotherAdmin(object $test, array $attributes = []): User
{
    return User::factory()->admin()->create(['organization_id' => $test->organization->id, 'branch_id' => null, ...$attributes]);
}

function values(array $overrides = []): array
{
    return ['name' => 'Service Person', 'email' => 'service@example.test', 'phone' => null, 'username' => null, ...$overrides];
}

// ---- last Administrator and own account (Edit) ---------------------------------------------------------------------

test('the sole administrator cannot demote themselves: the last-administrator warning comes before the own-account one', function () {
    rulesAdminEdit($this, $this->admin, ['role' => 'PHARMACIST', 'branch_id' => $this->main->id])
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => LAST_ADMIN]);

    expect($this->admin->fresh()->roleCode())->toBe(RoleCode::Admin);
});

test('with another active administrator, demoting yourself gives the own-account warning', function () {
    anotherAdmin($this);

    rulesAdminEdit($this, $this->admin, ['role' => 'CASHIER', 'branch_id' => $this->main->id])
        ->assertSessionHas('toast', ['type' => 'warning', 'message' => OWN_ACCOUNT]);

    expect($this->admin->fresh()->roleCode())->toBe(RoleCode::Admin);
});

test('a refused guard reopens the same modal with what was typed and no inline field error', function () {
    rulesAdminEdit($this, $this->admin, ['role' => 'PHARMACIST', 'branch_id' => $this->main->id, 'name' => 'Typed Name'])
        ->assertRedirect(route('users.index'));

    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toContain('data-reopen')->toContain('value="Typed Name"')->toContain(LAST_ADMIN)
        ->not->toContain('Please correct the highlighted fields.');
});

test('an administrator may demote another active administrator while one remains', function () {
    $other = anotherAdmin($this);

    rulesAdminEdit($this, $other, ['role' => 'PHARMACIST', 'branch_id' => $this->main->id])->assertSessionHasNoErrors();

    expect($other->fresh()->roleCode())->toBe(RoleCode::Pharmacist)->and($other->fresh()->branch_id)->toBe($this->main->id);
});

test('demoting an inactive administrator is always allowed', function () {
    $inactive = anotherAdmin($this, ['status' => RecordStatus::Inactive]);

    rulesAdminEdit($this, $inactive, ['role' => 'CASHIER', 'branch_id' => $this->main->id])->assertSessionHas('toast.type', 'success');

    expect($inactive->fresh()->roleCode())->toBe(RoleCode::Cashier);
});

test('another administrator that is inactive does not count as the one that remains', function () {
    anotherAdmin($this, ['status' => RecordStatus::Inactive]);

    rulesAdminEdit($this, $this->admin, ['role' => 'CASHIER', 'branch_id' => $this->main->id])
        ->assertSessionHas('toast.message', LAST_ADMIN);
});

test('the last-administrator rule is in the service, whatever the controller does', function () {
    $service = app(UserService::class);
    $second = anotherAdmin($this);
    $inactive = anotherAdmin($this, ['status' => RecordStatus::Inactive]);
    $admins = fn () => User::forOrganization($this->organization->id)->where('role_id', $this->admin->role_id)->get();

    // Two active administrators: either may go.
    $service->ensureAnotherActiveAdministrator($admins(), $this->admin, LAST_ADMIN);

    // Only one active administrator left: that one may not, however many inactive ones exist.
    $second->forceFill(['status' => RecordStatus::Inactive])->save();
    expect(fn () => $service->ensureAnotherActiveAdministrator($admins(), $this->admin, LAST_ADMIN))
        ->toThrow(UserRuleViolation::class, LAST_ADMIN);

    // An inactive one changes nothing for the count.
    $service->ensureAnotherActiveAdministrator($admins(), $inactive, LAST_ADMIN);

    // The guard passes the caller's own message through (Deactivate uses the same method).
    expect(fn () => $service->ensureAnotherActiveAdministrator($admins(), $this->admin, 'x'))->toThrow(UserRuleViolation::class, 'x');
});

test('the service refuses a demotion of the last administrator even when called directly', function () {
    $service = app(UserService::class);

    expect(fn () => $service->update($this->admin, $this->admin, values(['email' => $this->admin->email]), RoleCode::Cashier, $this->main->id, null))
        ->toThrow(UserRuleViolation::class, LAST_ADMIN);
    expect($this->admin->fresh()->roleCode())->toBe(RoleCode::Admin);
});

// ---- the acting administrator must still be allowed inside the transaction ------------------------------------------

test('an acting administrator who was deactivated or demoted since the request began may not act', function (string $change) {
    $service = app(UserService::class);
    $second = anotherAdmin($this);
    $target = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);
    $stale = $this->admin; // the request loaded this copy while it was still allowed

    match ($change) {
        'deactivated' => User::whereKey($stale->id)->update(['status' => 'Inactive']),
        'demoted' => User::whereKey($stale->id)->update(['role_id' => $target->role_id]),
    };

    expect(fn () => $service->create($stale, values(), RoleCode::Cashier, $this->main->id, 'correct-horse-9', RecordStatus::Active))->toThrow(AuthorizationException::class);
    expect(fn () => $service->update($stale, $target, values(['email' => $target->email]), RoleCode::Cashier, $this->main->id, null))->toThrow(AuthorizationException::class);

    expect(User::where('email', 'service@example.test')->exists())->toBeFalse()->and($second->fresh()->isActive())->toBeTrue();
})->with(['deactivated', 'demoted']);

// ---- branches -------------------------------------------------------------------------------------------------------

test('a branch deactivated after validation is refused under the lock with the field message', function () {
    $service = app(UserService::class);
    $branch = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $target = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);

    $branch->forceFill(['status' => RecordStatus::Inactive])->save();

    $add = fn () => $service->create($this->admin, values(), RoleCode::Cashier, $branch->id, 'correct-horse-9', RecordStatus::Active);
    $edit = fn () => $service->update($this->admin, $target, values(['email' => $target->email]), RoleCode::Cashier, $branch->id, null);

    foreach ([$add, $edit] as $attempt) {
        try {
            $attempt();
            $this->fail('The service should have refused an inactive branch.');
        } catch (UserRuleViolation $violation) {
            expect($violation->field)->toBe('branch_id')->and($violation->getMessage())->toBe('This branch is no longer active. Choose an active branch.');
        }
    }

    expect($target->fresh()->branch_id)->toBe($this->main->id)->and(User::where('email', 'service@example.test')->exists())->toBeFalse();
});

test('a branch id of another organization is refused by the service too', function () {
    $foreign = Branch::factory()->create();

    expect(fn () => app(UserService::class)->create($this->admin, values(), RoleCode::Cashier, $foreign->id, 'correct-horse-9', RecordStatus::Active))
        ->toThrow(UserRuleViolation::class);
});

test('the service locks the branches first, then the administrators, then the target', function () {
    $target = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    app(UserService::class)->update($this->admin, $target, values(['email' => $target->email]), RoleCode::Cashier, $this->main->id, null);

    $inTransaction = array_values(array_filter($queries, fn (string $sql) => ! str_starts_with($sql, 'savepoint') && ! str_starts_with($sql, 'release savepoint')));
    $locks = array_values(array_filter($inTransaction, fn (string $sql) => str_contains($sql, 'for update')));

    expect($inTransaction[0])->toContain('from `branches`')->toContain('order by `id` asc')->toContain('for update')
        ->and($locks)->toHaveCount(3)
        ->and($locks[1])->toContain('from `users`')->toContain('`role_id` = ?')->toContain('order by `id` asc')
        ->and($locks[2])->toContain('from `users`')->toContain('`users`.`id` = ?');
});

test('the lock order is the same for an Add', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    app(UserService::class)->create($this->admin, values(), RoleCode::Cashier, $this->main->id, 'correct-horse-9', RecordStatus::Active);

    $locks = array_values(array_filter($queries, fn (string $sql) => str_contains($sql, 'for update')));

    expect($queries[array_search($locks[0], $queries, true)])->toContain('from `branches`')
        ->and($locks)->toHaveCount(2)->and($locks[1])->toContain('from `users`');
});

test('the locks cover only the signed-in administrators organization', function () {
    $foreignBranch = Branch::factory()->create();
    $foreignAdmin = User::factory()->admin()->create(['organization_id' => $foreignBranch->organization_id, 'branch_id' => null]);

    // Another organization's rows cannot be what keeps "one administrator" true here.
    expect(fn () => app(UserService::class)->update($this->admin, $this->admin, values(['email' => $this->admin->email]), RoleCode::Cashier, $this->main->id, null))
        ->toThrow(UserRuleViolation::class, LAST_ADMIN);
    expect($foreignAdmin->fresh()->isActive())->toBeTrue();
});

// ---- sign-in effects ------------------------------------------------------------------------------------------------

/** Makes the next request a fresh one for this user: the guard reads the id from the session and loads the user from the database. */
function asFreshSessionOf(User $user): object
{
    auth()->forgetGuards();

    return test()->withSession([auth()->guard()->getName() => $user->id]);
}

test('a change of role applies from the users next request', function () {
    $pharmacist = userWithRole('pharmacist', $this->organization, $this->main);

    asFreshSessionOf($pharmacist)->get(route('suppliers.index'))->assertOk();

    $this->actingAs($this->admin);
    rulesAdminEdit($this, $pharmacist, ['role' => 'CASHIER', 'branch_id' => $this->main->id])->assertSessionHasNoErrors();

    asFreshSessionOf($pharmacist)->get(route('suppliers.index'))->assertForbidden();
});

test('a change of branch applies from the users next request', function () {
    $second = Branch::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Second Branch']);
    $cashier = userWithRole('cashier', $this->organization, $this->main);

    asFreshSessionOf($cashier)->get(route('dashboard'))->assertSee('Main Branch');

    $this->actingAs($this->admin);
    rulesAdminEdit($this, $cashier, ['branch_id' => $second->id])->assertSessionHasNoErrors();

    asFreshSessionOf($cashier)->get(route('dashboard'))->assertSee('Second Branch');
});

test('a user moved to an administrator or demoted never rewrites anything but their own row', function () {
    $user = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);
    $before = User::where('id', '!=', $user->id)->get()->map->only(['id', 'role_id', 'branch_id', 'status', 'updated_at'])->all();

    rulesAdminEdit($this, $user, ['role' => 'ADMIN', 'branch_id' => null])->assertSessionHasNoErrors();

    expect(User::where('id', '!=', $user->id)->get()->map->only(['id', 'role_id', 'branch_id', 'status', 'updated_at'])->all())->toEqual($before);
});
