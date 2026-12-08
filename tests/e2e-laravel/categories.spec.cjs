const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// These specs CREATE and CHANGE categories, and a category can never be deleted, so they only run through
// scripts/e2e-isolated.ps1: it starts its own server on the throw-away pharmacare_test database, sets
// E2E_ISOLATED=1 and random passwords, and refuses to run against anything else. Without that they are skipped.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

// Names are unique per run so repeated runs on the same database never collide. The closing `x` keeps a search
// for "...-1x" from also finding "...-12x" (a search is a "contains" match; -RepeatEach keeps counting).
const run = Date.now().toString(36).toUpperCase();
let counter = 0;
const uniqueName = (label = 'Cat') => `E2E ${label} ${run}-${++counter}x`;

async function signIn(page, role = 'admin', path = '/categories') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  return page.goto(path);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const addModal = page => page.locator('#category-add');
const editModal = page => page.locator('#category-edit');
const detailsModal = page => page.locator('#category-details');
const importModal = page => page.locator('#csv-import');
const rowFor = (page, name) => page.locator('tbody tr', { hasText: name });

async function showOnly(page, name) {
  await page.goto(`/categories?search=${encodeURIComponent(name)}`);
  await expect(rowFor(page, name)).toHaveCount(1);
}

async function addCategory(page, { name, description = '', status = 'Active' }) {
  await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
  await page.locator('#category-add-name').fill(name);
  await page.locator('#category-add-description').fill(description);
  await page.locator('#category-add-status').selectOption(status);
  await addModal(page).locator('button[type="submit"]').click();
}

// Opens the import modal, then picks the file. After a first file the server reopens the modal by itself,
// so a second pick passes { open: false } and only waits for it to be visible.
async function chooseCsv(page, content, name = 'categories.csv', { open = true } = {}) {
  if (open) await page.locator('[data-csv-open]').click();
  await expect(importModal(page)).toBeVisible();
  await page.locator('#csvImportFile').setInputFiles({ name, mimeType: 'text/csv', buffer: Buffer.isBuffer(content) ? content : Buffer.from(content, 'utf8') });
}

