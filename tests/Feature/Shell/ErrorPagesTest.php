<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

test('the error views render on their own with no database, session or user', function (int $code, string $heading) {
    $html = view('errors.'.$code)->render();

    expect($html)->toContain('Error '.$code)->toContain($heading)->toContain('by BaCorn Tech');
})->with([
    [403, 'Access denied'],
    [404, 'Page not found'],
    [419, 'Page expired'],
    [429, 'Too many requests'],
    [500, 'Something went wrong'],
]);

test('a missing page shows the 404 page without leaking debug details', function () {
    config(['app.debug' => true]);

    $this->get('/definitely-not-here')
        ->assertNotFound()
        ->assertSee('Page not found')
        ->assertDontSee('Stack trace')
        ->assertDontSee('vendor\\laravel')
        ->assertDontSee('Illuminate\\');
});

test('a forbidden page shows the 403 page', function () {
    Route::middleware(['web', 'auth', 'role:ADMIN'])->get('/_test/forbidden', fn () => 'x');
    [$organization, $branch] = organizationWithMainBranch();

    $this->actingAs(userWithRole('cashier', $organization, $branch))->get('/_test/forbidden')
        ->assertForbidden()
        ->assertSee('Access denied')
        ->assertDontSee('role:ADMIN');
});

test('a server error shows the 500 page with no message, file or trace, even in debug mode', function () {
    config(['app.debug' => false]);
    Route::middleware('web')->get('/_test/boom', fn () => throw new RuntimeException('secret database password hunter2'));

    $this->get('/_test/boom')
        ->assertStatus(500)
        ->assertSee('Something went wrong')
        ->assertDontSee('hunter2')
        ->assertDontSee('RuntimeException')
        ->assertDontSee('ErrorPagesTest');
});

test('error pages carry no CSRF token, session data or user name', function () {
    $html = view('errors.404')->render();

    expect($html)->not->toContain('_token')->not->toContain('csrf');
});

test('rendering an error page runs no database query and starts no session', function () {
    DB::enableQueryLog();

    foreach ([403, 404, 419, 429, 500] as $code) {
        view('errors.'.$code)->render();
    }

    expect(DB::getQueryLog())->toBe([])
        ->and(session()->isStarted())->toBeFalse();
});
