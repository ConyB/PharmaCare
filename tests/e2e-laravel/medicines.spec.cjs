const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// These specs CREATE and CHANGE medicines and categories, which can never be deleted, so they only run through
// scripts/e2e-isolated.ps1: it starts its own server on the throw-away pharmacare_test database, sets
// E2E_ISOLATED=1 and random passwords, and refuses to run against anything else. Without that they are skipped.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

// Names are unique per run so repeated runs on the same database never collide.
const run = Date.now().toString(36).toUpperCase();
let counter = 0;
const uniqueName = (label = 'Med') => `E2E ${label} ${run}-${++counter}`;

async function signIn(page, role = 'admin', path = '/medicines') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  return page.goto(path);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const importModal = page => page.locator('#csv-import');
const rowFor = (page, name) => page.locator('tbody tr', { hasText: name });

// A category made through the Categories page (nothing is seeded, and medicines need an active category).
async function createCategory(page, name) {
  await page.goto('/categories');
  await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
  await page.locator('#category-add-name').fill(name);
  await page.locator('#category-add button[type="submit"]').click();
  await expect(toast(page, 'Category added successfully.')).toBeVisible();
}

async function fillForm(page, { name, generic = '', category, dosage = 'Tablet', strength = '500 mg', unit = 'Pack', price = '25000', reorder = '20', description = '' }) {
  await page.locator('#name').fill(name);
  await page.locator('#generic_name').fill(generic);
  if (category) await page.locator('#medicine_category_id').selectOption({ label: category });
  await page.locator('#dosage_form').selectOption(dosage);
  await page.locator('#strength').fill(strength);
  await page.locator('#unit').selectOption(unit);
  await page.locator('#selling_price').fill(price);
  await page.locator('#reorder_level').fill(reorder);
  await page.locator('#description').fill(description);
}

async function addMedicine(page, fields) {
  await page.goto('/medicines/create');
  await fillForm(page, fields);
  await page.locator('form button[type="submit"]').click();
}

async function showOnly(page, name) {
  await page.goto(`/medicines?search=${encodeURIComponent(name)}`);
  await expect(rowFor(page, name)).toHaveCount(1);
}

async function chooseCsv(page, content, name = 'medicines.csv', { open = true } = {}) {
  if (open) await page.locator('[data-csv-open]').click();
  await expect(importModal(page)).toBeVisible();
  await page.locator('#csvImportFile').setInputFiles({ name, mimeType: 'text/csv', buffer: Buffer.from(content, 'utf8') });
}

const csvHeader = 'name,generic_name,category_name,dosage_form,strength,unit,selling_price,reorder_level,description,status\r\n';

