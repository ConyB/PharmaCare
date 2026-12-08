const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// These specs CREATE records (a category, a supplier, medicines, Draft purchases) and RECEIVE stock, so they only run through
// scripts/e2e-isolated.ps1: it starts its own server on the throw-away pharmacare_test database, sets E2E_ISOLATED=1 and random
// passwords, and refuses to run against anything else. Without that they are skipped. Every record has this run's id in its
// name, so the other specs are not disturbed. No password is written here: they come from the environment.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Date.now().toString(36).toUpperCase();
const names = {
  category: `E2E RecCat ${run}`,
  supplier: `E2E RecSup ${run}`,
  medicineA: `E2E RecMedA ${run}`,
  medicineB: `E2E RecMedB ${run}`
};
const label = name => `${name} · 500 mg`;
const nextYear = new Date().getFullYear() + 1;
const expiryA = `${nextYear}-06-30`;
const expiryB = `${nextYear + 1}-01-31`;
const drafts = {};

async function signIn(page, role = 'admin', path = '/purchases') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  return page.goto(path);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const card = (page, medicine) => page.locator('.receiving-item', { has: page.locator('h2', { hasText: medicine }) });
const batchRows = box => box.locator('tbody[data-batches] tr[data-batch-row]');

async function createPurchase(page, items) {
  await page.goto('/purchases/create');
  await page.locator('#supplier_id').selectOption({ label: names.supplier });
  for (let index = 0; index < items.length; index += 1) {
    if (await page.locator('#purchaseItems tr[data-purchase-item]').count() <= index) await page.locator('[data-add-item]').click();
    const row = page.locator('#purchaseItems tr[data-purchase-item]').nth(index);
    await row.locator('select').selectOption({ label: label(items[index].medicine) });
    await row.locator('input[name$="[quantity]"]').fill(String(items[index].quantity));
    await row.locator('input[name$="[unit_cost]"]').fill('1000');
  }
  await page.locator('#purchaseForm button[type="submit"]').click();
  await expect(toast(page, 'Draft purchase created successfully.')).toBeVisible();
  return { reference: (await page.locator('h1').innerText()).trim(), url: new URL(page.url()).pathname };
}

async function fillRow(row, { number, quantity, manufacture = '', expiry }) {
  await row.locator('input[name$="[batch_number]"]').fill(number);
  if (quantity !== undefined) await row.locator('input[name$="[quantity_received]"]').fill(String(quantity));
  await row.locator('input[name$="[manufacture_date]"]').fill(manufacture);
  await row.locator('input[name$="[expiry_date]"]').fill(expiry);
}

