<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

test('the forgot-password page renders with the honest wording', function () {
    $this->get('/forgot-password')
        ->assertOk()
        ->assertSee('Forgot password?')
        ->assertDontSee('simulate')
        ->assertDontSee('Check your inbox')
        ->assertDontSee('have been sent');
});

test('submitting shows the contact-your-administrator card and sends nothing', function () {
    Mail::fake();
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch);

    $this->post('/forgot-password', ['identity' => $user->email])->assertRedirect('/forgot-password');

    $this->followingRedirects()->get('/forgot-password')
        ->assertSee('Contact your administrator')
        ->assertSee('not available yet');

    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    expect(Schema::hasTable('password_reset_tokens'))->toBeFalse();
});

test('an unknown identity gets the same answer, so accounts cannot be probed', function () {
    $this->post('/forgot-password', ['identity' => 'nobody@example.test'])->assertRedirect('/forgot-password');
    expect(User::count())->toBe(0);
});

test('an empty identity is a validation error', function () {
    $this->from('/forgot-password')->post('/forgot-password', ['identity' => ''])
        ->assertSessionHasErrors('identity');
});

test('the forgot-password endpoint is rate limited', function () {
    foreach (range(1, 5) as $attempt) {
        $this->post('/forgot-password', ['identity' => 'someone@example.test'])->assertRedirect('/forgot-password');
    }

    $this->post('/forgot-password', ['identity' => 'someone@example.test'])->assertStatus(429);
});

test('only the approved tables exist after L2', function () {
    expect(DB::getSchemaBuilder()->hasTable('users'))->toBeTrue()
        ->and(DB::getSchemaBuilder()->hasTable('roles'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'email_verified_at'))->toBeFalse();
});
