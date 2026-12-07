<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Exceptions\UserRuleViolation;
use App\Models\Branch;
use App\Models\User;
use App\Services\UserService;
use Database\Factories\RoleFactory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    foreach (RoleCode::cases() as $code) {
        RoleFactory::findOrCreate($code);
    }
});

function addUser(object $test, array $overrides = []): TestResponse
{
    return $test->from(route('users.index'))->post(route('users.store'), userPayload($overrides));
}

function editUser(object $test, User $user, array $overrides = []): TestResponse
{
    return $test->from(route('users.index'))->put(route('users.update', $user), userPayload([
        '_modal' => 'user-edit', '_record' => $user->id, 'password' => null, ...$overrides,
    ]));
}

function otherStaff(object $test, array $attributes = []): User
{
    return User::factory()->cashier()->create(['organization_id' => $test->organization->id, 'branch_id' => $test->main->id, ...$attributes]);
}

// ---- Add ---------------------------------------------------------------------------------------------------------

test('the administrator adds a cashier, saved with server-decided ownership and a hashed password', function () {
    addUser($this, ['name' => "  New   \u{00A0} Person ", 'email' => '  New.Person@Example.TEST '])
        ->assertRedirect(route('users.index'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'User added successfully.']);

    $user = User::where('username', 'newperson')->firstOrFail();

    expect($user->name)->toBe('New Person')
        ->and($user->email)->toBe('new.person@example.test')
        ->and($user->phone)->toBe('+256 700 000000')
        ->and($user->organization_id)->toBe($this->organization->id)
        ->and($user->branch_id)->toBe($this->main->id)
        ->and($user->roleCode())->toBe(RoleCode::Cashier)
        ->and($user->status)->toBe(RecordStatus::Active)
        ->and($user->password)->not->toBe('correct-horse-9')
        ->and(Hash::check('correct-horse-9', $user->password))->toBeTrue();
});

test('empty optional fields are saved as null', function () {
    addUser($this, ['phone' => '', 'username' => '   ']);

    $user = User::where('email', 'new.person@example.test')->firstOrFail();

    expect($user->phone)->toBeNull()->and($user->username)->toBeNull();
});

test('an administrator is saved with no branch, whatever branch was sent', function () {
    addUser($this, ['role' => 'ADMIN', 'branch_id' => $this->main->id]);

    $user = User::where('username', 'newperson')->firstOrFail();

    expect($user->roleCode())->toBe(RoleCode::Admin)->and($user->branch_id)->toBeNull();
});

test('an administrator may be added with no branch at all', function () {
    addUser($this, ['role' => 'ADMIN', 'branch_id' => null])->assertSessionHasNoErrors();

    expect(User::where('username', 'newperson')->firstOrFail()->branch_id)->toBeNull();
});

test('a user added as Inactive is saved Inactive, and still needs an active branch as staff', function () {
    addUser($this, ['status' => 'Inactive'])->assertSessionHasNoErrors();
    expect(User::where('username', 'newperson')->firstOrFail()->status)->toBe(RecordStatus::Inactive);

    addUser($this, ['email' => 'second@example.test', 'username' => 'second', 'status' => 'Inactive', 'branch_id' => null])
        ->assertSessionHasErrors(['branch_id' => 'Choose an active branch for this staff role.']);
});

test('the status must be Active or Inactive on Add', function (mixed $status) {
    addUser($this, ['status' => $status])->assertSessionHasErrors(['status' => 'Choose a valid status.']);
    expect(User::where('username', 'newperson')->exists())->toBeFalse();
})->with(['Banned', '', [['Active']]]);

test('ownership fields in the request are ignored', function () {
    $other = Branch::factory()->create();
    $foreignOrganization = $other->organization_id;

    addUser($this, ['organization_id' => $foreignOrganization, 'role_id' => 999, 'id' => 12345, 'remember_token' => 'x', 'last_login_at' => '2020-01-01']);

    $user = User::where('username', 'newperson')->firstOrFail();

    expect($user->organization_id)->toBe($this->organization->id)
        ->and($user->id)->not->toBe(12345)
        ->and($user->roleCode())->toBe(RoleCode::Cashier)
        ->and($user->remember_token)->toBeNull()
        ->and($user->last_login_at)->toBeNull();
});

