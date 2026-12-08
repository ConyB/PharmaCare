<?php

namespace App\Http\Requests;

use App\Support\SettingFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * System Settings > Pharmacy Profile (L19, plan D28): pharmacy name, phone, email and address only (SettingFieldRules).
 * Whose settings it is comes from the signed-in user, never from the request; the currency is never read (UGX only).
 *
 * The errors go into this form's own bag (settingsProfile), so they never show on the other three forms.
 */
class UpdatePharmacyProfileRequest extends FormRequest
{
    protected $errorBag = 'settingsProfile';

    /** A failed save always goes back to the settings page (not to whatever the Referer says). */
    protected $redirectRoute = 'settings.edit';

    /** The route allows the Administrator only (role:ADMIN, before anything else). */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(SettingFieldRules::cleanProfile($this->all()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return SettingFieldRules::profileRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return SettingFieldRules::profileMessages();
    }

    /**
     * Only the four profile columns, cleaned and validated.
     *
     * @return array{pharmacy_name: string, phone: ?string, email: ?string, address: ?string}
     */
    public function profileData(): array
    {
        $safe = $this->safe();

        return [
            'pharmacy_name' => $safe->input('pharmacy_name'),
            'phone' => $safe->input('phone'),
            'email' => $safe->input('email'),
            'address' => $safe->input('address'),
        ];
    }
}
