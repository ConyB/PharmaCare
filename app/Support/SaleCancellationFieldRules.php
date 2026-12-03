<?php

namespace App\Support;

use App\Enums\SaleCancellationReason;
use App\Models\Medicine;
use App\Models\MedicineBatch;

/**
 * The rules and messages of the Cancel Sale modal (L12B, plan D21), written once. Only three fields are read from the
 * request: reason, note and form_complete. Everything else (organization, branch, user, the sale's status, items,
 * quantities and batches, the time, every reference) comes from the server and the locked rows.
 *
 * clean() and check() look only at the posted values (no database): the Form Request uses them to show the errors in the
 * modal, and SaleCancellationService runs them AGAIN before it locks anything. Every rule that needs the database (status,
 * same day, receipt, allocations, the batch limit) is checked by the service on the locked rows, with the messages below.
 *
 * Nothing in a request can cause a server error: every value is checked for its shape before it is used, and invalid
 * UTF-8 in the note is replaced (mb_scrub) before the Text cleaner runs.
 */
class SaleCancellationFieldRules
{
    public const MAX_NOTE_LENGTH = 1000;

    public const SUCCESS_MESSAGE = 'Sale cancelled. Stock returned to its batches.';

    public const REASON_MESSAGE = 'Choose a reason.';

    /** The L11B note messages, word for word. */
    public const NOTE_REQUIRED_MESSAGE = StockAdjustmentFieldRules::NOTE_REQUIRED_MESSAGE;

    public const NOTE_LENGTH_MESSAGE = StockAdjustmentFieldRules::NOTE_LENGTH_MESSAGE;

    /** The form's last field was missing: PHP cut the request short. */
    public const INCOMPLETE_MESSAGE = 'The form was not received completely. Nothing was changed. Try again.';

    public const ALREADY_CANCELLED_MESSAGE = 'This sale is already cancelled.';

    public const NOT_TODAY_MESSAGE = 'Only a sale made today can be cancelled.';

    public const BRANCH_INACTIVE_MESSAGE = 'The branch is no longer active. Switch to an active branch and try again.';

    /** A sale L12 writes always has its receipt and complete allocations; a broken record is refused, never half-reversed. */
    public const NO_RECEIPT_MESSAGE = 'This sale cannot be cancelled: its receipt record is missing.';

    public const ALLOCATION_MESSAGE = 'This sale cannot be cancelled: its batch allocations do not match its items.';

    /**
     * A dispensing sale (L14, plan D23) whose prescription is not Dispensed: broken data, refused whole. $reference is
     * null when the prescription row itself is missing.
     */
    public static function prescriptionNotDispensedMessage(?string $reference): string
    {
        return 'Prescription '.($reference ?? '(missing)').' of this sale is not marked Dispensed, so the sale cannot be cancelled. Nothing was changed.';
    }

    /**
     * A batch may never hold more than it received (the Adjustment In rule): if an Adjustment In or a recount has refilled
     * it since the sale, the units cannot all go back, and the WHOLE cancellation is refused.
     */
    public static function batchLimitMessage(MedicineBatch $batch, Medicine $medicine, int $returned): string
    {
        $room = max(0, $batch->quantity_received - $batch->quantity_remaining);

        return 'Batch '.$batch->batch_number.' of '.SaleFieldRules::label($medicine).' can take back only '.StockAdjustmentFieldRules::units($room)
            .' (received '.$batch->quantity_received.', remaining '.$batch->quantity_remaining.'), but this sale returns '.$returned
            .'. Correct the batch with Adjustment Out first, then cancel the sale.';
    }

    /**
     * Cleans the posted values the same way every time (safe to run twice). Anything that is not text is left as it is,
     * for check() to refuse.
     *
     * @param  array<string, mixed>  $input
     * @return array{reason: mixed, note: mixed, form_complete: mixed}
     */
    public static function clean(array $input): array
    {
        $reason = $input['reason'] ?? null;
        $note = $input['note'] ?? null;

        if (is_string($note)) {
            $note = Text::multiline(mb_scrub($note, 'UTF-8'));
            $note = $note === '' ? null : $note;
        }

        return [
            'reason' => is_string($reason) ? Text::trim(mb_scrub($reason, 'UTF-8')) : $reason,
            'note' => $note,
            'form_complete' => $input['form_complete'] ?? null,
        ];
    }

    /**
     * The checked values, or the first message per field ('form' for a cut-off request).
     *
     * @param  array<string, mixed>  $clean  the output of clean()
     * @return array{errors: array<string, string>, values: array{reason: SaleCancellationReason, note: ?string}|null}
     */
    public static function check(array $clean): array
    {
        if ($clean['form_complete'] !== '1') {
            return ['errors' => ['form' => self::INCOMPLETE_MESSAGE], 'values' => null];
        }

        $errors = [];
        $reason = is_string($clean['reason']) ? SaleCancellationReason::tryFrom($clean['reason']) : null;
        $note = $clean['note'];

        if ($reason === null) {
            $errors['reason'] = self::REASON_MESSAGE;
        }

        if ($note !== null && (! is_string($note) || mb_strlen($note) > self::MAX_NOTE_LENGTH)) {
            // Anything but text (a hand-made array) is refused with the length message, as in L11B.
            $errors['note'] = self::NOTE_LENGTH_MESSAGE;
        } elseif ($note === null && $reason === SaleCancellationReason::Other) {
            $errors['note'] = self::NOTE_REQUIRED_MESSAGE;
        }

        if ($errors !== []) {
            return ['errors' => $errors, 'values' => null];
        }

        return ['errors' => [], 'values' => ['reason' => $reason, 'note' => $note]];
    }
}
