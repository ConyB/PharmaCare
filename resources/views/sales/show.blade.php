@extends('layouts.app')
@section('title', 'Sales History')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

{{-- The frozen Sale Details (sales.js saleDetails()), L12 plan D20. $sale with customer, user.role, receipt, items.medicine
     and items.allocations.batch (the sale's own branch only). $branch: the active branch, which is the sale's branch
     (SaleBranchGuard). $stock: CurrentStock for the Batch Details modals. $sameDay: the sale was made today in Africa/Kampala
     (only then may it be cancelled, L12B). The page title is "Sales History", as frozen.
     The integrity warnings (plan D20: kept) are worked out from the saved rows; a sale L12 writes never triggers them.
     The receipt card shows the number and time; the receipt buttons are in the header (L13, plan D22). $sale->prescription:
     id and PRE- number of a dispensing sale (L14). --}}
@section('content')
  @php
      $cents = fn ($amount): int => \App\Support\Money::toCents((string) $amount);
      $subtotal = $cents($sale->subtotal);
      $itemTotal = $sale->items->sum(fn ($item): int => $cents($item->line_total));
      $hasReceipt = $sale->receipt !== null && $sale->isCompleted();
      $allocationOf = function ($item): array {
          $sum = (int) $item->allocations->sum('quantity');
          $missing = $item->allocations->contains(fn ($row): bool => $row->batch === null);

          return ['count' => $item->allocations->count(), 'sum' => $sum, 'matches' => $item->allocations->isNotEmpty() && $sum === $item->quantity && ! $missing];
      };
  @endphp
  <section class="sales-page sale-details-page">
    <header class="sales-header sales-detail-header">
      <div>
        <nav class="breadcrumbs" aria-label="Breadcrumb">
          <span>Sales</span><i data-lucide="chevron-right" aria-hidden="true"></i>
          <a href="{{ route('sales.index') }}">Sales History</a><i data-lucide="chevron-right" aria-hidden="true"></i>
          <span aria-current="page">{{ $sale->sale_reference }}</span>
        </nav>
        <div class="sale-title-line"><h1>Sale Details</h1><span class="badge-status {{ $sale->status->badgeClass() }}">{{ $sale->status->value }}</span></div>
        <p>Review transaction, payment and inventory allocation details.</p>
        <strong class="sale-detail-reference">{{ $sale->sale_reference }}</strong>
      </div>
      <div class="sale-detail-actions">
        <span class="badge-status neutral">Branch: {{ $branch->name }}</span>
        <a class="btn btn-secondary" href="{{ route('sales.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Sales History</a>
        {{-- The frozen receipt buttons (L13, plan D22): View Receipt and Print Receipt (the print page, in a new tab) for a
             Completed sale with its receipt; View Receipt only for a cancelled sale's voided receipt (it is never printed). --}}
        @if ($hasReceipt)
          <a class="btn btn-outline-primary" href="{{ route('receipts.show', $sale->receipt) }}"><i data-lucide="receipt" aria-hidden="true"></i>View Receipt</a>
          <a class="btn btn-primary" href="{{ route('receipts.print', $sale->receipt) }}" target="_blank" rel="noopener"><i data-lucide="printer" aria-hidden="true"></i>Print Receipt</a>
        @elseif ($sale->receipt?->isVoided())
          <a class="btn btn-outline-primary" href="{{ route('receipts.show', $sale->receipt) }}"><i data-lucide="receipt" aria-hidden="true"></i>View Receipt</a>
        @endif
        {{-- Cancel Sale (L12B, a deliberate addition): the Administrator only, on a Completed sale; disabled with the reason
             when the sale is not from today (Africa/Kampala). The server decides everything again on locked rows. --}}
        @if ($sale->isCompleted() && auth()->user()->can('cancel', $sale))
          @if ($sameDay)
            <x-modal-button target="sale-cancel" class="btn btn-outline-danger"><i data-lucide="ban" aria-hidden="true"></i>Cancel Sale</x-modal-button>
          @else
            <button class="btn btn-outline-danger" type="button" disabled aria-describedby="saleCancelUnavailable"><i data-lucide="ban" aria-hidden="true"></i>Cancel Sale</button>
            <p class="form-text w-100 text-end m-0" id="saleCancelUnavailable">Only a sale made today can be cancelled.</p>
          @endif
        @endif
      </div>
    </header>

    <div class="sale-detail-grid">
      <article class="app-card sale-detail-card">
        <div class="sale-card-heading"><span class="sale-detail-icon"><i data-lucide="receipt-text" aria-hidden="true"></i></span><h2>Transaction Information</h2></div>
        <dl class="sale-detail-list">
          {{-- The frozen Prescription row of a dispensing sale (L14, plan D23): the PRE- number only, a link for the roles
               that may open prescriptions. Nothing else of the prescription (notes, dosage) is shown here. --}}
          @if ($sale->prescription)
            <div><dt>Prescription</dt><dd>
              @can('view', $sale->prescription)
                <a href="{{ route('prescriptions.show', $sale->prescription) }}">{{ $sale->prescription->prescription_reference }}</a>
              @else
                {{ $sale->prescription->prescription_reference }}
              @endcan
            </dd></div>
          @endif
          <div><dt>Sale Reference</dt><dd>{{ $sale->sale_reference }}</dd></div>
          <div><dt>Status</dt><dd><span class="badge-status {{ $sale->status->badgeClass() }}">{{ $sale->status->value }}</span></dd></div>
          <div><dt>Date / Time</dt><dd>{{ $sale->sale_date->format('d M Y g:i A') }}</dd></div>
          <div><dt>Customer</dt><dd>{{ $sale->customerName() }}</dd></div>
          <div><dt>Processed By</dt><dd>{{ $sale->user?->name ?? 'Unavailable User' }}<span>{{ $sale->user?->roleCode()->label() }}</span></dd></div>
        </dl>
      </article>
      <article class="app-card sale-detail-card">
        <div class="sale-card-heading"><span class="sale-detail-icon"><i data-lucide="wallet-cards" aria-hidden="true"></i></span><h2>Payment Information</h2></div>
        <dl class="sale-detail-list payment">
          <div><dt>Payment Method</dt><dd>{{ $sale->payment_method->value }}</dd></div>
          <div><dt>Subtotal</dt><dd>{{ \App\Support\Money::ugx($sale->subtotal) }}</dd></div>
          <div><dt>Total</dt><dd><strong>{{ \App\Support\Money::ugx($sale->total_amount) }}</strong></dd></div>
          <div><dt>Amount Paid</dt><dd>{{ \App\Support\Money::ugx($sale->amount_paid) }}</dd></div>
          <div><dt>Change</dt><dd>{{ \App\Support\Money::ugx($sale->change_amount) }}</dd></div>
        </dl>
      </article>
      {{-- L12B: who cancelled, when and why, stored once on the sale. Every role that may open the sale sees it, name and
           role included (the canceller is always an Administrator; Processed By shows name and role too). --}}
      @if (! $sale->isCompleted() && $sale->cancelled_at !== null)
        <article class="app-card sale-detail-card">
          <div class="sale-card-heading"><span class="sale-detail-icon"><i data-lucide="ban" aria-hidden="true"></i></span><h2>Cancellation Information</h2></div>
          <dl class="sale-detail-list">
            <div><dt>Cancelled By</dt><dd>{{ $sale->cancelledBy?->name ?? 'Unavailable User' }}<span>{{ $sale->cancelledBy?->roleCode()->label() }}</span></dd></div>
            <div><dt>Cancelled At</dt><dd>{{ $sale->cancelled_at->format('d M Y g:i A') }}</dd></div>
            <div><dt>Reason</dt><dd>{{ $sale->cancellation_reason?->value }}</dd></div>
            <div><dt>Note</dt><dd class="sale-cancellation-note">{{ $sale->cancellation_note ?? '—' }}</dd></div>
          </dl>
        </article>
      @endif
    </div>

    @if ($itemTotal !== $subtotal)
      <div class="alert alert-warning sale-integrity-alert" role="status"><i data-lucide="triangle-alert" aria-hidden="true"></i><div><strong>Sale total mismatch detected.</strong><span>Sale Item totals equal {{ \App\Support\Money::ugx(\App\Support\Money::fromCents($itemTotal)) }}, but the committed subtotal is {{ \App\Support\Money::ugx($sale->subtotal) }}.</span></div></div>
    @endif

    <article class="app-card table-card sale-items-card">
      <div class="sale-section-heading">
        <div><h2>Sale Items</h2><p>Historical medicine prices and committed physical batch allocations.</p></div>
        <span>{{ $sale->items->count() }} {{ $sale->items->count() === 1 ? 'item' : 'items' }}</span>
      </div>
      <div class="table-responsive">
        <table class="table app-table sale-items-table">
          <thead><tr><th>Medicine</th><th class="numeric">Quantity</th><th class="numeric">Unit Price</th><th class="numeric">Line Total</th><th>Batch Allocation</th></tr></thead>
          <tbody>
            @forelse ($sale->items as $item)
              @php($allocation = $allocationOf($item))
              <tr>
                <td><strong>{{ $item->medicine?->name ?? 'Unavailable Medicine' }}</strong><span class="medicine-secondary">{{ $item->medicine ? $item->medicine->strength.' · '.$item->medicine->dosage_form : '' }}</span></td>
                <td class="numeric">{{ $item->quantity }}</td>
                <td class="numeric">{{ \App\Support\Money::ugx($item->unit_price) }}</td>
                <td class="numeric"><strong>{{ \App\Support\Money::ugx($item->line_total) }}</strong>@if ($cents($item->line_total) !== $item->quantity * $cents($item->unit_price))<span class="allocation-warning">Line total mismatch.</span>@endif</td>
                <td>
                  @if ($allocation['count'] === 0)
                    <div class="allocation-unavailable"><i data-lucide="circle-alert" aria-hidden="true"></i><span>Batch allocation unavailable for this historical record.</span></div>
                  @else
                    <div class="sale-allocation-summary">
                      <strong>{{ $allocation['count'] }} {{ $allocation['count'] === 1 ? 'Batch' : 'Batches' }}</strong>
                      <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#allocation-{{ $item->id }}" aria-label="View batch allocation for {{ $item->medicine?->name ?? 'sale item' }}"><i data-lucide="boxes" aria-hidden="true"></i>View Allocation</button>
                      @unless ($allocation['matches'])<span class="allocation-warning">Allocation mismatch detected.</span>@endunless
                    </div>
                  @endif
                </td>
              </tr>
            @empty
              <tr><td colspan="5"><x-empty-state :card="false" icon="package-open" title="No Sale Items found." text="This transaction has no committed Sale Item records." /></td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      <div class="sale-items-totals">
        <span>Subtotal <strong>{{ \App\Support\Money::ugx($sale->subtotal) }}</strong></span>
        <span>Total <strong>{{ \App\Support\Money::ugx($sale->total_amount) }}</strong></span>
      </div>
    </article>

    @if ($hasReceipt)
      <article class="app-card sale-receipt-card">
        <div><span class="sale-detail-icon"><i data-lucide="receipt" aria-hidden="true"></i></span><div><h2>Receipt Information</h2><p>Receipt {{ $sale->receipt->receipt_number }} &middot; issued {{ $sale->receipt->issued_at->format('d M Y g:i A') }}</p></div></div>
        <strong>{{ \App\Support\Money::ugx($sale->total_amount) }}</strong>
      </article>
    @elseif ($sale->isCompleted())
      <div class="alert alert-warning sale-integrity-alert" role="status"><i data-lucide="triangle-alert" aria-hidden="true"></i><div><strong>Receipt record unavailable.</strong><span>This completed sale has no linked receipt. No receipt was generated from this page.</span></div></div>
    @elseif ($sale->receipt?->isVoided())
      {{-- L12B, a deliberate difference from the frozen text: the receipt row exists, voided, never deleted. --}}
      <article class="app-card sale-receipt-card">
        <div><span class="sale-detail-icon muted"><i data-lucide="receipt" aria-hidden="true"></i></span><div><h2>Receipt Information</h2><p>Receipt {{ $sale->receipt->receipt_number }} was voided on {{ $sale->receipt->voided_at->format('d M Y g:i A') }}.</p></div></div>
      </article>
    @elseif ($sale->receipt !== null)
      {{-- An integrity warning like the frozen ones: a cancellation always voids the receipt, so only broken data shows it. --}}
      <div class="alert alert-warning sale-integrity-alert" role="status"><i data-lucide="triangle-alert" aria-hidden="true"></i><div><strong>Receipt record not voided.</strong><span>This cancelled sale's receipt {{ $sale->receipt->receipt_number }} is not marked void.</span></div></div>
    @else
      <article class="app-card sale-receipt-card">
        <div><span class="sale-detail-icon muted"><i data-lucide="receipt" aria-hidden="true"></i></span><div><h2>Receipt Information</h2><p>No receipt is available for this cancelled sale.</p></div></div>
      </article>
    @endif
  </section>

  @if ($sale->isCompleted() && $sameDay && auth()->user()->can('cancel', $sale))
    @include('sales._cancel-modal', ['sale' => $sale])
  @endif

  @push('modals')
    @foreach ($sale->items as $item)
      @if ($item->allocations->isNotEmpty())
        @include('sales._allocation-modal', ['item' => $item, 'allocation' => $allocationOf($item)])
      @endif
    @endforeach
    {{-- One Batch Details modal per batch of the sale (View Batch). The Cashier gets no receiving or cost fields. --}}
    @foreach ($sale->items as $item)
      @foreach ($item->allocations->filter(fn ($row) => $row->batch !== null && $item->medicine !== null) as $row)
        @include('inventory.stock._batch-modal', ['batch' => $row->batch, 'medicine' => $item->medicine, 'branch' => $branch, 'stock' => $stock])
      @endforeach
    @endforeach
  @endpush
@endsection
