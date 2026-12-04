{{-- The frozen reports.js overview(): four cards, the six report cards and the note. $report['cards']:
     PeriodReports::overview() (the Sales and Purchases reports' own card figures for the scope and the period; the Low Stock
     and Expiry reports' "As of today" card figures for the scope). $tabs: the report tabs; each card is a link to its report
     keeping the scope and the period, as the tabs do. --}}
@php
  $sales = $report['cards']['sales'];
  $purchases = $report['cards']['purchases'];
  $lowStock = $report['cards']['lowStock'];
  $expiry = $report['cards']['expiry'];
@endphp
<section class="report-summary">
  <x-stat-card icon="banknote" label="Sales Revenue" :value="\App\Support\Money::ugx($sales['revenue'])" :note="$sales['transactions'].' completed transaction'.($sales['transactions'] === 1 ? '' : 's')" />
  <x-stat-card icon="shopping-cart" label="Purchases" :value="$purchases['total']" :note="$purchases['received'].' received in period'" />
  {{-- The frozen card counted the Low Stock report's rows: Low Stock and Out of Stock medicines. --}}
  <x-stat-card icon="triangle-alert" label="Low Stock" :value="$lowStock['lowStock'] + $lowStock['outOfStock']" note="Branch-specific medicine alerts" />
  <x-stat-card icon="calendar-clock" label="Expiry Alerts" :value="$expiry['affectedBatches']" :note="$expiry['unitsAtRisk'].' units at risk'" />
</section>

<section class="reports-overview-grid" aria-label="Reports">
  @foreach ($tabs as $key => $item)
    @continue($key === 'overview')
    <a class="report-card-link text-decoration-none" href="{{ route($item['route'], [...$scope->query(), ...$period->query()]) }}">
      <span><i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i></span>
      <span><strong>{{ $item['label'] }}</strong><small>{{ $item['description'] }}</small></span>
      <i data-lucide="arrow-right" aria-hidden="true"></i>
    </a>
  @endforeach
</section>

<p class="report-overview-note">Reports are analytical views only. “All Branches” is available to Administrators as a reporting scope and never changes the operational branch in the top bar.</p>
