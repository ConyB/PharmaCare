<?php

namespace App\Http\Controllers;

use App\Enums\ExpiryStatus;
use App\Enums\MovementType;
use App\Enums\PaymentMethod;
use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Enums\StockStatus;
use App\Models\MedicineBatch;
use App\Models\MedicineCategory;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Support\Brand;
use App\Support\CurrentStock;
use App\Support\ListFilter;
use App\Support\PeriodReports;
use App\Support\ReportPeriod;
use App\Support\ReportScope;
use App\Support\StockReports;
use BackedEnum;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Reports (L17A, plan D26): read-only, for the Administrator and the Pharmacist (the Cashier gets 403 from the route's role
 * middleware). One short action per tab: read the filters, ask App\Support\StockReports for the rows and cards, return the
 * view. Every stock figure comes from App\Support\CurrentStock, so a report always equals Current Stock and the alert pages.
 * Nothing here writes, locks or caches.
 */
class ReportController extends Controller
{
    /**
     * The seven frozen tabs, in the frozen order (reports.js `configurations`), with the frozen descriptions. `period`:
     * the tab has the Period select (the frozen `reportDateRelevant`); the others are "As of today". A tab without a route
     * is not built yet and shows the shell's "… is not available yet." toast.
     */
    private const TABS = [
        'overview' => ['label' => 'Overview', 'icon' => 'chart-no-axes-combined', 'route' => 'reports.index', 'period' => true,
            'description' => 'Review pharmacy performance, inventory and operational activity.'],
        'sales' => ['label' => 'Sales Report', 'icon' => 'trending-up', 'route' => 'reports.sales', 'period' => true,
            'description' => 'Review completed sales using historical transaction totals.'],
        'inventory' => ['label' => 'Inventory Report', 'icon' => 'package', 'route' => 'reports.inventory', 'period' => false,
            'description' => 'Review physical and saleable inventory by branch.', 'statusLabel' => 'Stock Status', 'allStatuses' => 'All Statuses'],
        'purchases' => ['label' => 'Purchases Report', 'icon' => 'shopping-cart', 'route' => 'reports.purchases', 'period' => true,
            'description' => 'Review procurement activity and historical purchase totals.'],
        'low-stock' => ['label' => 'Low Stock Report', 'icon' => 'triangle-alert', 'route' => 'reports.low-stock', 'period' => false,
            'description' => 'Review medicines requiring replenishment by branch.', 'statusLabel' => 'Stock Status', 'allStatuses' => 'All Statuses'],
        'expiry' => ['label' => 'Expiry Report', 'icon' => 'calendar-clock', 'route' => 'reports.expiry', 'period' => false,
            'description' => 'Review batch-level expiry risk and remaining units.', 'statusLabel' => 'Expiry Status', 'allStatuses' => 'All Alerts'],
        'movements' => ['label' => 'Stock Movement Report', 'icon' => 'arrow-left-right', 'route' => 'reports.movements', 'period' => true,
            'description' => 'Review the immutable inventory movement ledger.'],
    ];

