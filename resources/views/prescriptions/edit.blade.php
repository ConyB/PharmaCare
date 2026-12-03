@extends('layouts.app')
@section('title', 'Edit Prescription')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/prescriptions.css') }}">
@endpush

{{-- Only a Pending or Processing prescription of the working branch gets here (the controller and PrescriptionService both
     check it). --}}
@section('content')
  <section class="prescriptions-page prescription-form-page">
    <x-page-header class="prescription-page-header" title="Edit Prescription" subtitle="Update this eligible prescription and its medicine items."
      :crumbs="[['label' => 'Pharmacy'], ['label' => 'Prescriptions', 'url' => route('prescriptions.index')], ['label' => $prescription->prescription_reference]]">
      <a class="btn btn-secondary" href="{{ route('prescriptions.show', $prescription) }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Prescription</a>
      <span class="badge-status neutral" aria-label="Prescription branch {{ $branch->name }}">Branch: {{ $branch->name }}</span>
    </x-page-header>

    @include('prescriptions._form')
  </section>
@endsection