test.describe('Categories (Administrator)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
    await signIn(page);
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('the page shows the frozen layout', async ({ page }) => {
    await expect(page).toHaveTitle(/^Categories \| .+/);
    await expect(page.locator('.breadcrumbs')).toContainText('Inventory');
    await expect(page.locator('h1')).toHaveText('Medicine Categories');
    await expect(page.locator('.summary-grid .stat-card')).toHaveCount(3);
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Import CSV', 'Download Template', 'Add Category']);
    await expect(page.locator('#appSidebar .nav-link-item.active .nav-link-label')).toHaveText('Categories');
    await expect(page.locator('label[for="filterSearch"]')).toHaveText('Search');
    await expect(page.locator('#filterStatus option')).toHaveText(['All Statuses', 'Active', 'Inactive']);
  });

  test('adding shows the toast and the row, with Active chosen by default', async ({ page }) => {
    const name = uniqueName();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await expect(page.locator('#category-add-status')).toHaveValue('Active');
    await expect(page.locator('#category-add-status')).toBeEnabled();
    await page.locator('#category-add .btn-close').click();
    await expect(addModal(page)).toBeHidden();

    await addCategory(page, { name, description: 'Added by the browser test' });
    await expect(toast(page, 'Category added successfully.')).toBeVisible();

    await showOnly(page, name);
    await expect(rowFor(page, name)).toContainText('Added by the browser test');
    await expect(rowFor(page, name).locator('.medicine-count')).toHaveText('0');
    await expect(rowFor(page, name).locator('.badge-status')).toHaveText('Active');
  });

  test('a failed save reopens the same modal with the error and the typed values; a fresh Add is clean', async ({ page }) => {
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await page.locator('#category-add-description').fill('typed description');
    await page.locator('#category-add-status').selectOption('Inactive');
    await addModal(page).locator('button[type="submit"]').click();

    await expect(addModal(page)).toBeVisible();
    await expect(addModal(page).locator('.invalid-feedback', { hasText: 'Category name is required.' })).toBeVisible();
    await expect(page.locator('#category-add-description')).toHaveValue('typed description');
    await expect(page.locator('#category-add-status')).toHaveValue('Inactive');
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();

    await modalReady(page, '#category-add');
    await addModal(page).locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(addModal(page)).toBeHidden();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await expect(page.locator('#category-add-description')).toHaveValue('');
    await expect(page.locator('#category-add-status')).toHaveValue('Active');
    await expect(addModal(page).locator('.is-invalid')).toHaveCount(0);
  });

  test('a duplicate name, in any case, is refused under the name field', async ({ page }) => {
    const name = uniqueName('Dup');
    await addCategory(page, { name });
    await expect(toast(page, 'Category added successfully.')).toBeVisible();

    await page.goto('/categories');
    await addCategory(page, { name: name.toLowerCase() });
    await expect(addModal(page)).toBeVisible();
    await expect(addModal(page).locator('.invalid-feedback', { hasText: 'A category with this name already exists.' })).toBeVisible();
  });

  test('Details shows the saved data, a medicine count of 0 and the empty medicines notice', async ({ page }) => {
    const name = uniqueName('Details');
    await addCategory(page, { name, description: 'Shown in details' });
    await showOnly(page, name);

    await page.locator(`button[aria-label="View ${name}"]`).click();
    await expect(detailsModal(page)).toBeVisible();
    await expect(detailsModal(page).locator('.modal-title')).toHaveText('Category Details');
    await expect(detailsModal(page).locator('[data-detail="name"]')).toHaveText(name);
    await expect(detailsModal(page).locator('[data-detail="description"]')).toHaveText('Shown in details');
    await expect(detailsModal(page).locator('[data-detail="status"]')).toHaveText('Active');
    await expect(detailsModal(page).locator('[data-detail="medicine_count"]')).toHaveText('0');
    await expect(detailsModal(page).locator('[data-detail-empty]')).toBeVisible();
    await expect(detailsModal(page).locator('[data-detail-list] li')).toHaveCount(0);
    await expect(detailsModal(page).locator('a', { hasText: 'View Medicines' })).toHaveAttribute('href', /\/medicines$/);
    await expect(detailsModal(page).locator('[data-detail="created"]')).not.toHaveText('—');
  });

  test('editing saves, and a failed edit reopens the edit modal for that record', async ({ page }) => {
    const name = uniqueName('Edit');
    const renamed = `${name} renamed`;
    await addCategory(page, { name, description: 'before' });
    await showOnly(page, name);

    await openModal(page, page.locator(`button[aria-label="Edit ${name}"]`), '#category-edit');
    await expect(page.locator('#category-edit-name')).toHaveValue(name);
    await expect(page.locator('#category-edit-description')).toHaveValue('before');

    await page.locator('#category-edit-name').fill('');
    await editModal(page).locator('button[type="submit"]').click();
    await expect(editModal(page)).toBeVisible();
    await expect(editModal(page).locator('.invalid-feedback', { hasText: 'Category name is required.' })).toBeVisible();

    await modalReady(page, '#category-edit');
    await page.locator('#category-edit-name').fill(renamed);
    await page.locator('#category-edit-status').selectOption('Inactive');
    await editModal(page).locator('button[type="submit"]').click();
    await expect(toast(page, 'Category updated successfully.')).toBeVisible();

    await showOnly(page, renamed);
    await expect(rowFor(page, renamed).locator('.badge-status')).toHaveText('Inactive');
  });

  test('deactivating and activating go through the confirmation dialog', async ({ page }) => {
    const name = uniqueName('Status');
    await addCategory(page, { name });
    await showOnly(page, name);

    await page.locator(`button[aria-label="Deactivate ${name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Deactivate Category?');
    await expect(page.locator('#confirmModalText')).toContainText('Existing medicine records will remain unchanged.');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Category deactivated successfully.')).toBeVisible();
    await expect(rowFor(page, name).locator('.badge-status')).toHaveText('Inactive');

    await page.locator(`button[aria-label="Activate ${name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Activate Category?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Category activated successfully.')).toBeVisible();
    await expect(rowFor(page, name).locator('.badge-status')).toHaveText('Active');
  });

  test('search, the status filter, reset and the empty states', async ({ page }) => {
    const name = uniqueName('Find');
    // Unique per call: with a fixed text, repeated runs (-RepeatEach) fill the first page with older matches.
    const description = `unique-description-${run}n${counter}x`;
    await addCategory(page, { name, description });

    await page.goto('/categories');
    await page.locator('#filterSearch').fill(description);
    await page.locator('#filterSearch').press('Enter');
    await expect(rowFor(page, name)).toHaveCount(1);
    await expect(page.locator('a', { hasText: 'Reset Filters' })).toBeVisible();

    await page.locator('#filterStatus').selectOption('Inactive');
    await expect(page.locator('.empty-state h2')).toHaveText('No categories match your search.');
    await page.locator('.empty-state a', { hasText: 'Reset Filters' }).click();
    await expect(page).toHaveURL(/\/categories$/);

    await page.goto(`/categories?status=Inactive&search=${encodeURIComponent('zzz-no-such-category')}`);
    await expect(page.locator('.empty-state h2')).toHaveText('No categories match your search.');
    await page.goto('/categories?status=Inactive&page=1');
  });

  test('the template downloads with the headers only', async ({ page }) => {
    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.locator('a', { hasText: 'Download Template' }).click()
    ]);
    expect(download.suggestedFilename()).toBe('categories-import-template.csv');
    const stream = await download.createReadStream();
    const chunks = [];
    for await (const chunk of stream) chunks.push(chunk);
    expect(Buffer.concat(chunks).toString('utf8')).toBe('name,description,status\r\n');
    // Chromium reports a navigation that turned into a download as a failed request; that is expected here.
    problems = problems.filter(problem => !problem.includes('/imports/categories/template'));
  });

  test('importing a file with valid and invalid rows shows the preview and then imports only the valid ones', async ({ page }) => {
    const good = uniqueName('Import');
    const second = uniqueName('Import');
    // A file saved from Excel as "CSV UTF-8": BOM, CRLF, a quoted comma, one blank row and one bad status.
    const csv = `﻿name,description,status\r\n"${good}","Pills, tablets",\r\n\r\n${second},,inactive\r\n${uniqueName('Import')},,Pending\r\n,no name,\r\n`;
    await chooseCsv(page, csv);

    await expect(importModal(page)).toBeVisible();
    await expect(importModal(page).locator('#csv-import-title')).toHaveText('Import Categories CSV');
    await expect(importModal(page).locator('[data-csv-result]')).toContainText('4 total · 2 valid · 2 invalid');
    // Row numbers match the spreadsheet: the blank row is row 3, so the next data row is row 4.
    await expect(importModal(page).locator('tbody tr').nth(1).locator('td').first()).toHaveText('4');
    await expect(importModal(page).locator('tbody tr').nth(2)).toContainText('Choose a valid status.');
    await expect(importModal(page).locator('tbody tr').nth(3)).toContainText('Category name is required.');
    await expect(importModal(page).locator('[data-csv-import-button]')).toBeEnabled();

    await importModal(page).locator('[data-csv-import-button]').click();
    await expect(toast(page, '2 categories imported; 2 invalid rows skipped.')).toBeVisible();
    await showOnly(page, good);
    await expect(rowFor(page, good)).toContainText('Pills, tablets');
    await showOnly(page, second);
    await expect(rowFor(page, second).locator('.badge-status')).toHaveText('Inactive');
  });

  test('pressing Import twice quickly imports once', async ({ page }) => {
    const name = uniqueName('Twice');
    await chooseCsv(page, `name\n${name}\n`);
    await expect(importModal(page).locator('[data-csv-import-button]')).toBeEnabled();

    await importModal(page).locator('[data-csv-import-button]').dblclick();
    await expect(toast(page, '1 category imported; 0 invalid rows skipped.')).toBeVisible();
    await showOnly(page, name);
  });

  test('a rejected file shows its message inside the modal and nothing is imported', async ({ page }) => {
    await chooseCsv(page, 'description\nno name column\n');
    await expect(importModal(page)).toBeVisible();
    await expect(importModal(page).locator('[role="alert"]')).toHaveText('Missing required column: name.');
    await expect(importModal(page).locator('button', { hasText: 'Import Categories' })).toBeDisabled();
    await expect(page.locator('.app-toast', { hasText: 'Please correct the highlighted fields.' })).toHaveCount(0);

    await chooseCsv(page, 'name\n"never closed\n', 'categories.csv', { open: false });
    await expect(importModal(page).locator('[role="alert"]')).toHaveText('A quoted CSV value is not closed.');

    await chooseCsv(page, Buffer.from([0x6e, 0x61, 0x6d, 0x65, 0x0a, 0x43, 0x61, 0x66, 0xe9, 0x0a]), 'categories.csv', { open: false });
    await expect(importModal(page).locator('[role="alert"]')).toHaveText('The CSV file must be saved as CSV UTF-8.');
  });

  test('a file that is not a .csv, or is over 2 MB, is stopped in the modal', async ({ page }) => {
    await chooseCsv(page, 'name\nA\n', 'categories.txt');
    await expect(importModal(page).locator('[role="alert"]')).toHaveText('Choose a .csv file.');

    await chooseCsv(page, `name\n${'A'.repeat(2 * 1024 * 1024 + 1)}\n`, 'categories.csv', { open: false });
    await expect(importModal(page).locator('[role="alert"]')).toHaveText('CSV file must be 2 MB or smaller.');
  });
});

