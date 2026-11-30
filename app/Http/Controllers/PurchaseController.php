<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Support\ActiveBranch;
use App\Support\ListFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Procurement > Purchases (full pages, as in the frozen screen). Purchases are BRANCH-owned: every page works in the
 * active branch only (App\Support\ActiveBranch), and a purchase of another branch is never shown. The controller
 * authorizes, reads and answers; the saves that need locks are PurchaseService's. Receiving is L10: until then the
 * Receive Stock and View Batches buttons say they are not available yet and nothing about batches is invented.
 */
class PurchaseController extends Controller
{
    private const PER_PAGE = 8;

    public function index(Request $request, ActiveBranch $activeBranch): View|RedirectResponse
    {
        Gate::authorize('viewAny', Purchase::class);

        $branch = $this->requireBranch($request, $activeBranch);
        $organizationId = $request->user()->organization_id;

        $search = ListFilter::text('search');
        $status = PurchaseStatus::tryFrom(ListFilter::text('status'));
        $from = ListFilter::date('from');
        $to = ListFilter::date('to');

        // The Supplier filter lists every supplier of the organization (inactive ones too, they may have purchases).
        // An id that is not in that list is simply no filter.
        $suppliers = Supplier::forOrganization($organizationId)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $wantedSupplier = ListFilter::text('supplier');
        $supplierId = ctype_digit($wantedSupplier) && $suppliers->contains('id', (int) $wantedSupplier) ? (int) $wantedSupplier : null;

        $purchases = Purchase::forOrganization($organizationId)
            ->inBranch($branch)
            ->with('supplier:id,name')
            ->withCount('items')
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                $query->where(fn (Builder $match) => $match
                    ->where('purchase_reference', 'like', $like)
                    ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', $like)));
            })
            ->when($status, fn (Builder $query, PurchaseStatus $wanted) => $query->where('status', $wanted))
            ->when($supplierId, fn (Builder $query, int $id) => $query->where('supplier_id', $id))
            ->when($from, fn (Builder $query, string $date) => $query->where('purchase_date', '>=', $date))
            ->when($to, fn (Builder $query, string $date) => $query->where('purchase_date', '<=', $date))
            // Newest purchase date first; the id keeps equal dates in a stable order.
            ->orderByDesc('purchase_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($purchases->isEmpty() && $purchases->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($purchases->url($purchases->lastPage()));
        }

        return view('procurement.purchases.index', [
            'purchases' => $purchases,
            'branch' => $branch,
            'suppliers' => $suppliers,
            'status' => $status,
            'supplierId' => $supplierId,
            'from' => $from,
            'to' => $to,
            'filtered' => $search !== '' || $status !== null || $supplierId !== null || $from !== null || $to !== null,
        ]);
    }

    public function show(Request $request, Purchase $purchase, ActiveBranch $activeBranch): View
    {
        Gate::authorize('view', $purchase);

        $this->requireSameBranch($request, $purchase, $activeBranch);

        return view('procurement.purchases.show', [
            'purchase' => $purchase->load(['branch:id,name', 'supplier', 'creator:id,name', 'receiver:id,name', 'items.medicine']),
        ]);
    }

    /**
     * The active branch. EnsureUserIsActive already signs out a user whose organization has no active branch, so the 403
     * below is only a guard that a later change to that middleware must not silently remove.
     */
    private function requireBranch(Request $request, ActiveBranch $activeBranch): Branch
    {
        $branch = $activeBranch->current($request);

        abort_if($branch === null, 403);

        return $branch;
    }

    /**
     * A purchase may only be opened in its own branch. Another branch's purchase is a plain 404 for a Pharmacist. An
     * Administrator (who can switch branch) is told that it belongs to another branch, with no data of the record: not
     * its reference, supplier, branch name or amounts. Another organization's purchase never gets here (binding 404).
     */
    private function requireSameBranch(Request $request, Purchase $purchase, ActiveBranch $activeBranch): Branch
    {
        $branch = $this->requireBranch($request, $activeBranch);

        if ($purchase->branch_id !== $branch->id) {
            if ($request->user()->isAdministrator()) {
                throw new HttpResponseException(response()->view('procurement.purchases.unavailable', [
                    'message' => 'This purchase belongs to another branch. Switch branch context to view it.',
                ], 404));
            }

            abort(404);
        }

        return $branch;
    }
}
