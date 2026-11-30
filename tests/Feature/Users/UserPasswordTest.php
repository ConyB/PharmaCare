<?php

use App\Enums\RoleCode;
use App\Models\User;
use App\Support\UserFieldRules;
use Database\Factories\RoleFactory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

const SECRET = 'S3cret-Passw0rd-marker';

beforeEach(function () {
    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    foreach (RoleCode::cases() as $code) {
        RoleFactory::findOrCreate($code);
    }
});

function addWith(object $test, string|array|null $password, array $overrides = []): TestResponse
{
    return $test->from(route('users.index'))->post(route('users.store'), userPayload(['password' => $password, ...$overrides]));
}

function editWith(object $test, User $user, string|array|null $password, array $overrides = []): TestResponse
{
    return $test->from(route('users.index'))->put(route('users.update', $user), userPayload([
        '_modal' => 'user-edit', '_record' => $user->id, 'password' => $password, ...$overrides,
    ]));
}

function signInWith(object $test, string $identity, string $password): void
{
    auth()->logout();
    $test->post(route('login.store'), ['identity' => $identity, 'password' => $password]);
}

// ---- what is accepted: whoever is saved Active can sign in with exactly the password typed ---------------------------

test('a new user signs in by email and by username with the password typed, which is stored hashed', function () {
    addWith($this, 'correct-horse-9')->assertSessionHasNoErrors();

    $user = User::where('username', 'newperson')->firstOrFail();
    expect($user->password)->not->toContain('correct-horse-9');

    foreach (['new.person@example.test', 'newperson', 'NEW.Person@Example.test'] as $identity) {
        signInWith($this, $identity, 'correct-horse-9');
        $this->assertAuthenticatedAs($user);
    }
});

test('spaces at either end of the password are kept, so sign-in needs them', function () {
    addWith($this, '  padded pass  ')->assertSessionHasNoErrors();
    $user = User::where('username', 'newperson')->firstOrFail();

    signInWith($this, 'newperson', 'padded pass');
    $this->assertGuest();

    signInWith($this, 'newperson', '  padded pass  ');
    $this->assertAuthenticatedAs($user);
});

test('a password of exactly 72 bytes works and a longer one is refused', function () {
    $ok = str_repeat('a', 72);
    addWith($this, $ok)->assertSessionHasNoErrors();
    signInWith($this, 'newperson', $ok);
    $this->assertAuthenticatedAs(User::where('username', 'newperson')->firstOrFail());

    // Why 72: bcrypt would silently ignore the rest, so the first 72 bytes alone would sign in.
    $this->actingAs($this->admin);
    addWith($this, str_repeat('a', 73), ['email' => 'long@example.test', 'username' => 'longpass'])
        ->assertSessionHasErrors(['password' => 'Password must not exceed 72 bytes (accented and non-Latin letters count as more than one).']);
    expect(User::where('username', 'longpass')->exists())->toBeFalse();
});

test('the 72 bytes are counted as bytes, not characters', function () {
    addWith($this, str_repeat('é', 36))->assertSessionHasNoErrors(); // 36 x 2 bytes = 72
    addWith($this, str_repeat('é', 37), ['email' => 'b@example.test', 'username' => 'bytes'])
        ->assertSessionHasErrors(['password' => 'Password must not exceed 72 bytes (accented and non-Latin letters count as more than one).']);
});

test('the minimum is 8 characters, with the prototype messages', function () {
    addWith($this, '1234567')->assertSessionHasErrors(['password' => 'Initial password must contain at least 8 characters.']);
    addWith($this, '12345678')->assertSessionHasNoErrors();

    $user = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);
    editWith($this, $user, '1234567')->assertSessionHasErrors(['password' => 'New password must contain at least 8 characters.']);
});

test('Add requires a password, Edit may leave it empty', function () {
    addWith($this, null)->assertSessionHasErrors(['password' => 'Initial password must contain at least 8 characters.']);
    addWith($this, '')->assertSessionHasErrors(['password' => 'Initial password must contain at least 8 characters.']);

    $user = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);
    $hash = $user->password;
    editWith($this, $user, null)->assertSessionHasNoErrors();
    editWith($this, $user, '')->assertSessionHasNoErrors();
    expect($user->fresh()->password)->toBe($hash);
});

test('a password of only spaces is refused, because sign-in would refuse it', function (string $spaces) {
    $message = 'Password cannot consist only of spaces.';

    addWith($this, $spaces)->assertSessionHasErrors(['password' => $message]);

    $user = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);
    editWith($this, $user, $spaces)->assertSessionHasErrors(['password' => $message]);
    expect(User::where('username', 'newperson')->exists())->toBeFalse();
})->with(['eight spaces' => ['        '], 'tabs and newlines' => ["\t\t\n\n\r\r  \t"], 'one space' => [' ']]);

test('a password with a null character is refused on Add and Edit instead of a server error', function () {
    $message = 'Password cannot contain a null character.';
    $password = "abcd\0efghij";

    addWith($this, $password)->assertSessionHasErrors(['password' => $message]);

    $user = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id]);
    $hash = $user->password;
    editWith($this, $user, $password)->assertSessionHasErrors(['password' => $message]);

    expect(User::where('username', 'newperson')->exists())->toBeFalse()->and($user->fresh()->password)->toBe($hash);
});

