<?php

namespace App\Support;

use App\Enums\MovementDirection;
use App\Enums\MovementType;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Policies\SalePolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The period reports (L17B, plan D26): Sales, Purchases, Stock Movement and the Overview. Read-only: nothing here writes,
 * locks or caches. One short method per report, plus one per report's cards.
 *
 * Every branch's rows come from the module page's OWN scopes (SalePolicy::limitToVisible() for Sales History,
 * Purchase::forOrganization()->inBranch() for Purchases, StockMovement::forOrganization()->inBranch() for Stock
 * Movements) with the period of App\Support\ReportPeriod, so a branch's report equals its module page for the same window
 * and filters. "All Branches" is one such query per branch of the ReportScope, combined (ReportScope::combine()), never
 * branch_id = "all".
 *
 * The cards follow the scope and the period but never the search or the other filters (D26 decision 5, as the L15 alert
 * cards): they describe the period, the table narrows it. Each report's cards are ONE aggregate query over the UNION ALL of
 * its branch parts, so MySQL adds up the branches (a DECIMAL sum comes back as one exact text, never added in PHP), and
 * with one branch MySQL merges the wrapper into a plain aggregate.
 */
class PeriodReports
{
    public function __construct(
        private readonly ReportScope $scope,
        private readonly ReportPeriod $period,
        private readonly User $user,
    ) {}

    /**
     * The Overview's four cards, each from the method of the report it summarizes (no query of its own): the Sales and
     * Purchases cards follow the scope and the period; Low Stock and Expiry Alerts are "As of today" figures of the scope
     * (CurrentStock::summary(), once per branch), so they ignore the period and still show when the period is invalid.
     *
     * @return array{cards: array{sales: array{revenue: string, transactions: int, average: string, mobileMoney: string}, purchases: array{total: int, received: int, value: string, drafts: int}, lowStock: array{lowStock: int, outOfStock: int, affectedBranches: int}, expiry: array{expiredBatches: int, expiringBatches: int, unitsAtRisk: int, affectedBatches: int}}}
     */
    public function overview(StockReports $stock): array
    {
        return ['cards' => [
            'sales' => $this->salesCards(),
            'purchases' => $this->purchaseCards(),
            'lowStock' => $stock->lowStockCards(),
            'expiry' => $stock->expiryCards(),
        ]];
    }

