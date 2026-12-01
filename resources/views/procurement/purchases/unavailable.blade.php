@extends('layouts.app')
@section('title', 'Purchases')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/purchases.css') }}">
@endpush

{{-- $message: why the page cannot be shown. It never contains data of a purchase (not its reference, supplier,
     branch name or amounts). The status code (403 or 404) is set by the controller. --}}
@section('content')
  <section class="purchases-page">
    <x-empty-state icon="shield-alert" title="Purchases unavailable." :text="$message">
      <a class="btn btn-secondary" href="{{ route('purchases.index') }}">Back to Purchases</a>
    </x-empty-state>
  </section>
@endsection
