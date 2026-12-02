{{--
  Drop-down field. `options` is value => label. Same behaviour as <x-form.input>.
  <x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']" default="Active" />
  A display-only field (:display-only="true") is shown but never submitted (it is disabled): it always shows the
  record being edited, never old input. Edit modals fill it from the row's values; on a failed edit the server
  passes the record's value as `default`, so the reopened modal still matches the record.
  Optional :option-data gives options data-* attributes for a page script (values escaped; keys are written by the code,
  never by a user): :option-data="[$batch->id => ['remaining' => 12, 'expired' => 1]]" gives data-remaining="12" data-expired="1".
--}}
@aware(['form' => null])
@props(['name', 'label', 'options', 'default' => '', 'required' => false, 'help' => null, 'displayOnly' => false, 'optionData' => []])
@php
    $own = $form === null || old('_modal') === $form;
    $value = $own && ! $displayOnly ? old($name, $default) : $default;
    // A hand-made request can flash an array as old input, and casting an array to text is a server error: no option
    // is selected then (the validation message is still shown). The guard comes before the (string) cast.
    $value = (string) (is_scalar($value) ? $value : '');
    $error = $own ? $errors->first($name) : '';
    $id = ($form ? $form.'-' : '').$name;
@endphp
<div class="mb-3">
  <label class="form-label" for="{{ $id }}">{{ $label }}@if ($required) <span class="required-mark">*</span>@endif</label>
  <select {{ $attributes->class(['form-select', 'is-invalid' => $error !== '']) }} id="{{ $id }}" name="{{ $name }}" data-default="{{ $default }}" @if ($displayOnly) disabled data-display-only @endif>
    @foreach ($options as $optionValue => $optionLabel)
      <option value="{{ $optionValue }}" @selected((string) $optionValue === $value)@foreach ($optionData[$optionValue] ?? [] as $dataKey => $dataValue) data-{{ $dataKey }}="{{ $dataValue }}"@endforeach>{{ $optionLabel }}</option>
    @endforeach
  </select>
  <div class="invalid-feedback" data-error-for="{{ $name }}">{{ $error }}</div>
  @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
