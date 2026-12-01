@extends('layouts.app')
@section('title', 'Medicine Details')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
@endpush

{{-- $medicine with its category. $batchContext (App\Support\MedicineBatchContext): the active branch's first four batches with
     their expiry status, the batch count and the nearest valid expiry. Every role sees the same table (frozen). Current
     stock does not exist until L11: Current Saleable Stock and Stock Status show dashes and View Stock is not available yet. --}}
@section('content')
  <section class="medicines-page">
    <x-page-header :title="$medicine->name" :subtitle="$medicine->generic_name ?: 'Medicine catalog record.'"
      :crumbs="[['label' => 'Inventory'], ['label' => 'Medicines'], ['label' => $medicine->name]]">
      <a class="btn btn-secondary" href="{{ route('medicines.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Medicines</a>
      @can('update', $medicine)
        <a class="btn btn-primary" href="{{ route('medicines.edit', $medicine) }}"><i data-lucide="pencil" aria-hidden="true"></i>Edit Medicine</a>
      @endcan
      @can('changeStatus', $medicine)
        @include('inventory.medicines._status-button', ['medicine' => $medicine, 'iconOnly' => false])
      @endcan
    </x-page-header>

    <div class="medicine-detail-layout">
      <div>
        <article class="app-card medicine-detail-card mb-3">
          <h3>Catalog Information</h3>
          <dl class="medicine-definition">
            <div><dt>Category</dt><dd>{{ $medicine->category?->name ?? 'Unassigned' }}</dd></div>
            <div><dt>Dosage Form</dt><dd>{{ $medicine->dosage_form }}</dd></div>
            <div><dt>Strength</dt><dd>{{ $medicine->strength }}</dd></div>
            <div><dt>Unit</dt><dd>{{ $medicine->unit }}</dd></div>
            <div><dt>Selling Price</dt><dd>{{ \App\Support\Money::ugx($medicine->selling_price) }}</dd></div>
            <div><dt>Reorder Level</dt><dd>{{ $medicine->reorder_level }}</dd></div>
            <div><dt>Medicine Status</dt><dd><x-status-badge :status="$medicine->status" :icon="false" /></dd></div>
            <div><dt>Last Updated</dt><dd>{{ $medicine->updated_at?->format('d M Y') }}</dd></div>
            <div class="full-span"><dt>Description</dt><dd>{{ $medicine->description ?: 'No description' }}</dd></div>
          </dl>
        </article>

        <article class="app-card table-card medicine-batch-table">
          <div class="p-3 pb-0"><h3 class="h6 mb-0">Batch / Expiry Context</h3></div>
          <div class="table-responsive">
            <table class="table app-table">
              <thead><tr><th>Batch Number</th><th class="numeric">Quantity Remaining</th><th>Expiry Date</th><th>Expiry Status</th></tr></thead>
              <tbody>
                @forelse ($batchContext->batches as ['batch' => $batch, 'status' => $expiryStatus])
                  <tr><td>{{ $batch->batch_number }}</td><td class="numeric">{{ $batch->quantity_remaining }}</td><td>{{ $batch->expiry_date->format('d M Y') }}</td><td><span class="badge-status {{ $expiryStatus->badgeClass() }}">{{ $expiryStatus->value }}</span></td></tr>
                @empty
                  <tr><td colspan="4" class="text-center text-secondary py-4">No stock batches</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </article>
      </div>

      <aside>
        <article class="app-card medicine-detail-card">
          <h3>Stock Summary</h3>
          <div class="medicine-stock-grid">
            <div class="medicine-stock-metric"><span>Current Saleable Stock</span><strong>—</strong></div>
            <div class="medicine-stock-metric"><span>Stock Status</span><strong>—</strong></div>
            <div class="medicine-stock-metric"><span>Number of Batches</span><strong>{{ $batchContext->count }}</strong></div>
            <div class="medicine-stock-metric"><span>Nearest Valid Expiry</span><strong>{{ $batchContext->nearestExpiry?->format('d M Y') ?? '—' }}</strong></div>
          </div>
          <button class="btn btn-outline-primary w-100 mt-3" type="button" data-unavailable="Current Stock"><i data-lucide="boxes" aria-hidden="true"></i>View Stock</button>
        </article>
      </aside>
    </div>
  </section>
@endsection
