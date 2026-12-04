<?php

namespace App\Support;

use App\Enums\ExpiryRisk;
use App\Enums\ExpiryStatus;
use App\Enums\RecordStatus;
use App\Enums\StockStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * THE stock rule (DATABASE_DESIGN.md sections 19, 30 and 31, the frozen mock-data.js helpers), for one organization, the
 * ACTIVE branch and one "today". Every page that shows a stock figure uses this class, so the same medicine shows the same
 * number everywhere (Current Stock, Stock Details, the Medicines list, Medicine Details). Read-only; nothing is stored or
 * cached.
 *
 *   saleable stock   sum of quantity_remaining of the branch's batches with expiry_date >= today (the frozen
 *                    getMedicineSaleableStock: the medicine's own status is not part of the figure; the POS refuses an
 *                    Inactive medicine, and a batch's Saleability below does include it)
 *   physical stock   sum of quantity_remaining of all the branch's batches, expired included
 *   stock status     see App\Enums\StockStatus (reorder_level only; system_settings.default_low_stock_threshold is unused)
 *   nearest expiry   the earliest expiry among batches with stock that have not expired
 *   expiry risk      see App\Enums\ExpiryRisk (batches with stock only)
 *
 * "Today" is read ONCE, when the object is made, and every query gets it as a bound value: never CURDATE() or NOW() in SQL,
 * because the MySQL session time zone is not Africa/Kampala, and a page built across midnight must not mix two dates.
 * Status and risk are computed in SQL, so filters, counts and pagination agree with the figures on screen.
 */
class CurrentStock
{
    /** The (organization_id, branch_id, medicine_id, expiry_date) index. Forced: without it MySQL may group the branch's
     *  batches through the branch_id foreign-key index and a temporary table (EXPLAIN, plan D18). */
    private const STOCK_INDEX = 'medicine_batches_stock_index';

    /**
     * The casts of the figures addTo() adds. Named once so a query that wraps addTo() rows (the L17 reports combine one
     * addTo() query per branch in a subquery) reads them back exactly as addTo() does.
     */
    public const FIGURE_CASTS = [
        'saleable_stock' => 'integer',
        'physical_stock' => 'integer',
        'batch_count' => 'integer',
        'nearest_expiry' => 'date',
        'stock_status' => StockStatus::class,
        'expiry_risk' => ExpiryRisk::class,
    ];

    public function __construct(
        public readonly int $organizationId,
        public readonly Branch $branch,
        public readonly CarbonImmutable $today,
        public readonly int $warningDays,
    ) {}

    /** The signed-in user's organization, the ACTIVE branch (never one from the browser) and today in Africa/Kampala. */
    public static function forRequest(Request $request): self
    {
        $branch = app(ActiveBranch::class)->current($request);
        abort_if($branch === null, 403);
        $organizationId = $request->user()->organization_id;

        return new self($organizationId, $branch, CarbonImmutable::today(), ExpiryWarning::days($organizationId));
    }

    /**
     * The same organization, "today" and warning days for another branch of the organization (the L17 "All Branches"
     * report scope: one CurrentStock per branch, so every branch is measured on the same day). Never a way to read a branch
     * from the browser: the caller lists the organization's branches itself.
     */
    public function forBranch(Branch $branch): self
    {
        if ((int) $branch->organization_id !== $this->organizationId) {
            throw new \InvalidArgumentException('The branch belongs to another organization.');
        }

        return new self($this->organizationId, $branch, $this->today, $this->warningDays);
    }

    /** The last day that is still "Expiring Soon": exactly today + the warning days, as ExpiryStatus::of() decides it. */
    public function warningUntil(): CarbonImmutable
    {
        return $this->today->addDays($this->warningDays);
    }

