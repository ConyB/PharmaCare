const { test, expect } = require('./audit-test.cjs');
const { loginAs, chooseBranch, takeAuditScreenshot } = require('./helpers.cjs');

const reportRoute = '/index.html#reports';
const reportTab = (page, name) => page.locator(`.report-tabs [data-report-tab="${name}"]`);
const moneyNumber = value => Number(String(value).replace(/[^0-9.-]/g, ''));

async function openReports(page) {
  await page.goto(reportRoute);
  await expect(page.locator('.reports-page')).toBeVisible();
}
async function chooseReport(page, name) {
  await reportTab(page, name).click();
  await expect(reportTab(page, name)).toHaveClass(/is-active/);
}
async function setScope(page, value) {
  await page.locator('#reportScope').selectOption(value);
  await expect(page.locator('#reportScope')).toHaveValue(value);
}
async function setPeriod(page, value) {
  await page.locator('#reportPeriod').selectOption(value);
  await expect(page.locator('#reportPeriod')).toHaveValue(value);
}
async function sourceSnapshot(page) {
  return page.evaluate(() => {
    const state = window.PharmaCareState;
    return {
      sales: state.mockSales.length,
      purchases: state.mockPurchases.length,
      batches: state.mockBatches.length,
      quantities: state.mockBatches.map(batch => [batch.id, batch.quantityRemaining]),
      movements: state.mockStockMovements.length,
      receipts: state.mockReceipts.length,
      prescriptions: state.mockPrescriptions.length,
      branches: state.mockBranches.map(branch => ({ id: branch.id, name: branch.name, status: branch.status }))
    };
  });
}
async function setAllBranchesSales(page) {
  await chooseReport(page, 'sales');
  await setScope(page, 'all');
  await setPeriod(page, 'last30');
}

test('reports authorize roles and retain a separate report-only branch scope', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await openReports(page);
  await expect(page.getByRole('button', { name: 'Reports', exact: true })).toBeVisible();
  await expect(page.locator('#reportScope')).toHaveValue('current');
  await expect(page.locator('#reportScope option[value="all"]')).toHaveText('All Branches');
  await expect(page.locator('[data-report-tab]')).toHaveCount(13); // six cards plus seven report tabs

  await chooseBranch(page, 'Ntinda Branch');
  await expect(page.locator('#reportScope option:checked')).toContainText('Ntinda Branch');
  await setAllBranchesSales(page);
  const allBranchSafety = await page.evaluate(() => ({
    active: window.PharmaCareState.activeBranchId,
    reportScope: window.PharmaCareReports.reportBranchScope,
    fakeBranch: window.PharmaCareState.mockBranches.some(branch => branch.name === 'All Branches' || branch.id === 'all')
  }));
  expect(allBranchSafety).toEqual({ active: 2, reportScope: 'all', fakeBranch: false });
  await page.getByRole('button', { name: 'Point of Sale', exact: true }).click();
  await expect(page.locator('#pageContent h1')).toHaveText('Point of Sale');
  expect(await page.evaluate(() => window.PharmaCareState.activeBranchId)).toBe(2);
  await page.goto('/index.html#purchases');
  await expect(page.locator('#pageContent h1')).toHaveText('Purchases');
  expect(await page.evaluate(() => window.PharmaCareState.activeBranchId)).toBe(2);

  await page.goto('/login.html');
  await loginAs(page, 'PHARMACIST');
  await openReports(page);
  await expect(page.locator('#reportScope')).toBeDisabled();
  await expect(page.locator('#reportScope option')).toHaveCount(1);
  await expect(page.locator('#reportScope')).toHaveValue('current');
  await expect(reportTab(page, 'purchases')).toBeVisible();
  await expect(page.locator('#reportScope option[value="all"]')).toHaveCount(0);

  await page.goto('/login.html');
  await loginAs(page, 'CASHIER');
  await openReports(page);
  await expect(reportTab(page, 'sales')).toBeVisible();
  await expect(reportTab(page, 'inventory')).toHaveCount(0);
  await expect(page.locator('#reportScope')).toBeDisabled();
  await chooseReport(page, 'sales');
  const cashierSafety = await page.evaluate(() => ({
    role: window.PharmaCareState.currentRole,
    ownSalesOnly: [...document.querySelectorAll('[data-report-sale]')].every(button => {
      const sale = window.PharmaCareState.mockSales.find(item => item.id === Number(button.dataset.reportSale));
      return sale && sale.userId === window.PharmaCareState.currentUser.id;
    })
  }));
  expect(cashierSafety).toEqual({ role: 'CASHIER', ownSalesOnly: true });
});

