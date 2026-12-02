<?php

namespace App\Http\Requests;

use App\Models\Sale;
use App\Support\ActiveBranch;
use App\Support\PurchaseFieldRules;
use App\Support\SaleCheckoutToken;
use App\Support\SaleFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Complete Sale on the Point of Sale (L12, plan D20). Only the shape of the request is checked here (SaleFieldRules,
 * no database); every rule that needs the database is checked by SaleCheckoutService on the rows it has locked. A
 * refused form goes back to the Point of Sale with the cart refilled and ONE message in #posError (error key
 * `checkout`). The organization, branch, user, prices, totals, batches, status and references are never read from it.
 */
class StoreSaleRequest extends FormRequest
{
    /** Back to the Point of Sale, never to wherever the browser came from. */
    protected $redirectRoute = 'pos.index';

    /** The one-time token and the branch marker are never refilled: a reloaded page issues its own. */
    protected $dontFlash = ['form_token', 'form_branch_id'];

    public function authorize(): bool
    {
        return $this->user()->can('create', Sale::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(SaleFieldRules::clean($this->all()));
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

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // Nothing more to check when the token already failed, when the token already completed its sale (the
                // controller sends the cashier to it) or when the branch changed (the controller clears the cart).
                if ($validator->errors()->isNotEmpty() || $this->alreadyCompleted() || $this->branchChanged()) {
                    return;
                }

                $error = SaleFieldRules::check(SaleFieldRules::clean($this->all()))['error'];

                if ($error !== null) {
                    $validator->errors()->add('checkout', $error);
                }
            },
        ];
    }

    /** The branch the page was rendered for is only COMPARED with the working branch, never used (plan D16 item 9). */
    public function branchChanged(): bool
    {
        $branch = app(ActiveBranch::class)->current($this);

        return $branch === null || $this->input('form_branch_id') !== (string) $branch->id;
    }

    private function alreadyCompleted(): bool
    {
        return (new SaleCheckoutToken($this->user(), (string) $this->input('form_token')))->savedSaleId() !== null;
    }
}
