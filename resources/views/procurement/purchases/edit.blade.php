@extends('layouts.app')
@section('title', 'Edit Purchase')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
  <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

{{-- Only a Draft of the working branch gets here (the controller and PurchaseService both check it). --}}
@section('content')
  <section class="purchases-page">
    <x-page-header class="purchases-header" title="Edit Purchase" subtitle="Create a Draft purchase for the current operational branch."
      :crumbs="[['label' => 'Procurement'], ['label' => 'Purchases', 'url' => route('purchases.index')], ['label' => $purchase->purchase_reference]]">
      <a class="btn btn-secondary" href="{{ route('purchases.show', $purchase) }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back</a>
    </x-page-header>

    @include('procurement.purchases._form')
  </section>
@endsection
