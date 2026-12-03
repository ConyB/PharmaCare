<?php

namespace App\Services;

use App\Enums\PrescriptionStatus;
use App\Enums\RecordStatus;
use App\Enums\ReferenceType;
use App\Enums\SaleStatus;
use App\Exceptions\PrescriptionRuleViolation;
use App\Exceptions\ReferenceSequenceFull;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Sale;
use App\Models\User;
use App\Support\ActingUser;
use App\Support\PrescriptionFieldRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Records, edits, processes and cancels prescriptions (L14, plan D23). NOTHING here touches stock or sales: a prescription
 * is dispensed only by a sale (SaleCheckoutService), and only the cancellation of that sale returns it to Pending
 * (SaleCancellationService). Every write is ONE transaction that takes its locks in ONE fixed order:
 *
 *   1. the active BRANCH row      FOR SHARE, the first statement; it must still be Active
 *   2. the ACTING USER            FOR SHARE (ActingUser: still active, same role; a Pharmacist still in this branch)
 *   3. the ORGANIZATION row       FOR UPDATE: prescription writes, checkouts, dispensing and sale cancellations of one
 *                                 organization run one after the other, which also serializes the PRE- numbers
 *   4. the PRESCRIPTION row       FOR UPDATE (edit, process, cancel; a create has no row yet), then its Completed sale
 *                                 and its items as locking reads (edit)
 *   5. the CUSTOMER row           FOR SHARE, if one is linked (Active, or the prescription's current customer)
 *   6. the MEDICINE rows          FOR SHARE in id order (Active, or already on the prescription)
 *   7. only now the first plain read (the highest PRE- number), then the writes
 *
 * The organization row before the customer and medicine rows is the order every other writer of those rows uses
 * (MedicineService, the checkout, receiving), so no circle can form; a customer save takes only its own row. Every
 * parent row the inserts touch (organization, branch, customer, user, prescription, medicine) is locked above, so the
 * inserts take no new lock on another table. scripts/concurrency-check.php rounds AH-AP prove it.
 */
class PrescriptionService
{
    public const BRANCH_MESSAGE = 'Select an active authorized branch before saving this prescription.';

    public const NOT_EDITABLE_MESSAGE = 'This prescription is no longer eligible for editing.';

    public const NOT_PENDING_MESSAGE = 'This prescription is no longer pending.';

    public const NOT_CANCELLABLE_MESSAGE = 'This prescription is no longer eligible for cancellation.';

    public const STALE_MESSAGE = 'This prescription was changed by someone else after you opened it. Reload to see the latest version.';

    public const NUMBER_MESSAGE = 'The prescription could not be numbered. Nothing was saved. Please try again.';

    /** The unique index that keeps one medicine once per prescription (its violation is the frozen message). */
    private const ITEM_INDEX = 'prescription_items_medicine_unique';

    public function __construct(private readonly ReferenceNumberService $references) {}

    /**
     * Records a Pending prescription with its items in the active branch.
     *
     * @param  array{customer_id: ?int, prescriber_name: string, prescription_date: string, notes: ?string}  $header
     * @param  list<array{medicine_id: int, quantity: int, dosage_instructions: ?string, duration: ?string, notes: ?string}>  $items
     *
     * @throws PrescriptionRuleViolation
     * @throws AuthorizationException when the acting user may no longer act
     */
    public function create(User $actor, Branch $branch, array $header, array $items): Prescription
    {
        $staffBranchId = $this->staffBranchId($actor, $branch);

        try {
            return DB::transaction(function () use ($actor, $branch, $header, $items, $staffBranchId): Prescription {
                $organizationId = $this->lockContext($actor, $branch, $staffBranchId);   // 1 to 3
                $this->lockCustomer($organizationId, $header['customer_id'], null);           // 5
                $this->lockMedicines($organizationId, $items, []);                           // 6

                $prescription = new Prescription;
                $prescription->organization_id = $organizationId;
                $prescription->branch_id = $branch->id;
                $prescription->created_by = $actor->id;
                $prescription->prescription_reference = $this->references->next($organizationId, ReferenceType::Prescription);   // 7
                $prescription->status = PrescriptionStatus::Pending;
                $this->fillHeader($prescription, $header);
                $prescription->save();

                $this->saveItems($prescription, $items);

                return $prescription;
            }, 3);
        } catch (UniqueConstraintViolationException $violation) {
            throw $this->uniqueViolation($violation, self::NUMBER_MESSAGE);
        } catch (ReferenceSequenceFull) {
            throw new PrescriptionRuleViolation(self::NUMBER_MESSAGE, 'form');
        }
    }

    /**
     * Replaces the header and ALL the items of a Pending or Processing prescription, together or not at all.
     * $fingerprint is what the form was opened with (PrescriptionFieldRules::fingerprint): an edit replaces every item,
     * so a prescription changed since then is refused instead of being overwritten, even within the same second.
     *
     * @param  array{customer_id: ?int, prescriber_name: string, prescription_date: string, notes: ?string}  $header
     * @param  list<array{medicine_id: int, quantity: int, dosage_instructions: ?string, duration: ?string, notes: ?string}>  $items
     *
     * @throws PrescriptionRuleViolation
     * @throws AuthorizationException when the acting user may no longer act
     */
    public function update(User $actor, Branch $branch, Prescription $prescription, array $header, array $items, string $fingerprint): Prescription
    {
        $staffBranchId = $this->staffBranchId($actor, $branch);

        try {
            return DB::transaction(function () use ($actor, $branch, $prescription, $header, $items, $fingerprint, $staffBranchId): Prescription {
                $organizationId = $this->lockContext($actor, $branch, $staffBranchId);   // 1 to 3
                $locked = $this->lockPrescription($organizationId, $branch, $prescription);   // 4

                if (! $locked->isOpen() || $this->hasCompletedSale($organizationId, $locked->id)) {
                    throw new PrescriptionRuleViolation(self::NOT_EDITABLE_MESSAGE, toast: true);
                }

                $currentItems = PrescriptionItem::query()->where('prescription_id', $locked->id)->orderBy('id')->sharedLock()->get(['id', 'medicine_id', 'quantity']);

                if (! hash_equals(PrescriptionFieldRules::fingerprint($locked->customer_id, $currentItems), $fingerprint)) {
                    throw new PrescriptionRuleViolation(self::STALE_MESSAGE, 'form');
                }

                $this->lockCustomer($organizationId, $header['customer_id'], $locked->customer_id);   // 5
                $this->lockMedicines($organizationId, $items, $currentItems->pluck('medicine_id')->map(fn ($id): int => (int) $id)->all());   // 6

                $this->fillHeader($locked, $header);
                $locked->save();

                // The only delete of prescription items: an edit replaces them (the model refuses an Eloquent delete).
                PrescriptionItem::query()->where('prescription_id', $locked->id)->delete();
                $this->saveItems($locked, $items);

                // The items may be the only thing that changed.
                $locked->touch();

                return $locked;
            }, 3);
        } catch (UniqueConstraintViolationException $violation) {
            throw $this->uniqueViolation($violation, null);
        }
    }

    /**
     * Pending to Processing ("Start processing prescription?"). Changes the status only: no stock, no sale.
     *
     * @throws PrescriptionRuleViolation (toast) when it is no longer Pending
     * @throws AuthorizationException when the acting user may no longer act
     */
    public function process(User $actor, Branch $branch, Prescription $prescription): void
    {
        $staffBranchId = $this->staffBranchId($actor, $branch);

        DB::transaction(function () use ($actor, $branch, $prescription, $staffBranchId): void {
            $organizationId = $this->lockContext($actor, $branch, $staffBranchId);
            $locked = $this->lockPrescription($organizationId, $branch, $prescription);

            if ($locked->status !== PrescriptionStatus::Pending) {
                throw new PrescriptionRuleViolation(self::NOT_PENDING_MESSAGE, toast: true);
            }

            $locked->markProcessing();
        }, 3);
    }

    /**
     * Pending or Processing to Cancelled, for good ("Cancel prescription?"). Changes the status only: no stock, no sale.
     *
     * @throws PrescriptionRuleViolation (toast) when it is no longer Pending or Processing
     * @throws AuthorizationException when the acting user may no longer act
     */
    public function cancel(User $actor, Branch $branch, Prescription $prescription): void
    {
        $staffBranchId = $this->staffBranchId($actor, $branch);

        DB::transaction(function () use ($actor, $branch, $prescription, $staffBranchId): void {
            $organizationId = $this->lockContext($actor, $branch, $staffBranchId);
            $locked = $this->lockPrescription($organizationId, $branch, $prescription);

            if (! $locked->isOpen() || $this->hasCompletedSale($organizationId, $locked->id)) {
                throw new PrescriptionRuleViolation(self::NOT_CANCELLABLE_MESSAGE, toast: true);
            }

            $locked->cancelBeforeDispensing();
        }, 3);
    }

    /** Read BEFORE the transaction: the role is a plain SELECT, and none may come before the last lock. */
    private function staffBranchId(User $actor, Branch $branch): ?int
    {
        return $actor->isAdministrator() ? null : $branch->id;
    }

    /**
     * Locks 1 to 3 (branch FOR SHARE, acting user FOR SHARE, organization FOR UPDATE) and answers the organization id.
     *
     * @throws PrescriptionRuleViolation
     * @throws AuthorizationException
     */
    private function lockContext(User $actor, Branch $branch, ?int $staffBranchId): int
    {
        $organizationId = $actor->organization_id;
        $lockedBranch = Branch::forOrganization($organizationId)->whereKey($branch->id)->sharedLock()->first(['id', 'status']);

        if ($lockedBranch === null || $lockedBranch->status !== RecordStatus::Active) {
            throw new PrescriptionRuleViolation(self::BRANCH_MESSAGE, 'form');
        }

        ActingUser::lock($actor, $staffBranchId);
        Organization::query()->whereKey($organizationId)->lockForUpdate()->first(['id']);

        return $organizationId;
    }

    /** The prescription row FOR UPDATE, in this organization and branch (its branch never changes). */
    private function lockPrescription(int $organizationId, Branch $branch, Prescription $prescription): Prescription
    {
        return Prescription::forOrganization($organizationId)->inBranch($branch)->whereKey($prescription->id)->lockForUpdate()->firstOrFail();
    }

    /** A locking read, so it sees the latest committed sale (sales_prescription_index). */
    private function hasCompletedSale(int $organizationId, int $prescriptionId): bool
    {
        return Sale::forOrganization($organizationId)->where('prescription_id', $prescriptionId)
            ->where('status', SaleStatus::Completed->value)->sharedLock()->first(['id']) !== null;
    }

    /**
     * The chosen customer FOR SHARE: an Active customer of the organization, or the prescription's current one.
     *
     * @throws PrescriptionRuleViolation
     */
    private function lockCustomer(int $organizationId, ?int $customerId, ?int $currentCustomerId): void
    {
        if ($customerId === null) {
            return;
        }

        $customer = Customer::forOrganization($organizationId)->whereKey($customerId)->sharedLock()->first(['id', 'status']);

        if ($customer === null || ($customer->status !== RecordStatus::Active && $customer->id !== $currentCustomerId)) {
            throw new PrescriptionRuleViolation(PrescriptionFieldRules::CUSTOMER_MESSAGE, 'customer_id');
        }
    }

    /**
     * The prescribed medicines FOR SHARE in id order: each an Active medicine of the organization, or one already on the
     * prescription. A medicine deactivated since the form was checked marks its row.
     *
     * @param  list<array{medicine_id: int}>  $items
     * @param  list<int>  $currentMedicineIds
     *
     * @throws PrescriptionRuleViolation
     */
    private function lockMedicines(int $organizationId, array $items, array $currentMedicineIds): void
    {
        $ids = collect($items)->pluck('medicine_id')->unique()->sort()->values()->all();
        $medicines = Medicine::forOrganization($organizationId)->whereIn('id', $ids)->orderBy('id')->sharedLock()->get(['id', 'status'])->keyBy('id');
        $cells = [];

        foreach ($items as $index => $item) {
            $medicine = $medicines->get($item['medicine_id']);

            if ($medicine === null || ($medicine->status !== RecordStatus::Active && ! in_array($medicine->id, $currentMedicineIds, true))) {
                $cells['items.'.$index.'.medicine_id'] = PrescriptionFieldRules::MEDICINE_MESSAGE;
            }
        }

        if ($cells !== []) {
            throw new PrescriptionRuleViolation(PrescriptionFieldRules::ITEMS_MESSAGE, 'items', $cells);
        }
    }

    /**
     * @param  array{customer_id: ?int, prescriber_name: string, prescription_date: string, notes: ?string}  $header
     */
    private function fillHeader(Prescription $prescription, array $header): void
    {
        $prescription->customer_id = $header['customer_id'];
        $prescription->prescriber_name = $header['prescriber_name'];
        $prescription->prescription_date = $header['prescription_date'];
        $prescription->notes = $header['notes'];
    }

    /**
     * @param  list<array{medicine_id: int, quantity: int, dosage_instructions: ?string, duration: ?string, notes: ?string}>  $items
     */
    private function saveItems(Prescription $prescription, array $items): void
    {
        foreach ($items as $line) {
            $item = new PrescriptionItem;
            $item->prescription_id = $prescription->id;
            $item->medicine_id = $line['medicine_id'];
            $item->quantity = $line['quantity'];
            $item->dosage_instructions = $line['dosage_instructions'];
            $item->duration = $line['duration'];
            $item->notes = $line['notes'];
            $item->save();
        }
    }

    /**
     * A duplicate medicine that slipped past validation is the frozen message, never a 500. Any other unique index
     * (the PRE- number) is $otherMessage on a create, and a real error elsewhere.
     */
    private function uniqueViolation(UniqueConstraintViolationException $violation, ?string $otherMessage): PrescriptionRuleViolation|UniqueConstraintViolationException
    {
        if (str_contains($violation->getMessage(), self::ITEM_INDEX)) {
            return new PrescriptionRuleViolation(PrescriptionFieldRules::DUPLICATE_MESSAGE, 'items');
        }

        return $otherMessage === null ? $violation : new PrescriptionRuleViolation($otherMessage, 'form');
    }
}
