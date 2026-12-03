@extends('layouts.app')
@section('title', 'Expiry Alerts')

@push('styles')
  {{-- medicines.css holds .medicine-secondary, which the frozen alert rows reuse. --}}
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/alerts.css') }}">
@endpush

{{-- The frozen alerts.js expiry(). $summary: CurrentStock::summary() (the cards, whatever the filters are).
     $batches: paginator of CurrentStock::expiryAlerts() rows (the branch's batches with stock that are Expired or Expiring
     Soon, every medicine) with medicine loaded, plus supplier and purchase when $showActions.
     $stock: this request's CurrentStock (one today for the badges, the days labels and the modals). $branch: active branch.
     $categories / $categoryId, $status (ExpiryStatus|null), $filtersActive.
     $showActions: whether rows show the Batch, Medicine and Stock buttons and the Batch Details modals exist (Administrator,
     Pharmacist), or the frozen "Awareness only" (Cashier). A display choice, not a permission. Read-only. --}}
@section('content')
  <section class="alerts-page">
    <x-page-header class="alerts-header" title="Expiry Alerts" subtitle="Monitor medicine batches that are expired or approaching expiry."
      :crumbs="[['label' => 'Alerts'], ['label' => 'Expiry Alerts']]" />

    <div class="alerts-summary alerts-summary-three">
      @include('alerts._card', ['tone' => 'danger', 'icon' => 'triangle-alert', 'label' => 'Expired Batches', 'value' => $summary['expiredBatches'], 'note' => 'Physically present stock remains traceable'])
      @include('alerts._card', ['tone' => 'warning', 'icon' => 'calendar-clock', 'label' => 'Expiring Soon', 'value' => $summary['expiringBatches'], 'note' => 'Within the configured warning window'])
      @include('alerts._card', ['tone' => 'info', 'icon' => 'package-search', 'label' => 'Units at Risk', 'value' => $summary['unitsAtRisk'], 'note' => 'Remaining units in these batches'])
    </div>

    <x-filter-bar class="alerts-filter-bar" :action="route('alerts.expiry')" :statuses="false" placeholder="Medicine, generic name, batch number..."
      label="Expiry alert filters" search-label="Search batches" :active="$filtersActive">
      <div class="filter-control">
        <label class="form-label" for="expiryAlertCategory">Category</label>
        <select class="form-select" id="expiryAlertCategory" name="category" data-auto-submit>
          <option value="">All Categories</option>
          @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="expiryAlertStatus">Expiry Status</label>
        <select class="form-select" id="expiryAlertStatus" name="status" data-auto-submit>
          <option value="all">All Alerts</option>
          @foreach ([\App\Enums\ExpiryStatus::Expired, \App\Enums\ExpiryStatus::ExpiringSoon] as $option)
            <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
    </x-filter-bar>

    <x-table-card class="alerts-table" :paginator="$batches" label="alerts">
      <x-slot:heading>
        <div class="alerts-table-heading">
          <div><h2>Batches requiring expiry review</h2><p>Expiry status is derived from batch expiry date and the shared warning threshold.</p></div>
          <span>{{ $batches->total() }} {{ $batches->total() === 1 ? 'alert' : 'alerts' }}</span>
        </div>
      </x-slot:heading>
      <x-slot:head>
        <tr><th>Medicine</th><th>Batch Number</th><th class="numeric">Quantity Remaining</th><th>Expiry Date</th><th>Days to Expiry</th><th>Expiry Status</th><th class="table-actions">Actions</th></tr>
      </x-slot:head>

      @forelse ($batches as $batch)
        @php
          $expiryStatus = $stock->expiryStatusOf($batch);
          $daysLabel = $stock->expiryDaysLabel($batch);
        @endphp
        <tr>
          <td><strong>{{ $batch->medicine->name }}</strong><span class="medicine-secondary">{{ implode(' · ', array_filter([$batch->medicine->strength, $batch->medicine->dosage_form], fn (?string $part): bool => $part !== null && $part !== '')) }}</span></td>
          <td><span class="reference">{{ $batch->batch_number }}</span></td>
          <td class="numeric"><strong>{{ $batch->quantity_remaining }}</strong></td>
          {{-- The frozen screen shows the days label twice: under the date and in Days to Expiry (kept, plan D24). --}}
          <td>{{ $batch->expiry_date->format('d M Y') }}<span class="alerts-days {{ $expiryStatus === \App\Enums\ExpiryStatus::Expired ? 'danger' : '' }}">{{ $daysLabel }}</span></td>
          <td>{{ $daysLabel }}</td>
          <td><span class="badge-status {{ $expiryStatus->badgeClass() }}">{{ $expiryStatus->value }}</span></td>
          <td class="table-actions">
            @if ($showActions)
              {{-- Batch and Medicine are frozen; Stock is a deliberate addition (D24): Stock Details is where the
                   Administrator writes an expired batch off. --}}
              <span class="alert-row-actions">
                <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#batch-{{ $batch->id }}" aria-label="View batch {{ $batch->batch_number }}"><i data-lucide="boxes" aria-hidden="true"></i>Batch</button>
                <a class="btn btn-outline-primary btn-sm" href="{{ route('medicines.show', $batch->medicine) }}" aria-label="View {{ $batch->medicine->name }}"><i data-lucide="pill" aria-hidden="true"></i>Medicine</a>
                <a class="btn btn-outline-primary btn-sm" href="{{ route('stock.show', $batch->medicine) }}" aria-label="View {{ $batch->medicine->name }} stock"><i data-lucide="boxes" aria-hidden="true"></i>Stock</a>
              </span>
            @else
              <span class="text-secondary small">Awareness only</span>
            @endif
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="7">
            {{-- The frozen texts: no alert at all (both batch cards are 0), or alerts that the filters hide. --}}
            @if ($summary['expiredBatches'] + $summary['expiringBatches'] === 0)
              <x-empty-state :card="false" icon="circle-check" title="No expiry alerts at the moment." text="No batches are expired or within the configured warning period." />
            @else
              <x-empty-state :card="false" icon="circle-check" title="No expiry alerts match these filters." text="Try another search or reset the filters." />
            @endif
          </td>
        </tr>
      @endforelse
    </x-table-card>
  </section>

  @if ($showActions)
    @push('modals')
      {{-- One Batch Details modal per row on this page (at most 4), as Stock Movements renders them. --}}
      @foreach ($batches as $batch)
        @include('inventory.stock._batch-modal', ['batch' => $batch, 'medicine' => $batch->medicine, 'branch' => $branch, 'stock' => $stock])
      @endforeach
    @endpush
  @endif
@endsection