    /**
     * Sales: every sale of the scope's branches in the period, Completed and Cancelled (a Cancelled sale keeps its original
     * total, ROADMAP L12B; a dispensing sale is a sale like any other, L14).
     *
     * @return array{rows: LengthAwarePaginator<int, Sale>, cards: array{revenue: string, transactions: int, average: string, mobileMoney: string}}
     */
    public function sales(string $search, ?PaymentMethod $payment, ?SaleStatus $status): array
    {
        $parts = $this->scope->branches->map(fn (Branch $branch): Builder => $this->salesOf($branch)
            // combine() adds the branch columns with selectRaw(), which would otherwise replace the default `*`. Every
            // column is kept: SalePolicy::view() (the route binding of View) reads organization_id and user_id.
            ->select('sales.*')
            // Sales History's search (SaleController@index): the reference, the customer name ("Walk-in Customer" for a
            // sale without one) and the Processed By name.
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match
                    ->where('sale_reference', 'like', $like)
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $like))
                    ->orWhereHas('user', fn (Builder $seller) => $seller->where('name', 'like', $like))
                    ->when(str_contains('walk-in customer', mb_strtolower($search)), fn (Builder $walkIn) => $walkIn->orWhereNull('customer_id')));
            })
            ->when($payment, fn (Builder $query, PaymentMethod $wanted) => $query->where('payment_method', $wanted->value))
            ->when($status, fn (Builder $query, SaleStatus $wanted) => $query->where('status', $wanted->value)));

        // Order: Sales History's (SaleController@index: newest sale_date, then id), then the branch. combine() drops each
        // branch's own ORDER BY, so this list must stay a copy of it; the order test compares with Sales History.
        $rows = $this->scope->combine($parts, Sale::query()->with(['customer:id,name', 'user:id,name']), ['sale_date', 'id'], 'desc');

        return ['rows' => $rows, 'cards' => $this->salesCards()];
    }

    /**
     * The Sales cards (and the Overview's Sales Revenue): Completed sales of the scope in the period, filters ignored.
     * What Sales History shows with Status = Completed for the same window; with Today, the dashboard's Today's Sales.
     *
     * @return array{revenue: string, transactions: int, average: string, mobileMoney: string}
     */
    public function salesCards(): array
    {
        $parts = $this->scope->branches->map(fn (Branch $branch): Builder => $this->salesOf($branch)
            ->where('status', SaleStatus::Completed->value)
            ->select('total_amount', 'payment_method'));

        // The SUMs are DECIMAL texts ("75000.50"), handed to Money as text: never a float (as DashboardData::todaysSales()).
        $row = $this->aggregate($parts)
            ->selectRaw('COUNT(*) AS transactions')
            ->selectRaw('COALESCE(SUM(total_amount), 0) AS revenue')
            ->selectRaw('COALESCE(SUM(CASE WHEN payment_method = ? THEN total_amount ELSE 0 END), 0) AS mobile_money', [PaymentMethod::MobileMoney->value])
            ->first();

        return [
            'revenue' => (string) $row->revenue,
            'transactions' => (int) $row->transactions,
            'average' => Money::averageToShilling((string) $row->revenue, (int) $row->transactions),
            'mobileMoney' => (string) $row->mobile_money,
        ];
    }

    /**
     * Purchases: every purchase of the scope's branches whose purchase date is in the period, any status.
     *
     * @return array{rows: LengthAwarePaginator<int, Purchase>, cards: array{total: int, received: int, value: string, drafts: int}}
     */
    public function purchases(string $search, ?int $supplierId, ?PurchaseStatus $status): array
    {
        $parts = $this->scope->branches->map(fn (Branch $branch): Builder => $this->purchasesOf($branch)
            // combine() adds the branch columns with selectRaw(), which would otherwise replace the default `*`. Every
            // column is kept: PurchasePolicy::view() (the route binding of View) reads organization_id.
            ->select('purchases.*')
            // The frozen report's search (reports.js purchaseRows()): the reference, the supplier invoice number and the
            // supplier name. DELIBERATE DIFFERENCE (D26): the Purchases list does not search the invoice number.
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match
                    ->where('purchase_reference', 'like', $like)
                    ->orWhere('supplier_invoice_number', 'like', $like)
                    ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', $like)));
            })
            ->when($supplierId, fn (Builder $query, int $id) => $query->where('supplier_id', $id))
            ->when($status, fn (Builder $query, PurchaseStatus $wanted) => $query->where('status', $wanted->value)));

        // Order: the Purchases list's (PurchaseController@index: newest purchase_date, then id), then the branch. combine()
        // drops each branch's own ORDER BY, so this list must stay a copy of it; the order test compares with the list.
        $rows = $this->scope->combine($parts, Purchase::query()->with(['supplier:id,name', 'creator:id,name', 'receiver:id,name']), ['purchase_date', 'id'], 'desc');

        return ['rows' => $rows, 'cards' => $this->purchaseCards()];
    }

    /**
     * The Purchases cards (and the Overview's Purchases card): every purchase of the scope in the period, filters ignored.
     * Purchase Value counts RECEIVED purchases only (ROADMAP L9: a Draft or Cancelled purchase never bought anything).
     *
     * @return array{total: int, received: int, value: string, drafts: int}
     */
    public function purchaseCards(): array
    {
        $parts = $this->scope->branches->map(fn (Branch $branch): Builder => $this->purchasesOf($branch)->select('status', 'total_amount'));

        $row = $this->aggregate($parts)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(status = ?), 0) AS received', [PurchaseStatus::Received->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END), 0) AS value', [PurchaseStatus::Received->value])
            ->selectRaw('COALESCE(SUM(status = ?), 0) AS drafts', [PurchaseStatus::Draft->value])
            ->first();

        return ['total' => (int) $row->total, 'received' => (int) $row->received, 'value' => (string) $row->value, 'drafts' => (int) $row->drafts];
    }

    /**
     * Stock Movement: every ledger row of the scope's branches that occurred in the period, all seven movement types
     * (SALE_CANCELLED included, ROADMAP L12B).
     *
     * @return array{rows: LengthAwarePaginator<int, StockMovement>, cards: array{unitsIn: int, unitsOut: int, records: int}}
     */
    public function movements(string $search, ?MovementType $type): array
    {
        $organizationId = $this->scope->stock->organizationId;
        $parts = $this->scope->branches->map(fn (Branch $branch): Builder => $this->movementsOf($branch)
            // combine() adds the branch columns with selectRaw(), which would otherwise replace the default `*`.
            ->select('stock_movements.*')
            // The Stock Movements page's search (StockMovementController@index): medicine name or generic name, batch
            // number, reference number and user name.
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match
                    ->whereHas('medicine', fn (Builder $medicine) => $medicine->where(fn (Builder $name) => $name->where('name', 'like', $like)->orWhere('generic_name', 'like', $like)))
                    ->orWhereHas('batch', fn (Builder $batch) => $batch->where('batch_number', 'like', $like))
                    ->orWhere('reference_number', 'like', $like)
                    ->orWhereHas('user', fn (Builder $user) => $user->where('name', 'like', $like)));
            })
            ->when($type, fn (Builder $query, MovementType $wanted) => $query->where('movement_type', $wanted->value)));

        // Order: the Stock Movements page's (newest occurred_at, then id), then the branch. combine() drops each branch's
        // own ORDER BY, so this list must stay a copy of it; the order test compares with the ledger page.
        $rows = $this->scope->combine($parts, StockMovement::query()->with([
            'medicine:id,name',
            // A movement's batch is in the movement's own branch by construction (every writer takes both from one
            // batch row); with All Branches the rows span branches, so the load is limited to the organization.
            'batch' => fn ($query) => $query->forOrganization($organizationId)->select('id', 'batch_number'),
            'user:id,name',
        ]), ['occurred_at', 'id'], 'desc');

        return ['rows' => $rows, 'cards' => $this->movementCards()];
    }

    /**
     * The Stock Movement cards: the units moved In and Out and the number of movements of the scope in the period,
     * filters ignored. The Stock Movements page's own cards add up every movement of the branch the same way.
     *
     * @return array{unitsIn: int, unitsOut: int, records: int}
     */
    public function movementCards(): array
    {
        $parts = $this->scope->branches->map(fn (Branch $branch): Builder => $this->movementsOf($branch)->select('direction', 'quantity'));

        $row = $this->aggregate($parts)
            ->selectRaw('COUNT(*) AS records')
            ->selectRaw('COALESCE(SUM(CASE WHEN direction = ? THEN quantity ELSE 0 END), 0) AS units_in', [MovementDirection::In->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN direction = ? THEN quantity ELSE 0 END), 0) AS units_out', [MovementDirection::Out->value])
            ->first();

        return ['unitsIn' => (int) $row->units_in, 'unitsOut' => (int) $row->units_out, 'records' => (int) $row->records];
    }

    /**
     * One branch's ledger in the period, with the Stock Movements page's own scopes; occurred_at is a timestamp, so the
     * period is the Kampala days from 00:00 (ReportPeriod::limitTimestamps()), as the page's presets and From / To.
     *
     * @return Builder<StockMovement>
     */
    private function movementsOf(Branch $branch): Builder
    {
        return $this->period->limitTimestamps(StockMovement::forOrganization($this->scope->stock->organizationId)->inBranch($branch), 'occurred_at');
    }

    /**
     * One branch's purchases in the period, with the Purchases list's own scopes. purchase_date is a DATE, so the period
     * compares dates (ReportPeriod::limitDates()), as the list's From / To do.
     *
     * @return Builder<Purchase>
     */
    private function purchasesOf(Branch $branch): Builder
    {
        return $this->period->limitDates(Purchase::forOrganization($this->scope->stock->organizationId)->inBranch($branch), 'purchase_date');
    }

    /**
     * One branch's sales in the period, as Sales History sees them: SalePolicy::limitToVisible() is the one visibility
     * rule. Reports are for the Administrator and the Pharmacist, who both see every seller's sales (viewOthersSales), so
     * the policy adds no seller condition here. The branch is the scope's: for the Pharmacist always the active branch
     * (ReportScope), for the Administrator's All Branches each branch of the organization in turn.
     *
     * @return Builder<Sale>
     */
    private function salesOf(Branch $branch): Builder
    {
        return $this->period->limitTimestamps(SalePolicy::limitToVisible(Sale::query(), $this->user, $branch), 'sale_date');
    }

    /**
     * One aggregate row over the UNION ALL of the branch parts (each part selects only the columns the aggregate reads).
     *
     * @param  Collection<int, Builder>  $parts
     */
    private function aggregate(Collection $parts): QueryBuilder
    {
        $union = $parts->values()->reduce(fn (?Builder $union, Builder $part): Builder => $union === null ? $part : $union->unionAll($part));

        return DB::query()->fromSub($union, 'report_rows');
    }
}