test.describe('Categories (Pharmacist and Cashier)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  test('the pharmacist can look but not change, import or download the template', async ({ page }) => {
    await signIn(page, 'pharmacist');

    await expect(page.locator('h1')).toHaveText('Medicine Categories');
    await expect(page.locator('.page-header-actions')).toHaveCount(0);
    await expect(page.locator('[data-modal-open="category-add"]')).toHaveCount(0);
    await expect(page.locator('[data-csv-open]')).toHaveCount(0);
    await expect(page.locator('#appSidebar .nav-link-item.active .nav-link-label')).toHaveText('Categories');

    const rows = page.locator('tbody tr');
    if (await rows.count()) {
      await rows.first().locator('[data-category-details]').click();
      await expect(detailsModal(page)).toBeVisible();
      await expect(rows.first().locator('[data-modal-open], [data-confirm-trigger]')).toHaveCount(0);
    }

    const template = await page.request.get('/imports/categories/template');
    expect(template.status()).toBe(403);
  });

  test('the cashier has no Categories page and no sidebar item', async ({ page }) => {
    const response = await signIn(page, 'cashier');

    expect(response.status()).toBe(403);
    await page.goto('/dashboard');
    await expect(page.locator('#appSidebar .nav-link-label', { hasText: 'Categories' })).toHaveCount(0);
  });
});

test.describe('Categories at phone width', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.use({ viewport: { width: 390, height: 844 } });

  test('the page does not scroll sideways, the table scrolls inside its card and the modals fit', async ({ page }) => {
    await signIn(page);
    await addCategory(page, { name: uniqueName('Phone'), description: 'phone width' });
    await page.goto('/categories');

    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    const wide = await page.locator('.categories-table .table-responsive').evaluate(element => element.scrollWidth > element.clientWidth);
    expect(wide).toBe(true);
    for (const button of await page.locator('.page-header-actions .btn').all()) {
      const box = await button.boundingBox();
      expect(box.x).toBeGreaterThanOrEqual(0);
      expect(box.x + box.width).toBeLessThanOrEqual(390);
    }

    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    let box = await addModal(page).locator('.modal-content').boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(390);
    await page.locator('#category-add .btn-close').click();

    await chooseCsv(page, 'name,description,status\nPhone width import,,\nBad,,Pending\n');
    await expect(importModal(page).locator('[data-csv-result]')).toContainText('2 total');
    await modalReady(page, '#csv-import');   // the server reopened it: measure it once it has finished fading in
    box = await importModal(page).locator('.modal-content').boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(390);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  });
});
