const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');
const { execFileSync } = require('node:child_process');

// L11B: Record Opening Stock and Adjust / Write Off on Stock Details (Administrator only). These specs CREATE and CHANGE
// records (a category, medicines, batches, movements), so they only run through scripts/e2e-isolated.ps1 (its own server
// on the throw-away pharmacare_test, E2E_ISOLATED=1, random passwords). scripts/e2e-stock-fixture.php adds an expired
// batch (receiving refuses a past expiry). No password is written here: they come from the environment.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

// Random, so another spec's run id (a time stamp) can never be found inside these names.
const run = Math.random().toString(36).slice(2, 8).toUpperCase();
const names = {
  category: `E2E AdjCat ${run}`,
  medicine: `E2E AdjMed ${run}`,
  inactive: `E2E AdjOff ${run}`
};
const opening = `OPN-${run}`;
const nextYear = new Date().getFullYear() + 1;
const today = new Date(Date.now() + 3 * 3600000).toISOString().slice(0, 10);   // Africa/Kampala is UTC+3

async function signIn(page, role = 'admin') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const metric = (page, label) => page.locator('.stock-metric', { has: page.locator('span', { hasText: new RegExp(`^${label}$`) }) }).locator('strong');
const batchRow = (page, number) => page.locator('.stock-table tbody tr', { has: page.locator('td:first-child', { hasText: new RegExp(`^${number}$`) }) });
const noSidewaysScroll = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
const adjustButton = page => page.locator('.page-header-actions [data-modal-open="stock-adjust"]');
const openingButton = page => page.locator('.page-header-actions [data-modal-open="stock-opening"]');

async function openDetails(page, name) {
  await page.goto(`/stock?search=${encodeURIComponent(name)}`);
  await page.locator('.stock-table tbody tr', { hasText: name }).locator('a[aria-label^="View stock details"]').click();
  await expect(page.locator('h1')).toHaveText(`${name} — Stock Details`);
}

async function addMedicine(page, name) {
  await page.goto('/medicines/create');
  await page.locator('#name').fill(name);
  await page.locator('#medicine_category_id').selectOption({ label: names.category });
  await page.locator('#dosage_form').selectOption('Tablet');
  await page.locator('#strength').fill('250 mg');
  await page.locator('#unit').selectOption('Pack');
  await page.locator('#selling_price').fill('3000');
  await page.locator('#reorder_level').fill('10');
  await page.locator('form button[type="submit"]').click();
  await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
}

// Fills the Adjust / Write Off modal (it must be open). The batch is chosen by its number.
async function fillAdjust(page, { type, batch, quantity, reason, note }) {
  const modal = page.locator('#stock-adjust');
  await modal.locator('#stock-adjust-type').selectOption(type);
  const value = await modal.locator('#stock-adjust-batch_id option', { hasText: new RegExp(`^${batch} ·`) }).getAttribute('value');
  await modal.locator('#stock-adjust-batch_id').selectOption(value);
  if (quantity !== undefined) await modal.locator('#stock-adjust-quantity').fill(String(quantity));
  if (reason) await modal.locator('#stock-adjust-reason').selectOption(reason);
  if (note !== undefined) await modal.locator('#stock-adjust-notes').fill(note);
}

async function saveAndConfirm(page, modalId, title) {
  await page.locator(`#${modalId} button[type="submit"]`).click();
  await expect(page.locator('#confirmModal.show #confirmModalTitle')).toHaveText(title);
  await modalReady(page, '#confirmModal');
  await page.locator('#confirmModalAction').click();
}

