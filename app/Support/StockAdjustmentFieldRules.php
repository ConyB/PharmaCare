<?php

namespace App\Support;

use App\Enums\MovementType;
use App\Enums\StockAdjustmentReason;
use App\Models\MedicineBatch;
use Carbon\CarbonInterface;

/**
 * The rules and messages of the two Stock Details modals (L11B, plans D18 and D19), written once:
 *
 *   Adjust / Write Off      type, batch_id, quantity, reason (Adjustment In / Out only), notes
 *   Record Opening Stock    batch_number, quantity, manufacture_date, expiry_date, unit_cost, notes
 *
 * check...() look only at the values (no database). limitProblem() and staleMessage() compare with a batch row. The Form
 * Requests use them to show the errors, and StockAdjustmentService runs them AGAIN on the rows it has locked, so what it
 * saves always passed these rules. The batch number and dates of Opening Stock are the receiving rules
 * (ReceivingFieldRules::batchFieldErrors, with receiving's messages).
 *
 * Nothing in a request can cause a server error: every value is checked for its shape before it is used, invalid UTF-8
 * is replaced (mb_scrub), and money is exact integer cents (App\Support\Money), never a float.
 */
class StockAdjustmentFieldRules
{
    public const MAX_NOTE_LENGTH = 1000;

    /** The fixed reason of Record Opening Stock (DATABASE_DESIGN.md section 20). */
    public const OPENING_STOCK_REASON = 'Opening Stock';

    /** The notes of an Expired write-off without a note. */
    public const EXPIRED_NOTE = 'Expired stock written off.';

    public const TYPE_MESSAGE = 'Choose a movement type.';

    public const BATCH_MESSAGE = 'Choose a batch of this medicine in this branch.';

    public const QUANTITY_MESSAGE = 'Quantity must be a whole number greater than zero.';

    public const REASON_MESSAGE = 'Choose a reason.';

    public const NOTE_REQUIRED_MESSAGE = 'Add a note explaining this change.';

    public const NOTE_LENGTH_MESSAGE = 'Note must not exceed 1000 characters.';

    public const COST_MESSAGE = 'Enter a valid unit cost in UGX (at most two decimals).';

    public const COST_ZERO_MESSAGE = 'Unit cost must be greater than zero.';

    public const BRANCH_INACTIVE_MESSAGE = 'The branch is no longer active. Switch to an active branch and try again.';

    public const IN_PROGRESS_MESSAGE = 'This stock change is already being saved. Wait a moment, then reload the page before trying again.';

    /** "The working branch changed ..." (the D16 item 9 rule: the posted branch is only compared, never used). */
    public static function branchChangedMessage(string $branchName): string
    {
        return 'The working branch changed after you opened this form. It is now '.$branchName.'. Check the stock, then try again.';
    }

    /** Opening Stock and Adjustment In are refused for an Inactive medicine, as receiving refuses it (plan D19). */
    public static function inactiveMedicineMessage(string $medicineName): string
    {
        return $medicineName.' is inactive. Opening Stock and Adjustment In are not possible until an Administrator reactivates it.';
    }

    /** The batch changed since the page was loaded: refused, showing what it holds now. */
    public static function staleMessage(MedicineBatch $batch): string
    {
        return 'Batch '.$batch->batch_number.' changed after you opened this form: it now has '.self::units($batch->quantity_remaining).' remaining. Check the quantity and try again.';
    }

