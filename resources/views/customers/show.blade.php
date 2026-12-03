@extends('layouts.app')
@section('title', 'Customers')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/customers.css') }}">
@endpush

{{-- $customer. $figures: Completed count and total spent, the newest Completed sale, of the sales this role may see (L12,
     App\Support\CustomerSalesSummary). $sales: those sales, any status, newest first, 10 per page (a deliberate addition,
     plan D20: the frozen table lists them all). A Completed sale's receipt number links to its receipt page (L13).
     $prescriptions (L14): the customer's prescriptions this role may see (PrescriptionPolicy::limitToVisible), newest first,
     10 per page, the reference linking to the prescription; null for the Cashier.
     Notes and Prescription History are not rendered for the Cashier (plan D14: a deliberate difference from the
     frozen screen, because both may hold medical details). --}}
@section('content')
  @php
      $showNotes = auth()->user()->can('viewNotes', \App\Models\Customer::class);
      $telHref = $customer->telHref();
      $mailtoHref = $customer->mailtoHref();
  @endphp
  <section class="customers-page customer-details-page">
    <x-page-header class="customers-page-header" :title="$customer->name" subtitle="Customer record and permitted sales context."
      :crumbs="[['label' => 'Customers'], ['label' => $customer->name]]">
      <x-slot:title-aside><x-status-badge :status="$customer->status" /></x-slot:title-aside>
      <a class="btn btn-secondary" href="{{ route('customers.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Customers</a>
      @can('update', $customer)
        <a class="btn btn-primary" href="{{ route('customers.edit', $customer) }}"><i data-lucide="pencil" aria-hidden="true"></i>Edit Customer</a>
      @endcan
    </x-page-header>

    <div class="customer-summary-grid">
      <article class="app-card customer-stat"><span>Completed Purchases</span><strong>{{ $figures['count'] }}</strong><small>Permitted completed sales</small></article>
      <article class="app-card customer-stat"><span>Total Spent</span><strong>{{ \App\Support\Money::ugx($figures['total']) }}</strong><small>Completed sales only</small></article>
      <article class="app-card customer-stat"><span>Last Purchase</span><strong>{{ $figures['last']?->sale_date->format('d M Y g:i A') ?? '—' }}</strong><small>{{ $figures['last']?->sale_reference ?? 'No completed sales' }}</small></article>
    </div>

    <div class="customer-details-grid">
      <article class="app-card customer-detail-card">
        <div class="customer-section-heading"><div><h2>Customer Information</h2><p>Stored contact information.</p></div></div>
        <dl @class(['customer-detail-list', 'is-odd' => ! $showNotes])>
          <div class="customer-detail-field"><dt>Name</dt><dd>{{ $customer->name }}</dd></div>
          <div class="customer-detail-field"><dt>Phone</dt><dd>@if ($telHref)<a href="{{ $telHref }}">{{ $customer->phone }}</a>@else—@endif</dd></div>
          <div class="customer-detail-field"><dt>Email</dt><dd>@if ($mailtoHref)<a href="{{ $mailtoHref }}">{{ $customer->email }}</a>@else—@endif</dd></div>
          <div class="customer-detail-field"><dt>Address</dt><dd>{{ $customer->address ?: '—' }}</dd></div>
          @if ($showNotes)
            <div class="customer-detail-field"><dt>Notes</dt><dd>{{ $customer->notes ?: '—' }}</dd></div>
          @endif
          <div class="customer-detail-field"><dt>Status</dt><dd><x-status-badge :status="$customer->status" /></dd></div>
        </dl>
      </article>

      <article class="app-card customer-detail-card">
        <div class="customer-section-heading"><div><h2>Record Context</h2><p>Customer master-data lifecycle.</p></div></div>
        <dl class="customer-detail-list">
          <div class="customer-detail-field"><dt>Customer ID</dt><dd>#{{ $customer->id }}</dd></div>
          <div class="customer-detail-field"><dt>Created</dt><dd>{{ $customer->created_at?->format('d M Y') ?? '—' }}</dd></div>
          <div class="customer-detail-field"><dt>Last Updated</dt><dd>{{ $customer->updated_at?->format('d M Y') ?? '—' }}</dd></div>
        </dl>
      </article>
    </div>

    <article class="app-card table-card customer-history-card" id="sales-history">
      <div class="customer-section-heading"><div><h2>Sales History</h2><p>Completed and historical sales available to your role.</p></div><span>{{ $sales->total() }} {{ $sales->total() === 1 ? 'record' : 'records' }}</span></div>
      <div class="table-responsive">
        <table class="table app-table">
          <thead><tr><th>Sale Reference</th><th>Date / Time</th><th class="numeric">Total</th><th>Receipt</th><th class="table-actions">Actions</th></tr></thead>
          <tbody>
            @forelse ($sales as $sale)
              <tr>
                <td><strong>{{ $sale->sale_reference }}</strong></td>
                <td>{{ $sale->sale_date->format('d M Y') }}<span class="customer-address">{{ $sale->sale_date->format('g:i A') }}</span></td>
                <td class="numeric"><strong>{{ \App\Support\Money::ugx($sale->total_amount) }}</strong></td>
                <td>@if ($sale->isCompleted() && $sale->receipt)<a class="btn btn-link customer-table-link" href="{{ route('receipts.show', $sale->receipt) }}">{{ $sale->receipt->receipt_number }}</a>@else—@endif</td>
                {{-- A sale or receipt of another branch (the Administrator's organization-wide view) opens the "switch
                     branch" page. --}}
                <td class="table-actions"><a class="btn btn-outline-primary customer-action" href="{{ route('sales.show', $sale) }}" aria-label="View sale {{ $sale->sale_reference }}"><i data-lucide="eye" aria-hidden="true"></i><span>View Sale</span></a></td>
              </tr>
            @empty
              <tr><td colspan="5"><x-empty-state :card="false" icon="receipt-text" title="No sales have been recorded for this customer yet." text="Completed sales will appear here when available." /></td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      @if ($sales->hasPages())
        <div class="table-footer">
          <span>Showing {{ $sales->firstItem() }}–{{ $sales->lastItem() }} of {{ $sales->total() }} sales</span>
          {{ $sales->fragment('sales-history')->links('vendor.pagination.app') }}
        </div>
      @endif
    </article>

    @if ($prescriptions !== null)
      <article class="app-card customer-detail-card" id="prescription-history">
        <div class="customer-section-heading"><div><h2>Prescription History</h2><p>Read-only prescription context for this customer.</p></div></div>
        @if ($prescriptions->total() > 0)
          <div class="table-responsive">
            <table class="table app-table">
              <thead><tr><th>Prescription Reference</th><th>Date</th><th>Prescriber</th><th>Status</th></tr></thead>
              <tbody>
                @foreach ($prescriptions as $prescription)
                  {{-- Another branch's prescription (the Administrator's organization-wide view) opens the "switch branch" page. --}}
                  <tr>
                    <td><a class="btn btn-link customer-table-link" href="{{ route('prescriptions.show', $prescription) }}"><strong>{{ $prescription->prescription_reference }}</strong></a></td>
                    <td>{{ $prescription->prescription_date->format('d M Y') }}</td>
                    <td>{{ $prescription->prescriber_name ?: '—' }}</td>
                    <td>{{ $prescription->status->value }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
          @if ($prescriptions->hasPages())
            <div class="table-footer">
              <span>Showing {{ $prescriptions->firstItem() }}–{{ $prescriptions->lastItem() }} of {{ $prescriptions->total() }} prescriptions</span>
              {{ $prescriptions->links('vendor.pagination.app') }}
            </div>
          @endif
        @else
          <p class="customer-empty-copy">No prescription records are linked to this customer.</p>
        @endif
      </article>
    @endif
  </section>
@endsection
