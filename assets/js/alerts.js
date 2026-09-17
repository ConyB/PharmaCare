/* Read-only inventory alerts derived exclusively from centralized stock and expiry helpers. */
window.PharmaCareAlerts = (() => {
  const pageSize = 4;
  const lowFilters = { query: '', category: 'all', status: 'all', page: 1 };
  const expiryFilters = { query: '', category: 'all', status: 'all', page: 1 };
  const esc = value => String(value ?? '').replace(/[&<>'"]/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[char]));
  const date = value => new Intl.DateTimeFormat('en-UG', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(value));
  const badge = status => `<span class="badge-status ${status === 'Expired' || status === 'Out of Stock' ? 'danger' : 'warning'}">${esc(status)}</span>`;
  const medicine = (state, id) => state.mockMedicines.find(item => item.id === Number(id));
  const category = (state, id) => state.mockCategories.find(item => item.id === Number(id));
  const isOperational = state => ['ADMIN', 'PHARMACIST'].includes(state.currentRole);
  const daysLabel = (state, batch) => {
    const days = state.getDaysToExpiry(batch);
    return days < 0 ? `Expired ${Math.abs(days)} day${Math.abs(days) === 1 ? '' : 's'} ago` : days === 0 ? 'Expires today' : `Expires in ${days} day${days === 1 ? '' : 's'}`;
  };
  const lowStockRows = state => state.getLowStockAlerts().filter(item => {
    const query = `${item.name} ${item.genericName || ''} ${item.strength || ''}`.toLowerCase();
    return (!lowFilters.query || query.includes(lowFilters.query.toLowerCase()))
      && (lowFilters.category === 'all' || item.categoryId === Number(lowFilters.category))
      && (lowFilters.status === 'all' || state.getMedicineStockStatus(item) === lowFilters.status);
  }).sort((left, right) => {
    const leftStatus = state.getMedicineStockStatus(left), rightStatus = state.getMedicineStockStatus(right);
    return (leftStatus === 'Out of Stock' ? 0 : 1) - (rightStatus === 'Out of Stock' ? 0 : 1)
      || state.getMedicineSaleableStock(left.id) - state.getMedicineSaleableStock(right.id)
      || left.name.localeCompare(right.name);
  });
  const expiryRows = state => state.getExpiryAlertBatches().filter(batch => {
    const linkedMedicine = medicine(state, batch.medicineId);
    const query = `${linkedMedicine?.name || ''} ${linkedMedicine?.genericName || ''} ${batch.batchNumber || ''}`.toLowerCase();
    return (!expiryFilters.query || query.includes(expiryFilters.query.toLowerCase()))
      && (expiryFilters.category === 'all' || linkedMedicine?.categoryId === Number(expiryFilters.category))
      && (expiryFilters.status === 'all' || state.getBatchExpiryStatus(batch) === expiryFilters.status);
  }).sort((left, right) => {
    const leftStatus = state.getBatchExpiryStatus(left), rightStatus = state.getBatchExpiryStatus(right);
    return (leftStatus === 'Expired' ? 0 : 1) - (rightStatus === 'Expired' ? 0 : 1)
      || new Date(left.expiryDate) - new Date(right.expiryDate)
      || left.id - right.id;
  });
  const pageFooter = (filters, total, label) => {
    const pageCount = Math.max(1, Math.ceil(total / pageSize));
    filters.page = Math.min(filters.page, pageCount);
    const start = total ? (filters.page - 1) * pageSize + 1 : 0;
    const end = Math.min(filters.page * pageSize, total);
    const pages = Array.from({ length: pageCount }, (_, index) => index + 1).map(number => `<li class="page-item${number === filters.page ? ' active' : ''}"><button type="button" class="page-link" data-alert-page="${number}"${number === filters.page ? ' aria-current="page"' : ''}>${number}</button></li>`).join('');
    return `<div class="table-footer"><span>Showing ${start}–${end} of ${total} ${label}</span><nav aria-label="${label} pagination"><ul class="pagination pagination-sm app-pagination"><li class="page-item${filters.page === 1 ? ' disabled' : ''}"><button type="button" class="page-link" data-alert-page="${filters.page - 1}"${filters.page === 1 ? ' disabled' : ''}>Previous</button></li>${pages}<li class="page-item${filters.page === pageCount ? ' disabled' : ''}"><button type="button" class="page-link" data-alert-page="${filters.page + 1}"${filters.page === pageCount ? ' disabled' : ''}>Next</button></li></ul></nav></div>`;
  };
  const categories = state => state.mockCategories.map(item => `<option value="${item.id}">${esc(item.name)}</option>`).join('');
  const resetButton = `<button type="button" class="btn btn-outline-primary" data-alert-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button>`;
  const pageHeader = (crumb, title, description, action = '') => `<header class="alerts-header"><div><nav class="medicine-breadcrumbs" aria-label="Breadcrumb">Alerts <i data-lucide="chevron-right" aria-hidden="true"></i> ${crumb}</nav><h1>${title}</h1><p>${description}</p></div>${action}</header>`;

  function lowFiltersMarkup(state) {
    return `<section class="filter-bar alerts-filter-bar mb-3" aria-label="Low stock alert filters"><div class="filter-control search-control"><label class="form-label" for="lowAlertSearch">Search medicines</label><div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input id="lowAlertSearch" class="form-control" type="search" value="${esc(lowFilters.query)}" placeholder="Medicine, generic name, strength..." autocomplete="off"></div></div><div class="filter-control"><label class="form-label" for="lowAlertCategory">Category</label><select id="lowAlertCategory" class="form-select"><option value="all">All Categories</option>${categories(state)}</select></div><div class="filter-control"><label class="form-label" for="lowAlertStatus">Stock Status</label><select id="lowAlertStatus" class="form-select"><option value="all">All Alerts</option><option value="Low Stock">Low Stock</option><option value="Out of Stock">Out of Stock</option></select></div>${resetButton}</section>`;
  }
  function expiryFiltersMarkup(state) {
    return `<section class="filter-bar alerts-filter-bar mb-3" aria-label="Expiry alert filters"><div class="filter-control search-control"><label class="form-label" for="expiryAlertSearch">Search batches</label><div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input id="expiryAlertSearch" class="form-control" type="search" value="${esc(expiryFilters.query)}" placeholder="Medicine, generic name, batch number..." autocomplete="off"></div></div><div class="filter-control"><label class="form-label" for="expiryAlertCategory">Category</label><select id="expiryAlertCategory" class="form-select"><option value="all">All Categories</option>${categories(state)}</select></div><div class="filter-control"><label class="form-label" for="expiryAlertStatus">Expiry Status</label><select id="expiryAlertStatus" class="form-select"><option value="all">All Alerts</option><option value="Expired">Expired</option><option value="Expiring Soon">Expiring Soon</option></select></div>${resetButton}</section>`;
  }
  function selectCurrent(root, selector, value) { const field = root.querySelector(selector); if (field) field.value = value; }
  function lowStock(state) {
    const rows = lowStockRows(state), allAlerts = state.getLowStockAlerts(), low = allAlerts.filter(item => state.getMedicineStockStatus(item) === 'Low Stock'), out = allAlerts.filter(item => state.getMedicineStockStatus(item) === 'Out of Stock');
    lowFilters.page = Math.min(lowFilters.page, Math.max(1, Math.ceil(rows.length / pageSize)));
    const action = state.currentRole === 'ADMIN' ? '<button type="button" class="btn btn-primary" data-alert-nav="purchases"><i data-lucide="shopping-cart" aria-hidden="true"></i>Go to Purchases</button>' : '';
    const body = rows.length ? rows.slice((lowFilters.page - 1) * pageSize, lowFilters.page * pageSize).map(item => {
      const status = state.getMedicineStockStatus(item), nearest = state.getMedicineNearestExpiry(item.id), linkedCategory = category(state, item.categoryId), actions = isOperational(state) ? `<span class="alert-row-actions"><button type="button" class="btn btn-outline-primary btn-sm" data-alert-nav="medicine" data-alert-id="${item.id}" aria-label="View ${esc(item.name)} medicine"><i data-lucide="pill" aria-hidden="true"></i>Medicine</button><button type="button" class="btn btn-outline-primary btn-sm" data-alert-nav="stock" data-alert-id="${item.id}" aria-label="View ${esc(item.name)} stock"><i data-lucide="boxes" aria-hidden="true"></i>Stock</button></span>` : '<span class="text-secondary small">Awareness only</span>';
      return `<tr><td><strong>${esc(item.name)}</strong><span class="medicine-secondary">${esc(`${item.strength || ''} · ${item.dosageForm || ''}`.replace(/^ · | · $/g, ''))}</span></td><td>${esc(linkedCategory?.name || 'Unassigned')}</td><td class="numeric"><strong>${state.getMedicineSaleableStock(item.id)}</strong></td><td class="numeric">${item.reorderLevel}</td><td>${badge(status)}</td><td>${nearest ? date(nearest.expiryDate) : 'No valid batch'}</td><td class="table-actions">${actions}</td></tr>`;
    }).join('') : `<tr><td colspan="7"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="circle-check" aria-hidden="true"></i></span><h2>${allAlerts.length ? 'No low-stock alerts match these filters.' : 'Stock levels are healthy.'}</h2><p>${allAlerts.length ? 'Try another search or reset the filters.' : 'No medicines currently require low-stock attention.'}</p></div></td></tr>`;
    return `<section class="alerts-page">${pageHeader('Low Stock', 'Low Stock Alerts', 'Monitor medicines that have reached or fallen below their reorder levels.', action)}<div class="alerts-summary"><article class="app-card alerts-summary-card warning"><span><i data-lucide="package-minus" aria-hidden="true"></i></span><div><span>Low Stock Medicines</span><strong>${low.length}</strong><small>At or below reorder level</small></div></article><article class="app-card alerts-summary-card danger"><span><i data-lucide="package-x" aria-hidden="true"></i></span><div><span>Out of Stock Medicines</span><strong>${out.length}</strong><small>No valid units available to sell</small></div></article></div>${lowFiltersMarkup(state)}<article class="app-card table-card alerts-table"><div class="alerts-table-heading"><div><h2>Medicines requiring attention</h2><p>Saleable stock is derived from valid, unexpired batches only.</p></div><span>${rows.length} alert${rows.length === 1 ? '' : 's'}</span></div><div class="table-responsive"><table class="table app-table"><thead><tr><th>Medicine</th><th>Category</th><th class="numeric">Saleable Stock</th><th class="numeric">Reorder Level</th><th>Status</th><th>Nearest Valid Expiry</th><th class="table-actions">Actions</th></tr></thead><tbody>${body}</tbody></table></div>${pageFooter(lowFilters, rows.length, 'alerts')}</article></section>`;
  }
  function expiry(state) {
    const rows = expiryRows(state), allAlerts = state.getExpiryAlertBatches(), expired = allAlerts.filter(batch => state.getBatchExpiryStatus(batch) === 'Expired'), expiring = allAlerts.filter(batch => state.getBatchExpiryStatus(batch) === 'Expiring Soon'), unitsAtRisk = allAlerts.reduce((total, batch) => total + Number(batch.quantityRemaining || 0), 0);
    expiryFilters.page = Math.min(expiryFilters.page, Math.max(1, Math.ceil(rows.length / pageSize)));
    const body = rows.length ? rows.slice((expiryFilters.page - 1) * pageSize, expiryFilters.page * pageSize).map(batch => {
      const linkedMedicine = medicine(state, batch.medicineId), status = state.getBatchExpiryStatus(batch), actions = isOperational(state) ? `<span class="alert-row-actions"><button type="button" class="btn btn-outline-primary btn-sm" data-alert-nav="batch" data-alert-id="${batch.id}" aria-label="View batch ${esc(batch.batchNumber)}"><i data-lucide="boxes" aria-hidden="true"></i>Batch</button><button type="button" class="btn btn-outline-primary btn-sm" data-alert-nav="medicine" data-alert-id="${batch.medicineId}" aria-label="View ${esc(linkedMedicine?.name || 'medicine')}"><i data-lucide="pill" aria-hidden="true"></i>Medicine</button></span>` : '<span class="text-secondary small">Awareness only</span>';
      return `<tr><td><strong>${esc(linkedMedicine?.name || 'Unavailable Medicine')}</strong><span class="medicine-secondary">${esc(linkedMedicine ? `${linkedMedicine.strength} · ${linkedMedicine.dosageForm}` : '')}</span></td><td><span class="reference">${esc(batch.batchNumber)}</span></td><td class="numeric"><strong>${batch.quantityRemaining}</strong></td><td>${date(batch.expiryDate)}<span class="alerts-days ${status === 'Expired' ? 'danger' : ''}">${daysLabel(state, batch)}</span></td><td>${daysLabel(state, batch)}</td><td>${badge(status)}</td><td class="table-actions">${actions}</td></tr>`;
    }).join('') : `<tr><td colspan="7"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="circle-check" aria-hidden="true"></i></span><h2>${allAlerts.length ? 'No expiry alerts match these filters.' : 'No expiry alerts at the moment.'}</h2><p>${allAlerts.length ? 'Try another search or reset the filters.' : 'No batches are expired or within the configured warning period.'}</p></div></td></tr>`;
    return `<section class="alerts-page">${pageHeader('Expiry Alerts', 'Expiry Alerts', 'Monitor medicine batches that are expired or approaching expiry.')}<div class="alerts-summary alerts-summary-three"><article class="app-card alerts-summary-card danger"><span><i data-lucide="triangle-alert" aria-hidden="true"></i></span><div><span>Expired Batches</span><strong>${expired.length}</strong><small>Physically present stock remains traceable</small></div></article><article class="app-card alerts-summary-card warning"><span><i data-lucide="calendar-clock" aria-hidden="true"></i></span><div><span>Expiring Soon</span><strong>${expiring.length}</strong><small>Within the configured warning window</small></div></article><article class="app-card alerts-summary-card info"><span><i data-lucide="package-search" aria-hidden="true"></i></span><div><span>Units at Risk</span><strong>${unitsAtRisk}</strong><small>Remaining units in these batches</small></div></article></div>${expiryFiltersMarkup(state)}<article class="app-card table-card alerts-table"><div class="alerts-table-heading"><div><h2>Batches requiring expiry review</h2><p>Expiry status is derived from batch expiry date and the shared warning threshold.</p></div><span>${rows.length} alert${rows.length === 1 ? '' : 's'}</span></div><div class="table-responsive"><table class="table app-table"><thead><tr><th>Medicine</th><th>Batch Number</th><th class="numeric">Quantity Remaining</th><th>Expiry Date</th><th>Days to Expiry</th><th>Expiry Status</th><th class="table-actions">Actions</th></tr></thead><tbody>${body}</tbody></table></div>${pageFooter(expiryFilters, rows.length, 'alerts')}</article></section>`;
  }
  function render(state, view) { return view === 'expiry' ? expiry(state) : lowStock(state); }
  function bind(state, view) {
    const root = document.getElementById('pageContent'), filters = view === 'expiry' ? expiryFilters : lowFilters;
    const prefix = view === 'expiry' ? 'expiryAlert' : 'lowAlert';
    selectCurrent(root, `#${prefix}Category`, filters.category); selectCurrent(root, `#${prefix}Status`, filters.status);
    root.querySelector(`#${prefix}Search`)?.addEventListener('input', event => { filters.query = event.target.value; filters.page = 1; window.PharmaCareApp.refreshPage(); const field = document.getElementById(`${prefix}Search`); field?.focus(); field?.setSelectionRange(field.value.length, field.value.length); });
    root.querySelector(`#${prefix}Category`)?.addEventListener('change', event => { filters.category = event.target.value; filters.page = 1; window.PharmaCareApp.refreshPage(); });
    root.querySelector(`#${prefix}Status`)?.addEventListener('change', event => { filters.status = event.target.value; filters.page = 1; window.PharmaCareApp.refreshPage(); });
    root.querySelector('[data-alert-action="reset"]')?.addEventListener('click', () => { Object.assign(filters, { query: '', category: 'all', status: 'all', page: 1 }); window.PharmaCareApp.refreshPage(); });
    root.querySelectorAll('[data-alert-page]').forEach(button => button.addEventListener('click', () => { filters.page = Number(button.dataset.alertPage); window.PharmaCareApp.refreshPage(); }));
    root.querySelectorAll('[data-alert-nav]').forEach(button => button.addEventListener('click', () => {
      const destination = button.dataset.alertNav;
      if (destination === 'medicine') window.PharmaCareApp.navigateMedicine('details', button.dataset.alertId);
      else if (destination === 'stock') window.PharmaCareApp.navigateStock('details', button.dataset.alertId);
      else if (destination === 'batch') window.PharmaCareBatchDetails?.open(state, button.dataset.alertId);
      else if (destination === 'purchases' && state.currentRole === 'ADMIN') window.PharmaCareApp.activatePage('purchases');
    }));
  }
  function setLowStockStatusFilter(status) {
    lowFilters.status = ['Low Stock', 'Out of Stock'].includes(status) ? status : 'all';
    lowFilters.page = 1;
  }
  function setExpiryStatusFilter(status) {
    expiryFilters.status = ['Expired', 'Expiring Soon'].includes(status) ? status : 'all';
    expiryFilters.page = 1;
  }
  return { render, bind, getLowStockRows: lowStockRows, getExpiryRows: expiryRows, setLowStockStatusFilter, setExpiryStatusFilter };
})();
