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
        $rows = $this->scope->page($this->inventoryRows($search, $categoryId, $status));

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
     * Every row of the Inventory report as ONE sorted query (ReportScope::combined()): the page reads 8 of them, the CSV
     * export all of them. The search, the filters and the order are written only here, so the two can never differ.
     *
     * @return Builder<Medicine>
     */
    public function inventoryRows(string $search, ?int $categoryId, ?StockStatus $status): Builder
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
        return $this->scope->combined($parts, Medicine::query()->withCasts(CurrentStock::FIGURE_CASTS)->with('category:id,name'), ['name', 'id']);
    }

    /**
     * The Inventory file's columns (L17C): Branch first, then the table's columns without Action. The table's stacked
     * medicine cell is two columns, Medicine and Strength (a spreadsheet sorts and filters one value per cell).
     *
     * @return array<string, \Closure(Medicine): (string|int)>
     */
    public function inventoryColumns(): array
    {
        return [
            'Branch' => $this->scope->branchOf(...),
            'Medicine' => fn (Medicine $medicine): string => $medicine->name,
            'Strength' => fn (Medicine $medicine): string => (string) $medicine->strength,
            'Category' => fn (Medicine $medicine): string => $medicine->category?->name ?? 'Unassigned',
            'Physical' => fn (Medicine $medicine): int => $medicine->physical_stock,
            'Saleable' => fn (Medicine $medicine): int => $medicine->saleable_stock,
            'Reorder Level' => fn (Medicine $medicine): int => (int) $medicine->reorder_level,
            'Status' => fn (Medicine $medicine): string => $medicine->stock_status->value,
            'Nearest Valid Expiry' => fn (Medicine $medicine): string => $medicine->nearest_expiry?->format(CsvExport::DATE) ?? 'No valid batch',
        ];
    }

    /**
     * Low Stock: CurrentStock::lowStockAlerts() of every branch (Active medicines that are Low Stock or Out of Stock in that
     * branch), with the Low Stock Alerts page's search (name, generic name, strength) and category filter.
     *
     * @return array{rows: LengthAwarePaginator<int, Medicine>, cards: array<string, int>}
     */
    public function lowStock(string $search, ?int $categoryId, ?StockStatus $status): array
    {
        return ['rows' => $this->scope->page($this->lowStockRows($search, $categoryId, $status)), 'cards' => $this->lowStockCards()];
    }

    /**
     * Every row of the Low Stock report as ONE sorted query: the page reads 8 of them, the CSV export all of them.
     *
     * @return Builder<Medicine>
     */
    public function lowStockRows(string $search, ?int $categoryId, ?StockStatus $status): Builder
    {
        $parts = $this->scope->stocks()->map(fn (CurrentStock $stock): Builder => $stock->lowStockAlerts($status)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('medicines.name', 'like', ListFilter::like($search))
                ->orWhere('medicines.generic_name', 'like', ListFilter::like($search))
                ->orWhere('medicines.strength', 'like', ListFilter::like($search))))
            ->when($categoryId, fn (Builder $query, int $id) => $query->where('medicines.medicine_category_id', $id)));

        // Order: CurrentStock::lowStockAlerts()'s order (saleable stock, name, id; Out of Stock first), then the branch.
        // combined() drops each branch's own ORDER BY, so this list must stay a copy of lowStockAlerts()'s; the report's
        // order test fails if the two ever differ.
        return $this->scope->combined($parts, Medicine::query()->withCasts(CurrentStock::FIGURE_CASTS)->with('category:id,name'), ['saleable_stock', 'name', 'id']);
    }

    /**
     * The Low Stock file's columns (L17C): Branch first, then the table's columns.
     *
     * @return array<string, \Closure(Medicine): (string|int)>
     */
    public function lowStockColumns(): array
    {
        return [
            'Branch' => $this->scope->branchOf(...),
            'Medicine' => fn (Medicine $medicine): string => $medicine->name,
            'Category' => fn (Medicine $medicine): string => $medicine->category?->name ?? 'Unassigned',
            'Saleable Stock' => fn (Medicine $medicine): int => $medicine->saleable_stock,
            'Reorder Level' => fn (Medicine $medicine): int => (int) $medicine->reorder_level,
            'Status' => fn (Medicine $medicine): string => $medicine->stock_status->value,
            'Nearest Valid Expiry' => fn (Medicine $medicine): string => $medicine->nearest_expiry?->format(CsvExport::DATE) ?? 'No valid batch',
        ];
    }

    /**
     * The Low Stock cards (and the Overview's Low Stock card, L17B). They ignore the filters, as the Low Stock Alerts cards
     * do: summary()'s Active-medicine counts per branch.
     *
     * @return array{lowStock: int, outOfStock: int, affectedBranches: int}
     */
    public function lowStockCards(): array
    {
        $summaries = $this->summaries();

        return [
            'lowStock' => $summaries->sum('lowStock'),
            'outOfStock' => $summaries->sum('outOfStock'),
            'affectedBranches' => $summaries->filter(fn (array $summary): bool => $summary['lowStock'] + $summary['outOfStock'] > 0)->count(),
        ];
    }

    /**
     * Expiry: CurrentStock::expiryAlerts() of every branch (batches with stock that are Expired or Expiring Soon, every
     * medicine), with the Expiry Alerts page's search (batch number, medicine name or generic name) and category filter.
     *
     * @return array{rows: LengthAwarePaginator<int, MedicineBatch>, cards: array<string, int>}
     */
    public function expiry(string $search, ?int $categoryId, ?ExpiryStatus $status): array
    {
        return ['rows' => $this->scope->page($this->expiryRows($search, $categoryId, $status)), 'cards' => $this->expiryCards()];
    }

    /**
     * Every row of the Expiry report as ONE sorted query: the page reads 8 of them, the CSV export all of them.
     *
     * @return Builder<MedicineBatch>
     */
    public function expiryRows(string $search, ?int $categoryId, ?ExpiryStatus $status): Builder
    {
        $parts = $this->scope->stocks()->map(fn (CurrentStock $stock): Builder => $stock->expiryAlerts($status)
            // combined() adds the branch columns with selectRaw(), which would otherwise replace the default `*`.
            ->select('medicine_batches.*')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('batch_number', 'like', ListFilter::like($search))
                ->orWhereHas('medicine', fn (Builder $medicine) => $medicine->where(fn (Builder $name) => $name
                    ->where('name', 'like', ListFilter::like($search))
                    ->orWhere('generic_name', 'like', ListFilter::like($search))))))
            ->when($categoryId, fn (Builder $query, int $id) => $query->whereHas('medicine', fn (Builder $medicine) => $medicine->where('medicine_category_id', $id))));

        // Order: CurrentStock::expiryAlerts()'s order (expiry date, id; Expired first), then the branch. combined() drops
        // each branch's own ORDER BY, so this list must stay a copy of expiryAlerts()'s; the report's order test fails if
        // the two ever differ. A batch id is unique, so the branch never decides between two rows here.
        return $this->scope->combined($parts, MedicineBatch::query()->with('medicine:id,name'), ['expiry_date', 'id']);
    }

    /**
     * The Expiry file's columns (L17C): Branch first, then the table's columns. The status and the days label come from
     * the request's ONE CurrentStock (its "today" and warning days), for every branch, as on the page: plain PHP per row,
     * no query.
     *
     * @return array<string, \Closure(MedicineBatch): (string|int)>
     */
    public function expiryColumns(): array
    {
        $stock = $this->scope->stock;

        return [
            'Branch' => $this->scope->branchOf(...),
            'Medicine' => fn (MedicineBatch $batch): string => $batch->medicine->name,
            'Batch Number' => fn (MedicineBatch $batch): string => $batch->batch_number,
            'Quantity Remaining' => fn (MedicineBatch $batch): int => (int) $batch->quantity_remaining,
            'Expiry Date' => fn (MedicineBatch $batch): string => $batch->expiry_date->format(CsvExport::DATE),
            'Days to Expiry' => fn (MedicineBatch $batch): string => $stock->expiryDaysLabel($batch),
            'Status' => fn (MedicineBatch $batch): string => $stock->expiryStatusOf($batch)->value,
        ];
    }

    /**
     * The Expiry cards (and the Overview's Expiry Alerts card, L17B). They ignore the filters, as the Expiry Alerts cards
     * do: summary()'s batch figures per branch (every batch with stock, whatever its medicine's status, so they always count
     * the same batches as the unfiltered rows).
     *
     * @return array{expiredBatches: int, expiringBatches: int, unitsAtRisk: int, affectedBatches: int}
     */
    public function expiryCards(): array
    {
        $summaries = $this->summaries();

        return [
            'expiredBatches' => $summaries->sum('expiredBatches'),
            'expiringBatches' => $summaries->sum('expiringBatches'),
            'unitsAtRisk' => $summaries->sum('unitsAtRisk'),
            'affectedBatches' => $summaries->sum('expiredBatches') + $summaries->sum('expiringBatches'),
        ];
    }

    /**
     * CurrentStock::summary() of every branch of the scope, each computed once per request (several cards of one report
     * read it, and the Overview's Low Stock and Expiry Alerts cards read it twice).
     *
     * @return Collection<int, array<string, int>>
     */
    private function summaries(): Collection
    {
        return $this->scope->stocks()->map(fn (CurrentStock $stock): array => $this->summaries[$stock->branch->id] ??= $stock->summary());
    }
}