    /**
     * Adds the stock figures of the active branch to a medicines query: saleable_stock, physical_stock, batch_count,
     * nearest_expiry, stock_status (StockStatus) and expiry_risk (ExpiryRisk). One LEFT JOIN, so a medicine without a batch
     * gets 0 / Out of Stock / No Stock, and a list of any size runs the same queries. Qualify medicines columns
     * (`medicines.status`) when you filter after calling this. $onlyMedicineId narrows the batch totals to one medicine.
     *
     * @param  Builder<Medicine>  $medicines
     * @return Builder<Medicine>
     */
    public function addTo(Builder $medicines, ?int $onlyMedicineId = null): Builder
    {
        return $medicines
            ->leftJoinSub($this->batchTotals($onlyMedicineId), 'stock', 'stock.medicine_id', '=', 'medicines.id')
            ->select('medicines.*')
            ->selectRaw('COALESCE(stock.saleable_stock, 0) AS saleable_stock')
            ->selectRaw('COALESCE(stock.physical_stock, 0) AS physical_stock')
            ->selectRaw('COALESCE(stock.batch_count, 0) AS batch_count')
            ->selectRaw('stock.nearest_expiry AS nearest_expiry')
            ->selectRaw(self::statusSql().' AS stock_status')
            ->selectRaw(self::riskSql().' AS expiry_risk')
            ->withCasts(self::FIGURE_CASTS);
    }

    /**
     * Only medicines with this stock status, or with any of several (one or more statuses). Call it after addTo().
     *
     * @param  Builder<Medicine>  $medicines
     * @return Builder<Medicine>
     */
    public function whereStatus(Builder $medicines, StockStatus ...$statuses): Builder
    {
        return $medicines->whereRaw(self::statusSql().' IN ('.implode(', ', array_fill(0, count($statuses), '?')).')', array_map(fn (StockStatus $status): string => $status->value, $statuses));
    }

    /**
     * The Low Stock Alerts rows (frozen getLowStockAlerts): ACTIVE medicines whose status is Low Stock or Out of Stock, or
     * only the one status given, with their figures. The same rule as summary()'s lowStock and outOfStock cards.
     *
     * Order: saleable stock (lowest first), then name, then id. That is the frozen "Out of Stock first" order without a
     * CASE: Out of Stock always has saleable = 0 and Low Stock always has saleable > 0, so Out of Stock sorts first.
     *
     * @return Builder<Medicine>
     */
    public function lowStockAlerts(?StockStatus $only = null): Builder
    {
        $medicines = $this->addTo(Medicine::forOrganization($this->organizationId))
            ->where('medicines.status', RecordStatus::Active->value);

        return $this->whereStatus($medicines, ...($only ? [$only] : [StockStatus::LowStock, StockStatus::OutOfStock]))
            ->orderBy('saleable_stock')
            ->orderBy('medicines.name')
            ->orderBy('medicines.id');
    }

    /**
     * Only medicines with this expiry risk. Call it after addTo().
     *
     * @param  Builder<Medicine>  $medicines
     * @return Builder<Medicine>
     */
    public function whereRisk(Builder $medicines, ExpiryRisk $risk): Builder
    {
        return $medicines->whereRaw(self::riskSql().' = ?', [$risk->value]);
    }

