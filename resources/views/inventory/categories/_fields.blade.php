{{-- The Add / Edit Category fields, inside <x-form-modal>. --}}
<x-form.input name="name" label="Category Name" required maxlength="120" />
<x-form.textarea name="description" label="Description" maxlength="500" rows="3" />
<x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']" default="Active" />
