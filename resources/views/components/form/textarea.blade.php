{{--
  Multi-line field. Same behaviour as <x-form.input>.
  <x-form.textarea name="description" label="Description" maxlength="500" rows="3" />
--}}
@aware(['form' => null])
@props(['name', 'label', 'default' => '', 'required' => false, 'maxlength' => null, 'rows' => 3, 'help' => null])
@php
    $own = $form === null || old('_modal') === $form;
    $value = $own ? old($name, $default) : $default;
    // A hand-made request can flash an array as old input, and printing an array is a server error: show an empty field
    // (the validation message is still shown).
    $value = is_scalar($value) ? $value : '';
    $error = $own ? $errors->first($name) : '';
    $id = ($form ? $form.'-' : '').$name;
@endphp
<div class="mb-3">
  <label class="form-label" for="{{ $id }}">{{ $label }}@if ($required) <span class="required-mark">*</span>@endif</label>
  <textarea {{ $attributes->class(['form-control', 'is-invalid' => $error !== '']) }} id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" data-default="{{ $default }}" @if ($maxlength) maxlength="{{ $maxlength }}" @endif>{{ $value }}</textarea>
  <div class="invalid-feedback" data-error-for="{{ $name }}">{{ $error }}</div>
  @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
