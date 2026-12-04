<?php

namespace App\Support;

use App\Enums\ExpiryStatus;
use App\Enums\StockStatus;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The three "As of today" stock reports (L17A, plan D26): Inventory, Low Stock and Expiry. Read-only; one short method
 * per report. Every row and figure comes from App\Support\CurrentStock (addTo(), lowStockAlerts(), expiryAlerts(),
 * summary(), physicalUnits()), one CurrentStock per branch of the ReportScope, so a branch's report always equals Current
 * Stock and the alert pages for that branch, and "All Branches" always equals the sum of the branch reports. No stock rule,
 * status or expiry formula is written here.
 *
 * Why one CurrentStock per branch (never one query over every branch): CurrentStock decides a stock status per medicine
 * from ONE branch's batches. Adding quantities across branches first would decide a status no branch has (a medicine out of
 * stock in one branch and overstocked in another is not "In Stock" anywhere), so each branch is measured on its own and
 * only the rows and counts are combined.
 */
class StockReports
{
    /** The frozen reports.js PAGE_SIZE. */
    public const PER_PAGE = 8;

    /** @var array<int, array<string, int>> CurrentStock::summary() per branch id, so it runs once per branch per request. */
    private array $summaries = [];

    public function __construct(private readonly ReportScope $scope) {}

