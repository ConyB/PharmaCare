@extends('layouts.app')
@section('title', 'Dashboard')
@push('styles')<link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">@endpush

@section('content')
  <x-dashboard.header copy="Your sales activity and customer service priorities are ready." />
  <section class="dashboard-grid dashboard-kpis" aria-label="Dashboard metrics">
    <x-dashboard.kpi label="Today's Sales" note="Your completed sales" icon="banknote" tone="primary" />
    <x-dashboard.kpi label="Transactions" note="Completed today" icon="receipt-text" tone="success" />
    <x-dashboard.kpi label="Receipts Generated" note="For your sales today" icon="receipt" tone="info" />
    <x-dashboard.kpi label="Low Stock Awareness" note="Medicines need attention" icon="package-minus" tone="warning" />
  </section>
  <div class="dashboard-grid dashboard-split">
    <div>
      <x-dashboard.section title="Recent Sales" action="Sales History" route="sales.index" action-label="View All Sales">
        <x-dashboard.empty title="No recent sales." text="Completed sales will appear here." />
      </x-dashboard.section>
      <x-dashboard.section title="Recent Receipts" action="Receipts" route="receipts.index" action-label="View All Receipts">
        <x-dashboard.empty title="No recent receipts." text="Receipts from your completed sales will appear here." />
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
          ['label' => 'Out of Stock', 'description' => 'Unavailable medicines cannot be sold.', 'icon' => 'package-x', 'tone' => 'is-danger', 'page' => 'Current Stock', 'url' => route('stock.index')],
          ['label' => 'Low Stock Medicines', 'description' => 'Confirm availability before sale.', 'icon' => 'triangle-alert', 'tone' => 'is-warning', 'page' => 'Current Stock', 'url' => route('stock.index')],
        ]" />
      </x-dashboard.section>
    </div>
  </div>
@endsection