test('all-branch reports retain inactive branch history without enabling inactive operations', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await openReports(page);
  const historical = await page.evaluate(() => {
    const state = window.PharmaCareState;
    const ntinda = state.mockBranches.find(item => item.id === 2);
    const purchase = state.mockPurchases.find(item => item.branchId === 2);
    ntinda.status = 'Inactive';
    window.PharmaCareApp.refreshTopbar();
    return purchase.purchaseReference;
  });
  await chooseReport(page, 'purchases');
  await setScope(page, 'all');
  await setPeriod(page, 'last30');
  await page.locator('#reportSearch').fill(historical);
  await expect(page.locator('.app-table tbody')).toContainText('Ntinda Branch');
  await expect(page.locator('.app-table tbody')).toContainText(historical);
  expect(await page.evaluate(() => ({
    operationallySelectable: [...document.querySelectorAll('#activeBranch option')].some(option => option.value === '2'),
    activeBranch: window.PharmaCareState.activeBranchId
  }))).toEqual({ operationallySelectable: false, activeBranch: 1 });
  await page.evaluate(() => { window.PharmaCareState.mockBranches.find(item => item.id === 2).status = 'Active'; });
});

test('sales and purchase reports reconcile historical source data, filters, details, and CSV', async ({ page }, testInfo) => {
  await loginAs(page, 'ADMIN');
  await openReports(page);
  await setAllBranchesSales(page);
  const salesExpected = await page.evaluate(() => {
    const state = window.PharmaCareState;
    const today = new Date(); today.setHours(0, 0, 0, 0);
    const start = new Date(today); start.setDate(start.getDate() - 29);
    const qualifying = state.mockSales.filter(sale => new Date(sale.saleDate || sale.soldAt || sale.createdAt) >= start);
    const completed = qualifying.filter(sale => sale.status === 'Completed');
    const summarize = rows => ({ count: rows.length, revenue: rows.reduce((sum, sale) => sum + Number(sale.totalAmount || sale.total || 0), 0) });
    return {
      main: summarize(completed.filter(sale => sale.branchId === 1)),
      ntinda: summarize(completed.filter(sale => sale.branchId === 2)),
      all: summarize(completed),
      cancelled: qualifying.filter(sale => sale.status === 'Cancelled').reduce((sum, sale) => sum + Number(sale.totalAmount || 0), 0),
      reference: completed.find(sale => sale.branchId === 1)?.saleReference || completed.find(sale => sale.branchId === 1)?.reference
    };
  });
  const displayed = {
    revenue: moneyNumber(await page.locator('.stat-card').filter({ hasText: 'Sales Revenue' }).locator('.stat-value').innerText()),
    count: Number(await page.locator('.stat-card').filter({ hasText: 'Completed Transactions' }).locator('.stat-value').innerText())
  };
  expect(displayed).toEqual({ revenue: salesExpected.all.revenue, count: salesExpected.all.count });
  expect(salesExpected.all.count).toBe(salesExpected.main.count + salesExpected.ntinda.count);
  expect(salesExpected.all.revenue).toBe(salesExpected.main.revenue + salesExpected.ntinda.revenue);
  expect(displayed.revenue).not.toBe(salesExpected.all.revenue + salesExpected.cancelled);
  await expect(page.locator('.app-table thead')).toContainText('Branch');
  await takeAuditScreenshot(page, testInfo, 'reports-all-branches-sales');

  const beforePriceChange = displayed.revenue;
  await page.evaluate(() => { window.PharmaCareState.mockMedicines.find(item => item.id === 101).sellingPrice = 999999; });
  await page.locator('[data-report-action="reset"]').click();
  await setAllBranchesSales(page);
  expect(moneyNumber(await page.locator('.stat-card').filter({ hasText: 'Sales Revenue' }).locator('.stat-value').innerText())).toBe(beforePriceChange);
  await page.evaluate(() => { window.PharmaCareState.mockMedicines.find(item => item.id === 101).sellingPrice = 3000; });

  await page.locator('#reportPayment').selectOption('Cash');
  expect(await page.locator('.app-table tbody tr').evaluateAll(rows => rows.every(row => row.children[5].textContent.trim() === 'Cash'))).toBeTruthy();
  await page.locator('#reportPayment').selectOption('Mobile Money');
  expect(await page.locator('.app-table tbody tr').evaluateAll(rows => rows.every(row => row.children[5].textContent.trim() === 'Mobile Money'))).toBeTruthy();
  await page.locator('[data-report-action="reset"]').click();
  await setAllBranchesSales(page);
  await page.locator('#reportSearch').fill(salesExpected.reference);
  await expect(page.locator('[data-report-sale]')).toHaveCount(1);
  await page.locator('[data-report-sale]').click();
  await expect(page.getByRole('heading', { name: 'Sale Details' })).toBeVisible();
  await expect(page.locator('#pageContent')).toContainText(salesExpected.reference);

  await openReports(page);
  await setAllBranchesSales(page);
  const download = page.waitForEvent('download');
  await page.locator('[data-report-action="export"]').click();
  const csv = await download;
  const csvPath = await csv.path();
  expect(csv.suggestedFilename()).toContain('all-branches');
  const csvText = await require('node:fs').promises.readFile(csvPath, 'utf8');
  expect(csvText.split(/\r?\n/)[0]).toContain('Branch');
  expect(csvText.split(/\r?\n/).filter(Boolean).length - 1).toBe(salesExpected.all.count + 1); // includes the cancelled report row

  await chooseReport(page, 'purchases');
  await setScope(page, 'all');
  await setPeriod(page, 'last30');
  const purchaseExpected = await page.evaluate(() => {
    const state = window.PharmaCareState;
    const today = new Date(); today.setHours(0, 0, 0, 0);
    const start = new Date(today); start.setDate(start.getDate() - 29);
    const rows = state.mockPurchases.filter(item => new Date(item.purchaseDate || item.createdAt) >= start);
    const summarize = data => ({ count: data.length, receivedValue: data.filter(item => item.status === 'Received').reduce((sum, item) => sum + Number(item.totalAmount || 0), 0) });
    return { main: summarize(rows.filter(item => item.branchId === 1)), ntinda: summarize(rows.filter(item => item.branchId === 2)), all: summarize(rows), reference: rows.find(item => item.branchId === 1)?.purchaseReference };
  });
  expect(Number(await page.locator('.stat-card').filter({ hasText: 'Total Purchases' }).locator('.stat-value').innerText())).toBe(purchaseExpected.all.count);
  expect(moneyNumber(await page.locator('.stat-card').filter({ hasText: 'Purchase Value' }).locator('.stat-value').innerText())).toBe(purchaseExpected.all.receivedValue);
  expect(purchaseExpected.all.count).toBe(purchaseExpected.main.count + purchaseExpected.ntinda.count);
  await page.locator('#reportStatus').selectOption('Received');
  await expect(page.locator('.app-table tbody')).not.toContainText('Draft');
  await page.locator('[data-report-action="reset"]').click();
  await chooseReport(page, 'purchases');
  await setScope(page, 'all');
  await setPeriod(page, 'last30');
  await page.locator('#reportSearch').fill(purchaseExpected.reference);
  await page.locator('[data-report-purchase]').click();
  await expect(page.locator('#pageContent')).toContainText(purchaseExpected.reference);
});