test('every field rule gives the prototype message, inline and with one failed modal', function (array $overrides, string $field, string $message) {
    $response = addUser($this, $overrides)->assertSessionHasErrors([$field => $message]);

    expect(User::where('email', 'new.person@example.test')->exists())->toBeFalse();
    $response->assertSessionHas('_old_input._modal', 'user-add');
})->with([
    'name missing' => [['name' => ''], 'name', 'Full name is required.'],
    'name spaces' => [['name' => '   '], 'name', 'Full name is required.'],
    'name too long' => [['name' => str_repeat('a', 151)], 'name', 'Full name must not exceed 150 characters.'],
    'name array' => [['name' => ['x']], 'name', 'Full name is required.'],
    'email missing' => [['email' => ''], 'email', 'Enter a valid email address.'],
    'email bad' => [['email' => 'not-an-email'], 'email', 'Enter a valid email address.'],
    'email with space' => [['email' => 'a b@example.test'], 'email', 'Enter a valid email address.'],
    'email too long' => [['email' => str_repeat('a', 140).'@example.test'], 'email', 'Enter a valid email address.'],
    'email array' => [['email' => ['a@b.test']], 'email', 'Enter a valid email address.'],
    'phone letters' => [['phone' => 'abc'], 'phone', 'Enter a valid phone number.'],
    'phone too few digits' => [['phone' => '12345'], 'phone', 'Enter a valid phone number.'],
    'phone too long' => [['phone' => '+256 '.str_repeat('7', 30)], 'phone', 'Enter a valid phone number.'],
    'phone array' => [['phone' => ['1234567']], 'phone', 'Enter a valid phone number.'],
    'phone arabic digits' => [['phone' => '٠٧٠٠١٢٣٤٥٦'], 'phone', 'Enter a valid phone number.'],
    'username with at' => [['username' => 'me@home'], 'username', 'Username cannot contain the @ character.'],
    'username with space' => [['username' => 'two words'], 'username', 'Username may contain only letters, numbers, dots, hyphens and underscores.'],
    'username accent' => [['username' => 'josé'], 'username', 'Username may contain only letters, numbers, dots, hyphens and underscores.'],
    'username too long' => [['username' => str_repeat('a', 101)], 'username', 'Username must not exceed 100 characters.'],
    'username array' => [['username' => ['x']], 'username', 'Username may contain only letters, numbers, dots, hyphens and underscores.'],
    'role missing' => [['role' => ''], 'role', 'Choose an approved role.'],
    'role unknown' => [['role' => 'SUPERUSER'], 'role', 'Choose an approved role.'],
    'role lower case' => [['role' => 'admin'], 'role', 'Choose an approved role.'],
    'role array' => [['role' => ['ADMIN']], 'role', 'Choose an approved role.'],
    'branch missing for staff' => [['branch_id' => null], 'branch_id', 'Choose an active branch for this staff role.'],
    'branch text' => [['branch_id' => 'all'], 'branch_id', 'Choose an active branch for this staff role.'],
    'branch unknown' => [['branch_id' => 999999], 'branch_id', 'Choose an active branch for this staff role.'],
    'branch array' => [['branch_id' => [1]], 'branch_id', 'Choose an active branch for this staff role.'],
]);

test('the boundary values are accepted', function () {
    addUser($this, [
        'name' => str_repeat('n', 150),
        'email' => str_repeat('e', 138).'@example.com',
        'username' => str_repeat('u', 100),
        'phone' => '+256 '.str_repeat('7', 25),
    ])->assertSessionHasNoErrors();

    expect(User::where('username', str_repeat('u', 100))->exists())->toBeTrue();
});

test('a foreign or inactive branch is refused for staff', function () {
    $foreign = Branch::factory()->create();
    $inactive = Branch::factory()->create(['organization_id' => $this->organization->id, 'status' => RecordStatus::Inactive]);

    addUser($this, ['branch_id' => $foreign->id])->assertSessionHasErrors(['branch_id' => 'Choose an active branch for this staff role.']);
    addUser($this, ['branch_id' => $inactive->id])->assertSessionHasErrors(['branch_id' => 'Choose an active branch for this staff role.']);
    expect(User::where('username', 'newperson')->exists())->toBeFalse();
});

