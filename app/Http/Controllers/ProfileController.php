<?php

namespace App\Http\Controllers;

use App\Exceptions\UserRuleViolation;
use App\Http\Requests\UpdatePasswordRequest;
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

    /**
     * No redirect here ever carries a password: a refusal flashes only the page-form marker (so the shared toast
     * partial shows "Please correct the highlighted fields."), and the errors go into the password form's own bag.
     */
    public function updatePassword(UpdatePasswordRequest $request, UserService $service): RedirectResponse
    {
        try {
            $service->changeOwnPassword($request->user(), $request->currentPassword(), $request->newPassword(), $request->session()->getId());
        } catch (UserRuleViolation $violation) {
            return $violation->field !== null
                ? redirect()->to(route('profile.edit').'#profileSecurity')
                    ->withInput(['_page_form' => 'profile-password'])
                    ->withErrors([$violation->field => $violation->getMessage()], 'updatePassword')
                : redirect()->route('profile.edit')->with('toast', ['type' => 'error', 'message' => $violation->getMessage()]);
        }

        // A new id for this browser's session. regenerate(TRUE) also deletes the old id's row: with false the old row
        // would stay in the sessions table, still signed in, for anyone holding the old cookie. The service already
        // deleted every other session of this user, so after this the new id is the only one left.
        $request->session()->regenerate(true);

        return redirect()->route('profile.edit')->with('toast', ['type' => 'success', 'message' => 'Password changed successfully.']);
    }
}
