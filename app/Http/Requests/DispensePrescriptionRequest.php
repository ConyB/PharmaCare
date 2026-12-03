<?php

namespace App\Http\Requests;

use App\Models\Prescription;
use App\Support\PrescriptionBranchGuard;
use App\Support\PurchaseFieldRules;
use App\Support\SaleCheckoutToken;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Complete Sale on the dispensing page (L14, plan D23). Only the shape of the one-time token is checked here; the
 * payment, the total the page showed and the items fingerprint are checked by SaleCheckoutService::dispense(), which
 * takes the medicines, quantities and customer from the prescription, never from the request.
 */
class DispensePrescriptionRequest extends FormRequest
{
    /** The token and the fingerprint are never refilled: the dispensing page issues its own. */
    protected $dontFlash = ['form_token', 'items_fingerprint'];

    /** The Administrator or Pharmacist, on a prescription of the ACTIVE branch (checked before anything else is read). */
    public function authorize(): bool
    {
        return $this->user()->can('dispense', $this->prescription())
            && app(PrescriptionBranchGuard::class)->sameBranch($this, $this->prescription()) !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['form_token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{'.SaleCheckoutToken::LENGTH.'}$/']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'form_token.required' => PurchaseFieldRules::TOKEN_MESSAGE,
            'form_token.string' => PurchaseFieldRules::TOKEN_MESSAGE,
            'form_token.regex' => PurchaseFieldRules::TOKEN_MESSAGE,
        ];
    }

    /** A refused request goes back to the dispensing page, whose #posError shows the one message. */
    protected function getRedirectUrl(): string
    {
        return route('prescriptions.dispense', $this->prescription());
    }

    private function prescription(): Prescription
    {
        return $this->route('prescription');
    }
}
