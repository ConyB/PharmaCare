@extends('layouts.app')
@section('title', 'Prescription Dispensing')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/prescriptions.css') }}">
@endpush

{{-- The frozen prescriptionPos() (sales.js), L14 plan D23. $prescription (Pending or Processing, of the ACTIVE branch) with its
     customer; $lines: name, quantity, price_cents, line_cents and the branch's saleable units (available) of each item, in
     item order; $totalCents; $short: a quantity is above the saleable units (Complete Sale stays disabled); $fingerprint: the
     customer and items shown; $token: the one-time checkout token.
     Only the payment, the total shown and the fingerprint are posted: the server takes the medicines, quantities and
     customer from the prescription and works out every price again from locked rows. --}}
@section('content')
  <section class="sales-page">
    <x-page-header class="sales-header" title="Prescription Dispensing" subtitle="Complete this prescribed sale using the existing payment and FEFO checkout."
      :crumbs="[['label' => 'Pharmacy'], ['label' => 'Prescriptions', 'url' => route('prescriptions.index')], ['label' => 'Dispense']]" />

    <div class="pos-layout">
      <div>
        <article class="app-card prescription-pos-context">
          <span><i data-lucide="file-text" aria-hidden="true"></i></span>
          <div>
            <strong>Dispensing {{ $prescription->prescription_reference }}</strong>
            <p>Prescribed medicines, quantities, and customer are locked. Completing this sale updates the prescription only after the existing POS transaction succeeds.</p>
          </div>
        </article>
      </div>

      <aside class="app-card pos-cart">
        <form id="dispenseForm" method="POST" action="{{ route('prescriptions.dispense.store', $prescription) }}" novalidate
          data-total-cents="{{ $totalCents }}" data-short="{{ $short ? '1' : '0' }}" data-return-url="{{ route('prescriptions.show', $prescription) }}">
          @csrf
          <input type="hidden" name="form_token" value="{{ $token }}">
          <input type="hidden" name="items_fingerprint" value="{{ $fingerprint }}">
          <input type="hidden" name="shown_total_cents" value="{{ $totalCents }}">

          <h2>Prescription Sale</h2>
          <label class="form-label" for="posCustomer">Customer</label>
          <input id="posCustomer" class="form-control" value="{{ $prescription->customer?->name ?? 'Walk-in Customer' }}" readonly>
          <p class="pos-prescription-note">Customer selection is fixed to this prescription.</p>

          <div class="cart-lines">
            @foreach ($lines as $line)
              <div class="cart-line prescription-cart-line">
                <div>
                  <strong>{{ $line['name'] }}</strong><span>{{ \App\Support\Money::ugx(\App\Support\Money::fromCents($line['price_cents'])) }} each</span>
                  @if ($line['available'] < $line['quantity'])
                    <span class="prescription-warning">Only {{ $line['available'] }} saleable units are currently available.</span>
                  @endif
                </div>
                <span class="prescription-quantity">Qty {{ $line['quantity'] }}</span>
                <strong>{{ \App\Support\Money::ugx(\App\Support\Money::fromCents($line['line_cents'])) }}</strong>
              </div>
            @endforeach
          </div>

          <div class="pos-total"><span>Total</span><strong id="posTotal">{{ \App\Support\Money::ugx(\App\Support\Money::fromCents($totalCents)) }}</strong></div>
          <label class="form-label" for="posPayment">Payment Method *</label>
          <select id="posPayment" name="payment_method" class="form-select">
            <option value="Cash">Cash</option>
            <option value="Mobile Money" @selected(old('payment_method') === 'Mobile Money')>Mobile Money</option>
          </select>
          <label class="form-label mt-2" for="posAmount">Amount Paid</label>
          <input id="posAmount" name="amount_paid" class="form-control" type="number" min="0" step="any" inputmode="decimal" value="{{ is_string(old('amount_paid')) ? old('amount_paid') : '' }}">
          <p class="pos-change">Change: <strong id="posChange">UGX 0</strong></p>
          @php
              $message = $errors->first() ?: ($short ? \App\Support\PrescriptionFieldRules::DISPENSE_SHORT_MESSAGE : '');
          @endphp
          <div @class(['invalid-feedback', 'd-block' => $message !== '', 'd-none' => $message === '']) id="posError" role="alert" tabindex="-1">{{ $message }}</div>
          <div class="d-grid gap-2">
            <button class="btn btn-primary" type="button" id="completeSale" @disabled($short)><i data-lucide="check-circle" aria-hidden="true"></i>Complete Sale</button>
            <button class="btn btn-secondary" type="button" id="clearSale">Cancel Dispensing</button>
          </div>
          {{-- The form's last field: without it the server knows the request was cut short. --}}
          <input type="hidden" name="form_complete" value="1">
        </form>
      </aside>
    </div>
  </section>
@endsection

@push('scripts')
  <script src="{{ asset('assets/js/prescription-dispense.js') }}"></script>
@endpush
