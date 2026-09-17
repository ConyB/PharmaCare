/* Prescription headers/items and controlled handoff to the existing Sales/POS engine. */
window.PharmaCarePrescriptions = (() => {
  const pageSize = 5;
  const filters = { query: '', status: 'all', from: '', to: '', page: 1 };
  let saving = false;
  let draftSeed = -1;

  const esc = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' })[char]);
  const date = value => value ? new Intl.DateTimeFormat('en-UG', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(`${value}T00:00:00`)) : '—';
  const money = value => `UGX ${Number(value || 0).toLocaleString('en-US')}`;
  const canManage = state => ['ADMIN', 'PHARMACIST'].includes(state.currentRole);
  const prescriptionById = (state, id) => state.mockPrescriptions.find(row => String(row.id) === String(id) && state.isRecordInActiveBranch(row));
  const itemsFor = (state, id) => state.mockPrescriptionItems.filter(item => String(item.prescriptionId) === String(id));
  const medicine = (state, id) => state.mockMedicines.find(row => String(row.id) === String(id));
  const customer = (state, id) => state.mockCustomers.find(row => String(row.id) === String(id));
  const seller = (state, id) => state.mockUsers.find(row => String(row.id) === String(id));
  const saleFor = (state, id) => state.mockSales.find(row => state.inBranch(row) && String(row.prescriptionId) === String(id));
  const hasCompletedSale = (state, id) => state.mockSales.some(row => state.inBranch(row) && row.status === 'Completed' && String(row.prescriptionId) === String(id));
  const receiptFor = (state, saleId) => state.mockReceipts.find(row => String(row.saleId) === String(saleId));
  const editable = prescription => ['Pending', 'Processing'].includes(prescription?.status);
  const badge = status => `<span class="badge-status ${status === 'Dispensed' ? 'success' : status === 'Cancelled' ? 'danger' : status === 'Processing' ? 'info' : 'warning'}"><i data-lucide="${status === 'Dispensed' ? 'circle-check' : status === 'Cancelled' ? 'circle-x' : status === 'Processing' ? 'loader-circle' : 'clock-3'}" aria-hidden="true"></i>${esc(status)}</span>`;
  const empty = (icon, title, copy, action = '') => `<div class="empty-state"><span class="empty-state-icon"><i data-lucide="${icon}" aria-hidden="true"></i></span><h2>${title}</h2><p>${copy}</p>${action}</div>`;
  const statusOptions = ['Pending', 'Processing', 'Dispensed', 'Cancelled'];

  function filtered(state) {
    const term = filters.query.trim().toLocaleLowerCase();
    return state.mockPrescriptions.filter(row => state.inBranch(row)).filter(row => {
      const customerName = customer(state, row.customerId)?.name || 'Walk-in / unlinked';
      const medicineNames = itemsFor(state, row.id).map(item => medicine(state, item.medicineId)?.name || '').join(' ');
      const matches = !term || `${row.prescriptionReference} ${customerName} ${row.prescriberName} ${medicineNames}`.toLocaleLowerCase().includes(term);
      const inRange = (!filters.from || row.prescriptionDate >= filters.from) && (!filters.to || row.prescriptionDate <= filters.to);
      return matches && (filters.status === 'all' || row.status === filters.status) && inRange;
    }).sort((a, b) => String(b.prescriptionDate).localeCompare(String(a.prescriptionDate)) || Number(b.id) - Number(a.id));
  }

  function header(title, copy, trail, action = '') {
    return `<header class="prescription-page-header"><div><nav class="breadcrumbs" aria-label="Breadcrumb">${trail.map((part, index) => `${index ? '<i data-lucide="chevron-right" aria-hidden="true"></i>' : ''}<span${index === trail.length - 1 ? ' aria-current="page"' : ''}>${esc(part)}</span>`).join('')}</nav><h1>${esc(title)}</h1><p>${esc(copy)}</p></div>${action}</header>`;
  }

  function filtersMarkup() {
    const changed = filters.query || filters.status !== 'all' || filters.from || filters.to;
    return `<section class="filter-bar prescription-filters mb-3" aria-label="Prescription filters"><div class="filter-control search-control"><label class="form-label" for="prescriptionSearch">Search prescriptions</label><div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input id="prescriptionSearch" class="form-control" type="search" value="${esc(filters.query)}" placeholder="Reference, customer, prescriber, medicine..." autocomplete="off"></div></div><div class="filter-control"><label class="form-label" for="prescriptionStatus">Status</label><select id="prescriptionStatus" class="form-select"><option value="all">All Statuses</option>${statusOptions.map(status => `<option value="${status}"${filters.status === status ? ' selected' : ''}>${status}</option>`).join('')}</select></div><div class="filter-control prescription-date-control"><label class="form-label" for="prescriptionFrom">From</label><input id="prescriptionFrom" class="form-control" type="date" value="${esc(filters.from)}"></div><div class="filter-control prescription-date-control"><label class="form-label" for="prescriptionTo">To</label><input id="prescriptionTo" class="form-control" type="date" value="${esc(filters.to)}"></div>${changed ? '<button class="btn btn-outline-primary" type="button" data-prescription-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button>' : ''}</section>`;
  }

  function pager(total, pageCount) {
    const start = total ? (filters.page - 1) * pageSize + 1 : 0;
    const end = Math.min(filters.page * pageSize, total);
    const pages = Array.from({ length: pageCount }, (_, index) => index + 1).map(number => `<li class="page-item${number === filters.page ? ' active' : ''}"><button class="page-link" type="button" data-prescription-page="${number}" aria-label="Page ${number}"${number === filters.page ? ' aria-current="page"' : ''}>${number}</button></li>`).join('');
    return `<div class="table-footer"><span>Showing ${start}–${end} of ${total} prescription${total === 1 ? '' : 's'}</span><nav aria-label="Prescription pagination"><ul class="pagination pagination-sm app-pagination"><li class="page-item${filters.page === 1 ? ' disabled' : ''}"><button class="page-link" type="button" data-prescription-page="${filters.page - 1}"${filters.page === 1 ? ' disabled' : ''}>Previous</button></li>${pages}<li class="page-item${filters.page === pageCount ? ' disabled' : ''}"><button class="page-link" type="button" data-prescription-page="${filters.page + 1}"${filters.page === pageCount ? ' disabled' : ''}>Next</button></li></ul></nav></div>`;
  }

  function rowActions(state, prescription) {
    const buttons = [`<button class="btn btn-outline-primary prescription-action" type="button" data-prescription-nav="details" data-prescription-id="${prescription.id}" aria-label="View ${esc(prescription.prescriptionReference)}"><i data-lucide="eye" aria-hidden="true"></i><span>View</span></button>`];
    if (canManage(state) && editable(prescription)) buttons.push(`<button class="btn btn-outline-primary prescription-action" type="button" data-prescription-nav="edit" data-prescription-id="${prescription.id}" aria-label="Edit ${esc(prescription.prescriptionReference)}"><i data-lucide="pencil" aria-hidden="true"></i><span>Edit</span></button>`);
    if (canManage(state) && prescription.status === 'Pending') buttons.push(`<button class="btn btn-outline-primary prescription-action" type="button" data-prescription-action="process" data-prescription-id="${prescription.id}"><i data-lucide="loader-circle" aria-hidden="true"></i><span>Process</span></button>`);
    if (canManage(state) && editable(prescription)) buttons.push(`<button class="btn btn-primary prescription-action" type="button" data-prescription-action="dispense" data-prescription-id="${prescription.id}"><i data-lucide="shopping-bag" aria-hidden="true"></i><span>Dispense</span></button><button class="btn btn-outline-danger prescription-action" type="button" data-prescription-action="cancel" data-prescription-id="${prescription.id}"><i data-lucide="circle-x" aria-hidden="true"></i><span>Cancel</span></button>`);
    return `<div class="prescription-row-actions">${buttons.join('')}</div>`;
  }

  function listing(state) {
    if (!canManage(state)) return denied();
    const records = filtered(state);
    const pageCount = Math.max(1, Math.ceil(records.length / pageSize));
    if (filters.page > pageCount) filters.page = pageCount;
    const rows = records.slice((filters.page - 1) * pageSize, filters.page * pageSize).map(prescription => {
      const linkedCustomer = customer(state, prescription.customerId);
      const linkedSale = saleFor(state, prescription.id);
      return `<tr><td><strong class="prescription-reference">${esc(prescription.prescriptionReference)}</strong>${linkedSale ? `<span class="prescription-subline">${esc(linkedSale.reference || linkedSale.saleReference)}</span>` : ''}</td><td>${esc(linkedCustomer?.name || 'Walk-in / unlinked')}</td><td>${esc(prescription.prescriberName)}</td><td>${date(prescription.prescriptionDate)}</td><td class="numeric">${itemsFor(state, prescription.id).length}</td><td>${badge(prescription.status)}</td><td class="table-actions">${rowActions(state, prescription)}</td></tr>`;
    }).join('');
    const body = records.length ? `<article class="app-card table-card prescriptions-table"><div class="table-responsive"><table class="table app-table"><thead><tr><th>Prescription Reference</th><th>Customer / Patient</th><th>Prescriber</th><th>Date</th><th class="numeric">Items</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>${rows}</tbody></table></div>${pager(records.length, pageCount)}</article>` : `<article class="app-card">${empty(state.mockPrescriptions.length ? 'search-x' : 'file-text', state.mockPrescriptions.length ? 'No prescriptions match the current filters.' : 'No prescriptions have been recorded yet.', state.mockPrescriptions.length ? 'Try another search or reset the filters.' : 'Record prescriptions with one or more medicine items.', `<button class="btn ${state.mockPrescriptions.length ? 'btn-outline-primary' : 'btn-primary'} mt-3" type="button" data-prescription-${state.mockPrescriptions.length ? 'action="reset"' : 'nav="create"'}"><i data-lucide="${state.mockPrescriptions.length ? 'rotate-ccw' : 'plus'}" aria-hidden="true"></i>${state.mockPrescriptions.length ? 'Reset Filters' : 'Add Prescription'}</button>`)}</article>`;
    return `<section class="prescriptions-page">${header('Prescriptions', 'Manage prescriptions and dispense medicines through the approved pharmacy sales workflow.', ['Pharmacy', 'Prescriptions'], '<button class="btn btn-primary" type="button" data-prescription-nav="create"><i data-lucide="plus" aria-hidden="true"></i>Add Prescription</button>')}${filtersMarkup()}${body}</section>`;
  }

  function itemRow(state, item = {}) {
    const itemId = item.id ?? draftSeed--;
    const medicineOptions = state.mockMedicines.map(row => `<option value="${row.id}"${String(row.id) === String(item.medicineId) ? ' selected' : ''}>${esc(row.name)} · ${esc(row.strength)}${row.status !== 'Active' ? ' (Inactive)' : ''}</option>`).join('');
    return `<div class="prescription-item-editor" data-prescription-item="${itemId}"><div><label class="form-label">Medicine <span class="required-mark">*</span></label><select class="form-select" data-item-field="medicineId"><option value="">Select medicine</option>${medicineOptions}</select><div class="invalid-feedback" data-item-error="medicineId"></div></div><div><label class="form-label">Quantity <span class="required-mark">*</span></label><input class="form-control" data-item-field="quantity" type="number" min="1" step="1" value="${esc(item.quantity ?? '')}"><div class="invalid-feedback" data-item-error="quantity"></div></div><div><label class="form-label">Dosage Instructions</label><input class="form-control" data-item-field="dosageInstructions" maxlength="255" value="${esc(item.dosageInstructions || '')}" placeholder="e.g. one tablet twice daily"></div><div><label class="form-label">Duration</label><input class="form-control" data-item-field="duration" maxlength="100" value="${esc(item.duration || '')}" placeholder="e.g. 5 days"></div><div class="prescription-item-notes"><label class="form-label">Notes</label><input class="form-control" data-item-field="notes" maxlength="1000" value="${esc(item.notes || '')}"></div><button class="btn btn-outline-danger prescription-remove-item" type="button" data-prescription-remove-item="${itemId}" aria-label="Remove medicine item"><i data-lucide="trash-2" aria-hidden="true"></i><span>Remove</span></button></div>`;
  }

  function form(state, route, id) {
    if (!canManage(state)) return denied();
    if (!state.isActiveBranchAuthorized()) return `<section class="prescriptions-page"><article class="app-card">${empty('map-pin-off', 'Branch unavailable.', 'Select an active authorized branch before recording a prescription.')}</article></section>`;
    const editing = route === 'edit';
    const prescription = editing ? prescriptionById(state, id) : null;
    if (editing && !prescription) return notFound();
    if (editing && !editable(prescription)) return `<section class="prescriptions-page"><article class="app-card">${empty('lock-keyhole', 'Prescription cannot be edited.', 'Dispensed and cancelled prescriptions are retained as historical records.', '<button class="btn btn-secondary mt-3" type="button" data-prescription-nav="details" data-prescription-id="' + prescription.id + '">Back to Prescription</button>')}</article></section>`;
    const fields = prescription || { customerId: '', prescriberName: '', prescriptionDate: new Date(state.demoNow).toISOString().slice(0, 10), notes: '' };
    const currentCustomer = customer(state, fields.customerId);
    const customerOptions = `${currentCustomer && currentCustomer.status !== 'Active' ? `<option value="${currentCustomer.id}" selected>${esc(currentCustomer.name)} (Inactive — current link)</option>` : ''}${state.mockCustomers.filter(row => row.status === 'Active').map(row => `<option value="${row.id}"${String(row.id) === String(fields.customerId) ? ' selected' : ''}>${esc(row.name)}</option>`).join('')}`;
    const items = editing ? itemsFor(state, prescription.id) : [{}];
    return `<section class="prescriptions-page prescription-form-page">${header(editing ? 'Edit Prescription' : 'Add Prescription', editing ? 'Update this eligible prescription and its medicine items.' : 'Record a prescription before it is dispensed through the approved POS workflow.', ['Pharmacy', 'Prescriptions', editing ? prescription.prescriptionReference : 'Add Prescription'], `<button class="btn btn-secondary" type="button" data-prescription-nav="${editing ? 'details' : 'index'}"${editing ? ` data-prescription-id="${prescription.id}"` : ''}><i data-lucide="arrow-left" aria-hidden="true"></i>${editing ? 'Back to Prescription' : 'Back to Prescriptions'}</button>`)}<form id="prescriptionForm" novalidate data-prescription-id="${prescription?.id || ''}"><article class="app-card prescription-form-card"><h2>Prescription Information</h2><div class="prescription-form-grid"><div><label class="form-label" for="prescriptionCustomer">Customer / Patient</label><select id="prescriptionCustomer" class="form-select" name="customerId"><option value="">No linked customer</option>${customerOptions}</select><div class="form-text">A customer link is optional for prescription records.</div></div><div><label class="form-label" for="prescriptionPrescriber">Prescriber Name <span class="required-mark">*</span></label><input id="prescriptionPrescriber" class="form-control" name="prescriberName" maxlength="150" required value="${esc(fields.prescriberName)}"><div class="invalid-feedback" data-prescription-error="prescriberName"></div></div><div><label class="form-label" for="prescriptionDate">Prescription Date <span class="required-mark">*</span></label><input id="prescriptionDate" class="form-control" name="prescriptionDate" type="date" value="${esc(fields.prescriptionDate)}"><div class="invalid-feedback" data-prescription-error="prescriptionDate"></div></div><div class="prescription-form-wide"><label class="form-label" for="prescriptionNotes">Notes</label><textarea id="prescriptionNotes" class="form-control" name="notes" rows="3" maxlength="1000">${esc(fields.notes || '')}</textarea><div class="invalid-feedback" data-prescription-error="notes"></div></div></div></article><article class="app-card prescription-form-card"><div class="prescription-items-heading"><div><h2>Prescription Items</h2><p>Add one or more prescribed medicines. Availability is reviewed again at dispensing.</p></div><button class="btn btn-outline-primary" type="button" data-prescription-action="add-item"><i data-lucide="plus" aria-hidden="true"></i>Add Medicine</button></div><div id="prescriptionItems" class="prescription-item-editors">${items.map(item => itemRow(state, item)).join('')}</div><div class="invalid-feedback d-block" id="prescriptionItemsError"></div></article><div class="prescription-form-actions"><button class="btn btn-secondary" type="button" data-prescription-nav="${editing ? 'details' : 'index'}"${editing ? ` data-prescription-id="${prescription.id}"` : ''}>Cancel</button><button class="btn btn-primary" type="submit"><i data-lucide="save" aria-hidden="true"></i>${editing ? 'Save Changes' : 'Save Prescription'}</button></div></form></section>`;
  }

  function details(state, id) {
    if (!canManage(state)) return denied();
    const prescription = prescriptionById(state, id);
    if (!prescription) return notFound();
    const items = itemsFor(state, prescription.id), linkedCustomer = customer(state, prescription.customerId), linkedSale = saleFor(state, prescription.id), receipt = linkedSale ? receiptFor(state, linkedSale.id) : null;
    const actionButtons = `<div class="prescription-detail-actions"><span class="badge-status neutral">Branch: ${esc(state.getBranchById(prescription.branchId)?.name || 'Unavailable')}</span><button class="btn btn-secondary" type="button" data-prescription-nav="index"><i data-lucide="arrow-left" aria-hidden="true"></i>Back to Prescriptions</button>${editable(prescription) && !hasCompletedSale(state, prescription.id) ? `<button class="btn btn-outline-primary" type="button" data-prescription-nav="edit" data-prescription-id="${prescription.id}"><i data-lucide="pencil" aria-hidden="true"></i>Edit Prescription</button><button class="btn btn-primary" type="button" data-prescription-action="dispense" data-prescription-id="${prescription.id}"><i data-lucide="shopping-bag" aria-hidden="true"></i>Dispense Prescription</button><button class="btn btn-outline-danger" type="button" data-prescription-action="cancel" data-prescription-id="${prescription.id}"><i data-lucide="circle-x" aria-hidden="true"></i>Cancel Prescription</button>` : ''}</div>`;
    const itemRows = items.length ? items.map(item => { const linkedMedicine = medicine(state, item.medicineId), stock = linkedMedicine ? state.getMedicineSaleableStock(linkedMedicine.id) : 0, available = linkedMedicine?.status === 'Active' && stock >= item.quantity; return `<tr><td><strong>${esc(linkedMedicine?.name || 'Unavailable Medicine')}</strong><span class="prescription-subline">${esc(linkedMedicine ? `${linkedMedicine.strength} · ${linkedMedicine.dosageForm}` : '')}</span>${linkedMedicine?.status !== 'Active' ? '<span class="prescription-warning">Inactive medicine — cannot dispense.</span>' : ''}</td><td class="numeric">${item.quantity}</td><td>${esc(item.dosageInstructions || '—')}</td><td>${esc(item.duration || '—')}</td><td>${esc(item.notes || '—')}</td><td class="numeric">${stock}</td><td>${available ? '<span class="badge-status success">Available</span>' : '<span class="badge-status danger">Unavailable</span>'}</td></tr>`; }).join('') : `<tr><td colspan="7">${empty('pill-off', 'No prescription items found.', 'This prescription cannot be dispensed without medicine items.')}</td></tr>`;
    const linkedSaleMarkup = linkedSale ? `<article class="app-card prescription-sale-card"><div><span class="prescription-sale-icon"><i data-lucide="receipt-text" aria-hidden="true"></i></span><div><h2>Dispensing Sale</h2><p>${esc(linkedSale.reference || linkedSale.saleReference)} · ${linkedSale.status}</p>${receipt ? `<button class="btn btn-link p-0" type="button" data-prescription-receipt="${receipt.id}">${esc(receipt.reference || receipt.receiptNumber)}</button>` : ''}</div></div><button class="btn btn-outline-primary" type="button" data-prescription-sale="${linkedSale.id}">View Sale</button></article>` : `<article class="app-card prescription-sale-card"><div><span class="prescription-sale-icon muted"><i data-lucide="clock-3" aria-hidden="true"></i></span><div><h2>Dispensing Sale</h2><p>No completed sale is linked yet. Dispensing remains available while the prescription is eligible.</p></div></div></article>`;
    return `<section class="prescriptions-page prescription-details-page">${header(prescription.prescriptionReference, 'Review prescription information, medicine availability, and dispensing context.', ['Pharmacy', 'Prescriptions', prescription.prescriptionReference], actionButtons)}<div class="prescription-detail-grid"><article class="app-card prescription-detail-card"><h2>Prescription Information</h2><dl class="prescription-definition"><div><dt>Reference</dt><dd>${esc(prescription.prescriptionReference)}</dd></div><div><dt>Status</dt><dd>${badge(prescription.status)}</dd></div><div><dt>Prescriber</dt><dd>${esc(prescription.prescriberName)}</dd></div><div><dt>Date</dt><dd>${date(prescription.prescriptionDate)}</dd></div><div><dt>Recorded By</dt><dd>${esc(seller(state, prescription.createdBy)?.name || 'Unavailable User')}</dd></div><div><dt>Customer / Patient</dt><dd>${esc(linkedCustomer?.name || 'Walk-in / unlinked')}</dd></div><div class="prescription-definition-wide"><dt>Notes</dt><dd>${esc(prescription.notes || '—')}</dd></div></dl></article><article class="app-card prescription-detail-card"><h2>Customer / Patient</h2><dl class="prescription-definition single">${linkedCustomer ? `<div><dt>Name</dt><dd>${esc(linkedCustomer.name)}</dd></div><div><dt>Phone</dt><dd>${esc(linkedCustomer.phone || '—')}</dd></div><div><dt>Email</dt><dd>${esc(linkedCustomer.email || '—')}</dd></div>` : '<div><dt>Link</dt><dd>No customer was linked to this prescription.</dd></div>'}</dl></article></div><article class="app-card table-card prescription-items-table"><div class="prescription-items-heading"><div><h2>Prescription Items</h2><p>Current saleable stock is informational; final validation occurs in the existing POS checkout.</p></div><span>${items.length} item${items.length === 1 ? '' : 's'}</span></div><div class="table-responsive"><table class="table app-table"><thead><tr><th>Medicine</th><th class="numeric">Quantity</th><th>Dosage Instructions</th><th>Duration</th><th>Notes</th><th class="numeric">Saleable Stock</th><th>Availability</th></tr></thead><tbody>${itemRows}</tbody></table></div></article>${linkedSaleMarkup}</section>`;
  }

  function denied() { return `<section class="prescriptions-page"><article class="app-card">${empty('shield-alert', 'Prescriptions unavailable.', 'Your role cannot access standalone prescription management.')}</article></section>`; }
  function notFound() { return `<section class="prescriptions-page"><article class="app-card">${empty('file-question', 'Prescription not found.', 'The requested prescription record is unavailable.', '<button class="btn btn-secondary mt-3" type="button" data-prescription-nav="index">Back to Prescriptions</button>')}</article></section>`; }
  function render(state, route = 'index', id) { if (route === 'create' || route === 'edit') return form(state, route, id); if (route === 'details') return details(state, id); return listing(state); }

  function setError(form, name, message = '') { const field = form.elements[name], feedback = form.querySelector(`[data-prescription-error="${name}"]`); field?.classList.toggle('is-invalid', Boolean(message)); if (feedback) { feedback.textContent = message; feedback.classList.toggle('d-block', Boolean(message)); } }
  function readItems(form) { return [...form.querySelectorAll('[data-prescription-item]')].map(row => ({ id: Number(row.dataset.prescriptionItem), medicineId: Number(row.querySelector('[data-item-field="medicineId"]').value), quantity: Number(row.querySelector('[data-item-field="quantity"]').value), dosageInstructions: row.querySelector('[data-item-field="dosageInstructions"]').value.trim(), duration: row.querySelector('[data-item-field="duration"]').value.trim(), notes: row.querySelector('[data-item-field="notes"]').value.trim() })); }
  function itemError(row, field, message = '') { const input = row.querySelector(`[data-item-field="${field}"]`), feedback = row.querySelector(`[data-item-error="${field}"]`); input?.classList.toggle('is-invalid', Boolean(message)); if (feedback) { feedback.textContent = message; feedback.classList.toggle('d-block', Boolean(message)); } }

  function save(state, form) {
    if (saving) return;
    if (!state.isActiveBranchAuthorized()) return window.PharmaCareComponents.showToast('error', 'Select an active authorized branch before saving this prescription.');
    const editingId = Number(form.dataset.prescriptionId) || null;
    const data = { customerId: Number(form.elements.customerId.value) || null, prescriberName: form.elements.prescriberName.value.trim().replace(/\s+/g, ' '), prescriptionDate: form.elements.prescriptionDate.value, notes: form.elements.notes.value.trim() };
    const items = readItems(form), knownCustomer = data.customerId == null || customer(state, data.customerId);
    const errors = { prescriberName: !data.prescriberName ? 'Prescriber name is required.' : data.prescriberName.length > 150 ? 'Prescriber name must not exceed 150 characters.' : '', prescriptionDate: !data.prescriptionDate ? 'Prescription date is required.' : '', notes: data.notes.length > 1000 ? 'Notes must not exceed 1000 characters.' : '', customerId: knownCustomer ? '' : 'Choose a valid customer.' };
    Object.entries(errors).forEach(([name, message]) => setError(form, name, message));
    let itemsValid = items.length > 0;
    const usedMedicineIds = new Set();
    form.querySelectorAll('[data-prescription-item]').forEach((row, index) => { const item = items[index], validMedicine = medicine(state, item.medicineId), duplicate = item.medicineId && usedMedicineIds.has(item.medicineId); if (item.medicineId) usedMedicineIds.add(item.medicineId); const medicineMessage = !validMedicine ? 'Choose a valid medicine.' : duplicate ? 'A medicine can appear only once in a prescription.' : ''; const quantityMessage = !Number.isInteger(item.quantity) || item.quantity < 1 ? 'Enter a whole quantity of at least 1.' : ''; itemError(row, 'medicineId', medicineMessage); itemError(row, 'quantity', quantityMessage); if (medicineMessage || quantityMessage || item.dosageInstructions.length > 255 || item.duration.length > 100 || item.notes.length > 1000) itemsValid = false; });
    const itemsError = form.querySelector('#prescriptionItemsError'); itemsError.textContent = !items.length ? 'Add at least one prescription item.' : !itemsValid ? 'Correct the highlighted medicine items.' : ''; if (itemsError.textContent) itemsError.classList.add('d-block'); else itemsError.classList.remove('d-block');
    if (Object.values(errors).some(Boolean) || !itemsValid) return;
    saving = true; const submit = form.querySelector('[type="submit"]'); submit.disabled = true; submit.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Saving...';
    window.setTimeout(() => {
      const now = new Date().toISOString(); let prescription;
      if (editingId) {
        prescription = prescriptionById(state, editingId);
        if (!prescription || !editable(prescription)) { saving = false; return window.PharmaCareComponents.showToast('error', 'This prescription is no longer eligible for editing.'); }
        Object.assign(prescription, data, { updatedAt: now });
        const existing = new Map(itemsFor(state, prescription.id).map(item => [item.id, item]));
        const kept = new Set(); let nextItemId = Math.max(800, ...state.mockPrescriptionItems.map(item => item.id)) + 1;
        items.forEach(item => { const current = existing.get(item.id); if (current) { Object.assign(current, item, { prescriptionId: prescription.id, updatedAt: now }); kept.add(current.id); } else state.mockPrescriptionItems.push({ id: nextItemId++, ...item, prescriptionId: prescription.id, createdAt: now, updatedAt: now }); });
        for (let index = state.mockPrescriptionItems.length - 1; index >= 0; index--) if (state.mockPrescriptionItems[index].prescriptionId === prescription.id && !kept.has(state.mockPrescriptionItems[index].id) && existing.has(state.mockPrescriptionItems[index].id)) state.mockPrescriptionItems.splice(index, 1);
        state.persist?.();
        window.PharmaCareComponents.showToast('success', 'Prescription updated successfully.');
      } else {
        const id = Math.max(600, ...state.mockPrescriptions.map(row => row.id)) + 1;
        prescription = { id, branchId: state.activeBranchId, ...data, createdBy: state.currentUser.id, prescriptionReference: `PRE-${new Date(state.demoNow).getFullYear()}-${String(id).padStart(6, '0')}`, status: 'Pending', createdAt: now, updatedAt: now };
        state.mockPrescriptions.push(prescription); let nextItemId = Math.max(800, ...state.mockPrescriptionItems.map(item => item.id)) + 1;
        items.forEach(item => state.mockPrescriptionItems.push({ id: nextItemId++, ...item, prescriptionId: id, createdAt: now, updatedAt: now }));
        state.persist?.();
        window.PharmaCareComponents.showToast('success', 'Prescription recorded successfully.');
      }
      saving = false; window.PharmaCareApp.navigatePrescription('details', prescription.id);
    }, 140);
  }

  function updateStatus(state, id, status) {
    const prescription = prescriptionById(state, id); if (!prescription || !canManage(state) || !editable(prescription) || !state.isRecordInActiveBranch(prescription)) return;
    window.PharmaCareComponents.confirmAction({ title: status === 'Processing' ? 'Start processing prescription?' : 'Cancel prescription?', message: status === 'Processing' ? 'This updates the prescription workflow status only. No stock or sales records will change.' : 'This cancels the prescription before dispensing. No stock or sales records will change.', confirmLabel: status === 'Processing' ? 'Start Processing' : 'Cancel Prescription', onConfirm: () => { prescription.status = status; prescription.updatedAt = new Date().toISOString(); state.persist?.(); window.PharmaCareComponents.showToast('success', status === 'Processing' ? 'Prescription marked as processing.' : 'Prescription cancelled.'); window.PharmaCareApp.refreshPage(); } });
  }

  function bind(state, route = 'index', id) {
    const root = document.getElementById('pageContent');
    root.querySelectorAll('[data-prescription-nav]').forEach(button => button.addEventListener('click', () => window.PharmaCareApp.navigatePrescription(button.dataset.prescriptionNav, button.dataset.prescriptionId)));
    root.querySelectorAll('[data-prescription-sale]').forEach(button => button.addEventListener('click', () => window.PharmaCareApp.navigateSales('details', button.dataset.prescriptionSale)));
    root.querySelectorAll('[data-prescription-receipt]').forEach(button => button.addEventListener('click', () => window.PharmaCareApp.navigateSales('receipt', button.dataset.prescriptionReceipt)));
    root.querySelectorAll('[data-prescription-action="dispense"]').forEach(button => button.addEventListener('click', () => window.PharmaCareSales.preparePrescriptionDispensing(state, button.dataset.prescriptionId)));
    root.querySelectorAll('[data-prescription-action="process"]').forEach(button => button.addEventListener('click', () => updateStatus(state, button.dataset.prescriptionId, 'Processing')));
    root.querySelectorAll('[data-prescription-action="cancel"]').forEach(button => button.addEventListener('click', () => updateStatus(state, button.dataset.prescriptionId, 'Cancelled')));
    if (route === 'create' || route === 'edit') {
      const context = document.createElement('span'); context.className = 'badge-status neutral'; context.textContent = `Branch: ${state.getActiveBranch()?.name || 'Unavailable'}`; context.setAttribute('aria-label', `Prescription branch ${state.getActiveBranch()?.name || 'Unavailable'}`); root.querySelector('.prescription-page-header')?.append(context);
      const form = root.querySelector('#prescriptionForm');
      root.querySelector('[data-prescription-action="add-item"]')?.addEventListener('click', () => { root.querySelector('#prescriptionItems').insertAdjacentHTML('beforeend', itemRow(state)); window.PharmaCareComponents.refreshIcons(root); bindItemRemove(root); });
      bindItemRemove(root);
      form?.addEventListener('submit', event => { event.preventDefault(); save(state, form); }); return;
    }
    if (route === 'details') return;
    root.querySelector('#prescriptionSearch')?.addEventListener('input', event => { filters.query = event.target.value; filters.page = 1; window.PharmaCareApp.refreshPage(); const input = document.getElementById('prescriptionSearch'); input?.focus(); input?.setSelectionRange(input.value.length, input.value.length); });
    [['#prescriptionStatus', 'status'], ['#prescriptionFrom', 'from'], ['#prescriptionTo', 'to']].forEach(([selector, key]) => root.querySelector(selector)?.addEventListener('change', event => { filters[key] = event.target.value; filters.page = 1; window.PharmaCareApp.refreshPage(); }));
    root.querySelectorAll('[data-prescription-page]').forEach(button => button.addEventListener('click', () => { filters.page = Number(button.dataset.prescriptionPage); window.PharmaCareApp.refreshPage(); }));
    root.querySelector('[data-prescription-action="reset"]')?.addEventListener('click', () => { Object.assign(filters, { query: '', status: 'all', from: '', to: '', page: 1 }); window.PharmaCareApp.refreshPage(); });
  }
  function bindItemRemove(root) { root.querySelectorAll('[data-presscription-remove-item], [data-prescription-remove-item]').forEach(button => { button.onclick = () => { const row = button.closest('[data-prescription-item]'); if (root.querySelectorAll('[data-prescription-item]').length === 1) return window.PharmaCareComponents.showToast('warning', 'A prescription must contain at least one medicine item.'); row?.remove(); }; }); }

  return { render, bind, prescriptionById, itemsFor, resetFilters: () => Object.assign(filters, { query: '', status: 'all', from: '', to: '', page: 1 }) };
})();
