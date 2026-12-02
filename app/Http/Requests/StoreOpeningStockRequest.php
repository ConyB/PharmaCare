<?php

namespace App\Http\Requests;

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Services\PurchaseService;
use App\Support\ActiveBranch;
use App\Support\PurchaseFieldRules;
use App\Support\ReceivingFieldRules;
use App\Support\StockAdjustmentFieldRules;
use App\Support\StockAdjustmentToken;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Record Opening Stock (Stock Details, L11B). Only the typed fields and the form's hidden markers are read: the
 * organization, branch, medicine, supplier (none), purchase line (none), received date and reference come from the
 * server. The batch number and dates follow the receiving rules and messages; the checks here (a plain read for the lot
 * rule) are for showing the errors, and StockAdjustmentService runs every one of them again under its locks.
 */
class StoreOpeningStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adjust', MedicineBatch::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(StockAdjustmentFieldRules::cleanOpeningStock($this->all()));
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
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // A resend after success is answered "already saved" by the controller, not refused by the lot rule.
                if ($validator->errors()->isNotEmpty() || (new StockAdjustmentToken($this->user(), (string) $this->input('form_token')))->savedMovementId() !== null) {
                    return;
                }

                $branch = app(ActiveBranch::class)->current($this);

                if ($branch === null || $this->input('form_branch_id') !== (string) $branch->id) {
                    $validator->errors()->add('form', StockAdjustmentFieldRules::branchChangedMessage($branch?->name ?? ''));

                    return;
                }

                $checked = StockAdjustmentFieldRules::checkOpeningStock(
                    $this->only(['batch_number', 'quantity', 'manufacture_date', 'expiry_date', 'unit_cost', 'notes']),
                    CarbonImmutable::today(),
                );

                foreach ($checked['errors'] as $field => $message) {
                    $validator->errors()->add($field, $message);
                }

                $medicine = $this->medicine();

                if ($medicine->status !== RecordStatus::Active) {
                    $validator->errors()->add('form', StockAdjustmentFieldRules::inactiveMedicineMessage($medicine->name));

                    return;
                }

                if ($checked['values'] !== null) {
                    $values = $checked['values'];
                    $otherExpiry = ReceivingFieldRules::otherLotExpiry($medicine->organization_id, $medicine->id, $values['batch_number'], $values['expiry_date']);

                    if ($otherExpiry !== null) {
                        $validator->errors()->add('batch_number', PurchaseService::lotMessage($values['batch_number'], $medicine->name, $otherExpiry));
                    }
                }
            },
        ];
    }

    private function medicine(): Medicine
    {
        return $this->route('medicine');
    }
}
