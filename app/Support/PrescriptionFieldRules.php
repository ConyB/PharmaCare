<?php

namespace App\Support;

use App\Enums\RecordStatus;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Prescription;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * THE ONE PLACE of the prescription field rules and messages (FRONTEND_INVENTORY.md section 10.14, prescriptions.js,
 * plan D23), used by the Add / Edit Form Requests and by PrescriptionService, and of the fingerprint that the Edit and
 * Dispense forms carry (fingerprint()).
 *
 * Nothing in a request can cause a server error: every value is checked for its shape before it is used, the items may
 * be any nested array, and bytes that are not valid UTF-8 are replaced (mb_scrub) before the Text cleaners run, because
 * MySQL would refuse them. An empty optional field is saved as NULL.
 *
 * A prescription has at most MAX_ITEMS rows of 5 fields, well below PHP's max_input_vars; the form's LAST field is
 * `form_complete`, and a request without it was cut off and is refused, never saved with rows missing.
 */
class PrescriptionFieldRules
{
    public const MAX_ITEMS = 50;

    public const MAX_QUANTITY = 10000;

    public const EARLIEST_DATE = '2000-01-01';

    public const CUSTOMER_MESSAGE = 'Choose a valid customer.';

    public const MEDICINE_MESSAGE = 'Choose a valid medicine.';

    public const DUPLICATE_MESSAGE = 'A medicine can appear only once in a prescription.';

    public const QUANTITY_MESSAGE = 'Enter a whole quantity of at least 1.';

    public const QUANTITY_TOO_LARGE_MESSAGE = 'Quantity is too large. A prescription item can have at most 10,000 units.';

    public const DOSAGE_MESSAGE = 'Dosage instructions must not exceed 255 characters.';

    public const DURATION_MESSAGE = 'Duration must not exceed 100 characters.';

    public const ITEM_NOTES_MESSAGE = 'Notes must not exceed 1000 characters.';

    public const NO_ITEMS_MESSAGE = 'Add at least one prescription item.';

    public const ITEMS_MESSAGE = 'Correct the highlighted medicine items.';

    public const TOO_MANY_MESSAGE = 'A prescription can have at most 50 items.';

    public const CUT_OFF_MESSAGE = 'The form was too large to be read completely. Nothing was saved. Remove some items and try again.';

    public const TOKEN_MESSAGE = 'This form is no longer valid. Reload the page and try again.';

    /*
     * Dispensing (the frozen sales.js preparePrescriptionDispensing() and finish() texts). The dispensing page checks them
     * in this order on plain reads; SaleCheckoutService::dispense() checks them again on the rows it has locked.
     */
    public const NOT_DISPENSABLE_MESSAGE = 'This prescription is not available for dispensing at this branch.';

    public const ALREADY_DISPENSED_MESSAGE = 'This prescription already has a completed dispensing sale.';

    public const NOTHING_TO_DISPENSE_MESSAGE = 'This prescription has no medicine items to dispense.';

    public const DISPENSE_CUSTOMER_MESSAGE = 'The prescribed customer is no longer active for a new sale.';

    public const DISPENSE_MEDICINE_MESSAGE = 'One or more prescribed medicines are inactive and cannot be dispensed.';

    public const CONTEXT_CHANGED_MESSAGE = 'The prescription dispensing context changed. Return to the prescription and start dispensing again.';

    /** The dispensing page when a prescribed quantity is above the branch's saleable units (Complete Sale is disabled). */
    public const DISPENSE_SHORT_MESSAGE = 'Some prescribed quantities are not available in this branch. Receive stock or edit the prescription before dispensing.';

    /** The longest typed values (the column sizes). */
    private const ITEM_LIMITS = ['dosage_instructions' => 255, 'duration' => 100, 'notes' => 1000];

