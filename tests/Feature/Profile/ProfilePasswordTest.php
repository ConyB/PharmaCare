<?php

use App\Exceptions\UserRuleViolation;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;

// My Profile > Security: change your own password with your current password (plan D27). The factory password is
// "password"; every other value here is a throw-away test value.

beforeEach(function () {
    [$this->organization, $this->main] = organizationWithMainBranch();
    $this->user = userWithRole('cashier', $this->organization, $this->main, ['email' => 'till@example.test', 'username' => 'till']);
    $this->actingAs($this->user);
});

function changePassword(object $test, array $overrides = []): TestResponse
{
    return $test->from(route('profile.edit'))->put(route('profile.password.update'), [
        'current_password' => 'password',
        'password' => 'brand-new-pass-1',
        'password_confirmation' => 'brand-new-pass-1',
        '_page_form' => 'profile-password',
        ...$overrides,
    ]);
}

function signsInWith(object $test, string $identity, string $password): bool
{
    auth()->logout();
    $test->post(route('login.store'), ['identity' => $identity, 'password' => $password]);

    return auth()->check();
}

test('a correct change saves the new password hashed, shows the frozen toast and goes back to the page', function () {
    changePassword($this)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('toast', ['type' => 'success', 'message' => 'Password changed successfully.']);

    $hash = $this->user->fresh()->password;

    expect($hash)->not->toContain('brand-new-pass-1')->and(Hash::check('brand-new-pass-1', $hash))->toBeTrue()
        ->and(signsInWith($this, 'till', 'password'))->toBeFalse()
        ->and(signsInWith($this, 'till', 'brand-new-pass-1'))->toBeTrue();
});

test('each field gives the frozen message, in order, in the password form\'s own error bag', function (array $input, array $errors) {
    $hash = $this->user->fresh()->password;

    changePassword($this, $input)
        ->assertRedirect(route('profile.edit').'#profileSecurity')
        ->assertSessionHasErrorsIn('updatePassword', $errors);

    expect(array_keys(session('errors')->getBag('updatePassword')->messages()))->toBe(array_keys($errors))
        ->and(session('errors')->getBag('default')->any())->toBeFalse()
        ->and($this->user->fresh()->password)->toBe($hash);
})->with([
    'all empty' => [['current_password' => '', 'password' => '', 'password_confirmation' => ''], [
        'current_password' => 'Enter your current password.', 'password' => 'Enter a new password.', 'password_confirmation' => 'Confirm your new password.',
    ]],
    'wrong current password' => [['current_password' => 'not-the-password'], ['current_password' => 'Your current password is incorrect.']],
    'new password too short' => [['password' => 'abc', 'password_confirmation' => 'abc'], ['password' => 'New password must contain at least 8 characters.']],
    'new password the same as the current one' => [['password' => 'password', 'password_confirmation' => 'password'], ['password' => 'Choose a password different from your current password.']],
    'confirmation does not match' => [['password_confirmation' => 'something-else-1'], ['password_confirmation' => 'New passwords do not match.']],
    'not text' => [['current_password' => ['x'], 'password' => ['y'], 'password_confirmation' => ['z']], [
        'current_password' => 'Enter your current password.', 'password' => 'Enter a new password.', 'password_confirmation' => 'Confirm your new password.',
    ]],
]);

test('with a wrong current password the "different" check is not made, so the new password field cannot test guesses', function () {
    changePassword($this, ['current_password' => 'a-wrong-guess', 'password' => 'password', 'password_confirmation' => 'password'])
        ->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'Your current password is incorrect.']);

    expect(session('errors')->getBag('updatePassword')->has('password'))->toBeFalse();
});

test('the new password follows the Users rules (passwordError)', function (string $password, string $message) {
    changePassword($this, ['password' => $password, 'password_confirmation' => $password])
        ->assertSessionHasErrorsIn('updatePassword', ['password' => $message]);
})->with([
    'over 72 bytes' => [str_repeat('é', 37), 'Password must not exceed 72 bytes (accented and non-Latin letters count as more than one).'],
    'only spaces' => ['          ', 'Password cannot consist only of spaces.'],
    'a null character' => ["abcd\0efghij", 'Password cannot contain a null character.'],
    'not valid UTF-8' => ["abcdefgh\xC3\x28", 'Password contains characters that are not valid.'],
]);

test('exactly 72 bytes is accepted, and spaces at either end are kept and needed to sign in', function () {
    changePassword($this, ['password' => str_repeat('é', 36), 'password_confirmation' => str_repeat('é', 36)])->assertSessionHasNoErrors();

    $this->actingAs($this->user->fresh());
    changePassword($this, ['current_password' => str_repeat('é', 36), 'password' => '  padded pass  ', 'password_confirmation' => '  padded pass  '])->assertSessionHasNoErrors();

    expect(signsInWith($this, 'till', 'padded pass'))->toBeFalse()
        ->and(signsInWith($this, 'till', '  padded pass  '))->toBeTrue();
});

