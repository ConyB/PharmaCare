<?php

namespace App\Support;

use App\Enums\PrescriptionStatus;
use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Enums\SaleStatus;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\Prescription;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Policies\PrescriptionPolicy;
use App\Policies\SalePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as BaseCollection;

/**
 * The figures and tables of the three dashboards (L16, plan D25). READ-ONLY: nothing here writes, locks or caches.
 *
 * Every method calls code that already exists for the module page the figure belongs to (CurrentStock, the policies'
 * limitToVisible(), the list queries' scopes and order), so a dashboard figure always equals its module page; no rule
 * is written a second time. Everything is for the ACTIVE branch (the CurrentStock branch), except Active Medicines,
 * which counts the organization's catalog as the Medicines page card does.
 *
 * ONE "today" per request: the CurrentStock object reads it once (Africa/Kampala), and every date bound here is built
 * from that same value and bound as a value, never CURDATE() or NOW() in SQL. So a dashboard built across midnight
 * never mixes two days, and the sales windows mean exactly Sales History's Date presets.
 */
class DashboardData
{
    /** @var array{saleableUnits: int, lowStock: int, outOfStock: int, expiringBatches: int, expiredQuantity: int, expiredBatches: int, unitsAtRisk: int}|null */
    private ?array $summary = null;

    public function __construct(
        private readonly User $user,
        public readonly CurrentStock $stock,
    ) {}

    /** The signed-in user, the ACTIVE branch and today in Africa/Kampala (all through CurrentStock::forRequest()). */
    public static function forRequest(Request $request): self
    {
        return new self($request->user(), CurrentStock::forRequest($request));
    }

    /**
     * The Current Stock and alert-page cards (CurrentStock::summary()), run ONCE per request however many cards use it.
     *
     * @return array{saleableUnits: int, lowStock: int, outOfStock: int, expiringBatches: int, expiredQuantity: int, expiredBatches: int, unitsAtRisk: int}
     */
    public function stockSummary(): array
    {
        return $this->summary ??= $this->stock->summary();
    }

    /**
     * The organization's Active medicines: the Medicines page "Active" card (MedicineController counts the same scope
     * grouped by status; the catalog is organization-wide, so this is the one figure that is not per branch).
     */
    public function activeMedicines(): int
    {
        return Medicine::forOrganization($this->stock->organizationId)
            ->where('status', RecordStatus::Active->value)
            ->count();
    }

    /**
     * Today's Completed sales the user may see (the Cashier's own; every seller's for the other roles): what Sales
     * History shows with Date = Today and Status = Completed. A cancelled sale never counts.
     *
     * The total is the DECIMAL text MySQL returns for SUM(total_amount) ("75000.50"), handed to Money::ugx() as text:
     * never cast to a float, so no cent is lost.
     *
     * @return array{total: string, transactions: int}
     */
    public function todaysSales(): array
    {
        $row = $this->completedSales()
            ->where('sale_date', '>=', $this->todayStart())
            ->where('sale_date', '<', $this->tomorrowStart())
            ->toBase()
            ->selectRaw('COUNT(*) AS transactions, COALESCE(SUM(total_amount), 0) AS total')
            ->first();

        return ['total' => (string) $row->total, 'transactions' => (int) $row->transactions];
    }

