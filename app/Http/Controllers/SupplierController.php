<?php

namespace App\Http\Controllers;

use App\Enums\RecordStatus;
use App\Http\Requests\StoreSupplierRequest;
use App\Http\Requests\UpdateSupplierRequest;
use App\Models\Supplier;
use App\Services\CsvImport\CsvImportService;
use App\Services\CsvImport\SupplierCsvImport;
use App\Services\SupplierService;
use App\Support\ActiveBranch;
use App\Support\ListFilter;
use App\Support\SupplierPurchaseHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Procurement > Suppliers. The list is one page; Details, Add and Edit are modals on it (as in the frozen screen).
 * The controller authorizes, reads and answers. The Details modal's purchase history comes from SupplierPurchaseHistory.
 * It covers the active branch only (purchases are branch-owned) and is read for the suppliers of this page only.
 */
class SupplierController extends Controller
{
    private const PER_PAGE = 10;

    public function index(Request $request, CsvImportService $csvImport, SupplierCsvImport $import, ActiveBranch $activeBranch, SupplierPurchaseHistory $history): View|RedirectResponse
    {
        Gate::authorize('viewAny', Supplier::class);

        $user = $request->user();
        $organizationId = $user->organization_id;
        $search = ListFilter::text('search');
        $status = ListFilter::status();

        $suppliers = Supplier::forOrganization($organizationId)
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match->where('name', 'like', $like)
                    ->orWhere('contact_person', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like));
            })
            ->when($status, fn (Builder $query, RecordStatus $wanted) => $query->where('status', $wanted))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($suppliers->isEmpty() && $suppliers->total() > 0) {
            // Keep the flashed toast (and the import modal's state) alive for the page we are redirected to.
            $request->session()->reflash();

            return redirect()->to($suppliers->url($suppliers->lastPage()));
        }

        $branch = $activeBranch->current($request);

        // The summary counts the whole organization, whatever the filters are.
        $counts = Supplier::forOrganization($organizationId)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $active = (int) ($counts[RecordStatus::Active->value] ?? 0);
        $inactive = (int) ($counts[RecordStatus::Inactive->value] ?? 0);

        return view('procurement.suppliers.index', [
            'suppliers' => $suppliers,
            'total' => $active + $inactive,
            'active' => $active,
            'inactive' => $inactive,
            // The Add, Edit and status buttons exist only for a user who may change suppliers.
            'canManage' => $user->can('create', Supplier::class),
            'import' => $import,
            'importState' => $user->can('create', Supplier::class) ? $csvImport->pageState($import, $user) : null,
            // The branch the purchase history is about (the user's working branch), and the history of this page's suppliers.
            'historyBranch' => $branch,
            'history' => $branch === null ? [] : $history->forSuppliers($suppliers->getCollection()->pluck('id'), $organizationId, $branch),
        ]);
    }

    public function store(StoreSupplierRequest $request, SupplierService $service): RedirectResponse
    {
        // A duplicate that slips past validation is refused inside the service and comes back as the normal name error.
        $service->create($request->user()->organization_id, $request->supplierData(), $request->supplierStatus());

        return $this->done('Supplier added successfully.');
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier, SupplierService $service): RedirectResponse
    {
        $service->update($supplier, $request->supplierData(), $request->supplierStatus());

        return $this->done('Supplier updated successfully.');
    }

    public function deactivate(Supplier $supplier): RedirectResponse
    {
        return $this->changeStatus($supplier, RecordStatus::Inactive, 'Supplier deactivated successfully.', 'This supplier is already inactive.');
    }

    public function activate(Supplier $supplier): RedirectResponse
    {
        return $this->changeStatus($supplier, RecordStatus::Active, 'Supplier activated successfully.', 'This supplier is already active.');
    }

    /**
     * One conditional UPDATE: it changes the row only if it is not already in the wanted status, so repeating the
     * request (or two at once) can never flip the status back.
     */
    private function changeStatus(Supplier $supplier, RecordStatus $wanted, string $success, string $already): RedirectResponse
    {
        Gate::authorize('changeStatus', $supplier);

        $changed = Supplier::forOrganization($supplier->organization_id)
            ->whereKey($supplier->id)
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
}
