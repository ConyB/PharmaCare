{{--
  A button that asks for confirmation, then submits a POST/PATCH form (activate, deactivate and similar).
  The question uses the shell's confirmAction() dialog. The button disables itself after confirming.
  <x-confirm-form :action="route('categories.toggle', $category)" method="PATCH" title="Deactivate Category?"
      message="It will no longer be available for new medicines." confirm-label="Deactivate" class="btn btn-danger" label="Deactivate Dairy">
    <i data-lucide="circle-pause" aria-hidden="true"></i>
  </x-confirm-form>
--}}
@props(['action', 'method' => 'POST', 'title', 'message', 'confirmLabel' => 'Confirm', 'label' => null])
<form method="POST" action="{{ $action }}" class="d-inline" data-confirm-form data-confirm-title="{{ $title }}" data-confirm-message="{{ $message }}" data-confirm-label="{{ $confirmLabel }}">
  @csrf
  @if (strtoupper($method) !== 'POST') @method($method) @endif
  <button type="button" data-confirm-trigger @if ($label) aria-label="{{ $label }}" title="{{ $label }}" @endif {{ $attributes }}>{{ $slot }}</button>
</form>
