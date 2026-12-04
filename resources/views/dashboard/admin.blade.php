@extends('layouts.app')
@section('title', 'Dashboard')
@push('styles')<link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">@endpush

{{-- Every value comes from App\Support\DashboardData (L16, plan D25): the active branch, one "today" per request. --}}
@section('content')
  <x-dashboard.header copy="Here is what is happening across your pharmacy today." :today="$today" />
  <section class="dashboard-grid dashboard-kpis" aria-label="Dashboard metrics">
    <x-dashboard.kpi label="Active Medicines" :value="$activeMedicines" note="Available in your catalog" icon="pill" tone="primary" />
    <x-dashboard.kpi label="Saleable Stock" :value="$summary['saleableUnits']" note="Units across valid batches" icon="boxes" tone="success" />
    <x-dashboard.kpi label="Low Stock Medicines" :value="$summary['lowStock']" note="At or below reorder level" icon="package-minus" tone="warning" />
    <x-dashboard.kpi label="Expiring Batches" :value="$summary['expiringBatches']" :note="'Within '.$warningDays.' '.\Illuminate\Support\Str::plural('day', $warningDays)" icon="calendar-clock" tone="danger" />
    <x-dashboard.kpi label="Today's Sales" :value="\App\Support\Money::ugx($todaysSales['total'])" :note="$todaysSales['transactions'].' completed '.\Illuminate\Support\Str::plural('transaction', $todaysSales['transactions'])" icon="banknote" tone="primary" />
  </section>
  <div class="dashboard-grid dashboard-split">
    <div>
      <x-dashboard.section title="Recent Sales" action="Sales History" route="sales.index" action-label="View All Sales">
        <x-dashboard.recent-sales :sales="$recentSales" show-cashier />
      </x-dashboard.section>
      <x-dashboard.section title="Recent Purchases" action="Purchases" route="purchases.index" action-label="View All Purchases">
        @if ($recentPurchases->isEmpty())
          <x-dashboard.empty title="No recent purchases." text="New receiving activity will appear here." />
        @else
          <article class="app-card table-card dashboard-table">
            <div class="table-responsive">
              <table class="table app-table">
                <thead><tr><th>Reference</th><th>Supplier</th><th>Date</th><th class="numeric">Amount</th><th>Status</th></tr></thead>
                <tbody>
                  @foreach ($recentPurchases as $purchase)
                    <tr>
                      <td>@can('view', $purchase)<a href="{{ route('purchases.show', $purchase) }}" class="reference text-decoration-none">{{ $purchase->purchase_reference }}</a>@else<span class="reference">{{ $purchase->purchase_reference }}</span>@endcan</td>
                      <td>{{ $purchase->supplier?->name }}</td>
                      <td>{{ $purchase->purchase_date->format('d M Y') }}</td>
                      <td class="numeric">{{ \App\Support\Money::ugx($purchase->total_amount) }}</td>
                      <td><span class="badge-status {{ $purchase->status->badgeClass() }}">{{ $purchase->status->value }}</span></td>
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
          ['label' => 'Add Medicine', 'description' => 'Update catalog', 'icon' => 'plus', 'page' => 'Medicines', 'route' => 'medicines.create'],
          ['label' => 'Add Supplier', 'description' => 'Manage suppliers', 'icon' => 'truck', 'page' => 'Suppliers', 'route' => 'suppliers.index'],
          ['label' => 'New Purchase', 'description' => 'Record procurement', 'icon' => 'clipboard-plus', 'page' => 'Purchases', 'route' => 'purchases.create'],
          ['label' => 'Open POS', 'description' => 'Start a sale', 'icon' => 'monitor-smartphone', 'page' => 'Point of Sale', 'route' => 'pos.index', 'primary' => true],
          ['label' => 'View Reports', 'description' => 'Operational reports', 'icon' => 'chart-no-axes-combined', 'page' => 'Reports', 'route' => 'reports.index'],
          ['label' => 'Manage Users', 'description' => 'User access', 'icon' => 'user-cog', 'page' => 'Users', 'route' => 'users.index'],
        ]" />
      </x-dashboard.section>
      {{-- Each alert card opens its alert page with the frozen status filter (data-dashboard-alert-filter). --}}
      <x-dashboard.section title="Operational Alerts">
        <x-dashboard.alert-cards :alerts="[
          ['count' => $summary['expiredBatches'], 'label' => 'Expired Batches', 'description' => 'Stock needs immediate review.', 'icon' => 'circle-alert', 'tone' => 'is-danger', 'page' => 'Expiry Alerts', 'url' => route('alerts.expiry', ['status' => 'Expired'])],
          ['count' => $summary['outOfStock'], 'label' => 'Out of Stock', 'description' => 'Medicines unavailable for sale.', 'icon' => 'package-x', 'tone' => 'is-danger', 'page' => 'Low Stock', 'url' => route('alerts.low-stock', ['status' => 'Out of Stock'])],
          ['count' => $summary['lowStock'], 'label' => 'Low Stock Items', 'description' => 'Reached their reorder level.', 'icon' => 'triangle-alert', 'tone' => 'is-warning', 'page' => 'Low Stock', 'url' => route('alerts.low-stock', ['status' => 'Low Stock'])],
          ['count' => $summary['expiringBatches'], 'label' => 'Expiring Soon', 'description' => 'Batches within the warning window.', 'icon' => 'calendar-clock', 'tone' => 'is-info', 'page' => 'Expiry Alerts', 'url' => route('alerts.expiry', ['status' => 'Expiring Soon'])],
        ]" />
      </x-dashboard.section>
      {{-- Units sold in Sales History's Last 30 Days window (the frozen code counted all time: a deliberate difference). --}}
      <x-dashboard.section title="Top Selling Medicines">
        <article class="app-card">
          <div class="compact-list">
            @forelse ($topSelling as $medicine)
              <div class="compact-list-item">
                <span class="compact-rank">{{ $loop->iteration }}</span>
                <div class="compact-list-copy"><strong>{{ $medicine->name }}</strong><span>Units sold, last 30 days</span></div>
                <span class="compact-list-value">{{ (int) $medicine->units }} {{ \Illuminate\Support\Str::plural('unit', (int) $medicine->units) }}</span>
              </div>
            @empty
              <div class="dashboard-empty"><strong>No sales yet.</strong><p>Top-selling medicines will appear here.</p></div>
            @endforelse
          </div>
        </article>
      </x-dashboard.section>
    </div>
  </div>
@endsection