    /**
     * Inventory: every medicine of the organization, Active and Inactive (as Current Stock lists them), per branch.
     *
     * @return array{rows: LengthAwarePaginator<int, Medicine>, cards: array<string, int>}
     */
    public function inventory(string $search, ?int $categoryId, ?StockStatus $status): array
    {
        $parts = $this->scope->stocks()->map(fn (CurrentStock $stock): Builder => $stock->addTo(Medicine::forOrganization($stock->organizationId))
            // Current Stock's search: name and generic name.
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('medicines.name', 'like', ListFilter::like($search))
                ->orWhere('medicines.generic_name', 'like', ListFilter::like($search))))
            ->when($categoryId, fn (Builder $query, int $id) => $query->where('medicines.medicine_category_id', $id))
            ->when($status, fn (Builder $query, StockStatus $wanted) => $stock->whereStatus($query, $wanted)));

        // The wrapped rows are read back with addTo()'s own casts (saleable_stock as an integer, stock_status as a
        // StockStatus...), so a row reads exactly like a Current Stock row.
        // Order: Current Stock's order (StockController@index: name, then id), then the branch.
        $rows = $this->combine($parts, Medicine::query()->withCasts(CurrentStock::FIGURE_CASTS)->with('category:id,name'), ['name', 'id']);

        // The cards ignore the filters, as the alert cards do (L15; the frozen screen counted the filtered rows). Saleable
        // Units, Low Stock and Out of Stock are summary()'s figures, so they equal the Current Stock cards: they count ACTIVE
        // medicines only, while the rows also list Inactive ones (an Inactive medicine's unexpired units, or its "Out of
        // Stock" badge, are in the rows but not in these cards; Current Stock has the same difference). Physical Units is
        // every remaining unit, Inactive medicines included: the sum of the Physical column.
        $summaries = $this->summaries();

        return ['rows' => $rows, 'cards' => [
            'physicalUnits' => $this->scope->stocks()->sum(fn (CurrentStock $stock): int => $stock->physicalUnits()),
            'saleableUnits' => $summaries->sum('saleableUnits'),
            'lowStock' => $summaries->sum('lowStock'),
            'outOfStock' => $summaries->sum('outOfStock'),
        ]];
    }

    /**
     * Low Stock: CurrentStock::lowStockAlerts() of every branch (Active medicines that are Low Stock or Out of Stock in that
     * branch), with the Low Stock Alerts page's search (name, generic name, strength) and category filter.
     *
     * @return array{rows: LengthAwarePaginator<int, Medicine>, cards: array<string, int>}
     */
    public function lowStock(string $search, ?int $categoryId, ?StockStatus $status): array
    {
        $parts = $this->scope->stocks()->map(fn (CurrentStock $stock): Builder => $stock->lowStockAlerts($status)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('medicines.name', 'like', ListFilter::like($search))
                ->orWhere('medicines.generic_name', 'like', ListFilter::like($search))
                ->orWhere('medicines.strength', 'like', ListFilter::like($search))))
            ->when($categoryId, fn (Builder $query, int $id) => $query->where('medicines.medicine_category_id', $id)));

        // Order: CurrentStock::lowStockAlerts()'s order (saleable stock, name, id; Out of Stock first), then the branch.
        // combine() drops each branch's own ORDER BY, so this list must stay a copy of lowStockAlerts()'s; the report's order
        // test fails if the two ever differ.
        $rows = $this->combine($parts, Medicine::query()->withCasts(CurrentStock::FIGURE_CASTS)->with('category:id,name'), ['saleable_stock', 'name', 'id']);

        // The cards ignore the filters, as the Low Stock Alerts cards do: summary()'s Active-medicine counts per branch.
        $summaries = $this->summaries();

        return ['rows' => $rows, 'cards' => [
            'lowStock' => $summaries->sum('lowStock'),
            'outOfStock' => $summaries->sum('outOfStock'),
            'affectedBranches' => $summaries->filter(fn (array $summary): bool => $summary['lowStock'] + $summary['outOfStock'] > 0)->count(),
        ]];
    }

    /**
     * Expiry: CurrentStock::expiryAlerts() of every branch (batches with stock that are Expired or Expiring Soon, every
     * medicine), with the Expiry Alerts page's search (batch number, medicine name or generic name) and category filter.
     *
     * @return array{rows: LengthAwarePaginator<int, MedicineBatch>, cards: array<string, int>}
     */
    public function expiry(string $search, ?int $categoryId, ?ExpiryStatus $status): array
    {
        $parts = $this->scope->stocks()->map(fn (CurrentStock $stock): Builder => $stock->expiryAlerts($status)
            // combine() adds the branch columns with selectRaw(), which would otherwise replace the default `*`.
            ->select('medicine_batches.*')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('batch_number', 'like', ListFilter::like($search))
                ->orWhereHas('medicine', fn (Builder $medicine) => $medicine->where(fn (Builder $name) => $name
                    ->where('name', 'like', ListFilter::like($search))
                    ->orWhere('generic_name', 'like', ListFilter::like($search))))))
            ->when($categoryId, fn (Builder $query, int $id) => $query->whereHas('medicine', fn (Builder $medicine) => $medicine->where('medicine_category_id', $id))));

        // Order: CurrentStock::expiryAlerts()'s order (expiry date, id; Expired first), then the branch. combine() drops
        // each branch's own ORDER BY, so this list must stay a copy of expiryAlerts()'s; the report's order test fails if
        // the two ever differ. A batch id is unique, so the branch never decides between two rows here.
        $rows = $this->combine($parts, MedicineBatch::query()->with('medicine:id,name'), ['expiry_date', 'id']);

        // The cards ignore the filters, as the Expiry Alerts cards do: summary()'s batch figures per branch (every batch with
        // stock, whatever its medicine's status, so they always count the same batches as the unfiltered rows).
        $summaries = $this->summaries();

        return ['rows' => $rows, 'cards' => [
            'expiredBatches' => $summaries->sum('expiredBatches'),
            'expiringBatches' => $summaries->sum('expiringBatches'),
            'unitsAtRisk' => $summaries->sum('unitsAtRisk'),
            'affectedBatches' => $summaries->sum('expiredBatches') + $summaries->sum('expiringBatches'),
        ]];
    }

    /**
     * CurrentStock::summary() of every branch of the scope, each computed once per request (several cards of one report
     * read it).
     *
     * @return Collection<int, array<string, int>>
     */
    private function summaries(): Collection
    {
        return $this->scope->stocks()->map(fn (CurrentStock $stock): array => $this->summaries[$stock->branch->id] ??= $stock->summary());
    }

    /**
     * One page of the scope's rows, sorted and paged by MySQL. Each branch's query is marked with its branch and the
     * branch's place in the scope (name, then id), the queries are combined with UNION ALL, and the outer query sorts by
     * $order, then the branch, and takes 8 rows. PHP only ever receives one page and the total.
     *
     * Combining drops each branch query's own ORDER BY (an ORDER BY inside a UNION part has no effect), so $order must
     * repeat it; each caller names the CurrentStock method it copies, and the reports' order tests compare with the
     * module pages row for row.
     *
     * @param  Collection<int, Builder>  $parts  one query per branch, in the order of the scope's branches
     * @param  Builder  $outer  an empty query of the rows' model, with its casts and eager loads
     * @param  list<string>  $order  the columns of the module page's order
     */
    private function combine(Collection $parts, Builder $outer, array $order): LengthAwarePaginator
    {
        $union = null;

        foreach ($parts->values() as $position => $part) {
            $part->reorder()->selectRaw('? AS report_branch_id, ? AS report_branch_position', [$this->scope->branches[$position]->id, $position]);
            $union = $union === null ? $part : $union->unionAll($part);
        }

        // Current Branch goes through the same wrapper on purpose: with one part MySQL merges report_rows into the outer
        // query, so the plan is the module page's own (EXPLAIN and a timed comparison with the plain query in plan D26).
        $outer->fromSub($union, 'report_rows');

        foreach ([...$order, 'report_branch_position'] as $column) {
            $outer->orderBy($column);
        }

        return $outer->paginate(self::PER_PAGE)->withQueryString();
    }
}
