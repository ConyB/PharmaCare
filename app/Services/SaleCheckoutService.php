<?php

namespace App\Services;

use App\Enums\MovementType;
use App\Enums\PaymentMethod;
use App\Enums\RecordStatus;
use App\Enums\ReferenceType;
use App\Enums\SaleStatus;
use App\Exceptions\ReferenceSequenceFull;
use App\Exceptions\SaleRuleViolation;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Medicine;
use App\Models\Organization;
use App\Models\Receipt;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemBatch;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\ActingUser;
use App\Support\Money;
use App\Support\SaleFieldRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Point of Sale checkout (L12, plan D20): the ONLY code that sells stock. One checkout is ONE transaction that saves
 * the sale, its items, their FEFO batch allocations, the batch balances, one SALE / OUT movement per batch used and the
 * receipt, or nothing at all. Locks, always in this order (decision 3):
 *
 *   1. the active BRANCH row      FOR SHARE, the first statement; it must still be Active
 *   2. the ACTING USER            FOR SHARE (ActingUser: still active, same role; staff still assigned to this branch)
 *   3. the ORGANIZATION row       FOR UPDATE: checkouts (and adjustments, receives, medicine and supplier saves) of one
 *                                 organization run one after the other, which also serializes the SAL- and RCP- numbers
 *   4. the CUSTOMER row           FOR SHARE, if one was chosen (it must still be Active)
 *   5. the MEDICINE rows          FOR UPDATE in id order: status and selling price are read here, so the unit price
 *                                 saved is the one this checkout locked
 *   6. the BATCH rows             per medicine in id order, the FEFO locking read (FefoAllocationService); the stock of
 *                                 every line is re-checked on these locked rows
 *   7. only now the first plain reads (the highest SAL- and RCP- numbers), then the writes
 *
 * No plain SELECT comes before the last lock: under MySQL's REPEATABLE READ the snapshot is taken at the first plain
 * SELECT, and the number reads must see what the previous holder of the organization row committed. Every parent row
 * the writes touch (organization, branch, customer, user, medicine, batch) is locked above, so the inserts and the batch
 * updates take no new lock on another table. The unique indexes on the numbers are the safety net only.
 *
 * Why no circle can form (plan D20, ROADMAP.md L12): every other writer of medicines, batches or movements takes the
 * organization row before any of them (receives and purchase saves FOR SHARE, adjustments, MedicineService and
 * SupplierService FOR UPDATE), and a checkout holds only SHARED branch and user locks when it reaches that row.
 * BranchService, UserService and purchase creation lock all branch rows first, so they wait for (or block) the
 * checkout's first statement before they take anything it needs. scripts/concurrency-check.php rounds R-Z prove it.
 * Keep everything slow (rendering, anything else) outside this transaction: it holds the organization row.
 */
class SaleCheckoutService
{
    public function __construct(
        private readonly ReferenceNumberService $references,
        private readonly FefoAllocationService $fefo,
    ) {}

    /**
     * Completes a sale in the active branch.
     *
     * @param  array<string, mixed>  $input  the request input (cleaned and checked again here)
     *
     * @throws SaleRuleViolation (nothing was saved)
     * @throws AuthorizationException when the acting user may no longer sell in this branch
     */
    public function checkout(User $actor, Branch $branch, array $input): Sale
    {
        $checked = SaleFieldRules::check(SaleFieldRules::clean($input));

        if ($checked['error'] !== null) {
            throw new SaleRuleViolation($checked['error']);
        }

        // Read BEFORE the transaction: the role is a plain SELECT, and none may come before the last lock.
        $staffBranchId = $actor->isAdministrator() ? null : $branch->id;

        try {
            return DB::transaction(fn (): Sale => $this->complete($actor, $branch, $staffBranchId, $checked['values']), 3);
        } catch (ReferenceSequenceFull|UniqueConstraintViolationException) {
            throw new SaleRuleViolation(SaleFieldRules::NUMBER_MESSAGE);
        }
    }

