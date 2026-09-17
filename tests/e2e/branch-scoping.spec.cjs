const { test, expect } = require('./audit-test.cjs');
const { loginAs, monitorRuntime, openPage, chooseBranch, expectNoRuntimeErrors } = require('./helpers.cjs');

test('all operational modules resolve through the active branch while master data stays shared', async ({ page }) => {
  const errors = monitorRuntime(page);
  await loginAs(page, 'ADMIN');
  const main = await page.evaluate(() => {
    const s = window.PharmaCareState;
    return {
      branch: s.activeBranchId,
      panadol: s.getMedicineSaleableStock(101),
      panadolNearest: s.getMedicineNearestExpiry(101)?.batchNumber,
      purchases: s.mockPurchases.filter(row => s.inBranch(row)).map(row => row.purchaseReference),
      movements: s.mockStockMovements.filter(row => s.inBranch(row)).map(row => row.referenceNumber),
      sales: s.mockSales.filter(row => s.inBranch(row)).map(row => row.reference),
      prescriptions: s.mockPrescriptions.filter(row => s.inBranch(row)).map(row => row.prescriptionReference),
      low: s.getLowStockAlerts().length,
      lowOnly: s.getLowStockAlerts().filter(medicine => s.getMedicineStockStatus(medicine) === 'Low Stock').length,
      expiry: s.getExpiryAlertBatches().length,
      expiringOnly: s.getExpiryAlertBatches().filter(batch => s.getBatchExpiryStatus(batch) === 'Expiring Soon').length,
      masters: [s.mockCategories.length, s.mockMedicines.length, s.mockSuppliers.length, s.mockCustomers.length]
    };
  });
  await chooseBranch(page, 'Ntinda Branch');
  const ntinda = await page.evaluate(() => {
    const s = window.PharmaCareState;
    return {
      branch: s.activeBranchId,
      panadol: s.getMedicineSaleableStock(101),
      panadolNearest: s.getMedicineNearestExpiry(101)?.batchNumber,
      purchases: s.mockPurchases.filter(row => s.inBranch(row)).map(row => row.purchaseReference),
      movements: s.mockStockMovements.filter(row => s.inBranch(row)).map(row => row.referenceNumber),
      sales: s.mockSales.filter(row => s.inBranch(row)).map(row => row.reference),
      prescriptions: s.mockPrescriptions.filter(row => s.inBranch(row)).map(row => row.prescriptionReference),
      low: s.getLowStockAlerts().length,
      lowOnly: s.getLowStockAlerts().filter(medicine => s.getMedicineStockStatus(medicine) === 'Low Stock').length,
      expiry: s.getExpiryAlertBatches().length,
      expiringOnly: s.getExpiryAlertBatches().filter(batch => s.getBatchExpiryStatus(batch) === 'Expiring Soon').length,
      masters: [s.mockCategories.length, s.mockMedicines.length, s.mockSuppliers.length, s.mockCustomers.length],
      invalidBranches: {
        purchases: s.mockPurchases.filter(row => s.inBranch(row)).some(row => row.branchId !== 2),
        batches: s.mockBatches.filter(row => s.inBranch(row)).some(row => row.branchId !== 2),
        movements: s.mockStockMovements.filter(row => s.inBranch(row)).some(row => row.branchId !== 2),
        sales: s.mockSales.filter(row => s.inBranch(row)).some(row => row.branchId !== 2),
        prescriptions: s.mockPrescriptions.filter(row => s.inBranch(row)).some(row => row.branchId !== 2)
      }
    };
  });
  expect(ntinda.branch).toBe(2);
  expect(ntinda.masters).toEqual(main.masters);
  expect(ntinda.panadol).not.toBe(main.panadol);
  expect(ntinda.panadolNearest).not.toBe(main.panadolNearest);
  expect(ntinda.purchases).toContain('PUR-2026-000007');
  expect(ntinda.purchases).not.toContain('PUR-2026-000001');
  expect(ntinda.movements).toContain('PUR-2026-000007');
  expect(Object.values(ntinda.invalidBranches)).not.toContain(true);
  await expect(page.locator('.stat-card').filter({ hasText: 'Low Stock Medicines' }).locator('.stat-value')).toHaveText(String(ntinda.lowOnly));
  await expect(page.locator('.stat-card').filter({ hasText: 'Expiring Batches' }).locator('.stat-value')).toHaveText(String(ntinda.expiringOnly));

  await openPage(page, 'Current Stock');
  await expect(page.locator('#pageContent h1')).toHaveText('Current Stock');
  await page.locator('#stockSearch').fill('Panadol');
  await expect(page.locator('tbody')).toContainText('Panadol');
  await openPage(page, 'Stock Movements');
  await expect(page.locator('tbody')).toContainText('PUR-2026-000007');
  await expect(page.locator('tbody')).not.toContainText('PUR-2026-000001');
  await openPage(page, 'Sales History');
  await expect(page.locator('#pageContent')).not.toContainText('SAL-2026-000001');
  await openPage(page, 'Receipts');
  await expect(page.locator('#pageContent')).not.toContainText('RCP-2026-000001');
  await openPage(page, 'Prescriptions');
  await expect(page.locator('#pageContent')).not.toContainText('PRE-2026-000001');
  await openPage(page, 'Low Stock');
  expect(Number(await page.locator('.alerts-summary-card').first().locator('strong').innerText())).toBe(ntinda.lowOnly);
  await openPage(page, 'Expiry Alerts');
  expect(Number(await page.locator('.alerts-summary-card.warning strong').innerText())).toBe(ntinda.expiringOnly);
  const alertTotal = await page.locator('tbody tr').count();
  expect(alertTotal === ntinda.expiry || (ntinda.expiry === 0 && alertTotal === 1)).toBeTruthy();

  for (const moduleName of ['Categories', 'Medicines', 'Suppliers', 'Customers']) {
    await openPage(page, moduleName);
    await expect(page.locator('#pageContent h1').first()).toContainText(moduleName);
  }
  expectNoRuntimeErrors(errors);
});