    /**
     * The newest Completed sales the user may see, in the Sales History order (newest sale_date, then id), so the
     * table is the first Completed rows of that page.
     *
     * @return Collection<int, Sale>
     */
    public function recentSales(int $limit = 5): Collection
    {
        return $this->completedSales()
            ->with(['customer:id,name', 'user:id,name'])
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The newest RECEIVED purchases of the branch (Recent Purchases and Recent Receiving share this method).
     *
     * Ordered by received_at, as the frozen panel does (newest receiving activity first), not by the Purchases list's
     * purchase date: plan D25 decision 5 replaces the D16 note. Only PurchaseService::receive() makes a purchase
     * Received, and it sets received_at in the same save, so a Received purchase always has it (a NULL would sort last).
     * The scopes and the status are the Purchases list's own (forOrganization, inBranch, Status = Received).
     *
     * @return Collection<int, Purchase>
     */
    public function recentReceivedPurchases(int $limit = 3): Collection
    {
        return Purchase::forOrganization($this->stock->organizationId)
            ->inBranch($this->stock->branch)
            ->where('status', PurchaseStatus::Received->value)
            ->with('supplier:id,name')
            ->withCount('items')
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The best-selling medicines by units over Sales History's "Last 30 Days" window (today and the 29 days before; that
     * preset has a start and no end), Completed sales only, ties by the medicine's current name, then its id.
     *
     * The sales are chosen in a SUBQUERY built by SalePolicy::limitToVisible(), so the visibility rule is not written
     * again; joining sales directly would also make its unqualified organization_id ambiguous next to medicines.
     *
     * @return BaseCollection<int, object{medicine_id: int, name: string, units: string}>
     */
    public function topSellingMedicines(int $limit = 4): BaseCollection
    {
        $sales = $this->completedSales()
            ->where('sale_date', '>=', $this->stock->today->subDays(29)->format('Y-m-d H:i:s'))
            ->select('id');

        return SaleItem::query()
            ->join('medicines', 'medicines.id', '=', 'sale_items.medicine_id')
            ->whereIn('sale_items.sale_id', $sales)
            ->groupBy('sale_items.medicine_id', 'medicines.name')
            ->orderByDesc('units')
            ->orderBy('medicines.name')
            ->orderBy('sale_items.medicine_id')
            ->limit($limit)
            ->toBase()
            ->selectRaw('sale_items.medicine_id, medicines.name, SUM(sale_items.quantity) AS units')
            ->get();
    }

    /**
     * Prescriptions awaiting dispensing in the branch: Pending AND Processing, as the frozen dashboard counts them.
     * Processing still awaits dispensing (only the dispensing checkout makes one Dispensed), and both are exactly the
     * statuses PrescriptionStatus::isOpen() calls open, so the rule is not written again. Equals the Prescriptions list
     * with Status = Pending plus Status = Processing.
     */
    public function openPrescriptionCount(): int
    {
        return $this->openPrescriptionQuery()->count();
    }

    /**
     * The newest open prescriptions in the Prescriptions list order (newest prescription_date, then id).
     *
     * @return Collection<int, Prescription>
     */
    public function openPrescriptions(int $limit = 4): Collection
    {
        return $this->openPrescriptionQuery()
            ->with('customer:id,name')
            ->orderByDesc('prescription_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * The first rows of the Expiry Alerts page (CurrentStock::expiryAlerts(): Expired first, then by expiry date).
     *
     * @return Collection<int, MedicineBatch>
     */
    public function expiryAlertRows(int $limit = 4): Collection
    {
        return $this->stock->expiryAlerts()->with('medicine:id,name')->limit($limit)->get();
    }

    /**
     * The first rows of the Low Stock Alerts page (CurrentStock::lowStockAlerts(): Out of Stock first), each with its
     * saleable stock, reorder level and stock status.
     *
     * @return Collection<int, Medicine>
     */
    public function lowStockRows(int $limit = 4): Collection
    {
        return $this->stock->lowStockAlerts()->limit($limit)->get();
    }

    /**
     * The open prescriptions this user may see in the active branch. PrescriptionPolicy::limitToVisible() decides who
     * sees prescriptions at all (never the Cashier); it is organization-wide for the Administrator's customer page, so
     * the branch is added here explicitly, as on the Prescriptions list (for the Pharmacist it is the same condition).
     *
     * @return Builder<Prescription>
     */
    private function openPrescriptionQuery(): Builder
    {
        $open = array_values(array_filter(PrescriptionStatus::cases(), fn (PrescriptionStatus $status): bool => $status->isOpen()));

        return PrescriptionPolicy::limitToVisible(Prescription::query(), $this->user, $this->stock->branch)
            ->inBranch($this->stock->branch)
            ->whereIn('status', array_map(fn (PrescriptionStatus $status): string => $status->value, $open));
    }

    /**
     * The Completed sales this user may see in the active branch: SalePolicy decides whose (the one visibility rule).
     *
     * @return Builder<Sale>
     */
    private function completedSales(): Builder
    {
        return SalePolicy::limitToVisible(Sale::query(), $this->user, $this->stock->branch)
            ->where('status', SaleStatus::Completed->value);
    }

    /** Today 00:00 in Africa/Kampala, as Sales History binds its Date = Today preset. */
    private function todayStart(): string
    {
        return $this->stock->today->format('Y-m-d H:i:s');
    }

    /** Tomorrow 00:00: the exclusive end of "today". */
    private function tomorrowStart(): string
    {
        return $this->stock->today->addDay()->format('Y-m-d H:i:s');
    }
}