    /**
     * @param  array{lines: list<array{medicine_id: int, quantity: int}>, customer_id: ?int, payment_method: PaymentMethod, amount_paid_cents: ?int, shown_total_cents: int}  $values
     */
    private function complete(User $actor, Branch $branch, ?int $staffBranchId, array $values): Sale
    {
        $organizationId = $actor->organization_id;
        // ONE moment for the whole sale: the expiry filter, sale_date, occurred_at, issued_at and the reference year.
        $now = Carbon::now();
        $today = $now->toDateString();

        $lockedBranch = Branch::forOrganization($organizationId)->whereKey($branch->id)->sharedLock()->first(['id', 'status']);   // 1

        if ($lockedBranch === null || $lockedBranch->status !== RecordStatus::Active) {
            throw new SaleRuleViolation(SaleFieldRules::BRANCH_INACTIVE_MESSAGE);
        }

        ActingUser::lock($actor, $staffBranchId);   // 2
        Organization::query()->whereKey($organizationId)->lockForUpdate()->first(['id']);   // 3

        if ($values['customer_id'] !== null) {   // 4
            $customer = Customer::forOrganization($organizationId)->whereKey($values['customer_id'])->sharedLock()->first(['id', 'status']);

            if ($customer === null || $customer->status !== RecordStatus::Active) {
                throw new SaleRuleViolation(SaleFieldRules::CUSTOMER_MESSAGE);
            }
        }

        $medicines = $this->lockMedicines($organizationId, $values['lines']);   // 5
        $totals = $this->totals($values['lines'], $medicines);

        // The customer is never charged a total they did not see: a changed price refuses the sale.
        if ($totals['total'] !== $values['shown_total_cents']) {
            throw new SaleRuleViolation(SaleFieldRules::priceChangedMessage($totals['total']));
        }

        $paid = $values['payment_method'] === PaymentMethod::Cash ? $values['amount_paid_cents'] : $totals['total'];
        $cashProblem = $values['payment_method'] === PaymentMethod::Cash ? SaleFieldRules::cashProblem($paid, $totals['total']) : null;

        if ($cashProblem !== null) {
            throw new SaleRuleViolation($cashProblem);
        }

        $allocations = [];   // 6

        foreach ($medicines as $medicine) {
            $quantity = collect($values['lines'])->firstWhere('medicine_id', $medicine->id)['quantity'];
            $fefo = $this->fefo->allocate($organizationId, $branch->id, $medicine->id, $quantity, $today);

            if ($fefo['allocations'] === null) {
                throw new SaleRuleViolation(SaleFieldRules::shortStockMessage($medicine, $fefo['available']));
            }

            $allocations[$medicine->id] = $fefo['allocations'];
        }

        $saleReference = $this->references->next($organizationId, ReferenceType::Sale, $now);   // 7
        $receiptNumber = $this->references->next($organizationId, ReferenceType::Receipt, $now);

        $sale = new Sale;
        $sale->organization_id = $organizationId;
        $sale->branch_id = $branch->id;
        $sale->customer_id = $values['customer_id'];
        $sale->user_id = $actor->id;
        $sale->sale_reference = $saleReference;
        $sale->sale_date = $now;
        $sale->subtotal = Money::fromCents($totals['total']);
        $sale->total_amount = Money::fromCents($totals['total']);
        $sale->payment_method = $values['payment_method'];
        $sale->amount_paid = Money::fromCents($paid);
        $sale->change_amount = Money::fromCents($paid - $totals['total']);
        $sale->status = SaleStatus::Completed;
        $sale->save();

        // Lines in the order they were added to the cart; their batches in FEFO order.
        foreach ($values['lines'] as $line) {
            $medicine = $medicines[$line['medicine_id']];

            $item = new SaleItem;
            $item->sale_id = $sale->id;
            $item->medicine_id = $medicine->id;
            $item->quantity = $line['quantity'];
            $item->unit_price = $medicine->selling_price;   // the snapshot, from the locked row
            $item->line_total = Money::fromCents($totals['lines'][$medicine->id]);
            $item->save();

            foreach ($allocations[$medicine->id] as ['batch' => $batch, 'quantity' => $quantity]) {
                $allocation = new SaleItemBatch;
                $allocation->sale_item_id = $item->id;
                $allocation->medicine_batch_id = $batch->id;
                $allocation->quantity = $quantity;
                $allocation->save();

                // Never below 0: FEFO took at most what the locked batch holds (and the column is unsigned).
                $batch->quantity_remaining -= $quantity;
                $batch->save();

                $this->writeMovement($actor, $sale, $batch->id, $medicine->id, $quantity, $now);
            }
        }

        $receipt = new Receipt;
        $receipt->organization_id = $organizationId;
        $receipt->branch_id = $branch->id;
        $receipt->sale_id = $sale->id;
        $receipt->receipt_number = $receiptNumber;
        $receipt->issued_by = $actor->id;
        $receipt->issued_at = $now;
        $receipt->save();

        return $sale->setRelation('receipt', $receipt);
    }