test.describe('Stock adjustments (L11B)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: a category and two medicines without stock', async ({ page }) => {
    await signIn(page);
    await page.goto('/categories');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await page.locator('#category-add-name').fill(names.category);
    await page.locator('#category-add button[type="submit"]').click();
    await expect(toast(page, 'Category added successfully.')).toBeVisible();
    await addMedicine(page, names.medicine);
    await addMedicine(page, names.inactive);
  });

  test('Opening Stock for a medicine with no batches: the confirm lists every fixed value, Cancel keeps the form, Confirm saves', async ({ page }) => {
    await signIn(page);
    await openDetails(page, names.medicine);
    await expect(adjustButton(page)).toBeDisabled();
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Back to Current Stock', 'Adjust / Write Off', 'Record Opening Stock']);

    await openingButton(page).click();
    const modal = page.locator('#stock-opening');
    await expect(modal.locator('.modal-title')).toHaveText('Record Opening Stock');
    await expect(modal.locator('#stock-opening-expiry_date')).toHaveValue('');   // no default expiry
    await modal.locator('#stock-opening-batch_number').fill(opening);
    await modal.locator('#stock-opening-quantity').fill('40');
    await modal.locator('#stock-opening-expiry_date').fill(`${nextYear}-09-01`);
    await modal.locator('#stock-opening-unit_cost').fill('2500.5');
    await modal.locator('#stock-opening-notes').fill('Go-live count');

    await modal.locator('button[type="submit"]').click();
    await expect(page.locator('#confirmModal.show #confirmModalTitle')).toHaveText('Record Opening Stock?');
    await expect(page.locator('#stock-opening.show')).toHaveCount(0);   // never two modals at once
    const text = page.locator('#confirmModalText');
    await expect(text).toContainText(`Batch Number: ${opening}`);
    await expect(text).toContainText('Quantity: 40');
    await expect(text).toContainText(`Expiry Date: 01 Sep ${nextYear}`);
    await expect(text).toContainText('Manufacture Date: none');
    await expect(text).toContainText('Unit Cost: UGX 2,500.50');
    await expect(text).toContainText('Check these carefully: the batch number, dates and cost cannot be changed later. Only the quantity can be corrected with an adjustment.');
    await expect(text).not.toContainText('a mistake is corrected with another adjustment');
    await expect(page.locator('#confirmModalAction')).toHaveText('Record Opening Stock');

    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModal .btn-secondary', { hasText: 'Cancel' }).click();
    await expect(page.locator('#stock-opening.show')).toHaveCount(1);
    await expect(modal.locator('#stock-opening-batch_number')).toHaveValue(opening);
    await expect(modal.locator('#stock-opening-unit_cost')).toHaveValue('2500.5');

    await saveAndConfirm(page, 'stock-opening', 'Record Opening Stock?');
    await expect(toast(page, `Opening stock recorded: batch ${opening}, 40 units (ADJ-`)).toBeVisible();
    await expect(metric(page, 'Saleable Stock')).toHaveText('40');
    await expect(batchRow(page, opening)).toHaveCount(1);
    await batchRow(page, opening).locator('button[aria-label^="View batch"]').click();
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Supplier' }).locator('dd')).toHaveText('—');
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Purchase Cost' }).locator('dd')).toHaveText('UGX 2,500.50');
  });

  test('a refused save reopens the modal with every typed value and the message', async ({ page }) => {
    await signIn(page);
    await openDetails(page, names.medicine);
    await openingButton(page).click();
    const modal = page.locator('#stock-opening');
    await modal.locator('#stock-opening-batch_number').fill(`BAD-${run}`);
    await modal.locator('#stock-opening-quantity').fill('3');
    await modal.locator('#stock-opening-expiry_date').fill(today);   // today is refused
    await modal.locator('#stock-opening-unit_cost').fill('10');
    await saveAndConfirm(page, 'stock-opening', 'Record Opening Stock?');

    await expect(page.locator('#stock-opening.show')).toHaveCount(1);
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    await expect(modal.locator('#stock-opening-expiry_date')).toHaveClass(/is-invalid/);
    await expect(modal.locator('[data-error-for="expiry_date"]')).toHaveText('Every batch needs a future expiry date.');
    await expect(modal.locator('#stock-opening-batch_number')).toHaveValue(`BAD-${run}`);
    await expect(modal.locator('#stock-opening-quantity')).toHaveValue('3');
    await expect(metric(page, 'Number of Batches')).toHaveText('1');
  });

  test('the batch options follow the type, and each adjustment and write-off goes through its confirm step', async ({ page }) => {
    execFileSync('php', ['scripts/e2e-stock-fixture.php', names.medicine, run], { stdio: 'pipe' });   // EXP- (5 left), DEP- (0 of 8)
    await signIn(page);
    await openDetails(page, names.medicine);
    await expect(metric(page, 'Physical Remaining Quantity')).toHaveText('45');

    await adjustButton(page).click();
    const modal = page.locator('#stock-adjust');
    const enabled = async type => {
      await modal.locator('#stock-adjust-type').selectOption(type);
      return modal.locator('#stock-adjust-batch_id option:not([value=""]):not([disabled])').allInnerTexts();
    };
    expect((await enabled('EXPIRED')).map(text => text.split(' ·')[0])).toEqual([`EXP-${run}`]);
    expect((await enabled('ADJUSTMENT_IN')).map(text => text.split(' ·')[0])).toEqual([`DEP-${run}`]);
    expect((await enabled('ADJUSTMENT_OUT')).map(text => text.split(' ·')[0]).sort()).toEqual([`EXP-${run}`, opening].sort());
    await expect(modal.locator('[data-reason-field]')).toBeVisible();
    await modal.locator('#stock-adjust-type').selectOption('DAMAGED');
    await expect(modal.locator('[data-reason-field]')).toBeHidden();

    // Adjustment Out 5 from the opening batch.
    await fillAdjust(page, { type: 'ADJUSTMENT_OUT', batch: opening, quantity: 5, reason: 'Count Correction', note: 'Shelf count' });
    await expect(modal.locator('[data-quantity-hint]')).toHaveText('Up to 40.');
    await modal.locator('button[type="submit"]').click();
    await expect(page.locator('#confirmModalText')).toHaveText(`Batch ${opening} of ${names.medicine} in Main Branch goes from 40 to 35 units (−5). This cannot be undone; a mistake is corrected with another adjustment.`);
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, `Adjustment Out recorded: batch ${opening}, −5 units (ADJ-`)).toBeVisible();
    await expect(metric(page, 'Saleable Stock')).toHaveText('35');

    // Damaged 2, then Adjustment In 3 (back up to 36 of 40 received).
    await adjustButton(page).click();
    await fillAdjust(page, { type: 'DAMAGED', batch: opening, quantity: 2, note: 'Crushed box' });
    await saveAndConfirm(page, 'stock-adjust', 'Write Off Damaged Stock?');
    await expect(toast(page, `Damaged stock written off: batch ${opening}, 2 units (ADJ-`)).toBeVisible();
    await adjustButton(page).click();
    await fillAdjust(page, { type: 'ADJUSTMENT_IN', batch: opening, quantity: 3, reason: 'Other', note: 'Found in the store room' });
    await saveAndConfirm(page, 'stock-adjust', 'Record Adjustment In?');
    await expect(toast(page, `Adjustment In recorded: batch ${opening}, +3 units (ADJ-`)).toBeVisible();
    await expect(metric(page, 'Saleable Stock')).toHaveText('36');

    // Expired: the full remaining quantity is filled in; no note needed. The expired-units note disappears.
    await expect(page.locator('.stock-note')).toHaveText('5 expired units excluded from saleable stock.');
    await adjustButton(page).click();
    await fillAdjust(page, { type: 'EXPIRED', batch: `EXP-${run}` });
    await expect(modal.locator('#stock-adjust-quantity')).toHaveValue('5');
    await saveAndConfirm(page, 'stock-adjust', 'Write Off Expired Stock?');
    await expect(toast(page, `Expired stock written off: batch EXP-${run}, 5 units (ADJ-`)).toBeVisible();
    await expect(page.locator('.stock-note')).toHaveCount(0);
    await expect(metric(page, 'Physical Remaining Quantity')).toHaveText('36');
    await expect(batchRow(page, `EXP-${run}`).locator('.badge-status').nth(1)).toHaveText('Depleted');
  });

  test('a double click on Save and on Confirm saves once', async ({ page }) => {
    await signIn(page);
    await openDetails(page, names.medicine);
    await adjustButton(page).click();
    await fillAdjust(page, { type: 'DAMAGED', batch: opening, quantity: 1, note: 'Double click check' });
    await page.locator('#stock-adjust button[type="submit"]').dblclick();
    await expect(page.locator('#confirmModal.show')).toHaveCount(1);
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').dblclick();
    await expect(toast(page, `Damaged stock written off: batch ${opening}, 1 unit (ADJ-`)).toBeVisible();
    await expect(metric(page, 'Saleable Stock')).toHaveText('35');

    // The ledger search does not cover notes: two Damaged rows exist for the medicine (the earlier one and this one).
    await page.goto(`/stock-movements?search=${encodeURIComponent(names.medicine)}&type=DAMAGED`);
    await expect(page.locator('.movements-table tbody tr')).toHaveCount(2);
  });

  test('the ledger shows the new movements with their labels, and offers the new types', async ({ page }) => {
    await signIn(page);
    await page.goto(`/stock-movements?search=${encodeURIComponent(names.medicine)}`);
    const types = await page.locator('.movements-table tbody tr td:nth-child(4)').allInnerTexts();
    expect([...new Set(types)].sort()).toEqual(['Adjustment In', 'Adjustment Out', 'Damaged Stock', 'Expired Stock']);
    expect(types.length).toBe(6);   // Opening Stock (In), Out, Damaged, In, Expired, Damaged (double-click check)
    for (const label of ['Adjustment In', 'Adjustment Out', 'Expired Stock', 'Damaged Stock']) {
      await expect(page.locator('#movementType option', { hasText: label })).toHaveCount(1);
    }
    await page.locator('.movements-table tbody tr', { hasText: 'Expired Stock' }).locator('button[aria-label^="View stock movement"]').click();
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Notes / Reason' }).locator('dd')).toHaveText('Expired stock written off.');
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Reference Type' }).locator('dd')).toHaveText('Adjustment');
  });

  test('the pharmacist and the cashier see no adjustment buttons', async ({ page }) => {
    for (const role of ['pharmacist', 'cashier']) {
      await signIn(page, role);
      await openDetails(page, names.medicine);
      await expect(adjustButton(page)).toHaveCount(0);
      await expect(openingButton(page)).toHaveCount(0);
      await expect(page.locator('#stock-adjust, #stock-opening')).toHaveCount(0);
      await page.locator('#logoutForm').evaluate(form => form.submit());
      await expect(page).toHaveURL(/\/login$/);
    }
  });

  test('an inactive medicine: the warning, and Record Opening Stock disabled', async ({ page }) => {
    await signIn(page);
    await page.goto(`/medicines?search=${encodeURIComponent(names.inactive)}`);
    await page.locator(`button[aria-label="Deactivate ${names.inactive}"]`).click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Medicine deactivated successfully.')).toBeVisible();

    await openDetails(page, names.inactive);
    await expect(page.locator('[data-inactive-warning]')).toHaveText('This medicine is inactive. Opening Stock and Adjustment In are not possible until an Administrator reactivates it; Adjustment Out and write-offs are still possible.');
    await expect(openingButton(page)).toBeDisabled();
  });

  test('at phone width the page and both modals do not scroll sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page);
    await openDetails(page, names.medicine);
    expect(await noSidewaysScroll(page)).toBe(true);
    await adjustButton(page).click();
    await expect(page.locator('#stock-adjust.show')).toHaveCount(1);
    expect(await noSidewaysScroll(page)).toBe(true);
    expect(await page.locator('#stock-adjust .modal-dialog').evaluate(element => element.getBoundingClientRect().right <= window.innerWidth)).toBe(true);
    await page.locator('#stock-adjust .btn-close').click();
    await expect(page.locator('#stock-adjust.show')).toHaveCount(0);
    await openingButton(page).click();
    await expect(page.locator('#stock-opening.show')).toHaveCount(1);
    expect(await page.locator('#stock-opening .modal-dialog').evaluate(element => element.getBoundingClientRect().right <= window.innerWidth)).toBe(true);
  });
});
