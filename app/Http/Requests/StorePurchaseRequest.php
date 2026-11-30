<?php

namespace App\Http\Requests;

use App\Models\Purchase;
use App\Support\PurchaseFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * New Purchase. Only the typed header fields, the item rows and the form's hidden markers are ever read: the organization,
 * branch, creator, status, reference and totals come from the server whatever the browser sends. The rules are in
 * PurchaseFieldRules; the item rows are checked in after() because they need one query for all medicines.
 */
class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Purchase::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(PurchaseFieldRules::clean($this->all()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...PurchaseFieldRules::rules($this->user()->organization_id, $this->editedPurchase()),
            ...$this->markerRules(),
        ];
    }

    /**
     * The hidden marker this form needs: the one-time save token.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function markerRules(): array
    {
        return ['form_token' => ['required', 'string', 'regex:/^[A-Za-z0-9]{40}$/']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...PurchaseFieldRules::messages(),
            'form_token.required' => PurchaseFieldRules::TOKEN_MESSAGE,
            'form_token.string' => PurchaseFieldRules::TOKEN_MESSAGE,
            'form_token.regex' => PurchaseFieldRules::TOKEN_MESSAGE,
            'form_version.required' => PurchaseFieldRules::TOKEN_MESSAGE,
            'form_version.regex' => PurchaseFieldRules::TOKEN_MESSAGE,
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => PurchaseFieldRules::validateItems(
                $validator,
                $this->user()->organization_id,
                $this->input(),
                $this->editedPurchase()?->items()->pluck('medicine_id')->map(fn ($id): int => (int) $id)->all() ?? [],
            ),
        ];
    }

    /** The Draft being edited (none when adding). */
    protected function editedPurchase(): ?Purchase
    {
        return null;
    }

    /**
     * @return array{supplier_id: int, supplier_invoice_number: ?string, purchase_date: string, notes: ?string}
     */
    public function purchaseData(): array
    {
        $data = $this->safe()->only(['supplier_id', 'supplier_invoice_number', 'purchase_date', 'notes']);

        return [
            'supplier_id' => (int) $data['supplier_id'],
            'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
            'purchase_date' => $data['purchase_date'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @return list<array{medicine_id: int, quantity: int, unit_cost: string}>
     */
    public function purchaseItems(): array
    {
        return PurchaseFieldRules::lines($this->input('items'));
    }

    public function saveToken(): string
    {
        return (string) $this->input('form_token');
    }
}
