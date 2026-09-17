const { test, expect } = require('./audit-test.cjs');
const { loginAs, monitorRuntime, openPage, chooseBranch, takeAuditScreenshot, expectNoRuntimeErrors } = require('./helpers.cjs');

test('purchase receiving creates one branch-owned graph and completes the Ntinda procurement-to-sale trace', async ({ page }, testInfo) => {
  const errors = monitorRuntime(page);
  await loginAs(page, 'ADMIN');
  await chooseBranch(page, 'Ntinda Branch');
  const mainStockBefore = await page.evaluate(() => window.PharmaCareState.getMedicineSaleableStock(101, 1));
  await openPage(page, 'Purchases');
  await page.getByRole('button', { name: 'New Purchase', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'New Purchase' })).toBeVisible();
  await page.locator('#purchaseSupplier').selectOption('301');
  await page.locator('#purchaseInvoice').fill('AUDIT-RECEIVE-01');
  const item = page.locator('#purchaseItems tr').first();
  await item.locator('[name="medicine_id"]').selectOption('101');
  await item.locator('[name="quantity_ordered"]').fill('6');
  await item.locator('[name="unit_cost"]').fill('1700');
  await page.locator('#purchaseForm').getByRole('button', { name: 'Create Draft Purchase' }).click();
  const draft = await page.evaluate(() => {
    const records = window.PharmaCareState.mockPurchases;
    const record = records.reduce((latest, row) => row.id > latest.id ? row : latest);
    return { id: record.id, reference: record.purchaseReference, branchId: record.branchId, status: record.status };
  });
  expect(draft.branchId).toBe(2);
  expect(draft.status).toBe('Draft');
  await page.getByRole('button', { name: 'Receive Stock', exact: true }).click();
  const receiving = page.locator('.receiving-item').first();
  await receiving.locator('[name="batch_number"]').fill('AUDIT-NTD-A');
  await receiving.locator('[name="quantity_received"]').fill('2');
  await receiving.locator('[name="expiry_date"]').fill('2026-12-15');
  await receiving.getByRole('button', { name: 'Add Batch' }).click();
  const rows = receiving.locator('[data-batch-row]');
  await rows.nth(1).locator('[name="batch_number"]').fill('AUDIT-NTD-B');
  await rows.nth(1).locator('[name="quantity_received"]').fill('4');
  await rows.nth(1).locator('[name="expiry_date"]').fill('2027-03-15');
  await page.locator('#receiveForm').getByRole('button', { name: 'Receive Stock' }).click();
  await page.locator('#confirmModal').getByRole('button', { name: 'Receive Stock' }).click();
  await expect(page.locator('#pageContent')).toContainText('Received');

  const graph = await page.evaluate(id => {
    const s = window.PharmaCareState;
    const purchase = s.mockPurchases.find(row => row.id === id);
    const items = s.mockPurchaseItems.filter(row => row.purchaseId === id);
    const batches = s.mockBatches.filter(row => row.purchaseId === id);
    const movements = s.mockStockMovements.filter(row => row.referenceType === 'Purchase' && row.referenceId === id);
    return {
      purchase: { branchId: purchase.branchId, status: purchase.status },
      received: items.map(row => row.quantityReceived),
      batches: batches.map(row => ({ id: row.id, batchNumber: row.batchNumber, branchId: row.branchId, quantity: row.quantityReceived })),
      movements: movements.map(row => ({ id: row.id, referenceNumber: row.referenceNumber, branchId: row.branchId, quantity: row.quantity, batchId: row.medicineBatchId }))
    };
  }, draft.id);
  expect(graph.purchase).toEqual({ branchId: 2, status: 'Received' });
  expect(graph.received).toEqual([6]);
  expect(graph.batches.map(row => ({ branchId: row.branchId, quantity: row.quantity }))).toEqual([{ branchId: 2, quantity: 2 }, { branchId: 2, quantity: 4 }]);
  expect(graph.movements).toHaveLength(2);
  expect(graph.movements.every(row => row.branchId === 2)).toBeTruthy();
  expect(new Set(graph.movements.map(row => row.batchId)).size).toBe(2);

  await page.reload();
  await expect(page.locator('#pageContent')).toContainText(draft.reference);
  await chooseBranch(page, 'Main Branch');
  await expect(page.locator('#pageContent h1')).toHaveText('Purchases');
  await expect(page.locator('#pageContent')).not.toContainText(draft.reference);
  await chooseBranch(page, 'Ntinda Branch');
  await expect(page.locator('#pageContent')).toContainText(draft.reference);

  await page.evaluate(receivedIds => {
    const state = window.PharmaCareState;
    state.mockBatches.filter(batch => batch.branchId === 2 && batch.medicineId === 101 && !receivedIds.includes(batch.id)).forEach(batch => { batch.quantityRemaining = 0; });
    window.PharmaCareApp.activatePage('pos');
  }, graph.batches.map(row => row.id));
  await page.locator('.pos-medicine').filter({ hasText: 'Panadol' }).first().click();
  await page.locator('[data-quantity="101"]').fill('3');
  await page.locator('[data-quantity="101"]').press('Tab');
  const saleTotal = Number((await page.locator('.pos-total strong').innerText()).replace(/[^0-9]/g, ''));
  await page.locator('#posAmount').fill(String(saleTotal));
  await page.locator('#completeSale').click();
  await page.locator('#confirmModalAction').click();
  await expect(page.locator('.receipt')).toContainText('Ntinda Branch');
  const trace = await page.evaluate(({ purchaseId, batchIds }) => {
    const state = window.PharmaCareState;
    const sale = state.mockSales.at(-1);
    const saleItems = state.mockSaleItems.filter(item => item.saleId === sale.id);
    const allocations = state.mockSaleItemBatches.filter(link => saleItems.some(item => item.id === link.saleItemId));
    const purchaseMovements = state.mockStockMovements.filter(row => row.referenceType === 'Purchase' && row.referenceId === purchaseId);
    const saleMovements = state.mockStockMovements.filter(row => row.referenceType === 'Sale' && row.referenceId === sale.id);
    const receipt = state.mockReceipts.find(row => row.saleId === sale.id);
    return {
      purchase: state.mockPurchases.find(row => row.id === purchaseId),
      batches: state.mockBatches.filter(row => batchIds.includes(row.id)),
      purchaseMovements,
      sale,
      allocations,
      saleMovements,
      receipt,
      allocationBatchBranches: allocations.map(link => state.mockBatches.find(batch => batch.id === link.medicineBatchId)?.branchId),
      mainStockAfter: state.getMedicineSaleableStock(101, 1)
    };
  }, { purchaseId: draft.id, batchIds: graph.batches.map(row => row.id) });
  expect(trace.mainStockAfter).toBe(mainStockBefore);
  expect(trace.allocations.map(row => row.medicineBatchId)).toEqual(graph.batches.map(row => row.id));
  expect([
    trace.purchase.branchId,
    ...trace.batches.map(row => row.branchId),
    ...trace.purchaseMovements.map(row => row.branchId),
    trace.sale.branchId,
    ...trace.allocationBatchBranches,
    ...trace.saleMovements.map(row => row.branchId),
    trace.receipt.branchId
  ].every(id => id === 2)).toBeTruthy();
  await testInfo.attach('ntinda-e2e-trace', {
    body: JSON.stringify({
      purchase: trace.purchase.purchaseReference,
      batches: trace.batches.map(row => row.batchNumber),
      purchaseMovements: trace.purchaseMovements.map(row => row.id),
      sale: trace.sale.reference,
      saleMovements: trace.saleMovements.map(row => row.id),
      receipt: trace.receipt.reference
    }, null, 2),
    contentType: 'application/json'
  });
  expectNoRuntimeErrors(errors);
});

