const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// L14: Prescriptions and Dispensing. These specs CREATE records (a category, medicines, Opening Stock, prescriptions, a
// dispensing sale and its cancellation), so they only run through scripts/e2e-isolated.ps1 (E2E_ISOLATED=1, the
// throw-away pharmacare_test, random passwords). No password is written here.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Math.random().toString(36).slice(2, 8).toUpperCase();
const names = { category: `E2E RxCat ${run}`, first: `E2E RxFirst ${run}`, second: `E2E RxSecond ${run}` };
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
const statusBadge = page => page.locator('.prescription-definition > div', { hasText: 'Status' }).locator('.badge-status');
const option = name => `${name} · 250 mg`;

async function addMedicine(page, name, price) {
  await page.goto('/medicines/create');
  await page.locator('#name').fill(name);
  await page.locator('#medicine_category_id').selectOption({ label: names.category });
  await page.locator('#dosage_form').selectOption('Tablet');
  await page.locator('#strength').fill('250 mg');
  await page.locator('#unit').selectOption('Pack');
  await page.locator('#selling_price').fill(price);
  await page.locator('#reorder_level').fill('2');
  await page.locator('form button[type="submit"]').click();
  await expect(toast(page, 'Medicine added successfully.')).toBeVisible();

  await page.goto(`/stock?search=${encodeURIComponent(name)}`);
  await page.locator('.stock-table tbody tr', { hasText: name }).locator('a[aria-label^="View stock details"]').click();
  await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
  await page.locator('#stock-opening-batch_number').fill(`RX-${run}-${price}`);
  await page.locator('#stock-opening-quantity').fill('20');
  await page.locator('#stock-opening-expiry_date').fill(`${nextYear}-06-01`);
  await page.locator('#stock-opening-unit_cost').fill('100');
  await page.locator('#stock-opening button[type="submit"]').click();
  await modalReady(page, '#confirmModal');
  await page.locator('#confirmModalAction').click();
  await expect(toast(page, 'Opening stock recorded')).toBeVisible();
}

/** Fills the Add Prescription form with [medicine name, quantity] rows and saves it; returns the PRE number. */
async function recordPrescription(page, rows, prescriber) {
  await page.goto('/prescriptions');
  await page.locator('.page-header-actions').getByRole('link', { name: 'Add Prescription' }).click();
  await expect(page).toHaveURL(/\/prescriptions\/create$/);
  await page.locator('#prescriber_name').fill(prescriber);
  for (const [index, [name, quantity]] of rows.entries()) {
    if (index > 0) await page.getByRole('button', { name: 'Add Medicine' }).click();
    const row = page.locator('#prescriptionItems [data-prescription-item]').nth(index);
    await row.locator('select').selectOption({ label: option(name) });
    await row.locator('input[name$="[quantity]"]').fill(String(quantity));
  }
  await page.getByRole('button', { name: 'Save Prescription' }).click();
  await expect(toast(page, 'Prescription recorded successfully.')).toBeVisible();
  await expect(page).toHaveURL(/\/prescriptions\/\d+$/);
  return (await page.locator('.page-header h1').innerText()).trim();
}

let reference = '';
let detailsUrl = '';

