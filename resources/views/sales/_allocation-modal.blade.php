{{--
  The frozen Batch Allocation modal (sales.js openAllocationModal()), rendered on the page, one per sale item. It is the
  Cashier's contextual view of a sale's stock effect (FRONTEND_INVENTORY.md section 4.3 item 12; there is no ledger page).
  @include('sales._allocation-modal', ['item' => $item, 'allocation' => ['count' => .., 'sum' => .., 'matches' => ..]])
  View Batch opens that batch's own modal (inventory.stock._batch-modal, rendered once per batch on the page).
--}}
<div class="modal fade" id="allocation-{{ $item->id }}" tabindex="-1" aria-labelledby="allocation-{{ $item->id }}-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content app-modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="allocation-{{ $item->id }}-title">Batch Allocation</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="allocation-modal-intro">
          <strong>{{ $item->medicine?->name ?? 'Unavailable Medicine' }}</strong>
          <span>{{ $item->medicine ? $item->medicine->strength.' · '.$item->medicine->dosage_form : '' }} · Sale Item quantity: {{ $item->quantity }}</span>
        </div>
        @unless ($allocation['matches'])
          <div class="alert alert-warning sale-integrity-alert" role="status"><i data-lucide="triangle-alert" aria-hidden="true"></i><div><strong>Allocation mismatch detected.</strong><span>Sale Item quantity is {{ $item->quantity }}, while committed allocations total {{ $allocation['sum'] }}.</span></div></div>
        @endunless
        <div class="allocation-records">
          @foreach ($item->allocations as $row)
            <article class="allocation-record">
              <div><span>Batch Number</span><strong>{{ $row->batch?->batch_number ?? 'Unavailable Batch' }}</strong></div>
              <div><span>Allocated Quantity</span><strong>{{ $row->quantity }} {{ $item->medicine?->unit ?? 'units' }}</strong></div>
              <div><span>Expiry Date</span><strong>{{ $row->batch?->expiry_date->format('d M Y') ?? 'Unavailable' }}</strong></div>
              @if ($row->batch)
                <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#batch-{{ $row->batch->id }}" aria-label="View batch {{ $row->batch->batch_number }}"><i data-lucide="eye" aria-hidden="true"></i>View Batch</button>
              @endif
            </article>
          @endforeach
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
