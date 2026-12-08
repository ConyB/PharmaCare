const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');
const { execFileSync } = require('node:child_process');

// L12B: Cancel Sale on Sale Details. These specs CREATE and CANCEL records, so they only run through
// scripts/e2e-isolated.ps1 (E2E_ISOLATED=1, the throw-away pharmacare_test, random passwords). The sales are made by
// scripts/e2e-sales-fixture.php through the real checkout service, so they are made today. No password is written here.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Math.random().toString(36).slice(2, 8).toUpperCase();
const names = { category: `E2E CancelCat ${run}`, medicine: `E2E CancelMed ${run}` };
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
const fixtureSale = quantity => execFileSync('php', ['scripts/e2e-sales-fixture.php', names.medicine, '1', 'cashier@jocina.test', 'Cash', String(quantity)], { encoding: 'utf8' }).trim();

async function openSale(page, reference) {
  await page.goto(`/sales?search=${reference}`);
  await page.locator('.sales-list-table tbody tr', { hasText: reference }).locator('a', { hasText: 'View' }).click();
  await expect(page.locator('.sale-detail-reference')).toHaveText(reference);
}

async function addOpeningStock(page, batch, quantity, expiry) {
  await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
  await page.locator('#stock-opening-batch_number').fill(batch);
  await page.locator('#stock-opening-quantity').fill(String(quantity));
  await page.locator('#stock-opening-expiry_date').fill(expiry);
  await page.locator('#stock-opening-unit_cost').fill('200');
  await page.locator('#stock-opening button[type="submit"]').click();
  await modalReady(page, '#confirmModal');
  await page.locator('#confirmModalAction').click();
  await expect(toast(page, `Opening stock recorded: batch ${batch}`)).toBeVisible();
}

async function saleableStock(page) {
  await page.goto(`/stock?search=${encodeURIComponent(names.medicine)}`);
  await page.locator('.stock-table tbody tr', { hasText: names.medicine }).locator('a[aria-label^="View stock details"]').click();
  return page.locator('.stock-metric', { hasText: 'Saleable Stock' }).locator('strong').innerText();
}

let twoBatchSale = '';
let otherSale = '';

