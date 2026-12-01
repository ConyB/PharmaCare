<?php

namespace App\Support;

use App\Enums\RecordStatus;
use App\Exceptions\PurchaseRuleViolation;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

/**
 * The purchase field rules and messages (FRONTEND_INVENTORY.md section 10.12 and purchases.js), written once and used by
 * the Add / Edit Form Requests and by PurchaseService, which asks calculate() for the money again under its locks.
 *
 * Nothing in a request can cause a server error: every value is checked for its shape (text, digits, decimals) before it
 * is used, items may be any nested array, and money is exact integer cents (App\Support\Money), never a float.
 *
 * PHP silently drops request fields beyond max_input_vars (1000 by default). A purchase has at most MAX_ITEMS rows (3
 * fields each), far below that, and the form's LAST field is `form_complete`: when it is missing the request was cut off
 * and is refused, never saved with rows missing.
 */
class PurchaseFieldRules
{
    public const MAX_ITEMS = 100;

    /** INT UNSIGNED, the column of quantity_ordered. */
    public const MAX_QUANTITY = 4294967295;

    public const EARLIEST_DATE = '2000-01-01';

    public const SUPPLIER_MESSAGE = 'Choose a valid supplier.';

    public const ITEMS_MESSAGE = 'Add valid, unique medicine items with whole quantities and non-negative costs.';

    public const TOO_MANY_MESSAGE = 'A purchase can have at most 100 items.';

    public const QUANTITY_TOO_LARGE_MESSAGE = 'Quantity is too large.';

    public const TOTAL_TOO_LARGE_MESSAGE = 'A line total or the purchase total is too large.';

    public const CUT_OFF_MESSAGE = 'The form was too large to be read completely. Nothing was saved. Remove some items and try again.';

    public const TOKEN_MESSAGE = 'This form is no longer valid. Reload the page and try again.';