test.describe('Receiving', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: a category, a supplier, two medicines and three Drafts', async ({ page }) => {
    await signIn(page, 'admin', '/dashboard');
    await page.goto('/categories');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await page.locator('#category-add-name').fill(names.category);
    await page.locator('#category-add button[type="submit"]').click();
    await expect(toast(page, 'Category added successfully.')).toBeVisible();

    await page.goto('/suppliers');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="supplier-add"]'), '#supplier-add');
    await page.locator('#supplier-add-name').fill(names.supplier);
    await page.locator('#supplier-add button[type="submit"]').click();
    await expect(toast(page, 'Supplier added successfully.')).toBeVisible();

    for (const medicine of [names.medicineA, names.medicineB]) {
      await page.goto('/medicines/create');
      await page.locator('#name').fill(medicine);
      await page.locator('#medicine_category_id').selectOption({ label: names.category });
      await page.locator('#dosage_form').selectOption('Tablet');
      await page.locator('#strength').fill('500 mg');
      await page.locator('#unit').selectOption('Pack');
      await page.locator('#selling_price').fill('2500');
      await page.locator('#reorder_level').fill('5');
      await page.locator('form button[type="submit"]').click();
      await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
    }

    drafts.main = await createPurchase(page, [{ medicine: names.medicineA, quantity: 10 }, { medicine: names.medicineB, quantity: 4 }]);
    drafts.pharmacist = await createPurchase(page, [{ medicine: names.medicineA, quantity: 3 }]);
    drafts.phone = await createPurchase(page, [{ medicine: names.medicineB, quantity: 2 }]);
  });

  test('receive several items in several batches: rows, totals, last-row rule, a failed save, the confirm dialog and one receive on a double click', async ({ page }) => {
    await signIn(page, 'admin', `/purchases?search=${encodeURIComponent(drafts.main.reference)}`);
    await page.locator(`a[aria-label="Receive ${drafts.main.reference}"]`).click();
    await expect(page).toHaveURL(new RegExp(`${drafts.main.url}/receive$`));
    await expect(page).toHaveTitle(/^Receive Stock \| .+/);
    await expect(page.locator('h1')).toHaveText('Receive Stock');
    await expect(page.locator('.page-header p strong')).toHaveText('Main Branch');
    await expect(page.locator('#appSidebar a.nav-link-item.active .nav-link-label')).toHaveText('Purchases');

    const a = card(page, names.medicineA);
    const b = card(page, names.medicineB);
    await expect(page.locator('.receiving-item')).toHaveCount(2);
    await expect(a.locator('[data-ordered]')).toHaveText('10');
    await expect(batchRows(a)).toHaveCount(1);
    await expect(batchRows(a).first().locator('input[name$="[quantity_received]"]')).toHaveValue('10');
    // No default expiry date (plan D17).
    await expect(batchRows(a).first().locator('input[name$="[expiry_date]"]')).toHaveValue('');
    await expect(a.locator('[data-total]')).toHaveText('10 / 10');

    // The last row cannot be removed: nothing happens.
    await batchRows(a).first().locator('[data-remove-batch]').click();
    await expect(batchRows(a)).toHaveCount(1);

    // Add two rows, then remove one; the running total follows the quantities.
    await a.locator('[data-add-batch]').click();
    await a.locator('[data-add-batch]').click();
    await expect(batchRows(a)).toHaveCount(3);
    await batchRows(a).nth(0).locator('input[name$="[quantity_received]"]').fill('6');
    await batchRows(a).nth(1).locator('input[name$="[quantity_received]"]').fill('3');
    await expect(a.locator('[data-total]')).toHaveText('9 / 10');
    await batchRows(a).nth(2).locator('[data-remove-batch]').click();
    await expect(batchRows(a)).toHaveCount(2);

    // A failed save: a wrong total for A and no expiry for B. Every typed row comes back with the messages.
    await fillRow(batchRows(a).nth(0), { number: `A1-${run}`, quantity: 6, expiry: expiryA });
    await fillRow(batchRows(a).nth(1), { number: `A2-${run}`, quantity: 3, manufacture: '2026-01-15', expiry: expiryB });
    await fillRow(batchRows(b).nth(0), { number: `B1-${run}`, expiry: '' });
    await page.locator('#receiveForm [data-confirm-trigger]').click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Receive Purchase?');
    await expect(page.locator('#confirmModalText')).toHaveText('This creates batches and stock-in movements for Main Branch.');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();

    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    await expect(a.locator('[data-item-error]')).toHaveText('Batch quantities must total exactly 10.');
    await expect(b.locator('[data-item-error]')).toHaveText('Every batch needs a future expiry date.');
    await expect(page.locator('#receiveForm > [data-error]')).toHaveText('Batch quantities must total exactly 10.');
    await expect(batchRows(a)).toHaveCount(2);
    await expect(batchRows(a).nth(1).locator('input[name$="[batch_number]"]')).toHaveValue(`A2-${run}`);
    await expect(batchRows(a).nth(1).locator('input[name$="[manufacture_date]"]')).toHaveValue('2026-01-15');
    await expect(batchRows(b).first().locator('input[name$="[expiry_date]"]')).toHaveClass(/is-invalid/);

    // Correct it and confirm with a double click: one receive.
    await batchRows(a).nth(1).locator('input[name$="[quantity_received]"]').fill('4');
    await expect(a.locator('[data-total]')).toHaveText('10 / 10');
    await batchRows(b).first().locator('input[name$="[expiry_date]"]').fill(expiryB);
    await page.locator('#receiveForm [data-confirm-trigger]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').dblclick();

    await expect(toast(page, 'Stock received successfully.')).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`${drafts.main.url}$`));
    await expect(page.locator('.badge-status', { hasText: 'Received' }).first()).toBeVisible();
    await expect(page.locator('.page-header-actions a', { hasText: 'Receive Stock' })).toHaveCount(0);
    await expect(page.locator('.category-view-item', { hasText: 'Received By' }).locator('dd')).not.toHaveText('Not yet received');

    const itemRows = page.locator('.purchase-items-detail tbody tr');
    await expect(itemRows.nth(0).locator('td').nth(2)).toHaveText('10');
    await expect(itemRows.nth(0).locator('td').nth(5)).toHaveText('2 Batches');
    await expect(itemRows.nth(1).locator('td').nth(5)).toHaveText('1 Batch');

    // View Batches: the frozen modal.
    await itemRows.nth(0).locator('button[aria-label="View Batches"]').click();
    const modal = page.locator('.modal.show');
    await expect(modal.locator('.modal-title')).toHaveText(`${names.medicineA} Batches`);
    await expect(modal.locator('.batch-breakdown > div')).toHaveCount(2);
    await expect(modal.locator('.batch-breakdown > div').first()).toContainText(`A1-${run}`);
    await expect(modal.locator('.batch-breakdown > div').first()).toContainText('6 units · Main Branch · Expiry:');
    await modalReady(page, '.modal.show');
    await modal.locator('.modal-footer button', { hasText: 'Close' }).click();
    await expect(modal).toHaveCount(0);
  });

  test('Medicine Details shows the batch table, the count and the nearest valid expiry', async ({ page }) => {
    await signIn(page, 'admin', `/medicines?search=${encodeURIComponent(names.medicineA)}`);
    await page.locator('tbody tr').first().locator(`a[aria-label="View ${names.medicineA}"]`).click();
    const table = page.locator('.medicine-batch-table tbody tr');
    await expect(table).toHaveCount(2);
    await expect(table.nth(0).locator('td').nth(0)).toHaveText(`A1-${run}`);
    await expect(table.nth(0).locator('td').nth(1)).toHaveText('6');
    await expect(table.nth(0).locator('.badge-status')).toHaveText('Safe');
    await expect(page.locator('.medicine-stock-metric', { hasText: 'Number of Batches' }).locator('strong')).toHaveText('2');
    await expect(page.locator('.medicine-stock-metric', { hasText: 'Nearest Valid Expiry' }).locator('strong')).toHaveText(`30 Jun ${nextYear}`);
    // Since L11A: the received batches that have not expired (6 + 4).
    await expect(page.locator('.medicine-stock-metric', { hasText: 'Current Saleable Stock' }).locator('strong')).toHaveText('10');

    // At phone width the page does not scroll sideways: only the batch table scrolls inside its card.
    await page.setViewportSize({ width: 390, height: 844 });
    await page.reload();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    expect(await page.locator('.medicine-batch-table .table-responsive').evaluate(element => element.scrollWidth > element.clientWidth)).toBe(true);
  });

  test('the pharmacist receives from the dashboard shortcut', async ({ page }) => {
    await signIn(page, 'pharmacist', '/dashboard');
    await page.locator('.quick-action', { hasText: 'Receive Stock' }).click();
    await expect(page).toHaveURL(/\/purchases$/);
    await page.goto(`/purchases?search=${encodeURIComponent(drafts.pharmacist.reference)}`);
    await page.locator(`a[aria-label="Receive ${drafts.pharmacist.reference}"]`).click();
    await fillRow(batchRows(card(page, names.medicineA)).first(), { number: `P1-${run}`, expiry: expiryA });
    await page.locator('#receiveForm [data-confirm-trigger]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Stock received successfully.')).toBeVisible();
    await expect(page.locator('.badge-status', { hasText: 'Received' }).first()).toBeVisible();
  });

  test('the cashier gets 403 on the receive page', async ({ page }) => {
    await signIn(page, 'cashier', '/dashboard');
    const response = await page.goto(`${drafts.phone.url}/receive`);
    expect(response.status()).toBe(403);
  });

  test('at phone width the receive page stays usable: only the batch table scrolls sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'admin', `${drafts.phone.url}/receive`);
    await expect(page.locator('h1')).toHaveText('Receive Stock');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await expect(page.locator('#receiveForm [data-confirm-trigger]')).toBeVisible();
    await expect(page.locator('[data-add-batch]')).toBeVisible();
    await card(page, names.medicineB).locator('[data-add-batch]').click();
    await expect(batchRows(card(page, names.medicineB))).toHaveCount(2);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  });
});
