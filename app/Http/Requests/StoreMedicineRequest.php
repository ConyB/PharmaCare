<?php

namespace App\Http\Requests;

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Support\MedicineFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add Medicine. Only the catalog fields (and, for an Administrator, the status) are ever read: organization_id is the
 * signed-in user's and a Pharmacist's new medicine is always Active, whatever the browser sends. The rules are shared
 * with the CSV import (MedicineFieldRules).
 */
class StoreMedicineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Medicine::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(MedicineFieldRules::clean($this->all()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return MedicineFieldRules::rules($this->user()->organization_id, $this->user()->isAdministrator(), $this->editedMedicine(), $this->all());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return MedicineFieldRules::messages();
    }

    /** The medicine being edited (none when adding). */
    protected function editedMedicine(): ?Medicine
    {
        return null;
    }

    /**
     * @return array{name: string, generic_name: ?string, dosage_form: string, strength: string, unit: string, selling_price: string, reorder_level: int|string, description: ?string}
     */
    public function medicineData(): array
    {
        $data = $this->safe()->only(['name', 'generic_name', 'dosage_form', 'strength', 'unit', 'selling_price', 'reorder_level', 'description']);

        return [...$data, 'generic_name' => $data['generic_name'] ?? null, 'description' => $data['description'] ?? null];
    }

    public function categoryId(): int
    {
        return (int) $this->safe()->input('medicine_category_id');
    }

    /** The Administrator's choice. Anyone else gets null: a new medicine is Active (see the controller) and an edit keeps its status. */
    public function medicineStatus(): ?RecordStatus
    {
        return $this->user()->isAdministrator() ? RecordStatus::from($this->safe()->input('status')) : null;
    }
}
