<?php

namespace App\Services\CsvImport;

use App\Enums\RecordStatus;
use App\Models\MedicineCategory;
use App\Models\User;
use App\Support\CategoryFieldRules;
use Illuminate\Support\Facades\Validator;

/**
 * CSV import for Medicine Categories (Administrator only, like Add Category). This is the example
 * to copy for another module. The row rules are the Add form's rules (CategoryFieldRules).
 */
class CategoryCsvImport implements CsvImportModule
{
    public function slug(): string
    {
        return 'categories';
    }

    public function title(): string
    {
        return 'Categories';
    }

    public function singular(): string
    {
        return 'category';
    }

    public function columns(): array
    {
        return ['name' => true, 'description' => false, 'status' => false];
    }

    public function previewColumns(): array
    {
        return ['name', 'status'];
    }

    public function helpText(): string
    {
        return 'Status: Active or Inactive. Blank status becomes Active.';
    }

    public function indexRoute(): string
    {
        return 'categories.index';
    }

    public function authorize(User $user): bool
    {
        return $user->can('create', MedicineCategory::class);
    }

    public function validateRow(array $cells, User $user): array
    {
        $input = CategoryFieldRules::clean([...$cells, 'status' => $this->status($cells['status'])]);

        $validator = Validator::make($input, CategoryFieldRules::rules($user->organization_id), CategoryFieldRules::messages());

        return $validator->fails()
            ? ['values' => [], 'error' => $validator->errors()->first()]
            : ['values' => $input, 'error' => null];
    }

    public function createRecord(array $values, User $user): void
    {
        MedicineCategory::addTo($user->organization_id, $values['name'], $values['description'], RecordStatus::from($values['status']));
    }

    public function duplicateMessage(): string
    {
        return 'A category with this name already exists.';
    }

    /**
     * A blank status means Active, and the words may be in any case ("inactive"). Anything else is
     * passed on unchanged so the shared rule rejects it with the usual message.
     */
    private function status(string $cell): string
    {
        if ($cell === '') {
            return RecordStatus::Active->value;
        }

        foreach (RecordStatus::cases() as $status) {
            if (mb_strtolower($cell) === mb_strtolower($status->value)) {
                return $status->value;
            }
        }

        return $cell;
    }
}
