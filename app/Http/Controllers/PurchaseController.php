<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseStatus;
use App\Enums\RecordStatus;
use App\Exceptions\PurchaseRuleViolation;
use App\Http\Requests\StorePurchaseRequest;
use App\Http\Requests\UpdatePurchaseRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\PurchaseService;
use App\Support\ListFilter;
use App\Support\Money;
use App\Support\PurchaseBranchGuard;
use App\Support\PurchaseFieldRules;
use App\Support\PurchaseSaveToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Throwable;

/**
 * Procurement > Purchases (full pages, as in the frozen screen). Purchases are BRANCH-owned: every page works in the
 * active branch only (PurchaseBranchGuard), and a purchase of another branch is never shown. The controller authorizes,
 * reads and answers; the saves that need locks are PurchaseService's. Receiving has its own controller
 * (PurchaseReceivingController).
 */
class PurchaseController extends Controller
{
    private const PER_PAGE = 8;

    public function __construct(private readonly PurchaseBranchGuard $guard) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Purchase::class);

        $branch = $this->guard->branch($request);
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

    public function show(Request $request, Purchase $purchase): View
    {
        Gate::authorize('view', $purchase);

        $this->guard->sameBranch($request, $purchase);

        // A purchase's batches are always in its own branch; the constraint keeps the modal to that branch whatever happens.
        return view('procurement.purchases.show', [
            'purchase' => $purchase->load([
                'branch:id,name', 'supplier', 'creator:id,name', 'receiver:id,name', 'items.medicine',
                'items.batches' => fn ($query) => $query->where('branch_id', $purchase->branch_id),
            ]),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', Purchase::class);

        $branch = $this->guard->branch($request);

        return view('procurement.purchases.create', [
            ...$this->formData($request, $branch, null),
            'token' => PurchaseSaveToken::issue(),
        ]);
    }

    public function store(StorePurchaseRequest $request, PurchaseService $service): RedirectResponse
    {
        $branch = $this->guard->branch($request);
        $user = $request->user();

        // The branch the form showed may differ from the working branch now (the Administrator switched branch in another
        // tab). The posted value is only COMPARED with the server's branch, never used to choose it.
        $shown = $request->input('form_branch_id');

        if (! is_string($shown) || $shown !== (string) $branch->id) {
            return $this->rejected(new PurchaseRuleViolation('The working branch changed after you opened this form. It is now '.$branch->name.'. Check the branch, then save again.'));
        }

        $token = new PurchaseSaveToken($user, $request->saveToken());

        if (! $token->claim()) {
            return $this->repeated($request, $token);
        }

        try {
            $purchase = $service->create($user, $branch, $request->purchaseData(), $request->purchaseItems());
        } catch (PurchaseRuleViolation $violation) {
            $token->release();

            return $this->rejected($violation);
        } catch (Throwable $failure) {
            $token->release();

            throw $failure;
        }

        // Only now, after the commit, is the token remembered as saved.
        $token->markSaved($purchase->id);

        return redirect()->route('purchases.show', $purchase)->with('toast', ['type' => 'success', 'message' => 'Draft purchase created successfully.']);
    }

    public function edit(Request $request, Purchase $purchase): View|RedirectResponse
    {
        Gate::authorize('update', $purchase);

        $branch = $this->guard->sameBranch($request, $purchase);

        if (! $purchase->isDraft()) {
            return redirect()->route('purchases.show', $purchase)->with('toast', ['type' => 'warning', 'message' => PurchaseService::NOT_DRAFT_MESSAGE]);
        }

        return view('procurement.purchases.edit', $this->formData($request, $branch, $purchase->load('items')));
    }

    public function update(UpdatePurchaseRequest $request, Purchase $purchase, PurchaseService $service): RedirectResponse
    {
        $branch = $this->guard->sameBranch($request, $purchase);

        try {
            $service->update($request->user(), $branch, $purchase, $request->purchaseData(), $request->purchaseItems(), $request->purchaseVersion());
        } catch (PurchaseRuleViolation $violation) {
            // The purchase is no longer an editable Draft in this branch: send the user to where it can still be seen.
            if ($violation->getMessage() === PurchaseService::NOT_DRAFT_MESSAGE) {
                return redirect()->route('purchases.show', $purchase)->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
            }

            if ($violation->getMessage() === PurchaseService::OTHER_BRANCH_MESSAGE) {
                return redirect()->route('purchases.index')->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
            }

            return $this->rejected($violation);
        }

        return redirect()->route('purchases.show', $purchase)->with('toast', ['type' => 'success', 'message' => 'Purchase updated successfully.']);
    }

    /**
     * Cancels a Draft (one-way, never a delete). Repeating it is safe: an info toast, nothing changes.
     */
    public function cancel(Request $request, Purchase $purchase, PurchaseService $service): RedirectResponse
    {
        Gate::authorize('cancel', $purchase);

        $branch = $this->guard->sameBranch($request, $purchase);

        try {
            $changed = $service->cancel($request->user(), $branch, $purchase);
        } catch (PurchaseRuleViolation $violation) {
            return redirect()->route('purchases.show', $purchase)->with('toast', ['type' => 'warning', 'message' => $violation->getMessage()]);
        }

        return redirect()->route('purchases.show', $purchase)->with('toast', $changed
            ? ['type' => 'success', 'message' => 'Purchase cancelled successfully.']
            : ['type' => 'info', 'message' => 'This purchase is already cancelled.']);
    }

    /**
     * Back to the form with what was typed. A rule with a field shows under that field (`items` is the line under the item
     * table); any other shows at the top of the form. The shared toast says "Please correct the highlighted fields."
     */
    private function rejected(PurchaseRuleViolation $violation): RedirectResponse
    {
        return back()->withInput()->withErrors([$violation->field ?? 'form' => $violation->getMessage()]);
    }

    /**
     * The token was already used. If it made a purchase of this user's own, go there; if the first request is still
     * saving, say so. Never a second purchase, never somebody else's.
     */
    private function repeated(Request $request, PurchaseSaveToken $token): RedirectResponse
    {
        $savedId = $token->savedPurchaseId();

        $saved = $savedId === null ? null : Purchase::forOrganization($request->user()->organization_id)
            ->where('created_by', $request->user()->id)
            ->whereKey($savedId)
            ->first();

        if ($saved !== null) {
            return redirect()->route('purchases.show', $saved)->with('toast', ['type' => 'info', 'message' => 'This purchase was already saved.']);
        }

        return $this->rejected(new PurchaseRuleViolation('This purchase is already being saved. Wait a moment, then check the Purchases list before saving again.'));
    }

    /**
     * What the New / Edit form shows. Suppliers: the Active ones plus the Draft's current supplier. Medicines: the Active
     * ones plus the Draft's current medicines. The rows start from the Draft's items, or one empty row.
     *
     * @return array<string, mixed>
     */
    private function formData(Request $request, Branch $branch, ?Purchase $purchase): array
    {
        $organizationId = $request->user()->organization_id;
        $currentMedicineIds = $purchase?->items->pluck('medicine_id')->all() ?? [];

        $suppliers = Supplier::forOrganization($organizationId)
            ->where(fn (Builder $query) => $query->where('status', RecordStatus::Active)->when($purchase, fn (Builder $q, Purchase $p) => $q->orWhere('id', $p->supplier_id)))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name']);

        $medicines = Medicine::forOrganization($organizationId)
            ->where(fn (Builder $query) => $query->where('status', RecordStatus::Active)->when($currentMedicineIds !== [], fn (Builder $q) => $q->orWhereIn('id', $currentMedicineIds)))
            ->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'strength']);

        return [
            'branch' => $branch,
            'purchase' => $purchase,
            'suppliers' => $suppliers,
            'medicines' => $medicines,
            'rows' => $this->rows($purchase),
            'maxItems' => PurchaseFieldRules::MAX_ITEMS,
        ];
    }

    /**
     * The item rows to show: what was typed when a save failed, else the Draft's items, else one empty row. Every value is
     * plain text (old input from a hand-made request is never printed as an array).
     *
     * @return list<array{medicine_id: string, quantity: string, unit_cost: string}>
     */
    private function rows(?Purchase $purchase): array
    {
        $empty = ['medicine_id' => '', 'quantity' => '', 'unit_cost' => ''];
        $old = old('items');

        if (is_array($old)) {
            $rows = array_map(fn (mixed $row): array => [
                'medicine_id' => is_array($row) && is_scalar($row['medicine_id'] ?? null) ? (string) $row['medicine_id'] : '',
                'quantity' => is_array($row) && is_scalar($row['quantity'] ?? null) ? (string) $row['quantity'] : '',
                'unit_cost' => is_array($row) && is_scalar($row['unit_cost'] ?? null) ? (string) $row['unit_cost'] : '',
            ], array_slice(array_values($old), 0, PurchaseFieldRules::MAX_ITEMS));

            return $rows === [] ? [$empty] : $rows;
        }

        if ($purchase !== null && $purchase->items->isNotEmpty()) {
            return $purchase->items->map(fn ($item): array => [
                'medicine_id' => (string) $item->medicine_id,
                'quantity' => (string) $item->quantity_ordered,
                'unit_cost' => Money::plain($item->unit_cost),
            ])->all();
        }

        return [$empty];
    }
}
