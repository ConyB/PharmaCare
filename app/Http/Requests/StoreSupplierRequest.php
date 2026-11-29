<?php

namespace App\Http\Requests;

use App\Enums\RecordStatus;
use App\Models\Supplier;
use App\Support\SupplierFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add Supplier. Only the six text fields and the status are ever read: organization_id is the signed-in user's,
 * whatever the browser sends. The rules are shared with the CSV import (SupplierFieldRules).
 */
class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Supplier::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(SupplierFieldRules::clean($this->all()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return SupplierFieldRules::rules($this->user()->organization_id, $this->ignoredSupplierId());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return SupplierFieldRules::messages();
    }

    /** The supplier being edited is not a duplicate of itself. */
    protected function ignoredSupplierId(): ?int
    {
        return null;
    }

    /**
     * @return array{name: string, contact_person: ?string, phone: ?string, email: ?string, address: ?string, notes: ?string}
     */
    public function supplierData(): array
    {
        $data = $this->safe()->only(['name', 'contact_person', 'phone', 'email', 'address', 'notes']);

        return [
            'name' => $data['name'],
            'contact_person' => $data['contact_person'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    public function supplierStatus(): RecordStatus
    {
        return RecordStatus::from($this->safe()->input('status'));
    }
}
