{{-- The frozen reports.js salesReport(): cards and table. $report['rows']: a page of the scope's sales in the period, each
     with report_branch_id; $report['cards']: PeriodReports::salesCards() (Completed sales of the scope and period; they
     ignore the search, payment and status filters). $scope: the branches (the Branch column only with All Branches). --}}
<section class="report-summary">
  <x-stat-card icon="banknote" label="Sales Revenue" :value="\App\Support\Money::ugx($report['cards']['revenue'])" note="Completed sales only" />
  <x-stat-card icon="receipt-text" label="Completed Transactions" :value="$report['cards']['transactions']" note="Cancelled sales excluded from revenue" />
  <x-stat-card icon="calculator" label="Average Sale Value" :value="\App\Support\Money::ugx($report['cards']['average'])" note="Historical sale totals" />
  <x-stat-card icon="smartphone" label="Mobile Money" :value="\App\Support\Money::ugx($report['cards']['mobileMoney'])" note="Completed mobile-money sales" />
</section>

<x-table-card :paginator="$report['rows']" label="records">
  <x-slot:heading>
    <div class="report-table-heading">
      <div><h2>Sales transactions</h2><p>Filtered sales retain their original recorded totals.</p></div>
      <span>{{ $report['rows']->total() }} {{ $report['rows']->total() === 1 ? 'result' : 'results' }}</span>
    </div>
  </x-slot:heading>
  <x-slot:head>
    <tr><th>Sale Reference</th><th>Date / Time</th>@if ($scope->allBranches)<th>Branch</th>@endif<th>Customer</th><th>Processed By</th><th>Payment</th><th class="report-numeric">Total</th><th>Status</th><th class="table-actions">Action</th></tr>
  </x-slot:head>

  @forelse ($report['rows'] as $sale)
    <tr>
      <td><strong>{{ $sale->sale_reference }}</strong></td>
      <td>{{ $sale->sale_date->format('d M Y g:i A') }}</td>
      @if ($scope->allBranches)<td class="report-branch">{{ $scope->branchLabel((int) $sale->report_branch_id) }}</td>@endif
      <td>{{ $sale->customerName() }}</td>
      <td>{{ $sale->user?->name ?? 'Unavailable' }}</td>
      <td>{{ $sale->payment_method->value }}</td>
      {{-- The sale's own recorded total, a Cancelled sale's too (ROADMAP L12B). --}}
      <td class="report-numeric"><strong>{{ \App\Support\Money::ugx($sale->total_amount) }}</strong></td>
      <td><span class="badge-status {{ $sale->status->badgeClass() }}">{{ $sale->status->value }}</span></td>
      <td class="table-actions">
        {{-- Sale Details is a page of the ACTIVE branch (SaleBranchGuard), so View is offered only on the active branch's
             rows; another branch's row shows the frozen "Branch-aware" (switch branch in the top bar to open it). --}}
        @if ($scope->isActiveBranch((int) $sale->report_branch_id))
          <a class="btn btn-outline-primary report-row-action" href="{{ route('sales.show', $sale) }}" aria-label="View sale {{ $sale->sale_reference }}"><i data-lucide="eye" aria-hidden="true"></i>View</a>
        @else
          <span class="text-secondary small">Branch-aware</span>
        @endif
      </td>
    </tr>
  @empty
    <tr><td colspan="9"><x-empty-state :card="false" icon="circle-check" title="No sales found for the selected period and scope." text="Try another scope, period, search, or filter." /></td></tr>
  @endforelse
</x-table-card>
