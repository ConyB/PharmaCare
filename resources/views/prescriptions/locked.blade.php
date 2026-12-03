@extends('layouts.app')
@section('title', 'Prescriptions')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/prescriptions.css') }}">
@endpush

{{-- The frozen form() answer for a Dispensed or Cancelled prescription: it is a historical record and is never edited. --}}
@section('content')
  <section class="prescriptions-page">
    <x-empty-state icon="lock-keyhole" title="Prescription cannot be edited." text="Dispensed and cancelled prescriptions are retained as historical records.">
      <a class="btn btn-secondary" href="{{ route('prescriptions.show', $prescription) }}">Back to Prescription</a>
    </x-empty-state>
  </section>
@endsection
