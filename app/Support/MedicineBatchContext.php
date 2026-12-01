<?php

namespace App\Support;

use App\Enums\ExpiryStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The "Batch / Expiry Context" of Medicine Details, for the ACTIVE branch only (batches are branch-owned). Read-only.
 *
 *   batches        the first 4 batches: the ones with stock first, nearest expiry first, then the depleted ones; the id
 *                  breaks ties. (The prototype listed them in received order, which would let old empty batches fill
 *                  the four rows for ever: a deliberate difference, plan D17.)
 *   count          every batch of the branch, depleted and expired ones included (as the frozen "Number of Batches")
 *   nearestExpiry  the earliest expiry among batches with stock that have not expired (the frozen "Nearest Valid Expiry")
 *
 * Each listed batch has its expiry status (section 30), "Safe" rather than the prototype's "In Stock", so a depleted
 * batch is never labelled In Stock (plan D17).
 */
class MedicineBatchContext
{
    public const SHOWN = 4;

    /**
     * @param  Collection<int, array{batch: MedicineBatch, status: ExpiryStatus}>  $batches
     */
    public function __construct(
        public readonly Collection $batches,
        public readonly int $count,
        public readonly ?CarbonInterface $nearestExpiry,
    ) {}

    public static function for(Medicine $medicine, ?Branch $branch, CarbonInterface $today, int $warningDays): self
    {
        if ($branch === null) {
            return new self(collect(), 0, null);
        }

        $query = fn () => MedicineBatch::forOrganization($medicine->organization_id)->inBranch($branch)->where('medicine_id', $medicine->id);

        $batches = $query()
            ->orderByRaw('quantity_remaining = 0')
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->limit(self::SHOWN)
            ->get(['id', 'batch_number', 'quantity_remaining', 'expiry_date'])
            ->map(fn (MedicineBatch $batch): array => ['batch' => $batch, 'status' => $batch->expiryStatus($today, $warningDays)]);

        $nearest = $query()->where('quantity_remaining', '>', 0)->where('expiry_date', '>=', $today->toDateString())->min('expiry_date');

        return new self($batches, $query()->count(), $nearest === null ? null : Carbon::parse($nearest));
    }
}
