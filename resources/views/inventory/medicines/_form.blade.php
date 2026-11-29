{{-- The Add / Edit Medicine form (a full page, not a modal). $medicine is null when adding. $categories: the Active categories,
     plus the medicine's current category even if it is now inactive. The form posts a hidden _page_form so a failed save shows
     the shared "Please correct the highlighted fields." toast, and keeps the typed values (old input).
     Only an Administrator sets a status; for a Pharmacist it is shown but never sent (the server ignores it anyway). --}}
@php
    $edit = $medicine !== null;
    $hasCategories = $categories->isNotEmpty();
    $categoryOptions = ['' => 'Select active category'];
    foreach ($categories as $category) {
        $categoryOptions[$category->id] = $category->name.($category->status === \App\Enums\RecordStatus::Inactive ? ' (Inactive — current assignment)' : '');
    }
    $listOptions = fn (array $values, string $placeholder) => ['' => $placeholder] + array_combine($values, $values);
    $isAdministrator = auth()->user()->isAdministrator();
@endphp
<form method="POST" action="{{ $edit ? route('medicines.update', $medicine) : route('medicines.store') }}" data-once novalidate>
  @csrf
  @if ($edit) @method('PUT') @endif
  <input type="hidden" name="_page_form" value="medicine">

  <article class="app-card medicine-form-section">
    <h2>Basic Information</h2>
    <div class="medicine-form-grid">
      <x-form.input name="name" label="Medicine Name" required maxlength="180" :default="$medicine?->name ?? ''" />
      <x-form.input name="generic_name" label="Generic Name" maxlength="180" :default="$medicine?->generic_name ?? ''" />
      <div class="full-span">
        @if ($hasCategories)
          <x-form.select name="medicine_category_id" label="Category" required :options="$categoryOptions" :default="(string) ($medicine?->medicine_category_id ?? '')" />
        @else
          <label class="form-label">Category <span class="required-mark">*</span></label>
          <p class="medicine-help mb-0">No active medicine categories are available.</p>
        @endif
      </div>
    </div>
  </article>

  <article class="app-card medicine-form-section">
    <h2>Dosage Information</h2>
    <div class="medicine-form-grid">
      <x-form.select name="dosage_form" label="Dosage Form" required :options="$listOptions(\App\Support\MedicineFieldRules::DOSAGE_FORMS, 'Select dosage form')" :default="$medicine?->dosage_form ?? ''" />
      <x-form.input name="strength" label="Strength" required maxlength="80" placeholder="e.g. 500 mg" :default="$medicine?->strength ?? ''" />
      <x-form.select name="unit" label="Unit" required :options="$listOptions(\App\Support\MedicineFieldRules::UNITS, 'Select unit')" :default="$medicine?->unit ?? ''" />
    </div>
  </article>

  <article class="app-card medicine-form-section">
    <h2>Commercial Information</h2>
    <div class="medicine-form-grid">
      {{-- 25000.00 is shown as 25000; real cents stay (25000.50). --}}
      <x-form.input name="selling_price" label="Selling Price" required type="number" min="0" step="1" :default="$medicine ? \App\Support\Money::plain($medicine->selling_price) : ''" />
      <x-form.input name="reorder_level" label="Reorder Level" required type="number" min="0" step="1" :default="$medicine ? (string) $medicine->reorder_level : ''" />
    </div>
  </article>

  <article class="app-card medicine-form-section">
    <h2>Additional Information</h2>
    <div class="medicine-form-grid">
      <div class="full-span">
        <x-form.textarea name="description" label="Description" maxlength="500" rows="4" :default="$medicine?->description ?? ''" />
      </div>
      @if ($isAdministrator)
        <x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']" :default="$medicine?->status->value ?? 'Active'" />
      @else
        <div class="mb-3">
          <label class="form-label" for="medicineStatusDisplay">Status</label>
          <input class="form-control" id="medicineStatusDisplay" value="{{ $medicine?->status->value ?? 'Active' }}" readonly>
          <div class="medicine-help">Medicine status is managed by an Administrator.</div>
        </div>
      @endif
    </div>
  </article>

  <div class="medicine-form-actions">
    <a class="btn btn-secondary" href="{{ route('medicines.index') }}">Cancel</a>
    <button class="btn btn-primary" type="submit" @disabled(! $hasCategories)><i data-lucide="save" aria-hidden="true"></i>{{ $edit ? 'Save Changes' : 'Add Medicine' }}</button>
  </div>
</form>
