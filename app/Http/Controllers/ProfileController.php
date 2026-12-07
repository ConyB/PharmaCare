<?php

namespace App\Http\Controllers;

use App\Exceptions\UserRuleViolation;
use App\Http\Requests\UpdateProfileRequest;
use App\Services\UserService;
use App\Support\ActiveBranch;
use App\Support\UserFieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * My Profile (L18, plan D27), for all three roles. There is no user id in any address or form: every action works on
 * $request->user(), so nobody can open or change another user's profile. Role, branch and status are shown, never read.
 */
class ProfileController extends Controller
{
    public function edit(Request $request, ActiveBranch $activeBranch): View
    {
        return view('profile.edit', [
            'user' => $request->user()->loadMissing(['role', 'branch']),
            // The Administrator's Current Operational Branch: the active branch the topbar shows.
            'operationalBranch' => $activeBranch->current($request),
        ]);
    }

    public function update(UpdateProfileRequest $request, UserService $service): RedirectResponse
    {
        try {
            $service->updateOwnProfile($request->user(), $request->profileData());
        } catch (UserRuleViolation $violation) {
            $back = redirect()->route('profile.edit');

            return $violation->field !== null
                ? $back->withInput($request->only([...UserFieldRules::PERSONAL_FIELDS, '_page_form']))->withErrors([$violation->field => $violation->getMessage()])
                : $back->with('toast', ['type' => 'error', 'message' => $violation->getMessage()]);
        }

        // The same toast when nothing changed (frozen): the save simply wrote nothing.
        return redirect()->route('profile.edit')->with('toast', ['type' => 'success', 'message' => 'Profile updated successfully.']);
    }
}
