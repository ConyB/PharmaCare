<?php

namespace App\Http\Requests;

use App\Support\SettingFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * System Settings > Receipt Settings (L19, plan D28): the receipt header and footer only (SettingFieldRules). Errors in
 * this form's own bag (settingsReceipt).
 */
class UpdateReceiptSettingsRequest extends FormRequest
{
    protected $errorBag = 'settingsReceipt';

    protected $redirectRoute = 'settings.edit';

    /** The route allows the Administrator only (role:ADMIN, before anything else). */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(SettingFieldRules::cleanReceipt($this->all()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return SettingFieldRules::receiptRules();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return SettingFieldRules::receiptMessages();
    }

    /**
     * @return array{receipt_header: ?string, receipt_footer: ?string}
     */
    public function receiptData(): array
    {
        $safe = $this->safe();

        return [
            'receipt_header' => $safe->input('receipt_header'),
            'receipt_footer' => $safe->input('receipt_footer'),
        ];
    }
}
