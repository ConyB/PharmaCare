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
use App\Support\CsvExport;
use App\Support\CurrentStock;
use App\Support\ListFilter;
use App\Support\PeriodReports;
use App\Support\ReportPeriod;
use App\Support\ReportScope;
use App\Support\StockReports;
use BackedEnum;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports (plan D26): read-only, for the Administrator and the Pharmacist (the Cashier gets 403 from the route's role
 * middleware). Nothing here writes, locks or caches.
 *
 * - L17A: the shell and the three "As of today" stock reports (Inventory, Low Stock, Expiry) through App\Support\StockReports;
 *   every stock figure comes from App\Support\CurrentStock, so a report always equals Current Stock and the alert pages.
 * - L17B: the periods (App\Support\ReportPeriod), the Overview and the Sales, Purchases and Stock Movement reports through
 *   App\Support\PeriodReports, each from its module page's own scopes.
 * - L17C: Export CSV on the six report tabs (App\Support\CsvExport). An export action reads the SAME filters (the private
 *   ...Filters() methods) and the SAME query (the report classes' ...Rows() methods) as its page action, so the file always
 *   holds exactly the page's rows, every page of them.
 *
 * One short page action and one short export action per tab: authorize, read the scope, the period and the filters, ask the
 * report class, return the view or the file.
 */
class ReportController extends Controller
{
    /**
     * The seven frozen tabs, in the frozen order (reports.js `configurations`), with the frozen descriptions. `period`:
     * the tab has the Period select (the frozen `reportDateRelevant`); the others are "As of today". `export`: the tab's
     * CSV export route (L17C). The Overview has none: the frozen toolbar shows no Export CSV there, and its four cards are
     * summaries, not rows.
     */
    private const TABS = [
        'overview' => ['label' => 'Overview', 'icon' => 'chart-no-axes-combined', 'route' => 'reports.index', 'export' => null, 'period' => true,
            'description' => 'Review pharmacy performance, inventory and operational activity.'],
        'sales' => ['label' => 'Sales Report', 'icon' => 'trending-up', 'route' => 'reports.sales', 'export' => 'reports.sales.export', 'period' => true,
            'description' => 'Review completed sales using historical transaction totals.'],
        'inventory' => ['label' => 'Inventory Report', 'icon' => 'package', 'route' => 'reports.inventory', 'export' => 'reports.inventory.export', 'period' => false,
            'description' => 'Review physical and saleable inventory by branch.', 'statusLabel' => 'Stock Status', 'allStatuses' => 'All Statuses'],
        'purchases' => ['label' => 'Purchases Report', 'icon' => 'shopping-cart', 'route' => 'reports.purchases', 'export' => 'reports.purchases.export', 'period' => true,
            'description' => 'Review procurement activity and historical purchase totals.'],
        'low-stock' => ['label' => 'Low Stock Report', 'icon' => 'triangle-alert', 'route' => 'reports.low-stock', 'export' => 'reports.low-stock.export', 'period' => false,
            'description' => 'Review medicines requiring replenishment by branch.', 'statusLabel' => 'Stock Status', 'allStatuses' => 'All Statuses'],
        'expiry' => ['label' => 'Expiry Report', 'icon' => 'calendar-clock', 'route' => 'reports.expiry', 'export' => 'reports.expiry.export', 'period' => false,
            'description' => 'Review batch-level expiry risk and remaining units.', 'statusLabel' => 'Expiry Status', 'allStatuses' => 'All Alerts'],
        'movements' => ['label' => 'Stock Movement Report', 'icon' => 'arrow-left-right', 'route' => 'reports.movements', 'export' => 'reports.movements.export', 'period' => true,
            'description' => 'Review the immutable inventory movement ledger.'],
    ];

    /** The frozen warning toast of an export without rows (reports.js exportCsv()). */
    public const NO_ROWS_MESSAGE = 'There are no filtered report rows to export.';

    /**
     * The Low Stock report's two statuses, the Low Stock Alerts page's (deliberate, D26): the frozen report also offered
     * "In Stock", which can never match a low-stock row.
     */
    private const LOW_STOCK_STATUSES = [StockStatus::LowStock, StockStatus::OutOfStock];

    private const EXPIRY_STATUSES = [ExpiryStatus::Expired, ExpiryStatus::ExpiringSoon];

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
        $filters = $this->salesFilters();
        $report = (new PeriodReports($scope, $period, $request->user()))->sales($filters['search'], $filters['payment'], $filters['status']);

        return $this->show($request, 'sales', $scope, $period, $filters, $report);
    }

    public function salesExport(Request $request): StreamedResponse|RedirectResponse
    {
        Gate::authorize('viewAny', Sale::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->salesFilters();
        $reports = new PeriodReports($scope, $period, $request->user());

        return $this->export($request, 'sales', $scope, $period, $reports->salesRows($filters['search'], $filters['payment'], $filters['status']), $reports->salesColumns());
    }

    public function purchases(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Purchase::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->purchaseFilters($scope);
        $report = (new PeriodReports($scope, $period, $request->user()))->purchases($filters['search'], $filters['supplierId'], $filters['status']);

        return $this->show($request, 'purchases', $scope, $period, $filters, $report);
    }

    public function purchasesExport(Request $request): StreamedResponse|RedirectResponse
    {
        Gate::authorize('viewAny', Purchase::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->purchaseFilters($scope);
        $reports = new PeriodReports($scope, $period, $request->user());

        return $this->export($request, 'purchases', $scope, $period, $reports->purchasesRows($filters['search'], $filters['supplierId'], $filters['status']), $reports->purchasesColumns());
    }

    public function movements(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', StockMovement::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->movementFilters();
        $report = (new PeriodReports($scope, $period, $request->user()))->movements($filters['search'], $filters['type']);

        return $this->show($request, 'movements', $scope, $period, $filters, $report);
    }

    public function movementsExport(Request $request): StreamedResponse|RedirectResponse
    {
        Gate::authorize('viewAny', StockMovement::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->movementFilters();
        $reports = new PeriodReports($scope, $period, $request->user());

        return $this->export($request, 'movements', $scope, $period, $reports->movementsRows($filters['search'], $filters['type']), $reports->movementsColumns());
    }

    public function inventory(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->stockFilters($scope->stock, StockStatus::cases());
        $report = (new StockReports($scope))->inventory($filters['search'], $filters['categoryId'], $filters['status']);

        return $this->show($request, 'inventory', $scope, $period, $filters, $report);
    }

    public function inventoryExport(Request $request): StreamedResponse|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->stockFilters($scope->stock, StockStatus::cases());
        $reports = new StockReports($scope);

        return $this->export($request, 'inventory', $scope, $period, $reports->inventoryRows($filters['search'], $filters['categoryId'], $filters['status']), $reports->inventoryColumns());
    }

    public function lowStock(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->stockFilters($scope->stock, self::LOW_STOCK_STATUSES);
        $report = (new StockReports($scope))->lowStock($filters['search'], $filters['categoryId'], $filters['status']);

        return $this->show($request, 'low-stock', $scope, $period, $filters, $report);
    }

    public function lowStockExport(Request $request): StreamedResponse|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->stockFilters($scope->stock, self::LOW_STOCK_STATUSES);
        $reports = new StockReports($scope);

        return $this->export($request, 'low-stock', $scope, $period, $reports->lowStockRows($filters['search'], $filters['categoryId'], $filters['status']), $reports->lowStockColumns());
    }

    public function expiry(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->stockFilters($scope->stock, self::EXPIRY_STATUSES);
        $report = (new StockReports($scope))->expiry($filters['search'], $filters['categoryId'], $filters['status']);

        return $this->show($request, 'expiry', $scope, $period, $filters, $report);
    }

    public function expiryExport(Request $request): StreamedResponse|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        [$scope, $period] = $this->context($request);
        $filters = $this->stockFilters($scope->stock, self::EXPIRY_STATUSES);
        $reports = new StockReports($scope);

        return $this->export($request, 'expiry', $scope, $period, $reports->expiryRows($filters['search'], $filters['categoryId'], $filters['status']), $reports->expiryColumns());
    }

    /**
     * The file of a report tab: every row of $rows (the tab's ...Rows() query, the one its page reads 8 rows of), with the
     * tab's columns, named "<report>-<scope>[-<period>]-<Kampala date>.csv".
     *
     * @param  array<string, \Closure(Model): (string|int)>  $columns
     */
    private function export(Request $request, string $tab, ReportScope $scope, ReportPeriod $period, Builder $rows, array $columns): StreamedResponse|RedirectResponse
    {
        // The zero-row check runs BEFORE the stream starts: once the first byte of a streamed file is sent, its headers are
        // gone and a redirect is impossible. So a bookmarked export whose rows are gone (or an invalid period, which
        // matches no row) goes back to its report, with the same query string and the frozen warning toast, and no file.
        if (! $rows->exists()) {
            return redirect()->route(self::TABS[$tab]['route'], $request->query())
                ->with('toast', ['type' => 'warning', 'message' => self::NO_ROWS_MESSAGE]);
        }

        // The stock tabs are "As of today": no period part. The date is the request's ONE "today" (CurrentStock's, Africa/
        // Kampala), never the clock, so the name always names the day the rows were measured for.
        $name = implode('-', array_filter([
            $tab,
            $scope->slug(),
            self::TABS[$tab]['period'] ? $period->slug() : null,
            $scope->stock->today->format('Y-m-d'),
        ]));

        return CsvExport::download($name.'.csv', $columns, $rows);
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
     * The Sales filters, read as Sales History reads them: a value that is not offered is no filter. Shared by the page
     * and its export, so both read the query string the same way.
     *
     * @return array{search: string, payment: ?PaymentMethod, status: ?SaleStatus}
     */
    private function salesFilters(): array
    {
        return [
            'search' => ListFilter::text('search'),
            'payment' => PaymentMethod::tryFrom(ListFilter::text('payment')),
            'status' => SaleStatus::tryFrom(ListFilter::text('status')),
        ];
    }

    /**
     * The Purchases filters. The Purchases list's Supplier filter: every supplier of the organization, Inactive ones too
     * (they may have purchases); an id that is not in the list is no filter. Shared by the page and its export.
     *
     * @return array{search: string, suppliers: Collection<int, Supplier>, supplierId: ?int, status: ?PurchaseStatus}
     */
    private function purchaseFilters(ReportScope $scope): array
    {
        $suppliers = Supplier::forOrganization($scope->stock->organizationId)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $wantedSupplier = ListFilter::text('supplier');

        return [
            'search' => ListFilter::text('search'),
            'suppliers' => $suppliers,
            'supplierId' => ctype_digit($wantedSupplier) && $suppliers->contains('id', (int) $wantedSupplier) ? (int) $wantedSupplier : null,
            'status' => PurchaseStatus::tryFrom(ListFilter::text('status')),
        ];
    }

    /**
     * The Stock Movement filters. All seven types are offered (D26), not only those present as on the Stock Movements
     * page: a type is a fact of the ledger, not of one branch. A value that is not a type is no filter. Shared by the page
     * and its export.
     *
     * @return array{search: string, type: ?MovementType}
     */
    private function movementFilters(): array
    {
        return [
            'search' => ListFilter::text('search'),
            'type' => MovementType::tryFrom(ListFilter::text('type')),
        ];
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
            // Export CSV (L17C) links to the export with THIS request's query string (the page number dropped: the file
            // holds every page), so it exports the rows on screen: a filter typed or chosen but not yet searched is not in
            // the address and is not exported. No query runs for it. The Overview has no export (null).
            'exportUrl' => self::TABS[$tab]['export'] === null ? null : route(self::TABS[$tab]['export'], Arr::except($request->query(), 'page')),
            ...$filters,
        ]);
    }
}
