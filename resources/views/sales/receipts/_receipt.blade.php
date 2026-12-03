{{-- THE receipt (the frozen sales.js receipt(), L13 plan D22), shared by the receipt page and the print page so the two can
     never show different content.
       @include('sales.receipts._receipt', ['receipt' => $receipt, 'branding' => $branding, 'printedLine' => null])
     $receipt with branch, sale.customer, sale.user and sale.items.medicine loaded. $branding: App\Support\ReceiptBranding.
     $printedLine: "Printed <date and time> by <name> (<role>)", only on the print page.
     Where each value comes from (decision 1): the number, time and BRANCH from the receipt (never the active branch); the
     sale number, payment, paid, change and total from the sale; quantities and line totals from sale_items (the price
     snapshot); customer, Processed By (sales.user_id) and medicine names as they are now; the pharmacy name, logo, header
     and footer from the organization's settings as they are now. Everything is escaped; the header and footer keep their
     line breaks through CSS (.receipt-text), never through unescaped output. --}}
@php
    $sale = $receipt->sale;
    $money = fn ($amount): string => \App\Support\Money::ugx($amount);
@endphp
<article class="app-card receipt">
  @if ($receipt->isVoided())
    {{-- Decision 3: inside the card, so it is also on any printout of the receipt page. --}}
    <div class="alert alert-danger receipt-void" role="note"><strong>VOID</strong> — Sale {{ $sale->sale_reference }} was cancelled on {{ $receipt->voided_at->format('d M Y g:i A') }}. This receipt is no longer valid.</div>
  @endif
  @if ($branding->logoUrl)
    <img class="receipt-logo" src="{{ $branding->logoUrl }}" alt="{{ $branding->name }} logo">
  @endif
  <h1>{{ $branding->name }}</h1>
  @if ($branding->header)
    <p class="receipt-text">{{ $branding->header }}</p>
  @endif
  <p><strong>{{ $receipt->branch?->name ?? 'Unavailable Branch' }}</strong><br>{{ $receipt->branch?->address }}@if ($receipt->branch?->phone) &middot; {{ $receipt->branch->phone }}@endif</p>
  <p>Receipt {{ $receipt->receipt_number }}</p>
  <p>{{ $receipt->issued_at->format('d M Y g:i A') }} &middot; {{ $sale->sale_reference }}</p>
  <div class="receipt-meta">
    <div><span>Customer</span><strong>{{ $sale->customerName() }}</strong></div>
    <div><span>Processed By</span><strong>{{ $sale->user?->name ?? 'Unavailable User' }}</strong></div>
  </div>
  <hr>
  @foreach ($sale->items as $item)
    <div class="receipt-line"><span>{{ $item->medicine?->name ?? 'Medicine' }} &times; {{ $item->quantity }}</span><strong>{{ $money($item->line_total) }}</strong></div>
  @endforeach
  <hr>
  <div class="receipt-line total"><span>Total</span><strong>{{ $money($sale->total_amount) }}</strong></div>
  <p>{{ $sale->payment_method->value }} &middot; Paid {{ $money($sale->amount_paid) }} &middot; Change {{ $money($sale->change_amount) }}</p>
  @if ($branding->footer)
    <p class="receipt-text">{{ $branding->footer }}</p>
  @endif
  @if ($printedLine)
    <p class="receipt-printed">{{ $printedLine }}</p>
  @endif
</article>
