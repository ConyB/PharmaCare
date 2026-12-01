<?php

namespace App\Support;

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use Illuminate\Validation\Rule;

/**
 * The medicine field rules and messages (FRONTEND_INVENTORY.md section 10.6 and medicines.js), written once and used
 * by the Add / Edit Form Requests, by the re-check under the lock (MedicineService) and by the CSV import, so a CSV
 * row and the Add form can never disagree. Also the one place that lists the dosage forms and units.
 */
class MedicineFieldRules
{
    public const DOSAGE_FORMS = ['Tablet', 'Capsule', 'Syrup', 'Suspension', 'Injection', 'Cream', 'Ointment', 'Drops', 'Solution', 'Inhaler', 'Powder'];

    public const UNITS = ['Tablet', 'Capsule', 'Bottle', 'Vial', 'Tube', 'Sachet', 'Pack'];

    public const DUPLICATE_MESSAGE = 'A medicine with this name, strength and dosage form already exists.';

    public const CATEGORY_MESSAGE = 'Choose an active medicine category.';

    /** The largest values the columns hold: DECIMAL(15,2) has 13 whole digits, INT UNSIGNED stops at 4,294,967,295. */
    private const PRICE_PATTERN = '/^\d{1,13}(\.\d{1,2})?$/';

    private const MAX_REORDER_LEVEL = 4294967295;

