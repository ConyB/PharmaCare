const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');
const { execFileSync } = require('node:child_process');

// L15: Low Stock Alerts and Expiry Alerts. These specs CREATE records (a category, two medicines, an Opening Stock batch),
// so they only run through scripts/e2e-isolated.ps1 (its own server on the throw-away
// pharmacare_test, E2E_ISOLATED=1, random passwords). scripts/e2e-stock-fixture.php (unchanged) adds an expired and a
// depleted batch to medicine A. Other specs share the database, so every list is narrowed by this run's id. No password
// is written here: they come from the environment.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Date.now().toString(36).toUpperCase();
const names = {
  category: `E2E AlrCat ${run}`,
  medicineA: `E2E AlrMedA ${run}`,   // 5 as Opening Stock (reorder level 10): Low Stock; batches expiring soon, expired, depleted
  medicineB: `E2E AlrMedB ${run}`    // no stock: Out of Stock
};
const soon = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);   // within the 30-day warning period

async function signIn(page, role, path = '/dashboard') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  if (path !== '/dashboard') await page.goto(path);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const rows = page => page.locator('.alerts-table tbody tr');
const row = (page, text) => page.locator('.alerts-table tbody tr', { hasText: text });
const card = (page, label) => page.locator('.alerts-summary-card', { has: page.locator('span', { hasText: new RegExp(`^${label}$`) }) }).locator('strong');
const noSidewaysScroll = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

async function searchFor(page, term) {
  await page.locator('#filterSearch').fill(term);
  await Promise.all([page.waitForNavigation(), page.locator('#filterSearch').press('Enter')]);
}

async function addMedicine(page, name) {
  await page.goto('/medicines/create');
  await page.locator('#name').fill(name);
  await page.locator('#medicine_category_id').selectOption({ label: names.category });
  await page.locator('#dosage_form').selectOption('Tablet');
  await page.locator('#strength').fill('500 mg');
  await page.locator('#unit').selectOption('Pack');
  await page.locator('#selling_price').fill('2500');
  await page.locator('#reorder_level').fill('10');
  await page.locator('form button[type="submit"]').click();
  await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
}