    /**
     * Cleans typed values the same way every time. The rows become a plain list (any keys the browser sent are dropped),
     * a row that is not an array becomes null, and anything that is not text is left for the rules to reject.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        $line = fn (mixed $value): mixed => is_string($value) ? Text::singleLine(mb_scrub($value, 'UTF-8')) : $value;
        $optional = fn (mixed $value): mixed => ($value = $line($value)) === '' ? null : $value;

        $notes = $input['notes'] ?? null;

        if (is_string($notes)) {
            $notes = Text::multiline(mb_scrub($notes, 'UTF-8'));
            $notes = $notes === '' ? null : $notes;
        }

        $items = $input['items'] ?? null;

        if (is_array($items)) {
            // One more than the limit is enough to know there are too many; the rest is never looked at.
            $items = array_map(
                fn (mixed $row): ?array => is_array($row) ? [
                    'medicine_id' => $line($row['medicine_id'] ?? null),
                    'quantity' => $line($row['quantity'] ?? null),
                    'dosage_instructions' => $optional($row['dosage_instructions'] ?? null),
                    'duration' => $optional($row['duration'] ?? null),
                    'notes' => $optional($row['notes'] ?? null),
                ] : null,
                array_slice(array_values($items), 0, self::MAX_ITEMS + 1),
            );
        }

        return [
            'customer_id' => $optional($input['customer_id'] ?? null),
            'prescriber_name' => $line($input['prescriber_name'] ?? null),
            'prescription_date' => $line($input['prescription_date'] ?? null),
            'notes' => $notes,
            'items' => $items,
            'form_complete' => $input['form_complete'] ?? null,
        ];
    }

    /**
     * The header rules. The rows are checked by validateItems(), because they need one query for all medicines.
     *
     * @param  Prescription|null  $editing  the prescription being edited: its current customer stays allowed
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $organizationId, ?Prescription $editing = null): array
    {
        return [
            'customer_id' => ['bail', 'nullable', 'regex:/^[0-9]{1,18}$/', function (string $attribute, mixed $value, \Closure $fail) use ($organizationId, $editing): void {
                if (! self::customerIsUsable($organizationId, (int) $value, $editing?->customer_id)) {
                    $fail(self::CUSTOMER_MESSAGE);
                }
            }],
            'prescriber_name' => ['required', 'string', 'max:150'],
            'prescription_date' => ['bail', 'required', 'string', 'date_format:Y-m-d', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value < self::EARLIEST_DATE) {
                    $fail('Prescription date cannot be before 1 January 2000.');
                } elseif ($value > Carbon::today()->toDateString()) {
                    $fail('Prescription date cannot be in the future.');
                }
            }],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'customer_id.regex' => self::CUSTOMER_MESSAGE,
            'prescriber_name.required' => 'Prescriber name is required.',
            'prescriber_name.string' => 'Prescriber name is required.',
            'prescriber_name.max' => 'Prescriber name must not exceed 150 characters.',
            'prescription_date.required' => 'Prescription date is required.',
            'prescription_date.string' => 'Enter a valid prescription date.',
            'prescription_date.date_format' => 'Enter a valid prescription date.',
            'notes.string' => 'Notes must not exceed 1000 characters.',
            'notes.max' => 'Notes must not exceed 1000 characters.',
        ];
    }

    /**
     * A customer may be linked when it is an Active customer of the organization, or when it is the prescription's
     * unchanged current customer (even if it has since been deactivated: "Inactive — current link").
     */
    public static function customerIsUsable(int $organizationId, int $customerId, ?int $currentCustomerId = null): bool
    {
        $customer = Customer::forOrganization($organizationId)->whereKey($customerId)->first(['id', 'status']);

        return $customer !== null && ($customer->status === RecordStatus::Active || $customer->id === $currentCustomerId);
    }

