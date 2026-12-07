<?php

namespace App\Http\Controllers;

use App\Exceptions\SystemSettingRuleViolation;
use App\Http\Requests\UpdateInventorySettingsRequest;
use App\Http\Requests\UpdatePharmacyProfileRequest;
use App\Http\Requests\UpdateReceiptSettingsRequest;
use App\Models\SystemSetting;
use App\Services\SystemSettingService;
use App\Support\Brand;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * System Settings (L19, plan D28), the Administrator only (role:ADMIN on every route, before anything is read). There is
 * no organization or settings id in any address, field or data attribute: every action works on the signed-in
 * Administrator's own organization, so nobody can reach another organization's settings by changing a number.
 *
 * Four separate frozen forms, each posting only its own fields; every save redirects back to /settings, where the
 * sidebar name, the page title and the logo already show the new values (they are read on every page load).
 */
class SystemSettingController extends Controller
{
    public function edit(Request $request): View
    {
        $settings = SystemSetting::forOrganization($request->user()->organization_id)->first();

        return view('administration.settings.edit', [
            // Null when the row is missing: the page then says so and shows no form (a row is never created here).
            'settings' => $settings,
            'logoUrl' => Brand::logoUrl($settings?->logo_path),
        ]);
    }

    public function updateProfile(UpdatePharmacyProfileRequest $request, SystemSettingService $service): RedirectResponse
    {
        return $this->save(fn () => $service->updateProfile($request->user()->organization_id, $request->profileData()), 'Pharmacy profile updated successfully.');
    }

    public function updateReceipt(UpdateReceiptSettingsRequest $request, SystemSettingService $service): RedirectResponse
    {
        return $this->save(fn () => $service->updateReceipt($request->user()->organization_id, $request->receiptData()), 'Receipt settings updated successfully.');
    }

    public function updateInventory(UpdateInventorySettingsRequest $request, SystemSettingService $service): RedirectResponse
    {
        return $this->save(fn () => $service->updateInventory($request->user()->organization_id, $request->expiryWarningDays()), 'Inventory settings updated successfully.');
    }

    /**
     * Runs one save and answers with the frozen success toast (also when nothing changed: the save simply wrote
     * nothing), or with the refusal as an error toast.
     */
    private function save(Closure $save, string $successMessage): RedirectResponse
    {
        try {
            $save();
        } catch (SystemSettingRuleViolation $violation) {
            return redirect()->route('settings.edit')->with('toast', ['type' => 'error', 'message' => $violation->getMessage()]);
        }

        return redirect()->route('settings.edit')->with('toast', ['type' => 'success', 'message' => $successMessage]);
    }
}
