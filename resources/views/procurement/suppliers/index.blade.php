@extends('layouts.app')
@section('title', 'Suppliers')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/suppliers.css') }}">
@endpush
@push('scripts')
  <script src="{{ asset('assets/js/supplier-details.js') }}"></script>
@endpush

{{-- $suppliers: paginator. $total / $active / $inactive: whole-organization counts. $canManage: the Administrator.
     $import / $importState: the CSV import module and what its modal shows (Administrator only). --}}
@section('content')
  <section class="suppliers-page">
    <x-page-header title="Suppliers" subtitle="Manage pharmacy suppliers and procurement contacts."
      :crumbs="[['label' => 'Procurement'], ['label' => 'Suppliers']]">
      @if ($canManage)
        <button type="button" class="btn btn-outline-primary" data-csv-open><i data-lucide="upload" aria-hidden="true"></i>Import CSV</button>
        <a class="btn btn-outline-primary" href="{{ route('imports.template', $import->slug()) }}"><i data-lucide="download" aria-hidden="true"></i>Download Template</a>
        <x-modal-button target="supplier-add" class="btn btn-primary"><i data-lucide="plus" aria-hidden="true"></i>Add Supplier</x-modal-button>
      @endif
    </x-page-header>

    <div class="summary-grid" aria-label="Supplier summary">
      <x-stat-card label="Total Suppliers" :value="$total" note="Procurement master data" icon="truck" />
      <x-stat-card label="Active Suppliers" :value="$active" note="Available for future procurement" icon="circle-check" />
      <x-stat-card label="Inactive Suppliers" :value="$inactive" note="Retained for historical records" icon="circle-pause" />
    </div>

    <x-filter-bar :action="route('suppliers.index')" placeholder="Search suppliers..." label="Supplier filters" search-label="Search" />

    @if ($suppliers->isEmpty())
      @if ($total === 0)
        <x-empty-state icon="truck" title="No suppliers have been added yet." text="Add your pharmacy suppliers to prepare for procurement.">
          @if ($canManage)
            <x-modal-button target="supplier-add" class="btn btn-primary"><i data-lucide="plus" aria-hidden="true"></i>Add Supplier</x-modal-button>
          @endif
        </x-empty-state>
      @elseif (\App\Support\ListFilter::text('search') !== '')
        <x-empty-state icon="search-x" title="No suppliers match your search." text="Try another supplier name, contact, phone or email." :reset-url="route('suppliers.index')" />
      @else
        <x-empty-state icon="filter-x" title="No suppliers match the selected filters." text="Reset filters to restore the supplier list." :reset-url="route('suppliers.index')" />
      @endif
    @else
      <x-table-card class="suppliers-table" :paginator="$suppliers" :label="$suppliers->total() === 1 ? 'supplier' : 'suppliers'">
        <x-slot:head>
          <tr><th>Supplier</th><th>Contact Person</th><th>Phone</th><th>Email</th><th>Status</th><th>Last Updated</th><th class="table-actions">Actions</th></tr>
        </x-slot:head>

        @foreach ($suppliers as $supplier)
          @php
              $details = [
                  'id' => $supplier->id,
                  'name' => $supplier->name,
                  'contact_person' => $supplier->contact_person,
                  'phone' => $supplier->phone,
                  'email' => $supplier->email,
                  'address' => $supplier->address,
                  'notes' => $supplier->notes,
                  'status' => $supplier->status->value,
                  'created' => $supplier->created_at?->format('d M Y'),
                  'updated' => $supplier->updated_at?->format('d M Y'),
                  // Purchases of the working branch only (SupplierPurchaseHistory); the same shape for every supplier.
                  'purchases' => ($history[$supplier->id] ?? ['count' => 0, 'total' => null, 'last_date' => null, 'rows' => []]) + ['branch' => $historyBranch?->name, 'shown' => \App\Support\SupplierPurchaseHistory::ROWS],
              ];
          @endphp
          <tr>
            <td><strong class="supplier-name">{{ $supplier->name }}</strong><span class="supplier-address">{{ $supplier->address ?: '—' }}</span></td>
            <td>{{ $supplier->contact_person ?: '—' }}</td>
            <td><span class="supplier-phone">{{ $supplier->phone ?: '—' }}</span></td>
            <td><span class="supplier-email" title="{{ $supplier->email }}">{{ $supplier->email ?: '—' }}</span></td>
            <td><x-status-badge :status="$supplier->status" /></td>
            <td><span class="last-updated">{{ $supplier->updated_at?->format('d M Y') }}</span></td>
            <td class="table-actions">
              <span class="row-actions">
                <button class="btn btn-outline-primary" type="button" data-supplier-details="{{ json_encode($details, JSON_UNESCAPED_UNICODE) }}"
                  title="View {{ $supplier->name }}" aria-label="View {{ $supplier->name }}"><i data-lucide="eye" aria-hidden="true"></i></button>
                @if ($canManage)
                  <x-modal-button target="supplier-edit" :record="$supplier->id" :action="route('suppliers.update', $supplier)"
                    :values="['name' => $supplier->name, 'contact_person' => $supplier->contact_person, 'phone' => $supplier->phone, 'email' => $supplier->email, 'address' => $supplier->address, 'notes' => $supplier->notes, 'status' => $supplier->status->value]"
                    class="btn btn-outline-primary" title="Edit {{ $supplier->name }}" aria-label="Edit {{ $supplier->name }}"><i data-lucide="pencil" aria-hidden="true"></i></x-modal-button>
                  @if ($supplier->status === \App\Enums\RecordStatus::Active)
                    <x-confirm-form :action="route('suppliers.deactivate', $supplier)" method="PATCH" title="Deactivate Supplier?"
                      message="This supplier will no longer be available for new procurement transactions. Existing purchase and stock history will remain unchanged."
                      confirm-label="Deactivate" :label="'Deactivate '.$supplier->name" class="btn btn-danger"><i data-lucide="circle-pause" aria-hidden="true"></i></x-confirm-form>
                  @else
                    <x-confirm-form :action="route('suppliers.activate', $supplier)" method="PATCH" title="Activate Supplier?"
                      message="This supplier will be available for future procurement transactions."
                      confirm-label="Activate" :label="'Activate '.$supplier->name" class="btn btn-primary"><i data-lucide="circle-play" aria-hidden="true"></i></x-confirm-form>
                  @endif
                @endif
              </span>
            </td>
          </tr>
        @endforeach
      </x-table-card>
    @endif
  </section>

  @if ($canManage)
    {{-- Add and Edit share the same fields. --}}
    <x-form-modal form="supplier-add" title="Add Supplier" :action="route('suppliers.store')" submit="Add Supplier" size="lg">
      @include('procurement.suppliers._fields')
    </x-form-modal>

    <x-form-modal form="supplier-edit" title="Edit Supplier" method="PUT" update-route="suppliers.update" submit="Save Changes" size="lg">
      @include('procurement.suppliers._fields')
    </x-form-modal>

    <x-csv-import-modal :module="$import" :state="$importState" />
  @endif

  @push('modals')
    <div class="modal fade" id="supplier-details" tabindex="-1" aria-labelledby="supplier-details-title" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content app-modal-content">
          <div class="modal-header">
            <h2 class="modal-title h5" id="supplier-details-title">Supplier Details</h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <dl class="category-view-list">
              @foreach (['name' => 'Supplier Name', 'contact_person' => 'Contact Person', 'phone' => 'Phone', 'email' => 'Email', 'address' => 'Address', 'notes' => 'Notes', 'status' => 'Status', 'created' => 'Created Date', 'updated' => 'Last Updated'] as $key => $label)
                <div class="category-view-item"><dt>{{ $label }}</dt><dd data-detail="{{ $key }}"></dd></div>
              @endforeach
            </dl>
            {{-- Purchase history of the working branch: the figures and the newest rows come from the row's data (supplier-details.js fills them). --}}
            <div class="supplier-future-context supplier-history" data-history>
              <h3>Purchase History</h3>
              <p class="supplier-history-scope" data-history-scope></p>
              <dl class="supplier-history-summary">
                <div><dt>Total Purchases</dt><dd data-history-total></dd></div>
                <div><dt>Last Purchase Date</dt><dd data-history-last></dd></div>
              </dl>
              <p class="supplier-history-empty" data-history-empty hidden></p>
              <div class="table-responsive" data-history-table hidden>
                <table class="table app-table supplier-history-table">
                  <thead><tr><th>Reference</th><th>Date</th><th class="numeric">Amount</th><th>Status</th></tr></thead>
                  <tbody data-history-rows></tbody>
                </table>
              </div>
              <p class="supplier-history-more" data-history-more hidden></p>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            @if ($canManage)
              <button type="button" class="btn btn-outline-primary" data-supplier-detail-edit><i data-lucide="pencil" aria-hidden="true"></i>Edit Supplier</button>
            @endif
          </div>
        </div>
      </div>
    </div>
  @endpush
@endsection