test('a null character in the current password is simply wrong, not a server error', function () {
    changePassword($this, ['current_password' => "pass\0word"])
        ->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'Your current password is incorrect.']);
});

test('no password value is ever in old input, the session, the page or the redirect address', function (string $how) {
    $current = 'Curr3nt-marker-value';
    $new = 'N3w-marker-value-xyz';
    $this->user->forceFill(['password' => $current])->save();
    $this->actingAs($this->user->fresh());

    $response = match ($how) {
        'validation failure' => changePassword($this, ['current_password' => $current, 'password' => $new, 'password_confirmation' => 'mismatch-'.$new]),
        'wrong current password' => changePassword($this, ['current_password' => 'wrong-'.$current, 'password' => $new, 'password_confirmation' => $new]),
        'success' => changePassword($this, ['current_password' => $current, 'password' => $new, 'password_confirmation' => $new]),
    };

    $session = json_encode(session()->all());
    $location = (string) $response->headers->get('Location');
    $html = $this->actingAs(User::findOrFail($this->user->id))->get(route('profile.edit'))->getContent();

    foreach ([$current, $new] as $secret) {
        expect($session)->not->toContain($secret)
            ->and($location)->not->toContain($secret)
            ->and($html)->not->toContain($secret);
    }
    expect(session()->hasOldInput('current_password'))->toBeFalse()
        ->and(session()->hasOldInput('password'))->toBeFalse()
        ->and(session()->hasOldInput('password_confirmation'))->toBeFalse()
        ->and($html)->not->toMatch('/type="password"[^>]*value=/');
})->with(['validation failure', 'wrong current password', 'success']);

test('a failed change answers JSON without any password value', function () {
    $response = $this->putJson(route('profile.password.update'), ['current_password' => 'Wr0ng-json-marker', 'password' => 'N3w-json-marker', 'password_confirmation' => 'N3w-json-marker']);

    $response->assertStatus(422)->assertJsonValidationErrors('current_password');
    expect($response->getContent())->not->toContain('Wr0ng-json-marker')->not->toContain('N3w-json-marker');
});

test('a current password made wrong by an Administrator\'s reset meanwhile is refused under the lock, in the password bag', function () {
    // The Form Request checks against the user loaded at the start of the request; the reset lands before the lock.
    $this->mock(UserService::class)->shouldReceive('changeOwnPassword')
        ->andThrow(new UserRuleViolation('Your current password is incorrect.', 'current_password'));

    changePassword($this)
        ->assertRedirect(route('profile.edit').'#profileSecurity')
        ->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'Your current password is incorrect.']);

    expect(session()->getOldInput())->toBe(['_page_form' => 'profile-password']);
});

test('the Security section has the frozen labels, help text, show buttons and no value', function () {
    $html = $this->get(route('profile.edit'))->getContent();

    expect($html)->toContain('<section class="profile-card profile-security-card" id="profileSecurity" aria-labelledby="profileSecurityTitle">')
        ->toContain('<h2 id="profileSecurityTitle">Security</h2><p>Change your password using your current password to confirm this action.</p>')
        ->toContain('<form id="profilePasswordForm" method="POST" action="'.route('profile.password.update').'" novalidate data-once>')
        ->toContain('<input type="hidden" name="_page_form" value="profile-password">')
        ->toMatch('#<label class="form-label" for="currentPassword">Current Password <span class="required-mark">\*</span></label><div class="profile-password-wrap"><input class="form-control\s*" id="currentPassword" name="current_password" type="password"\s+autocomplete="current-password" required>#')
        ->toMatch('#for="newPassword">New Password <span class="required-mark">\*</span></label><div class="profile-password-wrap"><input class="form-control\s*" id="newPassword" name="password" type="password"\s+minlength="8"\s+autocomplete="new-password" required>#')
        ->toMatch('#for="confirmNewPassword">Confirm New Password <span class="required-mark">\*</span></label><div class="profile-password-wrap"><input class="form-control\s*" id="confirmNewPassword" name="password_confirmation" type="password"\s+minlength="8"\s+autocomplete="new-password" required>#')
        ->toContain('aria-label="Show current password" title="Show current password"')
        ->toContain('aria-label="Show new password" title="Show new password"')
        ->toContain('aria-label="Show confirmation password" title="Show confirmation password"')
        ->toContain('<div class="form-text">Use at least 8 characters.</div>')
        ->toContain('<i data-lucide="key-round" aria-hidden="true"></i>Change Password</button>');
});

test('a failed change shows its errors under the password fields, and the details form keeps the saved values', function () {
    changePassword($this, ['current_password' => 'wrong-one']);

    $html = $this->get(route('profile.edit'))->getContent();

    expect($html)->toContain('<div class="invalid-feedback d-block" data-error-for="current_password">Your current password is incorrect.</div>')
        ->toMatch('#class="form-control\s*is-invalid\s*" id="currentPassword"#')
        ->toContain('value="till@example.test"')
        ->not->toContain('<div class="invalid-feedback" data-error-for="email">Your');
});
