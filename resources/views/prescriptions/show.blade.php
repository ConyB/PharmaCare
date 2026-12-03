@extends('layouts.app')
@section('title', 'Prescriptions')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/prescriptions.css') }}">
@endpush

{{-- The frozen details(): $prescription (of the ACTIVE branch) with its branch, customer, creator and items with their medicines.
     $stock: medicine id => the active branch's saleable units (CurrentStock), informational only; the checkout decides.
     Edit and Cancel show while the prescription is Pending or Processing. --}}
@section('content')
  @php
      $open = $prescription->isOpen();
  @endphp
  <section class="prescriptions-page prescription-details-page">
    <x-page-header class="prescription-page-header" :title="$prescription->prescription_reference" subtitle="Review prescription information, medicine availability, and dispensing context."
      :crumbs="[['label' => 'Pharmacy'], ['label' => 'Prescriptions', 'url' => route('prescriptions.index')], ['label' => $prescription->prescription_reference]]">
      <div class="prescription-detail-actions">
        <span class="badge-status neutral">Branch: {{ $prescription->branch->name }}</span>
        <a class="btn btn-secondary" href="{{ route('prescriptions.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Prescriptions</a>
        @if ($open)
          <a class="btn btn-outline-primary" href="{{ route('prescriptions.edit', $prescription) }}"><i data-lucide="pencil" aria-hidden="true"></i>Edit Prescription</a>
          @include('prescriptions._cancel-button', ['class' => 'btn btn-outline-danger', 'text' => 'Cancel Prescription'])
        @endif
      </div>
    </x-page-header>

    <div class="prescription-detail-grid">
      <article class="app-card prescription-detail-card">
        <h2>Prescription Information</h2>
        <dl class="prescription-definition">
          <div><dt>Reference</dt><dd>{{ $prescription->prescription_reference }}</dd></div>
          <div><dt>Status</dt><dd>@include('prescriptions._status-badge', ['status' => $prescription->status])</dd></div>
          <div><dt>Prescriber</dt><dd>{{ $prescription->prescriber_name }}</dd></div>
          <div><dt>Date</dt><dd>{{ $prescription->prescription_date->format('d M Y') }}</dd></div>
          <div><dt>Recorded By</dt><dd>{{ $prescription->creator?->name ?? 'Unavailable User' }}</dd></div>
          <div><dt>Customer / Patient</dt><dd>{{ $prescription->customerName() }}</dd></div>
          <div class="prescription-definition-wide"><dt>Notes</dt><dd>{{ $prescription->notes ?: '—' }}</dd></div>
        </dl>
      </article>
      <article class="app-card prescription-detail-card">
        <h2>Customer / Patient</h2>
        <dl class="prescription-definition single">
          @if ($prescription->customer)
            <div><dt>Name</dt><dd>{{ $prescription->customer->name }}</dd></div>
            <div><dt>Phone</dt><dd>{{ $prescription->customer->phone ?: '—' }}</dd></div>
            <div><dt>Email</dt><dd>{{ $prescription->customer->email ?: '—' }}</dd></div>
          @else
            <div><dt>Link</dt><dd>No customer was linked to this prescription.</dd></div>
          @endif
        </dl>
      </article>
    </div>

    <article class="app-card table-card prescription-items-table">
      <div class="prescription-items-heading">
        <div><h2>Prescription Items</h2><p>Current saleable stock is informational; final validation occurs in the existing POS checkout.</p></div>
        <span>{{ $prescription->items->count() }} {{ $prescription->items->count() === 1 ? 'item' : 'items' }}</span>
      </div>
      <div class="table-responsive">
        <table class="table app-table">
          <thead><tr><th>Medicine</th><th class="numeric">Quantity</th><th>Dosage Instructions</th><th>Duration</th><th>Notes</th><th class="numeric">Saleable Stock</th><th>Availability</th></tr></thead>
          <tbody>
            @forelse ($prescription->items as $item)
              @php
                  $medicine = $item->medicine;
                  $active = $medicine?->status === \App\Enums\RecordStatus::Active;
                  $units = $stock[$item->medicine_id] ?? 0;
              @endphp
              <tr>
                <td>
                  <strong>{{ $medicine?->name ?? 'Unavailable Medicine' }}</strong>
                  <span class="prescription-subline">{{ $medicine ? collect([$medicine->strength, $medicine->dosage_form])->filter()->implode(' · ') : '' }}</span>
                  @unless ($active)<span class="prescription-warning">Inactive medicine — cannot dispense.</span>@endunless
                </td>
                <td class="numeric">{{ $item->quantity }}</td>
                <td>{{ $item->dosage_instructions ?: '—' }}</td>
                <td>{{ $item->duration ?: '—' }}</td>
                <td>{{ $item->notes ?: '—' }}</td>
                <td class="numeric">{{ $units }}</td>
                <td>
                  @if ($active && $units >= $item->quantity)
                    <span class="badge-status success">Available</span>
                  @else
                    <span class="badge-status danger">Unavailable</span>
                  @endif
                </td>
              </tr>
            @empty
              <tr><td colspan="7"><x-empty-state :card="false" icon="pill-off" title="No prescription items found." text="This prescription cannot be dispensed without medicine items." /></td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
    </article>
  </section>
@endsection
