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

  // Purchase history of the working branch. The figures and rows come from the server (SupplierPurchaseHistory); every
  // value is set with textContent, and the links are the server's own purchase addresses.
  function fillHistory(purchases) {
    const part = name => modal.querySelector(`[data-history-${name}]`);
    const history = purchases || { count: 0, total: null, last_date: null, rows: [], branch: null, shown: 10 };

    part('scope').textContent = history.branch ? `Purchases in ${history.branch}.` : 'Choose an active branch to see purchases.';
    part('total').textContent = history.total || '—';
    part('last').textContent = history.last_date || '—';

    const empty = part('empty');
    const table = part('table');
    const more = part('more');
    const body = part('rows');
    body.replaceChildren();

    empty.hidden = history.rows.length > 0;
    empty.textContent = history.branch ? `No purchases recorded for this supplier in ${history.branch} yet.` : '';
    table.hidden = history.rows.length === 0;
    more.hidden = history.count <= history.rows.length;
    more.textContent = `Showing the latest ${history.rows.length} of ${history.count} purchases.`;

    history.rows.forEach(row => {
      const tr = document.createElement('tr');
      const reference = document.createElement('td');
      const link = document.createElement('a');
      link.href = row.url;
      link.textContent = row.reference;
      reference.append(link);
      const date = document.createElement('td');
      date.textContent = row.date;
      const amount = document.createElement('td');
      amount.className = 'numeric';
      amount.textContent = row.amount;
      const status = document.createElement('td');
      const badge = document.createElement('span');
      badge.className = `badge-status ${['success', 'danger', 'info'].includes(row.status_class) ? row.status_class : 'neutral'}`;
      badge.textContent = row.status;
      status.append(badge);
      tr.append(reference, date, amount, status);
      body.append(tr);
    });
  }

  function fill(supplier) {
    fillHistory(supplier.purchases);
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
