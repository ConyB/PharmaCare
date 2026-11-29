<?php

namespace App\Services\CsvImport;

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\User;
use App\Services\MedicineService;
use App\Support\MedicineFieldRules;
use App\Support\Text;
use Illuminate\Support\Facades\Validator;

/**
 * CSV import for Medicines (Administrator and Pharmacist, like Add Medicine). The row rules are the Add form's rules
 * (MedicineFieldRules). It never creates a category: category_name must match an Active category of the user's
 * organization. Only an Administrator's status column counts; a Pharmacist's rows are always Active.
 */
class MedicineCsvImport implements CsvImportModule
{
    public function __construct(private readonly MedicineService $medicines) {}

    public function slug(): string
    {
        return 'medicines';
    }

    public function title(): string
    {
        return 'Medicines';
    }

    public function singular(): string
    {
        return 'medicine';
    }

    public function columns(): array
    {
        return [
            'name' => true, 'generic_name' => false, 'category_name' => true, 'dosage_form' => true, 'strength' => true,
            'unit' => true, 'selling_price' => true, 'reorder_level' => true, 'description' => false, 'status' => false,
        ];
    }

    public function previewColumns(): array
    {
        return ['name', 'category_name', 'strength'];
    }

    public function helpText(): string
    {
        return 'Import categories first: category_name must match an active category. Dosage forms: '.implode(', ', MedicineFieldRules::DOSAGE_FORMS)
            .'. Units: '.implode(', ', MedicineFieldRules::UNITS)
            .'. Status: Active or Inactive (blank means Active; only an Administrator can set it, every Pharmacist row is Active). Price and reorder level use plain numbers without UGX.';
    }

    public function indexRoute(): string
    {
        return 'medicines.index';
    }

    public function authorize(User $user): bool
    {
        return $user->can('create', Medicine::class);
    }

    public function validateRow(array $cells, User $user): array
    {
        // The organization's lock FIRST, before any other read of this transaction: the duplicate check below must see
        // everything another medicine write committed (see MedicineService). The preview and the confirm both run this
        // inside their transaction, and the lock is held until it ends.
        $this->medicines->lockCatalog($user->organization_id);

        $category = MedicineCategory::forOrganization($user->organization_id)
            ->where('status', RecordStatus::Active)
            ->where('name', Text::singleLine($cells['category_name']))
            ->first(['id']);

        $input = MedicineFieldRules::clean([
            ...$cells,
            'medicine_category_id' => $category?->id,
            'status' => $this->status($cells['status'], $user),
        ]);

        // A Pharmacist's status was fixed above, so the status rule is always on: it only ever fails for an Administrator's typo.
        $validator = Validator::make($input, MedicineFieldRules::rules($user->organization_id, true, null, $input), MedicineFieldRules::messages());

        return $validator->fails()
            ? ['values' => [], 'error' => $validator->errors()->first()]
            : ['values' => $input, 'error' => null];
    }

    public function createRecord(array $values, User $user): void
    {
        Medicine::addTo($user->organization_id, (int) $values['medicine_category_id'], [
            'name' => $values['name'],
            'generic_name' => $values['generic_name'],
            'dosage_form' => $values['dosage_form'],
            'strength' => $values['strength'],
            'unit' => $values['unit'],
            'selling_price' => $values['selling_price'],
            'reorder_level' => $values['reorder_level'],
            'description' => $values['description'],
        ], RecordStatus::from($values['status']));
    }

    public function duplicateMessage(): string
    {
        // There is no unique index, so this is only reached if the database ever gains one.
        return MedicineFieldRules::DUPLICATE_MESSAGE;
    }

    /**
     * A Pharmacist's status column is ignored: always Active. For an Administrator a blank status means Active and the
     * words may be in any case ("inactive"); anything else is passed on unchanged so the rule rejects it.
     */
    private function status(string $cell, User $user): string
    {
        if (! $user->isAdministrator() || $cell === '') {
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
