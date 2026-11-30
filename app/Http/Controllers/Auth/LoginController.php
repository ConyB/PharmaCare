<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Support\ActiveBranch;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login', ['brand' => Brand::forGuest()]);
    }

    public function store(LoginRequest $request, ActiveBranch $activeBranch): RedirectResponse
    {
        $user = $request->authenticate($activeBranch);

        // A new session id after login stops session fixation. The Administrator
        // starts on their own branch, not on a choice left in an older session.
        $request->session()->regenerate();
        $activeBranch->forget($request);

        // Without timestamps: signing in is not an edit, and Users > Details shows `updated_at` as "Last Updated".
        User::withoutTimestamps(fn () => $user->forceFill(['last_login_at' => now()])->saveQuietly());

        return redirect()->intended(route('dashboard'))->with('toast', [
            'type' => 'success',
            'message' => 'Welcome back, '.$user->name.'.',
        ]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard()->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
