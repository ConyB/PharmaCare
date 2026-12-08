<?php

namespace App\Http\Requests;

use App\Support\SettingFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * System Settings > Inventory & Expiry (L19, plan D28): the expiry warning days only (SettingFieldRules). Errors in this
 * form's own bag (settingsInventory). The low-stock default is not here: stock status uses reorder_level only.
 */
class UpdateInventorySettingsRequest extends FormRequest
{
    protected $errorBag = 'settingsInventory';

    protected $redirectRoute = 'settings.edit';

    /** The route allows the Administrator only (role:ADMIN, before anything else). */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(SettingFieldRules::cleanInventory($this->all()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return SettingFieldRules::inventoryRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return SettingFieldRules::inventoryMessages();
    }

    /** The validated number of days (the rules already proved it is a whole number from 1 to 365). */
    public function expiryWarningDays(): int
    {
        return (int) SettingFieldRules::warningDays($this->safe()->input('expiry_warning_days'));
    }
}
