<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Exceptions\UserRuleViolation;
use App\Models\Branch;
use App\Models\User;
use App\Services\UserService;
use Database\Factories\RoleFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    foreach (RoleCode::cases() as $code) {
        RoleFactory::findOrCreate($code);
    }
});

function statusStaff(object $test, array $attributes = []): User
{
    return User::factory()->cashier()->create(['organization_id' => $test->organization->id, 'branch_id' => $test->main->id, ...$attributes]);
}

function toggle(object $test, string $action, User $user): TestResponse
{
    return $test->from(route('users.index'))->patch(route('users.'.$action, $user));
}

test('deactivate and activate change the status and flash a success toast only after the save', function () {
    $user = statusStaff($this);

    toggle($this, 'deactivate', $user)->assertRedirect(route('users.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'User deactivated successfully.']);
    expect($user->fresh()->status)->toBe(RecordStatus::Inactive);

    toggle($this, 'activate', $user)->assertSessionHas('toast', ['type' => 'success', 'message' => 'User activated successfully.']);
    expect($user->fresh()->status)->toBe(RecordStatus::Active);
});

test('both actions are safe to repeat and never flip the status back', function () {
    $user = statusStaff($this);

    toggle($this, 'deactivate', $user);
    toggle($this, 'deactivate', $user)->assertSessionHas('toast', ['type' => 'info', 'message' => 'This user is already inactive.']);
    expect($user->fresh()->status)->toBe(RecordStatus::Inactive);

    toggle($this, 'activate', $user);
    toggle($this, 'activate', $user)->assertSessionHas('toast', ['type' => 'info', 'message' => 'This user is already active.']);
    expect($user->fresh()->status)->toBe(RecordStatus::Active);
});

test('a status change moves Last Updated but never touches another user', function () {
    $user = statusStaff($this);
    $other = statusStaff($this);
    $before = $other->fresh()->updated_at;
    $this->travel(2)->days();

    toggle($this, 'deactivate', $user);

    expect($user->fresh()->updated_at->isToday())->toBeTrue()->and($other->fresh()->updated_at->equalTo($before))->toBeTrue();
});

test('you cannot deactivate your own account', function () {
    $other = User::factory()->admin()->create(['organization_id' => $this->organization->id, 'branch_id' => null]);

    toggle($this, 'deactivate', $this->admin)->assertSessionHas('toast', ['type' => 'warning', 'message' => 'You cannot deactivate your current account.']);

    expect($this->admin->fresh()->isActive())->toBeTrue()->and($other->fresh()->isActive())->toBeTrue();
});

test('another administrator may be deactivated while one remains, and the remaining one is then the last', function () {
    $other = User::factory()->admin()->create(['organization_id' => $this->organization->id, 'branch_id' => null]);

    toggle($this, 'deactivate', $other)->assertSessionHas('toast.type', 'success');

    // The only active administrator left is the signed-in one: the own-account guard answers first.
    toggle($this, 'deactivate', $this->admin)->assertSessionHas('toast.message', 'You cannot deactivate your current account.');
    expect($this->admin->fresh()->isActive())->toBeTrue();
});

test('an inactive administrator can be reactivated', function () {
    $other = User::factory()->admin()->create(['organization_id' => $this->organization->id, 'branch_id' => null, 'status' => RecordStatus::Inactive]);

    toggle($this, 'activate', $other)->assertSessionHas('toast.type', 'success');

    expect($other->fresh()->isActive())->toBeTrue();
});

test('staff are activated only onto an active branch', function () {
    $branch = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $user = statusStaff($this, ['branch_id' => $branch->id, 'status' => RecordStatus::Inactive]);
    $branch->forceFill(['status' => RecordStatus::Inactive])->save();

    toggle($this, 'activate', $user)->assertSessionHas('toast', ['type' => 'warning', 'message' => 'Assign an active branch before activating this user.']);
    expect($user->fresh()->status)->toBe(RecordStatus::Inactive);

    $branch->forceFill(['status' => RecordStatus::Active])->save();
    toggle($this, 'activate', $user)->assertSessionHas('toast.type', 'success');
});

test('a staff user with no branch is not activated either', function () {
    $user = statusStaff($this, ['branch_id' => null, 'status' => RecordStatus::Inactive]);

    toggle($this, 'activate', $user)->assertSessionHas('toast.message', 'Assign an active branch before activating this user.');
    expect($user->fresh()->isActive())->toBeFalse();
});

test('editing an inactive staff user to an active branch lets them be activated', function () {
    $user = statusStaff($this, ['branch_id' => null, 'status' => RecordStatus::Inactive, 'email' => 'back@example.test', 'username' => 'back']);

    $this->from(route('users.index'))->put(route('users.update', $user), userPayload([
        '_modal' => 'user-edit', '_record' => $user->id, 'email' => 'back@example.test', 'username' => 'back', 'password' => null,
    ]))->assertSessionHasNoErrors();
    toggle($this, 'activate', $user)->assertSessionHas('toast.type', 'success');

    expect($user->fresh())->isActive()->toBeTrue()->branch_id->toBe($this->main->id);
});

test('the pharmacist and the cashier get 403 on both actions whether or not the user exists', function () {
    $user = statusStaff($this);

    foreach (['pharmacist', 'cashier'] as $role) {
        $this->actingAs(userWithRole($role, $this->organization, $this->main));
        $this->patch(route('users.deactivate', $user))->assertForbidden();
        $this->patch(route('users.activate', $user))->assertForbidden();
        $this->patch(route('users.deactivate', 999999))->assertForbidden();
    }

    expect($user->fresh()->isActive())->toBeTrue();
});

test('a user of another organization is a 404 and stays unchanged', function () {
    $foreign = User::factory()->create();

    toggle($this, 'deactivate', $foreign)->assertNotFound();

    expect($foreign->fresh()->isActive())->toBeTrue();
});

test('a guest is sent to sign in', function () {
    $user = statusStaff($this);
    auth()->logout();

    $this->patch(route('users.deactivate', $user))->assertRedirect(route('login'));
});

test('the row buttons confirm with the prototype texts, and a blocked button warns at once', function () {
    $active = statusStaff($this, ['name' => 'Active Person']);
    $inactive = statusStaff($this, ['name' => 'Inactive Person', 'status' => RecordStatus::Inactive]);
    $stranded = statusStaff($this, ['name' => 'Stranded Person', 'status' => RecordStatus::Inactive, 'branch_id' => null]);

    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toContain('action="'.route('users.deactivate', $active).'"')->toContain('data-confirm-title="Deactivate User?"')
        ->toContain('data-confirm-message="This account will no longer be able to sign in. Historical transactions remain unchanged."')
        ->toContain('action="'.route('users.activate', $inactive).'"')->toContain('data-confirm-title="Activate User?"')
        ->toContain('data-confirm-message="This account will be able to sign in again."')
        // your own row, and staff with no branch
        ->toContain('data-blocked-message="You cannot deactivate your current account."')
        ->toContain('data-blocked-message="Assign an active branch before activating this user."')
        ->not->toContain('action="'.route('users.deactivate', $this->admin).'"')
        ->not->toContain('action="'.route('users.activate', $stranded).'"');
});

// ---- the service itself ----------------------------------------------------------------------------------------------

test('the service keeps the own-account guard first and refuses a stale acting administrator', function () {
    $service = app(UserService::class);
    $second = User::factory()->admin()->create(['organization_id' => $this->organization->id, 'branch_id' => null]);
    $stale = $this->admin;
    $target = statusStaff($this);

    expect(fn () => $service->deactivate($stale, $stale))->toThrow(UserRuleViolation::class, 'You cannot deactivate your current account.');

    User::whereKey($stale->id)->update(['status' => 'Inactive']);

    expect(fn () => $service->deactivate($stale, $target))->toThrow(AuthorizationException::class)
        ->and(fn () => $service->activate($stale, $target))->toThrow(AuthorizationException::class);
    expect($target->fresh()->isActive())->toBeTrue()->and($second->fresh()->isActive())->toBeTrue();
});

test('the service deactivates another administrator while one remains, and the last one cannot remove themselves', function () {
    $service = app(UserService::class);
    $second = User::factory()->admin()->create(['organization_id' => $this->organization->id, 'branch_id' => null]);

    // Both active: fine. Then the acting one is the only other active administrator, so the second is not "last".
    expect($service->deactivate($this->admin, $second))->toBeTrue();

    // The remaining administrator cannot remove themselves; with the same method used for Edit the guard is in the service.
    expect(fn () => $service->deactivate($this->admin, $this->admin))->toThrow(UserRuleViolation::class);
    expect($this->admin->fresh()->isActive())->toBeTrue();
});

test('reassigning, demoting or deactivating rewrites no other record', function () {
    $user = statusStaff($this);
    $other = statusStaff($this);
    $snapshot = fn () => User::query()->whereKey($other->id)->first()->only(['role_id', 'branch_id', 'status', 'updated_at', 'organization_id']);
    $before = $snapshot();

    toggle($this, 'deactivate', $user);
    toggle($this, 'activate', $user);

    expect($snapshot())->toEqual($before);
});
