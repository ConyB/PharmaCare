@extends('layouts.app')
@section('title', 'Purchases')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

{{-- $purchases: paginator (8 per page, newest purchase date first) of the ACTIVE branch $branch. $suppliers: the filter list.
     $status, $supplierId, $from, $to: the filters in use. $filtered: any filter or search is on.
     A Draft row has the Receive Stock link (Administrator and Pharmacist). --}}
@section('content')
  <section class="purchases-page">
    <x-page-header class="purchases-header" title="Purchases" :subtitle="'Manage medicine procurement for '.$branch->name.'.'"
      :crumbs="[['label' => 'Procurement'], ['label' => 'Purchases']]">
      @can('create', \App\Models\Purchase::class)
        <a class="btn btn-primary" href="{{ route('purchases.create') }}"><i data-lucide="plus" aria-hidden="true"></i>New Purchase</a>
      @endcan
    </x-page-header>

    <x-filter-bar :action="route('purchases.index')" placeholder="Search purchases..." label="Purchase filters" :statuses="false" :active="$filtered">
      <div class="filter-control">
        <label class="form-label" for="pStatus">Status</label>
        <select class="form-select" id="pStatus" name="status" data-auto-submit>
          <option value="all">All Statuses</option>
          @foreach (\App\Enums\PurchaseStatus::cases() as $option)
            <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="pSupplier">Supplier</label>
        <select class="form-select" id="pSupplier" name="supplier" data-auto-submit>
          <option value="all">All Suppliers</option>
          @foreach ($suppliers as $supplier)
            <option value="{{ $supplier->id }}" @selected($supplierId === $supplier->id)>{{ $supplier->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control purchase-date-control">
        <label class="form-label" for="pFrom">From</label>
        <input class="form-control" type="date" id="pFrom" name="from" value="{{ $from }}" data-auto-submit>
      </div>
      <div class="filter-control purchase-date-control">
        <label class="form-label" for="pTo">To</label>
        <input class="form-control" type="date" id="pTo" name="to" value="{{ $to }}" data-auto-submit>
      </div>
    </x-filter-bar>

    @if ($purchases->isEmpty())
      <x-empty-state icon="clipboard-list" title="No purchases found." text="No purchases match this branch and filter context."
        :reset-url="$filtered ? route('purchases.index') : null" />
    @else
      <x-table-card class="purchases-table" :paginator="$purchases" :label="$purchases->total() === 1 ? 'purchase' : 'purchases'" pager="vendor.pagination.previous-next">
        <x-slot:head>
          <tr><th>Purchase Reference</th><th>Supplier</th><th>Purchase Date</th><th class="numeric">Items</th><th class="numeric">Total</th><th>Status</th><th>Actions</th></tr>
        </x-slot:head>

        @foreach ($purchases as $purchase)
          <tr>
            <td><strong>{{ $purchase->purchase_reference }}</strong></td>
            <td>{{ $purchase->supplier?->name ?? 'Unavailable' }}</td>
            <td>{{ $purchase->purchase_date->format('d M Y') }}</td>
            <td class="numeric">{{ $purchase->items_count }}</td>
            <td class="numeric">{{ \App\Support\Money::ugx($purchase->total_amount) }}</td>
            <td><span class="badge-status {{ $purchase->status->badgeClass() }}">{{ $purchase->status->value }}</span></td>
            <td>
              <div class="purchase-actions">
                <a class="btn btn-outline-primary" href="{{ route('purchases.show', $purchase) }}" aria-label="View {{ $purchase->purchase_reference }}"><i data-lucide="eye" aria-hidden="true"></i></a>
                @if ($purchase->isDraft())
                  @can('receive', $purchase)
                    <a class="btn btn-primary" href="{{ route('purchases.receive', $purchase) }}" aria-label="Receive {{ $purchase->purchase_reference }}"><i data-lucide="package-check" aria-hidden="true"></i></a>
                  @endcan
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      </x-table-card>
    @endif
  </section>
@endsection