    /**
     * @param  int  $organizationId  always the signed-in user's, never the request's
     * @param  bool  $setsStatus  only the Administrator sets a status; for anyone else `status` is not read at all
     * @param  Medicine|null  $editing  the medicine being edited: it is not its own duplicate, and its current category stays allowed
     * @param  array<string, mixed>  $input  the cleaned input (clean()), needed because a duplicate is name + strength + dosage form together
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $organizationId, bool $setsStatus, ?Medicine $editing = null, array $input = []): array
    {
        $rules = [
            // `bail`: do not ask the database about a name that is already invalid.
            'name' => ['bail', 'required', 'string', 'max:180', function (string $attribute, mixed $value, \Closure $fail) use ($organizationId, $editing, $input): void {
                $strength = $input['strength'] ?? null;
                $dosageForm = $input['dosage_form'] ?? null;

                // The three fields together make the duplicate; if another one is already invalid it reports its own message.
                if (! is_string($strength) || $strength === '' || mb_strlen($strength) > 80 || ! in_array($dosageForm, self::DOSAGE_FORMS, true)) {
                    return;
                }

                if (Medicine::duplicateExists($organizationId, $value, $strength, $dosageForm, $editing?->id)) {
                    $fail(self::DUPLICATE_MESSAGE);
                }
            }],
            'generic_name' => ['nullable', 'string', 'max:180'],
            'medicine_category_id' => ['bail', 'required', 'integer', function (string $attribute, mixed $value, \Closure $fail) use ($organizationId, $editing): void {
                if (! self::categoryIsUsable($organizationId, (int) $value, $editing?->medicine_category_id)) {
                    $fail(self::CATEGORY_MESSAGE);
                }
            }],
            'dosage_form' => ['required', 'string', Rule::in(self::DOSAGE_FORMS)],
            'strength' => ['required', 'string', 'max:80'],
            'unit' => ['required', 'string', Rule::in(self::UNITS)],
            // Plain digits with at most two decimals, kept as text so no float ever touches the money.
            'selling_price' => ['required', 'regex:'.self::PRICE_PATTERN],
            // `numeric`, not `integer`: "007" is a valid reorder level (as in the prototype), and with `numeric` the `max` compares the number.
            'reorder_level' => ['bail', 'required', 'regex:/^\d{1,10}$/', 'numeric', 'max:'.self::MAX_REORDER_LEVEL],
            'description' => ['nullable', 'string', 'max:500'],
        ];

        if ($setsStatus) {
            $rules['status'] = ['required', Rule::in(array_column(RecordStatus::cases(), 'value'))];
        }

        return $rules;
    }

    /**
     * A category may be chosen when it is an Active category of the organization, or when it is the medicine's
     * unchanged current category (even if it has since been deactivated).
     */
    public static function categoryIsUsable(int $organizationId, int $categoryId, ?int $currentCategoryId = null): bool
    {
        $category = MedicineCategory::forOrganization($organizationId)->whereKey($categoryId)->first(['id', 'status']);

        return $category !== null && ($category->status === RecordStatus::Active || $category->id === $currentCategoryId);
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Medicine name is required.',
            'name.string' => 'Medicine name is required.',
            'name.max' => 'Medicine name must not exceed 180 characters.',
            'generic_name.string' => 'Generic name must not exceed 180 characters.',
            'generic_name.max' => 'Generic name must not exceed 180 characters.',
            'medicine_category_id.required' => self::CATEGORY_MESSAGE,
            'medicine_category_id.integer' => self::CATEGORY_MESSAGE,
            'dosage_form.required' => 'Dosage form is required.',
            'dosage_form.string' => 'Dosage form is required.',
            'dosage_form.in' => 'Choose a valid dosage form.',
            'strength.required' => 'Strength is required.',
            'strength.string' => 'Strength is required.',
            'strength.max' => 'Strength must not exceed 80 characters.',
            'unit.required' => 'Unit is required.',
            'unit.string' => 'Unit is required.',
            'unit.in' => 'Choose a valid unit.',
            'selling_price.required' => 'Enter a valid non-negative selling price.',
            'selling_price.regex' => 'Enter a valid non-negative selling price.',
            'reorder_level.required' => 'Enter a whole non-negative reorder level.',
            'reorder_level.regex' => 'Enter a whole non-negative reorder level.',
            'reorder_level.numeric' => 'Enter a whole non-negative reorder level.',
            'reorder_level.max' => 'Enter a whole non-negative reorder level.',
            'description.string' => 'Description must not exceed 500 characters.',
            'description.max' => 'Description must not exceed 500 characters.',
            'status.required' => 'Choose a valid status.',
            'status.in' => 'Choose a valid status.',
        ];
    }

    /**
     * Cleans typed values the same way for the form and the CSV: names and strength on one line, the description
     * with single "\n" breaks (empty becomes null), dosage form and unit in their standard spelling whatever the
     * case typed. Anything that is not text is left for the rules to reject.
     *
     * mb_scrub runs first on every text value: bytes that are not valid UTF-8 (only a hand-made request can send them)
     * become "?", because MySQL would refuse them with a 500. It also means the duplicate check uses the saved name.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        $line = fn (mixed $value): mixed => is_string($value) ? Text::singleLine(mb_scrub($value, 'UTF-8')) : $value;

        $genericName = $line($input['generic_name'] ?? null);
        $description = $input['description'] ?? null;

        if (is_string($description)) {
            $description = Text::multiline(mb_scrub($description, 'UTF-8'));
            $description = $description === '' ? null : $description;
        }

        return [
            'name' => $line($input['name'] ?? null),
            'generic_name' => $genericName === '' ? null : $genericName,
            'medicine_category_id' => $line($input['medicine_category_id'] ?? null),
            'dosage_form' => self::standardSpelling(self::DOSAGE_FORMS, $line($input['dosage_form'] ?? null)),
            'strength' => $line($input['strength'] ?? null),
            'unit' => self::standardSpelling(self::UNITS, $line($input['unit'] ?? null)),
            'selling_price' => $line($input['selling_price'] ?? null),
            'reorder_level' => $line($input['reorder_level'] ?? null),
            'description' => $description,
            'status' => $input['status'] ?? null,
        ];
    }

    /**
     * "syrup" becomes "Syrup"; a value that is not in the list is returned unchanged for the rule to reject.
     *
     * @param  list<string>  $list
     */
    private static function standardSpelling(array $list, mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        foreach ($list as $standard) {
            if (mb_strtolower($value) === mb_strtolower($standard)) {
                return $standard;
            }
        }

        return $value;
    }
}
