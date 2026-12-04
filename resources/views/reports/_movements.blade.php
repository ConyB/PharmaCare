{{-- The frozen reports.js movementsReport(): cards and table. $report['rows']: a page of the scope's stock movements that
     occurred in the period, each with report_branch_id; $report['cards']: PeriodReports::movementCards() (the scope and
     period; they ignore the search and type filters). $scope: the branches (the Branch column only with All Branches).
     No Action, reason or value column (D26): the ledger is read here, a movement is opened on the Stock Movements page. --}}
<section class="report-summary">
  <x-stat-card icon="arrow-down-to-line" label="Stock In" :value="$report['cards']['unitsIn']" note="Immutable ledger entries" />
  <x-stat-card icon="arrow-up-from-line" label="Stock Out" :value="$report['cards']['unitsOut']" note="Immutable ledger entries" />
  <x-stat-card icon="list" label="Movement Records" :value="$report['cards']['records']" note="Filtered ledger records" />
  <x-stat-card icon="shield-check" label="Ledger Status" value="Read-only" note="No report actions alter stock" />
</section>

<x-table-card :paginator="$report['rows']" label="records">
  <x-slot:heading>
    <div class="report-table-heading">
      <div><h2>Stock movement ledger</h2><p>Movement records are immutable audit entries created by receiving, sales, and controlled adjustments.</p></div>
      <span>{{ $report['rows']->total() }} {{ $report['rows']->total() === 1 ? 'result' : 'results' }}</span>
    </div>
  </x-slot:heading>
  <x-slot:head>
    <tr><th>Date / Time</th>@if ($scope->allBranches)<th>Branch</th>@endif<th>Medicine</th><th>Batch</th><th>Movement</th><th>Direction</th><th class="report-numeric">Quantity</th><th>Reference</th><th>User</th></tr>
  </x-slot:head>

  @forelse ($report['rows'] as $movement)
    <tr>
      <td>{{ $movement->occurred_at->format('d M Y g:i A') }}</td>
      @if ($scope->allBranches)<td>{{ $scope->branchLabel((int) $movement->report_branch_id) }}</td>@endif
      <td>{{ $movement->medicine?->name ?? 'Unavailable' }}</td>
      <td>{{ $movement->batch?->batch_number ?? '—' }}</td>
      <td>{{ $movement->movement_type->label() }}</td>
      {{-- DELIBERATE DIFFERENCE (D26): "In" / "Out" with MovementDirection's colours; the frozen report borrowed the stock
           statuses "In Stock" / "Out of Stock". --}}
      <td><span class="badge-status {{ $movement->direction->badgeClass() }}">{{ $movement->direction->shortLabel() }}</span></td>
      <td class="report-numeric"><strong>{{ $movement->quantity }}</strong></td>
      {{-- Plain text, as frozen: no reference link (D26). --}}
      <td>{{ $movement->reference_number ?: '—' }}</td>
      {{-- The user who made the movement (stock_movements.user_id). --}}
      <td>{{ $movement->user?->name ?? 'Unavailable' }}</td>
    </tr>
  @empty
    <tr><td colspan="9"><x-empty-state :card="false" icon="circle-check" title="No stock movements found for the selected period and scope." text="Try another scope, period, search, or filter." /></td></tr>
  @endforelse
</x-table-card>
