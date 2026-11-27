/* Administrator-only branch master data management. */
window.PharmaCareBranches = (() => {
  let query = '';
  let status = 'all';
  let page = 1;
  let mode = null;
  let selectedId = null;
  let saving = false;
  const pageSize = 5;

  const esc = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[char]));
  const normalize = value => String(value || '').trim().replace(/\s+/g, ' ');
  const branchById = (state, id) => state.mockBranches.find(branch => branch.id === Number(id));
  const isAdmin = state => state.currentRole === 'ADMIN';
  const badge = value => `<span class="badge-status ${value === 'Active' ? 'success' : 'neutral'}">${esc(value)}</span>`;
  const date = value => new Intl.DateTimeFormat('en-UG', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(value));

  function filtered(state) {
    const term = query.trim().toLowerCase();
    return state.mockBranches.filter(branch => {
      const searchable = `${branch.name} ${branch.code} ${branch.address} ${branch.phone || ''}`.toLowerCase();
      return (!term || searchable.includes(term)) && (status === 'all' || branch.status === status);
    }).sort((left, right) => Number(right.isMain) - Number(left.isMain) || left.name.localeCompare(right.name));
  }

  function accessDenied() {
    return `<section class="branches-page"><article class="app-card"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="shield-alert" aria-hidden="true"></i></span><h1>Access Denied</h1><p>Branch management is available to Administrators only.</p></div></article></section>`;
  }

  function pagination(total, pageCount) {
    const start = total ? (page - 1) * pageSize + 1 : 0;
    const end = Math.min(page * pageSize, total);
    const links = Array.from({ length: pageCount }, (_, index) => index + 1).map(number => `<li class="page-item${number === page ? ' active' : ''}"><button class="page-link" type="button" data-branch-page="${number}"${number === page ? ' aria-current="page"' : ''}>${number}</button></li>`).join('');
    return `<div class="table-footer"><span>Showing ${start}&ndash;${end} of ${total} branches</span><nav aria-label="Branches pagination"><ul class="pagination pagination-sm app-pagination"><li class="page-item${page === 1 ? ' disabled' : ''}"><button class="page-link" type="button" data-branch-page="${page - 1}"${page === 1 ? ' disabled' : ''}>Previous</button></li>${links}<li class="page-item${page === pageCount ? ' disabled' : ''}"><button class="page-link" type="button" data-branch-page="${page + 1}"${page === pageCount ? ' disabled' : ''}>Next</button></li></ul></nav></div>`;
  }

  function render(state) {
    if (!isAdmin(state)) return accessDenied();
    const records = filtered(state);
    const pageCount = Math.max(1, Math.ceil(records.length / pageSize));
    page = Math.min(page, pageCount);
    const visible = records.slice((page - 1) * pageSize, page * pageSize);
    const body = visible.length ? visible.map(branch => `<tr><td><span class="branch-name">${esc(branch.name)}</span>${branch.isMain ? '<span class="badge-status info">Main Branch</span>' : ''}</td><td><span class="reference">${esc(branch.code)}</span></td><td><span>${esc(branch.phone || '—')}</span><small>${esc(branch.email || 'No email')}</small></td><td>${esc(branch.address)}</td><td>${branch.isMain ? 'Main Branch' : 'Branch'}</td><td>${badge(branch.status)}</td><td class="table-actions"><span class="branch-actions"><button class="btn btn-outline-primary" type="button" data-branch-action="view" data-branch-id="${branch.id}" title="View ${esc(branch.name)}" aria-label="View ${esc(branch.name)}"><i data-lucide="eye" aria-hidden="true"></i></button><button class="btn btn-outline-primary" type="button" data-branch-action="edit" data-branch-id="${branch.id}" title="Edit ${esc(branch.name)}" aria-label="Edit ${esc(branch.name)}"><i data-lucide="pencil" aria-hidden="true"></i></button><button class="btn ${branch.status === 'Active' ? 'btn-danger' : 'btn-primary'}" type="button" data-branch-action="toggle" data-branch-id="${branch.id}" title="${branch.status === 'Active' ? 'Deactivate' : 'Activate'} ${esc(branch.name)}" aria-label="${branch.status === 'Active' ? 'Deactivate' : 'Activate'} ${esc(branch.name)}"><i data-lucide="${branch.status === 'Active' ? 'circle-off' : 'circle-check'}" aria-hidden="true"></i></button></span></td></tr>`).join('') : `<tr><td colspan="7"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="building-2" aria-hidden="true"></i></span><h2>${state.mockBranches.length ? 'No branches match the selected filters.' : 'No branches have been added yet.'}</h2><p>${state.mockBranches.length ? 'Try another search or reset the filters.' : 'Add the first pharmacy location to begin.'}</p>${state.mockBranches.length ? '' : '<button class="btn btn-primary mt-3" type="button" data-branch-action="add"><i data-lucide="plus" aria-hidden="true"></i>Add Branch</button>'}</div></td></tr>`;
    return `<section class="branches-page"><header class="branches-header"><div><nav class="medicine-breadcrumbs" aria-label="Breadcrumb">Administration <i data-lucide="chevron-right" aria-hidden="true"></i> Branches</nav><h1>Branches</h1><p>Manage pharmacy locations and their operational availability.</p></div><button class="btn btn-primary" type="button" data-branch-action="add"><i data-lucide="plus" aria-hidden="true"></i>Add Branch</button></header><section class="filter-bar branch-filters mb-3" aria-label="Branch filters"><div class="filter-control search-control"><label class="form-label" for="branchSearch">Search branches</label><div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input class="form-control" id="branchSearch" type="search" value="${esc(query)}" placeholder="Search branches..." autocomplete="off"></div></div><div class="filter-control"><label class="form-label" for="branchStatus">Status</label><select class="form-select" id="branchStatus"><option value="all">All Statuses</option><option value="Active"${status === 'Active' ? ' selected' : ''}>Active</option><option value="Inactive"${status === 'Inactive' ? ' selected' : ''}>Inactive</option></select></div><button class="btn btn-outline-primary" type="button" data-branch-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button></section><article class="app-card table-card branches-table"><div class="table-responsive"><table class="table app-table"><thead><tr><th>Branch</th><th>Code</th><th>Contact</th><th>Address</th><th>Type</th><th>Status</th><th class="table-actions">Actions</th></tr></thead><tbody>${body}</tbody></table></div>${pagination(records.length, pageCount)}</article></section>`;
  }

  function errorFor(form, name, message) {
    const field = form.elements[name];
    const feedback = form.querySelector(`[data-error-for="${name}"]`);
    field?.classList.toggle('is-invalid', Boolean(message));
    if (feedback) feedback.textContent = message;
  }

  function refresh(state, updateTopbar = false) {
    const content = document.getElementById('pageContent');
    if (content) { content.innerHTML = render(state); window.PharmaCareComponents.refreshIcons(content); bind(state); }
    if (updateTopbar) window.PharmaCareApp.refreshTopbar();
  }

  function openForm(state, branch = null) {
    if (!isAdmin(state)) return;
    mode = branch ? 'edit' : 'create'; selectedId = branch?.id ?? null; saving = false;
    const modal = document.getElementById('appModal'); modal.querySelector('.modal-dialog').classList.add('modal-lg');
    document.getElementById('appModalTitle').textContent = branch ? 'Edit Branch' : 'Add Branch';
    document.getElementById('appModalBody').innerHTML = `<form id="branchForm" novalidate><div class="row g-3"><div class="col-md-6"><label class="form-label" for="branchName">Name <span class="required-mark">*</span></label><input class="form-control" id="branchName" name="name" required maxlength="150" value="${esc(branch?.name || '')}"><div class="invalid-feedback" data-error-for="name"></div></div><div class="col-md-6"><label class="form-label" for="branchCode">Code <span class="required-mark">*</span></label><input class="form-control text-uppercase" id="branchCode" name="code" required maxlength="20" value="${esc(branch?.code || '')}"><div class="invalid-feedback" data-error-for="code"></div></div><div class="col-md-6"><label class="form-label" for="branchPhone">Phone</label><input class="form-control" id="branchPhone" name="phone" maxlength="30" value="${esc(branch?.phone || '')}"><div class="invalid-feedback" data-error-for="phone"></div></div><div class="col-md-6"><label class="form-label" for="branchEmail">Email</label><input class="form-control" id="branchEmail" name="email" type="email" maxlength="180" value="${esc(branch?.email || '')}"><div class="invalid-feedback" data-error-for="email"></div></div><div class="col-12"><label class="form-label" for="branchAddress">Address <span class="required-mark">*</span></label><textarea class="form-control" id="branchAddress" name="address" required maxlength="500" rows="2">${esc(branch?.address || '')}</textarea><div class="invalid-feedback" data-error-for="address"></div></div><div class="col-md-6"><label class="form-label" for="branchStatusForm">Status</label><select class="form-select" id="branchStatusForm" name="status" disabled><option value="Active"${!branch || branch.status === 'Active' ? ' selected' : ''}>Active</option><option value="Inactive"${branch?.status === 'Inactive' ? ' selected' : ''}>Inactive</option></select><div class="form-text">Use the Activate/Deactivate action to change operational status safely.</div><div class="invalid-feedback" data-error-for="status"></div></div><div class="col-md-6 d-flex align-items-end"><div class="form-check branch-main-check"><input class="form-check-input" id="branchMain" name="isMain" type="checkbox"${branch?.isMain ? ' checked disabled' : ''}><label class="form-check-label" for="branchMain">Designate as Main Branch</label><small>${branch?.isMain ? 'Choose another active branch to transfer this designation.' : 'Choosing this transfers the designation from the current Main Branch.'}</small></div></div></div></form>`;
    const footer = document.getElementById('appModalFooter'); footer.replaceChildren();
    const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'btn btn-secondary'; cancel.dataset.bsDismiss = 'modal'; cancel.textContent = 'Cancel';
    const submit = document.createElement('button'); submit.type = 'submit'; submit.className = 'btn btn-primary'; submit.setAttribute('form', 'branchForm'); submit.textContent = branch ? 'Save Changes' : 'Add Branch'; footer.append(cancel, submit);
    const instance = window.bootstrap.Modal.getOrCreateInstance(modal); document.getElementById('branchForm').addEventListener('submit', event => { event.preventDefault(); save(state, event.currentTarget, submit, instance); }); instance.show();
  }

  function save(state, form, button, modal) {
    if (saving || !isAdmin(state)) return;
    const current = selectedId ? branchById(state, selectedId) : null; const wasMain = Boolean(current?.isMain);
    const values = { name: normalize(form.elements.name.value), code: normalize(form.elements.code.value).toUpperCase(), phone: normalize(form.elements.phone.value), email: normalize(form.elements.email.value).toLowerCase(), address: normalize(form.elements.address.value), status: form.elements.status.value, isMain: form.elements.isMain.checked };
    const duplicateCode = state.mockBranches.some(branch => branch.id !== selectedId && branch.code.trim().toLowerCase() === values.code.toLowerCase());
    const assignedStaff = current ? state.mockUsers.some(user => user.branchId === current.id && user.status === 'Active') : false;
    const errors = { name: values.name ? '' : 'Branch name is required.', code: !values.code ? 'Branch code is required.' : duplicateCode ? 'Branch code must be unique.' : '', phone: !values.phone || /^[+\d][\d\s-]{5,29}$/.test(values.phone) ? '' : 'Enter a valid phone number.', email: !values.email || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email) ? '' : 'Enter a valid email address.', address: values.address ? '' : 'Branch address is required.', status: ['Active', 'Inactive'].includes(values.status) ? '' : 'Choose a valid status.' };
    if (values.isMain && values.status !== 'Active') errors.status = 'The Main Branch must remain active.';
    if (current?.isMain && !values.isMain) errors.status = 'Designate another active branch as Main instead of unsetting the only Main Branch.';
    if (current && values.status === 'Inactive' && current.status === 'Active' && current.isMain) errors.status = 'Assign another active branch as the Main Branch before deactivating this branch.';
    if (current && values.status === 'Inactive' && current.status === 'Active' && assignedStaff) errors.status = 'Reassign active staff before deactivating this branch.';
    Object.entries(errors).forEach(([name, message]) => errorFor(form, name, message)); if (Object.values(errors).some(Boolean)) return;
    saving = true; button.disabled = true; button.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Saving...';
    const now = new Date().toISOString();
    if (values.isMain) state.mockBranches.forEach(branch => { branch.isMain = branch.id === selectedId; });
    if (mode === 'create') {
      const id = Math.max(0, ...state.mockBranches.map(branch => branch.id)) + 1;
      if (values.isMain) state.mockBranches.forEach(branch => { branch.isMain = false; });
      state.mockBranches.push({ id, ...values, createdAt: now, updatedAt: now });
      selectedId = id; window.PharmaCareComponents.showToast('success', 'Branch added successfully.');
    } else {
      if (!current) return window.PharmaCareComponents.showToast('error', 'The selected branch is no longer available.');
      if (values.isMain) state.mockBranches.forEach(branch => { branch.isMain = branch.id === current.id; });
      Object.assign(current, values, { updatedAt: now });
      if (current.status === 'Inactive' && state.activeBranchId === current.id) state.setActiveBranch(state.mockBranches.find(branch => branch.isMain && branch.status === 'Active')?.id);
      window.PharmaCareComponents.showToast('success', values.isMain && !wasMain ? 'Main branch updated successfully.' : 'Branch updated successfully.');
    }
    state.persist(); page = 1; modal.hide(); refresh(state, true); saving = false;
  }

  function details(state, id) {
    const branch = branchById(state, id); if (!branch || !isAdmin(state)) return;
    selectedId = branch.id; const modal = document.getElementById('appModal'); modal.querySelector('.modal-dialog').classList.remove('modal-lg'); document.getElementById('appModalTitle').textContent = 'Branch Details';
    const assigned = state.mockUsers.filter(user => user.branchId === branch.id).length;
    const field = (label, value) => `<div class="category-view-item"><dt>${label}</dt><dd>${value}</dd></div>`;
    document.getElementById('appModalBody').innerHTML = `<dl class="category-view-list">${field('Branch', esc(branch.name))}${field('Code', `<span class="reference">${esc(branch.code)}</span>`)}${field('Type', branch.isMain ? '<span class="badge-status info">Main Branch</span>' : 'Branch')}${field('Status', badge(branch.status))}${field('Phone', esc(branch.phone || '—'))}${field('Email', esc(branch.email || '—'))}${field('Address', esc(branch.address))}${field('Assigned Users', assigned)}${field('Created', date(branch.createdAt))}${field('Last Updated', date(branch.updatedAt))}</dl>`;
    const footer = document.getElementById('appModalFooter'); footer.innerHTML = `<button class="btn btn-secondary" type="button" data-bs-dismiss="modal">Close</button><button class="btn btn-outline-primary" type="button" data-branch-detail-edit="${branch.id}"><i data-lucide="pencil" aria-hidden="true"></i>Edit Branch</button>`;
    footer.querySelector('[data-branch-detail-edit]').addEventListener('click', () => { window.bootstrap.Modal.getOrCreateInstance(modal).hide(); window.setTimeout(() => openForm(state, branchById(state, id)), 180); }); window.bootstrap.Modal.getOrCreateInstance(modal).show(); window.PharmaCareComponents.refreshIcons(modal);
  }

  function toggle(state, id) {
    const branch = branchById(state, id); if (!branch || !isAdmin(state)) return;
    const deactivate = branch.status === 'Active';
    if (deactivate && branch.isMain) return window.PharmaCareComponents.showToast('warning', 'Assign another active branch as the Main Branch before deactivating this branch.');
    if (deactivate && state.mockUsers.some(user => user.branchId === branch.id && user.status === 'Active')) return window.PharmaCareComponents.showToast('warning', 'Reassign active staff before deactivating this branch.');
    window.PharmaCareComponents.confirmAction({ title: deactivate ? 'Deactivate Branch?' : 'Activate Branch?', message: deactivate ? 'The branch will be unavailable for new operational activity. Historical transactions remain unchanged.' : 'The branch will become available for operational context selection.', confirmLabel: deactivate ? 'Deactivate' : 'Activate', onConfirm: () => { branch.status = deactivate ? 'Inactive' : 'Active'; branch.updatedAt = new Date().toISOString(); if (deactivate && state.activeBranchId === branch.id) state.setActiveBranch(state.mockBranches.find(item => item.isMain && item.status === 'Active')?.id); state.persist(); refresh(state, true); window.PharmaCareComponents.showToast('success', deactivate ? 'Branch deactivated successfully.' : 'Branch activated successfully.'); } });
  }

  function bind(state) {
    if (!isAdmin(state)) return;
    document.getElementById('branchSearch')?.addEventListener('input', event => { query = event.target.value; page = 1; refresh(state); const field = document.getElementById('branchSearch'); field?.focus(); field?.setSelectionRange(field.value.length, field.value.length); });
    document.getElementById('branchStatus')?.addEventListener('change', event => { status = event.target.value; page = 1; refresh(state); });
    document.querySelectorAll('[data-branch-page]').forEach(button => button.addEventListener('click', () => { page = Number(button.dataset.branchPage); refresh(state); }));
    document.querySelectorAll('[data-branch-action]').forEach(button => button.addEventListener('click', () => { const action = button.dataset.branchAction, id = button.dataset.branchId; if (action === 'reset') { query = ''; status = 'all'; page = 1; return refresh(state); } if (action === 'add') return openForm(state); if (action === 'view') return details(state, id); if (action === 'edit') return openForm(state, branchById(state, id)); if (action === 'toggle') return toggle(state, id); }));
  }

  return { render, bind, filtered, branchById, openForm, details, toggle, reset: () => { query = ''; status = 'all'; page = 1; mode = null; selectedId = null; } };
})();
