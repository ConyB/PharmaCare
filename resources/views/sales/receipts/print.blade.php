@extends('layouts.print', ['pageBrandName' => $branding->name])
@section('title', 'Receipt '.$receipt->receipt_number)

{{-- The print page (L13 plan D22 decisions 2 and 4): the SAME receipt partial as the receipt page, plus the "Printed ...
     by ..." line, which only appears here and tells an original from a later reprint. Never rendered for a voided receipt
     (the controller sends that back to the receipt page). Back to Receipt sits in .receipt-actions, which the frozen
     @media print rule hides. receipt-print.js calls window.print() once, after the page (and the logo) has loaded. --}}
@section('content')
  <div class="receipt-actions">
    {{-- Text only: the print page loads no icon script. --}}
    <a class="btn btn-secondary" href="{{ route('receipts.show', $receipt) }}">Back to Receipt</a>
  </div>

  @include('sales.receipts._receipt', ['receipt' => $receipt, 'branding' => $branding, 'printedLine' => $printedLine])
@endsection

@push('scripts')
  <script src="{{ asset('assets/js/receipt-print.js') }}"></script>
@endpush
