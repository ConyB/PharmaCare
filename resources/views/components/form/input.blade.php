{{--
  Text-like field with label, old input and inline error. Inside <x-form-modal> the error and old input
  show only when THAT modal failed, so other forms on the page stay clean. On a plain page form leave out the modal.
  <x-form.input name="name" label="Category Name" required maxlength="120" />
  `default` is the starting value for Add; Edit modals get their values from the row's button instead.
  autocomplete is "off" unless a form says otherwise: <x-form.input name="phone" label="Phone" autocomplete="tel" />
--}}
@aware(['form' => null])
@props(['name', 'label', 'default' => '', 'type' => 'text', 'required' => false, 'maxlength' => null, 'help' => null, 'autocomplete' => 'off'])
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
  <input {{ $attributes->class(['form-control', 'is-invalid' => $error !== ''])->merge(['type' => $type]) }} id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" data-default="{{ $default }}" @if ($maxlength) maxlength="{{ $maxlength }}" @endif autocomplete="{{ $autocomplete }}">
  <div class="invalid-feedback" data-error-for="{{ $name }}">{{ $error }}</div>
  @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
