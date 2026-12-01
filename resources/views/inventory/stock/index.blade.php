@extends('layouts.app')
@section('title', 'Current Stock')

@push('styles')
  {{-- medicines.css holds .medicine-secondary, which the frozen stock screen reuses. --}}
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

{{-- $branch: the active branch. $summary: CurrentStock::summary() (the five cards, whatever the filters are).
     $medicines: paginator of medicines with their stock figures (CurrentStock::addTo), inactive medicines included as frozen.
     $categories / $categoryId, $status (StockStatus|null), $risk (ExpiryRisk|null), $filtersActive.
     Read-only: no stock is written from this page. --}}
@section('content')
  <section class="stock-page">
    <x-page-header title="Current Stock" :subtitle="'Monitor availability, batches and expiry risk for '.$branch->name.'.'"
      :crumbs="[['label' => 'Inventory'], ['label' => 'Current Stock']]" />

    <div class="stock-grid" aria-label="Stock summary">
      <x-stat-card label="Total Saleable Units" :value="$summary['saleableUnits']" icon="boxes" />
      <x-stat-card label="Low Stock Medicines" :value="$summary['lowStock']" icon="package-minus" />
      <x-stat-card label="Out of Stock Medicines" :value="$summary['outOfStock']" icon="package-x" />
      <x-stat-card label="Expiring Batches" :value="$summary['expiringBatches']" icon="calendar-clock" />
      <x-stat-card label="Expired Quantity" :value="$summary['expiredQuantity']" icon="triangle-alert" />
    </div>

    <x-filter-bar :action="route('stock.index')" :statuses="false" placeholder="Search stock..." label="Current stock filters" search-label="Search" :active="$filtersActive">
      <div class="filter-control">
        <label class="form-label" for="stockCat">Category</label>
        <select class="form-select" id="stockCat" name="category" data-auto-submit>
          <option value="">All Categories</option>
          @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="stockStatus">Stock Status</label>
        <select class="form-select" id="stockStatus" name="stock" data-auto-submit>
          <option value="all">All Stock Statuses</option>
          @foreach (\App\Enums\StockStatus::cases() as $option)
            <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="stockExpiry">Expiry State</label>
        <select class="form-select" id="stockExpiry" name="expiry" data-auto-submit>
          <option value="all">All Expiry States</option>
          @foreach (\App\Enums\ExpiryRisk::filterable() as $option)
            <option value="{{ $option->value }}" @selected($risk === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
    </x-filter-bar>

    <x-table-card class="stock-table" :paginator="$medicines" label="records" pager="vendor.pagination.previous-next">
      <x-slot:head>
        <tr><th>Medicine</th><th>Category</th><th class="numeric">Saleable Stock</th><th class="numeric">Reorder Level</th><th>Stock Status</th><th class="numeric">Batches</th><th>Nearest Valid Expiry</th><th>Expiry Risk</th><th>Actions</th></tr>
      </x-slot:head>

      @forelse ($medicines as $medicine)
        <tr>
          <td><strong>{{ $medicine->name }}</strong><span class="medicine-secondary">{{ $medicine->generic_name }}</span></td>
          <td>{{ $medicine->category?->name ?? 'Unassigned' }}</td>
          <td class="numeric">{{ $medicine->saleable_stock }}</td>
          <td class="numeric">{{ $medicine->reorder_level }}</td>
          <td><span class="badge-status {{ $medicine->stock_status->badgeClass() }}">{{ $medicine->stock_status->value }}</span></td>
          <td class="numeric">{{ $medicine->batch_count }}</td>
          <td>{{ $medicine->nearest_expiry?->format('d M Y') ?? '—' }}</td>
          <td><span class="badge-status {{ $medicine->expiry_risk->badgeClass() }}">{{ $medicine->expiry_risk->value }}</span></td>
          <td>
            <span class="stock-actions">
              <a class="btn btn-outline-primary" href="{{ route('stock.show', $medicine) }}" title="View stock details" aria-label="View stock details for {{ $medicine->name }}"><i data-lucide="eye" aria-hidden="true"></i></a>
              <a class="btn btn-outline-primary" href="{{ route('medicines.show', $medicine) }}" title="View medicine" aria-label="View medicine {{ $medicine->name }}"><i data-lucide="pill" aria-hidden="true"></i></a>
            </span>
          </td>
        </tr>
      @empty
        {{-- The frozen table is left empty; one row says why (approved for L11A). --}}
        <tr>
          <td colspan="9">
            @if ($filtersActive)
              <x-empty-state :card="false" icon="search-x" title="No medicines match the selected filters." text="Reset filters to restore the stock list." :reset-url="route('stock.index')" />
            @else
              <x-empty-state :card="false" icon="boxes" title="No medicines have been added yet." text="Stock appears here once medicines are added and received into this branch." />
            @endif
          </td>
        </tr>
      @endforelse
    </x-table-card>
  </section>
@endsection
