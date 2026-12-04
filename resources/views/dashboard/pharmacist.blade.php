@extends('layouts.app')
@section('title', 'Dashboard')
@push('styles')<link rel="stylesheet" href="{{ asset('assets/css/dashboard.css') }}">@endpush

{{-- Every value comes from App\Support\DashboardData (L16, plan D25): the active branch, one "today" per request. --}}
@section('content')
  <x-dashboard.header copy="Stay ahead of medicines, stock and dispensing priorities." :today="$today" />
  <section class="dashboard-grid dashboard-kpis" aria-label="Dashboard metrics">
    <x-dashboard.kpi label="Active Medicines" :value="$activeMedicines" note="Available in your catalog" icon="pill" tone="primary" />
    <x-dashboard.kpi label="Low Stock Medicines" :value="$summary['lowStock']" note="Need stock attention" icon="package-minus" tone="warning" />
    <x-dashboard.kpi label="Expiring Batches" :value="$summary['expiringBatches']" :note="'Within '.$warningDays.' '.\Illuminate\Support\Str::plural('day', $warningDays)" icon="calendar-clock" tone="danger" />
    <x-dashboard.kpi label="Pending Prescriptions" :value="$openPrescriptionCount" note="Awaiting dispensing action" icon="file-clock" tone="info" />
    <x-dashboard.kpi label="Today's Pharmacy Sales" :value="\App\Support\Money::ugx($todaysSales['total'])" :note="$todaysSales['transactions'].' completed '.\Illuminate\Support\Str::plural('transaction', $todaysSales['transactions'])" icon="receipt-text" tone="success" />
  </section>
  <div class="dashboard-grid dashboard-split">
    <div>
      <x-dashboard.section title="Expiry Alerts" action="Expiry Alerts" route="alerts.expiry" action-label="View All Expiry Alerts">
        @if ($expiryAlerts->isEmpty())
          <x-dashboard.empty title="No urgent expiry alerts." text="Expiring batches will appear here." />
        @else
          <article class="app-card table-card dashboard-table">
            <div class="table-responsive">
              <table class="table app-table">
                <thead><tr><th>Medicine</th><th>Batch</th><th class="numeric">Remaining</th><th>Expiry Date</th><th>Status</th></tr></thead>
                <tbody>
                  @foreach ($expiryAlerts as $batch)
                    @php($expiryStatus = $stock->expiryStatusOf($batch))
                    <tr>
                      <td>{{ $batch->medicine?->name }}</td>
                      <td><span class="reference">{{ $batch->batch_number }}</span></td>
                      <td class="numeric">{{ $batch->quantity_remaining }}</td>
                      <td>{{ $batch->expiry_date->format('d M Y') }}</td>
                      <td><span class="badge-status {{ $expiryStatus->badgeClass() }}">{{ $expiryStatus->value }}</span></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </article>
        @endif
      </x-dashboard.section>
      {{-- Pending AND Processing prescriptions: both still await dispensing (DashboardData::openPrescriptions()). --}}
      <x-dashboard.section title="Pending Prescriptions" action="Prescriptions" route="prescriptions.index" action-label="View All Prescriptions">
        @if ($openPrescriptions->isEmpty())
          <x-dashboard.empty title="No prescriptions need attention." text="Pending prescriptions will appear here." />
        @else
          <article class="app-card table-card dashboard-table">
            <div class="table-responsive">
              <table class="table app-table">
                <thead><tr><th>Reference</th><th>Customer</th><th>Prescriber</th><th>Date</th><th>Status</th></tr></thead>
                <tbody>
                  @foreach ($openPrescriptions as $prescription)
                    <tr>
                      <td>@can('view', $prescription)<a href="{{ route('prescriptions.show', $prescription) }}" class="reference text-decoration-none">{{ $prescription->prescription_reference }}</a>@else<span class="reference">{{ $prescription->prescription_reference }}</span>@endcan</td>
                      <td>{{ $prescription->customerName() }}</td>
                      <td>{{ $prescription->prescriber_name }}</td>
                      <td>{{ $prescription->prescription_date->format('d M Y') }}</td>
                      <td><span class="badge-status {{ $prescription->status->badgeClass() }}">{{ $prescription->status->value }}</span></td>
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
          ['label' => 'Add Prescription', 'description' => 'Record prescription', 'icon' => 'file-plus', 'page' => 'Prescriptions', 'route' => 'prescriptions.create'],
          ['label' => 'View Current Stock', 'description' => 'Inspect availability', 'icon' => 'boxes', 'page' => 'Current Stock', 'route' => 'stock.index'],
          ['label' => 'Receive Stock', 'description' => 'Confirm delivery', 'icon' => 'package-check', 'page' => 'Receive Stock', 'route' => 'purchases.index'],
          ['label' => 'Open POS', 'description' => 'Start a sale', 'icon' => 'monitor-smartphone', 'page' => 'Point of Sale', 'route' => 'pos.index', 'primary' => true],
          ['label' => 'Expiry Alerts', 'description' => 'Review batches', 'icon' => 'calendar-clock', 'page' => 'Expiry Alerts', 'route' => 'alerts.expiry'],
        ]" />
      </x-dashboard.section>
      <x-dashboard.section title="Low Stock" action="Low Stock" route="alerts.low-stock" action-label="View Low Stock">
        @if ($lowStock->isEmpty())
          <x-dashboard.empty title="No stock warnings." text="Stock levels are within their reorder targets." />
        @else
          <article class="app-card table-card dashboard-table">
            <div class="table-responsive">
              <table class="table app-table">
                <thead><tr><th>Medicine</th><th class="numeric">Available</th><th class="numeric">Reorder level</th><th>Status</th></tr></thead>
                <tbody>
                  @foreach ($lowStock as $medicine)
                    <tr>
                      <td>{{ $medicine->name }}</td>
                      <td class="numeric">{{ $medicine->saleable_stock }}</td>
                      <td class="numeric">{{ $medicine->reorder_level }}</td>
                      <td><span class="badge-status {{ $medicine->stock_status->badgeClass() }}">{{ $medicine->stock_status->value }}</span></td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </article>
        @endif
      </x-dashboard.section>
      {{-- The same Received purchases as the Administrator's Recent Purchases (newest received_at first, plan D25). --}}
      <x-dashboard.section title="Recent Receiving" action="Purchases" route="purchases.index" action-label="View Purchases">
        <article class="app-card">
          <div class="compact-list">
            @forelse ($recentReceiving as $purchase)
              <div class="compact-list-item">
                <span class="compact-rank"><i data-lucide="package-check" aria-hidden="true"></i></span>
                <div class="compact-list-copy">
                  <strong>@can('view', $purchase)<a href="{{ route('purchases.show', $purchase) }}" class="reference text-decoration-none">{{ $purchase->purchase_reference }}</a>@else{{ $purchase->purchase_reference }}@endcan</strong>
                  <span>{{ $purchase->supplier?->name }} · {{ $purchase->items_count }} medicine {{ \Illuminate\Support\Str::plural('line', $purchase->items_count) }}</span>
                </div>
                <span class="compact-list-value"><x-dashboard.time :at="$purchase->received_at ?? $purchase->purchase_date" /></span>
              </div>
            @empty
              <div class="dashboard-empty"><strong>No receiving activity.</strong><p>Received purchases will appear here.</p></div>
            @endforelse
          </div>
        </article>
      </x-dashboard.section>
    </div>
  </div>
@endsection
