<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\ActiveBranch;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs out a signed-in user who can no longer use the system: the user, role or
 * organization was deactivated, or a Pharmacist/Cashier lost an active branch.
 * An Administrator is not logged out because of a branch; they fall back to the
 * active main branch, and are only logged out if no active branch is left.
 */
class EnsureUserIsActive
{
    public function __construct(private ActiveBranch $activeBranch) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && (! $user->canUseTheSystem() || $this->activeBranch->current($request) === null)) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('toast', [
                'type' => 'error',
                'message' => 'Your account is not available. Contact an administrator.',
            ]);
        }

        return $next($request);
    }
}