test('POS uses branch-local FEFO, commits once, and links sale, receipt, movements, and allocation', async ({ page }, testInfo) => {
  const errors = monitorRuntime(page);
  await loginAs(page, 'ADMIN');
  await chooseBranch(page, 'Ntinda Branch');
  await page.evaluate(() => {
    const s = window.PharmaCareState;
    s.mockBatches.filter(batch => batch.branchId === 2 && batch.medicineId === 101).forEach(batch => { batch.quantityRemaining = 0; });
    s.mockBatches.push(
      { id: 9001, branchId: 2, medicineId: 101, purchaseItemId: 1013, supplierId: 301, purchaseId: 7, batchNumber: 'FEFO-EARLY', quantityReceived: 2, quantityRemaining: 2, receivedDate: '2026-09-01T08:00:00', expiryDate: '2026-10-10T12:00:00', purchaseCost: 1700 },
      { id: 9002, branchId: 2, medicineId: 101, purchaseItemId: 1013, supplierId: 301, purchaseId: 7, batchNumber: 'FEFO-LATE', quantityReceived: 5, quantityRemaining: 5, receivedDate: '2026-09-02T08:00:00', expiryDate: '2026-12-10T12:00:00', purchaseCost: 1700 },
      { id: 9003, branchId: 1, medicineId: 101, purchaseItemId: 1001, supplierId: 301, purchaseId: 1, batchNumber: 'WRONG-BRANCH', quantityReceived: 99, quantityRemaining: 99, receivedDate: '2026-09-01T08:00:00', expiryDate: '2026-09-20T12:00:00', purchaseCost: 1600 }
    );
    window.__salesBefore = s.mockSales.length;
    window.PharmaCareApp.activatePage('pos');
  });
  const panadol = page.locator('.pos-medicine').filter({ hasText: 'Panadol' }).first();
  await panadol.click();
  await page.locator('[data-quantity="101"]').fill('4');
  await page.locator('[data-quantity="101"]').press('Tab');
  const total = Number((await page.locator('.pos-total strong').innerText()).replace(/[^0-9]/g, ''));
  await page.locator('#posAmount').fill(String(total + 5000));
  await expect(page.locator('.pos-change strong')).toHaveText('UGX 5,000');
  await page.locator('#completeSale').evaluate(button => { button.click(); button.click(); });
  await expect(page.locator('#confirmModal')).toBeVisible();
  await page.locator('#confirmModalAction').click();
  await expect(page.locator('#confirmModal')).toBeHidden();
  await expect(page.locator('.receipt')).toBeVisible();

  const committed = await page.evaluate(() => {
    const s = window.PharmaCareState;
    const sale = s.mockSales.at(-1);
    const items = s.mockSaleItems.filter(row => row.saleId === sale.id);
    const links = s.mockSaleItemBatches.filter(link => items.some(item => item.id === link.saleItemId));
    const movements = s.mockStockMovements.filter(row => row.referenceType === 'Sale' && row.referenceId === sale.id);
    const receipts = s.mockReceipts.filter(row => row.saleId === sale.id);
    return {
      salesDelta: s.mockSales.length - window.__salesBefore,
      sale: { id: sale.id, branchId: sale.branchId, reference: sale.reference },
      links: links.map(row => ({ batchId: row.medicineBatchId, quantity: row.quantity })),
      movements: movements.map(row => ({ branchId: row.branchId, batchId: row.medicineBatchId, quantity: row.quantity })),
      receipts: receipts.map(row => ({ branchId: row.branchId, saleId: row.saleId })),
      remaining: [s.mockBatches.find(row => row.id === 9001).quantityRemaining, s.mockBatches.find(row => row.id === 9002).quantityRemaining]
    };
  });
  expect(committed.salesDelta).toBe(1);
  expect(committed.sale.branchId).toBe(2);
  expect(committed.links).toEqual([{ batchId: 9001, quantity: 2 }, { batchId: 9002, quantity: 2 }]);
  expect(committed.movements).toEqual([{ branchId: 2, batchId: 9001, quantity: 2 }, { branchId: 2, batchId: 9002, quantity: 2 }]);
  expect(committed.receipts).toEqual([{ branchId: 2, saleId: committed.sale.id }]);
  expect(committed.remaining).toEqual([0, 3]);
  await expect(page.locator('.receipt')).toContainText('Ntinda Branch');
  await takeAuditScreenshot(page, testInfo, 'ntinda-fefo-sale-receipt');
  await page.reload();
  await expect(page.locator('.receipt')).toContainText(committed.sale.reference);
  expect(await page.evaluate(id => ({
    sales: window.PharmaCareState.mockSales.filter(row => row.id === id).length,
    receipts: window.PharmaCareState.mockReceipts.filter(row => row.saleId === id).length,
    branchId: window.PharmaCareState.mockSales.find(row => row.id === id)?.branchId
  }), committed.sale.id)).toEqual({ sales: 1, receipts: 1, branchId: 2 });

  await chooseBranch(page, 'Main Branch');
  await openPage(page, 'Sales History');
  await expect(page.locator('#pageContent')).not.toContainText(committed.sale.reference);
  await chooseBranch(page, 'Ntinda Branch');
  await expect(page.locator('#pageContent')).toContainText(committed.sale.reference);
  expectNoRuntimeErrors(errors);
});

