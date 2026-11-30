{{-- The Add / Edit Supplier fields, inside <x-form-modal size="lg">. `gx-3` (not `g-3`) gives the frozen 1rem gap between
     the two columns; the fields add their own bottom margin, so a vertical gutter here would double it. --}}
<div class="row gx-3">
  <div class="col-md-6"><x-form.input name="name" label="Supplier Name" required maxlength="180" /></div>
  <div class="col-md-6"><x-form.input name="contact_person" label="Contact Person" maxlength="150" /></div>
  <div class="col-md-6"><x-form.input name="phone" label="Phone" maxlength="30" inputmode="tel" /></div>
  <div class="col-md-6"><x-form.input name="email" label="Email" maxlength="150" inputmode="email" /></div>
  <div class="col-12"><x-form.textarea name="address" label="Address" rows="2" /></div>
  <div class="col-12"><x-form.textarea name="notes" label="Notes" rows="2" /></div>
  <div class="col-md-6 supplier-form-end"><x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']" default="Active" /></div>
</div>
