<?php

use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\User;
use Database\Factories\RoleFactory;
use Illuminate\Support\Facades\DB;

// My Profile > Personal information: the UserFieldRules rules and messages (shared with Users & Staff), own row only.

beforeEach(function () {
    [$this->organization, $this->main] = organizationWithMainBranch();
    $this->user = userWithRole('pharmacist', $this->organization, $this->main, [
        'name' => 'Grace Pharmacist', 'email' => 'grace@example.test', 'phone' => null, 'username' => 'grace',
    ]);
    $this->actingAs($this->user);
});

function saveProfile(object $test, array $overrides = [])
{
    return $test->from(route('profile.edit'))->put(route('profile.update'), profilePayload($test->user, $overrides));
}

test('a valid save stores the cleaned values and shows the frozen toast', function () {
    saveProfile($this, ['name' => '  Grace   Nakato  ', 'email' => '  Grace.N@Example.TEST ', 'phone' => ' +256 (700) 111-222 ', 'username' => ' grace.n '])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Profile updated successfully.']);

    expect($this->user->fresh())
        ->name->toBe('Grace Nakato')
        ->email->toBe('grace.n@example.test')
        ->phone->toBe('+256 (700) 111-222')
        ->username->toBe('grace.n');
});

test('each rule gives its message under its own field, keeps what was typed and saves nothing', function (array $input, string $field, string $message) {
    $before = $this->user->fresh()->getAttributes();

    saveProfile($this, $input)
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors([$field => $message]);

    // An empty field arrives as null (ConvertEmptyStringsToNull).
    expect(session()->getOldInput($field))->toBe($input[$field] === '' ? null : $input[$field])
        ->and($this->user->fresh()->getAttributes())->toBe($before);
})->with([
    'name empty' => [['name' => ''], 'name', 'Full name is required.'],
    'name too long' => [['name' => str_repeat('a', 151)], 'name', 'Full name must not exceed 150 characters.'],
    'email invalid' => [['email' => 'not-an-email'], 'email', 'Enter a valid email address.'],
    'email empty' => [['email' => ''], 'email', 'Enter a valid email address.'],
    'phone invalid' => [['phone' => '12-ab'], 'phone', 'Enter a valid phone number.'],
    'username with a space' => [['username' => 'grace n'], 'username', 'Username may contain only letters, numbers, dots, hyphens and underscores.'],
    'username with @' => [['username' => 'grace@home'], 'username', 'Username cannot contain the @ character.'],
    'username too long' => [['username' => str_repeat('g', 101)], 'username', 'Username must not exceed 100 characters.'],
]);

test('a failed save shows the shared error toast and the typed values on the page', function () {
    saveProfile($this, ['name' => 'Typed Name', 'email' => 'bad']);

    $html = $this->get(route('profile.edit'))->getContent();

    expect($html)->toContain("showToast('error', 'Please correct the highlighted fields.')")
        ->toContain('value="Typed Name"')
        ->toMatch('#class="form-control\s*is-invalid\s*" id="profileEmail"#')
        ->toContain('<div class="invalid-feedback" data-error-for="email">Enter a valid email address.</div>');
});

test('another user\'s email or username is refused, ignoring case; your own unchanged ones are accepted', function () {
    userWithRole('cashier', $this->organization, $this->main, ['email' => 'taken@example.test', 'username' => 'TakenName']);

    saveProfile($this, ['email' => 'TAKEN@example.test'])->assertSessionHasErrors(['email' => 'Email must be unique.']);
    saveProfile($this, ['username' => 'takenname'])->assertSessionHasErrors(['username' => 'Username must be unique.']);
    saveProfile($this)->assertSessionHasNoErrors();
    saveProfile($this, ['username' => 'GRACE'])->assertSessionHasNoErrors();

    expect($this->user->fresh()->username)->toBe('GRACE');
});

test('an empty username is saved as NULL, and then only the email signs in', function () {
    saveProfile($this, ['username' => '   '])->assertSessionHasNoErrors();

    expect($this->user->fresh()->username)->toBeNull();
});

test('nothing changed: no write and the same toast', function () {
    $this->travel(2)->days();
    $updated = $this->user->fresh()->updated_at;
    $statements = statementsOf(fn () => saveProfile($this)->assertSessionHas('toast.message', 'Profile updated successfully.'));

    expect(collect($statements)->filter(fn (string $sql) => str_starts_with($sql, 'update `users`'))->all())->toBe([])
        ->and($this->user->fresh()->updated_at->equalTo($updated))->toBeTrue();
});

test('only the changed columns are written, so a role, branch or token changed meanwhile by an Administrator survives', function () {
    // The request's user is the copy loaded before the Administrator's change (as a session that was already open).
    $second = Branch::factory()->create(['organization_id' => $this->organization->id]);
    DB::table('users')->where('id', $this->user->id)->update([
        'branch_id' => $second->id, 'role_id' => RoleFactory::findOrCreate(RoleCode::Cashier)->id, 'remember_token' => 'set-by-admin',
    ]);

    $statements = statementsOf(fn () => saveProfile($this, ['phone' => '0700 123 456'])->assertSessionHasNoErrors());
    $update = collect($statements)->first(fn (string $sql) => str_starts_with($sql, 'update `users`'));

    expect($update)->toMatch('/^update `users` set `phone` = \?, `users`.`updated_at` = \? where/')
        ->and($this->user->fresh())
        ->phone->toBe('0700 123 456')
        ->branch_id->toBe($second->id)
        ->remember_token->toBe('set-by-admin')
        ->and($this->user->fresh()->roleCode())->toBe(RoleCode::Cashier);
});

test('the topbar shows the new name and initials on the page after the save', function () {
    saveProfile($this, ['name' => 'Helen Zawadi']);

    // A real next request reads the user from the database again; actingAs would keep the copy from before the save.
    $html = $this->actingAs($this->user->fresh())->get(route('profile.edit'))->getContent();

    expect($html)->toContain('<span class="avatar">HZ</span>')->toContain('<span class="account-copy"><strong>Helen Zawadi</strong>');
});

test('after the save the user signs in with the new email and the new username', function () {
    saveProfile($this, ['email' => 'new.grace@example.test', 'username' => 'newgrace'])->assertSessionHasNoErrors();
    $user = User::findOrFail($this->user->id);

    foreach (['new.grace@example.test', 'newgrace'] as $identity) {
        auth()->logout();
        $this->post(route('login.store'), ['identity' => $identity, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
    }

    auth()->logout();
    $this->post(route('login.store'), ['identity' => 'grace@example.test', 'password' => 'password']);
    $this->assertGuest();
});
