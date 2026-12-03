<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\PrescriptionStatus;
use App\Enums\RecordStatus;
use App\Enums\SaleCancellationReason;
use App\Exceptions\SaleCancellationRuleViolation;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\ActingUser;
use App\Support\SaleCancellationFieldRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sale cancellation (L12B, plan D21): the ONLY code that undoes a sale. One cancellation is ONE transaction that gives
 * every batch back exactly the units the sale took from it (sale_item_batches), writes one SALE_CANCELLED / IN movement
 * per allocation, marks the sale Cancelled (who, when, why) and voids its receipt, or does nothing at all. The sale's
 * items, allocations, receipt and SALE movements are never edited or deleted.
 *
 * Locks, always in this order (decision 5):
 *
 *   1. the active BRANCH row       FOR SHARE, the first statement; it must still be Active
 *   2. the ACTING USER             FOR SHARE (ActingUser: still active and still an Administrator)
 *   3. the ORGANIZATION row        FOR UPDATE: cancellations, checkouts and adjustments of one organization take turns
 *   4. the SALE row                FOR UPDATE: still Completed (this re-check is what stops a double submit) and made
 *                                  today in Africa/Kampala
 *   5. its RECEIPT row             FOR UPDATE
 *   5b. a dispensing sale only (L14, plan D23): its PRESCRIPTION row FOR UPDATE; it must be Dispensed, and goes back to
 *                                  Pending as the last write
 *   6. its sale_items and sale_item_batches FOR SHARE: they never change, but a LOCKING read takes no snapshot (MySQL's
 *      REPEATABLE READ snapshot starts at the first plain SELECT, and none may come before the last lock)
 *   7. the MEDICINE rows           FOR UPDATE in id order (the L10 rule: medicines before batches)
 *   8. the BATCH rows              FOR UPDATE in id order, by primary key, in the sale's branch; the batch limit is
 *                                  checked on them
 *   9. only now the writes
 *
 * Every parent row the writes touch is locked above: a movement insert needs the organization, branch, medicine, batch
 * and user rows; setting sales.cancelled_by needs the user row; the batch and receipt updates change no foreign key.
 *
 * Why no circle can form (plan D21): checkouts and adjustments take the same branch S, user S, organization X prefix, so
 * they queue at the organization row while holding only shared locks we never need exclusively; purchase edits, cancels
 * and receives wait there for their organization S holding only shared branch and user locks; MedicineService and
 * SupplierService take the organization row first; BranchService, UserService and purchase creation lock every branch
 * row first, so they wait for (or block) our first statement. scripts/concurrency-check.php rounds AA-AG prove it. Keep
 * everything slow (rendering) outside this transaction: it holds the organization row.
 */
