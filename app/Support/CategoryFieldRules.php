<?php

namespace App\Support;

use App\Enums\RecordStatus;
use Illuminate\Validation\Rule;

/**
 * The category field rules and messages (FRONTEND_INVENTORY.md section 10.4), written once and used by
 * the Add / Edit Form Requests and by the CSV import, so a CSV row and the Add form can never disagree.
 */
class CategoryFieldRules
{
    /**
     * The uniqueness rule asks the database, so "the same name" means exactly what the unique index
     * means (case and accents ignored). The organization comes from the signed-in user, never the request.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $organizationId, ?int $ignoreCategoryId = null): array
    {
        return [
            // `bail`: do not ask the database about a name that is already invalid.
            'name' => ['bail', 'required', 'string', 'max:120',
                Rule::unique('medicine_categories', 'name')->where('organization_id', $organizationId)->ignore($ignoreCategoryId)],
            'description' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in(array_column(RecordStatus::cases(), 'value'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Category name is required.',
            'name.string' => 'Category name is required.',
            'name.max' => 'Category name must not exceed 120 characters.',
            'name.unique' => 'A category with this name already exists.',
            'description.string' => 'Description must not exceed 500 characters.',
            'description.max' => 'Description must not exceed 500 characters.',
            'status.required' => 'Choose a valid status.',
            'status.in' => 'Choose a valid status.',
        ];
    }

    /**
     * Cleans typed values: the name on one line, the description with single "\n" line breaks
     * (an empty description is null). Anything that is not text is left for the rules to reject.
     *
     * mb_scrub runs first: bytes that are not valid UTF-8 (only a hand-made request can send them) become "?", because
     * MySQL would refuse them with a 500. It also means the uniqueness rule checks the name that is saved.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        $name = $input['name'] ?? null;
        $description = $input['description'] ?? null;

        if (is_string($description)) {
            $description = Text::multiline(mb_scrub($description, 'UTF-8'));
            $description = $description === '' ? null : $description;
        }

        return [
            'name' => is_string($name) ? Text::singleLine(mb_scrub($name, 'UTF-8')) : $name,
            'description' => $description,
            'status' => $input['status'] ?? null,
        ];
    }
}