test('Main cannot consume Ntinda stock and the same request succeeds only after an authorized branch switch', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await page.evaluate(() => {
    const state = window.PharmaCareState;
    state.mockBatches.filter(batch => batch.medicineId === 101).forEach(batch => { batch.quantityRemaining = 0; });
    const main = state.mockBatches.find(batch => batch.id === 201);
    const ntinda = state.mockBatches.find(batch => batch.id === 213);
    Object.assign(main, { quantityRemaining: 5, expiryDate: '2027-06-01T12:00:00' });
    Object.assign(ntinda, { quantityRemaining: 100, expiryDate: '2027-06-01T12:00:00' });
    window.__negativeCounts = [state.mockSales.length, state.mockReceipts.length, state.mockStockMovements.length];
    window.PharmaCareApp.activatePage('pos');
  });
  await page.locator('.pos-medicine').filter({ hasText: 'Panadol' }).first().click();
  await page.locator('[data-quantity="101"]').fill('20');
  await page.locator('[data-quantity="101"]').press('Tab');
  await expect(page.getByText('Only 5 saleable units are currently available.')).toBeVisible();
  await expect(page.locator('[data-quantity="101"]')).toHaveValue('1');
  expect(await page.evaluate(() => {
    const state = window.PharmaCareState;
    return [state.getMedicineSaleableStock(101, 1), state.getMedicineSaleableStock(101, 2), state.mockSales.length, state.mockReceipts.length, state.mockStockMovements.length];
  })).toEqual([5, 100, ...(await page.evaluate(() => window.__negativeCounts))]);

  await chooseBranch(page, 'Ntinda Branch');
  await expect(page.getByText('The uncommitted sale was cleared when the branch changed.')).toBeVisible();
  await page.locator('.pos-medicine').filter({ hasText: 'Panadol' }).first().click();
  await page.locator('[data-quantity="101"]').fill('20');
  await page.locator('[data-quantity="101"]').press('Tab');
  await expect(page.locator('[data-quantity="101"]')).toHaveValue('20');
  const total = Number((await page.locator('.pos-total strong').innerText()).replace(/[^0-9]/g, ''));
  await page.locator('#posAmount').fill(String(total));
  await page.locator('#completeSale').click();
  await page.locator('#confirmModalAction').click();
  const result = await page.evaluate(() => {
    const state = window.PharmaCareState;
    const sale = state.mockSales.at(-1);
    const items = state.mockSaleItems.filter(item => item.saleId === sale.id);
    const allocations = state.mockSaleItemBatches.filter(link => items.some(item => item.id === link.saleItemId));
    return {
      main: state.getMedicineSaleableStock(101, 1),
      ntinda: state.getMedicineSaleableStock(101, 2),
      saleBranch: sale.branchId,
      allocationBranches: allocations.map(link => state.mockBatches.find(batch => batch.id === link.medicineBatchId).branchId),
      receipts: state.mockReceipts.filter(receipt => receipt.saleId === sale.id).length,
      saleMovements: state.mockStockMovements.filter(movement => movement.referenceType === 'Sale' && movement.referenceId === sale.id).length
    };
  });
  expect(result).toEqual({ main: 5, ntinda: 80, saleBranch: 2, allocationBranches: [2], receipts: 1, saleMovements: 1 });
});

