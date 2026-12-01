<?php

namespace App\Http\Requests;

use App\Http\Controllers\PurchaseReceivingController;
use App\Models\Purchase;
use App\Support\PurchaseBranchGuard;
use App\Support\PurchaseFieldRules;
use App\Support\ReceivingFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * Receive Stock. Only the batch rows and the form's hidden markers are ever read: the organization, branch, supplier,
 * cost, receiver and status come from the purchase and the server, whatever the browser sends. The rules are in
 * ReceivingFieldRules; PurchaseService checks them again on the locked purchase items.
 */
class ReceivePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The branch is checked here, before anything about the purchase is validated or shown.
        return $this->user()->can('receive', $this->purchase())
            && app(PurchaseBranchGuard::class)->sameBranch($this, $this->purchase(), PurchaseReceivingController::OTHER_BRANCH_MESSAGE) !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ReceivingFieldRules::clean($this->all()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return ['form_token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{40}$/']];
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

    /**
     * The batch rows, checked against the purchase's current items (the frozen error placement: see
     * ReceivingFieldRules::check()).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $checked = ReceivingFieldRules::check($this->input(), $this->purchase()->items()->get(), Carbon::today());

                foreach ($checked['errors'] as $key => $message) {
                    $validator->errors()->add($key, $message);
                }
            },
        ];
    }

    public function saveToken(): string
    {
        return (string) $this->input('form_token');
    }

    private function purchase(): Purchase
    {
        return $this->route('purchase');
    }
}