    /**
     * Checks the item rows: ONE line under the items ("Correct the highlighted medicine items.", or the one problem that
     * concerns the whole list), plus each bad cell (`items.N.field`) with its own message under the Medicine and Quantity
     * fields, as in the frozen screen, and a red border on the others.
     *
     * @param  array<string, mixed>  $input  the cleaned input
     * @param  list<int>  $currentMedicineIds  the medicines already on the prescription being edited (they stay allowed)
     */
    public static function validateItems(Validator $validator, int $organizationId, array $input, array $currentMedicineIds = []): void
    {
        if (($input['form_complete'] ?? null) !== '1') {
            $validator->errors()->add('items', self::CUT_OFF_MESSAGE);

            return;
        }

        $items = $input['items'] ?? null;

        if (! is_array($items) || $items === []) {
            $validator->errors()->add('items', self::NO_ITEMS_MESSAGE);

            return;
        }

        if (count($items) > self::MAX_ITEMS) {
            $validator->errors()->add('items', self::TOO_MANY_MESSAGE);

            return;
        }

        $cells = [];
        $seen = [];
        $wanted = [];

        foreach ($items as $index => $row) {
            if (! is_array($row)) {
                $cells[$index.'.medicine_id'] = self::MEDICINE_MESSAGE;

                continue;
            }

            if (! self::isDigits($row['medicine_id'], 18)) {
                $cells[$index.'.medicine_id'] = self::MEDICINE_MESSAGE;
            } elseif (isset($seen[(int) $row['medicine_id']])) {
                $cells[$index.'.medicine_id'] = self::DUPLICATE_MESSAGE;
            } else {
                $seen[(int) $row['medicine_id']] = true;
                $wanted[$index] = (int) $row['medicine_id'];
            }

            $quantityProblem = self::quantityProblem($row['quantity']);

            if ($quantityProblem !== null) {
                $cells[$index.'.quantity'] = $quantityProblem;
            }

            foreach (self::ITEM_LIMITS as $field => $limit) {
                if ($row[$field] !== null && (! is_string($row[$field]) || mb_strlen($row[$field]) > $limit)) {
                    $cells[$index.'.'.$field] = match ($field) {
                        'dosage_instructions' => self::DOSAGE_MESSAGE,
                        'duration' => self::DURATION_MESSAGE,
                        'notes' => self::ITEM_NOTES_MESSAGE,
                    };
                }
            }
        }

        // One query for every medicine: it must be an Active medicine of this organization, or already be on this
        // prescription (an Edit keeps a medicine that was deactivated since; a new inactive one is refused).
        $usable = self::usableMedicineIds($organizationId, array_values($wanted), $currentMedicineIds);

        foreach ($wanted as $index => $medicineId) {
            if (! in_array($medicineId, $usable, true)) {
                $cells[$index.'.medicine_id'] = self::MEDICINE_MESSAGE;
            }
        }

        if ($cells !== []) {
            $validator->errors()->add('items', self::ITEMS_MESSAGE);

            foreach ($cells as $cell => $message) {
                $validator->errors()->add('items.'.$cell, $message);
            }
        }
    }

    /**
     * The ids among $medicineIds that may be prescribed: Active medicines of the organization, plus the current ones.
     *
     * @param  list<int>  $medicineIds
     * @param  list<int>  $currentMedicineIds
     * @return list<int>
     */
    public static function usableMedicineIds(int $organizationId, array $medicineIds, array $currentMedicineIds = []): array
    {
        return Medicine::forOrganization($organizationId)->whereIn('id', $medicineIds)->get(['id', 'status'])
            ->filter(fn (Medicine $medicine): bool => $medicine->status === RecordStatus::Active || in_array($medicine->id, $currentMedicineIds, true))
            ->pluck('id')->map(fn ($id): int => (int) $id)->values()->all();
    }

    /** The message of a quantity that is not a whole number from 1 to MAX_QUANTITY, or null. */
    private static function quantityProblem(mixed $quantity): ?string
    {
        if (! self::isDigits($quantity, 10) || (int) $quantity < 1) {
            return self::QUANTITY_MESSAGE;
        }

        return (int) $quantity > self::MAX_QUANTITY ? self::QUANTITY_TOO_LARGE_MESSAGE : null;
    }

    private static function isDigits(mixed $value, int $max): bool
    {
        return is_string($value) && preg_match('/^[0-9]{1,'.$max.'}$/', $value) === 1;
    }

    /**
     * Validated rows as exact values.
     *
     * @param  array<int, array<string, mixed>>  $items  rows that passed validateItems()
     * @return list<array{medicine_id: int, quantity: int, dosage_instructions: ?string, duration: ?string, notes: ?string}>
     */
    public static function lines(array $items): array
    {
        return array_map(fn (array $row): array => [
            'medicine_id' => (int) $row['medicine_id'],
            'quantity' => (int) $row['quantity'],
            'dosage_instructions' => $row['dosage_instructions'],
            'duration' => $row['duration'],
            'notes' => $row['notes'],
        ], array_values($items));
    }

    /**
     * What an Edit or Dispense form was opened with: the linked customer and every item's id, medicine and quantity, in
     * id order. An edit replaces every item (new ids), so ANY edit since the form was opened changes it; a dispensing
     * sale is made only of the items the user saw on the dispensing page.
     *
     * @param  iterable<array{id: int, medicine_id: int, quantity: int}|object>  $items
     */
    public static function fingerprint(?int $customerId, iterable $items): string
    {
        $rows = [];

        foreach ($items as $item) {
            $item = (array) (is_object($item) && method_exists($item, 'getAttributes') ? $item->getAttributes() : $item);
            $rows[(int) $item['id']] = ((int) $item['id']).':'.((int) $item['medicine_id']).':'.((int) $item['quantity']).';';
        }

        ksort($rows);

        return hash('sha256', 'customer:'.($customerId ?? 'none').'|'.implode('', $rows));
    }

    /** True when the posted value has the shape of a fingerprint. */
    public static function isFingerprint(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{64}$/', $value) === 1;
    }
}
