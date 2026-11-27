<?php

use Illuminate\Support\Facades\Route;

// Temporary: a later phase replaces this redirect with the real home route.
Route::redirect('/', '/foundation-check');

Route::view('/foundation-check', 'foundation-check')->name('foundation.check');
