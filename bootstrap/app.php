<?php

use App\Http\Middleware\EnsurePreviewEnvironment;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\NoStore;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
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
        // System Settings > Branding (L19, plan D28): a logo larger than PHP's post_max_size arrives with an EMPTY body
        // (no file, no token, no _method), and the global ValidatePostSize middleware throws before the session has
        // started, so nothing here can flash an error or old input, and the user would see the bare 413 page. For this
        // one request only (POST settings/logo), send the browser back to the settings page with the fixed value
        // upload=too-large; SystemSettingController::edit() then flashes the frozen message once the session exists.
        // The address is always route('settings.edit'), never one taken from the request, and nothing from the request
        // is read or echoed. Every other too-large request keeps the framework's answer.
        $exceptions->render(function (PostTooLargeException $exception, Request $request) {
            if ($request->isMethod('POST') && $request->is('settings/logo')) {
                return redirect()->to(route('settings.edit', ['upload' => 'too-large']));
            }

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
