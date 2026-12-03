@extends('layouts.app')
@section('title', 'Add Prescription')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/prescriptions.css') }}">
@endpush

@section('content')
  <section class="prescriptions-page prescription-form-page">
    <x-page-header class="prescription-page-header" title="Add Prescription" subtitle="Record a prescription before it is dispensed through the approved POS workflow."
      :crumbs="[['label' => 'Pharmacy'], ['label' => 'Prescriptions', 'url' => route('prescriptions.index')], ['label' => 'Add Prescription']]">
      <a class="btn btn-secondary" href="{{ route('prescriptions.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Prescriptions</a>
      <span class="badge-status neutral" aria-label="Prescription branch {{ $branch->name }}">Branch: {{ $branch->name }}</span>
    </x-page-header>

    @include('prescriptions._form')
  </section>
@endsection
