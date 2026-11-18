/* Medicine Categories UI module. State is centralized in PharmaCareState.mockCategories. */
window.PharmaCareCategories = (() => {
  const pageSize = 5;
  let query = '';
  let status = 'all';
  let page = 1;
  let mode = null;
  let selectedId = null;
  let saving = false;

  const escapeHtml = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' })[char]);
  const formatDate = value => new Intl.DateTimeFormat('en-UG', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(value));
  const categoryById = (state, id) => state.mockCategories.find(category => category.id === Number(id));
  const medicinesFor = (state, id) => state.mockMedicines.filter(medicine => medicine.categoryId === Number(id));
  const isAdministrator = state => state.currentRole === 'ADMIN';
  const badge = value => `<span class="badge-status ${value === 'Active' ? 'success' : 'neutral'}">${value === 'Active' ? '<i data-lucide="circle-check" aria-hidden="true"></i>' : '<i data-lucide="circle-pause" aria-hidden="true"></i>'}${value}</span>`;
  const resetToFirstPage = () => { page = 1; };

  function filteredCategories(state) {
    const term = query.trim().toLocaleLowerCase();
    return [...state.mockCategories].filter(category => {
      const searchable = `${category.name} ${category.description || ''}`.toLocaleLowerCase();
      return (!term || searchable.includes(term)) && (status === 'all' || category.status === status);
    }).sort((a, b) => a.name.localeCompare(b.name));
  }

  function summaryCards(state) {
    const total = state.mockCategories.length;
    const active = state.mockCategories.filter(category => category.status === 'Active').length;
    return `<div class="category-summary-grid" aria-label="Category summary"><article class="app-card stat-card"><span class="stat-card-icon"><i data-lucide="tags" aria-hidden="true"></i></span><div><span class="stat-label">Total Categories</span><strong class="stat-value">${total}</strong><span class="stat-note">Across the medicine catalog</span></div></article><article class="app-card stat-card"><span class="stat-card-icon"><i data-lucide="circle-check" aria-hidden="true"></i></span><div><span class="stat-label">Active Categories</span><strong class="stat-value">${active}</strong><span class="stat-note">Available for future assignments</span></div></article><article class="app-card stat-card"><span class="stat-card-icon"><i data-lucide="circle-pause" aria-hidden="true"></i></span><div><span class="stat-label">Inactive Categories</span><strong class="stat-value">${total - active}</strong><span class="stat-note">Retained for historical records</span></div></article></div>`;
  }

  function filters() {
    const activeFilters = Boolean(query || status !== 'all');
    return `<section class="filter-bar mb-3" aria-label="Categories filters"><div class="filter-control search-control"><label class="form-label" for="categorySearch">Search</label><div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input class="form-control" id="categorySearch" type="search" value="${escapeHtml(query)}" placeholder="Search categories..." autocomplete="off"></div></div><div class="filter-control"><label class="form-label" for="categoryStatusFilter">Status</label><select class="form-select" id="categoryStatusFilter"><option value="all"${status === 'all' ? ' selected' : ''}>All Statuses</option><option value="Active"${status === 'Active' ? ' selected' : ''}>Active</option><option value="Inactive"${status === 'Inactive' ? ' selected' : ''}>Inactive</option></select></div>${activeFilters ? '<div class="category-filter-actions"><button class="btn btn-outline-primary" id="resetCategoryFilters" type="button"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button></div>' : ''}</section>`;
  }

  function emptyState(state) {
    if (!state.mockCategories.length) return `<article class="app-card">${emptyMarkup('folder-plus', 'No medicine categories yet.', 'Create categories to organize the medicine catalog.', isAdministrator(state) ? '<button class="btn btn-primary mt-3" type="button" data-category-action="add"><i data-lucide="plus" aria-hidden="true"></i>Add Category</button>' : '')}</article>`;
    if (query) return `<article class="app-card">${emptyMarkup('search-x', 'No categories match your search.', 'Try another category name or description.', '<button class="btn btn-outline-primary mt-3" type="button" id="resetCategoryFilters"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button>')}</article>`;
    return `<article class="app-card">${emptyMarkup('filter-x', 'No categories match the selected filters.', 'Reset filters to restore the category list.', '<button class="btn btn-outline-primary mt-3" type="button" id="resetCategoryFilters"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button>')}</article>`;
  }

  function emptyMarkup(icon, title, description, action = '') { return `<div class="empty-state"><span class="empty-state-icon"><i data-lucide="${icon}" aria-hidden="true"></i></span><h2>${title}</h2><p>${description}</p>${action}</div>`; }

  function pagination(total, totalPages) {
    const start = total ? ((page - 1) * pageSize) + 1 : 0;
    const end = Math.min(page * pageSize, total);
    const links = Array.from({ length: totalPages }, (_, index) => index + 1).map(number => `<li class="page-item ${number === page ? 'active' : ''}"><button class="page-link" type="button" data-category-page-number="${number}" aria-label="Page ${number}"${number === page ? ' aria-current="page"' : ''}>${number}</button></li>`).join('');
    return `<div class="table-footer"><span>Showing ${start}–${end} of ${total} records</span><nav aria-label="Categories pagination"><ul class="pagination pagination-sm app-pagination"><li class="page-item ${page === 1 ? 'disabled' : ''}"><button class="page-link" type="button" data-category-page-number="${page - 1}"${page === 1 ? ' disabled' : ''}>Previous</button></li>${links}<li class="page-item ${page === totalPages ? 'disabled' : ''}"><button class="page-link" type="button" data-category-page-number="${page + 1}"${page === totalPages ? ' disabled' : ''}>Next</button></li></ul></nav></div>`;
  }

  function table(state, items) {
    if (!items.length) return emptyState(state);
    const totalPages = Math.max(1, Math.ceil(items.length / pageSize));
    if (page > totalPages) page = totalPages;
    const rows = items.slice((page - 1) * pageSize, page * pageSize).map(category => {
      const count = medicinesFor(state, category.id).length;
      const actions = isAdministrator(state)
        ? `<div class="category-actions"><button class="btn btn-outline-primary" type="button" data-category-action="view" data-category-id="${category.id}" title="View ${escapeHtml(category.name)}" aria-label="View ${escapeHtml(category.name)}"><i data-lucide="eye" aria-hidden="true"></i></button><button class="btn btn-outline-primary" type="button" data-category-action="edit" data-category-id="${category.id}" title="Edit ${escapeHtml(category.name)}" aria-label="Edit ${escapeHtml(category.name)}"><i data-lucide="pencil" aria-hidden="true"></i></button><button class="btn ${category.status === 'Active' ? 'btn-danger' : 'btn-primary'}" type="button" data-category-action="toggle" data-category-id="${category.id}" title="${category.status === 'Active' ? 'Deactivate' : 'Activate'} ${escapeHtml(category.name)}" aria-label="${category.status === 'Active' ? 'Deactivate' : 'Activate'} ${escapeHtml(category.name)}"><i data-lucide="${category.status === 'Active' ? 'circle-pause' : 'circle-play'}" aria-hidden="true"></i></button></div>`
        : `<div class="category-actions"><button class="btn btn-outline-primary" type="button" data-category-action="view" data-category-id="${category.id}" title="View ${escapeHtml(category.name)}" aria-label="View ${escapeHtml(category.name)}"><i data-lucide="eye" aria-hidden="true"></i></button></div>`;
      return `<tr><td><span class="category-name">${escapeHtml(category.name)}</span></td><td><span class="category-description" title="${escapeHtml(category.description || 'No description')}">${escapeHtml(category.description || '—')}</span></td><td><span class="medicine-count">${count}</span></td><td>${badge(category.status)}</td><td><span class="last-updated">${formatDate(category.updatedAt)}</span></td><td class="table-actions">${actions}</td></tr>`;
    }).join('');
    return `<article class="app-card table-card categories-table"><div class="table-responsive"><table class="table app-table"><thead><tr><th>Category Name</th><th>Description</th><th class="text-center">Medicines</th><th>Status</th><th>Last Updated</th><th class="table-actions">Actions</th></tr></thead><tbody>${rows}</tbody></table></div>${pagination(items.length, totalPages)}</article>`;
  }

  function render(state) {
    if (!['ADMIN', 'PHARMACIST'].includes(state.currentRole)) return `<section class="category-permission-card"><article class="app-card">${emptyMarkup('shield-alert', 'Categories unavailable.', 'Your role does not have access to the standalone Categories module.')}</article></section>`;
    const records = filteredCategories(state);
    return `<section class="categories-page"><!-- Categories Page Header --><header class="categories-page-header"><div><nav class="breadcrumbs" aria-label="Breadcrumb"><span>Inventory</span><i data-lucide="chevron-right" aria-hidden="true"></i><span aria-current="page">Categories</span></nav><h1>Medicine Categories</h1><p>Organize medicines into manageable categories.</p></div>${isAdministrator(state) ? '<div class="csv-header-actions"><button class="btn btn-outline-primary" type="button" data-category-import="open"><i data-lucide="upload" aria-hidden="true"></i>Import CSV</button><button class="btn btn-outline-primary" type="button" data-category-import="download"><i data-lucide="download" aria-hidden="true"></i>Download Template</button><button class="btn btn-primary" type="button" data-category-action="add"><i data-lucide="plus" aria-hidden="true"></i>Add Category</button></div>' : ''}</header><!-- Category Summary --><div>${summaryCards(state)}</div><!-- Categories Filters -->${filters()}<!-- Categories Table -->${table(state, records)}</section>`;
  }

  function setFieldError(form, fieldName, message = '') {
    const input = form.elements[fieldName]; const feedback = form.querySelector(`[data-error-for="${fieldName}"]`);
    input.classList.toggle('is-invalid', Boolean(message)); feedback.textContent = message; feedback.classList.toggle('d-block', Boolean(message));
  }

  function openForm(state, record) {
    mode = record ? 'edit' : 'create'; selectedId = record?.id ?? null;
    const modal = document.getElementById('appModal'); const dialog = modal.querySelector('.modal-dialog');
    dialog.classList.remove('modal-lg'); document.getElementById('appModalTitle').textContent = mode === 'edit' ? 'Edit Category' : 'Add Category';
    document.getElementById('appModalBody').innerHTML = `<form id="categoryForm" novalidate><div class="mb-3"><label class="form-label" for="categoryName">Category Name <span class="required-mark">*</span></label><input class="form-control" id="categoryName" name="name" maxlength="120" required value="${escapeHtml(record?.name || '')}" autocomplete="off"><div class="invalid-feedback" data-error-for="name"></div></div><div class="mb-3"><label class="form-label" for="categoryDescription">Description</label><textarea class="form-control" id="categoryDescription" name="description" maxlength="500" rows="3">${escapeHtml(record?.description || '')}</textarea><div class="invalid-feedback" data-error-for="description"></div></div><div><label class="form-label" for="categoryStatus">Status</label><select class="form-select" id="categoryStatus" name="status"><option value="Active"${(!record || record.status === 'Active') ? ' selected' : ''}>Active</option><option value="Inactive"${record?.status === 'Inactive' ? ' selected' : ''}>Inactive</option></select><div class="invalid-feedback" data-error-for="status"></div></div></form>`;
    const footer = document.getElementById('appModalFooter'); footer.replaceChildren();
    const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'btn btn-secondary'; cancel.dataset.bsDismiss = 'modal'; cancel.textContent = 'Cancel';
    const submit = document.createElement('button'); submit.type = 'submit'; submit.className = 'btn btn-primary'; submit.form = 'categoryForm'; submit.textContent = mode === 'edit' ? 'Save Changes' : 'Add Category';
    footer.append(cancel, submit);
    const instance = window.bootstrap.Modal.getOrCreateInstance(modal);
    const form = document.getElementById('categoryForm'); form.addEventListener('submit', event => { event.preventDefault(); saveForm(state, form, submit, instance); });
    modal.addEventListener('shown.bs.modal', () => form.elements.name.focus(), { once: true }); modal.addEventListener('hidden.bs.modal', () => { mode = null; selectedId = null; saving = false; }, { once: true });
    instance.show();
  }

  function saveForm(state, form, button, instance) {
    if (saving) return;
    const name = form.elements.name.value.trim().replace(/\s+/g, ' '); const description = form.elements.description.value.trim(); const selectedStatus = form.elements.status.value;
    const duplicate = state.mockCategories.some(category => category.id !== selectedId && category.name.toLocaleLowerCase() === name.toLocaleLowerCase());
    const errors = { name: !name ? 'Category name is required.' : name.length > 120 ? 'Category name must not exceed 120 characters.' : duplicate ? 'A category with this name already exists.' : '', description: description.length > 500 ? 'Description must not exceed 500 characters.' : '', status: ['Active', 'Inactive'].includes(selectedStatus) ? '' : 'Choose a valid status.' };
    Object.entries(errors).forEach(([field, message]) => setFieldError(form, field, message));
    if (Object.values(errors).some(Boolean)) return;
    saving = true; button.disabled = true; button.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span>Saving...';
    window.setTimeout(() => {
      const timestamp = new Date().toISOString();
      if (mode === 'create') {
        const nextId = Math.max(0, ...state.mockCategories.map(category => category.id)) + 1;
        state.mockCategories.push({ id: nextId, name, description, status: selectedStatus, createdAt: timestamp, updatedAt: timestamp });
        window.PharmaCareComponents.showToast('success', 'Category added successfully.');
      } else {
        const category = categoryById(state, selectedId);
        if (!category) { window.PharmaCareComponents.showToast('error', 'The selected category is no longer available.'); saving = false; button.disabled = false; button.textContent = 'Save Changes'; return; }
        Object.assign(category, { name, description, status: selectedStatus, updatedAt: timestamp });
        window.PharmaCareComponents.showToast('success', 'Category updated successfully.');
      }
      resetToFirstPage(); instance.hide(); rerender(state);
    }, 140);
  }

  function openView(state, id) {
    const category = categoryById(state, id); if (!category) return window.PharmaCareComponents.showToast('error', 'The selected category is no longer available.');
    selectedId = category.id; const medicines = medicinesFor(state, category.id); const modal = document.getElementById('appModal');
    modal.querySelector('.modal-dialog').classList.remove('modal-lg'); document.getElementById('appModalTitle').textContent = 'Category Details';
    document.getElementById('appModalBody').innerHTML = `<dl class="category-view-list"><div class="category-view-item"><dt>Category Name</dt><dd>${escapeHtml(category.name)}</dd></div><div class="category-view-item"><dt>Description</dt><dd>${escapeHtml(category.description || 'No description')}</dd></div><div class="category-view-item"><dt>Status</dt><dd>${badge(category.status)}</dd></div><div class="category-view-item"><dt>Medicine Count</dt><dd>${medicines.length}</dd></div><div class="category-view-item"><dt>Created Date</dt><dd>${formatDate(category.createdAt)}</dd></div><div class="category-view-item"><dt>Last Updated</dt><dd>${formatDate(category.updatedAt)}</dd></div></dl><div class="category-medicine-preview"><h3>Medicines in this category</h3>${medicines.length ? `<ul>${medicines.slice(0, 4).map(medicine => `<li>${escapeHtml(medicine.name)}</li>`).join('')}</ul>${medicines.length > 4 ? `<p class="small text-secondary mt-2 mb-0">+${medicines.length - 4} more medicine${medicines.length - 4 === 1 ? '' : 's'}</p>` : ''}` : '<p class="category-empty-notice mb-0">No medicines are currently assigned to this category.</p>'}</div>`;
    const footer = document.getElementById('appModalFooter'); footer.replaceChildren();
    const close = document.createElement('button'); close.type = 'button'; close.className = 'btn btn-secondary'; close.dataset.bsDismiss = 'modal'; close.textContent = 'Close'; footer.append(close);
    const medicinesButton = document.createElement('button'); medicinesButton.type = 'button'; medicinesButton.className = 'btn btn-outline-primary'; medicinesButton.innerHTML = '<i data-lucide="pill" aria-hidden="true"></i>View Medicines'; medicinesButton.addEventListener('click', () => { window.bootstrap.Modal.getOrCreateInstance(modal).hide(); window.PharmaCareApp.activatePage('medicines'); }); footer.append(medicinesButton);
    window.bootstrap.Modal.getOrCreateInstance(modal).show(); window.PharmaCareComponents.refreshIcons(modal);
  }

  function toggleStatus(state, id) {
    const category = categoryById(state, id); if (!category) return window.PharmaCareComponents.showToast('error', 'The selected category is no longer available.');
    const deactivate = category.status === 'Active';
    window.PharmaCareComponents.confirmAction({ title: deactivate ? 'Deactivate Category?' : 'Activate Category?', message: deactivate ? 'This category will no longer be available for new medicine assignments. Existing medicine records will remain unchanged.' : 'This category will be available for future medicine assignments.', confirmLabel: deactivate ? 'Deactivate' : 'Activate', onConfirm: () => { category.status = deactivate ? 'Inactive' : 'Active'; category.updatedAt = new Date().toISOString(); rerender(state); window.PharmaCareComponents.showToast('success', deactivate ? 'Category deactivated successfully.' : 'Category activated successfully.'); } });
  }

  function rerender(state) { const content = document.getElementById('pageContent'); if (!content) return; content.innerHTML = render(state); window.PharmaCareComponents.refreshIcons(content); bind(state); }

  // CSV import repeats saveForm's category validation so manual Add stays unchanged.
  function importConfig(state) {
    return {
      slug: 'categories', title: 'Categories', columns: [{ name: 'name', required: true }, { name: 'description' }, { name: 'status' }],
      preview: ['name', 'status'], help: 'Status: Active or Inactive. Blank status becomes Active.',
      allowed: () => isAdministrator(state),
      validate(row, accepted) {
        const name = row.name.replace(/\s+/g, ' '), description = row.description;
        const selectedStatus = row.status || 'Active';
        const duplicate = [...state.mockCategories, ...accepted].some(item => item.name.toLocaleLowerCase() === name.toLocaleLowerCase());
        const error = !name ? 'Category name is required.' : name.length > 120 ? 'Category name must not exceed 120 characters.' : duplicate ? 'A category with this name already exists.' : description.length > 500 ? 'Description must not exceed 500 characters.' : !['Active', 'Inactive'].some(value => value.toLowerCase() === selectedStatus.toLowerCase()) ? 'Choose a valid status.' : '';
        return { value: { name, description, status: selectedStatus.toLowerCase() === 'inactive' ? 'Inactive' : 'Active' }, error };
      },
      save(value) { const timestamp = new Date().toISOString(); state.mockCategories.push({ id: Math.max(0, ...state.mockCategories.map(item => item.id)) + 1, ...value, createdAt: timestamp, updatedAt: timestamp }); },
      afterImport() { query = ''; status = 'all'; page = 1; window.PharmaCareApp.refreshPage(); }
    };
  }

  function bind(state) {
    document.querySelector('[data-category-import="open"]')?.addEventListener('click', () => { if (isAdministrator(state)) window.PharmaCareCsvImport.open(importConfig(state)); });
    document.querySelector('[data-category-import="download"]')?.addEventListener('click', () => { if (isAdministrator(state)) window.PharmaCareCsvImport.download(importConfig(state)); });
    const search = document.getElementById('categorySearch'); if (search) search.addEventListener('input', () => { query = search.value; resetToFirstPage(); rerender(state); const nextSearch = document.getElementById('categorySearch'); if (nextSearch) { nextSearch.focus(); nextSearch.setSelectionRange(nextSearch.value.length, nextSearch.value.length); } });
    document.getElementById('categoryStatusFilter')?.addEventListener('change', event => { status = event.target.value; resetToFirstPage(); rerender(state); });
    document.querySelectorAll('#resetCategoryFilters').forEach(button => button.addEventListener('click', () => { query = ''; status = 'all'; resetToFirstPage(); rerender(state); }));
    document.querySelectorAll('[data-category-page-number]').forEach(button => button.addEventListener('click', () => { page = Number(button.dataset.categoryPageNumber); rerender(state); }));
    document.querySelectorAll('[data-category-action]').forEach(button => button.addEventListener('click', () => { const action = button.dataset.categoryAction; const id = button.dataset.categoryId; const category = id ? categoryById(state, id) : null; if (id && !category) return window.PharmaCareComponents.showToast('error', 'The selected category is no longer available.'); if (action === 'add' && isAdministrator(state)) return openForm(state); if (action === 'view') return openView(state, id); if (action === 'edit' && isAdministrator(state)) return openForm(state, category); if (action === 'toggle' && isAdministrator(state)) return toggleStatus(state, id); }));
  }

  return { render, bind, reset: () => { query = ''; status = 'all'; page = 1; mode = null; selectedId = null; } };
})();
