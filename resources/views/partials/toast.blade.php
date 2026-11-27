{{-- The one toast partial. Controllers flash `toast` = ['type' => 'success|error|warning|info', 'message' => '...'].
     When a modal form (<x-form-modal>, which posts `_modal`) fails validation, this partial also shows the one
     "Please correct the highlighted fields." error toast, so controllers and Form Requests need no extra code.
     The sign-in pages post no `_modal`, so they keep their own inline errors. --}}
<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="true"></div>
@php
    $toast = session('toast');
    if (! $toast && $errors->any() && old('_modal')) {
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
