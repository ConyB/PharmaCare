@extends('layouts.app')
@section('title', 'My Profile')

{{-- My Profile (L18, plan D27): the frozen profile.js render() markup, filled from the signed-in user only. The shared
     x-page-header and x-form.input are not used because their markup differs from the frozen page (breadcrumb style, an
     mb-3 wrapper inside the row, the error before the help text, the field ids). --}}
@push('styles')
  <link rel="stylesheet" href="{{ asset('assets/css/profile.css') }}">
@endpush

@php
    $isAdmin = $user->isAdministrator();
    $roleName = $user->role->name;
    // What was typed when the details form failed, else the saved value. A hand-made request can flash an array: show
    // an empty field instead of a server error. The password form never flashes these keys, so after a password failure
    // the saved values are shown.
    $detail = function (string $field) use ($user): string {
        $value = old($field, $user->{$field});

        return is_scalar($value) ? (string) $value : '';
    };
@endphp

@section('content')
  <section class="profile-page" aria-labelledby="profileTitle">
    <div class="profile-heading">
      <div>
        <nav aria-label="Breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item active" aria-current="page">My Profile</li></ol></nav>
        <h1 id="profileTitle">My Profile</h1>
        <p>Manage your personal information and account security.</p>
      </div>
    </div>

    <section class="profile-hero" aria-label="Account summary">
      <span class="profile-avatar" aria-hidden="true">{{ $user->initials() }}</span>
      <div class="profile-hero-copy"><h2>{{ $user->name }}</h2><p>{{ $roleName }} <span aria-hidden="true">•</span> {{ $isAdmin ? 'Organization-wide access' : $user->branch->name }}</p></div>
      <span class="badge-status success profile-status">Active</span>
    </section>

    <div class="profile-layout">
      <section class="profile-card profile-information-card" aria-labelledby="profileInfoTitle">
        <div class="profile-card-heading"><span class="profile-section-icon"><i data-lucide="user-round" aria-hidden="true"></i></span><div><h2 id="profileInfoTitle">Personal information</h2><p>Keep your contact and sign-in details up to date.</p></div></div>
        <form id="profileInformationForm" method="POST" action="{{ route('profile.update') }}" novalidate data-once>
          @csrf
          @method('PUT')
          {{-- Tells the shared toast partial that this page form failed, so it shows "Please correct the highlighted fields.". --}}
          <input type="hidden" name="_page_form" value="profile">
          <div class="row g-3">
            @foreach ([
                ['name', 'profileName', 'Full name', true, 'text', 150, 'name', null],
                ['email', 'profileEmail', 'Email', true, 'email', 150, 'email', null],
                ['phone', 'profilePhone', 'Phone', false, 'text', 30, 'tel', null],
                ['username', 'profileUsername', 'Username', false, 'text', 100, 'username', 'Used to sign in when provided.'],
            ] as [$field, $id, $label, $required, $type, $maxlength, $autocomplete, $help])
              @php
                  $error = $errors->first($field);
              @endphp
              <div class="col-md-6"><label class="form-label" for="{{ $id }}">{{ $label }}@if ($required) <span class="required-mark">*</span>@endif</label><input class="form-control @if ($error !== '') is-invalid @endif" id="{{ $id }}" name="{{ $field }}" @if ($type !== 'text') type="{{ $type }}" @endif maxlength="{{ $maxlength }}" @if ($required) required @endif value="{{ $detail($field) }}" autocomplete="{{ $autocomplete }}">@if ($help)<div class="form-text">{{ $help }}</div>@endif<div class="invalid-feedback" data-error-for="{{ $field }}">{{ $error }}</div></div>
            @endforeach
          </div>
          <div class="profile-form-actions"><button class="btn btn-primary" type="submit"><i data-lucide="save" aria-hidden="true"></i>Save Changes</button></div>
        </form>
      </section>

      <aside class="profile-card profile-access-card" aria-labelledby="profileAccessTitle">
        <div class="profile-card-heading"><span class="profile-section-icon"><i data-lucide="shield-check" aria-hidden="true"></i></span><div><h2 id="profileAccessTitle">Role &amp; access</h2><p>Managed by your administrator.</p></div></div>
        @php
            // Read only: none of these is ever read from a request (they change only through Users & Staff).
            $access = [['Role', $roleName, 'badge-check']];
            if ($isAdmin) {
                $access[] = ['Access Scope', 'Organization-wide', 'building-2'];
                $access[] = ['Current Operational Branch', $operationalBranch->name, 'map-pin'];
            } else {
                $access[] = ['Assigned Branch', $user->branch->name, 'building-2'];
            }
            $access[] = ['Account Status', $user->status->value, 'circle-check-big'];
        @endphp
        <div class="profile-readonly-list">
          @foreach ($access as [$label, $value, $icon])
            <div class="profile-readonly-field"><span class="profile-field-icon"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span><div><span>{{ $label }}</span><strong>{{ $value }}</strong></div></div>
          @endforeach
        </div>
        <div class="profile-access-note"><i data-lucide="lock-keyhole" aria-hidden="true"></i><span>Role, branch assignment, and account status can only be changed through Users &amp; Staff administration.</span></div>
      </aside>
    </div>

    <section class="profile-card profile-security-card" id="profileSecurity" aria-labelledby="profileSecurityTitle">
      <div class="profile-card-heading"><span class="profile-section-icon"><i data-lucide="key-round" aria-hidden="true"></i></span><div><h2 id="profileSecurityTitle">Security</h2><p>Change your password using your current password to confirm this action.</p></div></div>
      {{-- The three names are the framework's "don't flash" list, so a failed save never sends a password back; no value is
           ever rendered. Errors come from this form's own bag (updatePassword). The error divs carry d-block (a deliberate
           fix): the toggle wrapper sits between the input and the error, so Bootstrap's sibling rule never showed them. --}}
      <form id="profilePasswordForm" method="POST" action="{{ route('profile.password.update') }}" novalidate data-once>
        @csrf
        @method('PUT')
        <input type="hidden" name="_page_form" value="profile-password">
        <div class="row g-3">
          @foreach ([
              ['current_password', 'currentPassword', 'Current Password', 'current-password', 'current password', null],
              ['password', 'newPassword', 'New Password', 'new-password', 'new password', 'Use at least 8 characters.'],
              ['password_confirmation', 'confirmNewPassword', 'Confirm New Password', 'new-password', 'confirmation password', null],
          ] as [$field, $id, $label, $autocomplete, $toggleName, $help])
            @php
                $error = $errors->updatePassword->first($field);
            @endphp
            <div class="col-lg-4"><label class="form-label" for="{{ $id }}">{{ $label }} <span class="required-mark">*</span></label><div class="profile-password-wrap"><input class="form-control @if ($error !== '') is-invalid @endif" id="{{ $id }}" name="{{ $field }}" type="password" @if ($field !== 'current_password') minlength="8" @endif autocomplete="{{ $autocomplete }}" required><button class="profile-password-toggle" type="button" data-password-toggle="{{ $id }}" data-toggle-name="{{ $toggleName }}" aria-label="Show {{ $toggleName }}" title="Show {{ $toggleName }}"><i data-lucide="eye" aria-hidden="true"></i></button></div>@if ($help)<div class="form-text">{{ $help }}</div>@endif<div class="invalid-feedback d-block" data-error-for="{{ $field }}">{{ $error }}</div></div>
          @endforeach
        </div>
        <div class="profile-form-actions"><button class="btn btn-primary" type="submit"><i data-lucide="key-round" aria-hidden="true"></i>Change Password</button></div>
      </form>
    </section>
  </section>
@endsection

@push('scripts')
  <script src="{{ asset('assets/js/profile-page.js') }}"></script>
@endpush
