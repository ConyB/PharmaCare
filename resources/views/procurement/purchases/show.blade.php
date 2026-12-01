@extends('layouts.app')
@section('title', 'Purchase Details')

@push('styles')
  {{-- medicines.css holds .medicine-secondary, which the frozen purchase screens reuse. --}}
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

{{-- $purchase with its branch, supplier, creator, receiver and items (with medicines and their batches of the purchase's branch).
     Receive Stock (a Draft only) opens the receive page. Each item's View Batches opens its own modal (the frozen "<Medicine>
     Batches" breakdown), rendered here: there is no fetch and no shared #appModal in the Blade shell. --}}
@section('content')
  <section class="purchases-page">
    <x-page-header class="purchases-header" :title="$purchase->purchase_reference" subtitle="Purchase details and batch receiving traceability."
      :crumbs="[['label' => 'Procurement'], ['label' => 'Purchases', 'url' => route('purchases.index')], ['label' => $purchase->purchase_reference]]">
      <span class="badge-status neutral">Branch: {{ $purchase->branch->name }}</span>
      <a class="btn btn-secondary" href="{{ route('purchases.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Purchases</a>
      @if ($purchase->isDraft())
        @can('update', $purchase)
          <a class="btn btn-outline-primary" href="{{ route('purchases.edit', $purchase) }}"><i data-lucide="pencil" aria-hidden="true"></i>Edit Draft</a>
        @endcan
        @can('cancel', $purchase)
          <x-confirm-form :action="route('purchases.cancel', $purchase)" method="PATCH" title="Cancel this Draft purchase?"
            message="It will be marked Cancelled and can no longer be edited or received. No stock is affected and the record is kept."
            confirm-label="Cancel Draft" :label="'Cancel Draft purchase '.$purchase->purchase_reference" class="btn btn-outline-danger">
            <i data-lucide="circle-x" aria-hidden="true"></i>Cancel Draft
          </x-confirm-form>
        @endcan
        @can('receive', $purchase)
          <a class="btn btn-primary" href="{{ route('purchases.receive', $purchase) }}"><i data-lucide="package-check" aria-hidden="true"></i>Receive Stock</a>
        @endcan
      @endif
    </x-page-header>

    <div class="purchase-detail-layout">
      <div>
        <article class="app-card purchase-form-card">
          <h2>Purchase Summary</h2>
          <dl class="category-view-list">
            <div class="category-view-item"><dt>Branch</dt><dd>{{ $purchase->branch->name }}</dd></div>
            <div class="category-view-item"><dt>Status</dt><dd><span class="badge-status {{ $purchase->status->badgeClass() }}">{{ $purchase->status->value }}</span></dd></div>
            <div class="category-view-item"><dt>Purchase Date</dt><dd>{{ $purchase->purchase_date->format('d M Y') }}</dd></div>
            <div class="category-view-item"><dt>Invoice Number</dt><dd>{{ $purchase->supplier_invoice_number ?: '—' }}</dd></div>
            <div class="category-view-item"><dt>Created By</dt><dd>{{ $purchase->creator?->name ?? '—' }}</dd></div>
            <div class="category-view-item"><dt>Received By</dt><dd>{{ $purchase->receiver?->name ?? 'Not yet received' }}</dd></div>
            {{-- Notes are escaped; the line breaks the user typed are kept. --}}
            <div class="category-view-item"><dt>Notes</dt><dd>@if ($purchase->notes){!! nl2br(e($purchase->notes)) !!}@else—@endif</dd></div>
          </dl>
          @if ($purchase->status === \App\Enums\PurchaseStatus::Cancelled)
            <p class="purchase-cancelled-note mb-0 mt-3 text-secondary">This purchase was cancelled. No stock was received.</p>
          @endif
        </article>

        <article class="app-card table-card purchases-table purchase-items-detail">
          <div class="p-3 pb-0"><h2 class="h6">Purchase Items</h2></div>
          <div class="table-responsive">
            <table class="table app-table">
              <thead><tr><th>Medicine</th><th class="numeric">Ordered</th><th class="numeric">Received</th><th class="numeric">Unit Cost</th><th class="numeric">Line Total</th><th>Batches</th><th>Actions</th></tr></thead>
              <tbody>
                @foreach ($purchase->items as $item)
                  <tr>
                    <td><strong>{{ $item->medicine?->name ?? 'Unavailable' }}</strong><span class="medicine-secondary">{{ $item->medicine ? $item->medicine->strength.' · '.$item->medicine->dosage_form : '' }}</span></td>
                    <td class="numeric">{{ $item->quantity_ordered }}</td>
                    <td class="numeric">{{ $item->quantity_received }}</td>
                    <td class="numeric">{{ \App\Support\Money::ugx($item->unit_cost) }}</td>
                    <td class="numeric">{{ \App\Support\Money::ugx($item->line_total) }}</td>
                    <td>{{ $item->batches->count() }} {{ $item->batches->count() === 1 ? 'Batch' : 'Batches' }}</td>
                    <td><button type="button" class="btn btn-outline-primary btn-icon" data-bs-toggle="modal" data-bs-target="#item-batches-{{ $item->id }}" title="View Batches" aria-label="View Batches"><i data-lucide="boxes" aria-hidden="true"></i></button></td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        </article>
      </div>

      <aside>
        <article class="app-card purchase-form-card">
          <h2>Supplier Information</h2>
          <p><strong>{{ $purchase->supplier?->name ?? 'Unavailable' }}</strong><br><span class="text-secondary">{{ $purchase->supplier?->contact_person ?: '—' }} · {{ $purchase->supplier?->phone ?: '—' }}</span></p>
          <hr>
          <div class="purchase-total-summary">
            <span>Subtotal <strong>{{ \App\Support\Money::ugx($purchase->subtotal) }}</strong></span>
            <span>Total <strong>{{ \App\Support\Money::ugx($purchase->total_amount) }}</strong></span>
          </div>
        </article>
      </aside>
    </div>
  </section>

  @push('modals')
    @foreach ($purchase->items as $item)
      <div class="modal fade" id="item-batches-{{ $item->id }}" tabindex="-1" aria-labelledby="item-batches-{{ $item->id }}-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
          <div class="modal-content app-modal-content">
            <div class="modal-header">
              <h2 class="modal-title h5" id="item-batches-{{ $item->id }}-title">{{ $item->medicine?->name ?? 'Medicine' }} Batches</h2>
              <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
              @if ($item->batches->isEmpty())
                <p class="mb-0 text-secondary">No batches have been received for this item.</p>
              @else
                <div class="batch-breakdown">
                  @foreach ($item->batches as $batch)
                    <div><strong>{{ $batch->batch_number }}</strong><span>{{ $batch->quantity_received }} units · {{ $purchase->branch->name }} · Expiry: {{ $batch->expiry_date->format('d M Y') }}</span></div>
                  @endforeach
                </div>
              @endif
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
          </div>
        </div>
      </div>
    @endforeach
  @endpush
@endsection
