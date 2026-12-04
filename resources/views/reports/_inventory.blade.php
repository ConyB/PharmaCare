{{-- The frozen reports.js inventoryReport(): cards and table. $report['rows']: a page of CurrentStock::addTo() medicines,
     one row per medicine and branch, each with report_branch_id; $report['cards']: StockReports::inventory()'s cards
     (they ignore the filters). $scope: the branches (the Branch column only with All Branches). --}}
<section class="report-summary">
  <x-stat-card icon="boxes" label="Physical Units" :value="$report['cards']['physicalUnits']" note="All remaining units in scope" />
  <x-stat-card icon="badge-check" label="Saleable Units" :value="$report['cards']['saleableUnits']" note="Excludes expired batches" />
  <x-stat-card icon="package-minus" label="Low Stock" :value="$report['cards']['lowStock']" note="Evaluated per branch" />
  <x-stat-card icon="package-x" label="Out of Stock" :value="$report['cards']['outOfStock']" note="No saleable units" />
</section>

<x-table-card :paginator="$report['rows']" label="records">
  <x-slot:heading>
    <div class="report-table-heading">
      <div><h2>Inventory snapshot</h2><p>Physical and saleable stock use the same frozen inventory helpers as Current Stock.</p></div>
      <span>{{ $report['rows']->total() }} {{ $report['rows']->total() === 1 ? 'result' : 'results' }}</span>
    </div>
  </x-slot:heading>
  <x-slot:head>
    <tr>@if ($scope->allBranches)<th>Branch</th>@endif<th>Medicine</th><th>Category</th><th class="report-numeric">Physical</th><th class="report-numeric">Saleable</th><th class="report-numeric">Reorder Level</th><th>Status</th><th>Nearest Valid Expiry</th><th class="table-actions">Action</th></tr>
  </x-slot:head>

  @forelse ($report['rows'] as $medicine)
    <tr>
      @if ($scope->allBranches)<td class="report-branch">{{ $scope->branchLabel((int) $medicine->report_branch_id) }}</td>@endif
      <td><strong>{{ $medicine->name }}</strong><span class="report-secondary">{{ $medicine->strength }}</span></td>
      <td>{{ $medicine->category?->name ?? 'Unassigned' }}</td>
      <td class="report-numeric">{{ $medicine->physical_stock }}</td>
      <td class="report-numeric"><strong>{{ $medicine->saleable_stock }}</strong></td>
      <td class="report-numeric">{{ $medicine->reorder_level }}</td>
      <td><span class="badge-status {{ $medicine->stock_status->badgeClass() }}">{{ $medicine->stock_status->value }}</span></td>
      <td>{{ $medicine->nearest_expiry?->format('d M Y') ?? 'No valid batch' }}</td>
      <td class="table-actions">
        {{-- Stock Details is a page of the ACTIVE branch, so View is offered only on the active branch's rows; another
             branch's row shows the frozen "Branch-aware" (switch branch in the top bar to open it). --}}
        @if ($scope->isActiveBranch((int) $medicine->report_branch_id))
          <a class="btn btn-outline-primary report-row-action" href="{{ route('stock.show', $medicine) }}" aria-label="View stock details for {{ $medicine->name }}"><i data-lucide="eye" aria-hidden="true"></i>View</a>
        @else
          <span class="text-secondary small">Branch-aware</span>
        @endif
      </td>
    </tr>
  @empty
    <tr><td colspan="9"><x-empty-state :card="false" icon="circle-check" title="No inventory records found for the selected scope." text="Try another scope, period, search, or filter." /></td></tr>
  @endforelse
</x-table-card>
