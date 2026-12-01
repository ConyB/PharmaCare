{{--
  The frozen Movement Details modal (stock-movements.js openDetails), rendered on the page, one per movement row.
  @include('inventory.stock-movements._movement-modal', ['movement' => $movement, 'branch' => $branch])
  View Batch opens that batch's own modal (inventory.stock._batch-modal, rendered once per batch on the page): Bootstrap 5.3
  closes this modal first. View Medicine opens Medicine Details.
--}}
@php
    $reference = $movement->reference_number ?: 'Movement #'.$movement->id;
@endphp
<div class="modal fade" id="movement-{{ $movement->id }}" tabindex="-1" aria-labelledby="movement-{{ $movement->id }}-title" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content app-modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5" id="movement-{{ $movement->id }}-title">Movement Details</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="small text-secondary mb-3">{{ $reference }} · Read-only inventory audit entry</p>
        <dl class="category-view-list movement-detail-list">
          <div class="category-view-item"><dt>Medicine</dt><dd>{{ $movement->medicine?->name ?? 'Unavailable medicine' }} @if ($movement->medicine)<span class="text-secondary">{{ $movement->medicine->strength }} · {{ $movement->medicine->dosage_form }}</span>@endif</dd></div>
          <div class="category-view-item"><dt>Batch Number</dt><dd>{{ $movement->batch?->batch_number ?? 'Unavailable batch' }}</dd></div>
          <div class="category-view-item"><dt>Branch</dt><dd>{{ $branch->name }}</dd></div>
          <div class="category-view-item"><dt>Movement Type</dt><dd><span class="badge-status {{ $movement->movement_type->badgeClass() }}">{{ $movement->movement_type->label() }}</span></dd></div>
          <div class="category-view-item"><dt>Direction</dt><dd><span class="badge-status {{ $movement->direction->badgeClass() }}"><i data-lucide="{{ $movement->direction->icon() }}" aria-hidden="true"></i>{{ $movement->direction->value }}</span></dd></div>
          <div class="category-view-item"><dt>Quantity</dt><dd>{{ $movement->quantity }} {{ $movement->medicine?->unit ?? 'units' }}</dd></div>
          <div class="category-view-item"><dt>Date / Time</dt><dd>{{ $movement->occurred_at->format('d M Y') }}<span class="movement-time">{{ $movement->occurred_at->format('g:i a') }}</span></dd></div>
          <div class="category-view-item"><dt>Reference</dt><dd>{{ $movement->reference_number ?: '—' }}</dd></div>
          {{-- The frozen modal shows Reference Type to the Administrator only. A display difference, not a permission: the
               ledger table shows it under the reference for every role, as frozen (plan D18). --}}
          @can('is-admin')
            <div class="category-view-item"><dt>Reference Type</dt><dd>{{ $movement->reference_type ?: '—' }}</dd></div>
          @endcan
          <div class="category-view-item"><dt>Performed By</dt><dd>{{ $movement->user?->name ?? 'Unattributed' }} @if ($movement->user)<span class="text-secondary">{{ $movement->user->roleCode()->label() }}</span>@endif</dd></div>
          <div class="category-view-item"><dt>Notes / Reason</dt><dd>{{ $movement->notes ?: '—' }}</dd></div>
        </dl>
      </div>
      <div class="modal-footer">
        @if ($movement->batch)
          <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#batch-{{ $movement->batch->id }}"><i data-lucide="boxes" aria-hidden="true"></i>View Batch</button>
        @endif
        @if ($movement->medicine)
          <a class="btn btn-outline-primary" href="{{ route('medicines.show', $movement->medicine) }}"><i data-lucide="pill" aria-hidden="true"></i>View Medicine</a>
        @endif
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
