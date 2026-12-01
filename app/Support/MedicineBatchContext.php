<?php

namespace App\Support;

use App\Enums\ExpiryStatus;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use Illuminate\Support\Collection;

/**
 * The "Batch / Expiry Context" table of Medicine Details, for the ACTIVE branch only (batches are branch-owned). Read-only.
 *
 *   batches   the first 4 batches: the ones with stock first, nearest expiry first, then the depleted ones; the id breaks
 *             ties. (The prototype listed them in received order, which would let old empty batches fill the four rows for
 *             ever: a deliberate difference, plan D17.)
 *
 * Each listed batch has its expiry status (section 30), "Safe" rather than the prototype's "In Stock", so a depleted batch
 * is never labelled In Stock (plan D17). Number of Batches and Nearest Valid Expiry come from App\Support\CurrentStock
 * since L11A (plan D18), so Medicine Details, Current Stock and Stock Details show the same figures from one rule.
 */
class MedicineBatchContext
{
    public const SHOWN = 4;

    /**
     * @param  Collection<int, array{batch: MedicineBatch, status: ExpiryStatus}>  $batches
     */
    public function __construct(
        public readonly Collection $batches,
    ) {}

    public static function for(Medicine $medicine, CurrentStock $stock): self
    {
        $batches = MedicineBatch::forOrganization($stock->organizationId)
            ->inBranch($stock->branch)
            ->where('medicine_id', $medicine->id)
            ->orderByRaw('quantity_remaining = 0')
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->limit(self::SHOWN)
            ->get(['id', 'batch_number', 'quantity_remaining', 'expiry_date'])
            ->map(fn (MedicineBatch $batch): array => ['batch' => $batch, 'status' => $stock->expiryStatusOf($batch)]);

        return new self($batches);
    }
}
