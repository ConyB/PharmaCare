{{--
  Drop-down field. `options` is value => label. Same behaviour as <x-form.input>.
  <x-form.select name="status" label="Status" :options="['Active' => 'Active', 'Inactive' => 'Inactive']" default="Active" />
--}}
@aware(['form' => null])
@props(['name', 'label', 'options', 'default' => '', 'required' => false, 'help' => null])
@php
    $own = $form === null || old('_modal') === $form;
    $value = (string) ($own ? old($name, $default) : $default);
    $error = $own ? $errors->first($name) : '';
    $id = ($form ? $form.'-' : '').$name;
@endphp
<div class="mb-3">
  <label class="form-label" for="{{ $id }}">{{ $label }}@if ($required) <span class="required-mark">*</span>@endif</label>
  <select {{ $attributes->class(['form-select', 'is-invalid' => $error !== '']) }} id="{{ $id }}" name="{{ $name }}" data-default="{{ $default }}">
    @foreach ($options as $optionValue => $optionLabel)
      <option value="{{ $optionValue }}" @selected((string) $optionValue === $value)>{{ $optionLabel }}</option>
    @endforeach
  </select>
  <div class="invalid-feedback" data-error-for="{{ $name }}">{{ $error }}</div>
  @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
