<?php

use Illuminate\Support\Facades\Hash;

// A deliberate addition (plan D27 decision 5): 5 wrong current passwords per minute per USER, then a wait.

beforeEach(function () {
    [$this->organization, $this->main] = organizationWithMainBranch();
    $this->user = userWithRole('cashier', $this->organization, $this->main);
    $this->actingAs($this->user);
});

function tryCurrent(object $test, string $current, string $confirmation = 'brand-new-pass-1')
{
    return $test->from(route('profile.edit'))->put(route('profile.password.update'), [
        'current_password' => $current, 'password' => 'brand-new-pass-1', 'password_confirmation' => $confirmation,
    ]);
}

/** The Current Password message of this response (the assertion also turns the flashed errors back into error bags). */
function currentPasswordError($response): string
{
    $response->assertSessionHasErrorsIn('updatePassword', 'current_password');

    return (string) session('errors')->getBag('updatePassword')->first('current_password');
}

test('after five wrong current passwords even the right one is refused with the wait message, until the minute is over', function () {
    foreach (range(1, 5) as $attempt) {
        expect(currentPasswordError(tryCurrent($this, 'wrong-'.$attempt)))->toBe('Your current password is incorrect.');
    }
    $hash = $this->user->fresh()->password;

    expect(currentPasswordError(tryCurrent($this, 'password')))->toMatch('/^Too many attempts\. Please try again in \d+ seconds?\.$/')
        ->and($this->user->fresh()->password)->toBe($hash);

    $this->travel(61)->seconds();
    tryCurrent($this, 'password')->assertSessionHasNoErrors();

    expect(Hash::check('brand-new-pass-1', $this->user->fresh()->password))->toBeTrue();
});

test('a right current password clears the count', function () {
    foreach (range(1, 4) as $attempt) {
        tryCurrent($this, 'wrong-'.$attempt);
    }
    // Right current password, but the form fails on the confirmation: nothing is saved, the count is cleared.
    tryCurrent($this, 'password', 'mismatch')
        ->assertSessionHasErrorsIn('updatePassword', 'password_confirmation')
        ->assertSessionDoesntHaveErrors('current_password', null, 'updatePassword');

    foreach (range(1, 5) as $attempt) {
        expect(currentPasswordError(tryCurrent($this, 'again-wrong-'.$attempt)))->toBe('Your current password is incorrect.');
    }
});

test('the count belongs to the user: another user of the same network is not affected', function () {
    foreach (range(1, 5) as $attempt) {
        tryCurrent($this, 'wrong-'.$attempt);
    }
    expect(currentPasswordError(tryCurrent($this, 'wrong-6')))->toStartWith('Too many attempts.');

    $colleague = userWithRole('cashier', $this->organization, $this->main);
    $this->actingAs($colleague);
    tryCurrent($this, 'password')->assertSessionHasNoErrors();

    expect(Hash::check('brand-new-pass-1', $colleague->fresh()->password))->toBeTrue();
});