test('a password that is not valid UTF-8 or not text is refused', function () {
    addWith($this, "abcdefgh\xC3\x28")->assertSessionHasErrors(['password' => 'Password contains characters that are not valid.']);
    addWith($this, ['abcdefgh'])->assertSessionHasErrors('password');
});

test('the password checker returns what the rules promise', function (mixed $value, bool $creating, ?string $message) {
    expect(UserFieldRules::passwordError($value, $creating))->toBe($message);
})->with([
    'ok' => ['12345678', true, null],
    'empty on edit' => [null, false, null],
    'empty on add' => [null, true, 'Initial password must contain at least 8 characters.'],
    'null character' => ["12345678\0", true, 'Password cannot contain a null character.'],
    'spaces' => ['         ', false, 'Password cannot consist only of spaces.'],
    'short on edit' => ['abc', false, 'New password must contain at least 8 characters.'],
    'leading space is fine' => [' 1234567', true, null],
    'exactly 72' => [str_repeat('x', 72), true, null],
    'over 72' => [str_repeat('x', 73), true, 'Password must not exceed 72 bytes (accented and non-Latin letters count as more than one).'],
]);

// ---- the password never comes back -------------------------------------------------------------------------------

test('the password never appears in the page, old input or session flash after any failure', function (string $how) {
    User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id, 'email' => 'taken@example.test']);

    match ($how) {
        'field error' => addWith($this, SECRET, ['email' => 'not-an-email']),
        'unique email' => addWith($this, SECRET, ['email' => 'TAKEN@example.test']),
        'unknown role' => addWith($this, SECRET, ['role' => 'NOPE']),
        'guard toast: last administrator' => editWith($this, $this->admin, SECRET, ['role' => 'PHARMACIST']),
        'own password refused' => editWith($this, $this->admin, SECRET, ['role' => 'ADMIN', 'branch_id' => null]),
    };

    expect(json_encode(session()->all()))->not->toContain(SECRET);

    $html = $this->get(route('users.index'))->getContent();

    expect($html)->not->toContain(SECRET)->not->toContain('name="password" value');
})->with(['field error', 'unique email', 'unknown role', 'guard toast: last administrator', 'own password refused']);

test('a failed Add answers JSON without the password', function () {
    $response = $this->postJson(route('users.store'), userPayload(['password' => SECRET, 'email' => 'bad']));

    $response->assertStatus(422)->assertJsonValidationErrors('email');
    expect($response->getContent())->not->toContain(SECRET);
});

test('the guard toast keeps the typed text but never the password', function () {
    editWith($this, $this->admin, SECRET, ['role' => 'PHARMACIST', 'name' => 'Typed Name'])
        ->assertSessionHas('toast.type', 'warning');

    expect(session()->getOldInput('name'))->toBe('Typed Name')
        ->and(session()->hasOldInput('password'))->toBeFalse()
        ->and(json_encode(session()->all()))->not->toContain(SECRET);
});

// ---- Edit: resetting another user's password and your own ------------------------------------------------------

test('an administrator resets another users password: the old one stops working and the new one works', function () {
    $user = User::factory()->cashier()->create(['organization_id' => $this->organization->id, 'branch_id' => $this->main->id, 'email' => 'reset@example.test']);

    editWith($this, $user, 'brand-new-pass-1', ['email' => 'reset@example.test', 'username' => $user->username])->assertSessionHasNoErrors();

    expect(Hash::check('brand-new-pass-1', $user->fresh()->password))->toBeTrue();

    signInWith($this, 'reset@example.test', 'password');
    $this->assertGuest();
    signInWith($this, 'reset@example.test', 'brand-new-pass-1');
    $this->assertAuthenticatedAs($user->fresh());
});

test('your own password cannot be set on this page, even by a hand-made request', function () {
    $hash = $this->admin->password;

    editWith($this, $this->admin, 'my-new-password-1', ['role' => 'ADMIN', 'branch_id' => null])
        ->assertSessionHasErrors(['password' => 'Change your own password from your Profile page.']);

    expect($this->admin->fresh()->password)->toBe($hash);
});

test('you may still edit your own name, email, phone and username', function () {
    editWith($this, $this->admin, null, ['name' => 'Renamed Admin', 'email' => 'renamed@example.test', 'username' => 'renamed', 'phone' => '0700 000 001', 'role' => 'ADMIN', 'branch_id' => null])
        ->assertSessionHasNoErrors();

    expect($this->admin->fresh())->name->toBe('Renamed Admin')->email->toBe('renamed@example.test');
});

test('the add modal has a password field with a show button and no value, and the edit modal says what the blank means', function () {
    $html = $this->get(route('users.index'))->getContent();

    expect($html)->toContain('id="user-add-password" name="password" type="password" autocomplete="new-password"')
        ->toContain('data-user-password-toggle')
        ->toContain('The user signs in with this password. Share it with them privately.')
        ->toContain('Leave blank to keep the current password.')
        ->not->toContain('frontend login simulation');
});
