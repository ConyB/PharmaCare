<?php

namespace App\Http\Requests;

use App\Models\MedicineCategory;

/**
 * Edit Category: the same fields and rules as Add. The route's {category} is already a category of
 * the user's organization (another organization's category is a 404 before this request runs).
 */
class UpdateCategoryRequest extends StoreCategoryRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('category'));
    }

    protected function ignoredCategoryId(): ?int
    {
        /** @var MedicineCategory $category */
        $category = $this->route('category');

        return $category->id;
    }
}