    /**
     * Cleans typed values the same way every time. The rows become a plain list (any keys the browser sent are dropped),
     * a row that is not an array becomes null, and anything that is not text is left for the rules to reject.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        // mb_scrub first: bytes that are not valid UTF-8 are replaced, because MySQL would refuse them (a 500), as in Customers and Users.
        $line = fn (mixed $value): mixed => is_string($value) ? Text::singleLine(mb_scrub($value, 'UTF-8')) : $value;

        $invoice = $line($input['supplier_invoice_number'] ?? null);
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
                    'unit_cost' => $line($row['unit_cost'] ?? null),
                ] : null,
                array_slice(array_values($items), 0, self::MAX_ITEMS + 1),
            );
        }

        return [
            'supplier_id' => $line($input['supplier_id'] ?? null),
            'purchase_date' => $line($input['purchase_date'] ?? null),
            'supplier_invoice_number' => $invoice === '' ? null : $invoice,
            'notes' => $notes,
            'items' => $items,
            'form_complete' => $input['form_complete'] ?? null,
        ];
    }

    /**
     * The header rules. The rows are checked by validateItems() because they need one query for all medicines.
     *
     * @param  Purchase|null  $editing  the Draft being edited: its current supplier stays allowed
     * @return array<string, array<int, mixed>>
     */
    public static function rules(int $organizationId, ?Purchase $editing = null): array
    {
        return [
            'supplier_id' => ['bail', 'required', 'regex:/^[0-9]{1,18}$/', function (string $attribute, mixed $value, \Closure $fail) use ($organizationId, $editing): void {
                if (! self::supplierIsUsable($organizationId, (int) $value, $editing?->supplier_id)) {
                    $fail(self::SUPPLIER_MESSAGE);
                }
            }],
            'purchase_date' => ['bail', 'required', 'string', 'date_format:Y-m-d', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value < self::EARLIEST_DATE) {
                    $fail('Purchase date cannot be before 1 January 2000.');
                } elseif ($value > Carbon::today()->toDateString()) {
                    $fail('Purchase date cannot be in the future.');
                }
            }],
            'supplier_invoice_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'supplier_id.required' => self::SUPPLIER_MESSAGE,
            'supplier_id.regex' => self::SUPPLIER_MESSAGE,
            'purchase_date.required' => 'Purchase date is required.',
            'purchase_date.string' => 'Enter a valid purchase date.',
            'purchase_date.date_format' => 'Enter a valid purchase date.',
            'supplier_invoice_number.string' => 'Invoice number must not exceed 100 characters.',
            'supplier_invoice_number.max' => 'Invoice number must not exceed 100 characters.',
            'notes.string' => 'Notes must not exceed 1000 characters.',
            'notes.max' => 'Notes must not exceed 1000 characters.',
        ];
    }

    /**
     * A supplier may be chosen when it is an Active supplier of the organization, or when it is the Draft's unchanged
     * current supplier (even if it has since been deactivated).
     */
    public static function supplierIsUsable(int $organizationId, int $supplierId, ?int $currentSupplierId = null): bool
    {
        $supplier = Supplier::forOrganization($organizationId)->whereKey($supplierId)->first(['id', 'status']);

        return $supplier !== null && ($supplier->status === RecordStatus::Active || $supplier->id === $currentSupplierId);
    }

    /**
     * Checks the item rows and adds ONE message line under the item table (`items`), as the frozen screen does, plus a
     * mark on each bad row (`items.N.field`, shown as a red border only). The first problem decides the message; the
     * frozen combined message is used unless the problem is one the frozen screen could not have (too many rows, a
     * quantity or a total too large, a cut-off form).
     *
     * @param  array<string, mixed>  $input  the cleaned input
     * @param  list<int>  $currentMedicineIds  the medicines already on the Draft being edited (they stay allowed)
     */
    public static function validateItems(Validator $validator, int $organizationId, array $input, array $currentMedicineIds = []): void
    {
        $fail = function (string $message, array $marks = []) use ($validator): void {
            $validator->errors()->add('items', $message);

            foreach ($marks as $mark) {
                $validator->errors()->add('items.'.$mark, $message);
            }
        };

        if (($input['form_complete'] ?? null) !== '1') {
            $fail(self::CUT_OFF_MESSAGE);

            return;
        }

        $items = $input['items'] ?? null;

        if (! is_array($items) || $items === []) {
            $fail(self::ITEMS_MESSAGE);

            return;
        }

        if (count($items) > self::MAX_ITEMS) {
            $fail(self::TOO_MANY_MESSAGE);

            return;
        }

        $message = null;
        $marks = [];
        $seen = [];
        $parsed = [];

        foreach ($items as $index => $row) {
            $problem = self::rowProblem($row);

            if ($problem !== null) {
                $message ??= $problem['message'];
                $marks[] = $index.'.'.$problem['field'];

                continue;
            }

            $medicineId = (int) $row['medicine_id'];

            if (isset($seen[$medicineId])) {
                $message ??= self::ITEMS_MESSAGE;
                $marks[] = $seen[$medicineId].'.medicine_id';
                $marks[] = $index.'.medicine_id';

                continue;
            }

            $seen[$medicineId] = $index;
            $parsed[$index] = $medicineId;
        }

        // One query for every medicine of the purchase: it must be an Active medicine of this organization, or already be on this Draft.
        $usable = Medicine::forOrganization($organizationId)->whereIn('id', array_values($parsed))->get(['id', 'status'])
            ->filter(fn (Medicine $medicine): bool => $medicine->status === RecordStatus::Active || in_array($medicine->id, $currentMedicineIds, true))
            ->pluck('id')->all();

        foreach ($parsed as $index => $medicineId) {
            if (! in_array($medicineId, $usable, true)) {
                $message ??= self::ITEMS_MESSAGE;
                $marks[] = $index.'.medicine_id';
            }
        }

        if ($message === null) {
            try {
                self::calculate(self::lines($items));
            } catch (PurchaseRuleViolation $violation) {
                $message = $violation->getMessage();
            }
        }

        if ($message !== null) {
            $fail($message, $marks);
        }
    }

    /**
     * The first problem of one row, or null. A row is a medicine id, a whole quantity from 1 and a unit cost.
     *
     * @return array{field: string, message: string}|null
     */
    private static function rowProblem(mixed $row): ?array
    {
        $isDigits = fn (mixed $value, int $max): bool => is_string($value) && preg_match('/^[0-9]{1,'.$max.'}$/', $value) === 1;

        if (! is_array($row) || ! $isDigits($row['medicine_id'] ?? null, 18)) {
            return ['field' => 'medicine_id', 'message' => self::ITEMS_MESSAGE];
        }

        if (! $isDigits($row['quantity'] ?? null, 10) || (int) $row['quantity'] < 1) {
            return ['field' => 'quantity', 'message' => self::ITEMS_MESSAGE];
        }

        if ((int) $row['quantity'] > self::MAX_QUANTITY) {
            return ['field' => 'quantity', 'message' => self::QUANTITY_TOO_LARGE_MESSAGE];
        }

        $cost = $row['unit_cost'] ?? null;

        if (! is_string($cost) || preg_match('/^[0-9]{1,13}(\.[0-9]{1,2})?$/', $cost) !== 1) {
            return ['field' => 'unit_cost', 'message' => self::ITEMS_MESSAGE];
        }

        return null;
    }

    /**
     * Validated rows as exact values: the medicine id and quantity as integers and the unit cost as "25000.50".
     *
     * @param  array<int, array<string, mixed>>  $items  rows that passed validateItems()
     * @return list<array{medicine_id: int, quantity: int, unit_cost: string}>
     */
    public static function lines(array $items): array
    {
        return array_map(fn (array $row): array => [
            'medicine_id' => (int) $row['medicine_id'],
            'quantity' => (int) $row['quantity'],
            'unit_cost' => Money::fromCents(Money::toCents($row['unit_cost'])),
        ], array_values($items));
    }

    /**
     * The line totals and the purchase total, in exact integer cents (no float). The multiplication is checked BEFORE it
     * is made, so nothing overflows: a line total or a total that would not fit DECIMAL(15,2) is refused with a message.
     *
     * @param  list<array{medicine_id: int, quantity: int, unit_cost: string}>  $lines
     * @return array{lines: list<array{medicine_id: int, quantity: int, unit_cost: string, line_total: string}>, total: string}
     *
     * @throws PurchaseRuleViolation
     */
    public static function calculate(array $lines): array
    {
        $total = 0;
        $result = [];

        foreach ($lines as $line) {
            $unit = Money::toCents($line['unit_cost']);

            if ($unit > 0 && $line['quantity'] > intdiv(Money::MAX_CENTS, $unit)) {
                throw new PurchaseRuleViolation(self::TOTAL_TOO_LARGE_MESSAGE, 'items');
            }

            $lineCents = $line['quantity'] * $unit;
            $total += $lineCents;

            // At most 100 lines of at most MAX_CENTS each cannot overflow a 64-bit integer, so this check is safe.
            if ($total > Money::MAX_CENTS) {
                throw new PurchaseRuleViolation(self::TOTAL_TOO_LARGE_MESSAGE, 'items');
            }

            $result[] = [...$line, 'line_total' => Money::fromCents($lineCents)];
        }

        return ['lines' => $result, 'total' => Money::fromCents($total)];
    }
}
