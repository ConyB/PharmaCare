{{-- One medicine item of the prescription form (the frozen itemRow()). $index: the row number (or __INDEX__ in the template that
     prescription-form.js copies). $row: the values as text. $label: the selected medicine's option text, if any. A bad cell
     gets a red border; Medicine and Quantity also show their message under the field (the one summary line is under the
     items). The select holds only its selected option here: prescription-form.js fills in the medicine list once for all
     rows, so the page does not repeat every option for every row. --}}
@php
    $cell = fn (string $field): string => $errors->first('items.'.$index.'.'.$field);
    $id = fn (string $field): string => 'items-'.$index.'-'.$field;
@endphp
<div class="prescription-item-editor" data-prescription-item>
  <div>
    <label class="form-label" for="{{ $id('medicine_id') }}">Medicine <span class="required-mark">*</span></label>
    <select class="form-select @if ($cell('medicine_id') !== '') is-invalid @endif" id="{{ $id('medicine_id') }}" name="items[{{ $index }}][medicine_id]" data-medicine-select>
      <option value="">Select medicine</option>
      @if ($row['medicine_id'] !== '' && $label !== null)
        <option value="{{ $row['medicine_id'] }}" selected>{{ $label }}</option>
      @endif
    </select>
    <div class="invalid-feedback">{{ $cell('medicine_id') }}</div>
  </div>
  <div>
    <label class="form-label" for="{{ $id('quantity') }}">Quantity <span class="required-mark">*</span></label>
    <input class="form-control @if ($cell('quantity') !== '') is-invalid @endif" id="{{ $id('quantity') }}" name="items[{{ $index }}][quantity]" type="number" min="1" max="{{ \App\Support\PrescriptionFieldRules::MAX_QUANTITY }}" step="1" inputmode="numeric" value="{{ $row['quantity'] }}" autocomplete="off">
    <div class="invalid-feedback">{{ $cell('quantity') }}</div>
  </div>
  <div>
    <label class="form-label" for="{{ $id('dosage_instructions') }}">Dosage Instructions</label>
    <input class="form-control @if ($cell('dosage_instructions') !== '') is-invalid @endif" id="{{ $id('dosage_instructions') }}" name="items[{{ $index }}][dosage_instructions]" maxlength="255" value="{{ $row['dosage_instructions'] }}" placeholder="e.g. one tablet twice daily" autocomplete="off">
  </div>
  <div>
    <label class="form-label" for="{{ $id('duration') }}">Duration</label>
    <input class="form-control @if ($cell('duration') !== '') is-invalid @endif" id="{{ $id('duration') }}" name="items[{{ $index }}][duration]" maxlength="100" value="{{ $row['duration'] }}" placeholder="e.g. 5 days" autocomplete="off">
  </div>
  <div class="prescription-item-notes">
    <label class="form-label" for="{{ $id('notes') }}">Notes</label>
    <input class="form-control @if ($cell('notes') !== '') is-invalid @endif" id="{{ $id('notes') }}" name="items[{{ $index }}][notes]" maxlength="1000" value="{{ $row['notes'] }}" autocomplete="off">
  </div>
  <button class="btn btn-outline-danger prescription-remove-item" type="button" data-prescription-remove-item aria-label="Remove medicine item"><i data-lucide="trash-2" aria-hidden="true"></i><span>Remove</span></button>
</div>
