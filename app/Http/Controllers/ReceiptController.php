<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\Receipt;
use App\Models\Sale;
use App\Policies\ReceiptPolicy;
use App\Support\ListFilter;
use App\Support\SaleBranchGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Sales > Receipts (L13, plan D22): read-only GET pages in the ACTIVE branch. Which receipts a user sees is decided by
 * ReceiptPolicy, which asks SalePolicy (a receipt is visible exactly when its sale is). Nothing here creates, changes or
 * deletes a receipt: the checkout creates it (L12) and only a sale cancellation voids it (L12B).
 */
class ReceiptController extends Controller
{
    private const PER_PAGE = 10;

    /** The Date select (frozen, as in Sales History): all, today, the last 7 or 30 days (today included), or a custom range. */
    private const PRESETS = ['all', 'today', '7', '30', 'custom'];

    /** The Status filter (a deliberate addition, plan D22): a receipt is Void once its sale was cancelled. */
    public const STATUSES = ['Valid', 'Void'];

    public function __construct(private readonly SaleBranchGuard $guard) {}

    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('viewAny', Receipt::class);

        $user = $request->user();
        $branch = $this->guard->branch($request);
        // ONE "today" in Africa/Kampala for the presets, bound as values (never CURDATE()).
        $today = Carbon::today();
        $visible = fn (): Builder => ReceiptPolicy::limitToVisible(Receipt::query(), $user, $branch);

        // Every value the browser sends is checked against what is offered; anything else is no filter.
        $search = ListFilter::text('search');
        $payment = PaymentMethod::tryFrom(ListFilter::text('payment'));
        $status = in_array(ListFilter::text('status'), self::STATUSES, true) ? ListFilter::text('status') : null;
        $preset = in_array(ListFilter::text('date'), self::PRESETS, true) ? ListFilter::text('date') : 'all';
        $from = ListFilter::date('from');
        $to = ListFilter::date('to');
        $invalidRange = $from !== null && $to !== null && $from > $to;

        // The same date rule as Sales History, on issued_at (the preset and From / To both apply, as frozen).
        $presetStart = match ($preset) {
            'today' => $today,
            '7' => $today->copy()->subDays(6),
            '30' => $today->copy()->subDays(29),
            default => null,
        };

        $receipts = $visible()
            ->with(['sale:id,customer_id,user_id,sale_reference,total_amount,payment_method,status', 'sale.customer:id,name', 'sale.user:id,name'])
            ->when($invalidRange, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = ListFilter::like($search);
                // The frozen search: the receipt number, the sale reference, the customer name ("Walk-in Customer" for a
                // walk-in sale) and the Processed By name.
                $query->where(fn (Builder $match) => $match
                    ->where('receipt_number', 'like', $like)
                    ->orWhereHas('sale', fn (Builder $sale) => $sale->where(fn (Builder $saleMatch) => $saleMatch
                        ->where('sale_reference', 'like', $like)
                        ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', $like))
                        ->orWhereHas('user', fn (Builder $seller) => $seller->where('name', 'like', $like))
                        ->when(str_contains('walk-in customer', mb_strtolower($search)), fn (Builder $walkIn) => $walkIn->orWhereNull('customer_id')))));
            })
            ->when($payment, fn (Builder $query, PaymentMethod $wanted) => $query->whereHas('sale', fn (Builder $sale) => $sale->where('payment_method', $wanted->value)))
            ->when($status === 'Valid', fn (Builder $query) => $query->whereNull('voided_at'))
            ->when($status === 'Void', fn (Builder $query) => $query->whereNotNull('voided_at'))
            ->when($presetStart, fn (Builder $query, Carbon $start) => $query->where('issued_at', '>=', $start->format('Y-m-d H:i:s')))
            ->when($preset === 'today', fn (Builder $query) => $query->where('issued_at', '<', $today->copy()->addDay()->format('Y-m-d H:i:s')))
            ->when($from, fn (Builder $query, string $date) => $query->where('issued_at', '>=', $date.' 00:00:00'))
            ->when($to, fn (Builder $query, string $date) => $query->where('issued_at', '<', Carbon::parse($date)->addDay()->toDateString().' 00:00:00'))
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // A page number past the end (for example after filtering) goes to the last real page.
        if ($receipts->isEmpty() && $receipts->total() > 0) {
            $request->session()->reflash();

            return redirect()->to($receipts->url($receipts->lastPage()));
        }

        $hasSearch = $search !== '';
        $hasFilters = $payment !== null || $status !== null || $preset !== 'all' || $from !== null || $to !== null;

        return view('sales.receipts.index', [
            'receipts' => $receipts,
            'hasAny' => $receipts->total() > 0 || $visible()->exists(),
            // Processed By is the Cashier's own name on every one of their receipts, so it is not shown to them (frozen).
            'showSeller' => $user->can('viewOthersSales', Sale::class),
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
}
