<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\ForgotPasswordRequest;
use App\Support\Brand;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Presentation only: nothing is sent, stored or looked up. Reset by email is not
 * available yet, so the page tells the user to ask an administrator.
 */
class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password', ['brand' => Brand::forGuest()]);
    }

    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        return redirect()->route('password.request')->with('help_shown', true);
    }
}
