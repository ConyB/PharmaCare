const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');
const { execFileSync } = require('node:child_process');

// L13: Receipts (the list, the receipt page and the print page). These specs CREATE records (a category, a medicine, a
// batch, sales) and CANCEL one sale, so they only run through scripts/e2e-isolated.ps1 (E2E_ISOLATED=1, the throw-away
// pharmacare_test, random passwords). scripts/e2e-sales-fixture.php completes a real checkout as the Pharmacist, so the
// Cashier has another user's receipt to be refused. No password is written here: they come from the environment.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Math.random().toString(36).slice(2, 8).toUpperCase();
const names = { category: `E2E ReceiptCat ${run}`, medicine: `E2E ReceiptMed ${run}` };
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
const row = (page, text) => page.locator('.sales-list-table tbody tr', { hasText: text });

// Filled in by the serial tests below.
const sold = { url: '', sale: '', receipt: '' };
let pharmacistReceiptUrl = '';

test.describe('Receipts (L13)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: a medicine with stock and a Pharmacist\'s sale; the Administrator finds its receipt', async ({ page }) => {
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
    await page.locator('#selling_price').fill('1200');
    await page.locator('#reorder_level').fill('2');
    await page.locator('form button[type="submit"]').click();
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
    await page.goto(`/stock?search=${encodeURIComponent(names.medicine)}`);
    await page.locator('.stock-table tbody tr', { hasText: names.medicine }).locator('a[aria-label^="View stock details"]').click();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
    await page.locator('#stock-opening-batch_number').fill(`RCPT-${run}`);
    await page.locator('#stock-opening-quantity').fill('30');
    await page.locator('#stock-opening-expiry_date').fill(`${nextYear}-08-01`);
    await page.locator('#stock-opening-unit_cost').fill('400');
    await page.locator('#stock-opening button[type="submit"]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, `Opening stock recorded: batch RCPT-${run}`)).toBeVisible();

    const pharmacistSale = execFileSync('php', ['scripts/e2e-sales-fixture.php', names.medicine, '1', 'pharmacist@jocina.test'], { encoding: 'utf8' }).trim();
    expect(pharmacistSale).toMatch(/^SAL-\d{4}-\d{6}$/);
    await page.goto(`/receipts?search=${pharmacistSale}`);
    await expect(page).toHaveTitle(/^Receipts \| /);
    pharmacistReceiptUrl = await row(page, pharmacistSale).getByRole('link', { name: /^View receipt / }).getAttribute('href');
    expect(pharmacistReceiptUrl).toMatch(/\/receipts\/\d+$/);
  });

  test('the Cashier completes a sale and lands on its receipt with the toast; New Sale goes back to the POS', async ({ page }) => {
    await signIn(page, 'cashier');
    await page.goto('/pos');
    await page.locator('#posSearch').fill(names.medicine);
    await page.locator('.pos-medicine', { hasText: names.medicine }).click();
    await page.locator('.pos-medicine', { hasText: names.medicine }).click();
    await page.locator('#posAmount').fill('5000');
    await page.locator('#completeSale').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();

    await expect(page).toHaveURL(/\/receipts\/\d+$/);
    await expect(toast(page, 'Sale completed and receipt generated.')).toBeVisible();
    await expect(page).toHaveTitle(/^Receipts \| /);
    await expect(page.locator('#appSidebar .nav-link-item.active')).toHaveAttribute('title', 'Receipts');
    const receipt = page.locator('.receipt');
    await expect(receipt).toContainText(`${names.medicine} × 2`);
    await expect(receipt).toContainText('Walk-in Customer');
    await expect(receipt).toContainText('Cash · Paid UGX 5,000 · Change UGX 2,600');
    await expect(receipt.locator('.receipt-void')).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'View Sale' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Print Receipt' })).toHaveAttribute('target', '_blank');

    const text = await receipt.innerText();
    sold.url = page.url();
    sold.sale = text.match(/SAL-\d{4}-\d{6}/)[0];
    sold.receipt = text.match(/RCP-\d{4}-\d{6}/)[0];

    await page.getByRole('link', { name: 'New Sale' }).click();
    await expect(page).toHaveURL(/\/pos$/);
  });

  test('Print Receipt opens the print page in a new tab: no shell, the Printed line, and the print dialog called once', async ({ page, context }) => {
    // Stands in for the browser's print dialog in every page of this context, and counts the calls.
    await context.addInitScript(() => { window.printCalls = 0; window.print = () => { window.printCalls += 1; }; });
    await signIn(page, 'cashier');
    await page.goto(sold.url);

    const [popup] = await Promise.all([context.waitForEvent('page'), page.getByRole('link', { name: 'Print Receipt' }).click()]);
    await popup.waitForLoadState('load');
    await expect(popup).toHaveURL(/\/receipts\/\d+\/print$/);
    await expect(popup).toHaveTitle(new RegExp(`^Receipt ${sold.receipt} \\| `));
    await expect(popup.locator('.receipt')).toContainText(sold.sale);
    await expect(popup.locator('.receipt-printed')).toContainText(/^Printed \d{2} \w{3} \d{4} \d{1,2}:\d{2} [AP]M by .+ \(Cashier\)$/);
    for (const shell of ['.app-sidebar', '.app-topbar', '.app-footer', '#activeBranch', '.toast-stack']) {
      await expect(popup.locator(shell)).toHaveCount(0);
    }
    await expect.poll(() => popup.evaluate(() => window.printCalls)).toBe(1);
    // The receipt page itself never opens the dialog.
    expect(await page.evaluate(() => window.printCalls)).toBe(0);
    await popup.getByRole('link', { name: 'Back to Receipt' }).click();
    await expect(popup).toHaveURL(sold.url);
  });

  test('the list finds the receipt by its number and filters by Status', async ({ page }) => {
    await signIn(page, 'cashier');
    await page.goto('/receipts');
    await expect(page.locator('.sales-list-table thead')).not.toContainText('Processed By');
    await page.locator('#filterSearch').fill(sold.receipt);
    await page.locator('#filterSearch').press('Enter');
    await expect(page.locator('.sales-list-table tbody tr')).toHaveCount(1);
    await expect(row(page, sold.receipt)).toContainText(sold.sale);
    await expect(row(page, sold.receipt).getByRole('link', { name: `Print receipt ${sold.receipt}` })).toHaveAttribute('target', '_blank');

    await page.locator('#receiptStatus').selectOption('Void');
    await expect(page).toHaveURL(/status=Void/);
    await expect(page.locator('.sales-list-table')).toContainText('No receipts match your search.');
    await page.locator('#receiptStatus').selectOption('Valid');
    await expect(row(page, sold.receipt)).toHaveCount(1);
  });

  test('after the Administrator cancels the sale, its receipt is marked VOID and can no longer be printed', async ({ page }) => {
    await signIn(page);
    await page.goto(`/sales?search=${sold.sale}`);
    await row(page, sold.sale).locator('a', { hasText: 'View' }).click();
    await page.locator('.sale-detail-actions').getByRole('button', { name: 'Cancel Sale' }).click();
    await page.locator('#sale-cancel-reason').selectOption('Duplicate sale');
    await page.locator('#sale-cancel button[type="submit"]').click();
    await expect(toast(page, 'Sale cancelled. Stock returned to its batches.')).toBeVisible();

    await page.locator('.sale-detail-actions').getByRole('link', { name: 'View Receipt' }).click();
    await expect(page).toHaveURL(sold.url);
    await expect(page.locator('.receipt .receipt-void')).toContainText('VOID');
    await expect(page.locator('.receipt .receipt-void')).toContainText(`Sale ${sold.sale} was cancelled on`);
    await expect(page.getByRole('button', { name: 'Print Receipt' })).toBeDisabled();
    await expect(page.locator('#receiptPrintUnavailable')).toHaveText('A voided receipt cannot be printed.');

    await page.goto(`${sold.url}/print`);
    await expect(page).toHaveURL(sold.url);
    await expect(toast(page, 'A voided receipt cannot be printed.')).toBeVisible();

    await page.goto(`/receipts?status=Void&search=${sold.receipt}`);
    await expect(row(page, sold.receipt).locator('.badge-status.danger')).toHaveText('Void');
    await expect(row(page, sold.receipt).locator('button', { hasText: 'Print Receipt' })).toBeDisabled();
  });

  test('the Cashier is refused another user\'s receipt', async ({ page }) => {
    await signIn(page, 'cashier');
    const response = await page.goto(pharmacistReceiptUrl);
    expect(response.status()).toBe(403);
    await expect(page.locator('main')).toContainText('Access Denied');
    await expect(page.locator('main')).toContainText('You do not have permission to view this receipt.');
    await page.goto('/receipts');
    await expect(row(page, sold.receipt)).toHaveCount(1);   // their own, voided, is still listed
  });

  test('phone width: the list, the receipt page and the print page do not scroll sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.addInitScript(() => { window.print = () => {}; });
    await signIn(page);
    await page.goto('/receipts');
    expect(await noSidewaysScroll(page)).toBe(true);
    await page.goto(sold.url);
    await expect(page.locator('.receipt-void')).toBeVisible();
    expect(await noSidewaysScroll(page)).toBe(true);
    await page.goto(pharmacistReceiptUrl);
    expect(await noSidewaysScroll(page)).toBe(true);
    await page.goto(`${pharmacistReceiptUrl}/print`);
    await expect(page.locator('.receipt-printed')).toContainText('(Administrator)');
    expect(await noSidewaysScroll(page)).toBe(true);
  });
});
