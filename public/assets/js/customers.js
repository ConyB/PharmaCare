/* Customer master data, customer sales context, and role-aware maintenance. */
window.PharmaCareCustomers = (() => {
  const pageSize = 5;
  const filters = { query: '', status: 'all', page: 1 };
  let saving = false;

  const esc = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' })[char]);
  const money = value => `UGX ${Number(value || 0).toLocaleString('en-US')}`;
  const date = value => value ? new Intl.DateTimeFormat('en-UG', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(value)) : '—';
  const dateTime = value => value ? new Intl.DateTimeFormat('en-UG', { day: '2-digit', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(value)) : '—';
  const customerById = (state, id) => state.mockCustomers.find(customer => customer.id === Number(id));
  const canManage = state => ['ADMIN', 'PHARMACIST', 'CASHIER'].includes(state.currentRole);
  const canLifecycle = state => state.currentRole === 'ADMIN';
  const saleReference = sale => sale.reference || sale.saleReference || `Sale #${sale.id}`;
  const receiptForSale = (state, saleId) => state.mockReceipts.find(receipt => Number(receipt.saleId) === Number(saleId));
  const canViewSale = (state, sale) => state.currentRole === 'ADMIN' || (state.inBranch(sale) && (state.currentRole === 'PHARMACIST' || (state.currentRole === 'CASHIER' && Number(sale.userId) === Number(state.currentUser.id))));
  const customerSales = (state, customerId) => state.mockSales.filter(sale => Number(sale.customerId) === Number(customerId) && canViewSale(state, sale));
  const completedSales = (state, customerId) => customerSales(state, customerId).filter(sale => sale.status === 'Completed');
  const summary = (state, customerId) => {
    const completed = completedSales(state, customerId).sort((a, b) => new Date(b.soldAt || b.saleDate) - new Date(a.soldAt || a.saleDate));
    return { count: completed.length, total: completed.reduce((sum, sale) => sum + Number(sale.totalAmount || 0), 0), last: completed[0] || null };
  };
  const badge = status => `<span class="badge-status ${status === 'Active' ? 'success' : 'neutral'}"><i data-lucide="${status === 'Active' ? 'circle-check' : 'circle-pause'}" aria-hidden="true"></i>${esc(status)}</span>`;
  const empty = (icon, title, copy, action = '') => `<div class="empty-state"><span class="empty-state-icon"><i data-lucide="${icon}" aria-hidden="true"></i></span><h2>${title}</h2><p>${copy}</p>${action}</div>`;

  function filtered(state) {
    const term = filters.query.trim().toLocaleLowerCase();
    return [...state.mockCustomers].filter(customer => {
      const searchable = `${customer.name} ${customer.phone || ''} ${customer.email || ''}`.toLocaleLowerCase();
      return (!term || searchable.includes(term)) && (filters.status === 'all' || customer.status === filters.status);
    }).sort((a, b) => a.name.localeCompare(b.name));
  }

  function pageHeader(state) {
    return `<header class="customers-page-header"><div><nav class="breadcrumbs" aria-label="Breadcrumb"><span>Customers</span></nav><h1>Customers</h1><p>Maintain optional customer records for sales and prescription workflows.</p></div>${canManage(state) ? '<div class="csv-header-actions"><button class="btn btn-outline-primary" type="button" data-customer-import="open"><i data-lucide="upload" aria-hidden="true"></i>Import CSV</button><button class="btn btn-outline-primary" type="button" data-customer-import="download"><i data-lucide="download" aria-hidden="true"></i>Download Template</button><button class="btn btn-primary" type="button" data-customer-action="add"><i data-lucide="user-plus" aria-hidden="true"></i>Add Customer</button></div>' : ''}</header>`;
  }

  function filterBar() {
    const active = filters.query || filters.status !== 'all';
    return `<section class="filter-bar mb-3" aria-label="Customer filters"><div class="filter-control search-control"><label class="form-label" for="customerSearch">Search customers</label><div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input class="form-control" id="customerSearch" type="search" value="${esc(filters.query)}" placeholder="Search by name, phone, or email..." autocomplete="off"></div></div><div class="filter-control"><label class="form-label" for="customerStatusFilter">Status</label><select class="form-select" id="customerStatusFilter"><option value="all"${filters.status === 'all' ? ' selected' : ''}>All Statuses</option><option value="Active"${filters.status === 'Active' ? ' selected' : ''}>Active</option><option value="Inactive"${filters.status === 'Inactive' ? ' selected' : ''}>Inactive</option></select></div>${active ? '<button class="btn btn-outline-primary" type="button" data-customer-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button>' : ''}</section>`;
  }

  function pager(total, pageCount) {
    const start = total ? ((filters.page - 1) * pageSize) + 1 : 0;
    const end = Math.min(filters.page * pageSize, total);
    const pages = Array.from({ length: pageCount }, (_, index) => index + 1).map(number => `<li class="page-item${number === filters.page ? ' active' : ''}"><button class="page-link" type="button" data-customer-page="${number}"${number === filters.page ? ' aria-current="page"' : ''} aria-label="Page ${number}">${number}</button></li>`).join('');
    return `<div class="table-footer"><span>Showing ${start}–${end} of ${total} customer${total === 1 ? '' : 's'}</span><nav aria-label="Customers pagination"><ul class="pagination pagination-sm app-pagination"><li class="page-item${filters.page === 1 ? ' disabled' : ''}"><button class="page-link" type="button" data-customer-page="${filters.page - 1}"${filters.page === 1 ? ' disabled' : ''}>Previous</button></li>${pages}<li class="page-item${filters.page === pageCount ? ' disabled' : ''}"><button class="page-link" type="button" data-customer-page="${filters.page + 1}"${filters.page === pageCount ? ' disabled' : ''}>Next</button></li></ul></nav></div>`;
  }

  function actionButtons(state, customer) {
    const actions = [`<button class="btn btn-outline-primary customer-action" type="button" data-customer-action="view" data-customer-id="${customer.id}" aria-label="View ${esc(customer.name)}"><i data-lucide="eye" aria-hidden="true"></i><span>View</span></button>`];
    if (canManage(state)) actions.push(`<button class="btn btn-outline-primary customer-action" type="button" data-customer-action="edit" data-customer-id="${customer.id}" aria-label="Edit ${esc(customer.name)}"><i data-lucide="pencil" aria-hidden="true"></i><span>Edit</span></button>`);
    if (customerSales(state, customer.id).length) actions.push(`<button class="btn btn-outline-primary customer-action" type="button" data-customer-action="history" data-customer-id="${customer.id}" aria-label="View sales history for ${esc(customer.name)}"><i data-lucide="receipt-text" aria-hidden="true"></i><span>Sales</span></button>`);
    if (canLifecycle(state)) actions.push(`<button class="btn ${customer.status === 'Active' ? 'btn-danger' : 'btn-primary'} customer-action" type="button" data-customer-action="toggle" data-customer-id="${customer.id}" aria-label="${customer.status === 'Active' ? 'Deactivate' : 'Activate'} ${esc(customer.name)}"><i data-lucide="${customer.status === 'Active' ? 'circle-pause' : 'circle-play'}" aria-hidden="true"></i><span>${customer.status === 'Active' ? 'Deactivate' : 'Activate'}</span></button>`);
    return `<div class="customer-row-actions">${actions.join('')}</div>`;
  }

  function table(state, records) {
    if (!records.length) {
      const title = !state.mockCustomers.length ? 'No customers yet.' : filters.query ? 'No customers match your search.' : 'No customers match the selected filters.';
      const copy = !state.mockCustomers.length ? 'Add a customer when a sale or prescription needs a stored customer record.' : 'Try another search or reset the current filters.';
      return `<article class="app-card">${empty(!state.mockCustomers.length ? 'users-round' : 'search-x', title, copy, !state.mockCustomers.length && canManage(state) ? '<button class="btn btn-primary mt-3" type="button" data-customer-action="add"><i data-lucide="user-plus" aria-hidden="true"></i>Add Customer</button>' : '<button class="btn btn-outline-primary mt-3" type="button" data-customer-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button>')}</article>`;
    }
    const pages = Math.max(1, Math.ceil(records.length / pageSize));
    if (filters.page > pages) filters.page = pages;
    const rows = records.slice((filters.page - 1) * pageSize, filters.page * pageSize).map(customer => {
      const totals = summary(state, customer.id);
      return `<tr><td><strong class="customer-name">${esc(customer.name)}</strong><span class="customer-address">${esc(customer.address || 'No address recorded')}</span></td><td>${customer.phone ? `<a href="tel:${esc(customer.phone.replace(/[\s-]/g, ''))}">${esc(customer.phone)}</a>` : '—'}</td><td>${customer.email ? `<a href="mailto:${esc(customer.email)}">${esc(customer.email)}</a>` : '—'}</td><td class="numeric"><strong>${totals.count}</strong><span class="customer-spend">${money(totals.total)}</span></td><td>${totals.last ? `<strong>${esc(saleReference(totals.last))}</strong><span class="customer-address">${date(totals.last.soldAt || totals.last.saleDate)}</span>` : 'No completed sales'}</td><td>${badge(customer.status)}</td><td class="table-actions">${actionButtons(state, customer)}</td></tr>`;
    }).join('');
    return `<article class="app-card table-card customers-table"><div class="table-responsive"><table class="table app-table"><thead><tr><th>Customer</th><th>Phone</th><th>Email</th><th class="numeric">Purchases</th><th>Last Purchase</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>${rows}</tbody></table></div>${pager(records.length, pages)}</article>`;
  }

  function listing(state) {
    return `<section class="customers-page">${pageHeader(state)}${filterBar()}${table(state, filtered(state))}</section>`;
  }

  function field(label, value) { return `<div class="customer-detail-field"><dt>${label}</dt><dd>${value}</dd></div>`; }
  function customerDetails(state, id) {
    const customer = customerById(state, id);
    if (!customer) return `<section class="customers-page"><article class="app-card">${empty('user-round-x', 'Customer not found.', 'The requested customer record is unavailable.', '<button class="btn btn-secondary mt-3" type="button" data-customer-nav="index"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Customers</button>')}</article></section>`;
    const totals = summary(state, customer.id);
    const sales = customerSales(state, customer.id).sort((a, b) => new Date(b.soldAt || b.saleDate) - new Date(a.soldAt || a.saleDate));
    const prescriptions = state.currentRole === 'CASHIER' ? [] : state.mockPrescriptions.filter(prescription => Number(prescription.customerId) === customer.id);
    const actions = `<div class="customer-detail-actions"><button class="btn btn-secondary" type="button" data-customer-nav="index"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Customers</button>${canManage(state) ? `<button class="btn btn-primary" type="button" data-customer-nav="edit" data-customer-id="${customer.id}"><i data-lucide="pencil" aria-hidden="true"></i>Edit Customer</button>` : ''}</div>`;
    const salesRows = sales.length ? sales.map(sale => { const receipt = receiptForSale(state, sale.id); return `<tr><td><strong>${esc(saleReference(sale))}</strong></td><td>${dateTime(sale.soldAt || sale.saleDate)}</td><td class="numeric"><strong>${money(sale.totalAmount)}</strong></td><td>${sale.status === 'Completed' && receipt ? `<button class="btn btn-link customer-table-link" type="button" data-customer-receipt="${receipt.id}">${esc(receipt.reference || receipt.receiptNumber)}</button>` : '—'}</td><td class="table-actions"><button class="btn btn-outline-primary customer-action" type="button" data-customer-sale="${sale.id}"><i data-lucide="eye" aria-hidden="true"></i><span>View Sale</span></button></td></tr>`; }).join('') : `<tr><td colspan="5">${empty('receipt-text', 'No sales have been recorded for this customer yet.', 'Completed sales will appear here when available.')}</td></tr>`;
    const prescriptionSection = state.currentRole === 'CASHIER' ? '' : `<article class="app-card customer-detail-card"><div class="customer-section-heading"><div><h2>Prescription History</h2><p>Read-only prescription context for this customer.</p></div></div>${prescriptions.length ? `<div class="table-responsive"><table class="table app-table"><thead><tr><th>Prescription Reference</th><th>Date</th><th>Prescriber</th><th>Status</th></tr></thead><tbody>${prescriptions.map(item => `<tr><td><strong>${esc(item.prescriptionReference)}</strong></td><td>${date(item.prescriptionDate)}</td><td>${esc(item.prescriberName || '—')}</td><td>${esc(item.status || '—')}</td></tr>`).join('')}</tbody></table></div>` : '<p class="customer-empty-copy">No prescription records are linked to this customer.</p>'}</article>`;
    return `<section class="customers-page customer-details-page"><header class="customers-page-header"><div><nav class="breadcrumbs" aria-label="Breadcrumb"><span>Customers</span><i data-lucide="chevron-right" aria-hidden="true"></i><span aria-current="page">${esc(customer.name)}</span></nav><div class="customer-title-line"><h1>${esc(customer.name)}</h1>${badge(customer.status)}</div><p>Customer record and permitted sales context.</p></div>${actions}</header><div class="customer-summary-grid"><article class="app-card customer-stat"><span>Completed Purchases</span><strong>${totals.count}</strong><small>Permitted completed sales</small></article><article class="app-card customer-stat"><span>Total Spent</span><strong>${money(totals.total)}</strong><small>Completed sales only</small></article><article class="app-card customer-stat"><span>Last Purchase</span><strong>${totals.last ? date(totals.last.soldAt || totals.last.saleDate) : '—'}</strong><small>${totals.last ? esc(saleReference(totals.last)) : 'No completed sales'}</small></article></div><div class="customer-details-grid"><article class="app-card customer-detail-card"><div class="customer-section-heading"><div><h2>Customer Information</h2><p>Stored contact information.</p></div></div><dl class="customer-detail-list">${field('Name', esc(customer.name))}${field('Phone', customer.phone ? `<a href="tel:${esc(customer.phone.replace(/[\s-]/g, ''))}">${esc(customer.phone)}</a>` : '—')}${field('Email', customer.email ? `<a href="mailto:${esc(customer.email)}">${esc(customer.email)}</a>` : '—')}${field('Address', esc(customer.address || '—'))}${field('Notes', esc(customer.notes || '—'))}${field('Status', badge(customer.status))}</dl></article><article class="app-card customer-detail-card"><div class="customer-section-heading"><div><h2>Record Context</h2><p>Customer master-data lifecycle.</p></div></div><dl class="customer-detail-list">${field('Customer ID', `#${customer.id}`)}${field('Created', date(customer.createdAt))}${field('Last Updated', date(customer.updatedAt))}</dl></article></div><article class="app-card table-card customer-history-card"><div class="customer-section-heading"><div><h2>Sales History</h2><p>Completed and historical sales available to your role.</p></div><span>${sales.length} record${sales.length === 1 ? '' : 's'}</span></div><div class="table-responsive"><table class="table app-table"><thead><tr><th>Sale Reference</th><th>Date / Time</th><th class="numeric">Total</th><th>Receipt</th><th class="table-actions">Actions</th></tr></thead><tbody>${salesRows}</tbody></table></div></article>${prescriptionSection}</section>`;
  }

  function customerForm(state, route, id) {
    const editing = route === 'edit';
    const customer = editing ? customerById(state, id) : null;
    if (!canManage(state)) return `<section class="customers-page"><article class="app-card">${empty('shield-alert', 'Customer changes are unavailable.', 'Your role cannot manage customer records.', '<button class="btn btn-secondary mt-3" type="button" data-customer-nav="index">Back to Customers</button>')}</article></section>`;
    if (editing && !customer) return customerDetails(state, id);
    const notesField = state.currentRole === 'CASHIER' ? '' : `<div class="customer-form-wide"><label class="form-label" for="customerNotes">Notes</label><textarea class="form-control" id="customerNotes" name="notes" rows="4" maxlength="1000">${esc(customer?.notes || '')}</textarea><div class="invalid-feedback" data-error-for="notes"></div></div>`;
    return `<section class="customers-page customer-form-page"><header class="customers-page-header"><div><nav class="breadcrumbs" aria-label="Breadcrumb"><span>Customers</span><i data-lucide="chevron-right" aria-hidden="true"></i><span aria-current="page">${editing ? 'Edit Customer' : 'Add Customer'}</span></nav><h1>${editing ? 'Edit Customer' : 'Add Customer'}</h1><p>${editing ? 'Update the selected customer’s stored contact information.' : 'Create an optional customer record for sales and prescription workflows.'}</p></div><button class="btn btn-secondary" type="button" data-customer-nav="${editing ? 'details' : 'index'}"${editing ? ` data-customer-id="${customer.id}"` : ''}><i data-lucide="arrow-left" aria-hidden="true"></i>${editing ? 'Back to Customer' : 'Back to Customers'}</button></header><article class="app-card customer-form-card"><form id="customerForm" novalidate data-customer-id="${customer?.id || ''}"><div class="customer-form-grid"><div><label class="form-label" for="customerName">Customer Name <span class="required-mark">*</span></label><input class="form-control" id="customerName" name="name" maxlength="150" required value="${esc(customer?.name || '')}" autocomplete="name"><div class="invalid-feedback" data-error-for="name"></div></div><div><label class="form-label" for="customerPhone">Phone</label><input class="form-control" id="customerPhone" name="phone" maxlength="30" value="${esc(customer?.phone || '')}" inputmode="tel" autocomplete="tel"><div class="form-text">Optional contact number, up to 30 characters.</div><div class="invalid-feedback" data-error-for="phone"></div></div><div><label class="form-label" for="customerEmail">Email</label><input class="form-control" id="customerEmail" name="email" maxlength="150" value="${esc(customer?.email || '')}" inputmode="email" autocomplete="email"><div class="invalid-feedback" data-error-for="email"></div></div><div><label class="form-label" for="customerAddress">Address</label><textarea class="form-control" id="customerAddress" name="address" rows="3" maxlength="1000" autocomplete="street-address">${esc(customer?.address || '')}</textarea><div class="invalid-feedback" data-error-for="address"></div></div>${notesField}</div><div class="customer-form-actions"><button class="btn btn-secondary" type="button" data-customer-nav="${editing ? 'details' : 'index'}"${editing ? ` data-customer-id="${customer.id}"` : ''}>Cancel</button><button class="btn btn-primary" type="submit"><i data-lucide="${editing ? 'save' : 'user-plus'}" aria-hidden="true"></i>${editing ? 'Save Changes' : 'Add Customer'}</button></div></form></article></section>`;
  }

  function render(state, route = 'index', id) {
    if (route === 'details') return customerDetails(state, id);
    if (route === 'create' || route === 'edit') return customerForm(state, route, id);
    return listing(state);
  }

  function setError(form, name, message = '') {
    const input = form.elements[name];
    const feedback = form.querySelector(`[data-error-for="${name}"]`);
    input?.classList.toggle('is-invalid', Boolean(message));
    if (feedback) { feedback.textContent = message; feedback.classList.toggle('d-block', Boolean(message)); }
  }

  function save(state, form) {
    if (saving) return;
    const id = Number(form.dataset.customerId) || null;
    const fields = {
      name: form.elements.name.value.trim().replace(/\s+/g, ' '),
      phone: form.elements.phone.value.trim(),
      email: form.elements.email.value.trim(),
      address: form.elements.address.value.trim(),
      notes: form.elements.notes?.value.trim() ?? ''
    };
    const errors = {
      name: !fields.name ? 'Customer name is required.' : fields.name.length > 150 ? 'Customer name must not exceed 150 characters.' : '',
      phone: fields.phone && (!/^[0-9+()\-\s]+$/.test(fields.phone) || fields.phone.replace(/\D/g, '').length < 7) ? 'Enter a valid phone number with at least 7 digits.' : fields.phone.length > 30 ? 'Phone must not exceed 30 characters.' : '',
      email: fields.email && (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(fields.email) || fields.email.length > 150) ? 'Enter a valid email address of up to 150 characters.' : '',
      address: fields.address.length > 1000 ? 'Address must not exceed 1000 characters.' : '',
      notes: fields.notes.length > 1000 ? 'Notes must not exceed 1000 characters.' : ''
    };
    Object.entries(errors).forEach(([name, message]) => setError(form, name, message));
    if (Object.values(errors).some(Boolean)) return;
    saving = true;
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true; submit.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Saving...';
    window.setTimeout(() => {
      const timestamp = new Date().toISOString();
      if (id) {
        const customer = customerById(state, id);
        if (!customer) { saving = false; submit.disabled = false; submit.textContent = 'Save Changes'; return window.PharmaCareComponents.showToast('error', 'The selected customer is no longer available.'); }
        Object.assign(customer, { ...fields, notes: state.currentRole === 'CASHIER' ? customer.notes : fields.notes, updatedAt: timestamp });
        window.PharmaCareComponents.showToast('success', 'Customer updated successfully.');
        saving = false; window.PharmaCareApp.navigateCustomer('details', customer.id);
        return;
      }
      const nextId = Math.max(0, ...state.mockCustomers.map(customer => Number(customer.id) || 0)) + 1;
      state.mockCustomers.push({ id: nextId, ...fields, status: 'Active', createdAt: timestamp, updatedAt: timestamp });
      filters.page = 1;
      window.PharmaCareComponents.showToast('success', 'Customer added successfully.');
      saving = false; window.PharmaCareApp.navigateCustomer('details', nextId);
    }, 120);
  }

  function toggleStatus(state, id) {
    if (!canLifecycle(state)) return;
    const customer = customerById(state, id);
    if (!customer) return window.PharmaCareComponents.showToast('error', 'The selected customer is no longer available.');
    const deactivate = customer.status === 'Active';
    window.PharmaCareComponents.confirmAction({ title: deactivate ? 'Deactivate Customer?' : 'Activate Customer?', message: deactivate ? 'This customer will not be available for selection in new POS sales. Their existing sales, receipts, and prescriptions remain unchanged.' : 'This customer will be available for selection in new POS sales.', confirmLabel: deactivate ? 'Deactivate' : 'Activate', onConfirm: () => {
      const current = customerById(state, id);
      if (!current) return window.PharmaCareComponents.showToast('error', 'The selected customer is no longer available.');
      current.status = deactivate ? 'Inactive' : 'Active'; current.updatedAt = new Date().toISOString();
      window.PharmaCareComponents.showToast('success', deactivate ? 'Customer deactivated successfully.' : 'Customer activated successfully.');
      window.PharmaCareApp.refreshPage();
    }});
  }

  // CSV import repeats save's field validation. Cashier notes stay hidden as in the manual form.
  function importConfig(state) {
    return {
      slug: 'customers', title: 'Customers',
      columns: [{ name: 'name', required: true }, { name: 'phone' }, { name: 'email' }, { name: 'address' }, { name: 'notes' }],
      preview: ['name', 'phone', 'email'], help: 'New customers are Active. Phone and email are optional.',
      allowed: () => canManage(state),
      validate(row) {
        const value = { name: row.name.replace(/\s+/g, ' '), phone: row.phone, email: row.email, address: row.address, notes: state.currentRole === 'CASHIER' ? '' : row.notes };
        const error = !value.name ? 'Customer name is required.' : value.name.length > 150 ? 'Customer name must not exceed 150 characters.' : value.phone && (!/^[0-9+()\-\s]+$/.test(value.phone) || value.phone.replace(/\D/g, '').length < 7) ? 'Enter a valid phone number with at least 7 digits.' : value.phone.length > 30 ? 'Phone must not exceed 30 characters.' : value.email && (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value.email) || value.email.length > 150) ? 'Enter a valid email address of up to 150 characters.' : value.address.length > 1000 ? 'Address must not exceed 1000 characters.' : value.notes.length > 1000 ? 'Notes must not exceed 1000 characters.' : '';
        return { value, error };
      },
      save(value) { const timestamp = new Date().toISOString(); state.mockCustomers.push({ id: Math.max(0, ...state.mockCustomers.map(item => Number(item.id) || 0)) + 1, ...value, status: 'Active', createdAt: timestamp, updatedAt: timestamp }); },
      afterImport() { Object.assign(filters, { query: '', status: 'all', page: 1 }); window.PharmaCareApp.refreshPage(); }
    };
  }

  function bind(state, route = 'index') {
    const root = document.getElementById('pageContent');
    root.querySelectorAll('[data-customer-nav]').forEach(button => button.addEventListener('click', () => window.PharmaCareApp.navigateCustomer(button.dataset.customerNav, button.dataset.customerId)));
    root.querySelectorAll('[data-customer-sale]').forEach(button => button.addEventListener('click', () => window.PharmaCareApp.navigateSales('details', button.dataset.customerSale)));
    root.querySelectorAll('[data-customer-receipt]').forEach(button => button.addEventListener('click', () => window.PharmaCareApp.navigateSales('receipt', button.dataset.customerReceipt)));
    if (route === 'create' || route === 'edit') { root.querySelector('#customerForm')?.addEventListener('submit', event => { event.preventDefault(); save(state, event.currentTarget); }); return; }
    if (route === 'details') return;
    root.querySelector('[data-customer-import="open"]')?.addEventListener('click', () => { if (canManage(state)) window.PharmaCareCsvImport.open(importConfig(state)); });
    root.querySelector('[data-customer-import="download"]')?.addEventListener('click', () => { if (canManage(state)) window.PharmaCareCsvImport.download(importConfig(state)); });
    root.querySelector('#customerSearch')?.addEventListener('input', event => { filters.query = event.target.value; filters.page = 1; window.PharmaCareApp.refreshPage(); const input = document.getElementById('customerSearch'); input?.focus(); input?.setSelectionRange(input.value.length, input.value.length); });
    root.querySelector('#customerStatusFilter')?.addEventListener('change', event => { filters.status = event.target.value; filters.page = 1; window.PharmaCareApp.refreshPage(); });
    root.querySelectorAll('[data-customer-page]').forEach(button => button.addEventListener('click', () => { filters.page = Number(button.dataset.customerPage); window.PharmaCareApp.refreshPage(); }));
    root.querySelectorAll('[data-customer-action]').forEach(button => button.addEventListener('click', () => {
      const action = button.dataset.customerAction, id = Number(button.dataset.customerId);
      if (action === 'add') return window.PharmaCareApp.navigateCustomer('create');
      if (action === 'reset') { filters.query = ''; filters.status = 'all'; filters.page = 1; return window.PharmaCareApp.refreshPage(); }
      if (action === 'view') return window.PharmaCareApp.navigateCustomer('details', id);
      if (action === 'edit' && canManage(state)) return window.PharmaCareApp.navigateCustomer('edit', id);
      if (action === 'history') return window.PharmaCareApp.navigateCustomer('details', id);
      if (action === 'toggle') return toggleStatus(state, id);
    }));
  }

  return { render, bind, customerById, customerSales, completedSales, resetFilters: () => Object.assign(filters, { query: '', status: 'all', page: 1 }) };
})();