test.describe('Prescriptions and dispensing (L14)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: two medicines (UGX 500 and UGX 800) with 20 units each', async ({ page }) => {
    await signIn(page);
    await page.goto('/categories');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await page.locator('#category-add-name').fill(names.category);
    await page.locator('#category-add button[type="submit"]').click();
    await expect(toast(page, 'Category added successfully.')).toBeVisible();
    await addMedicine(page, names.first, '500');
    await addMedicine(page, names.second, '800');
  });

  test('the Pharmacist records a 2-item prescription, edits it and starts processing it', async ({ page }) => {
    await signIn(page, 'pharmacist');
    reference = await recordPrescription(page, [[names.first, 2], [names.second, 1]], 'Dr. E2E Prescriber');
    expect(reference).toMatch(/^PRE-\d{4}-\d{6}$/);
    detailsUrl = page.url();
    await expect(statusBadge(page)).toHaveText('Pending');
    await expect(page.locator('.prescription-items-heading span')).toHaveText('2 items');

    await page.getByRole('link', { name: 'Edit Prescription' }).click();
    await page.locator('#prescriptionItems [data-prescription-item]').nth(1).locator('input[name$="[quantity]"]').fill('3');
    await page.getByRole('button', { name: 'Save Changes' }).click();
    await expect(toast(page, 'Prescription updated successfully.')).toBeVisible();
    await expect(page.locator('.prescription-items-table tbody tr', { hasText: names.second })).toContainText('3');

    await page.goto(`/prescriptions?search=${reference}`);
    const row = page.locator('.prescriptions-table tbody tr', { hasText: reference });
    await row.getByRole('button', { name: `Process ${reference}` }).click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Prescription marked as processing.')).toBeVisible();
    await expect(page.locator('.prescriptions-table tbody tr', { hasText: reference })).toContainText('Processing');
  });

  test('the Pharmacist dispenses it through the checkout and lands on the receipt', async ({ page }) => {
    await signIn(page, 'pharmacist');
    await page.goto(detailsUrl);
    await page.getByRole('link', { name: 'Dispense Prescription' }).click();
    await expect(page).toHaveURL(/\/prescriptions\/\d+\/dispense$/);
    await expect(page.locator('h1')).toHaveText('Prescription Dispensing');
    await expect(page.locator('.prescription-pos-context')).toContainText(`Dispensing ${reference}`);
    await expect(page.locator('#posCustomer')).toHaveValue('Walk-in Customer');
    await expect(page.locator('.prescription-cart-line')).toHaveCount(2);
    await expect(page.locator('.prescription-cart-line', { hasText: names.first })).toContainText('Qty 2');
    await expect(page.locator('.prescription-cart-line', { hasText: names.second })).toContainText('Qty 3');
    await expect(page.locator('#posTotal')).toHaveText('UGX 3,400');

    await page.locator('#posAmount').fill('5000');
    await expect(page.locator('#posChange')).toHaveText('UGX 1,600');
    await page.locator('#completeSale').click();
    await expect(page.locator('#confirmModal')).toContainText('Complete Sale?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();

    await expect(page).toHaveURL(/\/receipts\/\d+$/);
    await expect(toast(page, 'Sale completed and receipt generated.')).toBeVisible();

    await page.goto(detailsUrl);
    await expect(statusBadge(page)).toHaveText('Dispensed');
    await expect(page.locator('.prescription-sale-card')).toContainText(/SAL-\d{4}-\d{6} · Completed/);
    await expect(page.getByRole('link', { name: 'Dispense Prescription' })).toHaveCount(0);
  });

  test('the Administrator cancels the dispensing sale: the prescription is Pending again and can be dispensed', async ({ page }) => {
    await signIn(page);
    await page.goto(detailsUrl);
    await page.locator('.prescription-sale-card').getByRole('link', { name: 'View Sale' }).click();
    // The frozen Prescription row: first in Transaction Information, the PRE number as a link.
    await expect(page.locator('.sale-detail-list').first().locator('> div').first()).toContainText(reference);
    await expect(page.locator('.sale-detail-list a', { hasText: reference })).toHaveAttribute('href', /\/prescriptions\/\d+$/);

    await page.locator('.sale-detail-actions').getByRole('button', { name: 'Cancel Sale' }).click();
    await expect(page.locator('#sale-cancel')).toContainText(`Prescription ${reference} returns to Pending and can be dispensed again.`);
    await page.locator('#sale-cancel-reason').selectOption('Wrong item or quantity');
    await page.locator('#sale-cancel button[type="submit"]').click();
    await expect(toast(page, 'Sale cancelled. Stock returned to its batches.')).toBeVisible();

    await page.goto(detailsUrl);
    await expect(statusBadge(page)).toHaveText('Pending');
    await expect(page.locator('.prescription-cancelled-sale')).toContainText(/Sale SAL-\d{4}-\d{6} was cancelled on /);
    await page.getByRole('link', { name: 'Dispense Prescription' }).click();
    await expect(page).toHaveURL(/\/dispense$/);
    await page.locator('#posPayment').selectOption('Mobile Money');
    await expect(page.locator('#posAmount')).toHaveValue('3400');
    await expect(page.locator('#completeSale')).toBeEnabled();

    // Cancel Dispensing goes back to the prescription and changes nothing.
    await page.locator('#clearSale').click();
    await expect(page.locator('#confirmModal')).toContainText('Cancel prescription dispensing?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(page).toHaveURL(detailsUrl);
    await expect(statusBadge(page)).toHaveText('Pending');
  });

  test('Cancel Prescription on another prescription makes it Cancelled for good', async ({ page }) => {
    await signIn(page, 'pharmacist');
    const other = await recordPrescription(page, [[names.first, 1]], 'Dr. E2E Other');
    await page.locator('.prescription-detail-actions').getByRole('button', { name: `Cancel ${other}` }).click();
    await expect(page.locator('#confirmModal')).toContainText('Cancel prescription?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Prescription cancelled.')).toBeVisible();
    await expect(statusBadge(page)).toHaveText('Cancelled');
    await expect(page.getByRole('link', { name: 'Edit Prescription' })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Dispense Prescription' })).toHaveCount(0);
  });

  test('the Cashier has no Prescriptions entry and gets Access Denied at /prescriptions', async ({ page }) => {
    await signIn(page, 'cashier');
    await expect(page.locator('.app-sidebar a[href$="/prescriptions"]')).toHaveCount(0);
    await expect(page.locator('.app-sidebar')).not.toContainText('Prescriptions');
    const response = await page.goto('/prescriptions');
    expect(response.status()).toBe(403);
    await expect(page.getByRole('heading', { name: 'Access denied' })).toBeVisible();
    await expect(page.locator('body')).not.toContainText(reference);
  });

  test('phone width: the list, the form and the dispensing page do not scroll sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'pharmacist');
    await page.goto('/prescriptions');
    await expect(page.locator('.prescriptions-table')).toBeVisible();
    expect(await noSidewaysScroll(page)).toBe(true);
    await page.goto('/prescriptions/create');
    await page.getByRole('button', { name: 'Add Medicine' }).click();
    expect(await noSidewaysScroll(page)).toBe(true);
    await page.goto(`${detailsUrl}/dispense`);
    await expect(page.locator('.prescription-cart-line')).toHaveCount(2);
    expect(await noSidewaysScroll(page)).toBe(true);
  });
});
