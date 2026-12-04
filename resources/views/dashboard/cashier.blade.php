@extends('layouts.app')
@section('title', 'Dashboard')
@push('styles')<link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">@endpush

{{-- Every value comes from App\Support\DashboardData (L16, plan D25): the active branch, the Cashier's own sales and receipts,
     one "today" per request. No purchase, supplier, cost or prescription value is ever passed here. --}}
@section('content')
  <x-dashboard.header copy="Your sales activity and customer service priorities are ready." :today="$today" />
  <section class="dashboard-grid dashboard-kpis" aria-label="Dashboard metrics">
    <x-dashboard.kpi label="Today's Sales" :value="\App\Support\Money::ugx($todaysSales['total'])" note="Your completed sales" icon="banknote" tone="primary" />
    <x-dashboard.kpi label="Transactions" :value="$todaysSales['transactions']" note="Completed today" icon="receipt-text" tone="success" />
    <x-dashboard.kpi label="Receipts Generated" :value="$receiptsToday" note="For your sales today" icon="receipt" tone="info" />
    <x-dashboard.kpi label="Low Stock Awareness" :value="$summary['lowStock'] + $summary['outOfStock']" note="Medicines need attention" icon="package-minus" tone="warning" />
  </section>
  <div class="dashboard-grid dashboard-split">
    <div>
      <x-dashboard.section title="Recent Sales" action="Sales History" route="sales.index" action-label="View All Sales">
        <x-dashboard.recent-sales :sales="$recentSales" />
      </x-dashboard.section>
      {{-- Valid receipts only: the frozen code takes receipts from Completed sales, and a cancelled sale's receipt is void. --}}
      <x-dashboard.section title="Recent Receipts" action="Receipts" route="receipts.index" action-label="View All Receipts">
        @if ($recentReceipts->isEmpty())
          <x-dashboard.empty title="No recent receipts." text="Receipts from your completed sales will appear here." />
        @else
          <article class="app-card table-card dashboard-table">
            <div class="table-responsive">
              <table class="table app-table">
                <thead><tr><th>Receipt</th><th>Sale</th><th>Customer</th><th class="numeric">Total</th><th>Time</th></tr></thead>
                <tbody>
                  @foreach ($recentReceipts as $receipt)
                    <tr>
                      <td>@can('view', $receipt)<a href="{{ route('receipts.show', $receipt) }}" class="reference text-decoration-none">{{ $receipt->receipt_number }}</a>@else<span class="reference">{{ $receipt->receipt_number }}</span>@endcan</td>
                      <td>@can('view', $receipt->sale)<a href="{{ route('sales.show', $receipt->sale) }}" class="reference text-decoration-none">{{ $receipt->sale->sale_reference }}</a>@else{{ $receipt->sale?->sale_reference ?? '—' }}@endcan</td>
                      <td>{{ $receipt->sale?->customerName() ?? '—' }}</td>
                      <td class="numeric">{{ $receipt->sale ? \App\Support\Money::ugx($receipt->sale->total_amount) : '—' }}</td>
                      <td><x-dashboard.time :at="$receipt->issued_at" /></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </article>
        @endif
      </x-dashboard.section>
    </div>
    <div>
      <x-dashboard.section title="Quick Actions">
        <x-dashboard.quick-actions :actions="[
          ['label' => 'New Sale', 'description' => 'Open Point of Sale', 'icon' => 'shopping-cart', 'page' => 'Point of Sale', 'route' => 'pos.index', 'primary' => true],
          ['label' => 'Add Customer', 'description' => 'Create customer record', 'icon' => 'user-plus', 'page' => 'Customers', 'route' => 'customers.create'],
          ['label' => 'Sales History', 'description' => 'Review your sales', 'icon' => 'history', 'page' => 'Sales History', 'route' => 'sales.index'],
          ['label' => 'View Receipts', 'description' => 'Open receipt records', 'icon' => 'receipt', 'page' => 'Receipts', 'route' => 'receipts.index'],
        ]" />
      </x-dashboard.section>
      {{-- Both cards open Current Stock without a filter, as frozen (dashboard.js: page 'stock'). --}}
      <x-dashboard.section title="Stock Awareness" action="Current Stock" route="stock.index" action-label="View Current Stock">
        <x-dashboard.alert-cards :alerts="[
          ['count' => $summary['outOfStock'], 'label' => 'Out of Stock', 'description' => 'Unavailable medicines cannot be sold.', 'icon' => 'package-x', 'tone' => 'is-danger', 'page' => 'Current Stock', 'url' => route('stock.index')],
          ['count' => $summary['lowStock'], 'label' => 'Low Stock Medicines', 'description' => 'Confirm availability before sale.', 'icon' => 'triangle-alert', 'tone' => 'is-warning', 'page' => 'Current Stock', 'url' => route('stock.index')],
        ]" />
      </x-dashboard.section>
    </div>
  </div>
@endsection
