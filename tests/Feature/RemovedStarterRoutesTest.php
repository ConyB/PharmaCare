<?php

// Later phases replace these routes and update this test.
it('no longer serves the removed starter routes', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/login', '/register', '/dashboard', '/profile']);
