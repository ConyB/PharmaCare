const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');
const { execFileSync } = require('node:child_process');

// L12: Sales History, Sale Details and a customer's sales. These specs CREATE records, so they only run through
// scripts/e2e-isolated.ps1 (E2E_ISOLATED=1, the throw-away pharmacare_test, random passwords). Paging needs more than ten
// sales: scripts/e2e-sales-fixture.php completes them through the real checkout service. No password is written here.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Math.random().toString(36).slice(2, 8).toUpperCase();
const names = { category: `E2E SalesCat ${run}`, medicine: `E2E SalesMed ${run}`, customer: `E2E SalesCustomer ${run}` };
const nextYear = new Date().getFullYear() + 1;

async function signIn(page, role = 'admin') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const noSidewaysScroll = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
const fixtureSales = (count, email, payment = 'Cash') => execFileSync('php', ['scripts/e2e-sales-fixture.php', names.medicine, String(count), email, payment], { encoding: 'utf8' })
  .trim().split(/\r?\n/);

let cashierReferences = [];
let adminReference = '';

test.describe('Sales History and Sale Details (L12)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: a medicine with stock, a customer, eleven Cashier sales and one Mobile Money sale by the Administrator', async ({ page }) => {
    await signIn(page);
    await page.goto('/categories');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await page.locator('#category-add-name').fill(names.category);
    await page.locator('#category-add button[type="submit"]').click();
    await expect(toast(page, 'Category added successfully.')).toBeVisible();
    await page.goto('/medicines/create');
    await page.locator('#name').fill(names.medicine);
    await page.locator('#medicine_category_id').selectOption({ label: names.category });
    await page.locator('#dosage_form').selectOption('Tablet');
    await page.locator('#strength').fill('500 mg');
    await page.locator('#unit').selectOption('Pack');
    await page.locator('#selling_price').fill('800');
    await page.locator('#reorder_level').fill('2');
    await page.locator('form button[type="submit"]').click();
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
    await page.goto(`/stock?search=${encodeURIComponent(names.medicine)}`);
    await page.locator('.stock-table tbody tr', { hasText: names.medicine }).locator('a[aria-label^="View stock details"]').click();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
    await page.locator('#stock-opening-batch_number').fill(`HIST-${run}`);
    await page.locator('#stock-opening-quantity').fill('60');
    await page.locator('#stock-opening-expiry_date').fill(`${nextYear}-10-01`);
    await page.locator('#stock-opening-unit_cost').fill('300');
    await page.locator('#stock-opening button[type="submit"]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, `Opening stock recorded: batch HIST-${run}`)).toBeVisible();
    await page.goto('/customers/create');
    await page.locator('#name').fill(names.customer);
    await page.locator('.customer-form-actions button[type="submit"]').click();
    await expect(toast(page, 'Customer added successfully.')).toBeVisible();

    cashierReferences = fixtureSales(11, 'cashier@jocina.test');
    [adminReference] = fixtureSales(1, 'admin@jocina.test', 'Mobile Money');
    expect(cashierReferences).toHaveLength(11);
    expect(adminReference).toMatch(/^SAL-\d{4}-\d{6}$/);
  });

  test('Sales History pages by ten and filters by payment method, search and date', async ({ page }) => {
    await signIn(page);
    await page.goto('/sales');
    await expect(page).toHaveTitle(/^Sales History \| /);
    await expect(page.locator('.sales-list-table thead')).toContainText('Processed By');
    await expect(page.locator('.sales-list-table tbody tr')).toHaveCount(10);
    await page.locator('.app-pagination a', { hasText: 'Next' }).click();
    await expect(page).toHaveURL(/page=2/);

    await page.goto('/sales');
    await page.locator('#salesPayment').selectOption('Mobile Money');
    await expect(page).toHaveURL(/payment=Mobile\+Money/);
    await expect(page.locator('.sales-list-table tbody tr', { hasText: adminReference })).toHaveCount(1);
    await expect(page.locator('.sales-list-table tbody tr', { hasText: cashierReferences[0] })).toHaveCount(0);

    await page.goto('/sales');
    await page.locator('#filterSearch').fill(cashierReferences[3]);
    await page.locator('#filterSearch').press('Enter');
    await expect(page.locator('.sales-list-table tbody tr')).toHaveCount(1);
    await expect(page.locator('.sales-list-table tbody tr')).toContainText(cashierReferences[3]);

    // Choosing a From date switches the Date select to Custom Range (frozen) and filters.
    await page.goto('/sales');
    await page.locator('#salesFrom').fill(`${nextYear}-01-01`);   // fill() fires the change event the filter script listens to
    await expect(page).toHaveURL(/date=custom/);
    await expect(page.locator('#salesDate')).toHaveValue('custom');
    await expect(page.locator('.sales-list-table')).toContainText('No sales match the selected filters.');
    await page.goto(`/sales?date=custom&from=${nextYear}-02-01&to=${nextYear}-01-01`);
    await expect(page.locator('.invalid-feedback')).toHaveText('From Date must not be later than To Date.');

    await page.goto('/sales?date=today');
    await expect(page.locator('.sales-list-table tbody tr', { hasText: adminReference })).toHaveCount(1);
  });

  // (Opening another user's sale directly is a 403; SaleDetailsTest covers it.)
  test('the Cashier sees only their own sales, without Processed By, and opens their own Sale Details', async ({ page }) => {
    await signIn(page, 'cashier');
    await page.goto('/sales');
    await expect(page.locator('.sales-list-table thead')).not.toContainText('Processed By');
    await page.goto(`/sales?search=${adminReference}`);
    await expect(page.locator('.sales-list-table')).toContainText('No sales match your search.');
    await page.goto(`/sales?search=${cashierReferences[0]}`);
    await page.locator('.sales-list-table tbody tr').first().locator('a', { hasText: 'View' }).click();
    await expect(page.locator('.sale-detail-reference')).toHaveText(cashierReferences[0]);
  });

  test('Sale Details shows the allocation modal, and the Administrator sees the cost in Batch Details', async ({ page }) => {
    await signIn(page);
    await page.goto(`/sales?search=${cashierReferences[1]}`);
    await page.locator('.sales-list-table tbody tr').first().locator('a', { hasText: 'View' }).click();
    await expect(page.locator('h1')).toHaveText('Sale Details');
    await expect(page.locator('.sale-receipt-card')).toContainText('Receipt RCP-');
    // L13: the frozen View Receipt and Print Receipt (the print page, in a new tab).
    await expect(page.locator('.sale-detail-actions').getByRole('link', { name: 'View Receipt' })).toHaveAttribute('href', /\/receipts\/\d+$/);
    const print = page.locator('.sale-detail-actions').getByRole('link', { name: 'Print Receipt' });
    await expect(print).toHaveAttribute('href', /\/receipts\/\d+\/print$/);
    await expect(print).toHaveAttribute('target', '_blank');
    await page.locator('.sale-allocation-summary button', { hasText: 'View Allocation' }).click();
    await expect(page.locator('.modal.show .allocation-record')).toContainText(`HIST-${run}`);
    await page.locator('.modal.show .allocation-record button', { hasText: 'View Batch' }).click();
    await expect(page.locator('.modal.show .modal-title')).toHaveText('Batch Details');
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Purchase Cost' }).locator('dd')).toHaveText('UGX 300');
  });

  test('a customer\'s sale appears on the Customers list and in the customer\'s Sales History', async ({ page }) => {
    await signIn(page, 'cashier');
    await page.goto('/pos');
    await page.locator('#posSearch').fill(names.medicine);
    await page.locator('.pos-medicine', { hasText: names.medicine }).click();
    await page.locator('.pos-medicine', { hasText: names.medicine }).click();
    await page.locator('#posCustomer').selectOption({ label: names.customer });
    await page.locator('#posAmount').fill('2000');
    await page.locator('#completeSale').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(page).toHaveURL(/\/receipts\/\d+$/);   // L13: the checkout lands on the receipt
    const reference = (await page.locator('.receipt').innerText()).match(/SAL-\d{4}-\d{6}/)[0];

    await page.goto(`/customers?search=${encodeURIComponent(names.customer)}`);
    const row = page.locator('tbody tr', { hasText: names.customer });
    await expect(row.locator('td.numeric')).toContainText('1');
    await expect(row.locator('td.numeric')).toContainText('UGX 1,600');
    await expect(row).toContainText(reference);
    await row.locator('a', { hasText: 'Sales' }).click();
    await expect(page.locator('#sales-history')).toContainText('1 record');
    await expect(page.locator('#sales-history tbody tr')).toContainText(reference);
    await expect(page.locator('#sales-history tbody tr')).toContainText('RCP-');
    await expect(page.locator('#sales-history tbody tr a', { hasText: 'RCP-' })).toHaveAttribute('href', /\/receipts\/\d+$/);   // L13
    await page.locator('#sales-history tbody tr a', { hasText: 'View Sale' }).click();
    await expect(page.locator('.sale-detail-reference')).toHaveText(reference);
  });

  test('phone width: Sales History and Sale Details do not scroll sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page);
    await page.goto('/sales');
    expect(await noSidewaysScroll(page)).toBe(true);
    await page.goto(`/sales?search=${cashierReferences[2]}`);
    await page.locator('.sales-list-table tbody tr').first().locator('a', { hasText: 'View' }).click();
    await expect(page.locator('h1')).toHaveText('Sale Details');
    expect(await noSidewaysScroll(page)).toBe(true);
  });
});
