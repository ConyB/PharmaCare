/* CSV import modal helper (the <x-csv-import-modal> component).
   - choosing a file submits the upload form at once, after a quick size / extension check
   - the server redirects back and the modal reopens by itself with the preview (data-reopen)
   - "Import CSV" always opens with an empty file picker
   The server checks everything again; nothing here decides anything. It only saves a round trip. */
(() => {
  const bootstrap = window.bootstrap;
  const modal = document.querySelector('[data-csv-modal]');
  if (!modal) return;

  const maxBytes = 2 * 1024 * 1024;
  const form = modal.querySelector('[data-csv-upload]');
  const input = form.querySelector('input[type="file"]');
  const result = modal.querySelector('[data-csv-result]');

  function showMessage(message) {
    const alert = document.createElement('div');
    alert.className = 'alert alert-danger py-2 mb-0';
    alert.setAttribute('role', 'alert');
    alert.textContent = message;
    result.replaceChildren(alert);
  }

  input.addEventListener('change', () => {
    const file = input.files[0];
    if (!file) return;
    if (!/\.csv$/i.test(file.name)) { showMessage('Choose a .csv file.'); input.value = ''; return; }
    if (file.size > maxBytes) { showMessage('CSV file must be 2 MB or smaller.'); input.value = ''; return; }
    input.disabled = true;
    result.replaceChildren();
    form.submit();
  });

  document.addEventListener('click', event => {
    if (!event.target.closest('[data-csv-open]')) return;
    // A fresh start: an older preview or message is cleared, and its Import button cannot be used.
    result.replaceChildren();
    input.value = '';
    input.disabled = false;
    modal.querySelectorAll('[data-csv-import-button]').forEach(button => { button.disabled = true; });
    bootstrap.Modal.getOrCreateInstance(modal).show();
  });

  if (modal.hasAttribute('data-reopen')) bootstrap.Modal.getOrCreateInstance(modal).show();

  // Coming back with the browser Back button must not leave the picker locked.
  window.addEventListener('pageshow', event => { if (event.persisted) input.disabled = false; });
})();
