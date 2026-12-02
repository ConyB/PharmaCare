<?php

namespace App\Http\Requests;

use App\Models\Sale;
use App\Support\SaleBranchGuard;
use App\Support\SaleCancellationFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The Cancel Sale modal (Sale Details, L12B). Only reason, note and form_complete are read: the organization, branch,
 * user, the sale's status, items, quantities, batches, the time and every reference come from the server whatever the
 * browser sends. The checks here only show the errors in the modal; SaleCancellationService runs them again, and every
 * rule that needs the database, on the rows it has locked.
 */
class CancelSaleRequest extends FormRequest
{
    /**
     * The Administrator of the sale's organization (SalePolicy::cancel), and the sale must be in the ACTIVE branch: the
     * branch is checked here, before the fields, so another branch's sale always gets the SaleBranchGuard 404 page.
     */
    public function authorize(): bool
    {
        if (! $this->user()->can('cancel', $this->sale())) {
            return false;
        }

        app(SaleBranchGuard::class)->sameBranch($this, $this->sale());

        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(SaleCancellationFieldRules::clean($this->all()));
    }

    /**
     * Every field rule is in SaleCancellationFieldRules (after()), so the messages are written once.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $checked = SaleCancellationFieldRules::check($this->only(['reason', 'note', 'form_complete']) + ['reason' => null, 'note' => null, 'form_complete' => null]);

                foreach ($checked['errors'] as $field => $message) {
                    $validator->errors()->add($field, $message);
                }
            },
        ];
    }

    private function sale(): Sale
    {
        return $this->route('sale');
    }
}
