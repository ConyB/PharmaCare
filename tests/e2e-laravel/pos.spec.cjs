const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');
const { execFileSync } = require('node:child_process');

// L12: the Point of Sale. These specs CREATE records (categories, medicines, batches, a customer, sales), so they only run
// through scripts/e2e-isolated.ps1 (its own server on the throw-away pharmacare_test, E2E_ISOLATED=1, random passwords).
// scripts/e2e-stock-fixture.php adds an expired batch (receiving refuses a past expiry); scripts/e2e-sales-fixture.php
// completes real checkouts through the checkout service. No password is written here: they come from the environment.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Math.random().toString(36).slice(2, 8).toUpperCase();
const names = {
  tablets: `E2E PosCatA ${run}`,
  syrups: `E2E PosCatB ${run}`,
  paracetamol: `E2E PosPara ${run}`,
  syrup: `E2E PosSyrup ${run}`,
  customer: `E2E PosCustomer ${run}`
};
const nextYear = new Date().getFullYear() + 1;

async function signIn(page, role = 'admin') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const tile = (page, name) => page.locator('.pos-medicine', { hasText: name });
const cartLine = (page, name) => page.locator('.cart-line', { hasText: name });
const noSidewaysScroll = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

async function addCategory(page, name) {
  await page.goto('/categories');
  await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
  await page.locator('#category-add-name').fill(name);
  await page.locator('#category-add button[type="submit"]').click();
  await expect(toast(page, 'Category added successfully.')).toBeVisible();
}

async function addMedicine(page, name, category, price) {
  await page.goto('/medicines/create');
  await page.locator('#name').fill(name);
  await page.locator('#medicine_category_id').selectOption({ label: category });
  await page.locator('#dosage_form').selectOption('Tablet');
  await page.locator('#strength').fill('250 mg');
  await page.locator('#unit').selectOption('Pack');
  await page.locator('#selling_price').fill(price);
  await page.locator('#reorder_level').fill('2');
  await page.locator('form button[type="submit"]').click();
  await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
}

async function openingStock(page, name, batch, quantity, expiry) {
  await page.goto(`/stock?search=${encodeURIComponent(name)}`);
  await page.locator('.stock-table tbody tr', { hasText: name }).locator('a[aria-label^="View stock details"]').click();
  await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
  const modal = page.locator('#stock-opening');
  await modal.locator('#stock-opening-batch_number').fill(batch);
  await modal.locator('#stock-opening-quantity').fill(String(quantity));
  await modal.locator('#stock-opening-expiry_date').fill(expiry);
  await modal.locator('#stock-opening-unit_cost').fill('500');
  await modal.locator('button[type="submit"]').click();
  await modalReady(page, '#confirmModal');
  await page.locator('#confirmModalAction').click();
  await expect(toast(page, `Opening stock recorded: batch ${batch}`)).toBeVisible();
}

async function completeSale(page) {
  await page.locator('#completeSale').click();
  await expect(page.locator('#confirmModal.show #confirmModalTitle')).toHaveText('Complete Sale?');
  await expect(page.locator('#confirmModalText')).toHaveText('This will reduce FEFO batches and create immutable sale, movement and receipt records.');
  await modalReady(page, '#confirmModal');
  await page.locator('#confirmModalAction').click();
}

