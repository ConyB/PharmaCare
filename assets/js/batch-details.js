/* Read-only Batch Details extension for Stock Details. Uses stable batch IDs and the global modal. */
(() => {
  const stock = window.PharmaCareStock;
  if (!stock) return;
  const originalBind = stock.bind;
  const date = value => new Intl.DateTimeFormat('en-UG', { day: '2-digit', month: 'short', year: 'numeric' }).format(new Date(value));
  const money = value => `UGX ${Number(value).toLocaleString('en-US')}`;
  const badge = (value, tone) => `<span class="badge-status ${tone}">${value}</span>`;
  const field = (label, value) => `<div class="category-view-item"><dt>${label}</dt><dd>${value}</dd></div>`;

  function openBatch(state, batchId) {
    const batch = state.mockBatches.find(item => item.id === Number(batchId));
    if (!batch) return window.PharmaCareComponents.showToast('error', 'The selected batch is no longer available.');
    if (!state.isRecordInActiveBranch(batch)) return window.PharmaCareComponents.showToast('error', 'This batch belongs to another branch. Switch branch context to view it.');
    const medicine = state.mockMedicines.find(item => item.id === batch.medicineId);
    const cashier = state.currentRole === 'CASHIER';
    const expiry = state.getBatchExpiryStatus(batch);
    const availability = batch.quantityRemaining > 0 ? 'Available' : 'Depleted';
    const saleable = batch.quantityRemaining > 0 && expiry !== 'Expired' && medicine?.status === 'Active' ? 'Saleable' : 'Not Saleable';
    const supplier = state.mockSuppliers.find(item => item.id === batch.supplierId);
    const purchase = state.mockPurchases.find(item => item.id === batch.purchaseId);
    const body = [
      field('Medicine', medicine?.name || 'Unavailable medicine'),
      field('Batch Number', batch.batchNumber),
      field('Branch', state.getBranchById(batch.branchId)?.name || 'Unavailable branch'),
      ...(!cashier ? [field('Quantity Received', batch.quantityReceived), field('Received Date', date(batch.receivedDate)), field('Manufacture Date', batch.manufactureDate ? date(batch.manufactureDate) : '—')] : []),
      field('Quantity Remaining', batch.quantityRemaining), field('Expiry Date', date(batch.expiryDate)),
      field('Expiry Status', badge(expiry, expiry === 'Safe' ? 'success' : expiry === 'Expiring Soon' ? 'warning' : 'danger')),
      field('Availability', badge(availability, availability === 'Available' ? 'success' : 'neutral')),
      field('Saleability', badge(saleable, saleable === 'Saleable' ? 'success' : 'danger')),
      ...(!cashier ? [field('Supplier', supplier?.name || '—'), field('Purchase Reference', purchase?.purchaseReference || '—'), field('Purchase Cost', money(batch.purchaseCost))] : [])
    ].join('');
    const modal = document.getElementById('appModal');
    document.getElementById('appModalTitle').textContent = 'Batch Details';
    document.getElementById('appModalBody').innerHTML = `<p class="small text-secondary mb-3">${medicine?.name || 'Medicine'} · ${batch.batchNumber}</p><dl class="category-view-list">${body}</dl>`;
    const footer = document.getElementById('appModalFooter'); footer.replaceChildren();
    const close = document.createElement('button'); close.type = 'button'; close.className = 'btn btn-secondary'; close.dataset.bsDismiss = 'modal'; close.textContent = 'Close'; footer.append(close);
    window.bootstrap.Modal.getOrCreateInstance(modal).show();
    window.PharmaCareComponents.refreshIcons(modal);
  }

  // Other read-only audit surfaces reuse this single stable-ID batch renderer.
  window.PharmaCareBatchDetails = { open: openBatch };

  stock.bind = (state, view, medicineId) => {
    originalBind(state, view, medicineId);
    if (view !== 'details') return;
    const batches = state.mockBatches.filter(batch => state.inBranch(batch) && batch.medicineId === Number(medicineId)).sort((a, b) => new Date(a.expiryDate) - new Date(b.expiryDate));
    const headerRow = document.querySelector('.stock-table thead tr');
    if (headerRow) { const header = document.createElement('th'); header.textContent = 'Actions'; headerRow.append(header); }
    document.querySelectorAll('.stock-table tbody tr').forEach((row, index) => {
      const batch = batches[index]; if (!batch) return;
      const cell = document.createElement('td');
      const button = document.createElement('button'); button.type = 'button'; button.className = 'btn btn-outline-primary btn-sm'; button.dataset.batchId = batch.id; button.setAttribute('aria-label', `View batch ${batch.batchNumber}`); button.setAttribute('title', `View batch ${batch.batchNumber}`); button.innerHTML = '<i data-lucide="eye" aria-hidden="true"></i>';
      button.addEventListener('click', () => openBatch(state, button.dataset.batchId)); cell.append(button); row.append(cell);
    });
    window.PharmaCareComponents.refreshIcons(document.getElementById('pageContent'));
  };
})();
