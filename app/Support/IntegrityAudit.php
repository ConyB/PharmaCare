<?php

namespace App\Support;

use App\Enums\MovementType;
use App\Enums\PrescriptionStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReferenceType;
use App\Models\StockMovement;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The read-only integrity audit (L20A, plan D29): the facts the writers promise about the stored data, checked over one
 * organization. One public method per check returns that check's problems, in a fixed order (by the record's id), as
 * texts holding only ids, reference numbers, statuses, movement types and counts: never a name, phone, email or amount.
 *
 * Every read is a plain query-builder read of the tables, never a model: a model refuses to load a row it considers
 * wrong (an unknown movement type throws on the enum cast), and the audit must see each row exactly as it is stored.
 * Each check is a fixed number of grouped queries that return ONLY the broken rows, so PHP never loops over healthy data.
 * Nothing here writes, locks or caches: `pharmacare:audit` runs it inside one read-only consistent snapshot, and the
 * concurrency script calls it between its rounds.
 *
 * Money is compared in SQL with DECIMAL arithmetic only (DECIMAL(15,2) columns, multiplied by INT quantities): exact, as
 * the project's "no floats" Money rule requires. No float function, no cast to DOUBLE, and no amount is read into PHP.
 *
 * Each fact is checked in ONE place (the "owner" in plan D29), so one broken row gives one problem where it can; a row
 * that truthfully breaks two facts (a SALE movement's quantity is both the sale's and the batch's) gives two.
 */
class IntegrityAudit
{
    /** The checks in the order the command prints them: name => method. */
    public const CHECKS = [
        'Batch ledger' => 'batchLedger',
        'Movements' => 'movements',
        'Sales' => 'sales',
        'Prescriptions' => 'prescriptions',
        'Purchases' => 'purchases',
        'Reference numbers' => 'referenceNumbers',
        'Organization links' => 'organizationLinks',
        'Settings' => 'settings',
    ];

    /**
     * The organization links checked by organizationLinks(): [child table, column, parent table]. Every foreign key from a
     * row that has an organization to a row that has one, except those another check owns: a movement's batch, branch and
     * medicine (movements), a sale's customer, user, items' medicines and batches and its receipt (sales), a sale's
     * prescription and a prescription's customer and medicines (prescriptions), and a batch's purchase line (purchases).
     * purchase_items has no organization of its own: its purchase's is used. users.role_id is not here: roles are global.
     */
    public const LINKS = [
        ['users', 'branch_id', 'branches'],
        ['medicines', 'medicine_category_id', 'medicine_categories'],
        ['purchases', 'branch_id', 'branches'],
        ['purchases', 'supplier_id', 'suppliers'],
        ['purchases', 'created_by', 'users'],
        ['purchases', 'received_by', 'users'],
        ['purchase_items', 'medicine_id', 'medicines'],
        ['medicine_batches', 'branch_id', 'branches'],
        ['medicine_batches', 'medicine_id', 'medicines'],
        ['medicine_batches', 'supplier_id', 'suppliers'],
        ['stock_movements', 'user_id', 'users'],
        ['sales', 'branch_id', 'branches'],
        ['sales', 'cancelled_by', 'users'],
        ['receipts', 'issued_by', 'users'],
        ['prescriptions', 'branch_id', 'branches'],
        ['prescriptions', 'created_by', 'users'],
    ];

    /**
     * Every check over one organization, keyed by check name in the CHECKS order.
     *
     * @return array<string, list<string>>
     */
    public function run(int $organizationId): array
    {
        $results = [];

        foreach (self::CHECKS as $name => $method) {
            $results[$name] = $this->{$method}($organizationId);
        }

        return $results;
    }

    /**
     * Every organization's id, in order.
     *
     * @return list<int>
     */
    public function organizationIds(): array
    {
        return DB::table('organizations')->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    /**
     * Check 1. Every batch agrees with its movements: its ONE creating movement (a PURCHASE_RECEIPT, or the ADJUSTMENT_IN
     * of Opening Stock) + every other IN - every OUT = quantity_remaining; quantity_remaining is never above
     * quantity_received; and the creating movement moved exactly quantity_received (receiving and Opening Stock both
     * create the batch with what they record). The sums are by the DIRECTION column, as the ledger pages and reports
     * show them; a type that disagrees with its direction is the movements check's problem. quantity_remaining is never
     * below 0: the column is unsigned.
     *
     * A batch made directly by a factory or a script has no creating movement and is reported. Only the concurrency
     * script passes $startingBalances (batch id => the balance it created the batch with): such a batch must have NO
     * creating movement and starts from that balance.
     *
     * @param  array<int, int>  $startingBalances
     * @return list<string>
     */
    public function batchLedger(int $organizationId, array $startingBalances = []): array
    {
        $problems = [];
        $ids = array_keys($startingBalances);

        // Ordinary batches: only the broken ones come back.
        $broken = $this->ledgerRows($organizationId)
            ->when($ids !== [], fn (Builder $query) => $query->whereIntegerNotInRaw('b.id', $ids))
            ->havingRaw('creating <> 1 OR total_in <> total_out + b.quantity_remaining OR b.quantity_remaining > b.quantity_received OR creating_quantity <> b.quantity_received')
            ->get();
        // The script's batches: few, and each starts from its own balance, so they are checked here.
        $started = $ids === [] ? collect() : $this->ledgerRows($organizationId)->whereIntegerInRaw('b.id', $ids)->get();

        foreach ($broken->concat($started) as $row) {
            $id = (int) $row->id;
            $start = $startingBalances[$id] ?? null;
            $creating = (int) $row->creating;
            $remaining = (int) $row->quantity_remaining;
            $received = (int) $row->quantity_received;

            if ($start === null && $creating !== 1) {
                $problems[] = [[0, $id, 0], "batch $id: ".self::count($creating, 'creating movement').', expected exactly one (a purchase receipt or Opening Stock)'];
            } elseif ($start !== null && $creating !== 0) {
                $problems[] = [[0, $id, 0], "batch $id: ".self::count($creating, 'creating movement').', expected none (it has a starting balance)'];
            } else {
                $balance = ($start ?? 0) + (int) $row->total_in - (int) $row->total_out;

                if ($balance !== $remaining) {
                    $problems[] = [[0, $id, 1], "batch $id: the movements give $balance, the batch holds $remaining"];
                }
                if ($start === null && (int) $row->creating_quantity !== $received) {
                    $problems[] = [[0, $id, 2], "batch $id: its creating movement moved {$row->creating_quantity}, the batch received $received"];
                }
            }

            if ($remaining > $received) {
                $problems[] = [[0, $id, 3], "batch $id: holds $remaining, more than the $received received"];
            }
        }

        return self::sorted($problems);
    }

    /**
     * Check 2. Every movement of the organization: it has a batch, and the batch's organization, branch and medicine are
     * its own; it moved at least one unit; its type is known and its direction is that type's (MovementType::direction());
     * it refers to what its writer records (a PURCHASE_RECEIPT to the purchase it received, a SALE or SALE_CANCELLED to
     * the sale, an adjustment to no row but its ADJ- number); and a referenced purchase or sale is of the movement's own
     * organization and branch, with the number the movement copied.
     *
     * @return list<string>
     */
    public function movements(int $organizationId): array
    {
        // The CASE lists are built from MovementType, so a new type is checked as soon as it exists. They are code
        // constants (enum values), never input, so they are written into the SQL.
        $known = self::sqlList(array_map(fn (MovementType $type): string => $type->value, MovementType::cases()));
        $direction = 'CASE m.movement_type';
        $referenceType = 'CASE m.movement_type';
        $referenceId = 'CASE m.movement_type';
        foreach (MovementType::cases() as $type) {
            [$expectedType, $idRequired] = self::expectedReference($type);
            $direction .= " WHEN '{$type->value}' THEN '{$type->direction()->value}'";
            $referenceType .= " WHEN '{$type->value}' THEN '$expectedType'";
            $referenceId .= " WHEN '{$type->value}' THEN ".($idRequired ? 1 : 0);
        }
        $direction .= ' END';
        $referenceType .= ' END';
        $referenceId .= ' END';

        $referenceOk = "(m.movement_type IN ($known) AND m.reference_type <=> $referenceType AND (m.reference_id IS NOT NULL) = $referenceId)";
        $referencesRow = "($referenceOk AND m.reference_type IN ('".StockMovement::REFERENCE_PURCHASE."', '".StockMovement::REFERENCE_SALE."'))";
        $rowOwned = '(COALESCE(p.organization_id, s.organization_id) <=> m.organization_id AND COALESCE(p.branch_id, s.branch_id) <=> m.branch_id)';

        $rows = DB::table('stock_movements as m')
            ->leftJoin('medicine_batches as b', 'b.id', '=', 'm.medicine_batch_id')
            ->leftJoin('purchases as p', fn ($join) => $join->on('p.id', '=', 'm.reference_id')->where('m.reference_type', '=', StockMovement::REFERENCE_PURCHASE))
            ->leftJoin('sales as s', fn ($join) => $join->on('s.id', '=', 'm.reference_id')->where('m.reference_type', '=', StockMovement::REFERENCE_SALE))
            ->where('m.organization_id', $organizationId)
            ->select('m.id', 'm.medicine_batch_id', 'm.movement_type', 'm.direction', 'm.reference_type', 'm.reference_id', 'm.reference_number')
            ->selectRaw('COALESCE(p.purchase_reference, s.sale_reference) AS referenced_number')
            ->selectRaw('(m.medicine_batch_id IS NULL) AS no_batch')
            ->selectRaw('(m.medicine_batch_id IS NOT NULL AND NOT (b.organization_id <=> m.organization_id AND b.branch_id <=> m.branch_id AND b.medicine_id <=> m.medicine_id)) AS not_batch_owner')
            ->selectRaw('(m.quantity = 0) AS zero_quantity')
            ->selectRaw("(m.movement_type NOT IN ($known)) AS unknown_type")
            ->selectRaw("(m.movement_type IN ($known) AND NOT (m.direction <=> $direction)) AS wrong_direction")
            ->selectRaw("(m.movement_type IN ($known) AND NOT $referenceOk) AS wrong_reference")
            ->selectRaw("($referencesRow AND NOT $rowOwned) AS referenced_elsewhere")
            ->selectRaw("($referencesRow AND $rowOwned AND NOT (CAST(m.reference_number AS BINARY) <=> CAST(COALESCE(p.purchase_reference, s.sale_reference) AS BINARY))) AS wrong_number");

        $problems = [];

        foreach ($this->flagged($rows, ['no_batch', 'not_batch_owner', 'zero_quantity', 'unknown_type', 'wrong_direction', 'wrong_reference', 'referenced_elsewhere', 'wrong_number'], 'id') as $row) {
            $id = (int) $row->id;
            $type = MovementType::tryFrom($row->movement_type);
            $referenced = strtolower((string) $row->reference_type).' '.$row->reference_id;

            if ($row->no_batch) {
                $problems[] = [[0, $id, 0], "movement $id: has no batch"];
            }
            if ($row->not_batch_owner) {
                $problems[] = [[0, $id, 1], "movement $id: its organization, branch or medicine is not its batch {$row->medicine_batch_id}'s"];
            }
            if ($row->zero_quantity) {
                $problems[] = [[0, $id, 2], "movement $id: quantity is 0"];
            }
            if ($row->unknown_type) {
                $problems[] = [[0, $id, 3], "movement $id: unknown type {$row->movement_type}"];
            }
            if ($row->wrong_direction) {
                $problems[] = [[0, $id, 4], "movement $id: {$type->value} must be {$type->direction()->value}, it is {$row->direction}"];
            }
            if ($row->wrong_reference) {
                [$expectedType, $idRequired] = self::expectedReference($type);
                $problems[] = [[0, $id, 5], "movement $id: {$type->value} must refer to $expectedType (reference id ".($idRequired ? 'required' : 'empty').'), it refers to '
                    .($row->reference_type ?? 'nothing').' (reference id '.($row->reference_id ?? 'empty').')'];
            }
            if ($row->referenced_elsewhere) {
                $problems[] = [[0, $id, 6], "movement $id: refers to $referenced, which is not a ".strtolower($row->reference_type).' of its organization and branch'];
            }
            if ($row->wrong_number) {
                $problems[] = [[0, $id, 7], "movement $id: reference number ".($row->reference_number ?? '(none)')." is not $referenced's number {$row->referenced_number}"];
            }
        }

        return self::sorted($problems);
    }

    /**
     * Check 3. Every sale agrees with itself (plans D20 and D21): each item's allocations add up to its quantity; for
     * each batch the sale took, ONE SALE movement per allocation with the same units; a Completed sale has no
     * SALE_CANCELLED movement, a Cancelled one gives every batch back exactly what it took; exactly one receipt, of the
     * sale's organization and branch, void exactly when the sale is Cancelled; every batch in the sale's branch and of
     * the item's medicine; its
     * items' medicines, its customer and its user of its organization; and its money (subtotal = total = the sum of the
     * line totals, each line total = quantity x unit price, change = paid - total, a Mobile Money sale paid exactly its
     * total), as SaleCheckoutService::totals() computes it in integer cents. sales.status cannot hold anything but
     * Completed or Cancelled: the CHECK constraint sales_cancellation_check refuses it.
     *
     * @return list<string>
     */
    public function sales(int $organizationId): array
    {
        $problems = [];

        // Sale by sale: receipt, customer, user and money. The line totals are summed over this organization's sales only.
        $lineTotals = DB::table('sale_items as si')->join('sales as ls', 'ls.id', '=', 'si.sale_id')->where('ls.organization_id', $organizationId)
            ->groupBy('si.sale_id')->select('si.sale_id')->selectRaw('SUM(si.line_total) AS lines_total');
        $sales = DB::table('sales as s')
            ->leftJoin('receipts as r', 'r.sale_id', '=', 's.id')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
            ->leftJoin('users as u', 'u.id', '=', 's.user_id')
            ->leftJoinSub($lineTotals, 'l', 'l.sale_id', '=', 's.id')
            ->where('s.organization_id', $organizationId)
            ->select('s.id', 's.sale_reference', 's.customer_id', 's.user_id', 'r.receipt_number')
            ->selectRaw('(r.id IS NULL) AS no_receipt')
            ->selectRaw('(r.id IS NOT NULL AND NOT (r.organization_id <=> s.organization_id AND r.branch_id <=> s.branch_id)) AS receipt_elsewhere')
            ->selectRaw("(s.status = 'Completed' AND r.voided_at IS NOT NULL) AS completed_void")
            ->selectRaw("(s.status = 'Cancelled' AND r.id IS NOT NULL AND r.voided_at IS NULL) AS cancelled_not_void")
            ->selectRaw('(s.customer_id IS NOT NULL AND NOT (c.organization_id <=> s.organization_id)) AS foreign_customer')
            ->selectRaw('NOT (u.organization_id <=> s.organization_id) AS foreign_user')
            ->selectRaw('(s.subtotal <> s.total_amount) AS subtotal_not_total')
            ->selectRaw('(s.total_amount <> COALESCE(l.lines_total, 0)) AS total_not_lines')
            ->selectRaw('(s.change_amount <> s.amount_paid - s.total_amount) AS wrong_change')
            ->selectRaw("(s.payment_method = 'Mobile Money' AND s.amount_paid <> s.total_amount) AS mobile_not_exact");

        foreach ($this->flagged($sales, ['no_receipt', 'receipt_elsewhere', 'completed_void', 'cancelled_not_void', 'foreign_customer', 'foreign_user', 'subtotal_not_total', 'total_not_lines', 'wrong_change', 'mobile_not_exact'], 'id') as $row) {
            $id = (int) $row->id;
            $sale = $row->sale_reference;
            $texts = [
                'no_receipt' => "sale $sale: no receipt",
                'receipt_elsewhere' => "receipt {$row->receipt_number}: its organization or branch is not sale {$sale}'s",
                'completed_void' => "sale $sale: Completed, but receipt {$row->receipt_number} is void",
                'cancelled_not_void' => "sale $sale: Cancelled, but receipt {$row->receipt_number} is not void",
                'foreign_customer' => "sale $sale: customer {$row->customer_id} belongs to another organization",
                'foreign_user' => "sale $sale: user {$row->user_id} belongs to another organization",
                'subtotal_not_total' => "sale $sale: the subtotal is not the total",
                'total_not_lines' => "sale $sale: the total is not the sum of its line totals",
                'wrong_change' => "sale $sale: the change is not amount paid - total",
                'mobile_not_exact' => "sale $sale: a Mobile Money sale must be paid exactly its total",
            ];
            foreach (array_keys($texts) as $position => $flag) {
                if ($row->{$flag}) {
                    $problems[] = [[$id, 0, $position], $texts[$flag]];
                }
            }
        }

        // Item by item: allocations, the medicine's organization, the line total.
        $allocated = DB::table('sale_item_batches as sib')->join('sale_items as ai', 'ai.id', '=', 'sib.sale_item_id')->join('sales as asale', 'asale.id', '=', 'ai.sale_id')
            ->where('asale.organization_id', $organizationId)->groupBy('sib.sale_item_id')->select('sib.sale_item_id')->selectRaw('SUM(sib.quantity) AS allocated');
        $items = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->join('medicines as md', 'md.id', '=', 'si.medicine_id')
            ->leftJoinSub($allocated, 'a', 'a.sale_item_id', '=', 'si.id')
            ->where('s.organization_id', $organizationId)
            ->select('si.id', 'si.sale_id', 's.sale_reference', 'si.medicine_id', 'si.quantity')
            ->selectRaw('COALESCE(a.allocated, 0) AS allocated')
            ->selectRaw('(COALESCE(a.allocated, 0) <> si.quantity) AS allocations_off')
            ->selectRaw('(md.organization_id <> s.organization_id) AS foreign_medicine')
            ->selectRaw('(si.line_total <> si.quantity * si.unit_price) AS wrong_line_total');

        foreach ($this->flagged($items, ['allocations_off', 'foreign_medicine', 'wrong_line_total'], 'id') as $row) {
            $key = [(int) $row->sale_id, 1, (int) $row->id];
            $item = "sale {$row->sale_reference} item {$row->id}";
            if ($row->allocations_off) {
                $problems[] = [$key, "$item: the allocations add up to {$row->allocated}, the item sold {$row->quantity}"];
            }
            if ($row->foreign_medicine) {
                $problems[] = [$key, "$item: medicine {$row->medicine_id} belongs to another organization"];
            }
            if ($row->wrong_line_total) {
                $problems[] = [$key, "$item: the line total is not quantity x unit price"];
            }
        }

        // Batch by batch: the allocations against the SALE and SALE_CANCELLED movements, in one grouped pass. A movement
        // without a batch is the movements check's problem.
        $allocations = DB::table('sale_item_batches as sib')
            ->join('sale_items as si', 'si.id', '=', 'sib.sale_item_id')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->where('s.organization_id', $organizationId)
            ->selectRaw('si.sale_id, sib.medicine_batch_id, sib.quantity AS allocated, 1 AS allocations, 0 AS sold, 0 AS sold_movements, 0 AS returned, 0 AS returned_movements');
        $saleMovements = DB::table('stock_movements as m')
            ->where('m.organization_id', $organizationId)
            ->where('m.reference_type', StockMovement::REFERENCE_SALE)
            ->whereIn('m.movement_type', [MovementType::Sale->value, MovementType::SaleCancelled->value])
            ->whereNotNull('m.medicine_batch_id')
            ->whereNotNull('m.reference_id')
            ->selectRaw('m.reference_id AS sale_id, m.medicine_batch_id, 0, 0, '
                ."CASE WHEN m.movement_type = 'SALE' THEN m.quantity ELSE 0 END, (m.movement_type = 'SALE'), "
                ."CASE WHEN m.movement_type = 'SALE_CANCELLED' THEN m.quantity ELSE 0 END, (m.movement_type = 'SALE_CANCELLED')");
        $perBatch = DB::query()->fromSub($allocations->unionAll($saleMovements), 'x')
            ->join('sales as s', 's.id', '=', 'x.sale_id')
            ->where('s.organization_id', $organizationId)
            ->groupBy('x.sale_id', 'x.medicine_batch_id', 's.sale_reference', 's.status')
            ->select('x.sale_id', 'x.medicine_batch_id', 's.sale_reference', 's.status')
            ->selectRaw('SUM(x.allocated) AS allocated, SUM(x.allocations) AS allocations, SUM(x.sold) AS sold, SUM(x.sold_movements) AS sold_movements, SUM(x.returned) AS returned, SUM(x.returned_movements) AS returned_movements')
            ->havingRaw("sold_movements <> allocations OR sold <> allocated OR (s.status = 'Completed' AND returned_movements > 0) OR (s.status = 'Cancelled' AND (returned_movements <> allocations OR returned <> allocated))")
            ->orderBy('x.sale_id')->orderBy('x.medicine_batch_id')
            ->get();

        foreach ($perBatch as $row) {
            $key = [(int) $row->sale_id, 2, (int) $row->medicine_batch_id];
            $took = "the allocations took {$row->allocated} in {$row->allocations}";
            if ((int) $row->sold_movements !== (int) $row->allocations || (int) $row->sold !== (int) $row->allocated) {
                $problems[] = [$key, "sale {$row->sale_reference}: batch {$row->medicine_batch_id} has ".self::count((int) $row->sold_movements, 'SALE movement').' for '.self::count((int) $row->sold, 'unit').", $took"];
            }
            if ($row->status === 'Completed' && (int) $row->returned_movements > 0) {
                $problems[] = [$key, "sale {$row->sale_reference} (Completed): batch {$row->medicine_batch_id} has ".self::count((int) $row->returned_movements, 'SALE_CANCELLED movement')];
            }
            if ($row->status === 'Cancelled' && ((int) $row->returned_movements !== (int) $row->allocations || (int) $row->returned !== (int) $row->allocated)) {
                $problems[] = [$key, "sale {$row->sale_reference} (Cancelled): batch {$row->medicine_batch_id} was given back {$row->returned} in ".self::count((int) $row->returned_movements, 'SALE_CANCELLED movement').", $took"];
            }
        }

        // Each allocated batch is in the sale's branch (branch ids are unique across organizations, so this covers another
        // organization too) and of the item's medicine (FEFO only takes batches of the medicine sold).
        $allocated = DB::table('sale_item_batches as sib')
            ->join('sale_items as si', 'si.id', '=', 'sib.sale_item_id')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->join('medicine_batches as b', 'b.id', '=', 'sib.medicine_batch_id')
            ->where('s.organization_id', $organizationId)
            ->where(fn (Builder $query) => $query->whereColumn('b.branch_id', '<>', 's.branch_id')->orWhereColumn('b.medicine_id', '<>', 'si.medicine_id'))
            ->orderBy('s.id')->orderBy('si.id')->orderBy('b.id')
            ->get(['s.id', 's.sale_reference', 'si.id as item_id', 'b.id as batch_id', 'b.branch_id', 's.branch_id as sale_branch_id', 'b.medicine_id', 'si.medicine_id as item_medicine_id']);

        foreach ($allocated as $row) {
            if ((int) $row->branch_id !== (int) $row->sale_branch_id) {
                $problems[] = [[(int) $row->id, 3, (int) $row->batch_id], "sale {$row->sale_reference}: batch {$row->batch_id} is in another branch"];
            }
            if ((int) $row->medicine_id !== (int) $row->item_medicine_id) {
                $problems[] = [[(int) $row->id, 4, (int) $row->batch_id], "sale {$row->sale_reference} item {$row->item_id}: batch {$row->batch_id} is not of the item's medicine"];
            }
        }

        return self::sorted($problems);
    }

    /**
     * Check 4. Every prescription against its sales (plan D23): a Dispensed prescription has exactly one Completed sale,
     * any other status none; that sale is for the prescription's customer and sells exactly its items (medicine and
     * quantity); a dispensing sale (Completed or Cancelled) dispenses a prescription of its own organization and branch;
     * a prescription's customer and medicines are of its organization. After a cancellation the prescription is Pending
     * again and may legally be edited, so only the Completed sale is compared with it.
     *
     * @return list<string>
     */
    public function prescriptions(int $organizationId): array
    {
        $problems = [];
        $statuses = self::sqlList(array_map(fn (PrescriptionStatus $status): string => $status->value, PrescriptionStatus::cases()));

        $counted = DB::table('prescriptions as p')
            ->leftJoin('sales as s', fn ($join) => $join->on('s.prescription_id', '=', 'p.id')->where('s.status', '=', 'Completed'))
            ->where('p.organization_id', $organizationId)
            ->groupBy('p.id', 'p.prescription_reference', 'p.status')
            ->select('p.id', 'p.prescription_reference', 'p.status')
            ->selectRaw('COUNT(s.id) AS completed_sales')
            ->havingRaw("completed_sales <> (p.status = 'Dispensed') OR p.status NOT IN ($statuses)")
            ->orderBy('p.id')
            ->get();
        $countedIds = [];

        foreach ($counted as $row) {
            $countedIds[] = (int) $row->id;
            $problems[] = PrescriptionStatus::tryFrom($row->status) === null
                ? [[0, (int) $row->id, 0], "prescription {$row->prescription_reference}: unknown status {$row->status}"]
                : [[0, (int) $row->id, 0], "prescription {$row->prescription_reference}: {$row->status} with ".self::count((int) $row->completed_sales, 'Completed sale')];
        }

        // The one Completed sale of each remaining prescription: its customer, then its items.
        $customers = DB::table('prescriptions as p')
            ->join('sales as s', fn ($join) => $join->on('s.prescription_id', '=', 'p.id')->where('s.status', '=', 'Completed'))
            ->where('p.organization_id', $organizationId)
            ->whereRaw('NOT (s.customer_id <=> p.customer_id)')
            ->orderBy('p.id')
            ->get(['p.id', 'p.prescription_reference', 's.sale_reference']);

        foreach ($customers->whereNotIn('id', $countedIds) as $row) {
            $problems[] = [[0, (int) $row->id, 1], "prescription {$row->prescription_reference}: its dispensing sale {$row->sale_reference} is for another customer"];
        }

        $prescribed = DB::table('prescription_items as pi')
            ->join('prescriptions as p', 'p.id', '=', 'pi.prescription_id')
            ->join('sales as s', fn ($join) => $join->on('s.prescription_id', '=', 'p.id')->where('s.status', '=', 'Completed'))
            ->where('p.organization_id', $organizationId)
            ->selectRaw('p.id AS prescription_id, p.prescription_reference, s.sale_reference, pi.medicine_id, pi.quantity AS prescribed, 0 AS sold');
        $sold = DB::table('sale_items as si')
            ->join('sales as s', fn ($join) => $join->on('s.id', '=', 'si.sale_id')->where('s.status', '=', 'Completed'))
            ->join('prescriptions as p', 'p.id', '=', 's.prescription_id')
            ->where('p.organization_id', $organizationId)
            ->selectRaw('p.id, p.prescription_reference, s.sale_reference, si.medicine_id, 0, si.quantity');
        $items = DB::query()->fromSub($prescribed->unionAll($sold), 'x')
            ->groupBy('x.prescription_id', 'x.prescription_reference', 'x.sale_reference', 'x.medicine_id')
            ->select('x.prescription_id', 'x.prescription_reference', 'x.sale_reference')
            ->selectRaw('SUM(x.prescribed) AS prescribed, SUM(x.sold) AS sold')
            ->havingRaw('prescribed <> sold')
            ->orderBy('x.prescription_id')
            ->get()
            ->unique('prescription_id');

        foreach ($items->whereNotIn('prescription_id', $countedIds) as $row) {
            $problems[] = [[0, (int) $row->prescription_id, 2], "prescription {$row->prescription_reference}: its dispensing sale {$row->sale_reference} does not sell exactly its items"];
        }

        // Seen from the sale's side: a dispensing sale of this organization whose prescription is of another organization or branch.
        $elsewhere = DB::table('sales as s')
            ->join('prescriptions as p', 'p.id', '=', 's.prescription_id')
            ->where('s.organization_id', $organizationId)
            ->whereRaw('NOT (p.organization_id <=> s.organization_id AND p.branch_id <=> s.branch_id)')
            ->orderBy('s.id')
            ->get(['s.id', 's.sale_reference', 'p.prescription_reference']);

        foreach ($elsewhere as $row) {
            $problems[] = [[1, (int) $row->id, 0], "sale {$row->sale_reference}: dispenses prescription {$row->prescription_reference} of another organization or branch"];
        }

        $foreignCustomers = DB::table('prescriptions as p')
            ->join('customers as c', 'c.id', '=', 'p.customer_id')
            ->where('p.organization_id', $organizationId)
            ->whereColumn('c.organization_id', '<>', 'p.organization_id')
            ->orderBy('p.id')
            ->get(['p.id', 'p.prescription_reference', 'p.customer_id']);

        foreach ($foreignCustomers as $row) {
            $problems[] = [[0, (int) $row->id, 3], "prescription {$row->prescription_reference}: customer {$row->customer_id} belongs to another organization"];
        }

        $foreignMedicines = DB::table('prescription_items as pi')
            ->join('prescriptions as p', 'p.id', '=', 'pi.prescription_id')
            ->join('medicines as md', 'md.id', '=', 'pi.medicine_id')
            ->where('p.organization_id', $organizationId)
            ->whereColumn('md.organization_id', '<>', 'p.organization_id')
            ->orderBy('p.id')->orderBy('pi.id')
            ->get(['p.id', 'p.prescription_reference', 'pi.medicine_id']);

        foreach ($foreignMedicines as $row) {
            $problems[] = [[0, (int) $row->id, 4], "prescription {$row->prescription_reference}: medicine {$row->medicine_id} belongs to another organization"];
        }

        return self::sorted($problems);
    }

    /**
     * Check 5. Every purchase against what receiving writes (PurchaseService::receive()): a Received purchase's item
     * received exactly what it ordered, in its batches; quantity_received is that quantity (0 for a Draft or Cancelled
     * purchase); each batch of a purchase line is of the purchase's organization and branch, the line's medicine, the
     * purchase's supplier and the line's unit cost, and has ONE PURCHASE_RECEIPT movement, for that purchase; a Draft or
     * Cancelled purchase has no batch; received_by and received_at are set exactly when the purchase is Received; a
     * PURCHASE_RECEIPT movement is only on a batch of a purchase line. And its money, as PurchaseFieldRules::calculate()
     * computes it in integer cents: each line_total = quantity_ordered x unit_cost, subtotal = total_amount = the sum of
     * the line totals.
     *
     * Not checked: received_date against the date of received_at. receive() reads today before now, so a receive that
     * crosses midnight stores two different dates legally (finding F2).
     *
     * @return list<string>
     */
    public function purchases(int $organizationId): array
    {
        $problems = [];
        $statuses = self::sqlList(array_map(fn (PurchaseStatus $status): string => $status->value, PurchaseStatus::cases()));

        // Purchase by purchase: status, received_by / received_at, totals.
        $lineTotals = DB::table('purchase_items as pi')->join('purchases as lp', 'lp.id', '=', 'pi.purchase_id')->where('lp.organization_id', $organizationId)
            ->groupBy('pi.purchase_id')->select('pi.purchase_id')->selectRaw('SUM(pi.line_total) AS lines_total');
        $purchases = DB::table('purchases as p')
            ->leftJoinSub($lineTotals, 'l', 'l.purchase_id', '=', 'p.id')
            ->where('p.organization_id', $organizationId)
            ->select('p.id', 'p.purchase_reference', 'p.status')
            ->selectRaw("(p.status NOT IN ($statuses)) AS unknown_status")
            ->selectRaw("(p.status = 'Received' AND (p.received_by IS NULL OR p.received_at IS NULL)) AS receiver_missing")
            ->selectRaw("(p.status IN ('Draft', 'Cancelled') AND (p.received_by IS NOT NULL OR p.received_at IS NOT NULL)) AS receiver_set")
            ->selectRaw('(p.subtotal <> p.total_amount) AS subtotal_not_total')
            ->selectRaw('(p.total_amount <> COALESCE(l.lines_total, 0)) AS total_not_lines');

        foreach ($this->flagged($purchases, ['unknown_status', 'receiver_missing', 'receiver_set', 'subtotal_not_total', 'total_not_lines'], 'id') as $row) {
            $purchase = "purchase {$row->purchase_reference}";
            $texts = [
                'unknown_status' => "$purchase: unknown status {$row->status}",
                'receiver_missing' => "$purchase: Received with received_by or received_at missing",
                'receiver_set' => "$purchase: {$row->status} with received_by or received_at set",
                'subtotal_not_total' => "$purchase: the subtotal is not the total",
                'total_not_lines' => "$purchase: the total is not the sum of its line totals",
            ];
            foreach (array_keys($texts) as $position => $flag) {
                if ($row->{$flag}) {
                    $problems[] = [[(int) $row->id, 0, $position], $texts[$flag]];
                }
            }
        }

        // Line by line: the batches' units, quantity_received, the line total.
        $lines = DB::table('purchase_items as pi')
            ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
            ->leftJoin('medicine_batches as b', 'b.purchase_item_id', '=', 'pi.id')
            ->where('p.organization_id', $organizationId)
            ->groupBy('pi.id', 'p.id', 'p.purchase_reference', 'p.status', 'pi.quantity_ordered', 'pi.quantity_received', 'pi.unit_cost', 'pi.line_total')
            ->select('pi.id', 'p.id as purchase_id', 'p.purchase_reference', 'p.status', 'pi.quantity_ordered', 'pi.quantity_received')
            ->selectRaw('COALESCE(SUM(b.quantity_received), 0) AS batches_received')
            ->selectRaw("CASE WHEN p.status = 'Received' THEN pi.quantity_ordered ELSE 0 END AS expected_received")
            ->selectRaw('(pi.line_total <> pi.quantity_ordered * pi.unit_cost) AS wrong_line_total')
            ->havingRaw("(p.status = 'Received' AND batches_received <> pi.quantity_ordered) OR pi.quantity_received <> expected_received OR wrong_line_total")
            ->orderBy('pi.id')
            ->get();

        foreach ($lines as $row) {
            $key = [(int) $row->purchase_id, 1, (int) $row->id];
            $item = "purchase {$row->purchase_reference} item {$row->id}";
            if ($row->status === 'Received' && (int) $row->batches_received !== (int) $row->quantity_ordered) {
                $problems[] = [$key, "$item: its batches received {$row->batches_received}, it ordered {$row->quantity_ordered}"];
            }
            if ((int) $row->quantity_received !== (int) $row->expected_received) {
                $problems[] = [$key, "$item: quantity_received is {$row->quantity_received}, expected {$row->expected_received}"];
            }
            if ($row->wrong_line_total) {
                $problems[] = [$key, "$item: the line total is not quantity x unit cost"];
            }
        }

        // Batch by batch (the batch's organization: it is the row that points at the line).
        $receipts = DB::table('stock_movements as m')
            ->join('medicine_batches as rb', 'rb.id', '=', 'm.medicine_batch_id')
            ->join('purchase_items as rpi', 'rpi.id', '=', 'rb.purchase_item_id')
            ->where('rb.organization_id', $organizationId)
            ->where('m.movement_type', MovementType::PurchaseReceipt->value)
            ->groupBy('m.medicine_batch_id')
            ->select('m.medicine_batch_id')
            ->selectRaw('COUNT(*) AS receipt_movements')
            ->selectRaw("SUM(m.reference_type <=> '".StockMovement::REFERENCE_PURCHASE."' AND m.reference_id <=> rpi.purchase_id) AS for_this_purchase");
        $batches = DB::table('medicine_batches as b')
            ->join('purchase_items as pi', 'pi.id', '=', 'b.purchase_item_id')
            ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
            ->leftJoinSub($receipts, 'r', 'r.medicine_batch_id', '=', 'b.id')
            ->where('b.organization_id', $organizationId)
            ->select('b.id', 'p.id as purchase_id', 'p.purchase_reference', 'p.status')
            ->selectRaw('COALESCE(r.receipt_movements, 0) AS receipt_movements')
            ->selectRaw('NOT (b.organization_id <=> p.organization_id AND b.branch_id <=> p.branch_id) AS not_purchase_place')
            ->selectRaw('(b.medicine_id <> pi.medicine_id) AS not_item_medicine')
            ->selectRaw('NOT (b.supplier_id <=> p.supplier_id) AS not_purchase_supplier')
            ->selectRaw('(b.purchase_cost <> pi.unit_cost) AS not_item_cost')
            ->selectRaw("(p.status <> 'Received') AS not_received")
            ->selectRaw('(COALESCE(r.receipt_movements, 0) <> 1) AS receipt_count_off')
            ->selectRaw('(r.receipt_movements = 1 AND r.for_this_purchase = 0) AS receipt_elsewhere');

        foreach ($this->flagged($batches, ['not_purchase_place', 'not_item_medicine', 'not_purchase_supplier', 'not_item_cost', 'not_received', 'receipt_count_off', 'receipt_elsewhere'], 'id') as $row) {
            $batch = "batch {$row->id} of purchase {$row->purchase_reference}";
            $texts = [
                'not_purchase_place' => "$batch: its organization or branch is not the purchase's",
                'not_item_medicine' => "$batch: its medicine is not the item's",
                'not_purchase_supplier' => "$batch: its supplier is not the purchase's",
                'not_item_cost' => "$batch: its cost is not the item's unit cost",
                'not_received' => "purchase {$row->purchase_reference}: {$row->status} but has batch {$row->id}",
                'receipt_count_off' => "$batch: ".self::count((int) $row->receipt_movements, 'PURCHASE_RECEIPT movement').', expected exactly one',
                'receipt_elsewhere' => "$batch: its PURCHASE_RECEIPT movement refers to another purchase",
            ];
            foreach (array_keys($texts) as $position => $flag) {
                if ($row->{$flag}) {
                    $problems[] = [[(int) $row->purchase_id, 2, (int) $row->id * 10 + $position], $texts[$flag]];
                }
            }
        }

        // A PURCHASE_RECEIPT on a batch that no purchase line made (Opening Stock, or a batch made directly).
        $orphans = DB::table('medicine_batches as b')
            ->join('stock_movements as m', 'm.medicine_batch_id', '=', 'b.id')
            ->where('b.organization_id', $organizationId)
            ->whereNull('b.purchase_item_id')
            ->where('m.movement_type', MovementType::PurchaseReceipt->value)
            ->orderBy('b.id')
            ->distinct()
            ->pluck('b.id');

        foreach ($orphans as $batchId) {
            $problems[] = [[PHP_INT_MAX, (int) $batchId, 0], "batch $batchId: a PURCHASE_RECEIPT movement but no purchase line"];
        }

        return self::sorted($problems);
    }

    /**
     * Check 6. Every reference number has its prefix's form, PREFIX-YYYY-NNNNNN, letter case included:
     * ReferenceNumberService::next() reads the year's highest number with a case-insensitive LIKE and refuses to go on
     * from a malformed one, so one bad number would stop every new purchase, sale, receipt, prescription or adjustment
     * of the organization. Duplicates are checked for ADJ only: PUR, SAL, RCP and PRE have unique indexes per
     * organization (purchases, sales_reference_unique, receipts_number_unique, prescriptions_reference_unique), so the
     * database can never hold a duplicate of those; stock_movements.reference_number has no unique index.
     *
     * @return list<string>
     */
    public function referenceNumbers(int $organizationId): array
    {
        $problems = [];

        foreach (ReferenceType::cases() as $position => $type) {
            $column = $type->column();
            $rows = DB::table($type->table())
                ->where('organization_id', $organizationId)
                ->when($type === ReferenceType::Adjustment, fn (Builder $query) => $query->where('reference_type', StockMovement::REFERENCE_ADJUSTMENT))
                ->where(fn (Builder $query) => $query->whereNull($column)->orWhereRaw("NOT REGEXP_LIKE($column, ?, 'c')", ['^'.$type->prefix().'-[0-9]{4}-[0-9]{6}$']))
                ->orderBy('id')
                ->get(['id', $column.' as reference']);

            foreach ($rows as $row) {
                $problems[] = [[$position, (int) $row->id, 0], $type->table()." {$row->id}: reference ".($row->reference ?? '(none)').' is not in the form '.$type->prefix().'-YYYY-NNNNNN'];
            }
        }

        $duplicates = DB::table('stock_movements')
            ->where('organization_id', $organizationId)
            ->where('reference_type', StockMovement::REFERENCE_ADJUSTMENT)
            ->whereNotNull('reference_number')
            ->groupBy('reference_number')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('reference_number')
            ->selectRaw('reference_number, COUNT(*) AS movements, MIN(id) AS first_id')
            ->get();

        foreach ($duplicates as $row) {
            $problems[] = [[count(ReferenceType::cases()), (int) $row->first_id, 0], "duplicate ADJ number {$row->reference_number} ({$row->movements} movements)"];
        }

        return self::sorted($problems);
    }

    /**
     * Check 7. No row points at a row of another organization (the LINKS list). The restrictive foreign keys make sure
     * the parent exists; only this check makes sure it is the same organization's. A problem is reported under the
     * organization of the row that points.
     *
     * @return list<string>
     */
    public function organizationLinks(int $organizationId): array
    {
        $query = null;

        foreach (self::LINKS as $position => [$child, $column, $parent]) {
            // purchase_items has no organization_id: its purchase's is the line's organization.
            $owner = $child === 'purchase_items' ? 'o' : 'c';
            $link = DB::table("$child as c")
                ->join("$parent as p", 'p.id', '=', "c.$column")
                ->when($child === 'purchase_items', fn (Builder $q) => $q->join('purchases as o', 'o.id', '=', 'c.purchase_id'))
                ->where("$owner.organization_id", $organizationId)
                ->whereColumn('p.organization_id', '<>', "$owner.organization_id")
                ->selectRaw("$position AS link, c.id, c.$column AS parent_id");
            $query = $query === null ? $link : $query->unionAll($link);
        }

        $rows = DB::query()->fromSub($query, 'links')->orderBy('link')->orderBy('id')->get();
        $problems = [];

        foreach ($rows as $row) {
            [$child, $column] = self::LINKS[(int) $row->link];
            $problems[] = [[(int) $row->link, (int) $row->id, 0], "$child {$row->id}: $column {$row->parent_id} belongs to another organization"];
        }

        return self::sorted($problems);
    }

    /**
     * Check 8. The organization has its settings row (organization_id is unique, so never two), and a logo path, when
     * there is one, is inside the organization's own folder logos/<id>/ with no "..". Whether the file is on the disk is
     * not checked here: the disk is the L21 bucket question, and Brand::logoUrl() already logs a missing file.
     *
     * @return list<string>
     */
    public function settings(int $organizationId): array
    {
        $settings = DB::table('system_settings')->where('organization_id', $organizationId)->first(['logo_path']);

        if ($settings === null) {
            return ['no system_settings row'];
        }

        $folder = 'logos/'.$organizationId.'/';
        $path = $settings->logo_path;

        if ($path !== null && (! str_starts_with($path, $folder) || str_contains($path, '..'))) {
            return ["the logo path is not inside $folder"];
        }

        return [];
    }

    /**
     * Per batch: its quantities, the units its movements moved IN and OUT, how many creating movements it has and how
     * many units they moved. Opening Stock is the ADJUSTMENT_IN whose notes are exactly "Opening Stock" or start
     * "Opening Stock: " (StockAdjustmentFieldRules::openingStockNotes(); there is no reason column), compared byte for
     * byte: an ordinary Adjustment In's notes start with its own reason.
     */
    private function ledgerRows(int $organizationId): Builder
    {
        $creating = "(m.movement_type = 'PURCHASE_RECEIPT' OR (m.movement_type = 'ADJUSTMENT_IN' AND (CAST(m.notes AS BINARY) = ? OR CAST(m.notes AS BINARY) LIKE ?)))";
        $opening = [StockAdjustmentFieldRules::OPENING_STOCK_REASON, StockAdjustmentFieldRules::OPENING_STOCK_REASON.': %'];

        return DB::table('medicine_batches as b')
            ->leftJoin('stock_movements as m', 'm.medicine_batch_id', '=', 'b.id')
            ->where('b.organization_id', $organizationId)
            ->groupBy('b.id', 'b.quantity_received', 'b.quantity_remaining')
            ->select('b.id', 'b.quantity_received', 'b.quantity_remaining')
            ->selectRaw("COALESCE(SUM(CASE WHEN m.direction = 'IN' THEN m.quantity END), 0) AS total_in")
            ->selectRaw("COALESCE(SUM(CASE WHEN m.direction = 'OUT' THEN m.quantity END), 0) AS total_out")
            ->selectRaw("COALESCE(SUM(CASE WHEN $creating THEN 1 END), 0) AS creating", $opening)
            ->selectRaw("COALESCE(SUM(CASE WHEN $creating THEN m.quantity END), 0) AS creating_quantity", $opening)
            ->orderBy('b.id');
    }

    /**
     * The rows of $rows with at least one of the 0/1 flag columns set, ordered by $orderBy. Each flag is written so it is
     * never NULL (null-safe <=> and IS NULL), so "flag = 1" is exact.
     *
     * @param  list<string>  $flags
     * @return Collection<int, object>
     */
    private function flagged(Builder $rows, array $flags, string $orderBy): Collection
    {
        return DB::query()->fromSub($rows, 'audit_rows')
            ->where(function (Builder $query) use ($flags): void {
                foreach ($flags as $flag) {
                    $query->orWhere($flag, '=', 1);
                }
            })
            ->orderBy($orderBy)
            ->get();
    }

    /**
     * What a movement type's writer records as its reference: [reference_type, whether reference_id is set].
     * PURCHASE_RECEIPT: PurchaseService::receiveItem(); SALE: SaleCheckoutService::writeMovement(); SALE_CANCELLED:
     * SaleCancellationService; the adjustments and Opening Stock: StockAdjustmentService::writeMovement() (its ADJ- number
     * only, no row).
     *
     * @return array{0: string, 1: bool}
     */
    private static function expectedReference(MovementType $type): array
    {
        return match ($type) {
            MovementType::PurchaseReceipt => [StockMovement::REFERENCE_PURCHASE, true],
            MovementType::Sale, MovementType::SaleCancelled => [StockMovement::REFERENCE_SALE, true],
            MovementType::AdjustmentIn, MovementType::AdjustmentOut, MovementType::Expired, MovementType::Damaged => [StockMovement::REFERENCE_ADJUSTMENT, false],
        };
    }

    /**
     * The problem texts in a fixed order: by their [group, id, position] key, so two runs over the same data print the
     * same lines in the same order.
     *
     * @param  list<array{0: array{0: int, 1: int, 2: int}, 1: string}>  $problems
     * @return list<string>
     */
    private static function sorted(array $problems): array
    {
        usort($problems, fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_column($problems, 1);
    }

    /** "1 SALE movement", "2 SALE movements". */
    private static function count(int $number, string $noun): string
    {
        return $number.' '.$noun.($number === 1 ? '' : 's');
    }

    /**
     * Code constants (enum values) as a quoted SQL list.
     *
     * @param  list<string>  $values
     */
    private static function sqlList(array $values): string
    {
        return implode(', ', array_map(fn (string $value): string => "'$value'", $values));
    }
}
