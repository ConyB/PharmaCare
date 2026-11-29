<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Support\ListFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Inventory > Medicines (full pages, as in the frozen screen). The controller authorizes, reads and answers.
 * Stock does not exist until L10/L11, so the stock columns and cards show a dash and nothing is invented.
 */
class MedicineController extends Controller
{
    private const PER_PAGE = 5;

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Medicine::class);

        $user = $request->user();
        $organizationId = $user->organization_id;
        $search = ListFilter::text('search');
        $status = ListFilter::status();

        // The Category filter lists the Active categories only. An id that is not in that list (unknown, another
        // organization's, inactive, not a number) is simply no filter. This is the Cashier's only use of categories.
        $categories = MedicineCategory::forOrganization($organizationId)->where('status', RecordStatus::Active)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $wantedCategory = ListFilter::text('category');
        $categoryId = ctype_digit($wantedCategory) && $categories->contains('id', (int) $wantedCategory) ? (int) $wantedCategory : null;

        $medicines = Medicine::forOrganization($organizationId)
            ->with('category:id,name')
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match->where('name', 'like', $like)->orWhere('generic_name', 'like', $like)->orWhere('strength', 'like', $like));
            })
            ->when($categoryId, fn (Builder $query, int $id) => $query->where('medicine_category_id', $id))
            ->when($status, fn (Builder $query, RecordStatus $wanted) => $query->where('status', $wanted))
            ->orderBy('name')
            ->orderBy('id')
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
            'total' => $active + (int) ($counts[RecordStatus::Inactive->value] ?? 0),
            'active' => $active,
            // The Add button and the Add-first empty state exist only for a user who may add medicines.
            'canManage' => $user->can('create', Medicine::class),
        ]);
    }

    public function show(Medicine $medicine): View
    {
        Gate::authorize('view', $medicine);

        return view('inventory.medicines.show', ['medicine' => $medicine->load('category:id,name')]);
    }
}
