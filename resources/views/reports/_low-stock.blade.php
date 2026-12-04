{{-- The frozen reports.js lowStockReport(): cards and table. $report['rows']: a page of CurrentStock::lowStockAlerts()
     medicines, one row per medicine and branch, each with report_branch_id; $report['cards']: StockReports::lowStock()'s
     cards (they ignore the filters). $scope: the branches (the Branch column only with All Branches). --}}
<section class="report-summary">
  <x-stat-card icon="package-minus" label="Low Stock" :value="$report['cards']['lowStock']" note="At or below reorder level" />
  <x-stat-card icon="package-x" label="Out of Stock" :value="$report['cards']['outOfStock']" note="No valid saleable units" />
  <x-stat-card icon="boxes" label="Affected Branches" :value="$report['cards']['affectedBranches']" note="Independent branch conditions" />
  <x-stat-card icon="shield-check" label="Calculation" value="Shared" note="Same helper as Low Stock Alerts" />
</section>

<x-table-card :paginator="$report['rows']" label="records">
  <x-slot:heading>
    <div class="report-table-heading">
      <div><h2>Low-stock medicines</h2><p>Each medicine is evaluated independently within its physical branch; quantities are never combined for status.</p></div>
      <span>{{ $report['rows']->total() }} {{ $report['rows']->total() === 1 ? 'result' : 'results' }}</span>
    </div>
  </x-slot:heading>
  <x-slot:head>
    <tr>@if ($scope->allBranches)<th>Branch</th>@endif<th>Medicine</th><th>Category</th><th class="report-numeric">Saleable Stock</th><th class="report-numeric">Reorder Level</th><th>Status</th><th>Nearest Valid Expiry</th></tr>
  </x-slot:head>

  @forelse ($report['rows'] as $medicine)
    <tr>
      @if ($scope->allBranches)<td>{{ $scope->branchLabel((int) $medicine->report_branch_id) }}</td>@endif
      <td><strong>{{ $medicine->name }}</strong></td>
      <td>{{ $medicine->category?->name ?? 'Unassigned' }}</td>
      <td class="report-numeric"><strong>{{ $medicine->saleable_stock }}</strong></td>
      <td class="report-numeric">{{ $medicine->reorder_level }}</td>
      <td><span class="badge-status {{ $medicine->stock_status->badgeClass() }}">{{ $medicine->stock_status->value }}</span></td>
      <td>{{ $medicine->nearest_expiry?->format('d M Y') ?? 'No valid batch' }}</td>
    </tr>
  @empty
    <tr><td colspan="7"><x-empty-state :card="false" icon="circle-check" title="No low-stock medicines found." text="Try another scope, period, search, or filter." /></td></tr>
  @endforelse
</x-table-card>
