@extends('layouts.app')
@section('title', 'Medicines')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
@endpush

{{-- $medicines: paginator, each medicine with its active-branch stock figures (CurrentStock::addTo). $categories: the Active
     categories for the filter. $categoryId: the chosen one or null. $stockStatus: the chosen StockStatus or null.
     $total / $active: whole-organization counts. $summary: CurrentStock::summary() (Low Stock and Out of Stock count Active
     medicines; Expiring Batches counts the branch's batches with stock): the same figures as Current Stock.
     $warningDays: system_settings.expiry_warning_days. $canManage: may add medicines (and import them).
     $import / $importState: the CSV import module and what its modal shows (only when $canManage). --}}
@section('content')
  @php
      $status = \App\Support\ListFilter::status()?->value ?? 'all';
  @endphp
  <section class="medicines-page">
    <x-page-header title="Medicines" subtitle="Manage the pharmacy medicine catalog, pricing and availability."
      :crumbs="[['label' => 'Inventory'], ['label' => 'Medicines']]">
      @if ($canManage)
        <button type="button" class="btn btn-outline-primary" data-csv-open><i data-lucide="upload" aria-hidden="true"></i>Import CSV</button>
        <a class="btn btn-outline-primary" href="{{ route('imports.template', $import->slug()) }}"><i data-lucide="download" aria-hidden="true"></i>Download Template</a>
        <a class="btn btn-primary" href="{{ route('medicines.create') }}"><i data-lucide="plus" aria-hidden="true"></i>Add Medicine</a>
      @endif
    </x-page-header>

    <div class="medicine-summary-grid" aria-label="Medicine summary">
      <x-stat-card label="Active Medicines" :value="$active" note="Available in catalog" icon="pill" />
      <x-stat-card label="Low Stock Medicines" :value="$summary['lowStock']" note="At reorder level" icon="package-minus" />
      <x-stat-card label="Out of Stock" :value="$summary['outOfStock']" note="No saleable stock" icon="package-x" />
      <x-stat-card label="Expiring Batches" :value="$summary['expiringBatches']" :note="'Within '.$warningDays.' days'" icon="calendar-clock" />
    </div>

    {{-- "all" in the Stock Status select is no filter, so the page says itself when Reset Filters shows. --}}
    <x-filter-bar :action="route('medicines.index')" :statuses="false" placeholder="Search medicines..." label="Medicines filters" search-label="Search"
      :active="\App\Support\ListFilter::text('search') !== '' || $status !== 'all' || $categoryId !== null || $stockStatus !== null">
      <div class="filter-control">
        <label class="form-label" for="medicineCategoryFilter">Category</label>
        <select class="form-select" id="medicineCategoryFilter" name="category" data-auto-submit>
          <option value="">All Categories</option>
          @foreach ($categories as $category)
            <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="medicineStatusFilter">Medicine Status</label>
        <select class="form-select" id="medicineStatusFilter" name="status" data-auto-submit>
          <option value="all">All Statuses</option>
          @foreach (\App\Enums\RecordStatus::cases() as $option)
            <option value="{{ $option->value }}" @selected($status === $option->value)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="medicineStockFilter">Stock Status</label>
        <select class="form-select" id="medicineStockFilter" name="stock" data-auto-submit>
          <option value="all">All Stock Statuses</option>
          @foreach (\App\Enums\StockStatus::cases() as $option)
            <option value="{{ $option->value }}" @selected($stockStatus === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
    </x-filter-bar>

    @if ($medicines->isEmpty())
      @if ($total === 0)
        <x-empty-state icon="pill" title="No medicines have been added yet."
          :text="$canManage ? 'Add medicines to begin building the pharmacy catalog.' : 'No medicines are currently available.'">
          @if ($canManage)
            <a class="btn btn-primary" href="{{ route('medicines.create') }}"><i data-lucide="plus" aria-hidden="true"></i>Add Medicine</a>
          @endif
        </x-empty-state>
      @else
        <x-empty-state icon="search-x" title="No medicines match the selected filters." text="Reset filters to restore the medicine catalog." :reset-url="route('medicines.index')" />
      @endif
    @else
      <x-table-card class="medicines-table" :paginator="$medicines" label="medicines">
        <x-slot:head>
          <tr><th>Medicine</th><th>Category</th><th>Dosage / Strength</th><th>Unit</th><th class="numeric">Selling Price</th><th class="numeric">Current Stock</th><th>Stock Status</th><th>Medicine Status</th><th class="table-actions">Actions</th></tr>
        </x-slot:head>

        @foreach ($medicines as $medicine)
          <tr>
            <td><span class="medicine-primary">{{ $medicine->name }}</span><span class="medicine-secondary">{{ $medicine->generic_name ?: '—' }}</span></td>
            <td>{{ $medicine->category?->name ?? 'Unassigned' }}</td>
            <td><span class="medicine-dose">{{ $medicine->dosage_form }} · {{ $medicine->strength }}</span></td>
            <td>{{ $medicine->unit }}</td>
            <td class="numeric">{{ \App\Support\Money::ugx($medicine->selling_price) }}</td>
            <td class="numeric">{{ $medicine->saleable_stock }}</td>
            <td><span class="badge-status {{ $medicine->stock_status->badgeClass() }}">{{ $medicine->stock_status->value }}</span></td>
            <td><x-status-badge :status="$medicine->status" :icon="false" /></td>
            <td class="table-actions">
              <span class="row-actions">
                <a class="btn btn-outline-primary" href="{{ route('medicines.show', $medicine) }}" title="View {{ $medicine->name }}" aria-label="View {{ $medicine->name }}"><i data-lucide="eye" aria-hidden="true"></i></a>
                @can('update', $medicine)
                  <a class="btn btn-outline-primary" href="{{ route('medicines.edit', $medicine) }}" title="Edit {{ $medicine->name }}" aria-label="Edit {{ $medicine->name }}"><i data-lucide="pencil" aria-hidden="true"></i></a>
                @endcan
                @can('changeStatus', $medicine)
                  @include('inventory.medicines._status-button', ['medicine' => $medicine, 'iconOnly' => true])
                @endcan
                <a class="btn btn-outline-primary" href="{{ route('stock.show', $medicine) }}" title="View stock for {{ $medicine->name }}" aria-label="View stock for {{ $medicine->name }}"><i data-lucide="boxes" aria-hidden="true"></i></a>
              </span>
            </td>
          </tr>
        @endforeach
      </x-table-card>
    @endif
  </section>

  @if ($canManage)
    <x-csv-import-modal :module="$import" :state="$importState" />
  @endif
@endsection
