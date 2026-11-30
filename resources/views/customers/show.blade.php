@extends('layouts.app')
@section('title', 'Customers')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/customers.css') }}">
@endpush

{{-- $customer. Sales and prescriptions do not exist until L12-L14, so every figure from them is a dash and both history
     sections show the prototype's empty text. L12/L13/L14 fill them (see ROADMAP.md).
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
      <article class="app-card customer-stat"><span>Completed Purchases</span><strong>—</strong><small>Permitted completed sales</small></article>
      <article class="app-card customer-stat"><span>Total Spent</span><strong>—</strong><small>Completed sales only</small></article>
      <article class="app-card customer-stat"><span>Last Purchase</span><strong>—</strong><small>Available once sales are recorded</small></article>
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

    <article class="app-card table-card customer-history-card">
      <div class="customer-section-heading"><div><h2>Sales History</h2><p>Completed and historical sales available to your role.</p></div><span>—</span></div>
      <div class="table-responsive">
        <table class="table app-table">
          <thead><tr><th>Sale Reference</th><th>Date / Time</th><th class="numeric">Total</th><th>Receipt</th><th class="table-actions">Actions</th></tr></thead>
          <tbody>
            <tr><td colspan="5"><x-empty-state :card="false" icon="receipt-text" title="No sales have been recorded for this customer yet." text="Completed sales will appear here when available." /></td></tr>
          </tbody>
        </table>
      </div>
    </article>

    @can('viewPrescriptionHistory', \App\Models\Customer::class)
      <article class="app-card customer-detail-card">
        <div class="customer-section-heading"><div><h2>Prescription History</h2><p>Read-only prescription context for this customer.</p></div></div>
        <p class="customer-empty-copy">No prescription records are linked to this customer.</p>
      </article>
    @endcan
  </section>
@endsection