test.describe('Point of Sale (L12)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: two categories, two medicines with stock in two batches, an expired batch and a customer', async ({ page }) => {
    await signIn(page);
    await addCategory(page, names.tablets);
    await addCategory(page, names.syrups);
    await addMedicine(page, names.paracetamol, names.tablets, '1500');
    await addMedicine(page, names.syrup, names.syrups, '2000');
    await openingStock(page, names.paracetamol, `NEAR-${run}`, 3, `${nextYear}-03-01`);
    await openingStock(page, names.paracetamol, `FAR-${run}`, 30, `${nextYear}-09-01`);
    await openingStock(page, names.syrup, `SYR-${run}`, 5, `${nextYear}-06-01`);
    execFileSync('php', ['scripts/e2e-stock-fixture.php', names.paracetamol, run], { stdio: 'pipe' });   // EXP- (5, expired), DEP-
    await page.goto('/customers/create');
    await page.locator('#name').fill(names.customer);
    await page.locator('.customer-form-actions button[type="submit"]').click();
    await expect(toast(page, 'Customer added successfully.')).toBeVisible();
  });

  test('a Cash sale with change takes FEFO across two batches, opens its receipt, and Sale Details shows the allocation', async ({ page }) => {
    await signIn(page, 'cashier');
    await page.goto('/pos');
    await expect(page).toHaveTitle(/^Point of Sale \| /);
    await page.locator('#posSearch').fill(names.paracetamol);
    // 3 + 30 saleable: the expired batch is not counted.
    await expect(tile(page, names.paracetamol).locator('small')).toHaveText('33 saleable units');
    for (let click = 0; click < 5; click += 1) await tile(page, names.paracetamol).click();
    await expect(cartLine(page, names.paracetamol).locator('[data-quantity]')).toHaveValue('5');
    await expect(cartLine(page, names.paracetamol).locator('[data-line-total]')).toHaveText('UGX 7,500');
    await expect(page.locator('#posTotal')).toHaveText('UGX 7,500');
    await expect(page.locator('#completeSale')).toBeDisabled();
    await expect(page.locator('#posError')).toHaveText('Insufficient amount paid.');
    await page.locator('#posCustomer').selectOption({ label: names.customer });
    await page.locator('#posAmount').fill('10000');
    await expect(page.locator('#posChange')).toHaveText('UGX 2,500');
    await expect(page.locator('#posError')).toHaveText('');

    await completeSale(page);

    // L13: the checkout lands on the receipt (the frozen flow); Sale Details is reached through Sales History.
    await expect(page).toHaveURL(/\/receipts\/\d+$/);
    await expect(toast(page, 'Sale completed and receipt generated.')).toBeVisible();
    await expect(page.locator('.receipt')).toContainText(names.customer);
    await expect(page.locator('.receipt')).toContainText('Change UGX 2,500');
    const reference = (await page.locator('.receipt').innerText()).match(/SAL-\d{4}-\d{6}/)[0];
    await page.goto(`/sales?search=${reference}`);
    await page.locator('.sales-list-table tbody tr', { hasText: reference }).locator('a', { hasText: 'View' }).click();
    await expect(page.locator('.sale-detail-reference')).toHaveText(reference);
    await expect(page.locator('.sale-detail-list').first()).toContainText(names.customer);
    await expect(page.locator('.sale-detail-list.payment')).toContainText('UGX 2,500');
    await expect(page.locator('.sale-allocation-summary strong')).toHaveText('2 Batches');
    await page.locator('.sale-allocation-summary button', { hasText: 'View Allocation' }).click();
    const allocation = page.locator('.modal.show');
    await expect(allocation.locator('.modal-title')).toHaveText('Batch Allocation');
    await expect(allocation.locator('.allocation-record')).toHaveCount(2);
    await expect(allocation.locator('.allocation-record').first()).toContainText(`NEAR-${run}`);
    await expect(allocation.locator('.allocation-record').first()).toContainText('3 Pack');
    await expect(allocation.locator('.allocation-record').nth(1)).toContainText(`FAR-${run}`);
    await expect(allocation.locator('.allocation-record').nth(1)).toContainText('2 Pack');
    await allocation.locator('.allocation-record').first().locator('button', { hasText: 'View Batch' }).click();
    await expect(page.locator('.modal.show .modal-title')).toHaveText('Batch Details');
    await expect(page.locator('.modal.show')).not.toContainText('Purchase Cost');   // the Cashier never gets cost data
  });

  test('a Mobile Money sale pays exactly the total with no change', async ({ page }) => {
    await signIn(page);
    await page.goto('/pos');
    await tile(page, names.syrup).click();
    await tile(page, names.syrup).click();
    await page.locator('#posPayment').selectOption('Mobile Money');
    await expect(page.locator('#posAmount')).toHaveValue('4000');
    await expect(page.locator('#posAmount')).toHaveAttribute('readonly', '');
    await expect(page.locator('#posChange')).toHaveText('UGX 0');

    await completeSale(page);

    await expect(page).toHaveURL(/\/receipts\/\d+$/);
    await expect(page.locator('.receipt')).toContainText('Mobile Money · Paid UGX 4,000 · Change UGX 0');
  });

  test('search and the category select filter the catalog', async ({ page }) => {
    await signIn(page, 'pharmacist');
    await page.goto('/pos');
    await page.locator('#posSearch').fill(`PosPara ${run}`.toLowerCase());
    await expect(tile(page, names.paracetamol)).toBeVisible();
    await expect(tile(page, names.syrup)).toBeHidden();
    await page.locator('#posSearch').fill('');
    await page.locator('#posCategory').selectOption({ label: names.syrups });
    await expect(tile(page, names.syrup)).toBeVisible();
    await expect(tile(page, names.paracetamol)).toBeHidden();
    await page.locator('#posSearch').fill(`no such medicine ${run}`);
    await expect(page.locator('#posNoMatch')).toBeVisible();
    await expect(page.locator('#posNoMatch')).toHaveText('No saleable medicines match this search.');
  });

  test('a quantity above the saleable units is refused with the frozen warning', async ({ page }) => {
    await signIn(page, 'cashier');
    await page.goto('/pos');
    await page.locator('#posSearch').fill(names.syrup);
    await tile(page, names.syrup).click();   // 3 left after the Mobile Money sale
    const quantity = cartLine(page, names.syrup).locator('[data-quantity]');
    await quantity.fill('99');
    await quantity.press('Tab');
    await expect(toast(page, 'Only 3 saleable units are currently available.')).toBeVisible();
    await expect(quantity).toHaveValue('1');
    await cartLine(page, names.syrup).locator('[data-qty="1"]').click();
    await cartLine(page, names.syrup).locator('[data-qty="1"]').click();
    await cartLine(page, names.syrup).locator('[data-qty="1"]').click();
    await expect(quantity).toHaveValue('3');
    await cartLine(page, names.syrup).locator('[data-qty="-1"]').click();
    await expect(quantity).toHaveValue('2');
  });

  test('Clear Cart asks first and empties only the cart', async ({ page }) => {
    await signIn(page, 'cashier');
    await page.goto('/pos');
    await tile(page, names.paracetamol).click();
    await page.locator('#clearSale').click();
    await expect(page.locator('#confirmModal.show #confirmModalTitle')).toHaveText('Clear current sale?');
    await expect(page.locator('#confirmModalText')).toHaveText('This only clears the uncommitted cart. No inventory will change.');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(page.locator('.cart-line')).toHaveCount(0);
    await expect(page.locator('#posEmptyCart')).toBeVisible();
    await expect(page.locator('#completeSale')).toBeDisabled();
  });

  test('a checkout refused on the server comes back with the cart, customer, payment and the message', async ({ page }) => {
    await signIn(page, 'cashier');
    await page.goto('/pos');
    await page.locator('#posSearch').fill(names.syrup);
    for (let click = 0; click < 3; click += 1) await tile(page, names.syrup).click();
    await page.locator('#posCustomer').selectOption({ label: names.customer });
    await page.locator('#posAmount').fill('6000');
    // Another till sells one unit while this page is open.
    execFileSync('php', ['scripts/e2e-sales-fixture.php', names.syrup, '1', 'admin@jocina.test'], { stdio: 'pipe' });

    await completeSale(page);

    await expect(page).toHaveURL(/\/pos$/);
    await expect(page.locator('#posError')).toHaveText(`Only 2 saleable units of ${names.syrup} 250 mg are currently available.`);
    await expect(toast(page, 'Only 2 saleable units are currently available.')).toBeVisible();
    await expect(cartLine(page, names.syrup).locator('[data-quantity]')).toHaveValue('2');
    await expect(page.locator('#posCustomer option:checked')).toHaveText(names.customer);
    await expect(page.locator('#posAmount')).toHaveValue('6000');
    await expect(page.locator('#posChange')).toHaveText('UGX 2,000');
  });

  test('a double click on the confirm button completes one sale only', async ({ page }) => {
    await signIn(page, 'cashier');
    await page.goto('/sales');
    const before = Number((await page.locator('.table-footer span').first().innerText()).match(/of (\d+)/)[1]);
    await page.goto('/pos');
    await tile(page, names.paracetamol).click();
    await page.locator('#posAmount').fill('1500');
    await page.locator('#completeSale').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').dblclick();
    await expect(page).toHaveURL(/\/receipts\/\d+$/);
    await page.goto('/sales');
    await expect(page.locator('.table-footer span').first()).toContainText(`of ${before + 1} sale`);
  });

  test('phone width: the cart stacks under the catalog and nothing scrolls sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'cashier');
    await page.goto('/pos');
    await tile(page, names.paracetamol).click();
    const catalog = await page.locator('#posCatalog').boundingBox();
    const cart = await page.locator('.pos-cart').boundingBox();
    expect(cart.y).toBeGreaterThan(catalog.y);
    expect(await noSidewaysScroll(page)).toBe(true);
  });
});
