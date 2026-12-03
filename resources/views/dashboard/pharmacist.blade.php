@extends('layouts.app')
@section('title', 'Dashboard')
@push('styles')<link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">@endpush

@section('content')
  <x-dashboard.header copy="Stay ahead of medicines, stock and dispensing priorities." />
  <section class="dashboard-grid dashboard-kpis" aria-label="Dashboard metrics">
    <x-dashboard.kpi label="Active Medicines" note="Available in your catalog" icon="pill" tone="primary" />
    <x-dashboard.kpi label="Low Stock Medicines" note="Need stock attention" icon="package-minus" tone="warning" />
    <x-dashboard.kpi label="Expiring Batches" note="Within the expiry warning period" icon="calendar-clock" tone="danger" />
    <x-dashboard.kpi label="Pending Prescriptions" note="Awaiting dispensing action" icon="file-clock" tone="info" />
    <x-dashboard.kpi label="Today's Pharmacy Sales" note="Completed transactions" icon="receipt-text" tone="success" />
  </section>
  <div class="dashboard-grid dashboard-split">
    <div>
      <x-dashboard.section title="Expiry Alerts" action="Expiry Alerts" route="alerts.expiry" action-label="View All Expiry Alerts">
        <x-dashboard.empty title="No urgent expiry alerts." text="Expiring batches will appear here." />
      </x-dashboard.section>
      <x-dashboard.section title="Pending Prescriptions" action="Prescriptions" route="prescriptions.index" action-label="View All Prescriptions">
        <x-dashboard.empty title="No prescriptions need attention." text="Pending prescriptions will appear here." />
      </x-dashboard.section>
    </div>
    <div>
      <x-dashboard.section title="Quick Actions">
        <x-dashboard.quick-actions :actions="[
          ['label' => 'Add Medicine', 'description' => 'Update catalog', 'icon' => 'plus', 'page' => 'Medicines', 'route' => 'medicines.create'],
          ['label' => 'Add Prescription', 'description' => 'Record prescription', 'icon' => 'file-plus', 'page' => 'Prescriptions', 'route' => 'prescriptions.create'],
          ['label' => 'View Current Stock', 'description' => 'Inspect availability', 'icon' => 'boxes', 'page' => 'Current Stock', 'route' => 'stock.index'],
          ['label' => 'Receive Stock', 'description' => 'Confirm delivery', 'icon' => 'package-check', 'page' => 'Receive Stock', 'route' => 'purchases.index'],
          ['label' => 'Open POS', 'description' => 'Start a sale', 'icon' => 'monitor-smartphone', 'page' => 'Point of Sale', 'route' => 'pos.index', 'primary' => true],
          ['label' => 'Expiry Alerts', 'description' => 'Review batches', 'icon' => 'calendar-clock', 'page' => 'Expiry Alerts', 'route' => 'alerts.expiry'],
        ]" />
      </x-dashboard.section>
      <x-dashboard.section title="Low Stock" action="Low Stock" route="alerts.low-stock" action-label="View Low Stock">
        <x-dashboard.empty title="No stock warnings." text="Stock levels are within their reorder targets." />
      </x-dashboard.section>
      <x-dashboard.section title="Recent Receiving" action="Purchases" route="purchases.index" action-label="View Purchases">
        <x-dashboard.empty title="No receiving activity." text="Received purchases will appear here." />
      </x-dashboard.section>
    </div>
  </div>
@endsection
