<?php

namespace App\Providers;

use App\Enums\RoleCode;
use App\Models\User;
use App\View\Composers\ShellComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // One gate per role, for views and policies. The role always comes from the database.
        Gate::define('is-admin', fn (User $user): bool => $user->hasRole(RoleCode::Admin));
        Gate::define('is-pharmacist', fn (User $user): bool => $user->hasRole(RoleCode::Pharmacist));
        Gate::define('is-cashier', fn (User $user): bool => $user->hasRole(RoleCode::Cashier));

        View::composer('layouts.app', ShellComposer::class);

        RateLimiter::for('forgot-password', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
    }
}
