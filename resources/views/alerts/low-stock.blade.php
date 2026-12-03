@extends('layouts.app')
@section('title', 'Low Stock Alerts')

@push('styles')
  {{-- medicines.css holds .medicine-secondary, which the frozen alert rows reuse. --}}
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/alerts.css') }}">
@endpush

{{-- The frozen alerts.js lowStock(). $summary: CurrentStock::summary() (the cards, whatever the filters are).
     $medicines: paginator of CurrentStock::lowStockAlerts() rows (Active medicines, Low Stock or Out of Stock) with category.
     $categories / $categoryId, $status (StockStatus|null), $filtersActive.
     $showActions: whether rows show the Medicine and Stock buttons (Administrator, Pharmacist) or the frozen "Awareness only"
     (Cashier). It is a display choice, not a permission. Read-only: nothing is written from this page. --}}
@section('content')
  <section class="alerts-page">
    <x-page-header class="alerts-header" title="Low Stock Alerts" subtitle="Monitor medicines that have reached or fallen below their reorder levels."
      :crumbs="[['label' => 'Alerts'], ['label' => 'Low Stock']]">
      @can('is-admin')
        <a class="btn btn-primary" href="{{ route('purchases.index') }}"><i data-lucide="shopping-cart" aria-hidden="true"></i>Go to Purchases</a>
      @endcan
    </x-page-header>

    <div class="alerts-summary">
      @include('alerts._card', ['tone' => 'warning', 'icon' => 'package-minus', 'label' => 'Low Stock Medicines', 'value' => $summary['lowStock'], 'note' => 'At or below reorder level'])
      @include('alerts._card', ['tone' => 'danger', 'icon' => 'package-x', 'label' => 'Out of Stock Medicines', 'value' => $summary['outOfStock'], 'note' => 'No valid units available to sell'])
    </div>

    <x-filter-bar class="alerts-filter-bar" :action="route('alerts.low-stock')" :statuses="false" placeholder="Medicine, generic name, strength..."
      label="Low stock alert filters" search-label="Search medicines" :active="$filtersActive">
      <div class="filter-control">
        <label class="form-label" for="lowAlertCategory">Category</label>
        <select class="form-select" id="lowAlertCategory" name="category" data-auto-submit>
          <option value="">All Categories</option>
          @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="lowAlertStatus">Stock Status</label>
        <select class="form-select" id="lowAlertStatus" name="status" data-auto-submit>
          <option value="all">All Alerts</option>
          @foreach ([\App\Enums\StockStatus::LowStock, \App\Enums\StockStatus::OutOfStock] as $option)
            <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
    </x-filter-bar>

    <x-table-card class="alerts-table" :paginator="$medicines" label="alerts">
      <x-slot:heading>
        <div class="alerts-table-heading">
          <div><h2>Medicines requiring attention</h2><p>Saleable stock is derived from valid, unexpired batches only.</p></div>
          <span>{{ $medicines->total() }} {{ $medicines->total() === 1 ? 'alert' : 'alerts' }}</span>
        </div>
      </x-slot:heading>
      <x-slot:head>
        <tr><th>Medicine</th><th>Category</th><th class="numeric">Saleable Stock</th><th class="numeric">Reorder Level</th><th>Status</th><th>Nearest Valid Expiry</th><th class="table-actions">Actions</th></tr>
      </x-slot:head>

      @forelse ($medicines as $medicine)
        <tr>
          <td><strong>{{ $medicine->name }}</strong><span class="medicine-secondary">{{ implode(' · ', array_filter([$medicine->strength, $medicine->dosage_form], fn (?string $part): bool => $part !== null && $part !== '')) }}</span></td>
          <td>{{ $medicine->category?->name ?? 'Unassigned' }}</td>
          <td class="numeric"><strong>{{ $medicine->saleable_stock }}</strong></td>
          <td class="numeric">{{ $medicine->reorder_level }}</td>
          <td><span class="badge-status {{ $medicine->stock_status->badgeClass() }}">{{ $medicine->stock_status->value }}</span></td>
          <td>{{ $medicine->nearest_expiry?->format('d M Y') ?? 'No valid batch' }}</td>
          <td class="table-actions">
            @if ($showActions)
              <span class="alert-row-actions">
                <a class="btn btn-outline-primary btn-sm" href="{{ route('medicines.show', $medicine) }}" aria-label="View {{ $medicine->name }} medicine"><i data-lucide="pill" aria-hidden="true"></i>Medicine</a>
                <a class="btn btn-outline-primary btn-sm" href="{{ route('stock.show', $medicine) }}" aria-label="View {{ $medicine->name }} stock"><i data-lucide="boxes" aria-hidden="true"></i>Stock</a>
              </span>
            @else
              <span class="text-secondary small">Awareness only</span>
            @endif
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="7">
            {{-- The frozen texts: no alert at all (the cards are 0), or alerts that the filters hide. --}}
            @if ($summary['lowStock'] + $summary['outOfStock'] === 0)
              <x-empty-state :card="false" icon="circle-check" title="Stock levels are healthy." text="No medicines currently require low-stock attention." />
            @else
              <x-empty-state :card="false" icon="circle-check" title="No low-stock alerts match these filters." text="Try another search or reset the filters." />
            @endif
          </td>
        </tr>
      @endforelse
    </x-table-card>
  </section>
@endsection
