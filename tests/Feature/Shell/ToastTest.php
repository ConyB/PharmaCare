<?php

use App\Models\User;
use Illuminate\Support\ViewErrorBag;

const VALIDATION_TOAST = 'Please correct the highlighted fields.';

function previewAdmin(): User
{
    [$organization, $branch] = organizationWithMainBranch();

    return userWithRole('admin', $organization, $branch);
}

test('a toast flash renders the toast call with its type', function () {
    $this->actingAs(previewAdmin())
        ->withSession(['toast' => ['type' => 'success', 'message' => 'Category added successfully.']])
        ->get('/dashboard')
        ->assertSee('PharmaCareComponents.showToast(', false)
        ->assertSee('Category added successfully.');
});

test('no flash renders no toast call', function () {
    $this->actingAs(previewAdmin())->get('/dashboard')
        ->assertDontSee('PharmaCareComponents.showToast(', false)
        ->assertDontSee(VALIDATION_TOAST);
});

test('the toast message text is escaped', function () {
    $this->actingAs(previewAdmin())
        ->withSession(['toast' => ['type' => 'success', 'message' => '<script>alert(1)</script>']])
        ->get('/dashboard')
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('an unknown toast type falls back to info', function () {
    $this->actingAs(previewAdmin())
        ->withSession(['toast' => ['type' => 'evil', 'message' => 'Hello']])
        ->get('/dashboard')
        ->assertDontSee('evil');
});

test('a failed modal form shows the one validation toast from the shell', function () {
    $this->actingAs(previewAdmin())
        ->from(route('preview.components'))
        ->post(route('preview.store'), ['_modal' => 'preview-add', 'name' => '', 'status' => 'Active'])
        ->assertRedirect(route('preview.components'));

    $html = $this->get(route('preview.components'))->getContent();

    expect(substr_count($html, VALIDATION_TOAST))->toBe(1);
});

test('a failed password change (errors in its own bag) shows the one validation toast, and the details form keeps the saved values', function () {
    [$organization, $branch] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $branch, ['name' => 'Saved Name', 'email' => 'saved@example.test']);

    $this->actingAs($user)->from(route('profile.edit'))->put(route('profile.password.update'), [
        'current_password' => '', 'password' => '', 'password_confirmation' => '', '_page_form' => 'profile-password',
    ])->assertRedirect(route('profile.edit').'#profileSecurity');

    $html = $this->get(route('profile.edit'))->getContent();

    expect(substr_count($html, VALIDATION_TOAST))->toBe(1)
        ->and($html)->toContain('Enter your current password.')
        ->and($html)->toContain('value="Saved Name"')->toContain('value="saved@example.test"');
});

test('a failed Users modal form still shows the one validation toast and reopens its modal', function () {
    [$organization, $this->main] = organizationWithMainBranch();
    $admin = userWithRole('admin', $organization, $this->main);

    $this->actingAs($admin)->from(route('users.index'))
        ->post(route('users.store'), userPayload(['email' => 'bad']))
        ->assertRedirect(route('users.index'));

    $html = $this->get(route('users.index'))->getContent();

    expect(substr_count($html, VALIDATION_TOAST))->toBe(1)
        ->and($html)->toMatch('/id="user-add"[^>]*data-reopen/');
});

test('the sign-in pages keep their own error behaviour without the validation toast', function () {
    $this->from('/login')->post('/login', ['identity' => 'nobody@example.test', 'password' => 'wrong'])
        ->assertRedirect('/login');

    $this->get('/login')
        ->assertSee('The email or password you entered is incorrect.')
        ->assertDontSee(VALIDATION_TOAST);
});

test('an explicit toast flash wins over the validation toast', function () {
    $this->actingAs(previewAdmin())
        ->withSession(['toast' => ['type' => 'info', 'message' => 'Something else.'], 'errors' => new ViewErrorBag, '_old_input' => ['_modal' => 'x']])
        ->get('/dashboard')
        ->assertSee('Something else.')
        ->assertDontSee(VALIDATION_TOAST);
});
