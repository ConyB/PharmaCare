@props(['sales', 'showCashier' => false])
{{-- The frozen Recent Sales table (dashboard.js recentSalesTable): the Administrator's with the Cashier column (Processed By),
     the Cashier's without it (always their own name). Rows come from DashboardData::recentSales(). The reference links to
     Sale Details only when the user may open it (SalePolicy::view, on the loaded sale; a deliberate addition). --}}
@if ($sales->isEmpty())
  <x-dashboard.empty title="No recent sales." text="Completed sales will appear here." />
@else
  <article class="app-card table-card dashboard-table">
    <div class="table-responsive">
      <table class="table app-table">
        <thead><tr><th>Reference</th><th>Customer</th>@if ($showCashier)<th>Cashier</th>@endif<th>Payment</th><th class="numeric">Total</th><th>Time</th><th>Status</th></tr></thead>
        <tbody>
          @foreach ($sales as $sale)
            <tr>
              <td>@can('view', $sale)<a href="{{ route('sales.show', $sale) }}" class="reference text-decoration-none">{{ $sale->sale_reference }}</a>@else<span class="reference">{{ $sale->sale_reference }}</span>@endcan</td>
              <td>{{ $sale->customerName() }}</td>
              @if ($showCashier)<td>{{ $sale->user?->name }}</td>@endif
              <td>{{ $sale->payment_method->value }}</td>
              <td class="numeric">{{ \App\Support\Money::ugx($sale->total_amount) }}</td>
              <td><x-dashboard.time :at="$sale->sale_date" /></td>
              <td><span class="badge-status {{ $sale->status->badgeClass() }}">{{ $sale->status->value }}</span></td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </article>
@endif