test('inventory, alerts, expiry, and movement reports use shared branch-aware helpers', async ({ page }, testInfo) => {
  await loginAs(page, 'ADMIN');
  await openReports(page);
  await chooseReport(page, 'inventory');
  const inventoryExpected = await page.evaluate(() => {
    const state = window.PharmaCareState;
    const item = state.mockMedicines.find(row => row.id === 101);
    return {
      main: { physical: state.getMedicinePhysicalStock(item.id, 1), saleable: state.getMedicineSaleableStock(item.id, 1), status: state.getMedicineStockStatus(item, 1), expiry: state.getMedicineNearestExpiry(item.id, 1)?.batchNumber },
      ntinda: { physical: state.getMedicinePhysicalStock(item.id, 2), saleable: state.getMedicineSaleableStock(item.id, 2), status: state.getMedicineStockStatus(item, 2), expiry: state.getMedicineNearestExpiry(item.id, 2)?.batchNumber }
    };
  });
  await page.locator('#reportSearch').fill('Panadol');
  await expect(page.locator('.app-table tbody')).toContainText(String(inventoryExpected.main.physical));
  await expect(page.locator('.app-table tbody')).toContainText(String(inventoryExpected.main.saleable));
  await expect(page.locator('.app-table tbody')).toContainText(inventoryExpected.main.status);
  await page.locator('[data-report-stock="101"]').click();
  await expect(page.locator('#pageContent h1')).toContainText('Panadol');

  await openReports(page);
  await chooseReport(page, 'inventory');
  await setScope(page, 'all');
  await page.locator('#reportSearch').fill('Panadol');
  const allInventory = await page.locator('.app-table tbody').innerText();
  expect(allInventory).toContain('Main Branch');
  expect(allInventory).toContain('Ntinda Branch');
  expect(allInventory).toContain(String(inventoryExpected.main.saleable));
  expect(allInventory).toContain(String(inventoryExpected.ntinda.saleable));
  await takeAuditScreenshot(page, testInfo, 'reports-all-branches-inventory');

  const originalPanadol = await page.evaluate(() => window.PharmaCareState.mockBatches.filter(batch => batch.medicineId === 101).map(batch => [batch.id, batch.quantityRemaining]));
  await page.evaluate(() => {
    const state = window.PharmaCareState;
    state.mockBatches.filter(batch => batch.branchId === 1 && batch.medicineId === 101).forEach(batch => { batch.quantityRemaining = 0; });
    state.mockBatches.find(batch => batch.branchId === 1 && batch.medicineId === 101).quantityRemaining = 5;
    state.mockBatches.find(batch => batch.branchId === 2 && batch.medicineId === 101).quantityRemaining = 100;
  });
  await page.locator('#reportSearch').fill('Panadol');
  const criticalInventory = await page.locator('.app-table tbody').innerText();
  expect(criticalInventory).toContain('Main Branch');
  expect(criticalInventory).toContain('Low Stock');
  expect(criticalInventory).toContain('Ntinda Branch');
  expect(criticalInventory).toContain('In Stock');

  await chooseReport(page, 'lowStock');
  await setScope(page, 'all');
  await page.locator('#reportSearch').fill('Panadol');
  const criticalLow = await page.locator('.app-table tbody').innerText();
  expect(criticalLow).toContain('Main Branch');
  expect(criticalLow).toContain('Low Stock');
  expect(criticalLow).not.toMatch(/Ntinda Branch[\s\S]*Panadol/);
  await page.evaluate(entries => { const state = window.PharmaCareState; entries.forEach(([id, quantity]) => { state.mockBatches.find(batch => batch.id === id).quantityRemaining = quantity; }); }, originalPanadol);

  await openReports(page);
  await chooseReport(page, 'expiry');
  await setScope(page, 'all');
  const expiryExpected = await page.evaluate(() => {
    const state = window.PharmaCareState;
    const rows = state.mockBranches.flatMap(branch => state.getExpiryAlertBatches(branch.id).map(batch => ({ branchId: branch.id, id: batch.id, quantity: batch.quantityRemaining, status: state.getBatchExpiryStatus(batch) })));
    return { count: rows.length, units: rows.reduce((sum, row) => sum + row.quantity, 0), ntinda: rows.filter(row => row.branchId === 2).length };
  });
  expect(Number(await page.locator('.stat-card').filter({ hasText: 'Units at Risk' }).locator('.stat-value').innerText())).toBe(expiryExpected.units);
  expect(Number(await page.locator('.stat-card').filter({ hasText: 'Affected Batches' }).locator('.stat-value').innerText())).toBe(expiryExpected.count);
  expect(await page.locator('.app-table tbody').innerText()).not.toContain('PAN-NTD-01');
  await takeAuditScreenshot(page, testInfo, 'reports-all-branches-expiry');

  await chooseReport(page, 'movements');
  await setScope(page, 'all');
  await setPeriod(page, 'last30');
  const movementExpected = await page.evaluate(() => {
    const state = window.PharmaCareState;
    const today = new Date(); today.setHours(0, 0, 0, 0);
    const start = new Date(today); start.setDate(start.getDate() - 29);
    return state.mockStockMovements.filter(row => new Date(row.occurredAt) >= start).length;
  });
  expect(Number(await page.locator('.stat-card').filter({ hasText: 'Movement Records' }).locator('.stat-value').innerText())).toBe(movementExpected);
  await page.locator('#reportMovement').selectOption('SALE');
  await expect(page.locator('.app-table tbody')).not.toContainText('PURCHASE RECEIPT');
});

