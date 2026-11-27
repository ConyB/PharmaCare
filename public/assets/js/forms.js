/* Shared form behaviour for the Blade components:
   - <x-modal-button> opens a <x-form-modal> (Add with defaults, Edit with the row's values)
   - a modal whose form failed validation reopens by itself with its errors and old input
   - double-submit protection on modal forms
   - <x-confirm-form> asks first through confirmAction(), then submits
   - filter selects marked data-auto-submit submit their form when changed
   It holds no data and never builds a URL: form actions come from the server-rendered markup. */
(() => {
  const ui = window.PharmaCareComponents;
  const bootstrap = window.bootstrap;
  const hiddenNames = ['_token', '_method', '_modal', '_record'];

  const fieldsOf = form => [...form.elements].filter(field => field.name && !hiddenNames.includes(field.name) && !['submit', 'button'].includes(field.type));
  const feedbackFor = (form, name) => [...form.querySelectorAll('[data-error-for]')].find(node => node.dataset.errorFor === name);

  function clearErrors(form) {
    form.querySelectorAll('.is-invalid').forEach(field => field.classList.remove('is-invalid'));
    form.querySelectorAll('.invalid-feedback').forEach(node => { node.textContent = ''; });
  }

  // Values are set as field values, never as HTML. A missing value falls back to the field default.
  function setValues(form, values) {
    fieldsOf(form).forEach(field => {
      const own = values && Object.hasOwn(values, field.name) && values[field.name] !== null;
      field.value = own ? String(values[field.name]) : (field.dataset.default ?? '');
    });
  }

  function takeSnapshot(modal) {
    const form = modal.querySelector('form');
    const values = {};
    const errors = {};
    fieldsOf(form).forEach(field => {
      values[field.name] = field.value;
      if (field.classList.contains('is-invalid')) errors[field.name] = feedbackFor(form, field.name)?.textContent ?? '';
    });
    return { values, errors, record: modal.dataset.failedRecord, action: form.getAttribute('action') };
  }

  function restoreSnapshot(modal, snapshot) {
    const form = modal.querySelector('form');
    clearErrors(form);
    setValues(form, snapshot.values);
    Object.entries(snapshot.errors).forEach(([name, message]) => {
      form.elements[name]?.classList.add('is-invalid');
      const node = feedbackFor(form, name);
      if (node) node.textContent = message;
    });
    form.setAttribute('action', snapshot.action);
    if (form.elements._record) form.elements._record.value = snapshot.record ?? '';
  }

  // What the server rendered when the page loaded: only a failed modal has one.
  const snapshots = new Map();
  document.querySelectorAll('[data-form-modal][data-reopen]').forEach(modal => snapshots.set(modal, takeSnapshot(modal)));

  document.addEventListener('click', event => {
    const opener = event.target.closest('[data-modal-open]');
    if (!opener) return;
    const modal = document.getElementById(opener.dataset.modalOpen);
    if (!modal) return;
    const form = modal.querySelector('form');
    const recordId = opener.dataset.recordId;
    const snapshot = snapshots.get(modal);

    if (recordId === undefined) {
      // Add always starts clean, even after a failed submit.
      clearErrors(form);
      setValues(form, null);
    } else if (snapshot && snapshot.record === recordId) {
      // The record that failed keeps its old input and errors.
      restoreSnapshot(modal, snapshot);
    } else {
      // Any other record shows its own values and no errors.
      let values = {};
      try { values = JSON.parse(opener.dataset.values || '{}'); } catch (error) { values = {}; }
      clearErrors(form);
      setValues(form, values);
      if (opener.dataset.action) form.setAttribute('action', opener.dataset.action);
      if (form.elements._record) form.elements._record.value = recordId;
    }
    bootstrap.Modal.getOrCreateInstance(modal).show();
  });

  document.addEventListener('shown.bs.modal', event => {
    const modal = event.target;
    if (!modal.matches('[data-form-modal]')) return;
    modal.querySelector('.is-invalid, input:not([type=hidden]), select, textarea')?.focus();
  });

  document.querySelectorAll('[data-form-modal][data-reopen]').forEach(modal => bootstrap.Modal.getOrCreateInstance(modal).show());

  // Double-submit protection: the second submit of the same form is ignored.
  document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.matches('[data-once]')) return;
    if (form.dataset.submitting) { event.preventDefault(); return; }
    form.dataset.submitting = 'true';
    const button = form.querySelector('[type="submit"]');
    if (button) {
      button.dataset.label = button.textContent;
      button.disabled = true;
      button.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Saving...';
    }
  });
  // Coming back with the browser Back button must not leave the form locked.
  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    document.querySelectorAll('[data-confirm-trigger]').forEach(trigger => { trigger.disabled = false; });
    document.querySelectorAll('[data-once][data-submitting]').forEach(form => {
      delete form.dataset.submitting;
      const button = form.querySelector('[type="submit"]');
      if (button) { button.disabled = false; button.textContent = button.dataset.label ?? 'Save'; }
    });
  });

  document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-confirm-trigger]');
    if (!trigger) return;
    const form = trigger.closest('[data-confirm-form]');
    ui.confirmAction({
      title: form.dataset.confirmTitle,
      message: form.dataset.confirmMessage,
      confirmLabel: form.dataset.confirmLabel,
      onConfirm: () => { trigger.disabled = true; form.submit(); }
    });
  });

  document.addEventListener('change', event => {
    if (event.target.matches('[data-auto-submit]')) event.target.form.submit();
  });
})();
