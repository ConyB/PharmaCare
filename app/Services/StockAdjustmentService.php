<?php

namespace App\Services;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\RecordStatus;
use App\Enums\ReferenceType;
use App\Exceptions\ReferenceSequenceFull;
use App\Exceptions\StockAdjustmentRuleViolation;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\ActingUser;
use App\Support\ReceivingFieldRules;
use App\Support\StockAdjustmentFieldRules;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Opening Stock, Adjustment In, Adjustment Out, Expired and Damaged (L11B, plans D18 and D19): the only code besides
 * receiving that changes stock. Each action is ONE transaction that writes exactly ONE movement with its own ADJ- number,
 * changes one batch by exactly that quantity in the movement's direction (or creates it, for Opening Stock), or does
 * nothing at all. Locks, always in this order (plan D18 item 7):
 *
 *   1. the active BRANCH row        FOR SHARE, the first statement; it must still be Active
 *   2. the ACTING USER              FOR SHARE (ActingUser: still active and still an Administrator)
 *   3. the ORGANIZATION row         FOR UPDATE: two adjustments of one organization run one after the other, which is
 *                                   what keeps ADJ- numbers unique (stock_movements.reference_number has no unique index)
 *   4. the MEDICINE row             FOR UPDATE (its status is read here; a receive of the same medicine waits)
 *   5. the BATCH row                FOR UPDATE (not for Opening Stock): it must be this medicine's batch in this branch,
 *                                   and every limit is checked on it
 *   6. only now the first plain read: the lot check (Opening Stock), then the highest ADJ- number, then a LOCKING read
 *      of the new number (it reads the latest commit, not the snapshot) as the safety net a unique index would give
 *   7. the batch insert or update, then the movement insert
 *
 * No plain SELECT comes before the last lock: under MySQL's REPEATABLE READ the snapshot is taken at the first plain
 * SELECT, and the reads in 6 must see what the previous holder of the organization row committed. Every parent row the
 * writes touch (organization, branch, medicine, batch, user) is locked above, so the writes take no new lock.
 *
 * Why no circle can form: receiving and purchase saves take branch S, user S, then the organization row S; MedicineService
 * and SupplierService take the organization row X first; BranchService and UserService take all branch rows first. Every
 * one of them reaches the organization row holding nothing we need, or waits for a branch row before taking anything we
 * need (read ROADMAP.md L11B and plan D19). scripts/concurrency-check.php rounds L-Q prove it on this MySQL.
 */
class StockAdjustmentService
{
    public const NUMBER_MESSAGE = 'The adjustment number could not be generated. Please try again.';

    public function __construct(private readonly ReferenceNumberService $references) {}

    /**
     * Adjustment In, Adjustment Out, Expired or Damaged on one batch of the medicine in the active branch.
     *
     * @param  array<string, mixed>  $input  the request input (cleaned and checked again here)
     *
     * @throws StockAdjustmentRuleViolation
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function adjust(User $actor, Branch $branch, Medicine $medicine, array $input): StockMovement
    {
        $checked = StockAdjustmentFieldRules::checkAdjustment(StockAdjustmentFieldRules::cleanAdjustment($input));
        $this->refuseErrors($checked['errors']);
        $values = $checked['values'];
        $type = $values['type'];
        $organizationId = $actor->organization_id;
        $today = CarbonImmutable::today();

        return $this->inTransaction(function () use ($actor, $branch, $medicine, $values, $type, $organizationId, $today): StockMovement {
            $locked = $this->lockParents($actor, $branch, $medicine, $type === MovementType::AdjustmentIn);   // 1 to 4

            $batch = MedicineBatch::forOrganization($organizationId)   // 5
                ->inBranch($branch->id)
                ->where('medicine_id', $locked->id)
                ->whereKey($values['batch_id'])
                ->lockForUpdate()
                ->first();

            if ($batch === null) {
                throw new StockAdjustmentRuleViolation(StockAdjustmentFieldRules::BATCH_MESSAGE, 'batch_id');
            }

            // The balance is decided on the locked row, never on what the page showed: if it moved, nothing is saved.
            if ($values['shown_remaining'] !== $batch->quantity_remaining) {
                throw new StockAdjustmentRuleViolation(StockAdjustmentFieldRules::staleMessage($batch));
            }

            $problem = StockAdjustmentFieldRules::limitProblem($type, $batch, $values['quantity'], $today);

            if ($problem !== null) {
                throw new StockAdjustmentRuleViolation($problem['message'], $problem['field']);
            }

            $reference = $this->nextReference($organizationId);   // 6

            // 7. Never below 0 (limitProblem, and the column is unsigned) and never above quantity_received.
            $batch->quantity_remaining = $type->direction() === MovementDirection::In
                ? $batch->quantity_remaining + $values['quantity']
                : $batch->quantity_remaining - $values['quantity'];
            $batch->save();

            return $this->writeMovement($actor, $batch, $type, $values['quantity'], $reference,
                StockAdjustmentFieldRules::notesFor($type, $values['reason'], $values['notes']));
        });
    }

    /**
     * Record Opening Stock: one NEW batch (no supplier, no purchase line) and one ADJUSTMENT_IN movement with the reason
     * "Opening Stock". The lot rule is checked after the medicine row is locked FOR UPDATE, so it holds against a receive
     * or another Opening Stock of the same medicine at the same moment.
     *
     * @param  array<string, mixed>  $input  the request input (cleaned and checked again here)
     *
     * @throws StockAdjustmentRuleViolation
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function recordOpeningStock(User $actor, Branch $branch, Medicine $medicine, array $input): StockMovement
    {
        $today = CarbonImmutable::today();
        $checked = StockAdjustmentFieldRules::checkOpeningStock(StockAdjustmentFieldRules::cleanOpeningStock($input), $today);
        $this->refuseErrors($checked['errors']);
        $values = $checked['values'];
        $organizationId = $actor->organization_id;

        return $this->inTransaction(function () use ($actor, $branch, $medicine, $values, $organizationId, $today): StockMovement {
            $locked = $this->lockParents($actor, $branch, $medicine, true);   // 1 to 4

            $otherExpiry = ReceivingFieldRules::otherLotExpiry($organizationId, $locked->id, $values['batch_number'], $values['expiry_date']);   // 6

            if ($otherExpiry !== null) {
                throw new StockAdjustmentRuleViolation(PurchaseService::lotMessage($values['batch_number'], $locked->name, $otherExpiry), 'batch_number');
            }

            $reference = $this->nextReference($organizationId);

            $batch = new MedicineBatch;   // 7
            $batch->organization_id = $organizationId;
            $batch->branch_id = $branch->id;
            $batch->medicine_id = $locked->id;
            $batch->purchase_item_id = null;
            $batch->supplier_id = null;
            $batch->batch_number = $values['batch_number'];
            $batch->quantity_received = $values['quantity'];
            $batch->quantity_remaining = $values['quantity'];
            $batch->purchase_cost = $values['unit_cost'];
            $batch->manufacture_date = $values['manufacture_date'];
            $batch->expiry_date = $values['expiry_date'];
            $batch->received_date = $today->toDateString();
            $batch->save();

            return $this->writeMovement($actor, $batch, MovementType::AdjustmentIn, $values['quantity'], $reference,
                StockAdjustmentFieldRules::openingStockNotes($values['notes']));
        });
    }

    /**
     * @param  callable(): StockMovement  $work
     *
     * @throws StockAdjustmentRuleViolation
     */
    private function inTransaction(callable $work): StockMovement
    {
        try {
            return DB::transaction($work, 3);
        } catch (ReferenceSequenceFull) {
            throw new StockAdjustmentRuleViolation(self::NUMBER_MESSAGE);
        }
    }

