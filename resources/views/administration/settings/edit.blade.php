@extends('layouts.app')
@section('title', 'System Settings')

{{-- System Settings (L19, plan D28): the frozen settings.js render() markup with four separate normal forms, filled from
     the signed-in Administrator's organization only. The shared x-page-header and x-form.* are not used because their
     markup differs from the frozen page (the frozen heading class, the field ids, the col-md-6 grid without mb-3).

     Each form posts only its own fields, has its own error bag and its own _page_form marker, so after a failed save only
     that form shows its errors and the values that were typed; the other forms show the saved values.

     Deliberate differences from the frozen markup: an invalid-feedback element under the address, receipt header and
     footer (the frozen form never validated them), and maxlength on name (180), phone (30), email (150) and address (500),
     the server's limits. --}}
@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/settings.css') }}">
@endpush

@php
    // What was typed when THIS form failed, else the saved value. A hand-made request can flash an array: show an empty
    // field instead of a server error.
    $value = function (string $form, string $field) use ($settings): string {
        $value = old('_page_form') === $form ? old($field, $settings?->{$field}) : $settings?->{$field};

        return is_scalar($value) ? (string) $value : '';
    };
    $profileErrors = $errors->settingsProfile;
    $receiptErrors = $errors->settingsReceipt;
    $inventoryErrors = $errors->settingsInventory;
    $brandErrors = $errors->settingsBrand;
@endphp

@section('content')
  <section class="settings-page">
    <header class="page-heading">
      <div>
        @include('partials.breadcrumbs', ['crumbs' => [['label' => 'System Settings']]])
        <h1>System Settings</h1>
        <p>Manage organization-wide pharmacy identity, receipt branding and inventory preferences.</p>
      </div>
    </header>

    @if ($settings === null)
      {{-- Every organization is created with its settings row (AGENTS.md section 48); this page never creates one. --}}
      <x-empty-state icon="settings" title="System settings are not available" text="This organization has no settings record. It is created together with the organization; contact the system maintainer." />
    @else
      <div class="settings-grid">
        <form class="settings-card" id="settingsProfile" method="POST" action="{{ route('settings.profile.update') }}" novalidate data-once>
          @csrf
          @method('PUT')
          {{-- Tells the shared toast partial that this page form failed ("Please correct the highlighted fields."). --}}
          <input type="hidden" name="_page_form" value="settings-profile">
          <h2>Pharmacy Profile</h2>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label" for="settingName">Pharmacy Name *</label><input id="settingName" class="form-control @if ($profileErrors->has('pharmacy_name')) is-invalid @endif" name="pharmacy_name" maxlength="180" value="{{ $value('settings-profile', 'pharmacy_name') }}"><div class="invalid-feedback" data-error-for="pharmacy_name">{{ $profileErrors->first('pharmacy_name') }}</div></div>
            <div class="col-md-6"><label class="form-label" for="settingPhone">Phone</label><input id="settingPhone" class="form-control @if ($profileErrors->has('phone')) is-invalid @endif" name="phone" maxlength="30" value="{{ $value('settings-profile', 'phone') }}"><div class="invalid-feedback" data-error-for="phone">{{ $profileErrors->first('phone') }}</div></div>
            <div class="col-md-6"><label class="form-label" for="settingEmail">Email</label><input id="settingEmail" class="form-control @if ($profileErrors->has('email')) is-invalid @endif" name="email" type="email" maxlength="150" value="{{ $value('settings-profile', 'email') }}"><div class="invalid-feedback" data-error-for="email">{{ $profileErrors->first('email') }}</div></div>
            {{-- Shown, never posted (no name) and never read: UGX only (plan section 65). --}}
            <div class="col-md-6"><label class="form-label">Currency</label><input class="form-control" value="UGX" readonly><div class="form-text">UGX is fixed for this MVP; no conversion is performed.</div></div>
            <div class="col-12"><label class="form-label" for="settingAddress">Organization Address</label><textarea id="settingAddress" class="form-control @if ($profileErrors->has('address')) is-invalid @endif" name="address" rows="2" maxlength="500">{{ $value('settings-profile', 'address') }}</textarea><div class="invalid-feedback" data-error-for="address">{{ $profileErrors->first('address') }}</div></div>
          </div>
          <div class="settings-actions"><button class="btn btn-primary" type="submit">Save Pharmacy Profile</button></div>
        </form>

        <form class="settings-card" id="settingsReceipt" method="POST" action="{{ route('settings.receipt.update') }}" novalidate data-once>
          @csrf
          @method('PUT')
          <input type="hidden" name="_page_form" value="settings-receipt">
          <h2>Receipt Settings</h2>
          <label class="form-label" for="receiptHeader">Receipt Header</label>
          <textarea id="receiptHeader" class="form-control @if ($receiptErrors->has('receipt_header')) is-invalid @endif" name="receipt_header" maxlength="300" rows="2">{{ $value('settings-receipt', 'receipt_header') }}</textarea>
          <div class="invalid-feedback" data-error-for="receipt_header">{{ $receiptErrors->first('receipt_header') }}</div>
          <label class="form-label mt-3" for="receiptFooter">Receipt Footer</label>
          <textarea id="receiptFooter" class="form-control @if ($receiptErrors->has('receipt_footer')) is-invalid @endif" name="receipt_footer" maxlength="300" rows="2">{{ $value('settings-receipt', 'receipt_footer') }}</textarea>
          <div class="invalid-feedback" data-error-for="receipt_footer">{{ $receiptErrors->first('receipt_footer') }}</div>
          <div class="settings-actions"><button class="btn btn-primary" type="submit">Save Receipt Settings</button></div>
        </form>

        <form class="settings-card" id="settingsInventory" method="POST" action="{{ route('settings.inventory.update') }}" novalidate data-once>
          @csrf
          @method('PUT')
          <input type="hidden" name="_page_form" value="settings-inventory">
          <h2>Inventory &amp; Expiry</h2>
          <label class="form-label" for="expiryWarningDays">Expiry Warning Days *</label>
          <input id="expiryWarningDays" class="form-control @if ($inventoryErrors->has('expiry_warning_days')) is-invalid @endif" name="expiry_warning_days" type="number" min="1" max="365" step="1" value="{{ $value('settings-inventory', 'expiry_warning_days') }}">
          <div class="form-text">Used by dashboard, alerts and expiry reports. Expired stock remains non-saleable.</div>
          <div class="invalid-feedback" data-error-for="expiry_warning_days">{{ $inventoryErrors->first('expiry_warning_days') }}</div>
          <div class="settings-actions"><button class="btn btn-primary" type="submit">Save Inventory Settings</button></div>
        </form>

        {{-- A real POST (see routes/web.php). The preview reads the logo through the app's own route (Brand::logoUrl). --}}
        <form class="settings-card" id="settingsBrand" method="POST" action="{{ route('settings.logo.update') }}" enctype="multipart/form-data" novalidate data-once>
          @csrf
          <input type="hidden" name="_page_form" value="settings-brand">
          <h2>Branding</h2>
          <div class="brand-preview">@if ($logoUrl)<img src="{{ $logoUrl }}" alt="{{ $settings->pharmacy_name }} logo">@else<span>{{ mb_strtoupper(mb_substr($settings->pharmacy_name, 0, 2)) }}</span>@endif</div>
          <label class="form-label" for="logoFile">Upload or Replace Logo</label>
          <input id="logoFile" class="form-control @if ($brandErrors->has('logo_file')) is-invalid @endif" name="logo_file" type="file" accept="image/png,image/jpeg,image/webp">
          <div class="form-text">PNG, JPG or WEBP up to 1 MB.</div>
          <div class="invalid-feedback" data-error-for="logo_file">{{ $brandErrors->first('logo_file') }}</div>
          {{-- Remove Logo submits the separate DELETE form below (form="settingsRemoveLogo"): forms cannot be nested. --}}
          <div class="settings-actions"><button class="btn btn-primary" type="submit">Save Branding</button>@if ($logoUrl)<button class="btn btn-outline-danger" type="submit" form="settingsRemoveLogo">Remove Logo</button>@endif</div>
        </form>
      </div>
      @if ($logoUrl)
        <form id="settingsRemoveLogo" method="POST" action="{{ route('settings.logo.destroy') }}" hidden data-once>
          @csrf
          @method('DELETE')
        </form>
      @endif
    @endif
  </section>
@endsection

@push('scripts')
  <script src="{{ asset('assets/js/settings-page.js') }}"></script>
@endpush