    /**
     * The Expiry Alerts rows (frozen getExpiryAlertBatches): the ACTIVE branch's batches with stock left whose ExpiryStatus
     * is Expired or Expiring Soon (or only the one status given), of every medicine, Active or Inactive (an inactive
     * medicine's expired stock still has to be written off). The same bound dates and comparisons as ExpiryStatus::of()
     * and summary()'s expiredBatches, expiringBatches and unitsAtRisk. A sold-out or written-off batch (0 left) is not one.
     *
     * Order: expiry date, then id. That is the frozen "Expired first" order without a CASE: every Expired date is before
     * today, and every Expiring Soon date is today or later, so all Expired batches sort first.
     *
     * @return Builder<MedicineBatch>
     */
    public function expiryAlerts(?ExpiryStatus $only = null): Builder
    {
        $today = $this->today->toDateString();

        return MedicineBatch::forOrganization($this->organizationId)
            ->inBranch($this->branch)
            ->where('quantity_remaining', '>', 0)
            ->where('expiry_date', '<=', $this->warningUntil()->toDateString())
            ->when($only === ExpiryStatus::Expired, fn (Builder $query) => $query->where('expiry_date', '<', $today))
            ->when($only === ExpiryStatus::ExpiringSoon, fn (Builder $query) => $query->where('expiry_date', '>=', $today))
            ->when($only === ExpiryStatus::Safe, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->orderBy('expiry_date')
            ->orderBy('id');
    }

    /** Whole days from this request's today to the batch's expiry date: negative once expired, 0 on its last day. */
    public function daysToExpiry(MedicineBatch $batch): int
    {
        return (int) round($this->today->diffInDays($batch->expiry_date->toDateString()));
    }

    /** The frozen alerts.js daysLabel(): "Expired 3 days ago", "Expires today", "Expires in 1 day" (singular for 1). */
    public function expiryDaysLabel(MedicineBatch $batch): string
    {
        $days = $this->daysToExpiry($batch);
        $count = fn (int $number): string => $number.' '.($number === 1 ? 'day' : 'days');

        return match (true) {
            $days < 0 => 'Expired '.$count(-$days).' ago',
            $days === 0 => 'Expires today',
            default => 'Expires in '.$count($days),
        };
    }

    /** One medicine with its figures (Stock Details, Medicine Details): the same SQL as the lists. */
    public function forMedicine(Medicine $medicine): Medicine
    {
        return $this->addTo(Medicine::forOrganization($this->organizationId)->whereKey($medicine->id), $medicine->id)
            ->with('category:id,name')
            ->firstOrFail();
    }

    /**
     * The Current Stock cards (frozen stock.js listing()) and the alert cards (alerts.js, L15). The three medicine figures
     * count ACTIVE medicines only; the batch figures count every batch with stock in the branch, whatever its medicine's
     * status. Filters never change them.
     *
     *   expiringBatches   batches with stock that are Expiring Soon
     *   expiredQuantity   remaining units of batches that are Expired
     *   expiredBatches    batches with stock that are Expired (the Expiry Alerts card)
     *   unitsAtRisk       remaining units of every Expired or Expiring Soon batch (the Expiry Alerts card)
     *
     * @return array{saleableUnits: int, lowStock: int, outOfStock: int, expiringBatches: int, expiredQuantity: int, expiredBatches: int, unitsAtRisk: int}
     */
    public function summary(): array
    {
        $medicines = Medicine::forOrganization($this->organizationId)
            ->where('medicines.status', RecordStatus::Active->value)
            ->leftJoinSub($this->batchTotals(null), 'stock', 'stock.medicine_id', '=', 'medicines.id')
            ->toBase()
            ->selectRaw('COALESCE(SUM(stock.saleable_stock), 0) AS saleable_units')
            ->selectRaw('COALESCE(SUM('.self::statusSql().' = ?), 0) AS low_stock', [StockStatus::LowStock->value])
            ->selectRaw('COALESCE(SUM('.self::statusSql().' = ?), 0) AS out_of_stock', [StockStatus::OutOfStock->value])
            ->first();

        $batches = MedicineBatch::forOrganization($this->organizationId)
            ->inBranch($this->branch)
            ->toBase()
            ->forceIndex(self::STOCK_INDEX)
            ->where('quantity_remaining', '>', 0)
            ->selectRaw('COALESCE(SUM(expiry_date >= ? AND expiry_date <= ?), 0) AS expiring_batches', [$this->today->toDateString(), $this->warningUntil()->toDateString()])
            ->selectRaw('COALESCE(SUM(CASE WHEN expiry_date < ? THEN quantity_remaining ELSE 0 END), 0) AS expired_quantity', [$this->today->toDateString()])
            ->selectRaw('COALESCE(SUM(expiry_date < ?), 0) AS expired_batches', [$this->today->toDateString()])
            ->selectRaw('COALESCE(SUM(CASE WHEN expiry_date <= ? THEN quantity_remaining ELSE 0 END), 0) AS units_at_risk', [$this->warningUntil()->toDateString()])
            ->first();

        return [
            'saleableUnits' => (int) $medicines->saleable_units,
            'lowStock' => (int) $medicines->low_stock,
            'outOfStock' => (int) $medicines->out_of_stock,
            'expiringBatches' => (int) $batches->expiring_batches,
            'expiredQuantity' => (int) $batches->expired_quantity,
            'expiredBatches' => (int) $batches->expired_batches,
            'unitsAtRisk' => (int) $batches->units_at_risk,
        ];
    }

    /**
     * Every remaining unit of the branch's batches, expired included, of every medicine of the organization, Active or
     * Inactive (the Inventory Report's Physical Units card, L17A). It is summary()'s medicine query without the Active
     * filter, adding up the same physical_stock as addTo(), so it always equals the Physical column of every medicine.
     */
    public function physicalUnits(): int
    {
        return (int) Medicine::forOrganization($this->organizationId)
            ->leftJoinSub($this->batchTotals(null), 'stock', 'stock.medicine_id', '=', 'medicines.id')
            ->toBase()
            ->sum('stock.physical_stock');
    }

    /** A batch's Expiry Status for this request's today (section 30). */
    public function expiryStatusOf(MedicineBatch $batch): ExpiryStatus
    {
        return $batch->expiryStatus($this->today, $this->warningDays);
    }

    /** Available / Depleted (frozen batch-details.js): only the remaining quantity counts. */
    public function isAvailable(MedicineBatch $batch): bool
    {
        return $batch->quantity_remaining > 0;
    }

    /** Saleable (frozen batch-details.js, section 31): stock left, not expired, and the medicine Active. */
    public function isSaleable(MedicineBatch $batch, Medicine $medicine): bool
    {
        return $this->isAvailable($batch)
            && $this->expiryStatusOf($batch) !== ExpiryStatus::Expired
            && $medicine->status === RecordStatus::Active;
    }

    /**
     * One row per medicine of the active branch's batches. The dates are bound values (see the class comment).
     */
    private function batchTotals(?int $medicineId): QueryBuilder
    {
        $today = $this->today->toDateString();

        return DB::table('medicine_batches')
            ->forceIndex(self::STOCK_INDEX)
            ->select('medicine_id')
            ->selectRaw('SUM(CASE WHEN expiry_date >= ? THEN quantity_remaining ELSE 0 END) AS saleable_stock', [$today])
            ->selectRaw('SUM(quantity_remaining) AS physical_stock')
            ->selectRaw('COUNT(*) AS batch_count')
            ->selectRaw('SUM(quantity_remaining > 0) AS batches_with_stock')
            ->selectRaw('MIN(CASE WHEN quantity_remaining > 0 AND expiry_date >= ? THEN expiry_date END) AS nearest_expiry', [$today])
            ->selectRaw('MAX(quantity_remaining > 0 AND expiry_date < ?) AS has_expired_stock', [$today])
            ->selectRaw('MAX(quantity_remaining > 0 AND expiry_date >= ? AND expiry_date <= ?) AS has_expiring_stock', [$today, $this->warningUntil()->toDateString()])
            ->where('organization_id', $this->organizationId)
            ->where('branch_id', $this->branch->id)
            ->when($medicineId, fn (QueryBuilder $query, int $id) => $query->where('medicine_id', $id))
            ->groupBy('medicine_id');
    }

    /** The StockStatus rule in SQL (needs the `stock` join of addTo() or summary()). */
    private static function statusSql(): string
    {
        return sprintf(
            "(CASE WHEN COALESCE(stock.saleable_stock, 0) = 0 THEN '%s' WHEN COALESCE(stock.saleable_stock, 0) <= medicines.reorder_level THEN '%s' ELSE '%s' END)",
            StockStatus::OutOfStock->value, StockStatus::LowStock->value, StockStatus::InStock->value,
        );
    }

    /** The ExpiryRisk rule in SQL (the frozen risk(): batches with stock only). */
    private static function riskSql(): string
    {
        return sprintf(
            "(CASE WHEN COALESCE(stock.batches_with_stock, 0) = 0 THEN '%s' WHEN stock.has_expired_stock = 1 THEN '%s' WHEN stock.has_expiring_stock = 1 THEN '%s' ELSE '%s' END)",
            ExpiryRisk::NoStock->value, ExpiryRisk::ExpiredStockPresent->value, ExpiryRisk::ExpiringSoon->value, ExpiryRisk::Safe->value,
        );
    }
}
