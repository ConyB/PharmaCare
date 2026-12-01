<?php

namespace App\Support;

use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\Purchase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the Supplier Details modal shows about a supplier's purchases, for the suppliers on ONE page of the list, in two
 * queries (never one purchase per supplier, never every purchase of the organization):
 *
 *  - the figures, grouped by supplier: how many purchases there are in the working branch, and the Received ones' total
 *    and latest date;
 *  - the newest {ROWS} purchases of each supplier (a window function numbers each supplier's purchases).
 *
 * Purchases are branch-owned, so only the ACTIVE branch's purchases count, for every role (a Pharmacist could not see the
 * others anyway, and the figures then agree with the Purchases page). Total Purchases and Last Purchase Date count
 * RECEIVED purchases only: a Draft is not yet a purchase made and a Cancelled one never was. Until a purchase of
 * the branch is received (L10) both figures are a dash (null here), never UGX 0. The list shows every status, each with its badge.
 * Money stays exact: the total is a DECIMAL sum read as text, never a float.
 */
class SupplierPurchaseHistory
{
    public const ROWS = 10;

    /**
     * @param  Collection<int, int>  $supplierIds
     * @return array<int, array{count: int, total: ?string, last_date: ?string, rows: list<array{reference: string, url: string, date: string, amount: string, status: string, status_class: string}>}>
     */
    public function forSuppliers(Collection $supplierIds, int $organizationId, Branch $branch): array
    {
        if ($supplierIds->isEmpty()) {
            return [];
        }

        $received = PurchaseStatus::Received->value;

        $figures = Purchase::forOrganization($organizationId)->inBranch($branch)
            ->whereIn('supplier_id', $supplierIds)
            ->toBase()
            ->selectRaw('supplier_id, count(*) as purchases, sum(case when status = ? then 1 else 0 end) as received, sum(case when status = ? then total_amount else 0 end) as received_total, max(case when status = ? then purchase_date end) as received_last', [$received, $received, $received])
            ->groupBy('supplier_id')
            ->get()
            ->keyBy('supplier_id');

        $ranked = Purchase::forOrganization($organizationId)->inBranch($branch)
            ->whereIn('supplier_id', $supplierIds)
            ->toBase()
            ->select(['id', 'supplier_id', 'purchase_reference', 'purchase_date', 'total_amount', 'status'])
            ->selectRaw('row_number() over (partition by supplier_id order by purchase_date desc, id desc) as position');

        $rows = DB::query()->fromSub($ranked, 'ranked')
            ->where('position', '<=', self::ROWS)
            ->orderBy('supplier_id')->orderBy('position')
            ->get()
            ->groupBy('supplier_id');

        $history = [];

        foreach ($supplierIds as $supplierId) {
            $figure = $figures->get($supplierId);
            $hasReceived = $figure !== null && (int) $figure->received > 0;

            $history[$supplierId] = [
                'count' => $figure === null ? 0 : (int) $figure->purchases,
                'total' => $hasReceived ? Money::ugx((string) $figure->received_total) : null,
                'last_date' => $hasReceived ? date('d M Y', strtotime((string) $figure->received_last)) : null,
                'rows' => ($rows->get($supplierId) ?? collect())->map(fn (object $row): array => [
                    'reference' => $row->purchase_reference,
                    'url' => route('purchases.show', $row->id),
                    'date' => date('d M Y', strtotime((string) $row->purchase_date)),
                    'amount' => Money::ugx((string) $row->total_amount),
                    'status' => $row->status,
                    'status_class' => PurchaseStatus::from($row->status)->badgeClass(),
                ])->values()->all(),
            ];
        }

        return $history;
    }
}
