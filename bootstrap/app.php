<?php

use App\Http\Middleware\EnsurePreviewEnvironment;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\NoStore;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'active' => EnsureUserIsActive::class,
            'no-store' => NoStore::class,
            'preview-env' => EnsurePreviewEnvironment::class,
        ]);

        // The environment check must run before sign-in, so production answers 404 to everyone.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsurePreviewEnvironment::class);

        // Route model binding runs before ordinary route middleware, so a wrong role would get 404 (missing record)
        // instead of 403, and an inactive user would be answered before being signed out. These three therefore
        // run before the binding, in this order: sign out an unusable user, send no-store, check the role.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureUserIsActive::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: NoStore::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureRole::class);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
