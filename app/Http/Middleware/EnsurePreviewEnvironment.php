<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The component preview exists only in local and testing. Anywhere else it is a plain 404,
 * even for a signed-in Administrator.
 */
class EnsurePreviewEnvironment
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        return $next($request);
    }
}
