@extends('layouts.app')
@section('title', 'Customers')

@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/customers.css') }}">
@endpush

{{-- $customer: the saved customer. The form never shows or sends the status. --}}
@section('content')
  <section class="customers-page customer-form-page">
    <x-page-header class="customers-page-header" title="Edit Customer" subtitle="Update the selected customer’s stored contact information."
      :crumbs="[['label' => 'Customers'], ['label' => 'Edit Customer']]">
      <a class="btn btn-secondary" href="{{ route('customers.show', $customer) }}"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Customer</a>
    </x-page-header>

    @include('customers._form')
  </section>
@endsection