test.describe('Medicines (Administrator)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  let problems;
  let category;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
    await signIn(page);
    category = uniqueName('Cat');
    await createCategory(page, category);
    await page.goto('/medicines');
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('the page shows the frozen layout, with the stock cards and the Stock Status filter in use (L11A)', async ({ page }) => {
    await expect(page).toHaveTitle(/^Medicines \| .+/);
    await expect(page.locator('.breadcrumbs')).toContainText('Inventory');
    await expect(page.locator('h1')).toHaveText('Medicines');
    await expect(page.locator('.medicine-summary-grid .stat-card')).toHaveCount(4);
    await expect(page.locator('.medicine-summary-grid .stat-label')).toHaveText(['Active Medicines', 'Low Stock Medicines', 'Out of Stock', 'Expiring Batches']);
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Import CSV', 'Download Template', 'Add Medicine']);
    await expect(page.locator('#appSidebar .nav-link-item.active .nav-link-label')).toHaveText('Medicines');
    await expect(page.locator('#medicineStockFilter')).toBeEnabled();
    await expect(page.locator('#medicineStockFilter option')).toHaveText(['All Stock Statuses', 'In Stock', 'Low Stock', 'Out of Stock']);
    await expect(page.locator('#medicineStatusFilter option')).toHaveText(['All Statuses', 'Active', 'Inactive']);
    await expect(page.locator('#medicineCategoryFilter option', { hasText: category })).toHaveCount(1);
    // Real figures since L11A (a number, never a dash), with the frozen notes.
    await expect(page.locator('.medicine-summary-grid .stat-value').nth(1)).toHaveText(/^\d+$/);
    await expect(page.locator('.medicine-summary-grid .stat-note')).toHaveText(['Available in catalog', 'At reorder level', 'No saleable stock', /^Within \d+ days$/]);
  });

  test('adding saves the medicine, opens its details page and shows the toast', async ({ page }) => {
    const name = uniqueName();
    await addMedicine(page, { name, generic: 'Paracetamol', category, price: '25000', description: 'Added by the browser test' });

    await expect(page).toHaveURL(/\/medicines\/\d+$/);
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
    await expect(page.locator('h1')).toHaveText(name);
    await expect(page.locator('.medicine-definition')).toContainText('UGX 25,000');
    await expect(page.locator('.medicine-definition')).toContainText('Added by the browser test');
    // A new medicine has no stock in the branch: 0, Out of Stock, 0 batches and no valid expiry (L11A).
    await expect(page.locator('.medicine-stock-metric > strong')).toHaveText(['0', 'Out of Stock', '0', '—']);
    await expect(page.locator('.medicine-batch-table tbody')).toHaveText('No stock batches');
  });

  test('a failed save returns to the form with the errors, the typed values and the error toast', async ({ page }) => {
    await page.goto('/medicines/create');
    await page.locator('#generic_name').fill('typed generic name');
    await page.locator('form button[type="submit"]').click();

    await expect(page).toHaveURL(/\/medicines\/create$/);
    await expect(page.locator('#name ~ .invalid-feedback')).toHaveText('Medicine name is required.');
    await expect(page.locator('#strength ~ .invalid-feedback')).toHaveText('Strength is required.');
    await expect(page.locator('#medicine_category_id ~ .invalid-feedback')).toHaveText('Choose an active medicine category.');
    await expect(page.locator('#generic_name')).toHaveValue('typed generic name');
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
  });

  test('a duplicate name, strength and dosage form is refused under the name field', async ({ page }) => {
    const name = uniqueName('Dup');
    await addMedicine(page, { name, category });
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();

    await addMedicine(page, { name: name.toLowerCase(), category });
    await expect(page).toHaveURL(/\/medicines\/create$/);
    await expect(page.locator('#name ~ .invalid-feedback')).toHaveText('A medicine with this name, strength and dosage form already exists.');
  });

  test('editing shows the saved values, keeps 25000.50 as typed and saves', async ({ page }) => {
    const name = uniqueName('Edit');
    await addMedicine(page, { name, category, price: '25000' });
    await expect(page).toHaveURL(/\/medicines\/\d+$/);

    await page.locator('a', { hasText: 'Edit Medicine' }).click();
    await expect(page).toHaveURL(/\/medicines\/\d+\/edit$/);
    await expect(page.locator('h1')).toHaveText('Edit Medicine');
    await expect(page.locator('#name')).toHaveValue(name);
    await expect(page.locator('#selling_price')).toHaveValue('25000');
    await expect(page.locator('#medicine_category_id option:checked')).toHaveText(category);

    await page.locator('#selling_price').fill('25000.50');
    await page.locator('#reorder_level').fill('7');
    await page.locator('form button[type="submit"]').click();
    await expect(toast(page, 'Medicine updated successfully.')).toBeVisible();
    await expect(page.locator('.medicine-definition')).toContainText('UGX 25,000.50');

    await page.locator('a', { hasText: 'Edit Medicine' }).click();
    await expect(page.locator('#selling_price')).toHaveValue('25000.50');
  });

  test('deactivating and activating go through the confirmation dialog, from the list and from the details page', async ({ page }) => {
    const name = uniqueName('Status');
    await addMedicine(page, { name, category });
    await showOnly(page, name);

    await page.locator(`button[aria-label="Deactivate ${name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Deactivate Medicine?');
    await expect(page.locator('#confirmModalText')).toContainText('Existing stock and historical records will remain unchanged.');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Medicine deactivated successfully.')).toBeVisible();
    // The row has two badges since L11A: the stock status, then the medicine status.
    await expect(rowFor(page, name).locator('.badge-status')).toHaveText(['Out of Stock', 'Inactive']);

    await page.locator(`a[aria-label="View ${name}"]`).click();
    await page.locator('button', { hasText: 'Activate' }).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Activate Medicine?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Medicine activated successfully.')).toBeVisible();
    await expect(page.locator('.medicine-definition .badge-status')).toHaveText('Active');
  });

  test('search, the category and status filters, reset and the empty state', async ({ page }) => {
    const name = uniqueName('Find');
    await addMedicine(page, { name, category, strength: '777 mg', generic: 'unique-generic-text' });

    await page.goto('/medicines');
    await page.locator('#filterSearch').fill('unique-generic-text');
    await page.locator('#filterSearch').press('Enter');
    await expect(rowFor(page, name)).toHaveCount(1);
    await expect(page.locator('a', { hasText: 'Reset Filters' })).toBeVisible();

    await page.goto('/medicines');
    await page.locator('#medicineCategoryFilter').selectOption({ label: category });
    await expect(page).toHaveURL(/category=\d+/);
    await expect(rowFor(page, name)).toHaveCount(1);
    await page.locator('#medicineStatusFilter').selectOption('Inactive');
    await expect(page.locator('h2', { hasText: 'No medicines match the selected filters.' })).toBeVisible();
    await page.locator('a', { hasText: 'Reset Filters' }).first().click();
    await expect(page).toHaveURL(/\/medicines$/);
  });

  test('View Stock opens Stock Details, and the Stock Status filter finds a medicine without stock', async ({ page }) => {
    const name = uniqueName('Stock');
    await addMedicine(page, { name, category });
    await showOnly(page, name);
    await expect(rowFor(page, name).locator('.badge-status').first()).toHaveText('Out of Stock');

    await page.locator('#medicineStockFilter').selectOption('In Stock');
    await expect(page).toHaveURL(/stock=In(\+|%20)Stock/);
    await expect(rowFor(page, name)).toHaveCount(0);
    await page.locator('#medicineStockFilter').selectOption('Out of Stock');
    await expect(rowFor(page, name)).toHaveCount(1);

    await page.locator(`a[aria-label="View stock for ${name}"]`).click();
    await expect(page).toHaveURL(/\/stock\/\d+$/);
    await expect(page.locator('h1')).toHaveText(`${name} — Stock Details`);
    await expect(page.locator('#appSidebar a.nav-link-item.active .nav-link-label')).toHaveText('Current Stock');
  });

  test('the template downloads with the headers only', async ({ page }) => {
    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.locator('a', { hasText: 'Download Template' }).click()
    ]);
    expect(download.suggestedFilename()).toBe('medicines-import-template.csv');
    const chunks = [];
    for await (const chunk of await download.createReadStream()) chunks.push(chunk);
    expect(Buffer.concat(chunks).toString('utf8')).toBe(csvHeader);
    // Chromium reports a navigation that turned into a download as a failed request; that is expected here.
    problems = problems.filter(problem => !problem.includes('/imports/medicines/template'));
  });

  test('importing valid and invalid rows shows the preview, imports only the valid ones, and the category shows them', async ({ page }) => {
    const names = [1, 2, 3, 4, 5, 6].map(number => uniqueName(`Imp${number}`));
    const rows = names.map(name => `"${name}",,"${category}",syrup,5 mg,bottle,1500.50,3,,\r\n`).join('');
    await chooseCsv(page, `${csvHeader}${rows}${uniqueName('Bad')},,Nowhere Category,Tablet,5 mg,Pack,100,1,,\r\n`);

    await expect(importModal(page).locator('[data-csv-result]')).toContainText('7 total · 6 valid · 1 invalid');
    await expect(importModal(page).locator('tbody tr').nth(6)).toContainText('Choose an active medicine category.');
    await importModal(page).locator('[data-csv-import-button]').click();
    await expect(toast(page, '6 medicines imported; 1 invalid row skipped.')).toBeVisible();

    await showOnly(page, names[0]);
    await expect(rowFor(page, names[0])).toContainText('Syrup · 5 mg');
    await expect(rowFor(page, names[0])).toContainText('UGX 1,500.50');

    // Category Details: the real count, the first four names, "+2 more" and the View Medicines button.
    await page.goto(`/categories?search=${encodeURIComponent(category)}`);
    await expect(page.locator('.medicine-count')).toHaveText('6');
    await page.locator(`button[aria-label="View ${category}"]`).click();
    const details = page.locator('#category-details');
    await expect(details.locator('[data-detail="medicine_count"]')).toHaveText('6');
    await expect(details.locator('[data-detail-list] li')).toHaveCount(4);
    await expect(details.locator('[data-detail-more]')).toHaveText('+2 more medicines');
    await expect(details.locator('[data-detail-empty]')).toBeHidden();
    await details.locator('a', { hasText: 'View Medicines' }).click();
    await expect(page).toHaveURL(/\/medicines$/);
  });

  test('a file with a missing required column is refused inside the modal', async ({ page }) => {
    await chooseCsv(page, 'name,generic_name\r\nX,Y\r\n');
    await expect(importModal(page).locator('[role="alert"]')).toContainText('Missing required column');
    await expect(importModal(page).locator('button', { hasText: 'Import Medicines' })).toBeDisabled();
  });
});

test.describe('Medicines (Pharmacist and Cashier)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  test('the pharmacist adds and edits, sees the status read-only and has no activate or deactivate (a forged request gets 403)', async ({ page }) => {
    const problems = [];
    page.on('pageerror', error => problems.push(error.message));

    await signIn(page, 'admin');
    const category = uniqueName('PharmCat');
    await createCategory(page, category);
    const seen = uniqueName('Seen');
    await addMedicine(page, { name: seen, category });
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();

    await page.context().clearCookies();
    await signIn(page, 'pharmacist');
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Import CSV', 'Download Template', 'Add Medicine']);
    await showOnly(page, seen);
    await expect(rowFor(page, seen).locator(`a[aria-label="Edit ${seen}"]`)).toHaveCount(1);
    await expect(rowFor(page, seen).locator('[data-confirm-trigger]')).toHaveCount(0);

    await page.goto('/medicines/create');
    await expect(page.locator('#medicineStatusDisplay')).toHaveValue('Active');
    await expect(page.locator('#medicineStatusDisplay')).toHaveAttribute('readonly', '');
    await expect(page.locator('.medicine-help', { hasText: 'Medicine status is managed by an Administrator.' })).toBeVisible();
    const added = uniqueName('PharmAdded');
    await fillForm(page, { name: added, category });
    await page.locator('form button[type="submit"]').click();
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
    await expect(page.locator('.medicine-definition .badge-status')).toHaveText('Active');
    await expect(page.locator('button', { hasText: 'Deactivate' })).toHaveCount(0);

    // Forged request with a valid CSRF token: the role middleware still answers 403.
    const token = await page.locator('meta[name="csrf-token"]').getAttribute('content');
    const forged = await page.request.patch(`${page.url()}/deactivate`, { headers: { 'X-CSRF-TOKEN': token } });
    expect(forged.status()).toBe(403);
    expect(problems).toEqual([]);
  });

  test('the cashier can look, search and filter by category, but has no buttons and gets 403 on the forms', async ({ page }) => {
    const problems = [];
    page.on('pageerror', error => problems.push(error.message));
    await signIn(page, 'cashier');

    await expect(page.locator('h1')).toHaveText('Medicines');
    await expect(page.locator('.page-header-actions')).toHaveCount(0);
    await expect(page.locator('[data-csv-open]')).toHaveCount(0);
    await expect(page.locator('#medicineCategoryFilter')).toHaveCount(1);
    await expect(page.locator('#appSidebar .nav-link-label', { hasText: 'Categories' })).toHaveCount(0);
    await expect(page.locator('#appSidebar .nav-link-item.active .nav-link-label')).toHaveText('Medicines');

    for (const path of ['/medicines/create', '/medicines/999999/edit', '/categories']) {
      const response = await page.request.get(path);
      expect(response.status()).toBe(403);
    }
    expect((await page.request.get('/imports/medicines/template')).status()).toBe(403);
    expect(problems).toEqual([]);
  });
});

test.describe('Medicines at phone width', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.use({ viewport: { width: 390, height: 844 } });

  test('the page does not scroll sideways, the cards and the form are one column and the table scrolls inside its card', async ({ page }) => {
    await signIn(page);
    const category = uniqueName('PhoneCat');
    await createCategory(page, category);
    await addMedicine(page, { name: uniqueName('Phone'), category });
    await page.goto('/medicines');

    const noSidewaysScroll = () => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
    expect(await noSidewaysScroll()).toBe(true);

    const cards = await page.locator('.medicine-summary-grid .stat-card').all();
    const lefts = await Promise.all(cards.map(async card => (await card.boundingBox()).x));
    expect(new Set(lefts.map(Math.round)).size).toBe(1); // one column: every card starts at the same x
    expect(await page.locator('.medicines-table .table-responsive').evaluate(element => element.scrollWidth > element.clientWidth)).toBe(true);
    for (const button of await page.locator('.page-header-actions .btn').all()) {
      const box = await button.boundingBox();
      expect(box.x).toBeGreaterThanOrEqual(0);
      expect(box.x + box.width).toBeLessThanOrEqual(390);
    }

    await page.goto('/medicines/create');
    expect(await noSidewaysScroll()).toBe(true);
    const name = await page.locator('#name').boundingBox();
    const generic = await page.locator('#generic_name').boundingBox();
    expect(Math.round(name.x)).toBe(Math.round(generic.x)); // one column in the form grid
    const submit = await page.locator('form button[type="submit"]').boundingBox();
    expect(submit.x + submit.width).toBeLessThanOrEqual(390);
  });
});