    /**
     * Steps 1 to 4. Returns the locked medicine (id, name, status). $mustBeActive: Opening Stock and Adjustment In are
     * refused for an Inactive medicine; the three outgoing types are allowed (plan D19).
     *
     * @throws StockAdjustmentRuleViolation
     * @throws AuthorizationException
     */
    private function lockParents(User $actor, Branch $branch, Medicine $medicine, bool $mustBeActive): Medicine
    {
        $organizationId = $actor->organization_id;

        $lockedBranch = Branch::forOrganization($organizationId)->whereKey($branch->id)->sharedLock()->first(['id', 'status']);

        if ($lockedBranch === null || $lockedBranch->status !== RecordStatus::Active) {
            throw new StockAdjustmentRuleViolation(StockAdjustmentFieldRules::BRANCH_INACTIVE_MESSAGE);
        }

        ActingUser::lock($actor);
        Organization::query()->whereKey($organizationId)->lockForUpdate()->first(['id']);

        $locked = Medicine::forOrganization($organizationId)->whereKey($medicine->id)->lockForUpdate()->firstOrFail(['id', 'name', 'status']);

        if ($mustBeActive && $locked->status !== RecordStatus::Active) {
            throw new StockAdjustmentRuleViolation(StockAdjustmentFieldRules::inactiveMedicineMessage($locked->name));
        }

        return $locked;
    }

    /**
     * The next ADJ- number (a plain read: the snapshot is taken here, after the organization row was locked), then a
     * LOCKING read of that number. A locking read sees the latest committed rows, not the snapshot, so it would catch a
     * number taken by a transaction the snapshot missed: the guard a unique index gives PUR- numbers (plan D19). Its gap
     * lock cannot block anyone: every writer of stock_movements locks the organization row before inserting, and this
     * transaction holds it FOR UPDATE.
     *
     * @throws StockAdjustmentRuleViolation
     * @throws ReferenceSequenceFull
     */
    private function nextReference(int $organizationId): string
    {
        $reference = $this->references->next($organizationId, ReferenceType::Adjustment);

        $taken = StockMovement::forOrganization($organizationId)->where('reference_number', $reference)->sharedLock()->first(['id']);

        if ($taken !== null) {
            throw new StockAdjustmentRuleViolation(self::NUMBER_MESSAGE);
        }

        return $reference;
    }

    /** The one movement of the action: everything from the server and the locked batch, nothing from the request. */
    private function writeMovement(User $actor, MedicineBatch $batch, MovementType $type, int $quantity, string $reference, ?string $notes): StockMovement
    {
        $movement = new StockMovement;
        $movement->organization_id = $batch->organization_id;
        $movement->branch_id = $batch->branch_id;
        $movement->medicine_id = $batch->medicine_id;
        $movement->medicine_batch_id = $batch->id;
        $movement->user_id = $actor->id;
        $movement->movement_type = $type;
        $movement->direction = $type->direction();
        $movement->quantity = $quantity;
        $movement->reference_type = StockMovement::REFERENCE_ADJUSTMENT;
        $movement->reference_id = null;
        $movement->reference_number = $reference;
        $movement->notes = $notes;
        $movement->occurred_at = now();
        $movement->save();

        return $movement->setRelation('batch', $batch);
    }

    /**
     * @param  array<string, string>  $errors
     *
     * @throws StockAdjustmentRuleViolation
     */
    private function refuseErrors(array $errors): void
    {
        if ($errors !== []) {
            $field = array_key_first($errors);

            throw new StockAdjustmentRuleViolation($errors[$field], $field);
        }
    }
}
