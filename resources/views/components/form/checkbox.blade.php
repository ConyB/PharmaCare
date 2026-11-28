{{--
  A tick box. It submits "1" when ticked and nothing when not, so the server must treat "absent" as "not ticked".
  <x-form.checkbox name="is_main" label="Designate as Main Branch" help="Choosing this transfers it." />

  Optional lock: with `lockable`, the box is shown ticked and disabled (so it is not submitted) when the record
  being edited has that value true. The row's values supply it (forms.js); on a failed edit pass `:locked="..."`
  from the record so the reopened modal matches it. A box that is NOT locked keeps what the user ticked after a
  failed submit, and Add always starts from `default`.
  `help` is shown while the box is editable, `locked-help` while it is locked.
--}}
@aware(['form' => null])
@props(['name', 'label', 'default' => false, 'lockable' => false, 'locked' => false, 'help' => null, 'lockedHelp' => null])
@php
    $failed = $form !== null && old('_modal') === $form;
    $locked = $lockable && $locked;
    // A failed submit sends nothing for an unticked box, so "this modal failed and name is absent" means unticked.
    $checked = $locked || ($failed ? old($name) !== null : (bool) $default);
    $id = ($form ? $form.'-' : '').$name;
@endphp
<div {{ $attributes->class(['form-check']) }}>
  <input class="form-check-input" type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" data-default="{{ $default ? '1' : '' }}" @checked($checked) @disabled($locked) @if ($lockable) data-lock-when-record-true @endif>
  <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
  @if ($help)<small data-help-unlocked {{ $locked ? 'hidden' : '' }}>{{ $help }}</small>@endif
  @if ($lockedHelp)<small data-help-locked {{ $locked ? '' : 'hidden' }}>{{ $lockedHelp }}</small>@endif
</div>
