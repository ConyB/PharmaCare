@extends('layouts.app')
@section('title', 'Receive Stock')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

@push('scripts')
  <script src="{{ asset('assets/js/receive-form.js') }}"></script>
@endpush

{{-- Receive Stock (the frozen purchases.js receive page). $purchase: the Draft with its items and medicines. $branch: the
     purchase's branch (it is the working branch). $rows: the batch rows per item id. $token: the one-time save token.
     $inactiveMedicines: names of medicines deactivated since the Draft was made (receiving will be refused).
     The form asks first through the shared confirm dialog (forms.js: data-confirm-form / data-confirm-trigger), then posts.
     It has no submit button, so Enter in a field never sends it. form_complete is the LAST field: a request cut off by
     PHP's max_input_vars is refused, never saved with rows missing. --}}
@php
    $subtitle = new \Illuminate\Support\HtmlString('Receiving into <strong>'.e($branch->name).'</strong>. Allocate each item across one or more physical batches.');
    $formError = $errors->first('form') ?: $errors->first('stale') ?: $errors->first('form_token');
    $digits = fn (string $value): int => ctype_digit($value) && strlen($value) <= 10 ? (int) $value : 0;
@endphp

@section('content')
  <section class="purchases-page">
    <x-page-header class="purchases-header" title="Receive Stock" :subtitle="$subtitle"
      :crumbs="[['label' => 'Procurement'], ['label' => 'Purchases', 'url' => route('purchases.index')], ['label' => $purchase->purchase_reference, 'url' => route('purchases.show', $purchase)], ['label' => 'Receive Stock']]">
      <a class="btn btn-secondary" href="{{ route('purchases.show', $purchase) }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Purchase</a>
    </x-page-header>

    @if ($formError)
      <div class="alert alert-danger" role="alert">{{ $formError }}</div>
    @endif

    @if ($inactiveMedicines !== [])
      <div class="alert alert-warning" role="alert" data-inactive-warning>
        This Draft contains an inactive medicine: {{ implode(', ', $inactiveMedicines) }}. Receiving will be refused until an Administrator reactivates it or removes it from the Draft.
      </div>
    @endif

    <form id="receiveForm" method="POST" action="{{ route('purchases.receive.store', $purchase) }}" novalidate
      data-confirm-form data-confirm-title="Receive Purchase?" data-confirm-message="This creates batches and stock-in movements for {{ $branch->name }}." data-confirm-label="Receive Stock"
      data-max-batches-per-item="{{ \App\Support\ReceivingFieldRules::MAX_BATCHES_PER_ITEM }}" data-max-batches="{{ \App\Support\ReceivingFieldRules::MAX_BATCHES }}">
      @csrf
      <input type="hidden" name="_page_form" value="receive">
      <input type="hidden" name="form_token" value="{{ is_string(old('form_token')) ? old('form_token') : $token }}">

      <div class="receiving-items">
        @foreach ($purchase->items as $item)
          @php
            $itemRows = $rows[$item->id];
            $itemError = $errors->first('items.'.$item->id);
          @endphp
          <article class="app-card receiving-item" data-item="{{ $item->id }}">
            <div class="receiving-item-heading">
              <div>
                <h2>{{ $item->medicine?->name ?? 'Unavailable' }}</h2>
                <p>{{ $item->medicine ? $item->medicine->strength.' · '.$item->medicine->dosage_form : '' }} · Ordered: <strong data-ordered>{{ $item->quantity_ordered }}</strong></p>
              </div>
              <button class="btn btn-outline-primary" type="button" data-add-batch><i data-lucide="plus" aria-hidden="true"></i>Add Batch</button>
            </div>
            <div class="table-responsive">
              <table class="table app-table receiving-batch-table">
                <thead><tr><th>Batch Number *</th><th>Quantity *</th><th>Manufacture Date</th><th>Expiry Date *</th><th></th></tr></thead>
                <tbody data-batches>
                  @foreach ($itemRows as $index => $row)
                    @include('procurement.purchases._batch-row', ['itemId' => $item->id, 'index' => $index, 'row' => $row])
                  @endforeach
                </tbody>
              </table>
            </div>
            <p class="receiving-total">Batch total: <strong data-total>{{ array_sum(array_map(fn (array $row): int => $digits($row['quantity_received']), $itemRows)) }} / {{ $item->quantity_ordered }}</strong></p>
            <div class="invalid-feedback {{ $itemError ? 'd-block' : 'd-none' }}" data-item-error>{{ $itemError }}</div>
          </article>
        @endforeach
      </div>

      <template id="receiveBatchTemplate">
        @include('procurement.purchases._batch-row', ['itemId' => '__ITEM__', 'index' => '__ROW__', 'row' => ['batch_number' => '', 'quantity_received' => '', 'manufacture_date' => '', 'expiry_date' => '']])
      </template>

      <div class="invalid-feedback {{ $errors->has('receive') ? 'd-block' : 'd-none' }}" data-error>{{ $errors->first('receive') }}</div>
      <div class="purchase-form-actions">
        <a class="btn btn-secondary" href="{{ route('purchases.show', $purchase) }}">Cancel</a>
        <button class="btn btn-primary" type="button" data-confirm-trigger><i data-lucide="package-check" aria-hidden="true"></i>Receive Stock</button>
      </div>

      {{-- Always the LAST field of the form. --}}
      <input type="hidden" name="form_complete" value="1">
    </form>
  </section>
@endsection
