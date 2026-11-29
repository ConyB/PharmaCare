<?php

namespace App\Http\Requests;

use App\Enums\RecordStatus;
use App\Models\MedicineCategory;
use App\Support\CategoryFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Add Category. Only name, description and status are ever read: organization_id is the signed-in
 * user's, whatever the browser sends. The rules are shared with the CSV import (CategoryFieldRules).
 */
class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', MedicineCategory::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(CategoryFieldRules::clean($this->all()));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return CategoryFieldRules::rules($this->user()->organization_id, $this->ignoredCategoryId());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return CategoryFieldRules::messages();
    }

    /** The category being edited is not a duplicate of itself. */
    protected function ignoredCategoryId(): ?int
    {
        return null;
    }

    /**
     * @return array{name: string, description: ?string}
     */
    public function categoryData(): array
    {
        $data = $this->safe()->only(['name', 'description']);

        return ['name' => $data['name'], 'description' => $data['description'] ?? null];
    }

    public function categoryStatus(): RecordStatus
    {
        return RecordStatus::from($this->safe()->input('status'));
    }
}
