@extends('layouts.app')
@section('title', 'Reports')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/reports.css') }}">
@endpush

@push('scripts')
  <script src="{{ asset('assets/js/report-print.js') }}"></script>
@endpush

{{-- The Reports page shell (the frozen reports.js reportContent(), filterMarkup(), tabMarkup() and printHeader()), around one
     report partial (reports/_<tab>). Read-only: every control is a GET link or a GET form.
     $tabs / $current / $tab: the seven frozen tabs, the open one and its settings (ReportController::TABS).
     $scope: App\Support\ReportScope (the branches, the label, the scope kept on the tabs). $isAdministrator: the scope select.
     $search, $categories, $categoryId, $status, $statuses: the toolbar filters. $report: the report's rows and cards.
     $pharmacyName (Brand), $generatedAt: the print header. --}}
@section('content')
  <section class="reports-page">
    {{-- The frozen "Reports Overview" button belongs to the Overview tab (L17B). --}}
    <header class="reports-heading">
      <div><h1>{{ $tab['label'] }}</h1><p>{{ $tab['description'] }}</p></div>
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
      <div class="filter-control"><label class="form-label">Report Date</label><input class="form-control" value="As of today" disabled></div>
      <div class="filter-control search-control">
        <label class="form-label" for="reportSearch">Search</label>
        <div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input id="reportSearch" class="form-control" name="search" type="search" value="{{ $search }}" placeholder="Search this report" maxlength="100" autocomplete="off"></div>
      </div>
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
      <div class="report-toolbar-actions">
        {{-- Search is a deliberate addition (D26): the frozen search filtered as you typed. Enter in Search also submits
             through this button; without a submit button a form with two text fields (Search and the disabled Report Date)
             does not submit on Enter. --}}
        <button type="submit" class="btn btn-outline-primary"><i data-lucide="search" aria-hidden="true"></i>Search</button>
        {{-- Frozen reset(): back to the plain report, the current branch included. --}}
        <a class="btn btn-outline-primary" href="{{ route($tab['route']) }}"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset</a>
        {{-- CSV export is L17B. --}}
        <button type="button" class="btn btn-outline-primary" data-unavailable="Export CSV" aria-disabled="true"><i data-lucide="download" aria-hidden="true"></i>Export CSV</button>
        <button type="button" class="btn btn-primary" data-report-action="print"><i data-lucide="printer" aria-hidden="true"></i>Print Report</button>
      </div>
    </form>

    <nav class="report-tabs" aria-label="Report type">
      @foreach ($tabs as $key => $item)
        @if ($item['route'] === null)
          {{-- Built in L17B: the shell's "… is not available yet." toast (data-unavailable), as the sidebar's future pages. --}}
          <button type="button" class="report-tab" data-unavailable="{{ $item['label'] }}" aria-disabled="true"><i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i>{{ $item['label'] }}</button>
        @else
          {{-- A tab keeps the report scope and drops the other filters, as the frozen tabs did. --}}
          <a class="report-tab text-decoration-none{{ $key === $current ? ' is-active' : '' }}" href="{{ route($item['route'], $scope->query()) }}" aria-current="{{ $key === $current ? 'page' : 'false' }}"><i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i>{{ $item['label'] }}</a>
        @endif
      @endforeach
    </nav>

    <section class="report-print-header">
      <div><h2>{{ $pharmacyName }} · {{ $tab['label'] }}</h2><p>Operational reporting for one pharmacy organization.</p></div>
      <div class="report-meta">
        <span><strong>Scope:</strong> {{ $scope->label() }}</span>
        {{-- The day every figure on this page was computed for: CurrentStock's one "today" (Africa/Kampala). --}}
        <span><strong>As of:</strong> {{ $scope->stock->today->format('d M Y') }}</span>
        <span><strong>Generated:</strong> {{ $generatedAt->format('d M Y g:i A') }}</span>
      </div>
    </section>

    @isset($report)
      @include('reports._'.$current)
    @endisset

    <footer class="report-print-footer">{{ $pharmacyName }} · Generated operational report</footer>
  </section>
@endsection
