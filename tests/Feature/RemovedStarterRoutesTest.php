<?php

// The Breeze starter routes stay removed. /login and /dashboard are real routes
// again (L2) and are tested in tests/Feature/Auth; /profile is real again since L18 (tests/Feature/Profile).
it('no longer serves the removed starter routes', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/register', '/verify-email', '/reset-password/token']);

it('serves login and the dashboard again from L2, and My Profile from L18', function () {
    $this->get('/login')->assertOk();
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/profile')->assertRedirect('/login');
});

it('still has no Breeze profile PATCH or account DELETE', function () {
    $this->patch('/profile')->assertMethodNotAllowed();
    $this->delete('/profile')->assertMethodNotAllowed();
});
