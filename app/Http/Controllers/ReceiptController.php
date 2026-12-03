<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Models\Receipt;
use App\Models\Sale;
use App\Policies\ReceiptPolicy;
use App\Support\ListFilter;
use App\Support\ReceiptBranding;
use App\Support\SaleBranchGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Sales > Receipts (L13, plan D22): read-only GET pages in the ACTIVE branch: the list, the receipt page (inside the app
 * shell) and the print page (its own layout). Which receipts a user sees is decided by ReceiptPolicy, which asks SalePolicy
 * (a receipt is visible exactly when its sale is). Nothing here creates, changes or deletes a receipt: the checkout
 * creates it (L12) and only a sale cancellation voids it (L12B).
 */
class ReceiptController extends Controller
{
    private const PER_PAGE = 10;

    /** The Date select (frozen, as in Sales History): all, today, the last 7 or 30 days (today included), or a custom range. */
    private const PRESETS = ['all', 'today', '7', '30', 'custom'];

    /** The Status filter (a deliberate addition, plan D22): a receipt is Void once its sale was cancelled. */
    public const STATUSES = ['Valid', 'Void'];

    /** Under the disabled Print Receipt of a voided receipt, and the warning toast when its print page is opened. */
    public const VOID_PRINT_MESSAGE = 'A voided receipt cannot be printed.';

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
            ->with(['sale:id,organization_id,customer_id,user_id,sale_reference,total_amount,payment_method,status', 'sale.customer:id,name', 'sale.user:id,name'])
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

    /** The receipt inside the app shell (frozen receipt()), with Print Receipt opening the print page in a new tab. */
    public function show(Request $request, Receipt $receipt): View|Response
    {
        $denied = $this->refuse($request, $receipt);

        return $denied ?? view('sales.receipts.show', $this->receiptData($receipt));
    }

    /**
     * The print page (plan D22 decision 2): its own small layout, no shell, window.print() once. A voided receipt is never
     * printed: it goes back to the receipt page, which shows it marked VOID.
     */
    public function print(Request $request, Receipt $receipt): View|Response|RedirectResponse
    {
        $denied = $this->refuse($request, $receipt);

        if ($denied !== null) {
            return $denied;
        }

        if (Gate::denies('print', $receipt)) {
            return redirect()->route('receipts.show', $receipt)->with('toast', ['type' => 'warning', 'message' => self::VOID_PRINT_MESSAGE]);
        }

        $user = $request->user();

        return view('sales.receipts.print', [
            ...$this->receiptData($receipt),
            // Tells an original from a later reprint (plan D22 decision 4): now in Africa/Kampala and who printed it.
            'printedLine' => 'Printed '.Carbon::now()->format('d M Y g:i A').' by '.$user->name.' ('.$user->roleCode()->label().')',
        ]);
    }

    /**
     * The checks of one receipt, in the order of Sale Details: the branch first (another branch's receipt is a 404, the
     * Administrator is told to switch), then whose sale it is (the Cashier's own only: the frozen recordBoundary('receipt',
     * 'denied') page with 403). Null when the receipt may be shown.
     */
    private function refuse(Request $request, Receipt $receipt): ?Response
    {
        Gate::authorize('viewAny', Receipt::class);

        $this->guard->sameBranch($request, $receipt);

        if (Gate::denies('view', $receipt)) {
            return response()->view('sales.unavailable', [
                'icon' => 'shield-alert',
                'heading' => 'Access Denied',
                'message' => 'You do not have permission to view this receipt.',
                'backRoute' => 'receipts.index',
                'backLabel' => 'Back to Receipts',
                'title' => 'Receipts',
            ], 403);
        }

        return null;
    }

    /**
     * What the shared receipt partial needs. Identity and money come from the stored receipt and sale (the branch of the
     * RECEIPT, never the active branch); names and branding are read live (plan D22 decision 1).
     *
     * @return array{receipt: Receipt, branding: ReceiptBranding, canPrint: bool}
     */
    private function receiptData(Receipt $receipt): array
    {
        $canPrint = Gate::allows('print', $receipt);

        $receipt->load([
            'branch:id,name,address,phone',
            'sale:id,organization_id,branch_id,customer_id,user_id,sale_reference,total_amount,amount_paid,change_amount,payment_method,status,cancelled_at',
            'sale.customer:id,name',
            'sale.user:id,name',
            'sale.items:id,sale_id,medicine_id,quantity,line_total',
            'sale.items.medicine:id,name',
        ]);

        return [
            'receipt' => $receipt,
            'branding' => ReceiptBranding::forOrganization($receipt->organization_id),
            'canPrint' => $canPrint,
        ];
    }
}
