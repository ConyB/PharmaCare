/* Suppliers page helper: the Supplier Details modal.
   Details data comes from the server-rendered row (data-supplier-details); text is set with textContent, never as HTML.
   The phone and email links are built here from those values. Nothing here decides anything; the server enforces every rule. */
(() => {
  const bootstrap = window.bootstrap;
  const modal = document.getElementById('supplier-details');
  if (!modal) return;

  const slot = key => modal.querySelector(`[data-detail="${key}"]`);
  const text = (key, value) => { slot(key).textContent = value || '—'; };

  // tel: is the phone as saved with spaces (including non-breaking ones) and hyphens removed; a leading + stays.
  // mailto: is the address percent-encoded with the "@" kept, so a "?" or "#" in it cannot add mail headers.
  function link(key, value, href) {
    if (!value) { text(key, ''); return; }
    const anchor = document.createElement('a');
    anchor.href = href;
    anchor.textContent = value;
    slot(key).replaceChildren(anchor);
  }

  function fill(supplier) {
    text('name', supplier.name);
    text('contact_person', supplier.contact_person);
    link('phone', supplier.phone, `tel:${(supplier.phone || '').replace(/[\s-]/g, '')}`);
    link('email', supplier.email, `mailto:${encodeURIComponent(supplier.email || '').replace(/%40/g, '@')}`);
    text('address', supplier.address);
    text('notes', supplier.notes);
    const badge = document.createElement('span');
    badge.className = `badge-status ${supplier.status === 'Active' ? 'success' : 'neutral'}`;
    const icon = document.createElement('i');
    icon.setAttribute('data-lucide', supplier.status === 'Active' ? 'circle-check' : 'circle-pause');
    icon.setAttribute('aria-hidden', 'true');
    badge.append(icon, supplier.status);
    slot('status').replaceChildren(badge);
    text('created', supplier.created);
    text('updated', supplier.updated);
    modal.dataset.supplierId = supplier.id;
    window.PharmaCareComponents?.refreshIcons?.(modal);
  }

  document.addEventListener('click', event => {
    const view = event.target.closest('[data-supplier-details]');
    if (!view) return;
    let supplier;
    try { supplier = JSON.parse(view.dataset.supplierDetails); } catch (error) { return; }
    fill(supplier);
    bootstrap.Modal.getOrCreateInstance(modal).show();
  });

  // Edit Supplier: close Details, then press that row's own Edit button, so forms.js opens the edit modal as usual.
  modal.querySelector('[data-supplier-detail-edit]')?.addEventListener('click', () => {
    const id = modal.dataset.supplierId;
    modal.addEventListener('hidden.bs.modal', () => {
      document.querySelector(`[data-modal-open="supplier-edit"][data-record-id="${CSS.escape(id)}"]`)?.click();
    }, { once: true });
    bootstrap.Modal.getOrCreateInstance(modal).hide();
  });
})();
