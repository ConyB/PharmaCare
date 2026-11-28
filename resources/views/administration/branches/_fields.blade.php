{{-- The Add / Edit Branch fields, inside <x-form-modal>. $failedBranch is the saved record when this is the Edit modal
     reopened after a failed save (its status and main lock come from the record), otherwise null. --}}
<div class="row">
  <div class="col-md-6"><x-form.input name="name" label="Name" required maxlength="150" /></div>
  <div class="col-md-6"><x-form.input name="code" label="Code" required maxlength="20" class="text-uppercase" /></div>
  <div class="col-md-6"><x-form.input name="phone" label="Phone" maxlength="30" /></div>
  <div class="col-md-6"><x-form.input name="email" label="Email" type="email" maxlength="150" /></div>
  <div class="col-12"><x-form.textarea name="address" label="Address" required maxlength="500" rows="2" /></div>
  <div class="col-md-6">
    <x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']"
      :default="$failedBranch?->status->value ?? 'Active'" :display-only="true"
      help="Use the Activate/Deactivate action to change operational status safely." />
  </div>
  <div class="col-md-6 d-flex align-items-start mb-3">
    <x-form.checkbox name="is_main" label="Designate as Main Branch" class="branch-main-check" lockable
      :locked="$failedBranch?->is_main ?? false"
      help="Choosing this transfers the designation from the current Main Branch."
      locked-help="Choose another active branch to transfer this designation." />
  </div>
</div>
