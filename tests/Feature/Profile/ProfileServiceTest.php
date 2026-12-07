<?php

use App\Enums\RecordStatus;
use App\Exceptions\UserRuleViolation;
use App\Services\UserService;
use Illuminate\Support\Facades\DB;

// UserService's Profile methods (plan D27): one transaction, ONE lock (the user's own row), re-checked under the lock.

beforeEach(function () {
    [$this->organization, $this->main] = organizationWithMainBranch();
    $this->user = userWithRole('cashier', $this->organization, $this->main, ['email' => 'own@example.test', 'username' => 'own']);
});

function profileValues(array $overrides = []): array
{
    return ['name' => 'Own Person', 'email' => 'own@example.test', 'phone' => null, 'username' => 'own', ...$overrides];
}

/** The locking statements a callback runs (FOR UPDATE and FOR SHARE), in order. */
function profileLocks(array $statements): array
{
    return array_values(array_filter($statements, fn (string $sql): bool => str_contains($sql, 'for update') || str_contains($sql, 'for share') || str_contains($sql, 'lock in share mode')));
}

test('a profile save locks only the user\'s own row, as its first statement', function () {
    $statements = statementsOf(fn () => app(UserService::class)->updateOwnProfile($this->user, profileValues(['phone' => '0700 000 111'])));

    // The only other read is the User model's own plain (non-locking) check that the branch belongs to the organization.
    expect(profileLocks($statements))->toBe([$statements[0]])
        ->and($statements[0])->toContain('from `users`')->toContain('`users`.`id` = ?')->toContain('for update')
        ->and(implode("\n", $statements))->not->toContain('`organizations`');
});

test('a user deactivated while the form was open is refused under the lock and nothing is saved', function () {
    DB::table('users')->where('id', $this->user->id)->update(['status' => RecordStatus::Inactive->value]);

    expect(fn () => app(UserService::class)->updateOwnProfile($this->user, profileValues(['name' => 'Changed'])))
        ->toThrow(UserRuleViolation::class, 'Your account is not available. Contact an administrator.');

    expect($this->user->fresh()->name)->not->toBe('Changed');
});

test('an email or username taken after validation is refused by the unique index as the right field', function (array $values, string $field, string $message) {
    userWithRole('cashier', $this->organization, $this->main, ['email' => 'late@example.test', 'username' => 'late']);

    try {
        app(UserService::class)->updateOwnProfile($this->user, profileValues($values));
        $this->fail('The duplicate was not refused.');
    } catch (UserRuleViolation $violation) {
        expect($violation->field)->toBe($field)->and($violation->getMessage())->toBe($message);
    }

    expect($this->user->fresh())->email->toBe('own@example.test')->username->toBe('own');
})->with([
    'email' => [['email' => 'late@example.test'], 'email', 'Email must be unique.'],
    // The user's own unchanged email is in the table too: it must not be taken for the clash.
    'username, any case' => [['username' => 'LATE'], 'username', 'Username must be unique.'],
]);

test('the refused duplicate comes back to the form as an inline error with the typed values', function () {
    userWithRole('cashier', $this->organization, $this->main, ['email' => 'late@example.test']);
    // Validation passes (it sees no clash yet); the unique index then refuses, as when another save won a moment earlier.
    $this->mock(UserService::class)->shouldReceive('updateOwnProfile')->andThrow(new UserRuleViolation('Email must be unique.', 'email'));

    $this->actingAs($this->user)->put(route('profile.update'), profilePayload($this->user, ['email' => 'typed@example.test', 'role' => 'ADMIN']))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors(['email' => 'Email must be unique.']);

    expect(session()->getOldInput('email'))->toBe('typed@example.test')
        ->and(session()->hasOldInput('role'))->toBeFalse();
});

test('the inactive refusal is an error toast on the profile page', function () {
    $this->mock(UserService::class)->shouldReceive('updateOwnProfile')->andThrow(new UserRuleViolation(UserService::OWN_ACCOUNT_UNAVAILABLE_MESSAGE));

    $this->actingAs($this->user)->put(route('profile.update'), profilePayload($this->user))
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('toast', ['type' => 'error', 'message' => 'Your account is not available. Contact an administrator.']);
});