test('branch switching repeatedly does not accumulate duplicate change handlers', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  for (let index = 0; index < 8; index += 1) {
    await chooseBranch(page, index % 2 ? 'Main Branch' : 'Ntinda Branch');
    await expect(page.locator('#activeBranch')).toHaveCount(1);
    await expect(page.locator('.app-topbar .topbar-branch')).toHaveCount(1);
  }
  const audit = await page.evaluate(() => ({
    branchId: window.PharmaCareState.activeBranchId,
    selectors: document.querySelectorAll('#activeBranch').length,
    sidebars: document.querySelectorAll('#appSidebar').length,
    topbars: document.querySelectorAll('#appTopbar').length
  }));
  expect(audit).toEqual({ branchId: 1, selectors: 1, sidebars: 1, topbars: 1 });
});

test('cashier history and direct record access remain ownership and branch constrained', async ({ page }) => {
  await loginAs(page, 'CASHIER');
  await openPage(page, 'Sales History');
  await expect(page.locator('#pageContent')).not.toContainText('SAL-2026-000004');
  await page.goto('/index.html#sale-details/4');
  await expect(page.getByRole('heading', { name: 'Access Denied' })).toBeVisible();
  await page.goto('/index.html#sale-details/6');
  await expect(page.getByRole('heading', { name: 'Sale Details' })).toBeVisible();
  await page.goto('/index.html#sale-receipt/999999');
  await expect(page.getByRole('heading', { name: 'Receipt not found.' })).toBeVisible();
});

