<?php

namespace App\Services;

use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Enums\ReferenceType;
use App\Exceptions\PurchaseRuleViolation;
use App\Exceptions\ReferenceSequenceFull;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\User;
use App\Support\PurchaseFieldRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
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
 *   2. the ACTING USER            FOR SHARE: must still be an active Administrator (else 403), as UserService checks.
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
 * purchase already holds them. L10 receiving must follow the same order (see ROADMAP.md and plan decision D16).
 *
 * The first statement of every transaction is a LOCKING read and no plain SELECT comes before the last lock: under MySQL's
 * REPEATABLE READ the snapshot is taken at the first plain SELECT, and every later read (the highest reference number,
 * the Draft's items) must see what the previous lock holder committed. The status of the branch, supplier and medicines
 * is read from the rows locked here, never from what the controller loaded earlier.
 *
 * The Form Requests have validated the values; this class never trusts them for the rules below. It never creates a
 * batch, a stock movement or any stock change (receiving is L10), and never changes a purchase's branch.
 */
class PurchaseService
{
    public const BRANCH_INACTIVE_MESSAGE = 'The branch of this purchase is no longer active. Switch to an active branch and try again.';

    public const NOT_DRAFT_MESSAGE = 'Only a Draft purchase can be edited.';

    public const CANCEL_NOT_DRAFT_MESSAGE = 'Only a Draft purchase can be cancelled.';

    public const OTHER_BRANCH_MESSAGE = 'This purchase belongs to another branch. Switch branch context to view it.';

    public const STALE_MESSAGE = 'This purchase was changed by someone else after you opened it. Reload to see the latest version.';

    public const NUMBER_MESSAGE = 'The purchase number could not be generated. Please try again.';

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

                $this->lockActingAdministrator($actor);              // 2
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
     * Steps 1 to 4 for an edit or a cancel: the branch row FOR SHARE (the first statement), the acting user, the
     * organization row, then the purchase row FOR UPDATE. It checks that the purchase is in the working branch; the
     * caller checks the state (Draft) on the returned locked row.
     *
     * @throws PurchaseRuleViolation
     * @throws AuthorizationException
     */
    private function lockPurchase(User $actor, Branch $branch, Purchase $purchase): Purchase
    {
        $organizationId = $actor->organization_id;

        $lockedBranch = Branch::forOrganization($organizationId)->whereKey($branch->id)->sharedLock()->first(['id', 'status']);
        $this->assertBranchActive($lockedBranch);

        $this->lockActingAdministrator($actor);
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
     * The acting user must still be an active Administrator of the organization. The request passed these checks when it
     * started; another Administrator may have deactivated or demoted them since. The role is compared by id with the
     * one the request started with: a changed role means the role changed.
     *
     * @throws AuthorizationException
     */
    private function lockActingAdministrator(User $actor): void
    {
        $locked = User::forOrganization($actor->organization_id)->whereKey($actor->id)->sharedLock()->first(['id', 'role_id', 'status']);

        if ($locked === null || ! $locked->isActive() || $locked->role_id !== $actor->role_id) {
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
