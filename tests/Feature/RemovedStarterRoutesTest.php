<?php

// The Breeze starter routes stay removed. /login and /dashboard are real routes
// again (L2) and are tested in tests/Feature/Auth.
it('no longer serves the removed starter routes', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/register', '/profile', '/verify-email', '/reset-password/token']);

it('serves login and the dashboard again from L2', function () {
    $this->get('/login')->assertOk();
    $this->get('/dashboard')->assertRedirect('/login');
});
