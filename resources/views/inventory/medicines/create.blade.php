@extends('layouts.app')
@section('title', 'Add Medicine')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
@endpush

{{-- $categories: the Active categories of the organization. --}}
@section('content')
  <section class="medicines-page medicine-form-shell">
    <x-page-header title="Add Medicine" subtitle="Add a new medicine to the pharmacy catalog."
      :crumbs="[['label' => 'Inventory'], ['label' => 'Medicines'], ['label' => 'Add Medicine']]" />

    @include('inventory.medicines._form', ['medicine' => null])
  </section>
@endsection