test('email and username must be unique, ignoring case, across the whole table', function () {
    $someone = User::factory()->create(['email' => 'taken@example.test', 'username' => 'TakenName']);

    addUser($this, ['email' => 'TAKEN@example.test'])->assertSessionHasErrors(['email' => 'Email must be unique.']);
    addUser($this, ['username' => 'takenname'])->assertSessionHasErrors(['username' => 'Username must be unique.']);

    expect($someone->organization_id)->not->toBe($this->organization->id);
});

test('a duplicate that appears after validation is refused under the lock as the field message', function () {
    $service = app(UserService::class);
    otherStaff($this, ['email' => 'late@example.test', 'username' => 'late']);

    $attempt = fn (array $values) => fn () => $service->create($this->admin, $values, RoleCode::Cashier, $this->main->id, 'correct-horse-9', RecordStatus::Active);

    expect($attempt(['name' => 'X', 'email' => 'late@example.test', 'phone' => null, 'username' => null]))
        ->toThrow(UserRuleViolation::class, 'Email must be unique.');
    expect($attempt(['name' => 'X', 'email' => 'fresh@example.test', 'phone' => null, 'username' => 'LATE']))
        ->toThrow(UserRuleViolation::class, 'Username must be unique.');
});

// Plan D27, a fix to D15: before it, the edited user's own unchanged email was found first and the clash was reported
// as "Email must be unique." on the email field.
test('a username clash that appears after validation on an Edit is reported on the username field, not the unchanged email', function () {
    $user = otherStaff($this, ['email' => 'keeps@example.test', 'username' => 'keeps']);
    otherStaff($this, ['email' => 'late@example.test', 'username' => 'late']);

    try {
        app(UserService::class)->update($this->admin, $user, ['name' => $user->name, 'email' => 'keeps@example.test', 'phone' => null, 'username' => 'LATE'], RoleCode::Cashier, $this->main->id, null);
        $this->fail('The clash was not refused.');
    } catch (UserRuleViolation $violation) {
        expect($violation->field)->toBe('username')->and($violation->getMessage())->toBe('Username must be unique.');
    }

    expect($user->fresh()->username)->toBe('keeps');
});

test('a double submit never creates two users', function () {
    addUser($this)->assertSessionHasNoErrors();
    addUser($this)->assertSessionHasErrors(['email' => 'Email must be unique.']);

    expect(User::where('email', 'new.person@example.test')->count())->toBe(1);
});

test('the pharmacist and the cashier cannot add or edit, and a guest is sent to sign in', function () {
    $target = otherStaff($this);

    foreach (['pharmacist', 'cashier'] as $role) {
        $this->actingAs(userWithRole($role, $this->organization, $this->main));
        $this->post(route('users.store'), userPayload())->assertForbidden();
        $this->put(route('users.update', $target), userPayload())->assertForbidden();
        $this->put(route('users.update', 999999), userPayload())->assertForbidden();
    }

    auth()->logout();
    $this->post(route('users.store'), userPayload())->assertRedirect(route('login'));
    expect(User::where('username', 'newperson')->exists())->toBeFalse();
});

test('editing a user of another organization is a 404 and creates or changes nothing', function () {
    $foreign = User::factory()->create(['name' => 'Foreign Person']);

    editUser($this, $foreign, ['name' => 'Changed'])->assertNotFound();

    expect($foreign->fresh()->name)->toBe('Foreign Person');
});

// ---- Edit --------------------------------------------------------------------------------------------------------

test('edit changes the fields and keeps the password when it is left empty', function () {
    $user = otherStaff($this, ['name' => 'Old Name', 'email' => 'old@example.test', 'username' => 'oldname', 'phone' => null]);
    $hash = $user->password;

    editUser($this, $user, ['name' => 'New Name', 'email' => 'new@example.test', 'username' => 'newname', 'phone' => '0700 123 456', 'password' => ''])
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'User updated successfully.']);

    $user->refresh();

    expect($user->name)->toBe('New Name')->and($user->email)->toBe('new@example.test')->and($user->username)->toBe('newname')
        ->and($user->phone)->toBe('0700 123 456')->and($user->password)->toBe($hash);
});

