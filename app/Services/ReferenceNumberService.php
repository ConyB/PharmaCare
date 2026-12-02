<?php

namespace App\Services;

use App\Enums\ReferenceType;
use App\Exceptions\ReferenceSequenceFull;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Works out the next reference number, such as PUR-2026-000001, ADJ-2026-000001, SAL-2026-000001 or RCP-2026-000001:
 * one sequence per organization, reference type and calendar year (DATABASE_DESIGN.md section 41). There is no counter
 * table: the next number is the highest saved one plus one, found through an (organization_id, reference) index.
 *
 * THIS CLASS DOES NOT LOCK. Two requests that read the same highest number would both pick the next one, so the caller
 * must already hold a lock that serializes them and must save the record in the same transaction:
 *   PUR  PurchaseService holds all the organization's branch rows FOR UPDATE. The (organization_id, purchase_reference)
 *        UNIQUE index is the safety net: a collision fails loudly, never saves a duplicate.
 *   ADJ  StockAdjustmentService holds the ORGANIZATION row FOR UPDATE (plan D18 item 7). stock_movements.reference_number
 *        has NO unique index (receiving writes one PUR- number on several movements), so that lock is the only guarantee;
 *        the service also checks the new number with a locking read before it saves (plan D19).
 *   SAL  SaleCheckoutService holds the ORGANIZATION row FOR UPDATE (plan D20 decision 3), so checkouts of one
 *   RCP  organization run one after the other. The (organization_id, sale_reference) and (organization_id,
 *        receipt_number) UNIQUE indexes are the safety net.
 * The lock must also come before the first plain read of the transaction: under MySQL's REPEATABLE READ the read below
 * takes the snapshot (when it is the first plain read), and it has to see what the previous lock holder committed.
 *
 * The year is the year of CREATION (the server's clock, Africa/Kampala), not of the record's own date. The suffix is a
 * fixed six digits, so text order equals number order. After 999999 the number is refused, never widened to seven
 * digits (that would break the order this relies on).
 */
class ReferenceNumberService
{
    private const MAX_SEQUENCE = 999999;

    /**
     * @throws ReferenceSequenceFull
     * @throws LogicException when called outside a transaction
     */
    public function next(int $organizationId, ReferenceType $type, ?Carbon $at = null): string
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('A reference number must be generated inside the transaction that saves its record.');
        }

        $stem = $type->prefix().'-'.($at ?? now())->format('Y').'-';

        // The highest number as ONE step backwards along the (organization_id, reference) index (L12, plan D20): a MAX()
        // with this LIKE read every number of the year (EXPLAIN on sales: the whole organization through another index),
        // and a checkout runs this while it holds the organization row.
        $highest = DB::table($type->table())
            ->where('organization_id', $organizationId)
            ->where($type->column(), 'like', $stem.'%')
            ->orderByDesc($type->column())
            ->limit(1)
            ->value($type->column());

        $number = 1;

        if ($highest !== null) {
            if (! preg_match('/^'.preg_quote($stem, '/').'([0-9]{6})$/', (string) $highest, $match)) {
                throw new LogicException('A saved reference number does not have the expected format.');
            }

            $number = (int) $match[1] + 1;
        }

        if ($number > self::MAX_SEQUENCE) {
            throw new ReferenceSequenceFull('The reference number sequence for this year is full.');
        }

        return $stem.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
    }
}
