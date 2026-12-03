@extends('layouts.app')
@section('title', 'Receipts')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

{{-- The frozen receipt page (sales.js receipt()) inside the app shell, L13 plan D22. $receipt, $branding (see the partial),
     $canPrint: ReceiptPolicy::print (false for a voided receipt). Print Receipt opens the separate print page in a new tab,
     so this page stays where it is; Ctrl+P here still prints only the card (the frozen @media print rule in sales.css).
     New Sale is a deliberate addition (decision 5). No JavaScript. --}}
@section('content')
  <section class="sales-page receipt-page">
    <div class="receipt-actions">
      <a class="btn btn-secondary" href="{{ route('receipts.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Receipts</a>
      <a class="btn btn-outline-primary" href="{{ route('pos.index') }}"><i data-lucide="shopping-cart" aria-hidden="true"></i>New Sale</a>
      @if ($canPrint)
        <a class="btn btn-primary" href="{{ route('receipts.print', $receipt) }}" target="_blank" rel="noopener"><i data-lucide="printer" aria-hidden="true"></i>Print Receipt</a>
      @else
        <div class="receipt-print-unavailable">
          <button class="btn btn-primary" type="button" disabled aria-describedby="receiptPrintUnavailable"><i data-lucide="printer" aria-hidden="true"></i>Print Receipt</button>
          <p class="form-text m-0" id="receiptPrintUnavailable">{{ \App\Http\Controllers\ReceiptController::VOID_PRINT_MESSAGE }}</p>
        </div>
      @endif
    </div>

    @include('sales.receipts._receipt', ['receipt' => $receipt, 'branding' => $branding, 'printedLine' => null])
  </section>
@endsection
