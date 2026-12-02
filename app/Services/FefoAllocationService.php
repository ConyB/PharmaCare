<?php

namespace App\Services;

use App\Models\MedicineBatch;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * First Expiry, First Out (DATABASE_DESIGN.md section 32, plan D20 decision 8): which batches a sale line takes, on the
 * SERVER only (the browser never chooses a batch). Called only by SaleCheckoutService, inside its transaction, after it
 * has locked the medicine rows (L10 rule: medicines before batches).
 *
 * The eligible batches are those of this organization, branch and medicine with stock left and not expired:
 * quantity_remaining > 0 and expiry_date >= today, both INSIDE the locking read, so a batch that expired while the cart
 * was open is left out (a batch expiring today is still saleable that day). "Today" is the caller's value, read once in
 * Africa/Kampala and bound into the SQL (never CURDATE(): the MySQL session time zone is not Kampala). They are taken in
 * the frozen order: nearest expiry, then oldest received date, then id.
 *
 * The read is FOR UPDATE and is forced through medicine_batches_stock_index (organization, branch, medicine, expiry):
 * without the hint MySQL reads the medicine_id foreign-key index (EXPLAIN, plan D20) and would lock that medicine's
 * batches in EVERY branch. With it, only this branch's range is locked (the scanned index records, depleted ones too,
 * and the gap after them), so the balances cannot change until the sale commits.
 */
class FefoAllocationService
{
    private const STOCK_INDEX = 'medicine_batches_stock_index';

    /**
     * The FEFO allocation of $quantity units, or no allocation when the eligible batches hold less ($available says how
     * many they hold, for the message).
     *
     * @return array{available: int, allocations: list<array{batch: MedicineBatch, quantity: int}>|null}
     *
     * @throws LogicException when called outside a transaction (the locks would end at once)
     */
    public function allocate(int $organizationId, int $branchId, int $medicineId, int $quantity, string $today): array
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('FEFO allocation must run inside the checkout transaction.');
        }

        $batches = MedicineBatch::query()
            ->forceIndex(self::STOCK_INDEX)
            ->forOrganization($organizationId)
            ->inBranch($branchId)
            ->where('medicine_id', $medicineId)
            ->where('expiry_date', '>=', $today)
            ->where('quantity_remaining', '>', 0)
            ->orderBy('expiry_date')
            ->orderBy('received_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $available = (int) $batches->sum('quantity_remaining');

        if ($available < $quantity) {
            return ['available' => $available, 'allocations' => null];
        }

        $allocations = [];
        $left = $quantity;

        foreach ($batches as $batch) {
            if ($left === 0) {
                break;
            }

            $taken = min($left, $batch->quantity_remaining);
            $allocations[] = ['batch' => $batch, 'quantity' => $taken];
            $left -= $taken;
        }

        return ['available' => $available, 'allocations' => $allocations];
    }
}