test('edit never reads the status, so it cannot undo a deactivation made while the form was open', function () {
    $user = otherStaff($this);
    $user->forceFill(['status' => RecordStatus::Inactive])->save(); // deactivated after the form was opened

    editUser($this, $user, ['name' => 'Renamed', 'status' => 'Active'])->assertSessionHasNoErrors();

    expect($user->fresh()->status)->toBe(RecordStatus::Inactive)->and($user->fresh()->name)->toBe('Renamed');
});

test('edit saves only what changed', function () {
    $user = otherStaff($this, ['name' => 'Same Name', 'email' => 'same@example.test', 'username' => 'samename', 'phone' => null]);
    $before = $user->fresh()->updated_at;
    $this->travel(5)->minutes();

    editUser($this, $user, ['name' => 'Same Name', 'email' => 'same@example.test', 'username' => 'samename', 'phone' => '', 'role' => 'CASHIER', 'branch_id' => $this->main->id]);

    expect($user->fresh()->updated_at->equalTo($before))->toBeTrue();
});

test('edit keeps its own email and username without a uniqueness error', function () {
    $user = otherStaff($this, ['email' => 'mine@example.test', 'username' => 'mine']);

    editUser($this, $user, ['email' => 'MINE@example.test', 'username' => 'MINE'])->assertSessionHasNoErrors();
});

test('edit refuses an email or username another user already has', function () {
    otherStaff($this, ['email' => 'busy@example.test', 'username' => 'busy']);
    $user = otherStaff($this);

    editUser($this, $user, ['email' => 'busy@example.test'])->assertSessionHasErrors(['email' => 'Email must be unique.']);
    editUser($this, $user, ['username' => 'BUSY'])->assertSessionHasErrors(['username' => 'Username must be unique.']);
});

test('edit may move a staff user to another active branch and change their role', function () {
    $second = Branch::factory()->create(['organization_id' => $this->organization->id]);
    $user = otherStaff($this);

    editUser($this, $user, ['role' => 'PHARMACIST', 'branch_id' => $second->id])->assertSessionHasNoErrors();

    expect($user->fresh())->roleCode()->toBe(RoleCode::Pharmacist)->branch_id->toBe($second->id);
});

test('promoting staff to administrator clears the branch, and demoting needs an active branch', function () {
    $user = otherStaff($this);

    editUser($this, $user, ['role' => 'ADMIN', 'branch_id' => $this->main->id])->assertSessionHasNoErrors();
    expect($user->fresh()->branch_id)->toBeNull();

    editUser($this, $user, ['role' => 'CASHIER', 'branch_id' => null])->assertSessionHasErrors(['branch_id' => 'Choose an active branch for this staff role.']);
    expect($user->fresh()->roleCode())->toBe(RoleCode::Admin);
});

test('the first edit of an administrator who has a stored branch clears it', function () {
    expect($this->admin->branch_id)->toBe($this->main->id);
    $other = User::factory()->admin()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);

    editUser($this, $other, ['role' => 'ADMIN', 'branch_id' => null])->assertSessionHasNoErrors();

    expect($other->fresh()->branch_id)->toBeNull();
});

test('a failed edit reopens the edit modal with the typed values, the saved status and no password', function () {
    $user = otherStaff($this, ['name' => 'Typed Name']);
    $user->forceFill(['status' => RecordStatus::Inactive])->save();

    $this->from(route('users.index'))->put(route('users.update', $user), userPayload([
        '_modal' => 'user-edit', '_record' => $user->id, 'name' => '', 'email' => 'kept@example.test', 'password' => 'S3cret-typed-1',
    ]))->assertRedirect(route('users.index'));

    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toContain('data-reopen')
        ->and($html)->toContain('value="kept@example.test"')
        ->and($html)->toContain('<option value="Inactive" selected>Inactive</option>')
        ->and($html)->toContain('Please correct the highlighted fields.')
        ->and($html)->not->toContain('S3cret-typed-1');
});