test('failed checkout and invalid receiving leave all committed collections unchanged', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await chooseBranch(page, 'Ntinda Branch');
  await openPage(page, 'Point of Sale');
  await page.locator('.pos-medicine').filter({ hasText: 'Panadol' }).first().click();
  await page.locator('#posAmount').fill('0');
  await expect(page.locator('#completeSale')).toBeDisabled();
  const before = await page.evaluate(() => {
    const s = window.PharmaCareState;
    return [s.mockSales.length, s.mockReceipts.length, s.mockStockMovements.length, s.mockSaleItemBatches.length];
  });
  const total = Number((await page.locator('.pos-total strong').innerText()).replace(/[^0-9]/g, ''));
  await page.locator('#posAmount').fill(String(total));
  await page.locator('#completeSale').click();
  await page.evaluate(() => window.PharmaCareState.mockBatches.filter(batch => batch.branchId === 2 && batch.medicineId === 101).forEach(batch => { batch.quantityRemaining = 0; }));
  await page.locator('#confirmModalAction').click();
  await expect(page.locator('#posError')).toContainText('Stock or medicine status changed.');
  expect(await page.evaluate(() => {
    const s = window.PharmaCareState;
    return [s.mockSales.length, s.mockReceipts.length, s.mockStockMovements.length, s.mockSaleItemBatches.length];
  })).toEqual(before);

  await chooseBranch(page, 'Main Branch');
  await page.evaluate(() => window.PharmaCareApp.navigatePurchase('receive', 5));
  const batchCount = await page.evaluate(() => window.PharmaCareState.mockBatches.length);
  const movementCount = await page.evaluate(() => window.PharmaCareState.mockStockMovements.length);
  const firstItem = page.locator('.receiving-item').first();
  await firstItem.locator('[name="batch_number"]').fill('INVALID-TOTAL');
  await firstItem.locator('[name="quantity_received"]').fill('1');
  await page.locator('.receiving-item').nth(1).locator('[name="batch_number"]').fill('INVALID-TOTAL-2');
  await page.locator('#receiveForm').getByRole('button', { name: 'Receive Stock' }).click();
  await expect(firstItem.locator('[data-item-error]')).toContainText('Batch quantities must total exactly');
  expect(await page.evaluate(() => [window.PharmaCareState.mockBatches.length, window.PharmaCareState.mockStockMovements.length, window.PharmaCareState.mockPurchases.find(row => row.id === 5).status])).toEqual([batchCount, movementCount, 'Draft']);
});

