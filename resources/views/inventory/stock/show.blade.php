@extends('layouts.app')
{{-- The frozen app titles Stock Details "Current Stock" too. --}}
@section('title', 'Current Stock')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
@endpush

@if ($canAdjust)
  @push('scripts')
    <script src="{{ asset('assets/js/stock-adjustment.js') }}"></script>
  @endpush
@endif

{{-- $medicine: the medicine with its active-branch figures (CurrentStock::forMedicine) and category. $batches: paginator of its
     batches in the active branch (frozen order: expiry, then id), with supplier and purchase loaded. $branch, $stock.
     The Cashier gets no Quantity Received, Received Date or Purchase Cost column (MedicineBatchPolicy::viewReceivingDetails):
     the values are not in the HTML.
     $canAdjust (MedicineBatchPolicy::adjust, the Administrator only, L11B): the Adjust / Write Off and Record Opening Stock
     buttons and modals, deliberate additions to the frozen page, with $adjustable (every batch of the medicine in the branch) and the one-time $token. Nobody
     else gets the buttons, the modals or the warning. --}}
@section('content')
  @php
      $receiving = auth()->user()->can('viewReceivingDetails', \App\Models\MedicineBatch::class);
      $expiredUnits = $medicine->physical_stock - $medicine->saleable_stock;
  @endphp
  <section class="stock-page">
    <x-page-header :title="$medicine->name.' — Stock Details'" :subtitle="'Batch visibility for '.$branch->name.'.'"
      :crumbs="[['label' => 'Inventory'], ['label' => 'Current Stock', 'url' => route('stock.index')], ['label' => $medicine->name]]">
      <a class="btn btn-secondary" href="{{ route('stock.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Current Stock</a>
      @if ($canAdjust)
        <x-modal-button target="stock-adjust" class="btn btn-outline-primary" :disabled="$adjustable->isEmpty()" :title="$adjustable->isEmpty() ? 'There is no batch of this medicine in this branch to adjust.' : null"><i data-lucide="sliders-horizontal" aria-hidden="true"></i>Adjust / Write Off</x-modal-button>
        @php($inactive = $medicine->status === \App\Enums\RecordStatus::Inactive)
        <x-modal-button target="stock-opening" class="btn btn-primary" :disabled="$inactive" :title="$inactive ? 'An inactive medicine cannot receive opening stock.' : null"><i data-lucide="package-plus" aria-hidden="true"></i>Record Opening Stock</x-modal-button>
      @endif
    </x-page-header>

    @if ($canAdjust && $medicine->status === \App\Enums\RecordStatus::Inactive)
      <div class="alert alert-warning" role="alert" data-inactive-warning>
        This medicine is inactive. Opening Stock and Adjustment In are not possible until an Administrator reactivates it; Adjustment Out and write-offs are still possible.
      </div>
    @endif

    <div class="stock-details">
      <div>
        <article class="app-card table-card stock-table">
          <div class="p-3 pb-0"><h2 class="h6">Batch Visibility</h2></div>
          <div class="table-responsive">
            <table class="table app-table">
              <thead>
                <tr>
                  <th>Batch Number</th>
                  @if ($receiving)<th class="numeric">Quantity Received</th><th>Received Date</th>@endif
                  <th class="numeric">Quantity Remaining</th><th>Expiry Date</th><th>Expiry Status</th><th>Availability</th>
                  @if ($receiving)<th class="numeric">Purchase Cost</th>@endif
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($batches as $batch)
                  @php($expiryStatus = $stock->expiryStatusOf($batch))
                  <tr>
                    <td>{{ $batch->batch_number }}</td>
                    @if ($receiving)<td class="numeric">{{ $batch->quantity_received }}</td><td>{{ $batch->received_date->format('d M Y') }}</td>@endif
                    <td class="numeric">{{ $batch->quantity_remaining }}</td>
                    <td>{{ $batch->expiry_date->format('d M Y') }}</td>
                    <td><span class="badge-status {{ $expiryStatus->badgeClass() }}">{{ $expiryStatus->value }}</span></td>
                    <td>@if ($stock->isAvailable($batch))<span class="badge-status success">Available</span>@else<span class="badge-status neutral">Depleted</span>@endif</td>
                    @if ($receiving)<td class="numeric">{{ \App\Support\Money::ugx($batch->purchase_cost) }}</td>@endif
                    <td><button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#batch-{{ $batch->id }}" title="View batch {{ $batch->batch_number }}" aria-label="View batch {{ $batch->batch_number }}"><i data-lucide="eye" aria-hidden="true"></i></button></td>
                  </tr>
                @empty
                  <tr><td colspan="{{ $receiving ? 9 : 6 }}" class="text-center py-4 text-secondary">No stock batches have been recorded for this medicine at this branch.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
          @if ($batches->hasPages())
            <div class="table-footer">
              <span>Showing {{ $batches->firstItem() }}–{{ $batches->lastItem() }} of {{ $batches->total() }} batches</span>
              {{ $batches->links('vendor.pagination.app') }}
            </div>
          @endif
        </article>
      </div>

      <aside>
        <article class="app-card">
          <h2 class="h6">Stock Summary</h2>
          <div class="stock-metrics">
            <div class="stock-metric"><span>Branch</span><strong>{{ $branch->name }}</strong></div>
            <div class="stock-metric"><span>Category</span><strong>{{ $medicine->category?->name ?? '—' }}</strong></div>
            <div class="stock-metric"><span>Saleable Stock</span><strong>{{ $medicine->saleable_stock }}</strong></div>
            <div class="stock-metric"><span>Physical Remaining Quantity</span><strong>{{ $medicine->physical_stock }}</strong></div>
            <div class="stock-metric"><span>Reorder Level</span><strong>{{ $medicine->reorder_level }}</strong></div>
            <div class="stock-metric"><span>Stock Status</span><strong><span class="badge-status {{ $medicine->stock_status->badgeClass() }}">{{ $medicine->stock_status->value }}</span></strong></div>
            <div class="stock-metric"><span>Number of Batches</span><strong>{{ $medicine->batch_count }}</strong></div>
            <div class="stock-metric"><span>Nearest Valid Expiry</span><strong>{{ $medicine->nearest_expiry?->format('d M Y') ?? '—' }}</strong></div>
          </div>
          @if ($expiredUnits > 0)
            <p class="stock-note">{{ $expiredUnits }} expired {{ $expiredUnits === 1 ? 'unit' : 'units' }} excluded from saleable stock.</p>
          @endif
          <a class="btn btn-outline-primary w-100 mt-3" href="{{ route('medicines.show', $medicine) }}">View Medicine</a>
        </article>
      </aside>
    </div>
  </section>

  @if ($canAdjust)
    @include('inventory.stock._adjust-modal', ['medicine' => $medicine, 'branch' => $branch, 'stock' => $stock, 'adjustable' => $adjustable, 'token' => $token, 'page' => $batches->currentPage()])
    @include('inventory.stock._opening-stock-modal', ['medicine' => $medicine, 'branch' => $branch, 'stock' => $stock, 'token' => $openingToken, 'page' => $batches->currentPage()])
  @endif

  @push('modals')
    @foreach ($batches as $batch)
      @include('inventory.stock._batch-modal', ['batch' => $batch, 'medicine' => $medicine, 'branch' => $branch, 'stock' => $stock])
    @endforeach
  @endpush
@endsection
