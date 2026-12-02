@extends('layouts.app')
@section('title', 'Stock Movements')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/stock.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/stock-movements.css') }}">
@endpush

{{-- $movements: paginator of the active branch's movements (newest first) with medicine, batch, user and role loaded.
     $cards: total, units_in, units_out, today (every movement of the branch, whatever the filters are).
     $types / $medicines / $users: the filter options; $direction, $type, $medicineId, $userId, $preset, $from, $to: the
     filters in use; $invalidRange: From is after To. $stock: CurrentStock (today and warning days for the batch modals).
     Read-only: the ledger is never edited. The Cashier never reaches this page (403). --}}
@section('content')
  <section class="stock-page stock-movements-page">
    <x-page-header title="Stock Movements" :subtitle="'Track inventory changes for '.$branch->name.'.'"
      :crumbs="[['label' => 'Inventory'], ['label' => 'Stock Movements']]" />

    <div class="stock-grid movements-grid" aria-label="Stock movement summary">
      <x-stat-card label="Total Movements" :value="(int) $cards->total" icon="history" />
      <x-stat-card label="Units Moved In" :value="(int) $cards->units_in" icon="arrow-down-to-line" />
      <x-stat-card label="Units Moved Out" :value="(int) $cards->units_out" icon="arrow-up-from-line" />
      <x-stat-card label="Today's Movements" :value="(int) $cards->today" icon="calendar-days" />
    </div>

    <x-filter-bar class="movements-filter-bar" :action="route('stock-movements.index')" :statuses="false" placeholder="Medicine, batch, reference or user"
      label="Filter stock movements" search-label="Search movements" :active="$hasSearch || $hasFilters">
      <div class="filter-control">
        <label class="form-label" for="movementDirection">Direction</label>
        <select class="form-select" id="movementDirection" name="direction" data-auto-submit>
          <option value="all">All Directions</option>
          @foreach (\App\Enums\MovementDirection::cases() as $option)
            <option value="{{ $option->value }}" @selected($direction === $option)>{{ $option->label() }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="movementType">Movement Type</label>
        <select class="form-select" id="movementType" name="type" data-auto-submit>
          <option value="all">All Movement Types</option>
          @foreach ($types as $option)
            <option value="{{ $option->value }}" @selected($type === $option)>{{ $option->label() }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="movementMedicine">Medicine</label>
        <select class="form-select" id="movementMedicine" name="medicine" data-auto-submit>
          <option value="all">All Medicines</option>
          @foreach ($medicines as $option)
            <option value="{{ $option->id }}" @selected($medicineId === $option->id)>{{ $option->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="movementUser">Performed By</label>
        <select class="form-select" id="movementUser" name="user" data-auto-submit>
          <option value="all">All Users</option>
          @foreach ($users as $option)
            <option value="{{ $option->id }}" @selected($userId === $option->id)>{{ $option->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control">
        <label class="form-label" for="movementDate">Date</label>
        <select class="form-select" id="movementDate" name="date" data-auto-submit data-date-preset>
          @foreach (['all' => 'All Dates', 'today' => 'Today', '7' => 'Last 7 Days', '30' => 'Last 30 Days', 'custom' => 'Custom Range'] as $value => $text)
            <option value="{{ $value }}" @selected($preset === $value)>{{ $text }}</option>
          @endforeach
        </select>
      </div>
      <div class="filter-control movement-date-control">
        <label class="form-label" for="movementFrom">From date</label>
        <input class="form-control @if ($invalidRange) is-invalid @endif" id="movementFrom" name="from" type="date" value="{{ $from }}" data-custom-range>
      </div>
      <div class="filter-control movement-date-control">
        <label class="form-label" for="movementTo">To date</label>
        <input class="form-control @if ($invalidRange) is-invalid @endif" id="movementTo" name="to" type="date" value="{{ $to }}" data-custom-range>
        @if ($invalidRange)
          <div class="invalid-feedback d-block">From date must be before the to date.</div>
        @endif
      </div>
    </x-filter-bar>

    <x-table-card class="movements-table" :paginator="$movements" :label="$movements->total() === 1 ? 'movement' : 'movements'">
      <x-slot:head>
        <tr><th>Date / Time</th><th>Medicine</th><th>Batch</th><th>Movement</th><th>Direction</th><th class="numeric">Quantity</th><th>Reference</th><th>Performed By</th><th class="table-actions">Actions</th></tr>
      </x-slot:head>

      @forelse ($movements as $movement)
        <tr>
          <td>{{ $movement->occurred_at->format('d M Y') }}<span class="movement-time">{{ $movement->occurred_at->format('g:i a') }}</span></td>
          <td><strong>{{ $movement->medicine?->name ?? 'Unavailable medicine' }}</strong><span class="medicine-secondary">{{ $movement->medicine ? $movement->medicine->strength.' · '.$movement->medicine->dosage_form : '' }}</span></td>
          <td>{{ $movement->batch?->batch_number ?? 'Unavailable batch' }}</td>
          <td><span class="badge-status {{ $movement->movement_type->badgeClass() }}">{{ $movement->movement_type->label() }}</span></td>
          <td><span class="badge-status {{ $movement->direction->badgeClass() }}"><i data-lucide="{{ $movement->direction->icon() }}" aria-hidden="true"></i>{{ $movement->direction->value }}</span></td>
          <td class="numeric"><strong>{{ $movement->quantity }}</strong><span class="movement-unit">{{ $movement->medicine?->unit ?? 'units' }}</span></td>
          {{-- The table shows the reference type to every role, as frozen; only the detail modal limits it. --}}
          <td><span class="movement-reference">{{ $movement->reference_number ?: '—' }}</span><span class="medicine-secondary">{{ $movement->reference_type ?: 'No source' }}</span></td>
          <td><strong>{{ $movement->user?->name ?? 'Unattributed' }}</strong><span class="medicine-secondary">{{ $movement->user?->roleCode()->label() }}</span></td>
          <td class="table-actions"><button class="btn btn-outline-primary btn-icon" type="button" data-bs-toggle="modal" data-bs-target="#movement-{{ $movement->id }}" title="View movement details" aria-label="View stock movement {{ $movement->reference_number ?: $movement->id }}"><i data-lucide="eye" aria-hidden="true"></i></button></td>
        </tr>
      @empty
        <tr>
          <td colspan="9">
            <x-empty-state :card="false" icon="history"
              :title="$hasSearch ? 'No stock movements match your search.' : ($hasFilters ? 'No stock movements match the selected filters.' : 'No stock movements have been recorded yet.')"
              :text="$hasSearch || $hasFilters ? 'Try changing your search or filters to see matching inventory history.' : 'Inventory movements will appear here when controlled stock transactions occur.'"
              :reset-url="$hasFilters ? route('stock-movements.index') : null" />
          </td>
        </tr>
      @endforelse
    </x-table-card>
  </section>

  @push('modals')
    @foreach ($movements as $movement)
      @include('inventory.stock-movements._movement-modal', ['movement' => $movement, 'branch' => $branch])
    @endforeach
    {{-- One Batch Details modal per batch on this page (View Batch). --}}
    @foreach ($movements->filter(fn ($movement) => $movement->batch && $movement->medicine)->unique(fn ($movement) => $movement->batch->id) as $movement)
      @include('inventory.stock._batch-modal', ['batch' => $movement->batch, 'medicine' => $movement->medicine, 'branch' => $branch, 'stock' => $stock])
    @endforeach
  @endpush

  @push('scripts')
    <script src="{{ asset('assets/js/stock-movement-filters.js') }}"></script>
  @endpush
@endsection