    /**
     * Cleans the Adjust / Write Off input the same way every time (safe to run twice). Anything that is not text is left
     * as it is, for the checks to refuse.
     *
     * @param  array<string, mixed>  $input
     * @return array{type: mixed, batch_id: mixed, quantity: mixed, reason: mixed, notes: mixed, shown_remaining: mixed}
     */
    public static function cleanAdjustment(array $input): array
    {
        return [
            'type' => self::line($input['type'] ?? null),
            'batch_id' => self::line($input['batch_id'] ?? null),
            'quantity' => self::line($input['quantity'] ?? null),
            'reason' => self::line($input['reason'] ?? null),
            'notes' => self::note($input['notes'] ?? null),
            'shown_remaining' => self::line($input['shown_remaining'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{batch_number: mixed, quantity: mixed, manufacture_date: mixed, expiry_date: mixed, unit_cost: mixed, notes: mixed}
     */
    public static function cleanOpeningStock(array $input): array
    {
        $number = $input['batch_number'] ?? null;
        $manufacture = self::line($input['manufacture_date'] ?? null);

        return [
            'batch_number' => is_string($number) ? Text::singleLine(mb_scrub($number, 'UTF-8')) : $number,
            'quantity' => self::line($input['quantity'] ?? null),
            'manufacture_date' => $manufacture === '' ? null : $manufacture,
            'expiry_date' => self::line($input['expiry_date'] ?? null),
            'unit_cost' => self::line($input['unit_cost'] ?? null),
            'notes' => self::note($input['notes'] ?? null),
        ];
    }

    /**
     * The Adjust / Write Off values, or the first message per field. shown_remaining is the remaining quantity the page
     * showed for the chosen batch (null when missing: the service then refuses the form as stale).
     *
     * @param  array<string, mixed>  $clean  the output of cleanAdjustment()
     * @return array{errors: array<string, string>, values: array{type: MovementType, batch_id: int, quantity: int, reason: ?StockAdjustmentReason, notes: ?string, shown_remaining: ?int}|null}
     */
    public static function checkAdjustment(array $clean): array
    {
        $errors = [];
        $type = is_string($clean['type']) ? MovementType::tryFrom($clean['type']) : null;
        $type = in_array($type, MovementType::adjustable(), true) ? $type : null;
        $needsReason = in_array($type, [MovementType::AdjustmentIn, MovementType::AdjustmentOut], true);
        $reason = $needsReason && is_string($clean['reason']) ? StockAdjustmentReason::tryFrom($clean['reason']) : null;

        if ($type === null) {
            $errors['type'] = self::TYPE_MESSAGE;
        }

        if (! is_string($clean['batch_id']) || preg_match('/^[0-9]{1,18}$/', $clean['batch_id']) !== 1) {
            $errors['batch_id'] = self::BATCH_MESSAGE;
        }

        $quantity = ReceivingFieldRules::quantity($clean['quantity']);

        if ($quantity === null) {
            $errors['quantity'] = self::QUANTITY_MESSAGE;
        }

        if ($needsReason && $reason === null) {
            $errors['reason'] = self::REASON_MESSAGE;
        }

        // A note is optional only for an Expired write-off (plan D18 item 4).
        $noteError = self::noteError($clean['notes'], $type !== null && $type !== MovementType::Expired);

        if ($noteError !== null) {
            $errors['notes'] = $noteError;
        }

        if ($errors !== []) {
            return ['errors' => $errors, 'values' => null];
        }

        $shown = is_string($clean['shown_remaining']) && preg_match('/^[0-9]{1,10}$/', $clean['shown_remaining']) === 1 ? (int) $clean['shown_remaining'] : null;

        return ['errors' => [], 'values' => [
            'type' => $type, 'batch_id' => (int) $clean['batch_id'], 'quantity' => $quantity, 'reason' => $reason,
            'notes' => $clean['notes'], 'shown_remaining' => $shown,
        ]];
    }

    /**
     * The Record Opening Stock values, or the first message per field (batch number, quantity, dates: receiving's rules
     * and messages; unit cost greater than 0 with at most two decimals). The cost comes back as exact DECIMAL text.
     *
     * @param  array<string, mixed>  $clean  the output of cleanOpeningStock()
     * @return array{errors: array<string, string>, values: array{batch_number: string, quantity: int, manufacture_date: ?string, expiry_date: string, unit_cost: string, notes: ?string}|null}
     */
    public static function checkOpeningStock(array $clean, CarbonInterface $today): array
    {
        $fieldErrors = ReceivingFieldRules::batchFieldErrors($clean['batch_number'], $clean['manufacture_date'], $clean['expiry_date'], $today);
        $quantity = ReceivingFieldRules::quantity($clean['quantity']);
        $errors = [];

        if (isset($fieldErrors['batch_number'])) {
            $errors['batch_number'] = $fieldErrors['batch_number'];
        }

        if ($quantity === null) {
            $errors['quantity'] = ReceivingFieldRules::QUANTITY_MESSAGE;
        }

        foreach (['manufacture_date', 'expiry_date'] as $field) {
            if (isset($fieldErrors[$field])) {
                $errors[$field] = $fieldErrors[$field];
            }
        }

        $cost = $clean['unit_cost'];

        if (! is_string($cost) || preg_match('/^[0-9]{1,13}(\.[0-9]{1,2})?$/', $cost) !== 1) {
            $errors['unit_cost'] = self::COST_MESSAGE;
        } elseif (Money::toCents($cost) === 0) {
            $errors['unit_cost'] = self::COST_ZERO_MESSAGE;
        }

        $noteError = self::noteError($clean['notes'], false);

        if ($noteError !== null) {
            $errors['notes'] = $noteError;
        }

        if ($errors !== []) {
            return ['errors' => $errors, 'values' => null];
        }

        return ['errors' => [], 'values' => [
            'batch_number' => $clean['batch_number'], 'quantity' => $quantity, 'manufacture_date' => $clean['manufacture_date'],
            'expiry_date' => $clean['expiry_date'], 'unit_cost' => Money::fromCents(Money::toCents($cost)), 'notes' => $clean['notes'],
        ]];
    }

    /**
     * The limit of each type on this batch (plans D18 item 4 and D19), checked against the batch row as it is NOW:
     *   Adjustment In    up to quantity_received - quantity_remaining (a batch never holds more than ever arrived);
     *                    an expired batch is allowed (a recount before it is written off)
     *   Adjustment Out   up to quantity_remaining
     *   Expired Stock    only an expired batch (expiry_date before today, Africa/Kampala), up to quantity_remaining
     *   Damaged Stock    up to quantity_remaining
     *
     * @return array{field: string, message: string}|null
     */
    public static function limitProblem(MovementType $type, MedicineBatch $batch, int $quantity, CarbonInterface $today): ?array
    {
        $number = $batch->batch_number;

        if ($type === MovementType::AdjustmentIn) {
            $room = $batch->quantity_received - $batch->quantity_remaining;

            if ($room <= 0) {
                return ['field' => 'batch_id', 'message' => 'Batch '.$number.' already holds everything it received ('.$batch->quantity_received.'). Adjustment In cannot add more.'];
            }

            return $quantity > $room
                ? ['field' => 'quantity', 'message' => 'Adjustment In can add at most '.$room.' to batch '.$number.' (received '.$batch->quantity_received.', remaining '.$batch->quantity_remaining.').']
                : null;
        }

        if ($type === MovementType::Expired && $batch->expiry_date->toDateString() >= $today->toDateString()) {
            return ['field' => 'batch_id', 'message' => 'Batch '.$number.' has not expired (expiry '.$batch->expiry_date->format('d M Y').'). Only an expired batch can be written off as Expired Stock.'];
        }

        if ($batch->quantity_remaining === 0) {
            return ['field' => 'batch_id', 'message' => 'Batch '.$number.' has no stock left.'];
        }

        return $quantity > $batch->quantity_remaining
            ? ['field' => 'quantity', 'message' => 'Batch '.$number.' has only '.self::units($batch->quantity_remaining).' remaining.']
            : null;
    }

    /**
     * stock_movements.notes ("Notes / Reason"). THE FORMAT IS A CONTRACT (plan D19, DATABASE_DESIGN.md section 20): an
     * ADJUSTMENT_IN / ADJUSTMENT_OUT note always starts with its reason, "Count Correction: ", "Other: " or (Record
     * Opening Stock) "Opening Stock", and L17 reports read the reason back from it. Never change it without L17.
     *   Adjustment In / Out   "<Reason>: <note>"
     *   Expired               the note, or "Expired stock written off."
     *   Damaged               the note
     */
    public static function notesFor(MovementType $type, ?StockAdjustmentReason $reason, ?string $note): ?string
    {
        return match ($type) {
            MovementType::AdjustmentIn, MovementType::AdjustmentOut => $reason?->value.': '.$note,
            MovementType::Expired => $note ?? self::EXPIRED_NOTE,
            default => $note,
        };
    }

    /** Record Opening Stock: "Opening Stock", or "Opening Stock: <note>" (the contract above). */
    public static function openingStockNotes(?string $note): string
    {
        return $note === null ? self::OPENING_STOCK_REASON : self::OPENING_STOCK_REASON.': '.$note;
    }

    /** "1 unit", "12 units". */
    public static function units(int $quantity): string
    {
        return $quantity.' '.($quantity === 1 ? 'unit' : 'units');
    }

    private static function line(mixed $value): mixed
    {
        return is_string($value) ? Text::trim(mb_scrub($value, 'UTF-8')) : $value;
    }

    /** Several lines, one "\n" per line break; an empty note is no note. */
    private static function note(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $note = Text::multiline(mb_scrub($value, 'UTF-8'));

        return $note === '' ? null : $note;
    }

    private static function noteError(mixed $note, bool $required): ?string
    {
        if ($note === null) {
            return $required ? self::NOTE_REQUIRED_MESSAGE : null;
        }

        // Anything but text (a hand-made array) is refused with the length message, as the purchase notes are.
        return ! is_string($note) || mb_strlen($note) > self::MAX_NOTE_LENGTH ? self::NOTE_LENGTH_MESSAGE : null;
    }
}
