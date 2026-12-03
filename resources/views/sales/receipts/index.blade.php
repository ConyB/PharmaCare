@extends('layouts.app')
@section('title', 'Receipts')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

{{-- The frozen Receipts list (sales.js receipts()), L13 plan D22. $receipts: paginator (10 per page, newest first) of the
     receipts the user may see in the ACTIVE branch (ReceiptPolicy::limitToVisible: a receipt is visible exactly when its
     sale is, so the Cashier sees the receipts of their own sales only), with the sale, its customer and user. $hasAny: the
     user may see at least one receipt. $showSeller: Processed By is rendered (not for the Cashier, as frozen). $payment,
     $status ('Valid', 'Void' or null), $preset, $from, $to: the filters in use; $invalidRange: From is after To.
     A deliberate addition (plan D22): the Status filter and the red Void badge of a cancelled sale's receipt. View Receipt
     and Print Receipt are links (Print opens the print page in a new tab); Print is a disabled button for a voided receipt
     (ReceiptPolicy::print). --}}
@section('content')
  @php($columns = $showSeller ? 8 : 7)
  <section class="sales-page sales-list-page">
    <x-page-header class="sales-header" title="Receipts" subtitle="View and print completed pharmacy sale receipts."
      :crumbs="[['label' => 'Sales'], ['label' => 'Receipts']]" />

    <x-filter-bar class="sales-list-filters" :action="route('receipts.index')" :statuses="false" placeholder="Search receipts..."
      label="Receipt filters" search-label="Search receipts" :active="$hasSearch || $hasFilters">
      <div class="filter-control">
        <label class="form-label" for="receiptPayment">Payment Method</label>
        <select class="form-select" id="receiptPayment" name="payment" data-auto-submit>
          <option value="all">All Payment Methods</option>
          @foreach (\App\Enums\PaymentMethod::cases() as $option)
            <option value="{{ $option->value }}" @selected($payment === $option)>{{ $option->value }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="receiptStatus">Status</label>
        <select class="form-select" id="receiptStatus" name="status" data-auto-submit>
          <option value="all">All Statuses</option>
          @foreach (\App\Http\Controllers\ReceiptController::STATUSES as $option)
            <option value="{{ $option }}" @selected($status === $option)>{{ $option }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="receiptDate">Date</label>
        <select class="form-select" id="receiptDate" name="date" data-auto-submit data-date-preset>
          @foreach (['all' => 'All Dates', 'today' => 'Today', '7' => 'Last 7 Days', '30' => 'Last 30 Days', 'custom' => 'Custom Range'] as $value => $text)
            <option value="{{ $value }}" @selected($preset === $value)>{{ $text }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control sales-date-control">
        <label class="form-label" for="receiptFrom">From Date</label>
        <input class="form-control @if ($invalidRange) is-invalid @endif" id="receiptFrom" name="from" type="date" value="{{ $from }}" data-custom-range>
      </div>
      <div class="filter-control sales-date-control">
        <label class="form-label" for="receiptTo">To Date</label>
        <input class="form-control @if ($invalidRange) is-invalid @endif" id="receiptTo" name="to" type="date" value="{{ $to }}" data-custom-range>
        @if ($invalidRange)
          <div class="invalid-feedback d-block">From Date must not be later than To Date.</div>
        @endif
      </div>
    </x-filter-bar>

    <x-table-card class="sales-list-table" :paginator="$receipts" :label="$receipts->total() === 1 ? 'receipt' : 'receipts'">
      <x-slot:head>
        <tr><th>Receipt Reference</th><th>Sale Reference</th><th>Date / Time</th><th>Customer</th>@if ($showSeller)<th>Processed By</th>@endif<th class="numeric">Total</th><th>Payment Method</th><th class="table-actions">Actions</th></tr>
      </x-slot:head>

      @forelse ($receipts as $receipt)
        <tr>
          <td><strong class="sales-reference">{{ $receipt->receipt_number }}</strong>@if ($receipt->isVoided()) <span class="badge-status danger">Void</span>@endif</td>
          <td>{{ $receipt->sale->sale_reference }}</td>
          <td>{{ $receipt->issued_at->format('d M Y') }}<span class="sales-list-time">{{ $receipt->issued_at->format('g:i A') }}</span></td>
          <td>{{ $receipt->sale->customerName() }}</td>
          @if ($showSeller)<td>{{ $receipt->sale->user?->name ?? 'Unavailable User' }}</td>@endif
          <td class="numeric"><strong>{{ \App\Support\Money::ugx($receipt->sale->total_amount) }}</strong></td>
          <td>{{ $receipt->sale->payment_method->value }}</td>
          <td class="table-actions">
            <div class="sales-row-actions">
              <a class="btn btn-outline-primary sales-action-button" href="{{ route('receipts.show', $receipt) }}" aria-label="View receipt {{ $receipt->receipt_number }}"><i data-lucide="eye" aria-hidden="true"></i><span>View Receipt</span></a>
              @can('print', $receipt)
                <a class="btn btn-outline-primary sales-action-button" href="{{ route('receipts.print', $receipt) }}" target="_blank" rel="noopener" aria-label="Print receipt {{ $receipt->receipt_number }}"><i data-lucide="printer" aria-hidden="true"></i><span>Print Receipt</span></a>
              @else
                <button class="btn btn-outline-primary sales-action-button" type="button" disabled title="{{ \App\Http\Controllers\ReceiptController::VOID_PRINT_MESSAGE }}" aria-label="Print receipt {{ $receipt->receipt_number }} unavailable: a voided receipt cannot be printed."><i data-lucide="printer" aria-hidden="true"></i><span>Print Receipt</span></button>
              @endcan
            </div>
          </td>
        </tr>
      @empty
        <tr>
          <td colspan="{{ $columns }}">
            <x-empty-state :card="false" icon="receipt"
              :title="! $hasAny ? 'No receipts have been generated yet.' : ($hasSearch ? 'No receipts match your search.' : 'No receipts match the selected filters.')"
              text="Try adjusting the search or filters to view matching records."
              :reset-url="$hasAny && $hasFilters ? route('receipts.index') : null" />
          </td>
        </tr>
      @endforelse
    </x-table-card>
  </section>

  @push('scripts')
    <script src="{{ asset('assets/js/stock-movement-filters.js') }}"></script>
  @endpush
@endsection