test('prescription dispensing remains branch-local and cannot complete twice', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await chooseBranch(page, 'Ntinda Branch');
  await page.evaluate(() => {
    const s = window.PharmaCareState;
    const today = s.demoNow.toISOString();
    s.mockPrescriptions.push({ id: 999, branchId: 2, customerId: 401, createdBy: 1, prescriptionReference: 'PRE-2026-000999', prescriberName: 'Dr Audit', prescriptionDate: today.slice(0, 10), status: 'Pending', notes: 'Automated branch test', createdAt: today, updatedAt: today });
    s.mockPrescriptionItems.push({ id: 9991, prescriptionId: 999, medicineId: 101, quantity: 1, dosageInstructions: 'Once', duration: '1 day', notes: '' });
    window.PharmaCareApp.navigatePrescription('details', 999);
  });
  await page.getByRole('button', { name: 'Dispense Prescription' }).click();
  await expect(page.getByRole('heading', { name: 'Prescription Dispensing' })).toBeVisible();
  const total = Number((await page.locator('.pos-total strong').innerText()).replace(/[^0-9]/g, ''));
  await page.locator('#posAmount').fill(String(total));
  await page.locator('#completeSale').click();
  await page.locator('#confirmModalAction').click();
  await expect(page.locator('.receipt')).toBeVisible();
  const result = await page.evaluate(() => {
    const s = window.PharmaCareState;
    const sales = s.mockSales.filter(row => row.prescriptionId === 999 && row.status === 'Completed');
    const sale = sales[0];
    return { count: sales.length, status: s.mockPrescriptions.find(row => row.id === 999).status, branchId: sale?.branchId, receipts: s.mockReceipts.filter(row => row.saleId === sale?.id).length, movements: s.mockStockMovements.filter(row => row.referenceType === 'Sale' && row.referenceId === sale?.id).every(row => row.branchId === 2) };
  });
  expect(result).toEqual({ count: 1, status: 'Dispensed', branchId: 2, receipts: 1, movements: true });
  await page.evaluate(() => window.PharmaCareApp.navigatePrescription('details', 999));
  await expect(page.getByRole('button', { name: 'Dispense Prescription' })).toHaveCount(0);
});

