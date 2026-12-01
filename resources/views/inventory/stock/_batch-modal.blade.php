{{--
  The frozen Batch Details modal (batch-details.js), rendered on the page: one per batch row (Stock Details) or per movement
  (Stock Movements). There is no fetch and no shared #appModal in the Blade shell.
  @include('inventory.stock._batch-modal', ['batch' => $batch, 'medicine' => $medicine, 'branch' => $branch, 'stock' => $stock])
  $batch: a batch of the ACTIVE branch with supplier and purchaseItem.purchase loaded. $medicine: its medicine (for the name
  and, through its status, the Saleability). $stock: App\Support\CurrentStock (this request's today and warning days).
  The receiving and cost fields are left out of the HTML for a user without MedicineBatchPolicy::viewReceivingDetails (the
  Cashier), exactly as the frozen code hides them.
--}}
@php
    $expiryStatus = $stock->expiryStatusOf($batch);
    $available = $stock->isAvailable($batch);
    $saleable = $stock->isSaleable($batch, $medicine);
@endphp
<div class="modal fade" id="batch-{{ $batch->id }}" tabindex="-1" aria-labelledby="batch-{{ $batch->id }}-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content app-modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="batch-{{ $batch->id }}-title">Batch Details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="small text-secondary mb-3">{{ $medicine->name }} · {{ $batch->batch_number }}</p>
        <dl class="category-view-list">
          <div class="category-view-item"><dt>Medicine</dt><dd>{{ $medicine->name }}</dd></div>
          <div class="category-view-item"><dt>Batch Number</dt><dd>{{ $batch->batch_number }}</dd></div>
          <div class="category-view-item"><dt>Branch</dt><dd>{{ $branch->name }}</dd></div>
          @can('viewReceivingDetails', \App\Models\MedicineBatch::class)
            <div class="category-view-item"><dt>Quantity Received</dt><dd>{{ $batch->quantity_received }}</dd></div>
            <div class="category-view-item"><dt>Received Date</dt><dd>{{ $batch->received_date->format('d M Y') }}</dd></div>
            <div class="category-view-item"><dt>Manufacture Date</dt><dd>{{ $batch->manufacture_date?->format('d M Y') ?? '—' }}</dd></div>
          @endcan
          <div class="category-view-item"><dt>Quantity Remaining</dt><dd>{{ $batch->quantity_remaining }}</dd></div>
          <div class="category-view-item"><dt>Expiry Date</dt><dd>{{ $batch->expiry_date->format('d M Y') }}</dd></div>
          <div class="category-view-item"><dt>Expiry Status</dt><dd><span class="badge-status {{ $expiryStatus->badgeClass() }}">{{ $expiryStatus->value }}</span></dd></div>
          <div class="category-view-item"><dt>Availability</dt><dd><span class="badge-status {{ $available ? 'success' : 'neutral' }}">{{ $available ? 'Available' : 'Depleted' }}</span></dd></div>
          <div class="category-view-item"><dt>Saleability</dt><dd><span class="badge-status {{ $saleable ? 'success' : 'danger' }}">{{ $saleable ? 'Saleable' : 'Not Saleable' }}</span></dd></div>
          @can('viewReceivingDetails', \App\Models\MedicineBatch::class)
            {{-- An Opening Stock batch (L11B) has no supplier and no purchase. --}}
            <div class="category-view-item"><dt>Supplier</dt><dd>{{ $batch->supplier?->name ?? '—' }}</dd></div>
            <div class="category-view-item"><dt>Purchase Reference</dt><dd>{{ $batch->purchaseItem?->purchase?->purchase_reference ?? '—' }}</dd></div>
            <div class="category-view-item"><dt>Purchase Cost</dt><dd>{{ \App\Support\Money::ugx($batch->purchase_cost) }}</dd></div>
          @endcan
        </dl>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
