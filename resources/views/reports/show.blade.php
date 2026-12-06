@extends('layouts.app')
@section('title', 'Reports')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/reports.css') }}">
@endpush

@push('scripts')
  <script src="{{ asset('assets/js/report-print.js') }}"></script>
  @if ($exportUrl !== null)
    <script src="{{ asset('assets/js/report-export.js') }}"></script>
  @endif
  @if ($tab['period'])
    {{-- The shared date-range script (Sales History, Stock Movements): choosing a Start or End Date submits the form. --}}
    <script src="{{ asset('assets/js/stock-movement-filters.js') }}"></script>
  @endif
@endpush

{{-- The Reports page shell (the frozen reports.js reportContent(), filterMarkup(), tabMarkup() and printHeader()), around one
     report partial (reports/_<tab>). Read-only: every control is a GET link or a GET form.
     $tabs / $current / $tab: the seven frozen tabs, the open one and its settings (ReportController::TABS).
     $scope: App\Support\ReportScope (the branches, the label, the scope kept on the tabs). $isAdministrator: the scope select.
     $period: App\Support\ReportPeriod (the Period select, the custom dates, the message, the print label, the period kept on
     the tabs). $search and the tab's own filters (the stock tabs: $categories, $categoryId, $status, $statuses).
     $report: the report's rows and cards. $pharmacyName (Brand), $generatedAt: the print header. $exportUrl: the tab's CSV
     export with this page's query string (L17C; null on the Overview). --}}
@section('content')
  <section class="reports-page">
    {{-- The frozen reportContent(): the Overview's heading is "Reports"; every other tab has the "Reports Overview" button
         (a link here, keeping the scope and the period, as the tabs do). --}}
    <header class="reports-heading">
      <div><h1>{{ $current === 'overview' ? 'Reports' : $tab['label'] }}</h1><p>{{ $tab['description'] }}</p></div>
      @if ($current !== 'overview')
        <a class="btn btn-outline-primary" href="{{ route('reports.index', [...$scope->query(), ...$period->query()]) }}"><i data-lucide="layout-grid" aria-hidden="true"></i>Reports Overview</a>
      @endif
    </header>

    <form class="report-toolbar" method="GET" action="{{ route($tab['route']) }}" aria-label="{{ $tab['label'] }} filters">
      <div class="filter-control">
        <label class="form-label" for="reportScope">Report Scope</label>
        @if ($isAdministrator)
          <select id="reportScope" class="form-select" name="scope" data-auto-submit>
            <option value="current">Current Branch ({{ $scope->stock->branch->name }})</option>
            <option value="all" @selected($scope->allBranches)>All Branches</option>
          </select>
        @else
          {{-- Frozen: the Pharmacist's scope is its assigned branch; the select is disabled and never sent. --}}
          <select id="reportScope" class="form-select" disabled><option value="current">Assigned Branch ({{ $scope->stock->branch->name }})</option></select>
        @endif
      </div>
      @if ($tab['period'])
        <div class="filter-control">
          <label class="form-label" for="reportPeriod">Period</label>
          <select id="reportPeriod" class="form-select" name="period" data-auto-submit data-date-preset>
            @foreach (\App\Support\ReportPeriod::PRESETS as $value => $text)
              <option value="{{ $value }}" @selected($period->preset === $value)>{{ $text }}</option>
            @endforeach
          </select>
        </div>
        @if ($period->isCustom())
          {{-- Frozen: the two dates only with Custom Range. A date after today or before 2000 cannot be picked (min / max;
               the server checks them anyway). --}}
          <div class="report-custom-range">
            <div class="filter-control"><label class="form-label" for="reportFrom">Start Date</label><input id="reportFrom" class="form-control" name="from" type="date" value="{{ $period->from }}" min="{{ \App\Support\ReportPeriod::EARLIEST }}" max="{{ $period->today->format('Y-m-d') }}" data-custom-range></div>
            <div class="filter-control"><label class="form-label" for="reportTo">End Date</label><input id="reportTo" class="form-control" name="to" type="date" value="{{ $period->to }}" min="{{ \App\Support\ReportPeriod::EARLIEST }}" max="{{ $period->today->format('Y-m-d') }}" data-custom-range></div>
          </div>
        @endif
      @else
        <div class="filter-control"><label class="form-label">Report Date</label><input class="form-control" value="As of today" disabled></div>
        {{-- A stock tab ignores the period but keeps it, so a period tab opened after filtering here still has it (the
             frozen `filters.period` was shared by every tab). --}}
        @foreach ($period->query() as $name => $value)
          <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
      @endif
      @if ($current !== 'overview')
        <div class="filter-control search-control">
          <label class="form-label" for="reportSearch">Search</label>
          <div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input id="reportSearch" class="form-control" name="search" type="search" value="{{ $search }}" placeholder="Search this report" maxlength="100" autocomplete="off"></div>
        </div>
      @endif
      @if (! $tab['period'])
        <div class="filter-control">
          <label class="form-label" for="reportCategory">Category</label>
          <select id="reportCategory" class="form-select" name="category" data-auto-submit>
            <option value="all">All Categories</option>
            @foreach ($categories as $category)
              <option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="filter-control">
          <label class="form-label" for="reportStatus">{{ $tab['statusLabel'] }}</label>
          <select id="reportStatus" class="form-select" name="status" data-auto-submit>
            <option value="all">{{ $tab['allStatuses'] }}</option>
            @foreach ($statuses as $option)
              <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
            @endforeach
          </select>
        </div>
      @elseif ($current === 'sales')
        <div class="filter-control">
          <label class="form-label" for="reportPayment">Payment Method</label>
          <select id="reportPayment" class="form-select" name="payment" data-auto-submit>
            <option value="all">All Payments</option>
            @foreach (\App\Enums\PaymentMethod::cases() as $option)
              <option value="{{ $option->value }}" @selected($payment === $option)>{{ $option->value }}</option>
            @endforeach
          </select>
        </div>
        <div class="filter-control">
          <label class="form-label" for="reportStatus">Sale Status</label>
          <select id="reportStatus" class="form-select" name="status" data-auto-submit>
            <option value="all">All Statuses</option>
            @foreach (\App\Enums\SaleStatus::cases() as $option)
              <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
            @endforeach
          </select>
        </div>
      @elseif ($current === 'purchases')
        <div class="filter-control">
          <label class="form-label" for="reportSupplier">Supplier</label>
          <select id="reportSupplier" class="form-select" name="supplier" data-auto-submit>
            <option value="all">All Suppliers</option>
            @foreach ($suppliers as $supplier)
              <option value="{{ $supplier->id }}" @selected($supplierId === $supplier->id)>{{ $supplier->name }}</option>
            @endforeach
          </select>
        </div>
        <div class="filter-control">
          <label class="form-label" for="reportStatus">Purchase Status</label>
          <select id="reportStatus" class="form-select" name="status" data-auto-submit>
            <option value="all">All Statuses</option>
            {{-- The frozen order: Received, Draft, Cancelled. --}}
            @foreach ([\App\Enums\PurchaseStatus::Received, \App\Enums\PurchaseStatus::Draft, \App\Enums\PurchaseStatus::Cancelled] as $option)
              <option value="{{ $option->value }}" @selected($status === $option)>{{ $option->value }}</option>
            @endforeach
          </select>
        </div>
      @elseif ($current === 'movements')
        <div class="filter-control">
          <label class="form-label" for="reportMovement">Movement Type</label>
          <select id="reportMovement" class="form-select" name="type" data-auto-submit>
            <option value="all">All Movement Types</option>
            {{-- All seven types in MovementType's declared order (D26): the frozen four keep their order, Sale Cancelled
                 follows Sale and the two write-offs come last (Purchase Receipt, Sale, Sale Cancelled, Adjustment In,
                 Adjustment Out, Expired Stock, Damaged Stock). --}}
            @foreach (\App\Enums\MovementType::cases() as $option)
              <option value="{{ $option->value }}" @selected($type === $option)>{{ $option->label() }}</option>
            @endforeach
          </select>
        </div>
      @endif
      <div class="report-toolbar-actions">
        @if ($current !== 'overview')
          {{-- Search is a deliberate addition (D26): the frozen search filtered as you typed. Enter in Search also submits
               through this button; without a submit button a form with two text fields (Search and the disabled Report
               Date) does not submit on Enter. --}}
          <button type="submit" class="btn btn-outline-primary"><i data-lucide="search" aria-hidden="true"></i>Search</button>
        @endif
        {{-- Frozen reset(): back to the plain report, the current branch and Last 30 Days included. --}}
        <a class="btn btn-outline-primary" href="{{ route($tab['route']) }}"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset</a>
        @if ($current !== 'overview')
          {{-- Export CSV (L17C): a link to this tab's export with the page's query string ($exportUrl), so it downloads every
               row of the report on screen (all pages), even without JavaScript. report-export.js shows the frozen toasts:
               with no rows (data-report-empty) it shows the warning and makes no request. The Overview has no Export
               (frozen). --}}
          <a class="btn btn-outline-primary" href="{{ $exportUrl }}" data-report-export @if ($report['rows']->total() === 0) data-report-empty @endif><i data-lucide="download" aria-hidden="true"></i>Export CSV</a>
          <button type="button" class="btn btn-primary" data-report-action="print"><i data-lucide="printer" aria-hidden="true"></i>Print Report</button>
        @endif
      </div>
      @if ($tab['period'] && ! $period->isValid())
        <p class="report-validation" role="alert">{{ $period->error }}</p>
      @endif
    </form>

    <nav class="report-tabs" aria-label="Report type">
      @foreach ($tabs as $key => $item)
        @if ($item['route'] === null)
          {{-- Not built yet: the shell's "… is not available yet." toast (data-unavailable), as the sidebar's future pages. --}}
          <button type="button" class="report-tab" data-unavailable="{{ $item['label'] }}" aria-disabled="true"><i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i>{{ $item['label'] }}</button>
        @else
          {{-- A tab keeps the report scope and the period and drops the other filters, as the frozen tabs did. --}}
          <a class="report-tab text-decoration-none{{ $key === $current ? ' is-active' : '' }}" href="{{ route($item['route'], [...$scope->query(), ...$period->query()]) }}" aria-current="{{ $key === $current ? 'page' : 'false' }}"><i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i>{{ $item['label'] }}</a>
        @endif
      @endforeach
    </nav>

    <section class="report-print-header">
      <div><h2>{{ $pharmacyName }} · {{ $current === 'overview' ? 'Reports Overview' : $tab['label'] }}</h2><p>Operational reporting for one pharmacy organization.</p></div>
      <div class="report-meta">
        <span><strong>Scope:</strong> {{ $scope->label() }}</span>
        @if ($tab['period'])
          {{-- The frozen printHeader(): "Period" on the period tabs, with ReportPeriod's label. --}}
          <span><strong>Period:</strong> {{ $period->label() }}</span>
        @else
          {{-- The day every figure on this page was computed for: CurrentStock's one "today" (Africa/Kampala). --}}
          <span><strong>As of:</strong> {{ $scope->stock->today->format('d M Y') }}</span>
        @endif
        <span><strong>Generated:</strong> {{ $generatedAt->format('d M Y g:i A') }}</span>
      </div>
    </section>

    @include('reports._'.$current)

    <footer class="report-print-footer">{{ $pharmacyName }} · Generated operational report</footer>
  </section>
@endsection
