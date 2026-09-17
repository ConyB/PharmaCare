const { test, expect } = require('./audit-test.cjs');
const { loginAs, chooseBranch, monitorRuntime, takeAuditScreenshot, expectNoRuntimeErrors } = require('./helpers.cjs');

const faviconPath = 'assets/images/JOCINA_logo.png';
const settingsRoute = '/index.html#settings';
const pngB = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScL0dQAAAABJRU5ErkJggg==', 'base64');

async function openSettings(page) {
  await page.goto(settingsRoute);
  await expect(page.locator('.settings-page')).toBeVisible();
}

async function saveProfile(page, values = {}) {
  if (values.name !== undefined) await page.locator('#settingName').fill(values.name);
  if (values.phone !== undefined) await page.locator('#settingPhone').fill(values.phone);
  if (values.address !== undefined) await page.locator('#settingAddress').fill(values.address);
  await page.locator('#settingsProfile').getByRole('button', { name: 'Save Pharmacy Profile' }).click();
}

async function saveExpiry(page, value) {
  await page.locator('#expiryWarningDays').fill(String(value));
  await page.locator('#settingsInventory').getByRole('button', { name: 'Save Inventory Settings' }).click();
}

test('system settings is administrator-only with correct persistent browser identity', async ({ page }) => {
  const errors = monitorRuntime(page);

  await page.goto('/login.html');
  await expect(page).toHaveTitle('Login | JOCINA Pharmacy');
  await expect(page.locator('link[rel="icon"]')).toHaveAttribute('href', faviconPath);
  expect((await page.request.get(`/${faviconPath}`)).ok()).toBeTruthy();

  await loginAs(page, 'ADMIN');
  await page.goto(settingsRoute);
  await expect(page).toHaveTitle('System Settings | JOCINA Pharmacy');
  await expect(page.getByRole('button', { name: 'System Settings', exact: true })).toBeVisible();
  await expect(page.locator('.settings-page')).toBeVisible();

  for (const role of ['PHARMACIST', 'CASHIER']) {
    await loginAs(page, role);
    await expect(page.getByRole('button', { name: 'System Settings', exact: true })).toHaveCount(0);
    await page.goto(settingsRoute);
    await expect(page).toHaveURL(/#dashboard$/);
    await expect(page.locator('.settings-page')).toHaveCount(0);
    await expect(page.locator('#pageContent h1')).toContainText('Welcome back');
  }

  expectNoRuntimeErrors(errors);
});

test('centralized organization settings propagate without changing branch or transaction history', async ({ page }, testInfo) => {
  const errors = monitorRuntime(page);
  await loginAs(page, 'ADMIN');
  await openSettings(page);
  const before = await page.evaluate(() => {
    const s = window.PharmaCareState;
    const ntindaReceipt = { id: 9901, reference: 'RCP-AUDIT-NTD', saleId: 9900, branchId: 2, issuedAt: new Date().toISOString(), totalAmount: 0 };
    s.mockSales.push({ id: 9900, reference: 'SAL-AUDIT-NTD', branchId: 2, userId: 1, customerId: null, paymentMethod: 'Cash', soldAt: ntindaReceipt.issuedAt, status: 'Completed', items: [], totalAmount: 0, amountPaid: 0, changeAmount: 0 });
    s.mockReceipts.push(ntindaReceipt);
    return {
      branches: s.mockBranches.map(({ id, name, phone, address }) => ({ id, name, phone, address })),
      transactions: [s.mockSales.length, s.mockPurchases.length, s.mockReceipts.length, s.mockPrescriptions.length, s.mockStockMovements.length, s.mockSaleItemBatches.length],
      receipt: structuredClone(s.mockReceipts[0]),
      sale: structuredClone(s.mockSales.find(row => row.id === s.mockReceipts[0].saleId))
    };
  });

  await saveProfile(page, { name: 'JOCINA Pharmacy Test', phone: '+256 700 999 000', address: 'Organization House, Kampala' });
  await expect(page.locator('.app-toast').filter({ hasText: 'Pharmacy profile updated successfully.' })).toHaveCount(1);
  await expect(page.locator('.sidebar-brand')).toContainText('JOCINA Pharmacy Test');
  await page.goto('/index.html#reports');
  await expect(page.locator('.report-print-header')).toContainText('JOCINA Pharmacy Test');
  await expect(page.locator('.report-print-footer')).toContainText('JOCINA Pharmacy Test');

  const receiptIds = await page.evaluate(() => {
    const s = window.PharmaCareState;
    return {
      main: s.mockReceipts.find(receipt => s.mockSales.find(sale => sale.id === receipt.saleId)?.branchId === 1).id,
      ntinda: s.mockReceipts.find(receipt => s.mockSales.find(sale => sale.id === receipt.saleId)?.branchId === 2).id
    };
  });
  await chooseBranch(page, 'Ntinda Branch');
  await page.goto(`/index.html#sale-receipt/${receiptIds.main}`);
  await expect(page.locator('.receipt')).toContainText('JOCINA Pharmacy Test');
  await expect(page.locator('.receipt')).toContainText('Main Branch');
  await chooseBranch(page, 'Main Branch');
  await page.goto(`/index.html#sale-receipt/${receiptIds.ntinda}`);
  await expect(page.locator('.receipt')).toContainText('Ntinda Branch');

  await openSettings(page);
  await page.locator('#receiptFooter').fill('Audit receipt footer');
  await page.locator('#settingsReceipt').getByRole('button', { name: 'Save Receipt Settings' }).click();
  await page.goto(`/index.html#sale-receipt/${receiptIds.main}`);
  await expect(page.locator('.receipt')).toContainText('Audit receipt footer');
  await expect(page.locator('#appFooter')).toContainText('Developed with');
  await expect(page.locator('#appFooter')).toContainText('BaCorn Tech');

  await openSettings(page);
  await page.locator('#logoFile').setInputFiles('assets/images/JOCINA_logo.png');
  await page.locator('#settingsBrand').getByRole('button', { name: 'Save Branding' }).click();
  await expect(page.locator('.sidebar-brand img')).toBeVisible();
  const logoA = await page.locator('.sidebar-brand img').getAttribute('src');
  await page.reload();
  await expect(page.locator('.sidebar-brand img')).toHaveAttribute('src', logoA);
  await takeAuditScreenshot(page, testInfo, 'settings-branded-desktop');

  await page.locator('#accountTrigger').click();
  await page.getByRole('menuitem', { name: 'Logout' }).click();
  await page.locator('#confirmModal').getByRole('button', { name: 'Log Out' }).click();
  await expect(page.locator('[data-pharmacy-brand]').first()).toContainText('JOCINA Pharmacy Test');
  await expect(page.locator('[data-pharmacy-logo] img').first()).toBeVisible();

  await loginAs(page, 'ADMIN');
  await openSettings(page);
  await page.locator('#logoFile').setInputFiles({ name: 'logo-b.png', mimeType: 'image/png', buffer: pngB });
  await page.locator('#settingsBrand').getByRole('button', { name: 'Save Branding' }).click();
  await expect(page.locator('.sidebar-brand img')).not.toHaveAttribute('src', logoA);
  const logoB = await page.locator('.sidebar-brand img').getAttribute('src');
  await page.goto('/login.html');
  await expect(page.locator('[data-pharmacy-logo] img').first()).toHaveAttribute('src', logoB);

  await loginAs(page, 'ADMIN');
  await openSettings(page);
  await page.locator('#logoFile').setInputFiles({ name: 'not-a-logo.txt', mimeType: 'text/plain', buffer: Buffer.from('not an image') });
  await page.locator('#settingsBrand').getByRole('button', { name: 'Save Branding' }).click();
  await expect(page.locator('[data-error-for="logoFile"]')).toContainText('Use PNG, JPG or WEBP up to 1 MB.');
  expect(await page.evaluate(() => window.PharmaCareState.mockSettings.logoPath)).toBe(logoB);
  await page.getByRole('button', { name: 'Remove Logo' }).click();
  await expect(page.locator('.brand-preview img')).toHaveCount(0);
  await expect(page.locator('.brand-preview')).toContainText('JO');

  const after = await page.evaluate(() => {
    const s = window.PharmaCareState;
    return {
      branches: s.mockBranches.map(({ id, name, phone, address }) => ({ id, name, phone, address })),
      transactions: [s.mockSales.length, s.mockPurchases.length, s.mockReceipts.length, s.mockPrescriptions.length, s.mockStockMovements.length, s.mockSaleItemBatches.length],
      receipt: structuredClone(s.mockReceipts[0]),
      sale: structuredClone(s.mockSales.find(row => row.id === s.mockReceipts[0].saleId))
    };
  });
  expect(after.branches).toEqual(before.branches);
  expect(after.transactions).toEqual(before.transactions);
  expect(after.receipt).toEqual(before.receipt);
  expect(after.sale).toEqual(before.sale);
  expectNoRuntimeErrors(errors);
});

test('expiry policy, receipt print layout, responsive settings, and safe rendering remain consistent', async ({ page }, testInfo) => {
  const errors = monitorRuntime(page);
  await loginAs(page, 'ADMIN');
  await openSettings(page);
  const fixture = await page.evaluate(() => {
    const s = window.PharmaCareState;
    const id = Math.max(...s.mockBatches.map(batch => batch.id)) + 1;
    const expiryDate = new Date(); expiryDate.setDate(expiryDate.getDate() + 45);
    s.mockBatches.push({ id, branchId: 1, medicineId: 101, batchNumber: 'EXP-AUDIT-45', expiryDate: expiryDate.toISOString(), quantityRemaining: 7, purchaseItemId: 0 });
    return { id, expiryDate: expiryDate.toISOString(), transactions: [s.mockSales.length, s.mockPurchases.length, s.mockReceipts.length, s.mockPrescriptions.length, s.mockStockMovements.length, s.mockSaleItemBatches.length] };
  });

  await saveExpiry(page, 30);
  expect(await page.evaluate(id => window.PharmaCareState.getBatchExpiryStatus(window.PharmaCareState.mockBatches.find(batch => batch.id === id)), fixture.id)).toBe('Safe');
  await saveExpiry(page, 60);
  expect(await page.evaluate(id => window.PharmaCareState.getBatchExpiryStatus(window.PharmaCareState.mockBatches.find(batch => batch.id === id)), fixture.id)).toBe('Expiring Soon');
  await page.goto('/index.html#expiry-alerts');
  await page.locator('#expiryAlertSearch').fill('EXP-AUDIT-45');
  await expect(page.locator('#pageContent')).toContainText('EXP-AUDIT-45');
  await page.goto('/index.html#reports');
  await page.getByRole('button', { name: 'Expiry Report', exact: true }).click();
  await page.locator('#reportSearch').fill('EXP-AUDIT-45');
  await expect(page.locator('#pageContent')).toContainText('EXP-AUDIT-45');
  expect(await page.evaluate(({ id, expiryDate, transactions }) => {
    const s = window.PharmaCareState, batch = s.mockBatches.find(row => row.id === id);
    return batch.expiryDate === expiryDate && batch.quantityRemaining === 7 && JSON.stringify([s.mockSales.length, s.mockPurchases.length, s.mockReceipts.length, s.mockPrescriptions.length, s.mockStockMovements.length, s.mockSaleItemBatches.length]) === JSON.stringify(transactions);
  }, fixture)).toBeTruthy();

  await openSettings(page);
  for (const invalid of ['-1', '0', '30.5']) {
    await saveExpiry(page, invalid);
    expect(await page.locator('#expiryWarningDays').evaluate(field => !field.checkValidity())).toBeTruthy();
    expect(await page.evaluate(() => window.PharmaCareState.mockSettings.expiryWarningDays)).toBe(60);
  }
  await saveProfile(page, { name: '<JOCINA & "Safe">' });
  await expect(page.locator('.sidebar-brand strong')).toHaveText('<JOCINA & "Safe">');
  expect(await page.locator('.sidebar-brand script').count()).toBe(0);
  await page.locator('#receiptFooter').fill('<b>Safe footer</b>');
  await page.locator('#settingsReceipt').getByRole('button', { name: 'Save Receipt Settings' }).click();
  const receiptId = await page.evaluate(() => window.PharmaCareState.mockReceipts[0].id);
  await page.goto(`/index.html#sale-receipt/${receiptId}`);
  await expect(page.locator('.receipt')).toContainText('<b>Safe footer</b>');
  await expect(page.locator('.receipt b')).toHaveCount(0);

  await page.goto(settingsRoute);
  await page.locator('#logoFile').setInputFiles('assets/images/JOCINA_logo.png');
  await page.locator('#settingsBrand').getByRole('button', { name: 'Save Branding' }).click();
  await page.goto(`/index.html#sale-receipt/${receiptId}`);
  const screenLogo = await page.locator('.receipt-logo').boundingBox();
  expect(screenLogo.width).toBeLessThanOrEqual(110);
  expect(screenLogo.height).toBeLessThanOrEqual(100);
  await page.emulateMedia({ media: 'print' });
  const print = await page.evaluate(() => {
    const logo = document.querySelector('.receipt-logo');
    const box = logo.getBoundingClientRect();
    return {
      logo: { width: box.width, height: box.height, fit: getComputedStyle(logo).objectFit },
      sidebar: getComputedStyle(document.getElementById('appSidebar')).display,
      topbar: getComputedStyle(document.getElementById('appTopbar')).display,
      footer: getComputedStyle(document.getElementById('appFooter')).display,
      actions: getComputedStyle(document.querySelector('.receipt-actions')).display
    };
  });
  expect(print.logo.width).toBeLessThanOrEqual(85);
  expect(print.logo.height).toBeLessThanOrEqual(75);
  expect(print.logo.fit).toBe('contain');
  expect([print.sidebar, print.topbar, print.footer, print.actions]).toEqual(['none', 'none', 'none', 'none']);
  await takeAuditScreenshot(page, testInfo, 'phase-17-1-receipt-print');
  await page.emulateMedia({ media: 'screen' });

  for (const viewport of [[1440, 900], [1366, 768], [1280, 720], [768, 1024], [375, 812], [390, 844], [430, 932]]) {
    await page.setViewportSize({ width: viewport[0], height: viewport[1] });
    await page.goto(settingsRoute);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1)).toBeTruthy();
  }
  await page.goto('/login.html');
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1)).toBeTruthy();
  expectNoRuntimeErrors(errors);
});
