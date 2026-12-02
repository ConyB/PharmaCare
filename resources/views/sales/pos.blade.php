@extends('layouts.app')
@section('title', 'Point of Sale')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

{{-- The frozen POS (sales.js pos()), L12 plan D20. $catalog: the organization's Active medicines with saleable_stock of the
     ACTIVE branch $branch (CurrentStock). $categories / $customers: Active only. $token: the one-time checkout token.
     $oldCart: [medicine id, quantity] pairs of a refused checkout.
     The tiles carry their price in cents and their saleable units for pos.js; the cart lines have NO name attribute: only
     the hidden items[...] fields that pos.js writes at checkout (medicine id and quantity) are posted. The server works
     out every price and total again from locked rows; shown_total_cents is only compared. --}}
@section('content')
  <section class="sales-page">
    <x-page-header class="sales-header" title="Point of Sale" subtitle="Create and complete pharmacy sales."
      :crumbs="[['label' => 'Sales'], ['label' => 'Point of Sale']]" />

    <div class="pos-layout">
      <div>
        <section class="pos-filter" aria-label="Medicine search">
          <div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input id="posSearch" class="form-control" type="search" placeholder="Search medicines..." autocomplete="off" aria-label="Search medicines"></div>
          <select id="posCategory" class="form-select" aria-label="Category">
            <option value="all">All Categories</option>
            @foreach ($categories as $category)
              <option value="{{ $category->id }}">{{ $category->name }}</option>
            @endforeach
          </select>
        </section>

        <div class="pos-catalog" id="posCatalog">
          @foreach ($catalog as $medicine)
            <button class="pos-medicine" type="button" data-medicine-id="{{ $medicine->id }}" data-name="{{ $medicine->name }}"
              data-category="{{ $medicine->medicine_category_id }}" data-price-cents="{{ \App\Support\Money::toCents($medicine->selling_price) }}"
              data-saleable="{{ $medicine->saleable_stock }}" data-search="{{ mb_strtolower($medicine->name.' '.$medicine->generic_name.' '.$medicine->strength) }}"
              @disabled($medicine->saleable_stock < 1)>
              <strong>{{ $medicine->name }}</strong>
              <span>{{ $medicine->generic_name }} &middot; {{ $medicine->strength }} {{ $medicine->dosage_form }}</span>
              <b>{{ \App\Support\Money::ugx($medicine->selling_price) }}</b>
              <small>{{ $medicine->saleable_stock }} saleable units</small>
            </button>
          @endforeach
        </div>
        <p class="text-secondary" id="posNoMatch"@if ($catalog->isNotEmpty()) hidden @endif>No saleable medicines match this search.</p>
        {{-- A deliberate addition (plan D20): at most 60 matching tiles are shown at a time. --}}
        <p class="text-secondary small mt-2" id="posCapNote" hidden></p>
      </div>

      <aside class="app-card pos-cart">
        <form id="posForm" method="POST" action="{{ route('pos.checkout') }}" novalidate>
          @csrf
          <input type="hidden" name="form_token" value="{{ $token }}">
          <input type="hidden" name="form_branch_id" value="{{ $branch->id }}">
          <input type="hidden" name="shown_total_cents" id="posShownTotal" value="0">

          <h2>Current Sale</h2>
          <label class="form-label" for="posCustomer">Customer</label>
          <select id="posCustomer" name="customer_id" class="form-select">
            <option value="">Walk-in Customer</option>
            @foreach ($customers as $customer)
              <option value="{{ $customer->id }}" @selected(old('customer_id') === (string) $customer->id)>{{ $customer->name }}</option>
            @endforeach
          </select>

          <div class="cart-lines" id="posCartLines" aria-live="polite">
            <div class="empty-state" id="posEmptyCart"><p>Your cart is empty.<br>Search for medicines and add them to begin a sale.</p></div>
          </div>
          <div id="posItemInputs"></div>

          <div class="pos-total"><span>Total</span><strong id="posTotal">UGX 0</strong></div>
          <label class="form-label" for="posPayment">Payment Method *</label>
          <select id="posPayment" name="payment_method" class="form-select">
            <option value="Cash">Cash</option>
            <option value="Mobile Money" @selected(old('payment_method') === 'Mobile Money')>Mobile Money</option>
          </select>
          <label class="form-label mt-2" for="posAmount">Amount Paid</label>
          <input id="posAmount" name="amount_paid" class="form-control" type="number" min="0" step="any" inputmode="decimal" value="{{ is_string(old('amount_paid')) ? old('amount_paid') : '' }}">
          <p class="pos-change">Change: <strong id="posChange">UGX 0</strong></p>
          <div @class(['invalid-feedback', 'd-block' => $errors->any(), 'd-none' => ! $errors->any()]) id="posError" role="alert" tabindex="-1">{{ $errors->first() }}</div>
          <div class="d-grid gap-2">
            <button class="btn btn-primary" type="button" id="completeSale" disabled><i data-lucide="check-circle" aria-hidden="true"></i>Complete Sale</button>
            <button class="btn btn-secondary" type="button" id="clearSale" disabled>Clear Cart</button>
          </div>
          {{-- The form's last field: without it the server knows the request was cut short. --}}
          <input type="hidden" name="form_complete" value="1">
        </form>
      </aside>
    </div>
  </section>

  <template id="posLineTemplate">
    <div class="cart-line">
      <div><strong data-line-name></strong><span data-line-price></span></div>
      <div class="qty"><button type="button" data-qty="-1" aria-label="Decrease quantity">-</button><input type="number" min="1" step="1" data-quantity aria-label="Quantity"><button type="button" data-qty="1" aria-label="Increase quantity">+</button></div>
      <strong data-line-total></strong>
      <button class="remove-line" type="button" data-remove aria-label="Remove item"><i data-lucide="x" aria-hidden="true"></i></button>
    </div>
  </template>

  <script type="application/json" id="posOldCart">@json($oldCart)</script>
@endsection

@push('scripts')
  <script src="{{ asset('assets/js/pos.js') }}"></script>
@endpush
