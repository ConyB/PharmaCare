<?php

namespace App\Http\Middleware;

use App\Enums\RoleCode;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows only the listed roles, for example `role:ADMIN,PHARMACIST`. The role is
 * read from the database through the signed-in user, never from the request.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        $allowed = array_filter(array_map(fn (string $code): ?RoleCode => RoleCode::tryFrom($code), $roles));

        abort_unless($user instanceof User && $user->hasRole(...$allowed), 403);

        return $next($request);
    }
}
