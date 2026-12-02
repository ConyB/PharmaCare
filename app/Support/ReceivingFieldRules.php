<?php

namespace App\Support;

use App\Models\MedicineBatch;
use App\Models\PurchaseItem;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The Receive Stock field rules and messages (FRONTEND_INVENTORY.md section 10.13, purchases.js and plan D17), written
 * once. ReceivePurchaseRequest uses check() to show the errors, and PurchaseService::receive() calls it AGAIN on the
 * purchase items it has just locked, so the rows it saves are always rows that passed these rules.
 *
 * The form posts, per purchase item (keyed by the item id), a list of batch rows:
 *   items[<item id>][batches][<n>][batch_number | quantity_received | manufacture_date | expiry_date]
 * The item ids are never trusted: they are only compared with the Draft's current items. Anything else (an item removed
 * or replaced by an edit since the page was opened, a forged id) makes the whole form stale.
 *
 * Nothing in a request can cause a server error: every value is checked for its shape before it is used, and money is
 * never typed here (the cost is the purchase line's snapshot).
 *
 * PHP silently drops request fields beyond max_input_vars (1000 by default). The form has 4 fixed fields (_token,
 * _page_form, form_token, form_complete) and 4 per batch row, so at most MAX_BATCHES rows: 4 + 200 x 4 = 804 fields.
 * The form's LAST field is `form_complete`: when it is missing the request was cut off and nothing is saved.
 */
class ReceivingFieldRules
{
    public const MAX_BATCHES_PER_ITEM = 20;

    public const MAX_BATCHES = 200;

    /** INT UNSIGNED, the column of the batch quantities. */
    public const MAX_QUANTITY = 4294967295;

    public const MAX_BATCH_NUMBER_LENGTH = 100;

    public const EARLIEST_MANUFACTURE_DATE = '2000-01-01';

    public const LATEST_EXPIRY_DATE = '2099-12-31';

    public const ADD_BATCH_MESSAGE = 'Add at least one batch.';

    public const NUMBER_MESSAGE = 'Every batch needs a number.';

    public const NUMBER_LENGTH_MESSAGE = 'Batch number must not exceed 100 characters.';

    public const QUANTITY_MESSAGE = 'Batch quantity must be a whole number greater than zero.';

    public const EXPIRY_MESSAGE = 'Every batch needs a future expiry date.';

    public const EXPIRY_TOO_LATE_MESSAGE = 'Expiry date cannot be after 31 December 2099.';

    public const MANUFACTURE_INVALID_MESSAGE = 'Enter a valid manufacture date.';

    public const MANUFACTURE_FUTURE_MESSAGE = 'Manufacture date cannot be in the future.';

    public const MANUFACTURE_TOO_EARLY_MESSAGE = 'Manufacture date cannot be before 1 January 2000.';

    public const DUPLICATE_MESSAGE = 'Batch numbers must be unique.';

    public const TOO_MANY_FOR_ITEM_MESSAGE = 'An item can have at most 20 batches.';

    public const TOO_MANY_MESSAGE = 'A receive can have at most 200 batches.';

    public const CUT_OFF_MESSAGE = 'The form was too large to be read completely. Nothing was saved. Remove some batch rows and try again.';

    public const STALE_MESSAGE = 'This purchase was changed after you opened this page. Check the items and receive again.';

    /** "Batch quantities must total exactly N." (N is the ordered quantity) */
    public static function totalMessage(int $ordered): string
    {
        return 'Batch quantities must total exactly '.$ordered.'.';
    }

    /**
     * Cleans typed values the same way every time (safe to run twice). Invalid UTF-8 is replaced first (MySQL would refuse
     * it), the batch number becomes one trimmed line, the other values are trimmed. The item keys are kept (they are
     * compared, never used); each item's rows become a plain list; anything that is not an array becomes null. One more
     * item or row than any limit is kept, which is enough to know there are too many; the rest is never looked at.
     *
     * @param  array<string, mixed>  $input
     * @return array{items: mixed, form_token: mixed, form_complete: mixed}
     */
    public static function clean(array $input): array
    {
        $text = fn (mixed $value): mixed => is_string($value) ? Text::trim(mb_scrub($value, 'UTF-8')) : $value;
        $items = $input['items'] ?? null;

        if (is_array($items)) {
            $items = array_map(function (mixed $item) use ($text): ?array {
                $rows = is_array($item) ? ($item['batches'] ?? null) : null;

                if (! is_array($rows)) {
                    return is_array($item) ? ['batches' => null] : null;
                }

                return ['batches' => array_map(fn (mixed $row): ?array => is_array($row) ? [
                    'batch_number' => is_string($row['batch_number'] ?? null) ? Text::singleLine(mb_scrub($row['batch_number'], 'UTF-8')) : ($row['batch_number'] ?? null),
                    'quantity_received' => $text($row['quantity_received'] ?? null),
                    'manufacture_date' => $text($row['manufacture_date'] ?? null),
                    'expiry_date' => $text($row['expiry_date'] ?? null),
                ] : null, array_slice(array_values($rows), 0, self::MAX_BATCHES_PER_ITEM + 1))];
            }, array_slice($items, 0, PurchaseFieldRules::MAX_ITEMS + 1, true));
        }

        return [
            'items' => $items,
            'form_token' => $input['form_token'] ?? null,
            'form_complete' => $input['form_complete'] ?? null,
        ];
    }

    /**
     * Checks the cleaned input against the purchase's CURRENT items. Errors are keyed like the frozen screen shows them:
     *   stale                          the posted items are not exactly the Draft's items (nothing else is checked)
     *   receive                        the first message overall (the line under the item cards)
     *   items.<id>                     the first message of that item (the line under its card)
     *   items.<id>.batches.<n>.<field> a red border on the bad cell (same message, not shown as text)
     * The rows come back as exact values only when there is no error.
     *
     * @param  array<string, mixed>  $input  the cleaned input
     * @param  Collection<int, PurchaseItem>  $items  the purchase's items, in id order
     * @return array{errors: array<string, string>, rows: array<int, list<array{batch_number: string, quantity: int, manufacture_date: ?string, expiry_date: string}>>}
     */
    public static function check(array $input, Collection $items, CarbonInterface $today): array
    {
        if (($input['form_complete'] ?? null) !== '1') {
            return ['errors' => ['receive' => self::CUT_OFF_MESSAGE], 'rows' => []];
        }

        $posted = $input['items'] ?? null;
        $postedKeys = is_array($posted) ? array_map('strval', array_keys($posted)) : [];
        $currentKeys = $items->map(fn (PurchaseItem $item): string => (string) $item->id)->all();
        sort($postedKeys);
        sort($currentKeys);

        if ($items->isEmpty() || $postedKeys !== $currentKeys) {
            return ['errors' => ['stale' => self::STALE_MESSAGE], 'rows' => []];
        }

        $rowCount = array_sum(array_map(fn (mixed $item): int => is_array($item) && is_array($item['batches']) ? count($item['batches']) : 0, $posted));

        if ($rowCount > self::MAX_BATCHES) {
            return ['errors' => ['receive' => self::TOO_MANY_MESSAGE], 'rows' => []];
        }

        $errors = [];
        $rows = [];

        foreach ($items as $item) {
            $key = 'items.'.$item->id;
            $batches = $posted[$item->id]['batches'] ?? null;
            ['messages' => $messages, 'marks' => $marks, 'rows' => $parsed] = self::checkItem($batches, $item->quantity_ordered, $today);

            if ($messages === []) {
                $rows[$item->id] = $parsed;

                continue;
            }

            $errors['receive'] ??= $messages[0];
            $errors[$key] = $messages[0];

            foreach ($marks as $mark => $message) {
                $errors[$key.'.batches.'.$mark] = $message;
            }
        }

        return $errors === [] ? ['errors' => [], 'rows' => $rows] : ['errors' => $errors, 'rows' => []];
    }

    /**
     * One item, in the frozen screen's order: no rows, then the total, then each row (number, quantity, expiry,
     * manufacture date, duplicate). The frozen screen shows only the first message of an item. Dates are compared as
     * YYYY-MM-DD text, which orders exactly like the dates themselves.
     *
     * @return array{messages: list<string>, marks: array<string, string>, rows: list<array{batch_number: string, quantity: int, manufacture_date: ?string, expiry_date: string}>}
     */
    private static function checkItem(mixed $batches, int $ordered, CarbonInterface $today): array
    {
        if (! is_array($batches) || $batches === []) {
            return ['messages' => [self::ADD_BATCH_MESSAGE], 'marks' => [], 'rows' => []];
        }

        if (count($batches) > self::MAX_BATCHES_PER_ITEM) {
            return ['messages' => [self::TOO_MANY_FOR_ITEM_MESSAGE], 'marks' => [], 'rows' => []];
        }

        $messages = [];
        $marks = [];
        $rows = [];
        $seen = [];

        $quantities = array_map(fn (mixed $row): ?int => is_array($row) ? self::quantity($row['quantity_received']) : null, $batches);

        // As in the frozen screen, one unreadable quantity makes the total wrong too.
        if (in_array(null, $quantities, true) || array_sum($quantities) !== $ordered) {
            $messages[] = self::totalMessage($ordered);
        }

        foreach ($batches as $n => $row) {
            $fail = function (string $field, string $message) use (&$messages, &$marks, $n): void {
                $messages[] = $message;
                $marks[$n.'.'.$field] = $message;
            };

            if (! is_array($row)) {
                $fail('batch_number', self::NUMBER_MESSAGE);

                continue;
            }

            $number = $row['batch_number'];
            $expiry = $row['expiry_date'];
            $manufacture = $row['manufacture_date'] === '' ? null : $row['manufacture_date'];
            $fieldErrors = self::batchFieldErrors($number, $manufacture, $expiry, $today);

            // The frozen order of the messages: number, quantity, expiry, manufacture date, duplicate.
            if (isset($fieldErrors['batch_number'])) {
                $fail('batch_number', $fieldErrors['batch_number']);
            }

            if ($quantities[$n] === null) {
                $fail('quantity_received', self::QUANTITY_MESSAGE);
            }

            foreach (['expiry_date', 'manufacture_date'] as $field) {
                if (isset($fieldErrors[$field])) {
                    $fail($field, $fieldErrors[$field]);
                }
            }

            // Case is ignored, as the database collation ignores it: "ab12" and "AB12" are the same lot.
            if (is_string($number) && $number !== '') {
                $folded = mb_strtolower($number);

                if (isset($seen[$folded])) {
                    $fail('batch_number', self::DUPLICATE_MESSAGE);
                }

                $seen[$folded] = true;
            }

            if ($messages === []) {
                $rows[] = ['batch_number' => $number, 'quantity' => $quantities[$n], 'manufacture_date' => $manufacture, 'expiry_date' => $expiry];
            }
        }

        return ['messages' => $messages, 'marks' => $marks, 'rows' => $messages === [] ? $rows : []];
    }

    /**
     * The rules of ONE batch's number and dates (receiving, and Record Opening Stock in L11B): the first problem of each
     * field, keyed by field, or [] when all three are good. The manufacture date is optional (null). Dates are compared
     * as YYYY-MM-DD text, which orders exactly like the dates themselves.
     *
     * @return array{batch_number?: string, expiry_date?: string, manufacture_date?: string}
     */
    public static function batchFieldErrors(mixed $number, mixed $manufacture, mixed $expiry, CarbonInterface $today): array
    {
        $errors = [];
        $todayText = $today->toDateString();

        if (! is_string($number) || $number === '') {
            $errors['batch_number'] = self::NUMBER_MESSAGE;
        } elseif (mb_strlen($number) > self::MAX_BATCH_NUMBER_LENGTH) {
            $errors['batch_number'] = self::NUMBER_LENGTH_MESSAGE;
        }

        if (! self::isDate($expiry) || $expiry <= $todayText) {
            $errors['expiry_date'] = self::EXPIRY_MESSAGE;
        } elseif ($expiry > self::LATEST_EXPIRY_DATE) {
            $errors['expiry_date'] = self::EXPIRY_TOO_LATE_MESSAGE;
        }

        // The frozen "Manufacture date cannot be after expiry." needs no check of its own: a manufacture date is never
        // after today and an expiry date is always after today (plan D17, decision 3).
        if ($manufacture === null) {
            return $errors;
        }

        if (! self::isDate($manufacture)) {
            $errors['manufacture_date'] = self::MANUFACTURE_INVALID_MESSAGE;
        } elseif ($manufacture < self::EARLIEST_MANUFACTURE_DATE) {
            $errors['manufacture_date'] = self::MANUFACTURE_TOO_EARLY_MESSAGE;
        } elseif ($manufacture > $todayText) {
            $errors['manufacture_date'] = self::MANUFACTURE_FUTURE_MESSAGE;
        }

        return $errors;
    }

    /**
     * The lot rule (plan D17, decision 1): the expiry date of an earlier batch of this medicine with this number and a
     * DIFFERENT expiry, anywhere in the organization (every branch, depleted batches included), or null. The database
     * collation decides what "the same number" means (case and accents ignored). A plain read: the caller must already
     * hold the medicine row FOR UPDATE, so a receive or an Opening Stock of the same medicine cannot pass it at once.
     */
    public static function otherLotExpiry(int $organizationId, int $medicineId, string $batchNumber, string $expiryDate): ?string
    {
        $other = MedicineBatch::forOrganization($organizationId)
            ->where('medicine_id', $medicineId)
            ->where('batch_number', $batchNumber)
            ->where('expiry_date', '<>', $expiryDate)
            ->orderBy('id')
            ->value('expiry_date');

        return $other === null ? null : (string) $other;
    }

    /** A whole number from 1 to MAX_QUANTITY written with digits only (no sign, decimals or exponent), else null. */
    public static function quantity(mixed $value): ?int
    {
        if (! is_string($value) || preg_match('/^[0-9]{1,10}$/', $value) !== 1) {
            return null;
        }

        $quantity = (int) $value;

        return $quantity >= 1 && $quantity <= self::MAX_QUANTITY ? $quantity : null;
    }

    /** A real calendar date written as YYYY-MM-DD. */
    private static function isDate(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
