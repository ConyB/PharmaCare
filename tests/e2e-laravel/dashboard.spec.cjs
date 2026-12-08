const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// L16: the three role dashboards show real figures. These specs CREATE records (a category, a medicine, Opening Stock, a
// sale and a prescription), so they only run through scripts/e2e-isolated.ps1 (E2E_ISOLATED=1, the throw-away
// pharmacare_test, random passwords). No password is written here.
//
// The specs share one database and run in alphabetical order, so earlier specs may already have left sales and
// prescriptions: every check compares a figure before and after. This spec creates NO purchase: purchases.spec.cjs runs
// later and assumes none exists yet (stock comes from Opening Stock, an ADJUSTMENT_IN).
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Math.random().toString(36).slice(2, 8).toUpperCase();
const names = { category: `E2E DashCat ${run}`, medicine: `E2E DashMed ${run}` };
const nextYear = new Date().getFullYear() + 1;

async function signIn(page, role) {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const noSidewaysScroll = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
const section = (page, title) => page.locator('.dashboard-section', { has: page.locator('h2', { hasText: new RegExp(`^${title}$`) }) });

/** A KPI figure as a whole number: a count, or UGX in cents ("UGX 12,500.50" is 1250050). */
async function figure(page, label) {
  const text = (await page.locator('.stat-card', { has: page.locator('.stat-label', { hasText: new RegExp(`^${label}$`) }) }).locator('.stat-value').innerText()).trim();
  const match = text.match(/^(UGX )?([\d,]+)(?:\.(\d{2}))?$/);
  expect(match, `${label} shows a figure, not "${text}"`).not.toBeNull();
  const whole = Number(match[2].replace(/,/g, ''));
  return match[1] ? whole * 100 + Number(match[3] || 0) : whole;
}

/** Saves the before figures of one role's dashboard. */
async function figures(page, labels) {
  const values = {};
  for (const label of labels) values[label] = await figure(page, label);
  return values;
}

const before = {};
let sale = '';
let receipt = '';
let cashierName = '';

test.describe('Dashboards (L16)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: a medicine with Opening Stock, and every role\'s figures before the sale', async ({ page }) => {
    await signIn(page, 'admin');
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
    await page.locator('#selling_price').fill('1200');
    await page.locator('#reorder_level').fill('2');
    await page.locator('form button[type="submit"]').click();
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
    await page.goto(`/stock?search=${encodeURIComponent(names.medicine)}`);
    await page.locator('.stock-table tbody tr', { hasText: names.medicine }).locator('a[aria-label^="View stock details"]').click();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
    await page.locator('#stock-opening-batch_number').fill(`DASH-${run}`);
    await page.locator('#stock-opening-quantity').fill('20');
    await page.locator('#stock-opening-expiry_date').fill(`${nextYear}-06-01`);
    await page.locator('#stock-opening-unit_cost').fill('100');
    await page.locator('#stock-opening button[type="submit"]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Opening stock recorded')).toBeVisible();

    await page.goto('/dashboard');
    before.admin = await figures(page, ["Today's Sales", 'Active Medicines', 'Saleable Stock']);
    await page.context().clearCookies();
    await signIn(page, 'pharmacist');
    before.pharmacist = await figures(page, ["Today's Pharmacy Sales", 'Pending Prescriptions']);
  });

  test('the Cashier completes a sale and sees it in the figures, Recent Sales and Recent Receipts, then opens the receipt', async ({ page }) => {
    await signIn(page, 'cashier');
    cashierName = (await page.locator('.account-copy strong').innerText()).trim();
    before.cashier = await figures(page, ["Today's Sales", 'Transactions', 'Receipts Generated']);

    await page.goto('/pos');
    await page.locator('#posSearch').fill(names.medicine);
    const tile = page.locator('.pos-medicine', { hasText: names.medicine });
    await tile.click();
    await tile.click();
    await page.locator('#posAmount').fill('2400');
    await page.locator('#completeSale').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(page).toHaveURL(/\/receipts\/\d+$/);
    const receiptText = await page.locator('.receipt').innerText();
    sale = receiptText.match(/SAL-\d{4}-\d{6}/)[0];
    receipt = receiptText.match(/RCP-\d{4}-\d{6}/)[0];

    await page.goto('/dashboard');
    expect(await figure(page, "Today's Sales")).toBe(before.cashier["Today's Sales"] + 240000);
    expect(await figure(page, 'Transactions')).toBe(before.cashier.Transactions + 1);
    expect(await figure(page, 'Receipts Generated')).toBe(before.cashier['Receipts Generated'] + 1);
    const saleRow = section(page, 'Recent Sales').locator('tbody tr').first();
    await expect(saleRow.locator('a.reference')).toHaveText(sale);
    await expect(saleRow).toContainText('UGX 2,400');
    await expect(section(page, 'Recent Sales').locator('thead')).not.toContainText('Cashier');
    const receiptRow = section(page, 'Recent Receipts').locator('tbody tr').first();
    await expect(receiptRow.locator('a.reference').first()).toHaveText(receipt);
    await expect(receiptRow.locator('a.reference').nth(1)).toHaveText(sale);
    await expect(page.locator('main')).not.toContainText('Supplier');
    await expect(page.locator('main')).not.toContainText('Prescription');

    await receiptRow.locator('a.reference').first().click();
    await expect(page).toHaveURL(/\/receipts\/\d+$/);
    await expect(page.locator('.receipt')).toContainText(receipt);
  });

  test('the Administrator sees the sale with the Cashier\'s name and the new figures, and opens Sale Details', async ({ page }) => {
    await signIn(page, 'admin');
    expect(await figure(page, "Today's Sales")).toBe(before.admin["Today's Sales"] + 240000);
    expect(await figure(page, 'Active Medicines')).toBe(before.admin['Active Medicines']);
    expect(await figure(page, 'Saleable Stock')).toBe(before.admin['Saleable Stock'] - 2);
    const saleRow = section(page, 'Recent Sales').locator('tbody tr', { hasText: sale });
    await expect(saleRow).toHaveCount(1);
    await expect(saleRow).toContainText(cashierName);
    await expect(section(page, 'Recent Sales').locator('thead')).toContainText('Cashier');

    await saleRow.locator('a.reference').click();
    await expect(page).toHaveURL(/\/sales\/\d+$/);
    await expect(page.locator('.sale-detail-reference')).toHaveText(sale);
  });

  test('the Pharmacist sees the sale in Today\'s Pharmacy Sales, records a prescription and finds it in Pending Prescriptions', async ({ page }) => {
    await signIn(page, 'pharmacist');
    expect(await figure(page, "Today's Pharmacy Sales")).toBe(before.pharmacist["Today's Pharmacy Sales"] + 240000);

    await page.goto('/prescriptions/create');
    await page.locator('#prescriber_name').fill(`Dr Dash ${run}`);
    await page.locator('#prescriptionItems [data-prescription-item]').first().locator('select').selectOption({ label: `${names.medicine} · 250 mg` });
    await page.locator('#prescriptionItems [data-prescription-item]').first().locator('input[name$="[quantity]"]').fill('1');
    await page.getByRole('button', { name: 'Save Prescription' }).click();
    await expect(toast(page, 'Prescription recorded successfully.')).toBeVisible();
    const prescription = (await page.locator('.page-header h1').innerText()).trim();

    await page.goto('/dashboard');
    expect(await figure(page, 'Pending Prescriptions')).toBe(before.pharmacist['Pending Prescriptions'] + 1);
    const row = section(page, 'Pending Prescriptions').locator('tbody tr').first();
    await expect(row.locator('a.reference')).toHaveText(prescription);
    await row.locator('a.reference').click();
    await expect(page).toHaveURL(/\/prescriptions\/\d+$/);
    await expect(page.locator('.page-header h1')).toHaveText(prescription);
  });

  for (const role of ['admin', 'pharmacist', 'cashier']) {
    test(`phone width (390px): the ${role} dashboard stacks its figures and nothing scrolls sideways`, async ({ page }) => {
      await page.setViewportSize({ width: 390, height: 844 });
      await signIn(page, role);
      const cards = page.locator('.dashboard-kpis .stat-card');
      await expect(cards).toHaveCount(role === 'cashier' ? 4 : 5);
      const first = await cards.nth(0).boundingBox();
      const second = await cards.nth(1).boundingBox();
      expect(second.y).toBeGreaterThan(first.y);
      await expect(page.locator('.dashboard-kpis .stat-value', { hasText: '—' })).toHaveCount(0);
      expect(await noSidewaysScroll(page)).toBe(true);
    });
  }
});