test('report filters, print media, responsive rendering, and report interactions do not mutate sources', async ({ page }, testInfo) => {
  await loginAs(page, 'ADMIN');
  const before = await sourceSnapshot(page);
  await openReports(page);
  await chooseReport(page, 'sales');
  await setScope(page, 'all');
  await setPeriod(page, 'custom');
  const tomorrow = new Date(Date.now() + 86400000).toISOString().slice(0, 10);
  const yesterday = new Date(Date.now() - 86400000).toISOString().slice(0, 10);
  await page.locator('#reportFrom').fill(tomorrow);
  await page.locator('#reportTo').fill(yesterday);
  await expect(page.locator('.report-validation')).toContainText('Start date cannot be after end date.');
  await page.locator('[data-report-action="reset"]').click();
  await expect(page.locator('#reportPeriod')).toHaveValue('last30');
  for (const period of ['today', 'last7', 'month']) {
    await setPeriod(page, period);
    await expect(page.locator('.report-print-header')).toContainText(period === 'today' ? 'Today' : period === 'last7' ? 'Last 7 Days' : 'This Month');
  }
  await setAllBranchesSales(page);
  await page.locator('.page-item.active + .page-item [data-report-page="2"]').click();
  await expect(page.locator('.table-footer')).toContainText('Showing 9');
  await page.emulateMedia({ media: 'print' });
  const printState = await page.evaluate(() => ({
    sidebar: getComputedStyle(document.getElementById('appSidebar')).display,
    topbar: getComputedStyle(document.getElementById('appTopbar')).display,
    footer: getComputedStyle(document.getElementById('appFooter')).display,
    filters: getComputedStyle(document.querySelector('.report-toolbar')).display,
    pagination: getComputedStyle(document.querySelector('.table-footer')).display,
    title: getComputedStyle(document.querySelector('.report-print-header')).display,
    table: getComputedStyle(document.querySelector('.app-table')).display,
    reportFooter: getComputedStyle(document.querySelector('.report-print-footer')).display
  }));
  expect(printState).toEqual({ sidebar: 'none', topbar: 'none', footer: 'none', filters: 'none', pagination: 'none', title: 'flex', table: 'table', reportFooter: 'block' });
  await expect(page.locator('.report-print-header')).toContainText('All Branches');
  await takeAuditScreenshot(page, testInfo, 'reports-sales-print-media');
  await page.emulateMedia({ media: 'screen' });

  for (const viewport of [
    [1440, 900], [1366, 768], [1280, 720], [768, 1024], [375, 812], [390, 844], [430, 932]
  ]) {
    await page.setViewportSize({ width: viewport[0], height: viewport[1] });
    for (const report of ['overview', 'sales', 'inventory', 'purchases', 'lowStock', 'expiry', 'movements']) {
      await page.goto(reportRoute);
      await chooseReport(page, report);
      const geometry = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }));
      expect(geometry.scroll, `${viewport.join('x')} overflow for ${report}`).toBeLessThanOrEqual(geometry.client + 1);
    }
  }
  await page.setViewportSize({ width: 390, height: 844 });
  await openReports(page);
  await expect(page.locator('[data-report-action="print"]')).toBeVisible();
  await takeAuditScreenshot(page, testInfo, 'reports-mobile');
  const after = await sourceSnapshot(page);
  expect(after).toEqual(before);
});