test.describe('Sale cancellation (L12B)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: a medicine with two batches (3 and 20 units), a sale of 5 across both and a sale of 1', async ({ page }) => {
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
    await page.locator('#strength').fill('250 mg');
    await page.locator('#unit').selectOption('Pack');
    await page.locator('#selling_price').fill('500');
    await page.locator('#reorder_level').fill('2');
    await page.locator('form button[type="submit"]').click();
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();

    await saleableStock(page);
    await addOpeningStock(page, `CNA-${run}`, 3, `${nextYear}-06-01`);
    await addOpeningStock(page, `CNB-${run}`, 20, `${nextYear}-12-01`);

    twoBatchSale = fixtureSale(5);   // FEFO: 3 from CNA, 2 from CNB
    otherSale = fixtureSale(1);      // 1 from CNB
    expect(twoBatchSale).toMatch(/^SAL-\d{4}-\d{6}$/);
    expect(await saleableStock(page)).toBe('17');
  });

  for (const role of ['pharmacist', 'cashier']) {
    test(`the ${role} sees no Cancel Sale button`, async ({ page }) => {
      await signIn(page, role);
      await openSale(page, twoBatchSale);   // the Cashier made it, so the Cashier may open it too
      await expect(page.getByRole('button', { name: 'Cancel Sale' })).toHaveCount(0);
      await expect(page.locator('#sale-cancel')).toHaveCount(0);
    });
  }

  test('a refused cancellation (Other without a note) reopens the modal with the message', async ({ page }) => {
    await signIn(page);
    await openSale(page, otherSale);
    await page.locator('.sale-detail-actions').getByRole('button', { name: 'Cancel Sale' }).click();
    const modal = page.locator('#sale-cancel');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.modal-title')).toHaveText(`Cancel Sale ${otherSale}?`);
    await expect(modal).toContainText('voids receipt RCP-');
    await modal.locator('#sale-cancel-reason').selectOption('Other');
    await modal.locator('button[type="submit"]').click();

    await expect(page.locator('#sale-cancel')).toBeVisible();
    await expect(page.locator('#sale-cancel .invalid-feedback[data-error-for="note"]')).toHaveText('Add a note explaining this change.');
    await expect(page.locator('#sale-cancel-reason')).toHaveValue('Other');
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    await modalReady(page, '#sale-cancel');
    await page.locator('#sale-cancel').getByRole('button', { name: 'Keep Sale' }).click();
    await expect(page.locator('.sale-title-line .badge-status')).toHaveText('Completed');
  });

  test('the Administrator cancels the two-batch sale: toast, Cancelled badge, the card, the voided receipt, the stock back', async ({ page }) => {
    await signIn(page);
    await openSale(page, twoBatchSale);
    await openModal(page, page.locator('.sale-detail-actions').getByRole('button', { name: 'Cancel Sale' }), '#sale-cancel');
    await expect(page.locator('#sale-cancel')).toContainText('1 item · 5 units · UGX 2,500');
    await page.locator('#sale-cancel-reason').selectOption('Duplicate sale');
    await page.locator('#sale-cancel-note').fill('Rang up twice');
    await page.locator('#sale-cancel button[type="submit"]').click();

    await expect(toast(page, 'Sale cancelled. Stock returned to its batches.')).toBeVisible();
    await expect(page).toHaveURL(/\/sales\/\d+$/);
    await expect(page.locator('.sale-title-line .badge-status')).toHaveText('Cancelled');
    const card = page.locator('.sale-detail-card', { hasText: 'Cancellation Information' });
    await expect(card).toContainText('Administrator');
    await expect(card).toContainText('Duplicate sale');
    await expect(card).toContainText('Rang up twice');
    await expect(page.locator('.sale-receipt-card')).toContainText(/Receipt RCP-\d{4}-\d{6} was voided on /);
    await expect(page.locator('.sale-detail-actions').getByRole('button', { name: 'Cancel Sale' })).toHaveCount(0);
    // L13: the voided receipt can still be viewed, never printed.
    await expect(page.locator('.sale-detail-actions').getByRole('link', { name: 'View Receipt' })).toHaveAttribute('href', /\/receipts\/\d+$/);
    await expect(page.locator('.sale-detail-actions').getByRole('link', { name: 'Print Receipt' })).toHaveCount(0);

    // 17 + the 5 units given back to CNA (3) and CNB (2).
    expect(await saleableStock(page)).toBe('22');
  });

  test('Sales History finds the sale with the Cancelled filter, and the ledger shows Sale Cancelled', async ({ page }) => {
    await signIn(page);
    await page.goto('/sales');
    await page.locator('#salesStatus').selectOption('Cancelled');
    await expect(page).toHaveURL(/status=Cancelled/);
    const row = page.locator('.sales-list-table tbody tr', { hasText: twoBatchSale });
    await expect(row).toHaveCount(1);
    await expect(row).toContainText('Cancelled');
    await expect(page.locator('.sales-list-table tbody tr', { hasText: otherSale })).toHaveCount(0);

    await page.goto(`/stock-movements?search=${twoBatchSale}`);
    await expect(page.locator('table tbody tr', { hasText: 'Sale Cancelled' })).toHaveCount(2);
    await expect(page.locator('table tbody tr', { hasText: `CNA-${run}` }).filter({ hasText: 'Sale Cancelled' })).toHaveCount(1);
  });

  test('phone width: Sale Details with the button and the modal, and a cancelled sale, do not scroll sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page);
    await openSale(page, otherSale);
    expect(await noSidewaysScroll(page)).toBe(true);
    await openModal(page, page.locator('.sale-detail-actions').getByRole('button', { name: 'Cancel Sale' }), '#sale-cancel');
    expect(await noSidewaysScroll(page)).toBe(true);
    await page.locator('#sale-cancel').getByRole('button', { name: 'Keep Sale' }).click();

    await openSale(page, twoBatchSale);
    await expect(page.locator('.sale-detail-card', { hasText: 'Cancellation Information' })).toBeVisible();
    expect(await noSidewaysScroll(page)).toBe(true);
  });
});
