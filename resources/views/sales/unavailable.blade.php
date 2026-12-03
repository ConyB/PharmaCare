@extends('layouts.app')
@section('title', $title ?? 'Sales History')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

{{-- The frozen recordBoundary() of sales.js: a sale or receipt that cannot be shown. $icon, $heading, $message; optional
     $backRoute and $backLabel (a receipt: receipts.index, "Back to Receipts", L13) and $title (the page title). It never
     contains data of the record (not its reference, customer, branch name or amounts). The status code (403 or 404) is
     set by the controller or SaleBranchGuard. --}}
@section('content')
  <section class="sales-page sales-record-boundary" aria-labelledby="recordBoundaryTitle">
    <article class="app-card">
      <div class="empty-state">
        <span class="empty-state-icon"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
        <h1 id="recordBoundaryTitle">{{ $heading }}</h1>
        <p>{{ $message }}</p>
        <a class="btn btn-secondary mt-3" href="{{ route($backRoute ?? 'sales.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>{{ $backLabel ?? 'Back to Sales History' }}</a>
      </div>
    </article>
  </section>
@endsection
