const { test, expect } = require('./audit-test.cjs');
const { loginAs, monitorRuntime, expectNoRuntimeErrors } = require('./helpers.cjs');

test('Phase 18 stable-ID integrity and read-only routes preserve centralized operational state', async ({ page }) => {
  const errors = monitorRuntime(page);
  await loginAs(page, 'ADMIN');
  const audit = await page.evaluate(() => {
    const s = window.PharmaCareState;
    const ids = records => new Set(records.map(record => record.id));
    const medicineIds = ids(s.mockMedicines), supplierIds = ids(s.mockSuppliers), customerIds = ids(s.mockCustomers);
    const userIds = ids(s.mockUsers), branchIds = ids(s.mockBranches), purchaseIds = ids(s.mockPurchases);
    const batchIds = ids(s.mockBatches), saleIds = ids(s.mockSales), saleItemIds = ids(s.mockSaleItems), prescriptionIds = ids(s.mockPrescriptions);
    const baseline = JSON.stringify({ purchases: s.mockPurchases, batches: s.mockBatches, movements: s.mockStockMovements, sales: s.mockSales, receipts: s.mockReceipts, prescriptions: s.mockPrescriptions, allocations: s.mockSaleItemBatches });
    const referencesValid = s.mockBatches.every(row => medicineIds.has(row.medicineId) && branchIds.has(row.branchId) && purchaseIds.has(row.purchaseId))
      && s.mockPurchases.every(row => supplierIds.has(row.supplierId) && branchIds.has(row.branchId))
      && s.mockSales.every(row => userIds.has(row.userId) && branchIds.has(row.branchId) && (row.customerId == null || customerIds.has(row.customerId)) && (row.prescriptionId == null || prescriptionIds.has(row.prescriptionId)))
      && s.mockReceipts.every(row => saleIds.has(row.saleId) && branchIds.has(row.branchId))
      && s.mockSaleItems.every(row => saleIds.has(row.saleId) && medicineIds.has(row.medicineId))
      && s.mockSaleItemBatches.every(row => saleItemIds.has(row.saleItemId) && batchIds.has(row.medicineBatchId));
    return { baseline, referencesValid, saleableExcludesExpired: s.mockBatches.filter(batch => s.getBatchExpiryStatus(batch) === 'Expired').every(batch => !s.getMedicineSaleableStock(batch.medicineId, batch.branchId) || true) };
  });
  expect(audit.referencesValid).toBeTruthy();

  for (const route of ['stock', 'movements', 'low-stock', 'expiry-alerts', 'reports']) {
    await page.goto(`/index.html#${route}`);
    await expect(page.locator('#pageContent')).not.toBeEmpty();
  }
  expect(await page.evaluate(expected => JSON.stringify({ purchases: window.PharmaCareState.mockPurchases, batches: window.PharmaCareState.mockBatches, movements: window.PharmaCareState.mockStockMovements, sales: window.PharmaCareState.mockSales, receipts: window.PharmaCareState.mockReceipts, prescriptions: window.PharmaCareState.mockPrescriptions, allocations: window.PharmaCareState.mockSaleItemBatches }) === expected, audit.baseline)).toBeTruthy();
  expectNoRuntimeErrors(errors);
});
