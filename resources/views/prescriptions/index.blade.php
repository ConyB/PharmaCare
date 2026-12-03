@extends('layouts.app')
@section('title', 'Prescriptions')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/prescriptions.css') }}">
@endpush

{{-- $prescriptions: paginator (5 per page, newest prescription date first) of the ACTIVE branch $branch. $status, $from, $to: the
     filters in use; $invalidRange: From is after To (no rows, the message under To). $filtered: any filter or search is on.
     $anyRecorded: the branch has prescriptions at all (the frozen empty states differ). Row actions follow the frozen
     rowActions(): View; Edit while Pending or Processing; Process while Pending; Dispense and Cancel while Pending or
     Processing. The reference cell carries the Completed dispensing sale's SAL- number when there is one. --}}
@section('content')
  <section class="prescriptions-page">
    <x-page-header class="prescription-page-header" title="Prescriptions" subtitle="Manage prescriptions and dispense medicines through the approved pharmacy sales workflow."
      :crumbs="[['label' => 'Pharmacy'], ['label' => 'Prescriptions']]">
      <a class="btn btn-primary" href="{{ route('prescriptions.create') }}"><i data-lucide="plus" aria-hidden="true"></i>Add Prescription</a>
    </x-page-header>

    <x-filter-bar class="prescription-filters" :action="route('prescriptions.index')" placeholder="Reference, customer, prescriber, medicine..." label="Prescription filters"
      search-label="Search prescriptions" :statuses="false" :active="$filtered">
      <div class="filter-control">
        <label class="form-label" for="prescriptionStatus">Status</label>
        <select class="form-select" id="prescriptionStatus" name="status" data-auto-submit>
          <option value="all">All Statuses</option>
          @foreach (\App\Enums\PrescriptionStatus::cases() as $option)
            <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control prescription-date-control">
        <label class="form-label" for="prescriptionFrom">From</label>
        <input class="form-control @if ($invalidRange) is-invalid @endif" type="date" id="prescriptionFrom" name="from" value="{{ $from }}" data-auto-submit>
      </div>
      <div class="filter-control prescription-date-control">
        <label class="form-label" for="prescriptionTo">To</label>
        <input class="form-control @if ($invalidRange) is-invalid @endif" type="date" id="prescriptionTo" name="to" value="{{ $to }}" data-auto-submit>
        @if ($invalidRange)
          <div class="invalid-feedback d-block">From Date must not be later than To Date.</div>
        @endif
      </div>
    </x-filter-bar>

    @if ($prescriptions->isEmpty())
      @if ($anyRecorded)
        <x-empty-state icon="search-x" title="No prescriptions match the current filters." text="Try another search or reset the filters." :reset-url="route('prescriptions.index')" />
      @else
        <x-empty-state icon="file-text" title="No prescriptions have been recorded yet." text="Record prescriptions with one or more medicine items.">
          <a class="btn btn-primary" href="{{ route('prescriptions.create') }}"><i data-lucide="plus" aria-hidden="true"></i>Add Prescription</a>
        </x-empty-state>
      @endif
    @else
      <x-table-card class="prescriptions-table" :paginator="$prescriptions" :label="$prescriptions->total() === 1 ? 'prescription' : 'prescriptions'">
        <x-slot:head>
          <tr><th>Prescription Reference</th><th>Customer / Patient</th><th>Prescriber</th><th>Date</th><th class="numeric">Items</th><th>Status</th><th class="table-actions">Actions</th></tr>
        </x-slot:head>

        @foreach ($prescriptions as $prescription)
          <tr>
            <td>
              <strong class="prescription-reference">{{ $prescription->prescription_reference }}</strong>
              @if ($prescription->completedSale)<span class="prescription-subline">{{ $prescription->completedSale->sale_reference }}</span>@endif
            </td>
            <td>{{ $prescription->customerName() }}</td>
            <td>{{ $prescription->prescriber_name }}</td>
            <td>{{ $prescription->prescription_date->format('d M Y') }}</td>
            <td class="numeric">{{ $prescription->items_count }}</td>
            <td>@include('prescriptions._status-badge', ['status' => $prescription->status])</td>
            <td class="table-actions">
              <div class="prescription-row-actions">
                <a class="btn btn-outline-primary prescription-action" href="{{ route('prescriptions.show', $prescription) }}" aria-label="View {{ $prescription->prescription_reference }}"><i data-lucide="eye" aria-hidden="true"></i><span>View</span></a>
                @if ($prescription->isOpen())
                  <a class="btn btn-outline-primary prescription-action" href="{{ route('prescriptions.edit', $prescription) }}" aria-label="Edit {{ $prescription->prescription_reference }}"><i data-lucide="pencil" aria-hidden="true"></i><span>Edit</span></a>
                @endif
                @if ($prescription->status === \App\Enums\PrescriptionStatus::Pending)
                  @include('prescriptions._process-button')
                @endif
                @if ($prescription->isOpen())
                  <a class="btn btn-primary prescription-action" href="{{ route('prescriptions.dispense', $prescription) }}" aria-label="Dispense {{ $prescription->prescription_reference }}"><i data-lucide="shopping-bag" aria-hidden="true"></i><span>Dispense</span></a>
                  @include('prescriptions._cancel-button', ['class' => 'btn btn-outline-danger prescription-action', 'text' => 'Cancel'])
                @endif
              </div>
            </td>
          </tr>
        @endforeach
      </x-table-card>
    @endif
  </section>
@endsection
