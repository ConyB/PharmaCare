<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Enums\StockStatus;
use App\Http\Requests\StoreMedicineRequest;
use App\Http\Requests\UpdateMedicineRequest;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Services\CsvImport\CsvImportService;
use App\Services\CsvImport\MedicineCsvImport;
use App\Services\MedicineService;
use App\Support\CurrentStock;
use App\Support\ListFilter;
use App\Support\MedicineBatchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Inventory > Medicines (full pages, as in the frozen screen). The controller authorizes, reads and answers.
 * The stock columns, the Stock Status filter and the stock cards come from App\Support\CurrentStock for the active branch
 * (L11A); the details page shows the active branch's batches (L10) and stock summary (L11A).
 */
class MedicineController extends Controller
{
    private const PER_PAGE = 5;

    public function index(Request $request, CsvImportService $csvImport, MedicineCsvImport $import): View|RedirectResponse
    {
        Gate::authorize('viewAny', Medicine::class);

        $user = $request->user();
        $organizationId = $user->organization_id;
        $search = ListFilter::text('search');
        $status = ListFilter::status();
        // The stock columns, the Stock Status filter and the stock cards come from the one stock rule (L11A), for the
        // active branch. An unknown stock status is no filter.
        $stock = CurrentStock::forRequest($request);
        $stockStatus = StockStatus::tryFrom(ListFilter::text('stock'));

        // The Category filter lists the Active categories only. An id that is not in that list (unknown, another
        // organization's, inactive, not a number) is simply no filter. This is the Cashier's only use of categories.
        $categories = MedicineCategory::forOrganization($organizationId)->where('status', RecordStatus::Active)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $wantedCategory = ListFilter::text('category');
        $categoryId = ctype_digit($wantedCategory) && $categories->contains('id', (int) $wantedCategory) ? (int) $wantedCategory : null;

        $medicines = $stock->addTo(Medicine::forOrganization($organizationId)->with('category:id,name'))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match->where('medicines.name', 'like', $like)->orWhere('medicines.generic_name', 'like', $like)->orWhere('medicines.strength', 'like', $like));
            })
            ->when($categoryId, fn (Builder $query, int $id) => $query->where('medicines.medicine_category_id', $id))
            ->when($status, fn (Builder $query, RecordStatus $wanted) => $query->where('medicines.status', $wanted))
            ->when($stockStatus, fn (Builder $query, StockStatus $wanted) => $stock->whereStatus($query, $wanted))
            ->orderBy('medicines.name')
            ->orderBy('medicines.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($medicines->isEmpty() && $medicines->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($medicines->url($medicines->lastPage()));
        }

        // The summary counts the whole organization, whatever the filters are.
        $counts = Medicine::forOrganization($organizationId)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $active = (int) ($counts[RecordStatus::Active->value] ?? 0);

        return view('inventory.medicines.index', [
            'medicines' => $medicines,
            'categories' => $categories,
            'categoryId' => $categoryId,
            'stockStatus' => $stockStatus,
            'total' => $active + (int) ($counts[RecordStatus::Inactive->value] ?? 0),
            'active' => $active,
            // Low Stock, Out of Stock (Active medicines) and Expiring Batches: the same figures as Current Stock.
            'summary' => $stock->summary(),
            'warningDays' => $stock->warningDays,
            // The Add and import buttons and the Add-first empty state exist only for a user who may add medicines.
            'canManage' => $user->can('create', Medicine::class),
            'import' => $import,
            'importState' => $user->can('create', Medicine::class) ? $csvImport->pageState($import, $user) : null,
        ]);
    }

    /**
     * Every role sees the same page (frozen). The batch table and the Stock Summary are the ACTIVE branch's; the summary
     * figures come from the one stock rule (CurrentStock), so they equal Current Stock and Stock Details.
     */
    public function show(Request $request, Medicine $medicine): View
    {
        Gate::authorize('view', $medicine);

        $stock = CurrentStock::forRequest($request);

        return view('inventory.medicines.show', [
            'medicine' => $stock->forMedicine($medicine),
            'batchContext' => MedicineBatchContext::for($medicine, $stock),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Medicine::class);

        return view('inventory.medicines.create', ['categories' => $this->selectableCategories($request->user()->organization_id, null)]);
    }

    public function store(StoreMedicineRequest $request, MedicineService $service): RedirectResponse
    {
        // A Pharmacist's new medicine is always Active; only an Administrator's choice is used.
        $medicine = $service->create($request->user()->organization_id, $request->categoryId(), $request->medicineData(), $request->medicineStatus() ?? RecordStatus::Active);

        return redirect()->route('medicines.show', $medicine)->with('toast', ['type' => 'success', 'message' => 'Medicine added successfully.']);
    }

    public function edit(Request $request, Medicine $medicine): View
    {
        Gate::authorize('update', $medicine);

        return view('inventory.medicines.edit', [
            'medicine' => $medicine,
            'categories' => $this->selectableCategories($request->user()->organization_id, $medicine->medicine_category_id),
        ]);
    }

    public function update(UpdateMedicineRequest $request, Medicine $medicine, MedicineService $service): RedirectResponse
    {
        // The status is null for a Pharmacist, so an edit never changes it.
        $service->update($medicine, $request->categoryId(), $request->medicineData(), $request->medicineStatus());

        return redirect()->route('medicines.show', $medicine)->with('toast', ['type' => 'success', 'message' => 'Medicine updated successfully.']);
    }

    public function deactivate(Medicine $medicine): RedirectResponse
    {
        return $this->changeStatus($medicine, RecordStatus::Inactive, 'Medicine deactivated successfully.', 'This medicine is already inactive.');
    }

    public function activate(Medicine $medicine): RedirectResponse
    {
        return $this->changeStatus($medicine, RecordStatus::Active, 'Medicine activated successfully.', 'This medicine is already active.');
    }

    /**
     * One conditional UPDATE: it changes the row only if it is not already in the wanted status, so repeating the
     * request (or two at once) can never flip the status back.
     */
    private function changeStatus(Medicine $medicine, RecordStatus $wanted, string $success, string $already): RedirectResponse
    {
        Gate::authorize('changeStatus', $medicine);

        $changed = Medicine::forOrganization($medicine->organization_id)
            ->whereKey($medicine->id)
            ->where('status', '!=', $wanted->value)
            ->update(['status' => $wanted->value, 'updated_at' => now()]);

        return back()->with('toast', $changed > 0
            ? ['type' => 'success', 'message' => $success]
            : ['type' => 'info', 'message' => $already]);
    }

    /**
     * The categories the form may offer: the organization's Active ones, plus the medicine's current category when
     * it has since been deactivated (it stays selectable, labelled as in the prototype).
     *
     * @return Collection<int, MedicineCategory>
     */
    private function selectableCategories(int $organizationId, ?int $currentCategoryId): Collection
    {
        return MedicineCategory::forOrganization($organizationId)
            ->where(fn (Builder $query) => $query->where('status', RecordStatus::Active)->when($currentCategoryId, fn (Builder $q, int $id) => $q->orWhere('id', $id)))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'status']);
    }
}
