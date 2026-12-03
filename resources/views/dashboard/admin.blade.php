@extends('layouts.app')
@section('title', 'Dashboard')
@push('styles')<link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">@endpush

@section('content')
  <x-dashboard.header copy="Here is what is happening across your pharmacy today." />
  <section class="dashboard-grid dashboard-kpis" aria-label="Dashboard metrics">
    <x-dashboard.kpi label="Active Medicines" note="Available in your catalog" icon="pill" tone="primary" />
    <x-dashboard.kpi label="Saleable Stock" note="Units across valid batches" icon="boxes" tone="success" />
    <x-dashboard.kpi label="Low Stock Medicines" note="At or below reorder level" icon="package-minus" tone="warning" />
    <x-dashboard.kpi label="Expiring Batches" note="Within the expiry warning period" icon="calendar-clock" tone="danger" />
    <x-dashboard.kpi label="Today's Sales" note="Completed transactions" icon="banknote" tone="primary" />
  </section>
  <div class="dashboard-grid dashboard-split">
    <div>
      <x-dashboard.section title="Recent Sales" action="Sales History" route="sales.index" action-label="View All Sales">
        <x-dashboard.empty title="No recent sales." text="Completed sales will appear here." />
      </x-dashboard.section>
      <x-dashboard.section title="Recent Purchases" action="Purchases" route="purchases.index" action-label="View All Purchases">
        <x-dashboard.empty title="No recent purchases." text="New receiving activity will appear here." />
      </x-dashboard.section>
    </div>
    <div>
      <x-dashboard.section title="Quick Actions">
        <x-dashboard.quick-actions :actions="[
          ['label' => 'Add Medicine', 'description' => 'Update catalog', 'icon' => 'plus', 'page' => 'Medicines', 'route' => 'medicines.create'],
          ['label' => 'Add Supplier', 'description' => 'Manage suppliers', 'icon' => 'truck', 'page' => 'Suppliers', 'route' => 'suppliers.index'],
          ['label' => 'New Purchase', 'description' => 'Record procurement', 'icon' => 'clipboard-plus', 'page' => 'Purchases', 'route' => 'purchases.create'],
          ['label' => 'Open POS', 'description' => 'Start a sale', 'icon' => 'monitor-smartphone', 'page' => 'Point of Sale', 'route' => 'pos.index', 'primary' => true],
          ['label' => 'View Reports', 'description' => 'Operational reports', 'icon' => 'chart-no-axes-combined', 'page' => 'Reports'],
          ['label' => 'Manage Users', 'description' => 'User access', 'icon' => 'user-cog', 'page' => 'Users', 'route' => 'users.index'],
        ]" />
      </x-dashboard.section>
      {{-- Each alert card opens its alert page with the frozen status filter (data-dashboard-alert-filter); figures in L16. --}}
      <x-dashboard.section title="Operational Alerts">
        <x-dashboard.alert-cards :alerts="[
          ['label' => 'Expired Batches', 'description' => 'Stock needs immediate review.', 'icon' => 'circle-alert', 'tone' => 'is-danger', 'page' => 'Expiry Alerts', 'url' => route('alerts.expiry', ['status' => 'Expired'])],
          ['label' => 'Out of Stock', 'description' => 'Medicines unavailable for sale.', 'icon' => 'package-x', 'tone' => 'is-danger', 'page' => 'Low Stock', 'url' => route('alerts.low-stock', ['status' => 'Out of Stock'])],
          ['label' => 'Low Stock Items', 'description' => 'Reached their reorder level.', 'icon' => 'triangle-alert', 'tone' => 'is-warning', 'page' => 'Low Stock', 'url' => route('alerts.low-stock', ['status' => 'Low Stock'])],
          ['label' => 'Expiring Soon', 'description' => 'Batches within the warning window.', 'icon' => 'calendar-clock', 'tone' => 'is-info', 'page' => 'Expiry Alerts', 'url' => route('alerts.expiry', ['status' => 'Expiring Soon'])],
        ]" />
      </x-dashboard.section>
      <x-dashboard.section title="Top Selling Medicines">
        <x-dashboard.empty title="No sales yet." text="Top-selling medicines will appear here." />
      </x-dashboard.section>
    </div>
  </div>
@endsection
