@extends('layouts.app')
@section('title', 'Suppliers')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/suppliers.css') }}">
@endpush
@push('scripts')
  <script src="{{ asset('assets/js/supplier-details.js') }}"></script>
@endpush

{{-- $suppliers: paginator. $total / $active / $inactive: whole-organization counts. $canManage: the Administrator. --}}
@section('content')
  <section class="suppliers-page">
    <x-page-header title="Suppliers" subtitle="Manage pharmacy suppliers and procurement contacts."
      :crumbs="[['label' => 'Procurement'], ['label' => 'Suppliers']]">
    </x-page-header>

    <div class="summary-grid" aria-label="Supplier summary">
      <x-stat-card label="Total Suppliers" :value="$total" note="Procurement master data" icon="truck" />
      <x-stat-card label="Active Suppliers" :value="$active" note="Available for future procurement" icon="circle-check" />
      <x-stat-card label="Inactive Suppliers" :value="$inactive" note="Retained for historical records" icon="circle-pause" />
    </div>

    <x-filter-bar :action="route('suppliers.index')" placeholder="Search suppliers..." label="Supplier filters" search-label="Search" />

    @if ($suppliers->isEmpty())
      @if ($total === 0)
        <x-empty-state icon="truck" title="No suppliers have been added yet." text="Add your pharmacy suppliers to prepare for procurement." />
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
              </span>
            </td>
          </tr>
        @endforeach
      </x-table-card>
    @endif
  </section>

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
            {{-- Purchases arrive in L9; until then only the prototype's notice is shown. --}}
            <div class="supplier-future-context">
              <h3>Purchase History</h3>
              <p>Purchase records will appear here as procurement transactions are recorded.</p>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
          </div>
        </div>
      </div>
    </div>
  @endpush
@endsection
