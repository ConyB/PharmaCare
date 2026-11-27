{{-- The one toast partial. Controllers flash `toast` = ['type' => 'success|error|warning|info', 'message' => '...']. --}}
<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="true"></div>
@if (session('toast'))
  @php($toast = session('toast'))
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      window.PharmaCareComponents.showToast(@js(in_array($toast['type'] ?? 'info', ['success', 'error', 'warning', 'info'], true) ? $toast['type'] : 'info'), @js((string) ($toast['message'] ?? '')));
    });
  </script>
@endif
