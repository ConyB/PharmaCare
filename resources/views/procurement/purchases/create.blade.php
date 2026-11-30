@extends('layouts.app')
@section('title', 'New Purchase')

@push('styles')
  {{-- medicines.css holds .medicine-form-grid, which the frozen purchase screens reuse. --}}
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

@section('content')
  <section class="purchases-page">
    <x-page-header class="purchases-header" title="New Purchase" subtitle="Create a Draft purchase for the current operational branch."
      :crumbs="[['label' => 'Procurement'], ['label' => 'Purchases', 'url' => route('purchases.index')], ['label' => 'New Purchase']]">
      <a class="btn btn-secondary" href="{{ route('purchases.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back</a>
    </x-page-header>

    @include('procurement.purchases._form')
  </section>
@endsection
