<?php

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\BranchSwitchController;
use App\Http\Controllers\ComponentPreviewController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Guests go to the sign-in page, signed-in users to their dashboard.
Route::redirect('/', '/dashboard');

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

// Developer-only component preview and its demo forms (local and testing). They validate and
// flash a toast but never write a record. The middleware also answers 404 anywhere else.
if (app()->environment(['local', 'testing'])) {
    Route::middleware(['preview-env', 'auth', 'active', 'no-store', 'role:ADMIN'])
        ->prefix('_preview')
        ->name('preview.')
        ->group(function () {
            Route::get('/components', [ComponentPreviewController::class, 'show'])->name('components');
            Route::post('/components', [ComponentPreviewController::class, 'store'])->name('store');
            Route::put('/components/{item}', [ComponentPreviewController::class, 'update'])->whereNumber('item')->name('update');
            Route::patch('/components/{item}/status', [ComponentPreviewController::class, 'toggle'])->whereNumber('item')->name('toggle');
        });
}
