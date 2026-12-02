@extends('layouts.app')
@section('title', 'Sales History')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

{{-- The frozen Sales History (sales.js history()), L12 plan D20. $sales: paginator (10 per page, newest first) of the sales
     the user may see in the ACTIVE branch (SalePolicy::limitToVisible: the Cashier's own only), with customer, user and
     the item count. $hasAny: the user may see at least one sale. $payment, $status, $preset, $from, $to: the filters in
     use; $invalidRange: From is after To. Processed By is not rendered for the Cashier (always the Cashier). --}}
@section('content')
  @php
      $showSeller = auth()->user()->can('viewOthersSales', \App\Models\Sale::class);
      $columns = $showSeller ? 9 : 8;
  @endphp
  <section class="sales-page sales-list-page">
    <x-page-header class="sales-header" title="Sales History" subtitle="Review completed and historical pharmacy sales transactions."
      :crumbs="[['label' => 'Sales'], ['label' => 'Sales History']]" />

    <x-filter-bar class="sales-list-filters" :action="route('sales.index')" :statuses="false" placeholder="Search sales..."
      label="Sales history filters" search-label="Search sales" :active="$hasSearch || $hasFilters">
      <div class="filter-control">
        <label class="form-label" for="salesPayment">Payment Method</label>
        <select class="form-select" id="salesPayment" name="payment" data-auto-submit>
          <option value="all">All Payment Methods</option>
          @foreach (\App\Enums\PaymentMethod::cases() as $option)
            <option value="{{ $option->value }}" @selected($payment === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="salesStatus">Status</label>
        <select class="form-select" id="salesStatus" name="status" data-auto-submit>
          <option value="all">All Statuses</option>
          @foreach (\App\Enums\SaleStatus::cases() as $option)
            <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="salesDate">Date</label>
        <select class="form-select" id="salesDate" name="date" data-auto-submit data-date-preset>
          @foreach (['all' => 'All Dates', 'today' => 'Today', '7' => 'Last 7 Days', '30' => 'Last 30 Days', 'custom' => 'Custom Range'] as $value => $text)
            <option value="{{ $value }}" @selected($preset === $value)>{{ $text }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control sales-date-control">
        <label class="form-label" for="salesFrom">From Date</label>
        <input class="form-control @if ($invalidRange) is-invalid @endif" id="salesFrom" name="from" type="date" value="{{ $from }}" data-custom-range>
      </div>
      <div class="filter-control sales-date-control">
        <label class="form-label" for="salesTo">To Date</label>
        <input class="form-control @if ($invalidRange) is-invalid @endif" id="salesTo" name="to" type="date" value="{{ $to }}" data-custom-range>
        @if ($invalidRange)
          <div class="invalid-feedback d-block">From Date must not be later than To Date.</div>
        @endif
      </div>
    </x-filter-bar>

    <x-table-card class="sales-list-table" :paginator="$sales" :label="$sales->total() === 1 ? 'sale' : 'sales'">
      <x-slot:head>
        <tr><th>Sale Reference</th><th>Date / Time</th><th>Customer</th>@if ($showSeller)<th>Processed By</th>@endif<th class="numeric">Items</th><th class="numeric">Total</th><th>Payment Method</th><th>Status</th><th class="table-actions">Actions</th></tr>
      </x-slot:head>

      @forelse ($sales as $sale)
        <tr>
          <td><strong class="sales-reference">{{ $sale->sale_reference }}</strong></td>
          <td>{{ $sale->sale_date->format('d M Y') }}<span class="sales-list-time">{{ $sale->sale_date->format('g:i A') }}</span></td>
          <td>{{ $sale->customerName() }}</td>
          @if ($showSeller)<td>{{ $sale->user?->name ?? 'Unavailable User' }}</td>@endif
          <td class="numeric">{{ $sale->items_count }}</td>
          <td class="numeric"><strong>{{ \App\Support\Money::ugx($sale->total_amount) }}</strong></td>
          <td>{{ $sale->payment_method->value }}</td>
          <td><span class="badge-status {{ $sale->status->badgeClass() }}">{{ $sale->status->value }}</span></td>
          <td class="table-actions"><a class="btn btn-outline-primary sales-action-button" href="{{ route('sales.show', $sale) }}" aria-label="View sale {{ $sale->sale_reference }}"><i data-lucide="eye" aria-hidden="true"></i><span>View</span></a></td>
        </tr>
      @empty
        <tr>
          <td colspan="{{ $columns }}">
            <x-empty-state :card="false" icon="history"
              :title="! $hasAny ? 'No sales have been recorded yet.' : ($hasSearch ? 'No sales match your search.' : 'No sales match the selected filters.')"
              text="Try adjusting the search or filters to view matching records."
              :reset-url="$hasAny && $hasFilters ? route('sales.index') : null" />
          </td>
        </tr>
      @endforelse
    </x-table-card>
  </section>

  @push('scripts')
    <script src="{{ asset('assets/js/stock-movement-filters.js') }}"></script>
  @endpush
@endsection
