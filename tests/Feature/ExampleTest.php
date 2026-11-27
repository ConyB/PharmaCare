<?php

it('redirects the home page to the foundation check page', function () {
    $this->get('/')->assertRedirect('/foundation-check');
});
