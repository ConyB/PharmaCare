<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\Branch;
use App\Models\Organization;
use Database\Factories\RoleFactory;
use Illuminate\Support\Facades\Route;

// My Profile (L18, plan D27): every role, own account only, no id anywhere.

test('each role opens My Profile and sees only their own account', function (string $role) {
    [$user, $organization, $main] = signedInAs($role);
    userWithRole('cashier', $organization, $main, ['name' => 'Colleague Person', 'email' => 'colleague@example.test']);

    $this->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('<title>My Profile | ', false)
        ->assertSee($user->name)
        ->assertSee('value="'.$user->email.'"', false)
        ->assertDontSee('Colleague Person')
        ->assertDontSee('colleague@example.test');
})->with(['admin', 'pharmacist', 'cashier']);

test('a guest is sent to sign in', function () {
    $this->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->put(route('profile.update'), ['name' => 'X'])->assertRedirect(route('login'));
});

test('an inactive user is signed out instead of seeing the page or saving', function () {
    [$organization, $main] = organizationWithMainBranch();
    $user = userWithRole('cashier', $organization, $main, ['status' => RecordStatus::Inactive]);

    $this->actingAs($user)->get(route('profile.edit'))->assertRedirect(route('login'));
    $this->assertGuest();

    $this->actingAs($user)->put(route('profile.update'), profilePayload($user, ['name' => 'Changed']))->assertRedirect(route('login'));
    expect($user->fresh()->name)->not->toBe('Changed');
});

test('no profile route takes a user id', function () {
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (str_starts_with((string) $route->getName(), 'profile.')) {
            expect($route->parameterNames())->toBe([], $route->getName().' must not take a parameter');
        }
    }
});

test('posting another user\'s id or any ownership field changes nothing but the own personal fields', function () {
    [$user, $organization, $main] = signedInAs('cashier');
    $other = userWithRole('pharmacist', $organization, $main);
    $second = Branch::factory()->create(['organization_id' => $organization->id]);
    $foreign = Organization::factory()->create();
    $adminRole = RoleFactory::findOrCreate(RoleCode::Admin)->id;
    $otherBefore = $other->fresh()->getAttributes();
    $userBefore = $user->fresh()->getAttributes();

    $this->put(route('profile.update'), profilePayload($user, [
        'name' => 'Own New Name',
        'id' => $other->id, 'user_id' => $other->id, 'role' => 'ADMIN', 'role_id' => $adminRole, 'branch_id' => $second->id,
        'status' => 'Inactive', 'organization_id' => $foreign->id, 'password' => 'a-new-password-1',
    ]))->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

    $after = $user->fresh()->getAttributes();

    expect($other->fresh()->getAttributes())->toBe($otherBefore)
        ->and($after['name'])->toBe('Own New Name')
        ->and(collect($after)->except(['name', 'updated_at'])->all())->toBe(collect($userBefore)->except(['name', 'updated_at'])->all());
});

test('the page is never cached by the browser', function () {
    signedInAs('cashier');

    $response = $this->get(route('profile.edit'));

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Pragma'))->toBe('no-cache');
});
