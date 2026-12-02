@extends('layouts.app')
@section('title', 'Customers')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/customers.css') }}">
@endpush

{{-- $customers: paginator (notes are never loaded). $hasAny: the organization has at least one customer. $search: the typed search.
     $import / $importState: the CSV import module and what its modal shows (every role may import).
     $sales: per customer id, the figures of the sales this role may see (L12, App\Support\CustomerSalesSummary): Completed
     count and total spent, the newest Completed sale, and whether any sale is visible (the "Sales" row button). --}}
@section('content')
  <section class="customers-page">
    <x-page-header class="customers-page-header" title="Customers" subtitle="Maintain optional customer records for sales and prescription workflows."
      :crumbs="[['label' => 'Customers']]">
      <button type="button" class="btn btn-outline-primary" data-csv-open><i data-lucide="upload" aria-hidden="true"></i>Import CSV</button>
      <a class="btn btn-outline-primary" href="{{ route('imports.template', $import->slug()) }}"><i data-lucide="download" aria-hidden="true"></i>Download Template</a>
      <a class="btn btn-primary" href="{{ route('customers.create') }}"><i data-lucide="user-plus" aria-hidden="true"></i>Add Customer</a>
    </x-page-header>

    <x-filter-bar :action="route('customers.index')" placeholder="Search by name, phone, or email..." label="Customer filters" search-label="Search customers" />

    @if ($customers->isEmpty())
      @if (! $hasAny)
        <x-empty-state icon="users-round" title="No customers yet." text="Add a customer when a sale or prescription needs a stored customer record.">
          <a class="btn btn-primary" href="{{ route('customers.create') }}"><i data-lucide="user-plus" aria-hidden="true"></i>Add Customer</a>
        </x-empty-state>
      @else
        <x-empty-state icon="search-x" :title="$search !== '' ? 'No customers match your search.' : 'No customers match the selected filters.'"
          text="Try another search or reset the current filters." :reset-url="route('customers.index')" />
      @endif
    @else
      <x-table-card class="customers-table" :paginator="$customers" :label="$customers->total() === 1 ? 'customer' : 'customers'">
        <x-slot:head>
          <tr><th>Customer</th><th>Phone</th><th>Email</th><th class="numeric">Purchases</th><th>Last Purchase</th><th>Status</th><th class="table-actions">Actions</th></tr>
        </x-slot:head>

        @foreach ($customers as $customer)
          @php($figures = $sales[$customer->id])
          <tr>
            <td><strong class="customer-name">{{ $customer->name }}</strong><span class="customer-address">{{ $customer->address ?: 'No address recorded' }}</span></td>
            <td>@if ($customer->phone)<a href="{{ $customer->telHref() }}">{{ $customer->phone }}</a>@else—@endif</td>
            <td>@if ($customer->email)<a href="{{ $customer->mailtoHref() }}">{{ $customer->email }}</a>@else—@endif</td>
            <td class="numeric"><strong>{{ $figures['count'] }}</strong><span class="customer-spend">{{ \App\Support\Money::ugx($figures['total']) }}</span></td>
            <td>@if ($figures['last'])<strong>{{ $figures['last']->sale_reference }}</strong><span class="customer-address">{{ $figures['last']->sale_date->format('d M Y g:i A') }}</span>@else No completed sales @endif</td>
            <td><x-status-badge :status="$customer->status" /></td>
            <td class="table-actions">
              <div class="customer-row-actions">
                <a class="btn btn-outline-primary customer-action" href="{{ route('customers.show', $customer) }}" aria-label="View {{ $customer->name }}"><i data-lucide="eye" aria-hidden="true"></i><span>View</span></a>
                @can('update', $customer)
                  <a class="btn btn-outline-primary customer-action" href="{{ route('customers.edit', $customer) }}" aria-label="Edit {{ $customer->name }}"><i data-lucide="pencil" aria-hidden="true"></i><span>Edit</span></a>
                @endcan
                {{-- Only for a customer with a sale this role may see (any status), as frozen; it opens the details page. --}}
                @if ($figures['hasSales'])
                  <a class="btn btn-outline-primary customer-action" href="{{ route('customers.show', $customer) }}#sales-history" aria-label="View sales history for {{ $customer->name }}"><i data-lucide="receipt-text" aria-hidden="true"></i><span>Sales</span></a>
                @endif
                {{-- Activate / Deactivate: Administrator only, from the list only. Each is its own action, safe to repeat. --}}
                @can('changeStatus', $customer)
                  @if ($customer->status === \App\Enums\RecordStatus::Active)
                    <x-confirm-form :action="route('customers.deactivate', $customer)" method="PATCH" title="Deactivate Customer?"
                      message="This customer will not be available for selection in new POS sales. Their existing sales, receipts, and prescriptions remain unchanged."
                      confirm-label="Deactivate" :label="'Deactivate '.$customer->name" class="btn btn-danger customer-action">
                      <i data-lucide="circle-pause" aria-hidden="true"></i><span>Deactivate</span>
                    </x-confirm-form>
                  @else
                    <x-confirm-form :action="route('customers.activate', $customer)" method="PATCH" title="Activate Customer?"
                      message="This customer will be available for selection in new POS sales."
                      confirm-label="Activate" :label="'Activate '.$customer->name" class="btn btn-primary customer-action">
                      <i data-lucide="circle-play" aria-hidden="true"></i><span>Activate</span>
                    </x-confirm-form>
                  @endif
                @endcan
              </div>
            </td>
          </tr>
        @endforeach
      </x-table-card>
    @endif
  </section>

  <x-csv-import-modal :module="$import" :state="$importState" />
@endsection
