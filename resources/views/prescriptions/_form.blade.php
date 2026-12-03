{{-- The Add / Edit Prescription form (a full page, the frozen form()). $prescription is null when adding. $branch: the working
     branch (shown in the header; a prescription keeps the branch it was recorded in). $customers / $medicines: the Active ones
     plus the prescription's current ones. $rows: the item rows to show. $token (adding) or $fingerprint (editing): what the
     form was opened with. Hidden markers: _page_form (the shared error toast), the token or fingerprint, the branch the form
     showed (compared with the server's, never used), and form_complete as the LAST field, so a request cut off by PHP's
     max_input_vars is refused instead of saved with rows missing. --}}
@php
    $edit = $prescription !== null;
    // The markers keep what the form was opened with after a failed save, but only plain text is ever printed.
    $marker = fn (string $key, string $fallback): string => is_string(old($key)) ? old($key) : $fallback;
    $optionLabel = fn ($medicine): string => $medicine->name.($medicine->strength ? ' · '.$medicine->strength : '').($medicine->status !== \App\Enums\RecordStatus::Active ? ' (Inactive)' : '');
    $medicineLabel = fn (mixed $id): ?string => ($found = $medicines->firstWhere('id', (int) $id)) ? $optionLabel($found) : null;
    $customerOptions = ['' => 'No linked customer'];
    foreach ($customers->where('status', '!==', \App\Enums\RecordStatus::Active) as $current) {
        $customerOptions[$current->id] = $current->name.' (Inactive — current link)';
    }
    foreach ($customers->where('status', \App\Enums\RecordStatus::Active) as $active) {
        $customerOptions[$active->id] = $active->name;
    }
    $formError = $errors->first('form') ?: $errors->first('form_token') ?: $errors->first('form_fingerprint');
@endphp
@push('scripts')
  <script>window.PrescriptionMedicineOptions = @js($medicines->map(fn ($medicine) => ['id' => $medicine->id, 'label' => $optionLabel($medicine)])->values());</script>
  <script src="{{ asset('assets/js/prescription-form.js') }}"></script>
@endpush

<form id="prescriptionForm" method="POST" action="{{ $edit ? route('prescriptions.update', $prescription) : route('prescriptions.store') }}" data-once novalidate data-max-items="{{ $maxItems }}">
  @csrf
  @if ($edit) @method('PUT') @endif
  <input type="hidden" name="_page_form" value="prescription">
  @if ($edit)
    <input type="hidden" name="form_fingerprint" value="{{ $marker('form_fingerprint', $fingerprint) }}">
  @else
    <input type="hidden" name="form_token" value="{{ $marker('form_token', $token) }}">
    <input type="hidden" name="form_branch_id" value="{{ $branch->id }}">
  @endif

  @if ($formError)
    <div class="alert alert-danger mb-0" role="alert">{{ $formError }}</div>
  @endif

  <article class="app-card prescription-form-card">
    <h2>Prescription Information</h2>
    <div class="prescription-form-grid">
      <x-form.select name="customer_id" label="Customer / Patient" :options="$customerOptions" :default="(string) ($prescription?->customer_id ?? '')" help="A customer link is optional for prescription records." />
      <x-form.input name="prescriber_name" label="Prescriber Name" required maxlength="150" :default="$prescription?->prescriber_name ?? ''" />
      <x-form.input name="prescription_date" label="Prescription Date" required type="date" min="2000-01-01" :max="now()->toDateString()" :default="$prescription?->prescription_date->format('Y-m-d') ?? now()->toDateString()" />
      <div class="prescription-form-wide">
        <x-form.textarea name="notes" label="Notes" maxlength="1000" rows="3" :default="$prescription?->notes ?? ''" />
      </div>
    </div>
  </article>

  <article class="app-card prescription-form-card">
    <div class="prescription-items-heading">
      <div><h2>Prescription Items</h2><p>Add one or more prescribed medicines. Availability is reviewed again at dispensing.</p></div>
      <button class="btn btn-outline-primary" type="button" data-prescription-action="add-item"><i data-lucide="plus" aria-hidden="true"></i>Add Medicine</button>
    </div>
    <div id="prescriptionItems" class="prescription-item-editors">
      @foreach ($rows as $index => $row)
        @include('prescriptions._item-row', ['index' => $index, 'row' => $row, 'label' => $medicineLabel($row['medicine_id'])])
      @endforeach
    </div>
    <div class="invalid-feedback d-block" id="prescriptionItemsError">{{ $errors->first('items') }}</div>
  </article>

  <template id="prescriptionItemTemplate">
    @include('prescriptions._item-row', ['index' => '__INDEX__', 'row' => ['medicine_id' => '', 'quantity' => '', 'dosage_instructions' => '', 'duration' => '', 'notes' => ''], 'label' => null])
  </template>

  <div class="prescription-form-actions">
    <a class="btn btn-secondary" href="{{ $edit ? route('prescriptions.show', $prescription) : route('prescriptions.index') }}">Cancel</a>
    <button class="btn btn-primary" type="submit"><i data-lucide="save" aria-hidden="true"></i>{{ $edit ? 'Save Changes' : 'Save Prescription' }}</button>
  </div>

  {{-- Always the LAST field of the form. --}}
  <input type="hidden" name="form_complete" value="1">
</form>
