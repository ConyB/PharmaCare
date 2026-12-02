@extends('layouts.app')
@section('title', 'Sales History')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/sales.css') }}">
@endpush

{{-- The frozen recordBoundary() of sales.js: a sale that cannot be shown. $icon, $heading, $message. It never contains
     data of the sale (not its reference, customer, branch name or amounts). The status code (403 or 404) is set by the
     controller or SaleBranchGuard. --}}
@section('content')
  <section class="sales-page sales-record-boundary" aria-labelledby="recordBoundaryTitle">
    <article class="app-card">
      <div class="empty-state">
        <span class="empty-state-icon"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
        <h1 id="recordBoundaryTitle">{{ $heading }}</h1>
        <p>{{ $message }}</p>
        <a class="btn btn-secondary mt-3" href="{{ route('sales.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Sales History</a>
      </div>
    </article>
  </section>
@endsection