test('sales and receipt filters retain branch scope and receipt finances remain unchanged', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await openPage(page, 'Sales History');
  await page.locator('#salesSearch').fill('SAL-2026-000006');
  await page.locator('#salesPayment').selectOption('Mobile Money');
  await page.locator('#salesStatus').selectOption('Completed');
  await page.locator('#salesDate').selectOption('today');
  await expect(page.locator('tbody tr')).toHaveCount(1);
  await expect(page.locator('tbody')).toContainText('SAL-2026-000006');
  await page.getByRole('button', { name: 'Reset Filters' }).click();
  await expect(page.getByRole('button', { name: 'Page 2' })).toBeEnabled();
  await page.getByRole('button', { name: 'Page 2' }).click();
  await expect(page.locator('.table-footer')).toContainText('of 12 sales');

  await openPage(page, 'Receipts');
  const receipt = await page.evaluate(() => {
    const state = window.PharmaCareState;
    const sale = state.mockSales.find(row => row.id === 4);
    const receiptRow = state.mockReceipts.find(row => row.saleId === sale.id);
    return { id: receiptRow.id, reference: receiptRow.reference, saleReference: sale.reference, payment: sale.paymentMethod, total: sale.totalAmount, paid: sale.amountPaid ?? sale.totalAmount, change: sale.changeAmount || 0, itemNames: state.mockSaleItems.filter(item => item.saleId === sale.id).map(item => state.mockMedicines.find(medicine => medicine.id === item.medicineId).name) };
  });
  await page.locator('#receiptSearch').fill(receipt.reference);
  await page.locator('#receiptPayment').selectOption(receipt.payment);
  await expect(page.locator('tbody tr')).toHaveCount(1);
  await page.locator('[data-receipt-view]').click();
  const body = page.locator('.receipt');
  await expect(body).toContainText(receipt.saleReference);
  await expect(body).toContainText(`UGX ${receipt.total.toLocaleString('en-US')}`);
  await expect(body).toContainText(receipt.payment);
  await expect(body).toContainText(`Paid UGX ${receipt.paid.toLocaleString('en-US')}`);
  await expect(body).toContainText(`Change UGX ${receipt.change.toLocaleString('en-US')}`);
  for (const medicine of receipt.itemNames) await expect(body).toContainText(medicine);
});

test('purchase, stock, sale, receipt, and prescription detail routes preserve branch context on reload', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  const receiptId = await page.evaluate(() => window.PharmaCareState.mockReceipts.find(row => row.saleId === 4).id);

  await page.goto('/index.html#stock-details/101');
  await expect(page.locator('#pageContent h1')).toContainText('Panadol');
  await expect(page.locator('#pageContent')).toContainText('Main Branch');
  await page.reload();
  await expect(page).toHaveURL(/#stock-details\/101$/);

  await page.goto('/index.html#batch-details/201');
  await expect(page.locator('#appModal')).toBeVisible();
  await expect(page.locator('#appModal')).toContainText('Batch Details');
  await expect(page.locator('#appModal')).toContainText('Main Branch');
  await page.reload();
  await expect(page).toHaveURL(/#batch-details\/201$/);
  await expect(page.locator('#appModal')).toBeVisible();
  await page.locator('#appModalFooter').getByRole('button', { name: 'Close', exact: true }).click();

  await page.goto('/index.html#sale-details/4');
  await expect(page.getByRole('heading', { name: 'Sale Details' })).toBeVisible();
  await page.reload();
  await expect(page).toHaveURL(/#sale-details\/4$/);

  await page.goto(`/index.html#sale-receipt/${receiptId}`);
  await expect(page.locator('.receipt')).toContainText('Main Branch');
  await page.reload();
  await expect(page.locator('.receipt')).toBeVisible();

  await page.goto('/index.html#prescription-details/601');
  await expect(page.locator('#pageContent')).toContainText('PRE-2026-000601');
  await page.reload();
  await expect(page).toHaveURL(/#prescription-details\/601$/);

  await chooseBranch(page, 'Ntinda Branch');
  await expect(page).toHaveURL(/#prescriptions$/);
  await page.goto('/index.html#purchase-details/1');
  await expect(page.locator('#pageContent')).toContainText('belongs to another branch');
  await page.goto('/index.html#sale-details/4');
  await expect(page.getByRole('heading', { name: 'Access Denied' })).toBeVisible();
  await page.goto(`/index.html#sale-receipt/${receiptId}`);
  await expect(page.getByRole('heading', { name: 'Access Denied' })).toBeVisible();
  await page.goto('/index.html#prescription-details/601');
  await expect(page.locator('#pageContent')).toContainText('Prescription not found.');
  await page.goto('/index.html#stock-details/101');
  await expect(page.locator('#pageContent')).toContainText('Ntinda Branch');
  await expect(page.locator('#pageContent')).toContainText('PAN-NTD-01');
  await page.goto('/index.html#batch-details/201');
  await expect(page).toHaveURL(/#stock$/);
  await expect(page.locator('#appModal')).toBeHidden();
  await page.goto('/index.html#batch-details/213');
  await expect(page.locator('#appModal')).toContainText('Ntinda Branch');
});
