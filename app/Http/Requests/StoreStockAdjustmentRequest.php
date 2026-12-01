<?php

namespace App\Http\Requests;

use App\Enums\MovementType;
use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Support\ActiveBranch;
use App\Support\PurchaseFieldRules;
use App\Support\StockAdjustmentFieldRules;
use App\Support\StockAdjustmentToken;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Adjust / Write Off (Stock Details, L11B). Only the typed fields and the form's hidden markers are read: the
 * organization, branch, medicine, direction, user and reference come from the server whatever the browser sends. The
 * checks here (a plain read of the batch) are for showing the errors in the modal; StockAdjustmentService runs every one
 * of them again on the rows it has locked.
 */
class StoreStockAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('adjust', MedicineBatch::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(StockAdjustmentFieldRules::cleanAdjustment($this->all()));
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
                // A form whose token already saved (a resend after success) is not checked again: the batch has changed
                // because of that very save, and the controller answers "already saved" instead of "changed".
                if ($validator->errors()->isNotEmpty() || $this->alreadySaved()) {
                    return;
                }

                // The branch the form showed is only COMPARED with the working branch, never used (plan D16 item 9).
                $branch = app(ActiveBranch::class)->current($this);

                if ($branch === null || $this->input('form_branch_id') !== (string) $branch->id) {
                    $validator->errors()->add('form', StockAdjustmentFieldRules::branchChangedMessage($branch?->name ?? ''));

                    return;
                }

                $checked = StockAdjustmentFieldRules::checkAdjustment($this->only(['type', 'batch_id', 'quantity', 'reason', 'notes', 'shown_remaining']));

                foreach ($checked['errors'] as $field => $message) {
                    $validator->errors()->add($field, $message);
                }

                if ($checked['values'] === null) {
                    return;
                }

                $values = $checked['values'];
                $medicine = $this->medicine();
                $batch = MedicineBatch::forOrganization($medicine->organization_id)->inBranch($branch)->where('medicine_id', $medicine->id)->find($values['batch_id']);

                if ($batch === null) {
                    $validator->errors()->add('batch_id', StockAdjustmentFieldRules::BATCH_MESSAGE);
                } elseif ($values['type'] === MovementType::AdjustmentIn && $medicine->status !== RecordStatus::Active) {
                    $validator->errors()->add('form', StockAdjustmentFieldRules::inactiveMedicineMessage($medicine->name));
                } elseif ($values['shown_remaining'] !== $batch->quantity_remaining) {
                    $validator->errors()->add('form', StockAdjustmentFieldRules::staleMessage($batch));
                } elseif ($problem = StockAdjustmentFieldRules::limitProblem($values['type'], $batch, $values['quantity'], CarbonImmutable::today())) {
                    $validator->errors()->add($problem['field'], $problem['message']);
                }
            },
        ];
    }

    private function alreadySaved(): bool
    {
        return (new StockAdjustmentToken($this->user(), (string) $this->input('form_token')))->savedMovementId() !== null;
    }

    private function medicine(): Medicine
    {
        return $this->route('medicine');
    }
}
