<?php

use App\Enums\RecordStatus;
use App\Enums\RoleCode;
use App\Models\User;
use App\Services\UserService;
use Database\Factories\RoleFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The suite runs with the array session driver. These tests use the real database driver, as production does
// (Laravel Cloud), because what they prove is what is left in the `sessions` table.
beforeEach(function () {
    config(['session.driver' => 'database']);

    [$this->admin, $this->organization, $this->main] = signedInAdministrator();
    foreach (RoleCode::cases() as $code) {
        RoleFactory::findOrCreate($code);
    }

    $this->staff = User::factory()->cashier()->create([
        'organization_id' => $this->organization->id, 'branch_id' => $this->main->id,
        'email' => 'sessions@example.test', 'username' => 'sessions', 'remember_token' => 'old-remember-token',
    ]);
});

function sessionRow(string $id, ?int $userId, string $table = 'sessions'): void
{
    DB::table($table)->insert(['id' => $id, 'user_id' => $userId, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => 'x', 'last_activity' => time()]);
}

test('signing in writes a session row for the user', function () {
    auth()->logout();
    $this->post(route('login.store'), ['identity' => 'sessions', 'password' => 'password'])->assertRedirect();

    expect(DB::table('sessions')->where('user_id', $this->staff->id)->count())->toBe(1);
});

test('deactivating a user ends their stored sessions and remember-me token, and reactivating does not bring them back', function () {
    auth()->logout();
    $this->post(route('login.store'), ['identity' => 'sessions', 'password' => 'password', 'remember' => '1']);
    $sessionId = session()->getId();
    expect(DB::table('sessions')->where('id', $sessionId)->exists())->toBeTrue();
    sessionRow('admins-own-session', $this->admin->id);
    $token = $this->staff->fresh()->remember_token;

    $this->actingAs($this->admin)->patch(route('users.deactivate', $this->staff))->assertSessionHas('toast.type', 'success');

    expect(DB::table('sessions')->where('user_id', $this->staff->id)->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', $sessionId)->exists())->toBeFalse()
        ->and($this->staff->fresh()->remember_token)->not->toBe($token)->not->toBeNull()
        ->and(DB::table('sessions')->where('id', 'admins-own-session')->exists())->toBeTrue();

    $this->patch(route('users.activate', $this->staff))->assertSessionHas('toast.type', 'success');

    expect(DB::table('sessions')->where('id', $sessionId)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $this->staff->id)->count())->toBe(0);
});

test('an inactive user cannot sign in, and a signed-in user who is deactivated is signed out on the next request', function () {
    $this->actingAs($this->admin)->patch(route('users.deactivate', $this->staff));

    auth()->logout();
    $this->post(route('login.store'), ['identity' => 'sessions', 'password' => 'password'])->assertSessionHasErrors('login');
    $this->assertGuest();

    // The same, for a request that arrives with a session of the user that is still alive.
    auth()->forgetGuards();
    $this->withSession([auth()->guard()->getName() => $this->staff->id])->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('an administrator resetting a password ends the other sessions and cycles the remember token', function () {
    sessionRow('staff-phone', $this->staff->id);
    sessionRow('staff-laptop', $this->staff->id);

    $this->from(route('users.index'))->put(route('users.update', $this->staff), userPayload([
        '_modal' => 'user-edit', '_record' => $this->staff->id, 'email' => 'sessions@example.test', 'username' => 'sessions',
        'branch_id' => $this->main->id, 'password' => 'brand-new-pass-1',
    ]))->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $this->staff->id)->count())->toBe(0)
        ->and($this->staff->fresh()->remember_token)->not->toBe('old-remember-token');
});

test('editing a user without a new password leaves their sessions and token alone', function () {
    sessionRow('staff-phone', $this->staff->id);

    $this->from(route('users.index'))->put(route('users.update', $this->staff), userPayload([
        '_modal' => 'user-edit', '_record' => $this->staff->id, 'name' => 'Renamed', 'email' => 'sessions@example.test', 'username' => 'sessions',
        'role' => 'PHARMACIST', 'branch_id' => $this->main->id, 'password' => null,
    ]))->assertSessionHasNoErrors();

    expect(DB::table('sessions')->where('id', 'staff-phone')->exists())->toBeTrue()
        ->and($this->staff->fresh()->remember_token)->toBe('old-remember-token');
});

test('the sessions are deleted from the configured session table and connection, and only that one', function () {
    Schema::create('alt_sessions', function ($table) {
        $table->temporary();
        $table->string('id')->primary();
        $table->unsignedBigInteger('user_id')->nullable();
        $table->text('payload');
        $table->integer('last_activity');
    });
    config(['session.table' => 'alt_sessions', 'session.connection' => config('database.default')]);

    DB::table('alt_sessions')->insert([
        ['id' => 'alt-staff', 'user_id' => $this->staff->id, 'payload' => 'x', 'last_activity' => time()],
        ['id' => 'alt-admin', 'user_id' => $this->admin->id, 'payload' => 'x', 'last_activity' => time()],
    ]);
    sessionRow('default-staff', $this->staff->id);

    app(UserService::class)->deactivate($this->admin, $this->staff);

    expect(DB::table('alt_sessions')->pluck('id')->all())->toBe(['alt-admin'])
        ->and(DB::table('sessions')->where('id', 'default-staff')->exists())->toBeTrue();
});

test('with a driver that cannot be listed nothing is deleted and nothing fails', function () {
    config(['session.driver' => 'file']);
    sessionRow('staff-phone', $this->staff->id);

    app(UserService::class)->deactivate($this->admin, $this->staff);

    expect($this->staff->fresh()->status)->toBe(RecordStatus::Inactive)->and(DB::table('sessions')->where('id', 'staff-phone')->exists())->toBeTrue();
});

test('signing in does not move Last Updated but records the last sign-in', function () {
    $this->travel(3)->days();
    $updated = $this->staff->fresh()->updated_at;
    expect($this->staff->fresh()->last_login_at)->toBeNull();

    auth()->logout();
    $this->post(route('login.store'), ['identity' => 'sessions', 'password' => 'password'])->assertRedirect();

    $fresh = $this->staff->fresh();

    expect($fresh->last_login_at)->not->toBeNull()->and($fresh->last_login_at->isToday())->toBeTrue()
        ->and($fresh->updated_at->equalTo($updated))->toBeTrue();
});