    /**
     * The Overview (L17B): four cards from the reports' own card methods and links to the six reports. Its figures are
     * sales, purchases and stock, so it asks the three abilities those reports ask.
     */
    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Sale::class);
        Gate::authorize('viewAny', Purchase::class);
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        $report = (new PeriodReports($scope, $period, $request->user()))->overview(new StockReports($scope));

        // No Search on the Overview (deliberate difference, D26): its cards follow the scope and the period only.
        return $this->show($request, 'overview', $scope, $period, ['search' => ''], $report);
    }

    public function sales(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Sale::class);

        [$scope, $period] = $this->context($request);
        // Read as Sales History reads them: a value that is not offered is no filter.
        $filters = [
            'search' => ListFilter::text('search'),
            'payment' => PaymentMethod::tryFrom(ListFilter::text('payment')),
            'status' => SaleStatus::tryFrom(ListFilter::text('status')),
        ];
        $report = (new PeriodReports($scope, $period, $request->user()))->sales($filters['search'], $filters['payment'], $filters['status']);

        return $this->show($request, 'sales', $scope, $period, $filters, $report);
    }

    public function purchases(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Purchase::class);

        [$scope, $period] = $this->context($request);
        // The Purchases list's Supplier filter: every supplier of the organization, Inactive ones too (they may have
        // purchases); an id that is not in the list is no filter.
        $suppliers = Supplier::forOrganization($scope->stock->organizationId)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $wantedSupplier = ListFilter::text('supplier');
        $filters = [
            'search' => ListFilter::text('search'),
            'suppliers' => $suppliers,
            'supplierId' => ctype_digit($wantedSupplier) && $suppliers->contains('id', (int) $wantedSupplier) ? (int) $wantedSupplier : null,
            'status' => PurchaseStatus::tryFrom(ListFilter::text('status')),
        ];
        $report = (new PeriodReports($scope, $period, $request->user()))->purchases($filters['search'], $filters['supplierId'], $filters['status']);

        return $this->show($request, 'purchases', $scope, $period, $filters, $report);
    }

    public function movements(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', StockMovement::class);

        [$scope, $period] = $this->context($request);
        // All seven types are offered (D26), not only those present as on the Stock Movements page: a type is a fact of the
        // ledger, not of one branch. A value that is not a type is no filter.
        $filters = [
            'search' => ListFilter::text('search'),
            'type' => MovementType::tryFrom(ListFilter::text('type')),
        ];
        $report = (new PeriodReports($scope, $period, $request->user()))->movements($filters['search'], $filters['type']);

        return $this->show($request, 'movements', $scope, $period, $filters, $report);
    }

    public function inventory(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->stockFilters($scope->stock, StockStatus::cases());
        $report = (new StockReports($scope))->inventory($filters['search'], $filters['categoryId'], $filters['status']);

        return $this->show($request, 'inventory', $scope, $period, $filters, $report);
    }

    public function lowStock(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        // The Low Stock Alerts page's two statuses (deliberate, D26): the frozen report also offered "In Stock", which can
        // never match a low-stock row.
        $filters = $this->stockFilters($scope->stock, [StockStatus::LowStock, StockStatus::OutOfStock]);
        $report = (new StockReports($scope))->lowStock($filters['search'], $filters['categoryId'], $filters['status']);

        return $this->show($request, 'low-stock', $scope, $period, $filters, $report);
    }

    public function expiry(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->stockFilters($scope->stock, [ExpiryStatus::Expired, ExpiryStatus::ExpiringSoon]);
        $report = (new StockReports($scope))->expiry($filters['search'], $filters['categoryId'], $filters['status']);

        return $this->show($request, 'expiry', $scope, $period, $filters, $report);
    }

    /**
     * The scope and the period of this request, both from the ONE CurrentStock (the active branch and the one "today").
     * The stock tabs read the period too: they ignore it, but keep it on their links and in their toolbar, as the frozen
     * tabs kept `filters.period`.
     *
     * @return array{0: ReportScope, 1: ReportPeriod}
     */
    private function context(Request $request): array
    {
        $scope = ReportScope::fromRequest($request, CurrentStock::forRequest($request));

        return [$scope, ReportPeriod::fromRequest($scope->stock->today)];
    }

    /**
     * The stock tabs' toolbar filters, read as the alert pages read them: plain text only, a category that is not the
     * organization's and a status that is not offered are no filter, never an error.
     *
     * @param  list<BackedEnum>  $statuses  the status values this report offers
     * @return array{search: string, categories: Collection<int, MedicineCategory>, categoryId: ?int, status: ?BackedEnum, statuses: list<BackedEnum>}
     */
    private function stockFilters(CurrentStock $stock, array $statuses): array
    {
        $categories = MedicineCategory::forOrganization($stock->organizationId)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $wantedCategory = ListFilter::text('category');
        $wantedStatus = ListFilter::text('status');

        return [
            'search' => ListFilter::text('search'),
            'categories' => $categories,
            'categoryId' => ctype_digit($wantedCategory) && $categories->contains('id', (int) $wantedCategory) ? (int) $wantedCategory : null,
            'status' => collect($statuses)->first(fn (BackedEnum $status): bool => $status->value === $wantedStatus),
            'statuses' => $statuses,
        ];
    }

    /**
     * The page: the shell (heading, toolbar, tabs, print header and footer) around the report's cards and table.
     *
     * @param  array<string, mixed>  $filters
     * @param  array{rows?: LengthAwarePaginator<int, Model>, cards: array<string, mixed>}  $report
     */
    private function show(Request $request, string $tab, ReportScope $scope, ReportPeriod $period, array $filters, array $report): View|RedirectResponse
    {
        // A page number past the end (for example after filtering) goes to the last real page, as on Current Stock.
        if (isset($report['rows']) && $report['rows']->isEmpty() && $report['rows']->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($report['rows']->url($report['rows']->lastPage()));
        }

        return view('reports.show', [
            'tabs' => self::TABS,
            'current' => $tab,
            'tab' => self::TABS[$tab],
            'scope' => $scope,
            'period' => $period,
            'report' => $report,
            'isAdministrator' => $request->user()->isAdministrator(),
            // The same name as the page title and the top bar (system_settings, through Brand).
            'pharmacyName' => Brand::forOrganization($scope->stock->organizationId)->name,
            // The ONE clock read of a report: when it was generated (a timestamp, like a receipt's "Printed" line). Every
            // figure uses CurrentStock's "today" instead, shown as "As of"; across midnight the two can name different days.
            'generatedAt' => now(),
            ...$filters,
        ]);
    }
}
