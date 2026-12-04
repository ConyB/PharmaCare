{{-- The frozen reports.js expiryReport(): cards and table. $report['rows']: a page of CurrentStock::expiryAlerts() batches,
     each with report_branch_id and its medicine; $report['cards']: StockReports::expiry()'s cards (they ignore the filters).
     $scope: the branches (the Branch column only with All Branches) and the request's CurrentStock, whose one "today" and
     warning days give every row's status and days label, in every branch. --}}
<section class="report-summary">
  <x-stat-card icon="triangle-alert" label="Expired Batches" :value="$report['cards']['expiredBatches']" note="Remain physically traceable" />
  <x-stat-card icon="calendar-clock" label="Expiring Soon" :value="$report['cards']['expiringBatches']" note="Shared expiry warning threshold" />
  <x-stat-card icon="package-search" label="Units at Risk" :value="$report['cards']['unitsAtRisk']" note="Sum of quantity remaining" />
  <x-stat-card icon="boxes" label="Affected Batches" :value="$report['cards']['affectedBatches']" note="Batch-level alert records" />
</section>

<x-table-card :paginator="$report['rows']" label="records">
  <x-slot:heading>
    <div class="report-table-heading">
      <div><h2>Batches requiring expiry review</h2><p>Expiry is batch-specific. Safe batches are excluded from this alert report.</p></div>
      <span>{{ $report['rows']->total() }} {{ $report['rows']->total() === 1 ? 'result' : 'results' }}</span>
    </div>
  </x-slot:heading>
  <x-slot:head>
    <tr>@if ($scope->allBranches)<th>Branch</th>@endif<th>Medicine</th><th>Batch Number</th><th class="report-numeric">Quantity Remaining</th><th>Expiry Date</th><th>Days to Expiry</th><th>Status</th></tr>
  </x-slot:head>

  @forelse ($report['rows'] as $batch)
    @php($expiryStatus = $scope->stock->expiryStatusOf($batch))
    <tr>
      @if ($scope->allBranches)<td>{{ $scope->branchLabel((int) $batch->report_branch_id) }}</td>@endif
      <td><strong>{{ $batch->medicine->name }}</strong></td>
      <td><span class="reference">{{ $batch->batch_number }}</span></td>
      <td class="report-numeric"><strong>{{ $batch->quantity_remaining }}</strong></td>
      <td>{{ $batch->expiry_date->format('d M Y') }}</td>
      {{-- The Expiry Alerts label ("Expires in 3 days"), a deliberate difference from the frozen "3 days" (D26). --}}
      <td>{{ $scope->stock->expiryDaysLabel($batch) }}</td>
      <td><span class="badge-status {{ $expiryStatus->badgeClass() }}">{{ $expiryStatus->value }}</span></td>
    </tr>
  @empty
    <tr><td colspan="7"><x-empty-state :card="false" icon="circle-check" title="No expiry alerts found." text="Try another scope, period, search, or filter." /></td></tr>
  @endforelse
</x-table-card>
