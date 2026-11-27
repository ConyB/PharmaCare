<?php

it('sends a guest from the home page to the login page', function () {
    $this->followingRedirects()->get('/')->assertOk()->assertSee('Welcome back');
});