class SaleCancellationService
{
    /**
     * Cancels a Completed sale of the active branch made today.
     *
     * @param  array<string, mixed>  $input  the request input (only reason, note and form_complete are read)
     *
     * @throws SaleCancellationRuleViolation (nothing was saved)
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function cancel(User $actor, Branch $branch, Sale $sale, array $input): Sale
    {
        $checked = SaleCancellationFieldRules::check(SaleCancellationFieldRules::clean($input));

        if ($checked['errors'] !== []) {
            $field = array_key_first($checked['errors']);

            throw new SaleCancellationRuleViolation($checked['errors'][$field], $field === 'form' ? null : $field);
        }

        return DB::transaction(
            fn (): Sale => $this->cancelLocked($actor, $branch, $sale, $checked['values']['reason'], $checked['values']['note']),
            3,
        );
    }

    private function cancelLocked(User $actor, Branch $branch, Sale $sale, SaleCancellationReason $reason, ?string $note): Sale
    {
        $organizationId = $actor->organization_id;
        // ONE moment for the whole cancellation: the same-day rule, cancelled_at, voided_at and every occurred_at.
        $now = Carbon::now();

        $lockedBranch = Branch::forOrganization($organizationId)->whereKey($branch->id)->sharedLock()->first(['id', 'status']);   // 1

        if ($lockedBranch === null || $lockedBranch->status !== RecordStatus::Active) {
            throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::BRANCH_INACTIVE_MESSAGE);
        }

        ActingUser::lock($actor);   // 2
        Organization::query()->whereKey($organizationId)->lockForUpdate()->first(['id']);   // 3

        $locked = Sale::forOrganization($organizationId)->inBranch($branch->id)->whereKey($sale->id)->lockForUpdate()->firstOrFail();   // 4

        if (! $locked->isCompleted()) {
            throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::ALREADY_CANCELLED_MESSAGE, toast: true);
        }

        // Same Kampala day (decision 2): both dates are in the application time zone, compared in PHP (never CURDATE()).
        if ($locked->sale_date->toDateString() !== $now->toDateString()) {
            throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::NOT_TODAY_MESSAGE, toast: true);
        }

        $receipt = Receipt::forOrganization($organizationId)->where('sale_id', $locked->id)->lockForUpdate()->first();   // 5

        if ($receipt === null) {
            throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::NO_RECEIPT_MESSAGE);
        }

        $prescription = $locked->prescription_id === null ? null : $this->lockPrescription($organizationId, $locked);   // 5b

        [$items, $allocations] = $this->lockLines($locked);   // 6
        $medicines = $this->lockMedicines($organizationId, $items);   // 7
        $batches = $this->lockBatches($organizationId, $locked, $items, $allocations);   // 8
        $returned = $this->returnedPerBatch($allocations);

        // The batch limit (decision 6): refused WHOLE, before anything is written, naming the first batch that cannot.
        foreach ($batches as $batch) {
            if ($batch->quantity_remaining + $returned[$batch->id] > $batch->quantity_received) {
                throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::batchLimitMessage($batch, $medicines[$batch->medicine_id], $returned[$batch->id]));
            }
        }

        // 9. Each batch gets back exactly what the sale took from it (an expired one too: it stays unsaleable).
        foreach ($batches as $batch) {
            $batch->quantity_remaining += $returned[$batch->id];
            $batch->save();
        }

        foreach ($allocations as $allocation) {
            $this->writeMovement($actor, $locked, $batches[$allocation->medicine_batch_id], $allocation->quantity, $now);
        }

        $locked->markCancelled($actor, $reason, $note, $now);
        $receipt->markVoided($now);
        // A dispensing sale (L14): its prescription can be dispensed again, as if this sale had never been made.
        $prescription?->returnToPending();

        return $locked->setRelation('receipt', $receipt);
    }

    /**
     * Step 5b, a dispensing sale only (L14, plan D23): its prescription FOR UPDATE. It must be Dispensed (by this sale,
     * the only Completed one); anything else is broken data, and the sale is not cancelled rather than leave the
     * prescription in a state no screen explains.
     */
    private function lockPrescription(int $organizationId, Sale $sale): Prescription
    {
        $prescription = Prescription::forOrganization($organizationId)->whereKey($sale->prescription_id)->lockForUpdate()
            ->first(['id', 'prescription_reference', 'status']);

        if ($prescription === null || $prescription->status !== PrescriptionStatus::Dispensed) {
            throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::prescriptionNotDispensedMessage($prescription?->prescription_reference));
        }