    /**
     * Step 5: the cart's medicines FOR UPDATE in id order, keyed by id. Each must be this organization's, Active and
     * priced above 0.
     *
     * @param  list<array{medicine_id: int, quantity: int}>  $lines
     * @return Collection<int, Medicine>
     */
    private function lockMedicines(int $organizationId, array $lines): Collection
    {
        $ids = array_column($lines, 'medicine_id');

        $medicines = Medicine::forOrganization($organizationId)
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'name', 'strength', 'status', 'selling_price'])
            ->keyBy('id');

        if ($medicines->count() !== count($ids)) {
            throw new SaleRuleViolation(SaleFieldRules::MEDICINE_GONE_MESSAGE);
        }

        foreach ($medicines as $medicine) {
            if ($medicine->status !== RecordStatus::Active) {
                throw new SaleRuleViolation(SaleFieldRules::inactiveMedicineMessage($medicine));
            }

            if (Money::toCents($medicine->selling_price) === 0) {
                throw new SaleRuleViolation(SaleFieldRules::noPriceMessage($medicine));
            }
        }

        return $medicines;
    }

    /**
     * Line totals and the sale total in integer cents from the LOCKED prices. A total that does not fit DECIMAL(15,2) is
     * refused; checking each line with intdiv() first keeps every product and sum inside a 64-bit integer.
     *
     * @param  list<array{medicine_id: int, quantity: int}>  $lines
     * @param  Collection<int, Medicine>  $medicines
     * @return array{lines: array<int, int>, total: int}
     */
    private function totals(array $lines, Collection $medicines): array
    {
        $lineTotals = [];
        $total = 0;

        foreach ($lines as $line) {
            $price = Money::toCents($medicines[$line['medicine_id']]->selling_price);

            if ($line['quantity'] > intdiv(Money::MAX_CENTS, $price)) {
                throw new SaleRuleViolation(SaleFieldRules::TOTAL_TOO_LARGE_MESSAGE);
            }

            $lineTotals[$line['medicine_id']] = $line['quantity'] * $price;
            $total += $lineTotals[$line['medicine_id']];

            if ($total > Money::MAX_CENTS) {
                throw new SaleRuleViolation(SaleFieldRules::TOTAL_TOO_LARGE_MESSAGE);
            }
        }

        return ['lines' => $lineTotals, 'total' => $total];
    }

    /** One SALE / OUT movement for one batch the sale took: everything from the server and the locked rows. */
    private function writeMovement(User $actor, Sale $sale, int $batchId, int $medicineId, int $quantity, Carbon $now): void
    {
        $movement = new StockMovement;
        $movement->organization_id = $sale->organization_id;
        $movement->branch_id = $sale->branch_id;
        $movement->medicine_id = $medicineId;
        $movement->medicine_batch_id = $batchId;
        $movement->user_id = $actor->id;
        $movement->movement_type = MovementType::Sale;
        $movement->direction = MovementType::Sale->direction();
        $movement->quantity = $quantity;
        $movement->reference_type = StockMovement::REFERENCE_SALE;
        $movement->reference_id = $sale->id;
        $movement->reference_number = $sale->sale_reference;
        $movement->notes = StockMovement::SALE_NOTE;
        $movement->occurred_at = $now;
        $movement->save();
    }
}
