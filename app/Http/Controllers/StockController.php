<?php

namespace App\Http\Controllers;

use App\Enums\ExpiryRisk;
use App\Enums\StockStatus;
use App\Models\Medicine;
use App\Models\MedicineBatch;
use App\Models\MedicineCategory;
use App\Support\CurrentStock;
use App\Support\ListFilter;
use App\Support\StockAdjustmentToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Inventory > Current Stock (L11A). Every figure comes from App\Support\CurrentStock for the ACTIVE branch; nothing here
 * writes a batch, a movement or a quantity (the Administrator's Stock Details modals post to StockAdjustmentController).
 */
class StockController extends Controller
{
    private const PER_PAGE = 5;

    /** Stock Details shows 10 batches per page (approved for L11A: the frozen page shows them all). */
    private const BATCHES_PER_PAGE = 10;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);

        $stock = CurrentStock::forRequest($request);
        $search = ListFilter::text('search');

        // The frozen screen lists every category of the organization. An id that is not in the list is no filter.
        $categories = MedicineCategory::forOrganization($stock->organizationId)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $wantedCategory = ListFilter::text('category');
        $categoryId = ctype_digit($wantedCategory) && $categories->contains('id', (int) $wantedCategory) ? (int) $wantedCategory : null;

        // Unknown values are no filter. The Expiry State filter does not offer "No Stock" (frozen).
        $status = StockStatus::tryFrom(ListFilter::text('stock'));
        $risk = ExpiryRisk::tryFrom(ListFilter::text('expiry'));
        $risk = in_array($risk, ExpiryRisk::filterable(), true) ? $risk : null;

        // Inactive medicines are listed too, as in the frozen screen.
        $medicines = $stock->addTo(Medicine::forOrganization($stock->organizationId)->with('category:id,name'))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match->where('medicines.name', 'like', $like)->orWhere('medicines.generic_name', 'like', $like));
            })
            ->when($categoryId, fn (Builder $query, int $id) => $query->where('medicines.medicine_category_id', $id))
            ->when($status, fn (Builder $query, StockStatus $wanted) => $stock->whereStatus($query, $wanted))
            ->when($risk, fn (Builder $query, ExpiryRisk $wanted) => $stock->whereRisk($query, $wanted))
            ->orderBy('medicines.name')
            ->orderBy('medicines.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($medicines->isEmpty() && $medicines->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($medicines->url($medicines->lastPage()));
        }

        return view('inventory.stock.index', [
            'branch' => $stock->branch,
            'summary' => $stock->summary(),
            'medicines' => $medicines,
            'categories' => $categories,
            'categoryId' => $categoryId,
            'status' => $status,
            'risk' => $risk,
            'filtersActive' => $search !== '' || $categoryId !== null || $status !== null || $risk !== null,
        ]);
    }

    /**
     * Stock Details: one medicine's batches in the ACTIVE branch, 10 per page in the frozen order (expiry first, the id
     * breaks ties); the Stock Summary always covers every batch. Another organization's medicine is a 404 (route binding).
     * A medicine with no batch in this branch shows the frozen empty text.
     */
    public function show(Request $request, Medicine $medicine): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineBatch::class);
        Gate::authorize('view', $medicine);

        $stock = CurrentStock::forRequest($request);

        $batches = MedicineBatch::forOrganization($stock->organizationId)
            ->inBranch($stock->branch)
            ->where('medicine_id', $medicine->id)
            ->with(['supplier:id,name', 'purchaseItem:id,purchase_id', 'purchaseItem.purchase:id,purchase_reference'])
            ->orderBy('expiry_date')
            ->orderBy('id')
            ->paginate(self::BATCHES_PER_PAGE)
            ->withQueryString();

        if ($batches->isEmpty() && $batches->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($batches->url($batches->lastPage()));
        }

        // The Administrator's Adjust / Write Off modal lists EVERY batch of the medicine in the branch, not only this page's
        // (L11B), in the table's order. Nobody else gets the list, the modals or a token.
        $canAdjust = $request->user()->can('adjust', MedicineBatch::class);

        return view('inventory.stock.show', [
            'stock' => $stock,
            'branch' => $stock->branch,
            'medicine' => $stock->forMedicine($medicine),
            'batches' => $batches,
            'canAdjust' => $canAdjust,
            'adjustable' => $canAdjust ? MedicineBatch::forOrganization($stock->organizationId)
                ->inBranch($stock->branch)
                ->where('medicine_id', $medicine->id)
                ->orderBy('expiry_date')
                ->orderBy('id')
                ->get(['id', 'batch_number', 'expiry_date', 'quantity_received', 'quantity_remaining']) : collect(),
            // One one-time token per modal, new on every page load.
            'token' => $canAdjust ? StockAdjustmentToken::issue() : null,
            'openingToken' => $canAdjust ? StockAdjustmentToken::issue() : null,
        ]);
    }
}
