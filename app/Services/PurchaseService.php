<?php

namespace App\Services;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Enums\ReferenceType;
use App\Exceptions\PurchaseRuleViolation;
use App\Exceptions\ReferenceSequenceFull;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Support\PurchaseFieldRules;
use App\Support\ReceivingFieldRules;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The purchase saves that must hold even if two requests arrive at once. Every save is ONE transaction that takes its
 * locks in ONE fixed order, so no two requests can lock in opposite orders (no deadlock). The order is:
 *
 *   1. the BRANCH row(s)          create: ALL the organization's branch rows FOR UPDATE through Branch::lockAllOf, LOCKED
 *                                 in (organization_id, code) index order (its orderBy('id') only orders the returned rows;
 *                                 the same first lock as
 *                                 BranchService and UserService, so a purchase, a branch change and a user change of one
 *                                 organization run one after another, and two creates never read the same "highest
 *                                 number"). edit / cancel: the ONE branch row FOR SHARE (it still excludes the other two).
 *   2. the ACTING USER            FOR SHARE: must still be active and in the same role (else 403), as UserService checks.
 *   3. the ORGANIZATION row       FOR SHARE.
 *   4. the PURCHASE row           FOR UPDATE (edit / cancel; a create has no row yet).
 *   5. the SUPPLIER row           FOR SHARE.
 *   6. the MEDICINE rows          FOR SHARE, in id order.
 *
 * Why these rows are locked on purpose and not left to the database: inserting a purchase makes InnoDB take a shared
 * lock on every parent row (branch, supplier, user, organization), in the alphabetical order of the constraint names,
 * not in the order I would choose. SupplierService and MedicineService hold the ORGANIZATION row FOR UPDATE and then
 * their own supplier / medicine row, so the organization row must always come BEFORE the supplier and medicine rows (or
 * a purchase holding a supplier row while it waits for the organization row would close a circle with SupplierService).
 * Branch and user writes cannot hold anything a purchase waits for, because they take the branch rows first, and a
 * purchase already holds them. Receiving (receive(), L10) follows the same order; read its comment.
 *
 * The first statement of every transaction is a LOCKING read and no plain SELECT comes before the last lock: under MySQL's
 * REPEATABLE READ the snapshot is taken at the first plain SELECT, and every later read (the highest reference number,
 * the Draft's items) must see what the previous lock holder committed. The status of the branch, supplier and medicines
 * is read from the rows locked here, never from what the controller loaded earlier.
 *
 * The Form Requests have validated the values; this class never trusts them for the rules below. Only receive() creates
 * batches and stock movements; nothing here ever reduces stock or changes a purchase's branch.
 */
class PurchaseService
{
    public const BRANCH_INACTIVE_MESSAGE = 'The branch of this purchase is no longer active. Switch to an active branch and try again.';

    public const NOT_DRAFT_MESSAGE = 'Only a Draft purchase can be edited.';

    public const CANCEL_NOT_DRAFT_MESSAGE = 'Only a Draft purchase can be cancelled.';

    public const OTHER_BRANCH_MESSAGE = 'This purchase belongs to another branch. Switch branch context to view it.';

    public const STALE_MESSAGE = 'This purchase was changed by someone else after you opened it. Reload to see the latest version.';

    public const NUMBER_MESSAGE = 'The purchase number could not be generated. Please try again.';

    /** The frozen screen's text for a purchase that is not a Draft any more (already received, or cancelled). */
    public const NOT_RECEIVABLE_MESSAGE = 'This purchase is not eligible for stock receiving.';

    /** The header fields the user types; everything else on a purchase is set by this class. */
    private const TYPED_FIELDS = ['supplier_invoice_number', 'purchase_date', 'notes'];

    public function __construct(private readonly ReferenceNumberService $references) {}

    /**
     * @param  array{supplier_id: int, supplier_invoice_number: ?string, purchase_date: string, notes: ?string}  $header
     * @param  list<array{medicine_id: int, quantity: int, unit_cost: string}>  $items
     *
     * @throws PurchaseRuleViolation
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function create(User $actor, Branch $branch, array $header, array $items): Purchase
    {
        $this->assertItemCount($items);

        $organizationId = $actor->organization_id;

        try {
            return DB::transaction(function () use ($actor, $branch, $header, $items, $organizationId): Purchase {
                // 1. All the organization's branch rows. This is the FIRST statement of the transaction.
                $branches = Branch::lockAllOf($organizationId);
                $this->assertBranchActive($branches->firstWhere('id', $branch->id));

                $this->lockActingUser($actor);                       // 2
                $this->lockOrganization($organizationId);            // 3
                $this->lockSupplier($organizationId, $header['supplier_id'], null);           // 5 (there is no purchase row)
                $this->lockMedicines($organizationId, $items, []);   // 6

                $calculated = PurchaseFieldRules::calculate($items);

                $purchase = new Purchase(Arr::only($header, self::TYPED_FIELDS));
                $purchase->organization_id = $organizationId;
                $purchase->branch_id = $branch->id;
                $purchase->supplier_id = $header['supplier_id'];
                $purchase->created_by = $actor->id;
                $purchase->purchase_reference = $this->references->next($organizationId, ReferenceType::Purchase);
                $purchase->status = PurchaseStatus::Draft;
                $purchase->subtotal = $calculated['total'];
                $purchase->total_amount = $calculated['total'];
                $purchase->save();

                $this->saveItems($purchase, $calculated['lines']);

                return $purchase;
            }, 3);
        } catch (UniqueConstraintViolationException|ReferenceSequenceFull) {
            // The lock above makes this unreachable; the unique index is the safety net, and it fails loudly.
            throw new PurchaseRuleViolation(self::NUMBER_MESSAGE);
        }
    }

    /**
     * Replaces the Draft's header and ALL its items together or not at all. $version is the `updated_at` timestamp the
     * form was opened with: a Draft changed since then is refused instead of being overwritten.
     *
     * @param  array{supplier_id: int, supplier_invoice_number: ?string, purchase_date: string, notes: ?string}  $header
     * @param  list<array{medicine_id: int, quantity: int, unit_cost: string}>  $items
     *
     * @throws PurchaseRuleViolation
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function update(User $actor, Branch $branch, Purchase $purchase, array $header, array $items, int $version): Purchase
    {
        $this->assertItemCount($items);

        $organizationId = $actor->organization_id;

        return DB::transaction(function () use ($actor, $branch, $purchase, $header, $items, $version, $organizationId): Purchase {
            $locked = $this->lockPurchase($actor, $branch, $purchase);

            if (! $locked->isDraft()) {
                throw new PurchaseRuleViolation(self::NOT_DRAFT_MESSAGE);
            }

            if ((int) ($locked->updated_at?->getTimestamp() ?? 0) !== $version) {
                throw new PurchaseRuleViolation(self::STALE_MESSAGE);
            }

            // A plain read is fine now: the purchase row is locked, so nobody else can change its items.
            $currentMedicineIds = PurchaseItem::query()->where('purchase_id', $locked->id)->pluck('medicine_id')->map(fn ($id): int => (int) $id)->all();

            $this->lockSupplier($organizationId, $header['supplier_id'], $locked->supplier_id);
            $this->lockMedicines($organizationId, $items, $currentMedicineIds);

            $calculated = PurchaseFieldRules::calculate($items);

            $locked->fill(Arr::only($header, self::TYPED_FIELDS));
            $locked->supplier_id = $header['supplier_id'];
            $locked->subtotal = $calculated['total'];
            $locked->total_amount = $calculated['total'];
            $locked->save();

            PurchaseItem::query()->where('purchase_id', $locked->id)->delete();
            $this->saveItems($locked, $calculated['lines']);

            // The items may be the only thing that changed, so the version always moves.
            $locked->touch();

            return $locked;
        }, 3);
    }

    /**
     * Cancels a Draft: one-way, never a delete, and it touches nothing else (no items, no stock). Safe to repeat: an
     * already cancelled purchase is left alone (false). A Received purchase (L10) can never be cancelled here.
     *
     * @return bool true when the status changed, false when it was already cancelled
     *
     * @throws PurchaseRuleViolation
     * @throws AuthorizationException when the acting Administrator may no longer act
     */
    public function cancel(User $actor, Branch $branch, Purchase $purchase): bool
    {
        return DB::transaction(function () use ($actor, $branch, $purchase): bool {
            $locked = $this->lockPurchase($actor, $branch, $purchase);

            if ($locked->status === PurchaseStatus::Cancelled) {
                return false;
            }

            if (! $locked->isDraft()) {
                throw new PurchaseRuleViolation(self::CANCEL_NOT_DRAFT_MESSAGE);
            }

            $locked->status = PurchaseStatus::Cancelled;
            $locked->save();

            return true;
        }, 3);
    }

    /**
     * Receives a Draft (L10, plan D17): creates one batch and one PURCHASE_RECEIPT / IN movement per batch row, sets each
     * item's quantity_received, then marks the purchase Received. All of it in ONE transaction, or nothing.
     *
     * The lock order is the class comment's, with two additions (both after the purchase row):
     *   1. the purchase's BRANCH row FOR SHARE (the first statement; it must still be Active)
     *   2. the ACTING USER FOR SHARE (still active, same role; a Pharmacist must still work in this branch)
     *   3. the ORGANIZATION row FOR SHARE
     *   4. the PURCHASE row FOR UPDATE (it must still be a Draft of this branch)
     *   5. the purchase's ITEMS FOR UPDATE: a locking read, so no snapshot is taken yet. The posted rows are checked
     *      again against them (ReceivingFieldRules), and the posted item keys must be exactly these items, or the form
     *      is stale. An edit replaces every item (new ids), so ANY edit since the page was opened makes it stale.
     *   6. the SUPPLIER row FOR SHARE (an inactive supplier does not block receiving: decision 2)
     *   7. the MEDICINE rows FOR UPDATE, in id order: each must still be Active. FOR UPDATE (not FOR SHARE) makes two
     *      receives of the same medicine run one after the other, so the second one's lot check sees the first one's
     *      batches. Purchase edits wait for it; MedicineService and SupplierService take the organization row FOR UPDATE
     *      first, which a receive already holds FOR SHARE, so they wait at their first statement and hold nothing.
     *   8. only now the first plain read: the lot check against the organization's existing batches.
     * Every parent row the inserts and updates touch (organization, branch, medicine, purchase item, supplier, user,
     * purchase) is already locked above, so the writes take no new lock and cannot close a circle.
     *
     * @param  array<string, mixed>  $input  the request input (cleaned again here)
     *
     * @throws PurchaseRuleViolation
     * @throws AuthorizationException when the acting user may no longer act
     */
    public function receive(User $actor, Branch $branch, Purchase $purchase, array $input): Purchase
    {
        // Read the role BEFORE the transaction: loading it inside would be a plain SELECT before the last lock.
        $staffBranchId = $actor->isAdministrator() ? null : $branch->id;
        $organizationId = $actor->organization_id;
        $input = ReceivingFieldRules::clean($input);

        return DB::transaction(function () use ($actor, $branch, $purchase, $input, $staffBranchId, $organizationId): Purchase {
            $locked = $this->lockPurchase($actor, $branch, $purchase, $staffBranchId);   // 1 to 4

            if (! $locked->isDraft()) {
                throw new PurchaseRuleViolation(self::NOT_RECEIVABLE_MESSAGE);
            }

            $items = PurchaseItem::query()->where('purchase_id', $locked->id)->orderBy('id')->lockForUpdate()->get();   // 5

            $today = Carbon::today();
            $checked = ReceivingFieldRules::check($input, $items, $today);

            if (isset($checked['errors']['stale'])) {
                throw new PurchaseRuleViolation(ReceivingFieldRules::STALE_MESSAGE, 'stale');
            }

            if ($checked['errors'] !== []) {
                throw new PurchaseRuleViolation($checked['errors']['receive'], 'receive');
            }

            Supplier::forOrganization($organizationId)->whereKey($locked->supplier_id)->sharedLock()->first(['id']);   // 6

            $medicines = Medicine::forOrganization($organizationId)   // 7
                ->whereIn('id', $items->pluck('medicine_id')->unique()->sort()->values()->all())
                ->orderBy('id')->lockForUpdate()->get(['id', 'name', 'status'])->keyBy('id');

            foreach ($items as $item) {
                $medicine = $medicines->get($item->medicine_id);

                if ($medicine === null || $medicine->status !== RecordStatus::Active) {
                    throw new PurchaseRuleViolation(self::inactiveMedicineMessage($medicine?->name ?? 'A medicine'), 'items.'.$item->id);
                }
            }

            foreach ($items as $item) {   // 8
                $this->assertSameLot($organizationId, $item, $medicines->get($item->medicine_id)->name, $checked['rows'][$item->id]);
            }

            $now = now();

            foreach ($items as $item) {
                $this->receiveItem($actor, $locked, $item, $checked['rows'][$item->id], $today, $now);
            }

            $locked->status = PurchaseStatus::Received;
            $locked->received_by = $actor->id;
            $locked->received_at = $now;
            $locked->save();

            return $locked;
        }, 3);
    }

    /** "<Medicine> is inactive and cannot be received. ..." (plan D17, decision 2). */
    public static function inactiveMedicineMessage(string $medicineName): string
    {
        return $medicineName.' is inactive and cannot be received. Ask an Administrator to reactivate it or to remove it from this Draft.';
    }

    /** The lot rule (plan D17, decision 1): one batch number of one medicine has one expiry date in the organization. */
    public static function lotMessage(string $batchNumber, string $medicineName, string $expiryDate): string
    {
        return 'Batch '.$batchNumber.' of '.$medicineName.' was received before with expiry date '.Carbon::parse($expiryDate)->format('d M Y').'. Check the expiry date or the batch number.';
    }

    /**
     * A batch number already received for this medicine (in any branch of the organization) with a DIFFERENT expiry date
     * is refused. The same number with the same expiry is the same lot in a second delivery: allowed, as its own row.
     * The database collation decides what "the same number" means (case and accents ignored).
     *
     * @param  list<array{batch_number: string, quantity: int, manufacture_date: ?string, expiry_date: string}>  $rows
     *
     * @throws PurchaseRuleViolation
     */
    private function assertSameLot(int $organizationId, PurchaseItem $item, string $medicineName, array $rows): void
    {
        foreach ($rows as $row) {
            $otherExpiry = MedicineBatch::forOrganization($organizationId)
                ->where('medicine_id', $item->medicine_id)
                ->where('batch_number', $row['batch_number'])
                ->where('expiry_date', '<>', $row['expiry_date'])
                ->orderBy('id')
                ->value('expiry_date');

            if ($otherExpiry !== null) {
                throw new PurchaseRuleViolation(self::lotMessage($row['batch_number'], $medicineName, (string) $otherExpiry), 'items.'.$item->id);
            }
        }
    }

    /**
     * One batch and one movement per row, then the item's received quantity. Organization, branch and supplier come from
     * the PURCHASE (never the user's current branch); the cost is the item's unit cost snapshot.
     *
     * @param  list<array{batch_number: string, quantity: int, manufacture_date: ?string, expiry_date: string}>  $rows
     */
    private function receiveItem(User $actor, Purchase $purchase, PurchaseItem $item, array $rows, CarbonInterface $today, CarbonInterface $now): void
    {
        $received = 0;

        foreach ($rows as $row) {
            $batch = new MedicineBatch;
            $batch->organization_id = $purchase->organization_id;
            $batch->branch_id = $purchase->branch_id;
            $batch->medicine_id = $item->medicine_id;
            $batch->purchase_item_id = $item->id;
            $batch->supplier_id = $purchase->supplier_id;
            $batch->batch_number = $row['batch_number'];
            $batch->quantity_received = $row['quantity'];
            $batch->quantity_remaining = $row['quantity'];
            $batch->purchase_cost = $item->unit_cost;
            $batch->manufacture_date = $row['manufacture_date'];
            $batch->expiry_date = $row['expiry_date'];
            $batch->received_date = $today->toDateString();
            $batch->save();

            $movement = new StockMovement;
            $movement->organization_id = $purchase->organization_id;
            $movement->branch_id = $purchase->branch_id;
            $movement->medicine_id = $item->medicine_id;
            $movement->medicine_batch_id = $batch->id;
            $movement->user_id = $actor->id;
            $movement->movement_type = MovementType::PurchaseReceipt;
            $movement->direction = MovementDirection::In;
            $movement->quantity = $row['quantity'];
            $movement->reference_type = StockMovement::REFERENCE_PURCHASE;
            $movement->reference_id = $purchase->id;
            $movement->reference_number = $purchase->purchase_reference;
            $movement->notes = StockMovement::RECEIVING_NOTE;
            $movement->occurred_at = $now;
            $movement->save();

            $received += $row['quantity'];
        }

        $item->quantity_received = $received;
        $item->save();
    }

    /**
     * Steps 1 to 4 for an edit, a cancel or a receive: the branch row FOR SHARE (the first statement), the acting user,
     * the organization row, then the purchase row FOR UPDATE. It checks that the purchase is in the working branch; the
     * caller checks the state (Draft) on the returned locked row.
     *
     * @param  int|null  $staffBranchId  receiving by a Pharmacist: the branch they must still be assigned to
     *
     * @throws PurchaseRuleViolation
     * @throws AuthorizationException
     */
    private function lockPurchase(User $actor, Branch $branch, Purchase $purchase, ?int $staffBranchId = null): Purchase
    {
        $organizationId = $actor->organization_id;

        $lockedBranch = Branch::forOrganization($organizationId)->whereKey($branch->id)->sharedLock()->first(['id', 'status']);
        $this->assertBranchActive($lockedBranch);

        $this->lockActingUser($actor, $staffBranchId);
        $this->lockOrganization($organizationId);

        $locked = Purchase::forOrganization($organizationId)->whereKey($purchase->id)->lockForUpdate()->first();

        if ($locked === null || $locked->branch_id !== $branch->id) {
            throw new PurchaseRuleViolation(self::OTHER_BRANCH_MESSAGE);
        }

        return $locked;
    }

    /**
     * A purchase has between one and MAX_ITEMS lines. The Form Request refuses anything else with the same message; this
     * keeps the service safe for any other caller.
     *
     * @param  list<array<string, mixed>>  $items
     *
     * @throws PurchaseRuleViolation
     */
    private function assertItemCount(array $items): void
    {
        if ($items === [] || count($items) > PurchaseFieldRules::MAX_ITEMS) {
            throw new PurchaseRuleViolation($items === [] ? PurchaseFieldRules::ITEMS_MESSAGE : PurchaseFieldRules::TOO_MANY_MESSAGE, 'items');
        }
    }

    private function assertBranchActive(?Branch $branch): void
    {
        if ($branch === null || $branch->status !== RecordStatus::Active) {
            throw new PurchaseRuleViolation(self::BRANCH_INACTIVE_MESSAGE);
        }
    }

    /**
     * The acting user must still be active, in the organization, and in the SAME role the request started with. The
     * policy already decided that role may act (an Administrator for a purchase save, an Administrator or a Pharmacist for
     * receiving), so an unchanged role means it still may; another Administrator may have deactivated or demoted them
     * since. A Pharmacist receiving must also still be assigned to the purchase's branch ($staffBranchId).
     *
     * @throws AuthorizationException
     */
    private function lockActingUser(User $actor, ?int $staffBranchId = null): void
    {
        $locked = User::forOrganization($actor->organization_id)->whereKey($actor->id)->sharedLock()->first(['id', 'role_id', 'branch_id', 'status']);

        if ($locked === null || ! $locked->isActive() || $locked->role_id !== $actor->role_id
            || ($staffBranchId !== null && $locked->branch_id !== $staffBranchId)) {
            throw new AuthorizationException('This action is no longer allowed for your account.');
        }
    }

    private function lockOrganization(int $organizationId): void
    {
        Organization::query()->whereKey($organizationId)->sharedLock()->first(['id']);
    }

    /**
     * @throws PurchaseRuleViolation
     */
    private function lockSupplier(int $organizationId, int $supplierId, ?int $currentSupplierId): void
    {
        $supplier = Supplier::forOrganization($organizationId)->whereKey($supplierId)->sharedLock()->first(['id', 'status']);

        if ($supplier === null || ($supplier->status !== RecordStatus::Active && $supplier->id !== $currentSupplierId)) {
            throw new PurchaseRuleViolation(PurchaseFieldRules::SUPPLIER_MESSAGE, 'supplier_id');
        }
    }

    /**
     * Locks the purchase's medicines in id order and checks each is an Active medicine of the organization (or already on
     * this Draft).
     *
     * @param  list<array{medicine_id: int, quantity: int, unit_cost: string}>  $items
     * @param  list<int>  $currentMedicineIds
     *
     * @throws PurchaseRuleViolation
     */
    private function lockMedicines(int $organizationId, array $items, array $currentMedicineIds): void
    {
        $ids = collect($items)->pluck('medicine_id')->unique()->sort()->values()->all();

        $medicines = Medicine::forOrganization($organizationId)->whereIn('id', $ids)->orderBy('id')->sharedLock()->get(['id', 'status']);

        $usable = $medicines->filter(fn (Medicine $medicine): bool => $medicine->status === RecordStatus::Active || in_array($medicine->id, $currentMedicineIds, true));

        if ($usable->count() !== count($ids) || count($ids) !== count($items)) {
            throw new PurchaseRuleViolation(PurchaseFieldRules::ITEMS_MESSAGE, 'items');
        }
    }

    /**
     * @param  list<array{medicine_id: int, quantity: int, unit_cost: string, line_total: string}>  $lines
     */
    private function saveItems(Purchase $purchase, array $lines): void
    {
        foreach ($lines as $line) {
            $item = PurchaseItem::line($line['medicine_id'], $line['quantity'], $line['unit_cost'], $line['line_total']);
            $item->purchase_id = $purchase->id;
            $item->save();
        }
    }
}
