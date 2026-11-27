<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BranchSwitchController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Guests go to the sign-in page, signed-in users to their dashboard.
Route::redirect('/', '/dashboard');

Route::view('/foundation-check', 'foundation-check')->name('foundation.check');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:forgot-password')
        ->name('password.email');
});

Route::middleware(['auth', 'active', 'no-store'])->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', [DashboardController::class, 'show'])->name('dashboard');

    Route::post('/branch-context', [BranchSwitchController::class, 'update'])
        ->middleware('role:ADMIN')
        ->name('branch-context.update');
});