test.describe('Alerts (L15)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: medicine A low (5 expiring soon, plus an expired and a depleted batch), medicine B out of stock', async ({ page }) => {
    await signIn(page, 'admin', '/categories');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await page.locator('#category-add-name').fill(names.category);
    await page.locator('#category-add button[type="submit"]').click();
    await expect(toast(page, 'Category added successfully.')).toBeVisible();

    await addMedicine(page, names.medicineA);
    await addMedicine(page, names.medicineB);

    // Opening Stock, not a received purchase: this spec runs before purchases.spec (alphabetical order) in one shared
    // database, and purchases.spec checks the list's empty state before any purchase exists.
    await page.goto(`/stock?search=${encodeURIComponent(names.medicineA)}`);
    await page.locator('.stock-table tbody tr', { hasText: names.medicineA }).locator('a[aria-label^="View stock details"]').click();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
    await page.locator('#stock-opening-batch_number').fill(`SOON-${run}`);
    await page.locator('#stock-opening-quantity').fill('5');
    await page.locator('#stock-opening-expiry_date').fill(soon);
    await page.locator('#stock-opening-unit_cost').fill('1500');
    await page.locator('#stock-opening button[type="submit"]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, `Opening stock recorded: batch SOON-${run}`)).toBeVisible();

    execFileSync('php', ['scripts/e2e-stock-fixture.php', names.medicineA, run], { stdio: 'pipe' });
  });

  test('the pharmacist opens Low Stock from the sidebar, filters Out of Stock and opens Stock Details from a row', async ({ page }) => {
    await signIn(page, 'pharmacist');
    await page.locator('#appSidebar a[title="Low Stock"]').click();
    await expect(page).toHaveURL(/\/alerts\/low-stock$/);
    await expect(page).toHaveTitle(/^Low Stock Alerts \| /);
    await expect(page.locator('.alerts-header h1')).toHaveText('Low Stock Alerts');
    await expect(page.locator('.alerts-summary-card > div > span')).toHaveText(['Low Stock Medicines', 'Out of Stock Medicines']);
    await expect(page.locator('.page-header-actions', { hasText: 'Go to Purchases' })).toHaveCount(0);

    await searchFor(page, run);
    await expect(rows(page)).toHaveCount(2);
    await expect(rows(page).first()).toContainText(names.medicineB);   // Out of Stock first
    await expect(row(page, names.medicineA).locator('td').nth(2)).toHaveText('5');
    await expect(row(page, names.medicineA).locator('.badge-status')).toHaveText('Low Stock');
    await expect(row(page, names.medicineA).locator('td').nth(5)).not.toHaveText('No valid batch');
    await expect(page.locator('.alerts-table-heading > span')).toHaveText('2 alerts');

    await Promise.all([page.waitForNavigation(), page.locator('#lowAlertStatus').selectOption('Out of Stock')]);
    await expect(page).toHaveURL(/status=Out(\+|%20)of(\+|%20)Stock/);
    await expect(rows(page)).toHaveCount(1);
    await expect(row(page, names.medicineB).locator('.badge-status')).toHaveText('Out of Stock');
    await expect(row(page, names.medicineB).locator('td').nth(5)).toHaveText('No valid batch');
    await expect(page.locator('.filter-actions a', { hasText: 'Reset Filters' })).toBeVisible();

    await row(page, names.medicineB).locator('a', { hasText: 'Stock' }).click();
    await expect(page.locator('h1')).toHaveText(`${names.medicineB} — Stock Details`);
  });

  test('the pharmacist sees an expired and an expiring batch, opens Batch Details and follows Stock', async ({ page }) => {
    await signIn(page, 'pharmacist');
    await page.locator('#appSidebar a[title="Expiry Alerts"]').click();
    await expect(page).toHaveURL(/\/alerts\/expiry$/);
    await expect(page).toHaveTitle(/^Expiry Alerts \| /);
    await expect(page.locator('.alerts-summary-card > div > span')).toHaveText(['Expired Batches', 'Expiring Soon', 'Units at Risk']);

    await searchFor(page, run);
    await expect(rows(page)).toHaveCount(2);                              // the depleted batch is not an alert
    await expect(rows(page).nth(0)).toContainText(`EXP-${run}`);         // Expired first
    await expect(rows(page).nth(1)).toContainText(`SOON-${run}`);
    await expect(row(page, `EXP-${run}`).locator('.badge-status')).toHaveText('Expired');
    await expect(row(page, `EXP-${run}`).locator('.alerts-days')).toHaveText('Expired 1 day ago');
    await expect(row(page, `SOON-${run}`).locator('.badge-status')).toHaveText('Expiring Soon');
    await expect(row(page, `SOON-${run}`).locator('td').nth(4)).toHaveText(/^Expires in (9|10) days$/);   // soon is a UTC date; Kampala is UTC+3
    await expect(row(page, `SOON-${run}`).locator('.alert-row-actions > *')).toHaveText(['Batch', 'Medicine', 'Stock']);

    await row(page, `EXP-${run}`).locator('button', { hasText: 'Batch' }).click();
    const modal = page.locator('.modal.show');
    await expect(modal.locator('.modal-title')).toHaveText('Batch Details');
    await expect(modal.locator('.category-view-item', { hasText: 'Expiry Status' }).locator('dd')).toHaveText('Expired');
    await expect(modal.locator('.category-view-item', { hasText: 'Purchase Cost' })).toHaveCount(1);
    await modal.locator('.modal-footer button', { hasText: 'Close' }).click();
    await expect(modal).toHaveCount(0);

    await row(page, `EXP-${run}`).locator('a', { hasText: 'Stock' }).click();
    await expect(page.locator('h1')).toHaveText(`${names.medicineA} — Stock Details`);
  });

  test('the administrator reaches Purchases from Go to Purchases and a filtered page from a dashboard card', async ({ page }) => {
    await signIn(page, 'admin', '/alerts/low-stock');
    await page.locator('.page-header-actions a', { hasText: 'Go to Purchases' }).click();
    await expect(page).toHaveURL(/\/purchases$/);

    await page.goto('/dashboard');
    await page.locator('.dashboard-alert a[aria-label="View Out of Stock"]').click();
    await expect(page).toHaveURL(/\/alerts\/low-stock\?status=Out(\+|%20)of(\+|%20)Stock$/);
    await expect(page.locator('#lowAlertStatus')).toHaveValue('Out of Stock');

    await page.goto('/dashboard');
    await page.locator('.dashboard-alert a[aria-label="View Expired Batches"]').click();
    await expect(page).toHaveURL(/\/alerts\/expiry\?status=Expired$/);
    await expect(page.locator('#expiryAlertStatus')).toHaveValue('Expired');
    await searchFor(page, run);
    await expect(rows(page)).toHaveCount(1);
    await expect(rows(page).first()).toContainText(`EXP-${run}`);
  });

  test('the cashier sees the same rows with "Awareness only" and no buttons', async ({ page }) => {
    await signIn(page, 'cashier', '/alerts/low-stock');
    await searchFor(page, run);
    await expect(rows(page)).toHaveCount(2);
    await expect(page.locator('.alerts-table tbody td.table-actions')).toHaveText(['Awareness only', 'Awareness only']);
    await expect(page.locator('.alert-row-actions')).toHaveCount(0);
    await expect(page.getByText('Go to Purchases')).toHaveCount(0);

    await page.goto('/alerts/expiry');
    await searchFor(page, run);
    await expect(rows(page)).toHaveCount(2);
    await expect(page.locator('.alerts-table tbody td.table-actions')).toHaveText(['Awareness only', 'Awareness only']);
    await expect(page.locator('.alert-row-actions')).toHaveCount(0);
    await expect(page.locator('.modal[id^="batch-"]')).toHaveCount(0);

    await page.goto('/dashboard');
    await page.locator('.dashboard-alert a[aria-label="View Low Stock Medicines"]').click();
    await expect(page).toHaveURL(/\/stock$/);
  });

  test('at phone width neither page scrolls sideways; only the table scrolls inside its card', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'admin', '/alerts/low-stock');
    expect(await noSidewaysScroll(page)).toBe(true);
    await expect(page.locator('.alerts-header .btn', { hasText: 'Go to Purchases' })).toBeVisible();
    await expect(card(page, 'Low Stock Medicines')).toBeVisible();

    await page.goto('/alerts/expiry');
    expect(await noSidewaysScroll(page)).toBe(true);
    await expect(card(page, 'Units at Risk')).toBeVisible();
    const responsive = page.locator('.alerts-table .table-responsive');
    expect(await responsive.evaluate(element => element.scrollWidth > element.clientWidth)).toBe(true);
  });
});
