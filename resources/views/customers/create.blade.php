@extends('layouts.app')
@section('title', 'Customers')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/customers.css') }}">
@endpush

@section('content')
  <section class="customers-page customer-form-page">
    <x-page-header class="customers-page-header" title="Add Customer" subtitle="Create an optional customer record for sales and prescription workflows."
      :crumbs="[['label' => 'Customers'], ['label' => 'Add Customer']]">
      <a class="btn btn-secondary" href="{{ route('customers.index') }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Customers</a>
    </x-page-header>

    @include('customers._form', ['customer' => null])
  </section>
@endsection
