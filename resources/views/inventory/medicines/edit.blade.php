@extends('layouts.app')
@section('title', 'Edit Medicine')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/medicines.css') }}">
@endpush

{{-- $medicine: the saved medicine. $categories: the Active categories plus the medicine's current one. --}}
@section('content')
  <section class="medicines-page medicine-form-shell">
    <x-page-header title="Edit Medicine" subtitle="Update medicine catalog information."
      :crumbs="[['label' => 'Inventory'], ['label' => 'Medicines'], ['label' => $medicine->name]]" />

    @include('inventory.medicines._form')
  </section>
@endsection
