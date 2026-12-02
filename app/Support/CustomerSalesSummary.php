<?php

namespace App\Support;

use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\User;
use App\Policies\SalePolicy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * The sales figures of the Customers pages (ROADMAP.md L7, filled in L12, plan D20), as the frozen customers.js:
 *
 *   Purchases / Completed Purchases   the number of Completed sales
 *   Total Spent                       the sum of their total_amount (exact DECIMAL, summed by MySQL)
 *   Last Purchase                     the newest Completed sale (reference and time)
 *   the "Sales" button and table      every sale the user may see, any status
 *
 * Which sales count is decided by SalePolicy::limitToVisible() only, with the organization-wide view the frozen
 * customers.js gives the Administrator: the Administrator sees every branch's sales of the customer, the Pharmacist the
 * active branch's, the Cashier their own in the active branch. So the figures differ by role, as in the frozen screen.
 */
class CustomerSalesSummary
{
    private const SALES_PER_PAGE = 10;

    public function __construct(private readonly User $user, private readonly Branch $activeBranch) {}

    /**
     * The figures of a page of customers, keyed by customer id (two queries, whatever the page size). A customer without
     * any visible sale gets 0, "0.00", no last purchase and no Sales button.
     *
     * @param  list<int>  $customerIds
     * @return array<int, array{count: int, total: string, last: ?Sale, hasSales: bool}>
     */
    public function forCustomers(array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }

        $figures = $this->visible()->whereIn('customer_id', $customerIds)->toBase()
            ->select('customer_id')
            ->selectRaw('COUNT(*) AS visible_sales')
            ->selectRaw('SUM(status = ?) AS completed_count', [SaleStatus::Completed->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN total_amount ELSE 0 END), 0) AS total_spent', [SaleStatus::Completed->value])
            ->groupBy('customer_id')
            ->get()
            ->keyBy('customer_id');

        // The newest Completed sale of each customer (newest sale time, then the highest id), in one query.
        $ranked = $this->visible()->whereIn('customer_id', $customerIds)->where('status', SaleStatus::Completed->value)
            ->select(['id', 'customer_id', 'sale_reference', 'sale_date'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY customer_id ORDER BY sale_date DESC, id DESC) AS position');
        $latest = Sale::query()->fromSub($ranked, 'sales')->where('position', 1)->get()->keyBy('customer_id');

        $summary = [];

        foreach ($customerIds as $id) {
            $row = $figures->get($id);
            $summary[$id] = [
                'count' => (int) ($row->completed_count ?? 0),
                'total' => (string) ($row->total_spent ?? '0.00'),
                'last' => $latest->get($id),
                'hasSales' => (int) ($row->visible_sales ?? 0) > 0,
            ];
        }

        return $summary;
    }

    /**
     * @return array{count: int, total: string, last: ?Sale, hasSales: bool}
     */
    public function forCustomer(Customer $customer): array
    {
        return $this->forCustomers([$customer->id])[$customer->id];
    }

    /**
     * The customer's Sales History table: every sale the user may see, any status, newest first, 10 per page (a
     * deliberate addition, plan D20: the frozen table lists them all), with the receipt number.
     *
     * @return LengthAwarePaginator<int, Sale>
     */
    public function salesOf(Customer $customer): LengthAwarePaginator
    {
        return $this->visible()->where('customer_id', $customer->id)
            ->with('receipt:id,sale_id,receipt_number')
            ->orderByDesc('sale_date')
            ->orderByDesc('id')
            ->paginate(self::SALES_PER_PAGE)
            ->withQueryString();
    }

    /** @return Builder<Sale> */
    private function visible(): Builder
    {
        return SalePolicy::limitToVisible(Sale::query(), $this->user, $this->activeBranch, organizationWide: true);
    }
}
