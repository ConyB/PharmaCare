{{-- The frozen reports.js purchasesReport(): cards and table. $report['rows']: a page of the scope's purchases whose purchase
     date is in the period, each with report_branch_id; $report['cards']: PeriodReports::purchaseCards() (the scope and
     period; they ignore the search, supplier and status filters). $scope: the branches (the Branch column only with All
     Branches). --}}
<section class="report-summary">
  <x-stat-card icon="shopping-cart" label="Total Purchases" :value="$report['cards']['total']" note="All statuses in selected period" />
  <x-stat-card icon="circle-check" label="Received Purchases" :value="$report['cards']['received']" note="Receipt transactions" />
  <x-stat-card icon="banknote" label="Purchase Value" :value="\App\Support\Money::ugx($report['cards']['value'])" note="Historical received purchase totals" />
  <x-stat-card icon="file-clock" label="Draft Purchases" :value="$report['cards']['drafts']" note="Awaiting receiving" />
</section>

<x-table-card :paginator="$report['rows']" label="records">
  <x-slot:heading>
    <div class="report-table-heading">
      <div><h2>Purchase activity</h2><p>Purchase totals are historical values; current supplier or medicine changes do not alter them.</p></div>
      <span>{{ $report['rows']->total() }} {{ $report['rows']->total() === 1 ? 'result' : 'results' }}</span>
    </div>
  </x-slot:heading>
  <x-slot:head>
    <tr><th>Purchase Reference</th><th>Invoice Number</th><th>Date</th>@if ($scope->allBranches)<th>Branch</th>@endif<th>Supplier</th><th>Status</th><th class="report-numeric">Total</th><th>Created / Received By</th><th class="table-actions">Action</th></tr>
  </x-slot:head>

  @forelse ($report['rows'] as $purchase)
    <tr>
      <td><strong>{{ $purchase->purchase_reference }}</strong></td>
      <td>{{ $purchase->supplier_invoice_number ?: '—' }}</td>
      <td>{{ $purchase->purchase_date->format('d M Y') }}</td>
      @if ($scope->allBranches)<td>{{ $scope->branchLabel((int) $purchase->report_branch_id) }}</td>@endif
      <td>{{ $purchase->supplier?->name ?? 'Unavailable' }}</td>
      {{-- The Purchases page's own badge (PurchaseStatus::badgeClass(): Draft is info), as the Sales Report uses
           SaleStatus's. DELIBERATE DIFFERENCE (D26): the frozen report showed Draft as warning. --}}
      <td><span class="badge-status {{ $purchase->status->badgeClass() }}">{{ $purchase->status->value }}</span></td>
      <td class="report-numeric"><strong>{{ \App\Support\Money::ugx($purchase->total_amount) }}</strong></td>
      {{-- Frozen: the receiver once received, otherwise the creator. --}}
      <td>{{ ($purchase->receiver ?? $purchase->creator)?->name ?? 'Unavailable' }}</td>
      <td class="table-actions">
        {{-- Purchase Details is a page of the ACTIVE branch (PurchaseBranchGuard), so View is offered only on the active
             branch's rows; another branch's row shows the frozen "Branch-aware". --}}
        @if ($scope->isActiveBranch((int) $purchase->report_branch_id))
          <a class="btn btn-outline-primary report-row-action" href="{{ route('purchases.show', $purchase) }}" aria-label="View purchase {{ $purchase->purchase_reference }}"><i data-lucide="eye" aria-hidden="true"></i>View</a>
        @else
          <span class="text-secondary small">Branch-aware</span>
        @endif
      </td>
    </tr>
  @empty
    <tr><td colspan="9"><x-empty-state :card="false" icon="circle-check" title="No purchases found for the selected period and scope." text="Try another scope, period, search, or filter." /></td></tr>
  @endforelse
</x-table-card>
