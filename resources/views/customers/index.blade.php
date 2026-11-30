@extends('layouts.app')
@section('title', 'Customers')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/customers.css') }}">
@endpush

{{-- $customers: paginator (notes are never loaded). $hasAny: the organization has at least one customer. $search: the typed search.
     Sales and prescriptions do not exist until L12-L14, so the Purchases and Last Purchase columns show a dash (never 0
     or "No completed sales"), and the "Sales" row button does not exist yet. L12 fills them (see ROADMAP.md). --}}
@section('content')
  <section class="customers-page">
    <x-page-header title="Customers" subtitle="Maintain optional customer records for sales and prescription workflows."
      :crumbs="[['label' => 'Customers']]" />

    <x-filter-bar :action="route('customers.index')" placeholder="Search by name, phone, or email..." label="Customer filters" search-label="Search customers" />

    @if ($customers->isEmpty())
      @if (! $hasAny)
        <x-empty-state icon="users-round" title="No customers yet." text="Add a customer when a sale or prescription needs a stored customer record." />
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
          <tr>
            <td><strong class="customer-name">{{ $customer->name }}</strong><span class="customer-address">{{ $customer->address ?: 'No address recorded' }}</span></td>
            <td>@if ($customer->phone)<a href="{{ $customer->telHref() }}">{{ $customer->phone }}</a>@else—@endif</td>
            <td>@if ($customer->email)<a href="{{ $customer->mailtoHref() }}">{{ $customer->email }}</a>@else—@endif</td>
            <td class="numeric">—</td>
            <td>—</td>
            <td><x-status-badge :status="$customer->status" /></td>
            <td class="table-actions">
              <div class="customer-row-actions">
                <a class="btn btn-outline-primary customer-action" href="{{ route('customers.show', $customer) }}" aria-label="View {{ $customer->name }}"><i data-lucide="eye" aria-hidden="true"></i><span>View</span></a>
              </div>
            </td>
          </tr>
        @endforeach
      </x-table-card>
    @endif
  </section>
@endsection