        return $prescription;
    }

    /**
     * Step 6: the sale's items and their allocations, FOR SHARE, in id order. Every item must have allocations that add
     * up to its quantity, or the stock cannot be returned exactly and nothing is done.
     *
     * @return array{0: Collection<int, SaleItem>, 1: Collection<int, SaleItemBatch>}
     */
    private function lockLines(Sale $sale): array
    {
        $items = SaleItem::query()->where('sale_id', $sale->id)->orderBy('id')->sharedLock()->get(['id', 'medicine_id', 'quantity'])->keyBy('id');

        if ($items->isEmpty()) {
            throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::ALLOCATION_MESSAGE);
        }

        $allocations = SaleItemBatch::query()->whereIn('sale_item_id', $items->keys())->orderBy('id')->sharedLock()
            ->get(['id', 'sale_item_id', 'medicine_batch_id', 'quantity']);

        foreach ($items as $item) {
            if ((int) $allocations->where('sale_item_id', $item->id)->sum('quantity') !== $item->quantity) {
                throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::ALLOCATION_MESSAGE);
            }
        }

        return [$items, $allocations];
    }

    /**
     * Step 7: the items' medicines FOR UPDATE in id order, keyed by id. Their status does not matter (an inactive
     * medicine does not block a cancellation); they are locked so a receive of the same medicine waits (medicines before
     * batches) and for the batch-limit message.
     *
     * @param  Collection<int, SaleItem>  $items
     * @return Collection<int, Medicine>
     */
    private function lockMedicines(int $organizationId, Collection $items): Collection
    {
        $ids = $items->pluck('medicine_id')->unique()->sort()->values();

        $medicines = Medicine::forOrganization($organizationId)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()
            ->get(['id', 'name', 'strength'])->keyBy('id');

        if ($medicines->count() !== $ids->count()) {
            throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::ALLOCATION_MESSAGE);
        }

        return $medicines;
    }

    /**
     * Step 8: the allocated batches FOR UPDATE in id order, by primary key, only in the sale's own branch and organization,
     * keyed by id. Each must be a batch of its item's medicine.
     *
     * @param  Collection<int, SaleItem>  $items
     * @param  Collection<int, SaleItemBatch>  $allocations
     * @return Collection<int, MedicineBatch>
     */
    private function lockBatches(int $organizationId, Sale $sale, Collection $items, Collection $allocations): Collection
    {
        $ids = $allocations->pluck('medicine_batch_id')->unique()->sort()->values();

        $batches = MedicineBatch::forOrganization($organizationId)->inBranch($sale->branch_id)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()
            ->get()->keyBy('id');

        if ($batches->count() !== $ids->count()) {
            throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::ALLOCATION_MESSAGE);
        }

        foreach ($allocations as $allocation) {
            if ($batches[$allocation->medicine_batch_id]->medicine_id !== $items[$allocation->sale_item_id]->medicine_id) {
                throw new SaleCancellationRuleViolation(SaleCancellationFieldRules::ALLOCATION_MESSAGE);
            }
        }

        return $batches;
    }

    /**
     * The units going back to each batch (a batch appears once per sale, since a medicine appears once; summed anyway).
     *
     * @param  Collection<int, SaleItemBatch>  $allocations
     * @return array<int, int>
     */
    private function returnedPerBatch(Collection $allocations): array
    {
        $returned = [];

        foreach ($allocations as $allocation) {
            $returned[$allocation->medicine_batch_id] = ($returned[$allocation->medicine_batch_id] ?? 0) + $allocation->quantity;
        }

        return $returned;
    }

    /**
     * One SALE_CANCELLED / IN movement for one allocation: the batch, its medicine, the sale's branch and organization,
     * the cancelling Administrator, the allocated quantity and the SAME reference as the sale's own movements (reference
     * type Sale, the sale's id and SAL- number), so the ledger shows the sale and its reversal together. No new number.
     */
    private function writeMovement(User $actor, Sale $sale, MedicineBatch $batch, int $quantity, Carbon $now): void
    {
        $movement = new StockMovement;
        $movement->organization_id = $sale->organization_id;
        $movement->branch_id = $sale->branch_id;
        $movement->medicine_id = $batch->medicine_id;
        $movement->medicine_batch_id = $batch->id;
        $movement->user_id = $actor->id;
        $movement->movement_type = MovementType::SaleCancelled;
        $movement->direction = MovementType::SaleCancelled->direction();
        $movement->quantity = $quantity;
        $movement->reference_type = StockMovement::REFERENCE_SALE;
        $movement->reference_id = $sale->id;
        $movement->reference_number = $sale->sale_reference;
        $movement->notes = StockMovement::SALE_CANCELLED_NOTE;
        $movement->occurred_at = $now;
        $movement->save();
    }
}
