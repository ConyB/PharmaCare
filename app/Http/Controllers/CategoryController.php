<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\MedicineCategory;
use App\Services\CsvImport\CategoryCsvImport;
use App\Services\CsvImport\CsvImportService;
use App\Support\ListFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Inventory > Categories. The controller authorizes, saves and answers; there is no rule here
 * that needs a transaction. The field rules live in CategoryFieldRules (shared with the CSV import).
 */
class CategoryController extends Controller
{
    private const PER_PAGE = 5;

    /** How many medicine names the Category Details preview lists (the rest is "+N more"). */
    private const MEDICINE_PREVIEW = 4;

    public function index(Request $request, CsvImportService $csvImport, CategoryCsvImport $import): View|RedirectResponse
    {
        Gate::authorize('viewAny', MedicineCategory::class);

        $user = $request->user();
        $organizationId = $user->organization_id;
        $search = ListFilter::text('search');
        $status = ListFilter::status();

        // The medicine count (every status) is one extra column of the same query. The preview takes only the first
        // MEDICINE_PREVIEW names of each category on the page: Eloquent limits the eager load per category, so the
        // page never loads a whole category and never runs a query per row.
        $categories = MedicineCategory::forOrganization($organizationId)
            ->withCount(['medicines' => fn (Builder $medicines) => $medicines->where('organization_id', $organizationId)])
            ->with(['medicines' => fn (HasMany $medicines) => $medicines
                ->select(['id', 'organization_id', 'medicine_category_id', 'name'])
                ->where('organization_id', $organizationId)
                ->orderBy('name')->orderBy('id')
                ->limit(self::MEDICINE_PREVIEW)])
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match->where('name', 'like', $like)->orWhere('description', 'like', $like));
            })
            ->when($status, fn (Builder $query, RecordStatus $wanted) => $query->where('status', $wanted))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($categories->isEmpty() && $categories->total() > 0) {
            // Keep the flashed toast (and the import modal's state) alive for the page we are redirected to.
            $request->session()->reflash();

            return redirect()->to($categories->url($categories->lastPage()));
        }

        // The summary counts the whole organization, whatever the filters are.
        $counts = MedicineCategory::forOrganization($organizationId)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $active = (int) ($counts[RecordStatus::Active->value] ?? 0);
        $inactive = (int) ($counts[RecordStatus::Inactive->value] ?? 0);

        return view('inventory.categories.index', [
            'categories' => $categories,
            'total' => $active + $inactive,
            'active' => $active,
            'inactive' => $inactive,
            // The Add and import buttons exist only for a user who may add categories.
            'canManage' => $user->can('create', MedicineCategory::class),
            'previewLimit' => self::MEDICINE_PREVIEW,
            'import' => $import,
            'importState' => $user->can('create', MedicineCategory::class) ? $csvImport->pageState($import, $user) : null,
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $data = $request->categoryData();

        try {
            MedicineCategory::addTo($request->user()->organization_id, $data['name'], $data['description'], $request->categoryStatus());
        } catch (UniqueConstraintViolationException) {
            // Two requests added the same name at the same moment; the database index decided.
            return $this->duplicateName();
        }

        return $this->done('Category added successfully.');
    }

    public function update(UpdateCategoryRequest $request, MedicineCategory $category): RedirectResponse
    {
        try {
            $category->fill($request->categoryData());
            $category->status = $request->categoryStatus();
            $category->save();
        } catch (UniqueConstraintViolationException) {
            return $this->duplicateName();
        }

        return $this->done('Category updated successfully.');
    }

    public function deactivate(MedicineCategory $category): RedirectResponse
    {
        return $this->changeStatus($category, RecordStatus::Inactive, 'Category deactivated successfully.', 'This category is already inactive.');
    }

    public function activate(MedicineCategory $category): RedirectResponse
    {
        return $this->changeStatus($category, RecordStatus::Active, 'Category activated successfully.', 'This category is already active.');
    }

    /**
     * One conditional UPDATE: it changes the row only if it is not already in the wanted status,
     * so repeating the request (or two at once) can never flip the status back.
     */
    private function changeStatus(MedicineCategory $category, RecordStatus $wanted, string $success, string $already): RedirectResponse
    {
        Gate::authorize('changeStatus', $category);

        $changed = MedicineCategory::forOrganization($category->organization_id)
            ->whereKey($category->id)
            ->where('status', '!=', $wanted->value)
            ->update(['status' => $wanted->value, 'updated_at' => now()]);

        return $changed > 0
            ? $this->done($success)
            : back()->with('toast', ['type' => 'info', 'message' => $already]);
    }

    /** Success: the toast is flashed only now, after the row is saved. */
    private function done(string $message): RedirectResponse
    {
        return back()->with('toast', ['type' => 'success', 'message' => $message]);
    }

    /** Back to the same Add / Edit modal with the message under the Name field and the typed values. */
    private function duplicateName(): RedirectResponse
    {
        return back()->withInput()->withErrors(['name' => 'A category with this name already exists.']);
    }
}
