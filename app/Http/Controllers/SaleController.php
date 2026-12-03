<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\SaleStatus;
use App\Models\Sale;
use App\Policies\SalePolicy;
use App\Support\CurrentStock;
use App\Support\ListFilter;
use App\Support\SaleBranchGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Sales > Sales History and Sale Details (L12, plan D20): read-only, in the ACTIVE branch. Which sales a user sees is
 * decided by SalePolicy only (view() for one sale, limitToVisible() for the list): every sale of the branch for the
 * Administrator and the Pharmacist, the Cashier's own for the Cashier. Nothing here edits, cancels or deletes a sale
 * (cancellation is SaleCancellationController, L12B).
 */
class SaleController extends Controller
{
    private const PER_PAGE = 10;

    /** The Date select (frozen): all, today, the last 7 or 30 days (today included), or a custom range. */
    private const PRESETS = ['all', 'today', '7', '30', 'custom'];

    public function __construct(private readonly SaleBranchGuard $guard) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Sale::class);

        $user = $request->user();
        $branch = $this->guard->branch($request);
        // ONE "today" in Africa/Kampala for the presets, bound as values (never CURDATE()).
        $today = Carbon::today();
        $visible = fn (): Builder => SalePolicy::limitToVisible(Sale::query(), $user, $branch);

        // Every value the browser sends is checked against what is offered; anything else is no filter.
        $search = ListFilter::text('search');
        $payment = PaymentMethod::tryFrom(ListFilter::text('payment'));
        $status = SaleStatus::tryFrom(ListFilter::text('status'));
        $preset = in_array(ListFilter::text('date'), self::PRESETS, true) ? ListFilter::text('date') : 'all';
        $from = ListFilter::date('from');
        $to = ListFilter::date('to');
        $invalidRange = $from !== null && $to !== null && $from > $to;

        // The preset and From / To both apply (frozen); choosing a date switches the select to Custom Range in the browser.
        $presetStart = match ($preset) {
            'today' => $today,
            '7' => $today->copy()->subDays(6),
            '30' => $today->copy()->subDays(29),
            default => null,
        };

        $sales = $visible()
            // The Cashier's own sales are read through (organization, branch, user, sale_date): without the hint MySQL
            // intersects the branch and user foreign-key indexes and sorts every one of the Cashier's sales (EXPLAIN,
            // plan D20). The other roles' list already uses sales_history_index.
            ->when(! $user->can('viewOthersSales', Sale::class), fn (Builder $query) => $query->forceIndex('sales_user_history_index'))
            ->with(['customer:id,name', 'user:id,name'])
            ->withCount('items')
            ->when($invalidRange, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                // The frozen search: the sale reference, the customer name ("Walk-in Customer" for a walk-in sale) and
                // the Processed By name.
                $query->where(fn (Builder $match) => $match
                    ->where('sale_reference', 'like', $like)
                    ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $like))
                    ->orWhereHas('user', fn (Builder $seller) => $seller->where('name', 'like', $like))
                    ->when(str_contains('walk-in customer', mb_strtolower($search)), fn (Builder $walkIn) => $walkIn->orWhereNull('customer_id')));
            })
            ->when($payment, fn (Builder $query, PaymentMethod $wanted) => $query->where('payment_method', $wanted->value))
            ->when($status, fn (Builder $query, SaleStatus $wanted) => $query->where('status', $wanted->value))
            ->when($presetStart, fn (Builder $query, Carbon $start) => $query->where('sale_date', '>=', $start->format('Y-m-d H:i:s')))
            ->when($preset === 'today', fn (Builder $query) => $query->where('sale_date', '<', $today->copy()->addDay()->format('Y-m-d H:i:s')))
            ->when($from, fn (Builder $query, string $date) => $query->where('sale_date', '>=', $date.' 00:00:00'))
            ->when($to, fn (Builder $query, string $date) => $query->where('sale_date', '<', Carbon::parse($date)->addDay()->toDateString().' 00:00:00'))
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($sales->isEmpty() && $sales->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($sales->url($sales->lastPage()));
        }

        $hasSearch = $search !== '';
        $hasFilters = $payment !== null || $status !== null || $preset !== 'all' || $from !== null || $to !== null;

        return view('sales.index', [
            'sales' => $sales,
            'hasAny' => $sales->total() > 0 || $visible()->exists(),
            'payment' => $payment,
            'status' => $status,
            'preset' => $preset,
            'from' => $from,
            'to' => $to,
            'invalidRange' => $invalidRange,
            'hasSearch' => $hasSearch,
            'hasFilters' => $hasFilters,
        ]);
    }

    public function show(Request $request, Sale $sale): View|Response
    {
        Gate::authorize('viewAny', Sale::class);

        // The branch first (another branch's sale is a 404), then whose sale it is (the Cashier's own only): the
        // frozen recordBoundary('sale', 'denied') page with 403.
        $branch = $this->guard->sameBranch($request, $sale);

        if (Gate::denies('view', $sale)) {
            return response()->view('sales.unavailable', [
                'icon' => 'shield-alert',
                'heading' => 'Access Denied',
                'message' => 'You do not have permission to view this sale.',
            ], 403);
        }

        $sale->load([
            'customer:id,name', 'user:id,name,role_id', 'user.role', 'receipt', 'cancelledBy:id,name,role_id', 'cancelledBy.role',
            // Only what the Prescription row shows (L14): never the prescription's notes or items.
            'prescription:id,organization_id,prescription_reference',
            'items.medicine:id,name,strength,dosage_form,unit,status',
            // A sale's batches are always in its own branch; the constraint keeps the modals to that branch whatever happens.
            'items.allocations.batch' => fn ($query) => $query->forOrganization($sale->organization_id)->inBranch($sale->branch_id)
                ->with(['supplier:id,name', 'purchaseItem:id,purchase_id', 'purchaseItem.purchase:id,purchase_reference']),
        ]);

        return view('sales.show', [
            'sale' => $sale,
            'branch' => $branch,
            'stock' => CurrentStock::forRequest($request),
            // Only a sale made today (Africa/Kampala) may be cancelled (L12B); the button is disabled otherwise.
            'sameDay' => $sale->sale_date->toDateString() === Carbon::today()->toDateString(),
        ]);
    }
}
