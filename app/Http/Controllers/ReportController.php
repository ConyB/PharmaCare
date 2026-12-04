<?php

namespace App\Http\Controllers;

use App\Enums\ExpiryStatus;
use App\Enums\StockStatus;
use App\Models\MedicineBatch;
use App\Models\MedicineCategory;
use App\Support\Brand;
use App\Support\CurrentStock;
use App\Support\ListFilter;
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
     * The seven frozen tabs, in the frozen order (reports.js `configurations`). A tab without a route is built in L17B and
     * shows the shell's "… is not available yet." toast.
     */
    private const TABS = [
        'overview' => ['label' => 'Overview', 'icon' => 'chart-no-axes-combined', 'route' => null],
        'sales' => ['label' => 'Sales Report', 'icon' => 'trending-up', 'route' => null],
        'inventory' => ['label' => 'Inventory Report', 'icon' => 'package', 'route' => 'reports.inventory',
            'description' => 'Review physical and saleable inventory by branch.', 'statusLabel' => 'Stock Status', 'allStatuses' => 'All Statuses'],
        'purchases' => ['label' => 'Purchases Report', 'icon' => 'shopping-cart', 'route' => null],
        'low-stock' => ['label' => 'Low Stock Report', 'icon' => 'triangle-alert', 'route' => 'reports.low-stock',
            'description' => 'Review medicines requiring replenishment by branch.', 'statusLabel' => 'Stock Status', 'allStatuses' => 'All Statuses'],
        'expiry' => ['label' => 'Expiry Report', 'icon' => 'calendar-clock', 'route' => 'reports.expiry',
            'description' => 'Review batch-level expiry risk and remaining units.', 'statusLabel' => 'Expiry Status', 'allStatuses' => 'All Alerts'],
        'movements' => ['label' => 'Stock Movement Report', 'icon' => 'arrow-left-right', 'route' => null],
    ];

    /** The Overview is L17B; until then /reports opens the first stock report. */
    public function index(): RedirectResponse
    {
        return redirect()->route('reports.inventory');
    }

    public function inventory(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        $stock = CurrentStock::forRequest($request);
        $scope = ReportScope::fromRequest($request, $stock);
        $filters = $this->filters($stock, StockStatus::cases());
        $report = (new StockReports($scope))->inventory($filters['search'], $filters['categoryId'], $filters['status']);

        return $this->show($request, 'inventory', $scope, $filters, $report);
    }

    public function lowStock(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        $stock = CurrentStock::forRequest($request);
        $scope = ReportScope::fromRequest($request, $stock);
        // The Low Stock Alerts page's two statuses (deliberate, D26): the frozen report also offered "In Stock", which can
        // never match a low-stock row.
        $filters = $this->filters($stock, [StockStatus::LowStock, StockStatus::OutOfStock]);
        $report = (new StockReports($scope))->lowStock($filters['search'], $filters['categoryId'], $filters['status']);

        return $this->show($request, 'low-stock', $scope, $filters, $report);
    }

    public function expiry(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        $stock = CurrentStock::forRequest($request);
        $scope = ReportScope::fromRequest($request, $stock);
        $filters = $this->filters($stock, [ExpiryStatus::Expired, ExpiryStatus::ExpiringSoon]);
        $report = (new StockReports($scope))->expiry($filters['search'], $filters['categoryId'], $filters['status']);

        return $this->show($request, 'expiry', $scope, $filters, $report);
    }

    /**
     * The toolbar filters, read as the alert pages read them: plain text only, a category that is not the organization's
     * and a status that is not offered are no filter, never an error.
     *
     * @param  list<BackedEnum>  $statuses  the status values this report offers
     * @return array{search: string, categories: Collection<int, MedicineCategory>, categoryId: ?int, status: ?BackedEnum, statuses: list<BackedEnum>}
     */
    private function filters(CurrentStock $stock, array $statuses): array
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
     * @param  array{rows: LengthAwarePaginator<int, Model>, cards: array<string, int>}  $report
     */
    private function show(Request $request, string $tab, ReportScope $scope, array $filters, array $report): View|RedirectResponse
    {
        // A page number past the end (for example after filtering) goes to the last real page, as on Current Stock.
        if ($report['rows']->isEmpty() && $report['rows']->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($report['rows']->url($report['rows']->lastPage()));
        }

        return view('reports.show', [
            'tabs' => self::TABS,
            'current' => $tab,
            'tab' => self::TABS[$tab],
            'scope' => $scope,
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
