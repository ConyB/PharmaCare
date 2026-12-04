<?php

namespace App\Http\Controllers;

use App\Enums\ExpiryStatus;
use App\Enums\StockStatus;
use App\Models\MedicineBatch;
use App\Models\MedicineCategory;
use App\Support\CurrentStock;
use App\Support\ListFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Alerts > Low Stock and Expiry Alerts (L15): read-only, for every role, the ACTIVE branch only. Every card and row comes from
 * App\Support\CurrentStock, so the alert pages always show the same numbers as Current Stock and the Medicines list.
 * Nothing here writes, locks or stores an alert.
 */
class AlertController extends Controller
{
    /** The frozen alerts.js page size. */
    private const PER_PAGE = 4;

    public function lowStock(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        // ONE CurrentStock per request: one organization, the active branch and one "today" for the cards and the rows.
        $stock = CurrentStock::forRequest($request);
        $search = ListFilter::text('search');
        $categories = $this->categoriesOf($stock);
        $categoryId = $this->categoryIdFrom($categories);

        // Only the two frozen labels are filters; anything else ("In Stock", junk, an array) is no filter.
        $status = StockStatus::tryFrom(ListFilter::text('status'));
        $status = in_array($status, [StockStatus::LowStock, StockStatus::OutOfStock], true) ? $status : null;

        $medicines = $stock->lowStockAlerts($status)
            ->with('category:id,name')
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match->where('medicines.name', 'like', $like)
                    ->orWhere('medicines.generic_name', 'like', $like)
                    ->orWhere('medicines.strength', 'like', $like));
            })
            ->when($categoryId, fn (Builder $query, int $id) => $query->where('medicines.medicine_category_id', $id))
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page, as on Current Stock.
        if ($medicines->isEmpty() && $medicines->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($medicines->url($medicines->lastPage()));
        }

        return view('alerts.low-stock', [
            'summary' => $stock->summary(),
            'medicines' => $medicines,
            'categories' => $categories,
            'categoryId' => $categoryId,
            'status' => $status,
            'filtersActive' => $search !== '' || $categoryId !== null || $status !== null,
            // Decides only whether the rows show buttons (the frozen isOperational()); it is NOT a permission: the route
            // allows all three roles, and the Cashier sees the same rows with "Awareness only".
            'showActions' => Gate::any(['is-admin', 'is-pharmacist']),
        ]);
    }

    public function expiry(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        // ONE CurrentStock per request: the same "today" and warning days for the cards, the rows, the days labels and
        // the Batch Details modals, even if the clock passes midnight while the page is built.
        $stock = CurrentStock::forRequest($request);
        $search = ListFilter::text('search');
        $categories = $this->categoriesOf($stock);
        $categoryId = $this->categoryIdFrom($categories);

        // Only the two frozen labels are filters; "Safe", junk or an array is no filter.
        $status = ExpiryStatus::tryFrom(ListFilter::text('status'));
        $status = in_array($status, [ExpiryStatus::Expired, ExpiryStatus::ExpiringSoon], true) ? $status : null;

        // Decides only the row buttons and whether the Batch Details modals are rendered (the frozen isOperational()). It
        // is NOT a permission: the route allows all three roles, and the Cashier sees the same rows with "Awareness only".
        $showActions = Gate::any(['is-admin', 'is-pharmacist']);

        $batches = $stock->expiryAlerts($status)
            // `status` is needed for the modal's Saleability. The receiving relations feed only the modals, which the
            // Cashier never gets, so they are not even loaded for the Cashier.
            ->with('medicine:id,name,generic_name,strength,dosage_form,status')
            ->when($showActions, fn (Builder $query) => $query->with(['supplier:id,name', 'purchaseItem:id,purchase_id', 'purchaseItem.purchase:id,purchase_reference']))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match->where('batch_number', 'like', $like)
                    ->orWhereHas('medicine', fn (Builder $medicine) => $medicine->where(fn (Builder $name) => $name->where('name', 'like', $like)->orWhere('generic_name', 'like', $like))));
            })
            ->when($categoryId, fn (Builder $query, int $id) => $query->whereHas('medicine', fn (Builder $medicine) => $medicine->where('medicine_category_id', $id)))
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        if ($batches->isEmpty() && $batches->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($batches->url($batches->lastPage()));
        }

        return view('alerts.expiry', [
            'stock' => $stock,
            'branch' => $stock->branch,
            'summary' => $stock->summary(),
            'batches' => $batches,
            'categories' => $categories,
            'categoryId' => $categoryId,
            'status' => $status,
            'filtersActive' => $search !== '' || $categoryId !== null || $status !== null,
            'showActions' => $showActions,
        ]);
    }

    /**
     * Every category of the organization, as Current Stock lists them.
     *
     * @return Collection<int, MedicineCategory>
     */
    private function categoriesOf(CurrentStock $stock): Collection
    {
        return MedicineCategory::forOrganization($stock->organizationId)->orderBy('name')->orderBy('id')->get(['id', 'name']);
    }

    /**
     * The chosen category when it is one of the listed ones, else null (no filter).
     *
     * @param  Collection<int, MedicineCategory>  $categories
     */
    private function categoryIdFrom(Collection $categories): ?int
    {
        $wanted = ListFilter::text('category');

        return ctype_digit($wanted) && $categories->contains('id', (int) $wanted) ? (int) $wanted : null;
    }
}
