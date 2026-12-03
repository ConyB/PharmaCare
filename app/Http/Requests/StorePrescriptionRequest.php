<?php

namespace App\Http\Requests;

use App\Models\Prescription;
use App\Support\PrescriptionFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Add Prescription. Only the typed header fields, the item rows and the form's hidden markers are read: organization,
 * branch, creator, reference and status come from the server whatever the browser sends. The rules are in
 * PrescriptionFieldRules; the item rows are checked in after() because they need one query for all medicines.
 */
class StorePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Prescription::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(PrescriptionFieldRules::clean($this->all()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...PrescriptionFieldRules::rules($this->user()->organization_id, $this->editedPrescription()),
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
            ...PrescriptionFieldRules::messages(),
            'form_token.required' => PrescriptionFieldRules::TOKEN_MESSAGE,
            'form_token.string' => PrescriptionFieldRules::TOKEN_MESSAGE,
            'form_token.regex' => PrescriptionFieldRules::TOKEN_MESSAGE,
            'form_fingerprint.required' => PrescriptionFieldRules::TOKEN_MESSAGE,
            'form_fingerprint.string' => PrescriptionFieldRules::TOKEN_MESSAGE,
            'form_fingerprint.regex' => PrescriptionFieldRules::TOKEN_MESSAGE,
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            fn (Validator $validator) => PrescriptionFieldRules::validateItems(
                $validator,
                $this->user()->organization_id,
                $this->input(),
                $this->editedPrescription()?->items()->pluck('medicine_id')->map(fn ($id): int => (int) $id)->all() ?? [],
            ),
        ];
    }

    /** The prescription being edited (none when adding). */
    protected function editedPrescription(): ?Prescription
    {
        return null;
    }

    /**
     * @return array{customer_id: ?int, prescriber_name: string, prescription_date: string, notes: ?string}
     */
    public function prescriptionData(): array
    {
        $data = $this->safe()->only(['customer_id', 'prescriber_name', 'prescription_date', 'notes']);

        return [
            'customer_id' => isset($data['customer_id']) ? (int) $data['customer_id'] : null,
            'prescriber_name' => $data['prescriber_name'],
            'prescription_date' => $data['prescription_date'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @return list<array{medicine_id: int, quantity: int, dosage_instructions: ?string, duration: ?string, notes: ?string}>
     */
    public function prescriptionItems(): array
    {
        return PrescriptionFieldRules::lines($this->input('items'));
    }

    public function saveToken(): string
    {
        return (string) $this->input('form_token');
    }
}
