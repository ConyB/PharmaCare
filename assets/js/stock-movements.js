/* Read-only inventory audit ledger. Movement records resolve every relationship from centralized state. */
window.PharmaCareStockMovements = (() => {
  const pageSize = 10;
  let searchTerm = '', directionFilter = 'all', typeFilter = 'all', medicineFilter = 'all', userFilter = 'all', dateFilter = 'all', fromDate = '', toDate = '', currentPage = 1;
  const escapeHtml = value => String(value ?? '').replace(/[&<>'"]/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', "'": '&#39;', '"': '&quot;' }[character]));
  const date = value => new Intl.DateTimeFormat('en-UG', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(value));
  const dateTime = value => `${date(value)}<span class="movement-time">${new Intl.DateTimeFormat('en-UG', { hour: 'numeric', minute: '2-digit' }).format(new Date(value))}</span>`;
  const dateKey = value => {
    const parsed = new Date(value);
    return `${parsed.getFullYear()}-${String(parsed.getMonth() + 1).padStart(2, '0')}-${String(parsed.getDate()).padStart(2, '0')}`;
  };
  const typeLabel = type => ({ PURCHASE_RECEIPT: 'Purchase Receipt', SALE: 'Sale', ADJUSTMENT_IN: 'Adjustment In', ADJUSTMENT_OUT: 'Adjustment Out', EXPIRED: 'Expired Stock', DAMAGED: 'Damaged Stock', RETURN_IN: 'Return In', RETURN_OUT: 'Return Out' }[type] || type);
  const directionBadge = direction => `<span class="badge-status ${direction === 'IN' ? 'success' : 'danger'}"><i data-lucide="${direction === 'IN' ? 'arrow-down-to-line' : 'arrow-up-from-line'}" aria-hidden="true"></i>${direction}</span>`;
  const typeBadge = type => `<span class="badge-status ${type.includes('ADJUSTMENT') ? 'warning' : type === 'SALE' ? 'info' : 'neutral'}">${escapeHtml(typeLabel(type))}</span>`;
  const branchMovements = state => state.mockStockMovements.filter(movement => state.inBranch(movement));
  const movementTypes = state => [...new Set(branchMovements(state).map(movement => movement.movementType))];
  const rangeIsInvalid = () => Boolean(fromDate && toDate && fromDate > toDate);
  const resolve = (state, movement) => ({
    medicine: state.mockMedicines.find(item => item.id === movement.medicineId),
    batch: state.mockBatches.find(item => item.id === movement.medicineBatchId),
    user: state.mockUsers.find(item => item.id === movement.userId)
  });
  const sortedMovements = state => [...branchMovements(state)].sort((left, right) => new Date(right.occurredAt) - new Date(left.occurredAt));

  function filteredMovements(state) {
    if (rangeIsInvalid()) return [];
    const query = searchTerm.trim().toLowerCase();
    const today = dateKey(state.demoNow);
    const sevenDaysAgo = new Date(state.demoNow); sevenDaysAgo.setDate(sevenDaysAgo.getDate() - 6); sevenDaysAgo.setHours(0, 0, 0, 0);
    const thirtyDaysAgo = new Date(state.demoNow); thirtyDaysAgo.setDate(thirtyDaysAgo.getDate() - 29); thirtyDaysAgo.setHours(0, 0, 0, 0);
    const from = fromDate ? new Date(`${fromDate}T00:00:00`) : null;
    const to = toDate ? new Date(`${toDate}T23:59:59.999`) : null;
    return sortedMovements(state).filter(movement => {
      const { medicine, batch, user } = resolve(state, movement);
      const searchable = [medicine?.name, medicine?.genericName, batch?.batchNumber, movement.referenceNumber, user?.name].join(' ').toLowerCase();
      const occurredAt = new Date(movement.occurredAt);
      const matchesPreset = dateFilter === 'all' || (dateFilter === 'today' && dateKey(movement.occurredAt) === today) || (dateFilter === '7' && occurredAt >= sevenDaysAgo) || (dateFilter === '30' && occurredAt >= thirtyDaysAgo) || dateFilter === 'custom';
      return (!query || searchable.includes(query))
        && (directionFilter === 'all' || movement.direction === directionFilter)
        && (typeFilter === 'all' || movement.movementType === typeFilter)
        && (medicineFilter === 'all' || movement.medicineId === Number(medicineFilter))
        && (userFilter === 'all' || movement.userId === Number(userFilter))
        && matchesPreset
        && (!from || occurredAt >= from)
        && (!to || occurredAt <= to);
    });
  }

  function metrics(state) {
    const movements = branchMovements(state);
    return [
      ['Total Movements', movements.length, 'history'],
      ['Units Moved In', movements.filter(movement => movement.direction === 'IN').reduce((total, movement) => total + movement.quantity, 0), 'arrow-down-to-line'],
      ['Units Moved Out', movements.filter(movement => movement.direction === 'OUT').reduce((total, movement) => total + movement.quantity, 0), 'arrow-up-from-line'],
      ["Today's Movements", movements.filter(movement => dateKey(movement.occurredAt) === dateKey(state.demoNow)).length, 'calendar-days']
    ];
  }

  function filterBar(state) {
    const invalidRange = rangeIsInvalid();
    return `<section class="filter-bar movements-filter-bar mb-3" aria-label="Filter stock movements">
      <div class="filter-control search-control"><label class="form-label" for="movementSearch">Search movements</label><div class="input-icon"><i data-lucide="search" aria-hidden="true"></i><input class="form-control" id="movementSearch" value="${escapeHtml(searchTerm)}" placeholder="Medicine, batch, reference or user"></div></div>
      <div class="filter-control"><label class="form-label" for="movementDirection">Direction</label><select class="form-select" id="movementDirection"><option value="all">All Directions</option><option value="IN"${directionFilter === 'IN' ? ' selected' : ''}>Stock In</option><option value="OUT"${directionFilter === 'OUT' ? ' selected' : ''}>Stock Out</option></select></div>
      <div class="filter-control"><label class="form-label" for="movementType">Movement Type</label><select class="form-select" id="movementType"><option value="all">All Movement Types</option>${movementTypes(state).map(type => `<option value="${type}"${typeFilter === type ? ' selected' : ''}>${escapeHtml(typeLabel(type))}</option>`).join('')}</select></div>
      <div class="filter-control"><label class="form-label" for="movementMedicine">Medicine</label><select class="form-select" id="movementMedicine"><option value="all">All Medicines</option>${[...state.mockMedicines].sort((left, right) => left.name.localeCompare(right.name)).map(medicine => `<option value="${medicine.id}"${medicineFilter == medicine.id ? ' selected' : ''}>${escapeHtml(medicine.name)}</option>`).join('')}</select></div>
      <div class="filter-control"><label class="form-label" for="movementUser">Performed By</label><select class="form-select" id="movementUser"><option value="all">All Users</option>${state.mockUsers.map(user => `<option value="${user.id}"${userFilter == user.id ? ' selected' : ''}>${escapeHtml(user.name)}</option>`).join('')}</select></div>
      <div class="filter-control"><label class="form-label" for="movementDate">Date</label><select class="form-select" id="movementDate"><option value="all">All Dates</option><option value="today"${dateFilter === 'today' ? ' selected' : ''}>Today</option><option value="7"${dateFilter === '7' ? ' selected' : ''}>Last 7 Days</option><option value="30"${dateFilter === '30' ? ' selected' : ''}>Last 30 Days</option><option value="custom"${dateFilter === 'custom' ? ' selected' : ''}>Custom Range</option></select></div>
      <div class="filter-control movement-date-control"><label class="form-label" for="movementFrom">From date</label><input class="form-control${invalidRange ? ' is-invalid' : ''}" id="movementFrom" type="date" value="${fromDate}"></div>
      <div class="filter-control movement-date-control"><label class="form-label" for="movementTo">To date</label><input class="form-control${invalidRange ? ' is-invalid' : ''}" id="movementTo" type="date" value="${toDate}">${invalidRange ? '<div class="invalid-feedback d-block">From date must be before the to date.</div>' : ''}</div>
      <button class="btn btn-outline-primary" type="button" data-movement-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button>
    </section>`;
  }

  function pagination(pageCount) {
    return `<nav aria-label="Stock movement pagination"><ul class="pagination app-pagination">${Array.from({ length: pageCount }, (_, index) => index + 1).map(number => `<li class="page-item${number === currentPage ? ' active' : ''}"><button class="page-link" type="button" data-movement-page="${number}" aria-label="Page ${number}"${number === currentPage ? ' aria-current="page"' : ''}>${number}</button></li>`).join('')}</ul></nav>`;
  }

  function emptyState() {
    const hasSearch = Boolean(searchTerm.trim());
    const hasFilters = directionFilter !== 'all' || typeFilter !== 'all' || medicineFilter !== 'all' || userFilter !== 'all' || dateFilter !== 'all' || fromDate || toDate;
    const heading = hasSearch ? 'No stock movements match your search.' : hasFilters ? 'No stock movements match the selected filters.' : 'No stock movements have been recorded yet.';
    const copy = hasSearch || hasFilters ? 'Try changing your search or filters to see matching inventory history.' : 'Inventory movements will appear here when controlled stock transactions occur.';
    return `<tr><td colspan="9"><div class="empty-state"><span class="empty-state-icon"><i data-lucide="history" aria-hidden="true"></i></span><h2>${heading}</h2><p>${copy}</p>${hasFilters ? '<button type="button" class="btn btn-outline-primary mt-3" data-movement-action="reset"><i data-lucide="rotate-ccw" aria-hidden="true"></i>Reset Filters</button>' : ''}</div></td></tr>`;
  }

  function render(state) {
    const movements = filteredMovements(state);
    const pageCount = Math.max(1, Math.ceil(movements.length / pageSize));
    if (currentPage > pageCount) currentPage = pageCount;
    const pageRows = movements.slice((currentPage - 1) * pageSize, currentPage * pageSize);
    return `<section class="stock-page stock-movements-page">
      <header class="stock-header"><div><div class="medicine-breadcrumbs">Inventory <i data-lucide="chevron-right" aria-hidden="true"></i> Stock Movements</div><h1>Stock Movements</h1><p>Track inventory changes for ${escapeHtml(state.getActiveBranch()?.name || 'the active branch')}.</p></div></header>
      <div class="stock-grid movements-grid">${metrics(state).map(([label, value, icon]) => `<article class="app-card stat-card"><span class="stat-card-icon"><i data-lucide="${icon}" aria-hidden="true"></i></span><div><span class="stat-label">${label}</span><strong class="stat-value">${value}</strong></div></article>`).join('')}</div>
      ${filterBar(state)}
      <article class="app-card table-card movements-table"><div class="table-responsive"><table class="table app-table"><thead><tr><th>Date / Time</th><th>Medicine</th><th>Batch</th><th>Movement</th><th>Direction</th><th class="numeric">Quantity</th><th>Reference</th><th>Performed By</th><th class="table-actions">Actions</th></tr></thead><tbody>${pageRows.length ? pageRows.map(movement => {
        const { medicine, batch, user } = resolve(state, movement);
        return `<tr><td>${dateTime(movement.occurredAt)}</td><td><strong>${escapeHtml(medicine?.name || 'Unavailable medicine')}</strong><span class="medicine-secondary">${escapeHtml(medicine ? `${medicine.strength} · ${medicine.dosageForm}` : '')}</span></td><td>${escapeHtml(batch?.batchNumber || 'Unavailable batch')}</td><td>${typeBadge(movement.movementType)}</td><td>${directionBadge(movement.direction)}</td><td class="numeric"><strong>${movement.quantity}</strong><span class="movement-unit">${escapeHtml(medicine?.unit || 'units')}</span></td><td><span class="movement-reference">${escapeHtml(movement.referenceNumber || '—')}</span><span class="medicine-secondary">${escapeHtml(movement.referenceType || 'No source')}</span></td><td><strong>${escapeHtml(user?.name || 'Unattributed')}</strong><span class="medicine-secondary">${escapeHtml(user?.role || '')}</span></td><td class="table-actions"><button class="btn btn-outline-primary btn-icon" type="button" data-movement-view="${movement.id}" title="View movement details" aria-label="View stock movement ${movement.referenceNumber || movement.id}"><i data-lucide="eye" aria-hidden="true"></i></button></td></tr>`;
      }).join('') : emptyState()}</tbody></table></div><div class="table-footer"><span>Showing ${movements.length ? (currentPage - 1) * pageSize + 1 : 0}–${Math.min(currentPage * pageSize, movements.length)} of ${movements.length} movement${movements.length === 1 ? '' : 's'}</span><div class="d-flex align-items-center gap-2"><button class="btn btn-secondary" type="button" data-movement-page="${currentPage - 1}"${currentPage === 1 ? ' disabled' : ''}>Previous</button>${pagination(pageCount)}<button class="btn btn-secondary" type="button" data-movement-page="${currentPage + 1}"${currentPage === pageCount ? ' disabled' : ''}>Next</button></div></div></article>
    </section>`;
  }

  function openDetails(state, movementId) {
    const movement = state.mockStockMovements.find(item => item.id === Number(movementId));
    if (!movement) return window.PharmaCareComponents.showToast('error', 'Unable to load stock movement details.');
    if (!state.isRecordInActiveBranch(movement)) return window.PharmaCareComponents.showToast('error', 'This stock movement belongs to another branch. Switch branch context to view it.');
    const { medicine, batch, user } = resolve(state, movement);
    if (!medicine || !batch || !user || batch.medicineId !== movement.medicineId || Number(batch.branchId) !== Number(movement.branchId)) return window.PharmaCareComponents.showToast('error', 'Unable to load a consistent stock movement record.');
    const field = (label, value) => `<div class="category-view-item"><dt>${label}</dt><dd>${value}</dd></div>`;
    const isAdmin = state.currentRole === 'ADMIN';
    const modal = document.getElementById('appModal');
    document.getElementById('appModalTitle').textContent = 'Movement Details';
    document.getElementById('appModalBody').innerHTML = `<p class="small text-secondary mb-3">${escapeHtml(movement.referenceNumber || `Movement #${movement.id}`)} · Read-only inventory audit entry</p><dl class="category-view-list movement-detail-list">
      ${field('Medicine', `${escapeHtml(medicine.name)} <span class="text-secondary">${escapeHtml(`${medicine.strength} · ${medicine.dosageForm}`)}</span>`)}
      ${field('Batch Number', escapeHtml(batch.batchNumber))}
      ${field('Branch', escapeHtml(state.getBranchById(movement.branchId)?.name || 'Unavailable branch'))}
      ${field('Movement Type', typeBadge(movement.movementType))}
      ${field('Direction', directionBadge(movement.direction))}
      ${field('Quantity', `${movement.quantity} ${escapeHtml(medicine.unit)}`)}
      ${field('Date / Time', dateTime(movement.occurredAt))}
      ${field('Reference', escapeHtml(movement.referenceNumber || '—'))}
      ${isAdmin ? field('Reference Type', escapeHtml(movement.referenceType || '—')) : ''}
      ${field('Performed By', `${escapeHtml(user.name)} <span class="text-secondary">${escapeHtml(user.role)}</span>`)}
      ${field('Notes / Reason', escapeHtml(movement.notes || '—'))}
    </dl>`;
    const footer = document.getElementById('appModalFooter');
    footer.innerHTML = `<button type="button" class="btn btn-outline-primary" data-movement-modal-action="batch" data-batch-id="${batch.id}"><i data-lucide="boxes" aria-hidden="true"></i>View Batch</button><button type="button" class="btn btn-outline-primary" data-movement-modal-action="medicine" data-medicine-id="${medicine.id}"><i data-lucide="pill" aria-hidden="true"></i>View Medicine</button><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>`;
    footer.querySelector('[data-movement-modal-action="batch"]').addEventListener('click', () => {
      window.bootstrap.Modal.getOrCreateInstance(modal).hide();
      window.setTimeout(() => window.PharmaCareBatchDetails?.open(state, batch.id), 180);
    });
    footer.querySelector('[data-movement-modal-action="medicine"]').addEventListener('click', () => {
      window.bootstrap.Modal.getOrCreateInstance(modal).hide();
      window.setTimeout(() => window.PharmaCareApp.navigateMedicine('details', medicine.id), 180);
    });
    window.bootstrap.Modal.getOrCreateInstance(modal).show();
    window.PharmaCareComponents.refreshIcons(modal);
  }

  function reset() {
    searchTerm = ''; directionFilter = 'all'; typeFilter = 'all'; medicineFilter = 'all'; userFilter = 'all'; dateFilter = 'all'; fromDate = ''; toDate = ''; currentPage = 1;
  }
  function refreshAfterFilter() { currentPage = 1; window.PharmaCareApp.refreshPage(); }
  function bind(state) {
    const root = document.getElementById('pageContent');
    root.querySelectorAll('[data-movement-view]').forEach(button => button.addEventListener('click', () => openDetails(state, button.dataset.movementView)));
    root.querySelectorAll('[data-movement-page]').forEach(button => button.addEventListener('click', () => { currentPage = Number(button.dataset.movementPage); window.PharmaCareApp.refreshPage(); }));
    root.querySelectorAll('[data-movement-action="reset"]').forEach(button => button.addEventListener('click', () => { reset(); window.PharmaCareApp.refreshPage(); }));
    [['#movementSearch', 'search'], ['#movementDirection', 'direction'], ['#movementType', 'type'], ['#movementMedicine', 'medicine'], ['#movementUser', 'user'], ['#movementDate', 'date'], ['#movementFrom', 'from'], ['#movementTo', 'to']].forEach(([selector, key]) => {
      const control = root.querySelector(selector); if (!control) return;
      control.addEventListener(key === 'search' ? 'input' : 'change', event => {
        if (key === 'search') searchTerm = event.target.value;
        if (key === 'direction') directionFilter = event.target.value;
        if (key === 'type') typeFilter = event.target.value;
        if (key === 'medicine') medicineFilter = event.target.value;
        if (key === 'user') userFilter = event.target.value;
        if (key === 'date') dateFilter = event.target.value;
        if (key === 'from') { fromDate = event.target.value; dateFilter = 'custom'; }
        if (key === 'to') { toDate = event.target.value; dateFilter = 'custom'; }
        refreshAfterFilter();
      });
    });
  }
  return { render, bind, filteredMovements, openDetails, reset };
})();
