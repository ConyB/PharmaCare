{{-- The Add / Edit User fields, inside <x-form-modal size="lg">. `gx-3` (not `g-3`) gives the frozen 1rem gap between the columns; the fields add their own bottom margin. $formName is 'user-add' or 'user-edit' (it prefixes the ids, as the
     components do). $mode is 'add' or 'edit'. $roleOptions: code => name. $branchOptions: id => name of ACTIVE branches only.
     $failedUser is the saved record when this is the Edit modal reopened after a failed save (its status comes from the
     record), otherwise null. The password is never filled: it is not flashed back and no value is ever rendered. --}}
@php
    $isAdd = $mode === 'add';
    $own = old('_modal') === $formName;
    $passwordError = $own ? $errors->first('password') : '';
@endphp
<div class="row gx-3 user-form-fields" data-user-fields data-self-id="{{ auth()->id() }}">
  <div class="col-md-6"><x-form.input name="name" label="Full name" required maxlength="150" /></div>
  <div class="col-md-6"><x-form.input name="email" label="Email" type="email" required maxlength="150" autocomplete="email" /></div>
  <div class="col-md-6"><x-form.input name="phone" label="Phone" maxlength="30" autocomplete="tel" /></div>
  <div class="col-md-6"><x-form.input name="username" label="Username" maxlength="100" autocomplete="username" /></div>
  <div class="col-md-6"><x-form.select name="role" label="Role" required :options="$roleOptions" default="CASHIER" /></div>
  <div class="col-md-6" data-branch-field>
    <x-form.select name="branch_id" label="Assigned Branch" required :options="['' => 'Select active branch'] + $branchOptions"
      help="Only active branches can be assigned to staff." />
  </div>
  <div class="col-md-6">
    @if ($isAdd)
      <x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']" default="Active" />
    @else
      <x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']"
        :default="$failedUser?->status->value ?? 'Active'" :display-only="true"
        help="Use the Activate/Deactivate action to change account status safely." />
    @endif
  </div>
  <div class="col-md-6">
    <div class="mb-3">
      <label class="form-label" for="{{ $formName }}-password">{{ $isAdd ? 'Initial password' : 'New password' }}@if ($isAdd) <span class="required-mark">*</span>@endif</label>
      <div class="input-group">
        <input class="form-control @if ($passwordError !== '') is-invalid @endif" id="{{ $formName }}-password" name="password" type="password" autocomplete="new-password">
        <button class="btn btn-outline-primary" type="button" data-user-password-toggle aria-label="Show password"><i data-lucide="eye" aria-hidden="true"></i></button>
      </div>
      @if ($isAdd)
        <div class="form-text">The user signs in with this password. Share it with them privately.</div>
      @else
        <div class="form-text" data-password-help>Leave blank to keep the current password.</div>
        <div class="form-text" data-password-self hidden>Change your own password from your <a href="{{ route('profile.edit') }}#profileSecurity">Profile page</a>.</div>
      @endif
      <div class="invalid-feedback d-block" data-error-for="password">{{ $passwordError }}</div>
    </div>
  </div>
</div>