test('a Main prescription cannot consume Ntinda stock or survive a branch switch as a dispensing draft', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  const saleCount = await page.evaluate(() => {
    const state = window.PharmaCareState;
    state.mockBatches.filter(batch => batch.medicineId === 101).forEach(batch => { batch.quantityRemaining = 0; });
    Object.assign(state.mockBatches.find(batch => batch.id === 201), { quantityRemaining: 5, expiryDate: '2027-06-01T12:00:00' });
    Object.assign(state.mockBatches.find(batch => batch.id === 213), { quantityRemaining: 100, expiryDate: '2027-06-01T12:00:00' });
    const today = state.demoNow.toISOString();
    state.mockPrescriptions.push({ id: 998, branchId: 1, customerId: 401, createdBy: 1, prescriptionReference: 'PRE-2026-000998', prescriberName: 'Dr Branch Guard', prescriptionDate: today.slice(0, 10), status: 'Pending', notes: '', createdAt: today, updatedAt: today });
    state.mockPrescriptionItems.push({ id: 9981, prescriptionId: 998, medicineId: 101, quantity: 20, dosageInstructions: 'As directed', duration: '1 day', notes: '' });
    window.PharmaCareApp.navigatePrescription('details', 998);
    return state.mockSales.length;
  });
  await page.getByRole('button', { name: 'Dispense Prescription' }).click();
  const total = Number((await page.locator('.pos-total strong').innerText()).replace(/[^0-9]/g, ''));
  await page.locator('#posAmount').fill(String(total));
  await page.locator('#completeSale').click();
  await page.locator('#confirmModalAction').click();
  await expect(page.locator('#posError')).toContainText('Stock or medicine status changed.');
  expect(await page.evaluate(() => window.PharmaCareState.mockSales.length)).toBe(saleCount);
  expect(await page.evaluate(() => window.PharmaCareState.mockPrescriptions.find(row => row.id === 998).status)).toBe('Pending');

  await chooseBranch(page, 'Ntinda Branch');
  await expect(page.getByRole('heading', { name: 'Point of Sale' })).toBeVisible();
  await expect(page.locator('.cart-lines')).toContainText('Your cart is empty.');
  expect(await page.evaluate(() => ({
    sales: window.PharmaCareState.mockSales.length,
    status: window.PharmaCareState.mockPrescriptions.find(row => row.id === 998).status,
    main: window.PharmaCareState.getMedicineSaleableStock(101, 1),
    ntinda: window.PharmaCareState.getMedicineSaleableStock(101, 2)
  }))).toEqual({ sales: saleCount, status: 'Pending', main: 5, ntinda: 100 });
});

test('Main Branch representative purchase and multi-batch sale history remains internally consistent', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  const result = await page.evaluate(() => {
    const state = window.PharmaCareState;
    const purchase = state.mockPurchases.find(row => row.id === 1);
    const batches = state.mockBatches.filter(row => row.purchaseId === purchase.id);
    const purchaseMovements = state.mockStockMovements.filter(row => row.referenceType === 'Purchase' && row.referenceId === purchase.id);
    const sale = state.mockSales.find(row => row.id === 6);
    const items = state.mockSaleItems.filter(row => row.saleId === sale.id);
    const allocations = state.mockSaleItemBatches.filter(link => items.some(item => item.id === link.saleItemId));
    const saleMovements = state.mockStockMovements.filter(row => row.referenceType === 'Sale' && row.referenceId === sale.id);
    const receipt = state.mockReceipts.find(row => row.saleId === sale.id);
    return {
      branchIds: [purchase.branchId, ...batches.map(row => row.branchId), ...purchaseMovements.map(row => row.branchId), sale.branchId, ...allocations.map(link => state.mockBatches.find(batch => batch.id === link.medicineBatchId).branchId), ...saleMovements.map(row => row.branchId), receipt.branchId],
      allocated: allocations.reduce((sum, row) => sum + row.quantity, 0),
      sold: items.reduce((sum, row) => sum + row.quantity, 0),
      receiptTotal: receipt.totalAmount,
      saleTotal: sale.totalAmount
    };
  });
  expect(result.branchIds.every(id => id === 1)).toBeTruthy();
  expect(result.allocated).toBe(result.sold);
  expect(result.receiptTotal).toBe(result.saleTotal);
});
