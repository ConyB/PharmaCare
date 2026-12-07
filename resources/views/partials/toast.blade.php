{{-- The one toast partial. Controllers flash `toast` = ['type' => 'success|error|warning|info', 'message' => '...'].
     When a modal form (<x-form-modal>, which posts `_modal`) fails validation, this partial also shows the one
     "Please correct the highlighted fields." error toast, so controllers and Form Requests need no extra code.
     A full-page form (Medicines) does the same by posting a hidden `_page_form` field.
     The errors may be in ANY error bag: My Profile's password form (L18) puts its errors in its own bag
     (`updatePassword`), which `$errors->any()` alone would not see (it only looks at the default bag). Every other
     form uses the default bag, so for them nothing changed.
     The sign-in pages post neither, so they keep their own inline errors. --}}
<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="true"></div>
@php
    $toast = session('toast');
    $anyErrors = collect($errors->getBags())->contains(fn ($bag) => $bag->any());
    if (! $toast && $anyErrors && (old('_modal') || old('_page_form'))) {
        $toast = ['type' => 'error', 'message' => 'Please correct the highlighted fields.'];
    }
@endphp
@if ($toast)
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      window.PharmaCareComponents.showToast(@js(in_array($toast['type'] ?? 'info', ['success', 'error', 'warning', 'info'], true) ? $toast['type'] : 'info'), @js((string) ($toast['message'] ?? '')));
    });
  </script>
@endif
