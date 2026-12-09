const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// These specs CREATE and CHANGE suppliers, and a supplier can never be deleted, so they only run through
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
const uniqueName = (label = 'Sup') => `E2E ${label} ${run}-${++counter}x`;

async function signIn(page, role = 'admin', path = '/suppliers') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  return page.goto(path);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const addModal = page => page.locator('#supplier-add');
const editModal = page => page.locator('#supplier-edit');
const detailsModal = page => page.locator('#supplier-details');
const importModal = page => page.locator('#csv-import');
const rowFor = (page, name) => page.locator('tbody tr', { hasText: name });

async function showOnly(page, name) {
  await page.goto(`/suppliers?search=${encodeURIComponent(name)}`);
  await expect(rowFor(page, name)).toHaveCount(1);
}

async function addSupplier(page, { name, contact = '', phone = '', email = '', address = '', notes = '', status = 'Active' }) {
  await openModal(page, page.locator('.page-header-actions [data-modal-open="supplier-add"]'), '#supplier-add');
  await page.locator('#supplier-add-name').fill(name);
  await page.locator('#supplier-add-contact_person').fill(contact);
  await page.locator('#supplier-add-phone').fill(phone);
  await page.locator('#supplier-add-email').fill(email);
  await page.locator('#supplier-add-address').fill(address);
  await page.locator('#supplier-add-notes').fill(notes);
  await page.locator('#supplier-add-status').selectOption(status);
  await addModal(page).locator('button[type="submit"]').click();
}

// Opens the import modal, then picks the file. After a first file the server reopens the modal by itself,
// so a second pick passes { open: false } and only waits for it to be visible.
async function chooseCsv(page, content, name = 'suppliers.csv', { open = true } = {}) {
  if (open) await page.locator('[data-csv-open]').click();
  await expect(importModal(page)).toBeVisible();
  await page.locator('#csvImportFile').setInputFiles({ name, mimeType: 'text/csv', buffer: Buffer.from(content, 'utf8') });
}

test.describe('Suppliers (Administrator)', () => {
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
    await expect(page).toHaveTitle(/^Suppliers \| .+/);
    await expect(page.locator('.breadcrumbs')).toContainText('Procurement');
    await expect(page.locator('h1')).toHaveText('Suppliers');
    await expect(page.locator('.page-header p')).toHaveText('Manage pharmacy suppliers and procurement contacts.');
    await expect(page.locator('.summary-grid .stat-card .stat-label')).toHaveText(['Total Suppliers', 'Active Suppliers', 'Inactive Suppliers']);
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Import CSV', 'Download Template', 'Add Supplier']);
    await expect(page.locator('#appSidebar .nav-link-item.active .nav-link-label')).toHaveText('Suppliers');
    await expect(page.locator('#filterStatus option')).toHaveText(['All Statuses', 'Active', 'Inactive']);
  });

  test('adding shows the toast and the row, and the form fields are spaced like the frozen screen', async ({ page }) => {
    await openModal(page, page.locator('.page-header-actions [data-modal-open="supplier-add"]'), '#supplier-add');
    await expect(page.locator('#supplier-add-status')).toHaveValue('Active');

    // Two columns on a desktop width: name beside contact person, phone beside email; one gap of 1rem (16px) below each field.
    const name = await page.locator('#supplier-add-name').boundingBox();
    const contact = await page.locator('#supplier-add-contact_person').boundingBox();
    const phone = await page.locator('#supplier-add-phone').boundingBox();
    expect(Math.abs(name.y - contact.y)).toBeLessThan(2);
    expect(contact.x - (name.x + name.width)).toBeCloseTo(16, 0);
    const gap = phone.y - (name.y + name.height);
    expect(gap).toBeGreaterThan(40);
    expect(gap).toBeLessThan(70);
    // The last field adds no margin of its own: the modal body ends 19.2px (its padding) below the Status select, as in the frozen form.
    const status = await page.locator('#supplier-add-status').boundingBox();
    const footer = await page.locator('#supplier-add .modal-footer').boundingBox();
    expect(footer.y - (status.y + status.height)).toBeCloseTo(19.2, 0);
    await page.locator('#supplier-add .btn-close').click();
    await expect(addModal(page)).toBeHidden();

    const supplierName = uniqueName();
    await addSupplier(page, { name: supplierName, contact: 'Jane Doe', phone: '+256 700 123456', email: 'jane@acme.test', address: 'Plot 1, Test Road', notes: 'Added by the browser test' });
    await expect(toast(page, 'Supplier added successfully.')).toBeVisible();

    await showOnly(page, supplierName);
    const row = rowFor(page, supplierName);
    await expect(row).toContainText('Plot 1, Test Road');
    await expect(row).toContainText('Jane Doe');
    await expect(row).toContainText('+256 700 123456');
    await expect(row.locator('.supplier-email')).toHaveText('jane@acme.test');
    await expect(row.locator('.badge-status')).toHaveText('Active');
  });

  test('adding as Inactive saves the chosen status', async ({ page }) => {
    const name = uniqueName('Inactive');
    await addSupplier(page, { name, status: 'Inactive' });
    await expect(toast(page, 'Supplier added successfully.')).toBeVisible();

    await showOnly(page, name);
    await expect(rowFor(page, name).locator('.badge-status')).toHaveText('Inactive');
  });

  test('a failed save reopens the same modal with the error and the typed values; a fresh Add is clean', async ({ page }) => {
    await openModal(page, page.locator('.page-header-actions [data-modal-open="supplier-add"]'), '#supplier-add');
    await page.locator('#supplier-add-contact_person').fill('typed contact');
    await page.locator('#supplier-add-phone').fill('12345');
    await page.locator('#supplier-add-status').selectOption('Inactive');
    await addModal(page).locator('button[type="submit"]').click();

    await expect(addModal(page)).toBeVisible();
    await expect(addModal(page).locator('.invalid-feedback', { hasText: 'Supplier name is required.' })).toBeVisible();
    await expect(addModal(page).locator('.invalid-feedback', { hasText: 'Enter a valid business phone number.' })).toBeVisible();
    await expect(page.locator('#supplier-add-contact_person')).toHaveValue('typed contact');
    await expect(page.locator('#supplier-add-status')).toHaveValue('Inactive');
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();

    await modalReady(page, '#supplier-add');
    await addModal(page).locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(addModal(page)).toBeHidden();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="supplier-add"]'), '#supplier-add');
    await expect(page.locator('#supplier-add-contact_person')).toHaveValue('');
    await expect(page.locator('#supplier-add-status')).toHaveValue('Active');
    await expect(addModal(page).locator('.is-invalid')).toHaveCount(0);
  });

  test('a duplicate name, in any case, is refused under the name field', async ({ page }) => {
    const name = uniqueName('Dup');
    await addSupplier(page, { name });
    await expect(toast(page, 'Supplier added successfully.')).toBeVisible();

    await page.goto('/suppliers');
    await addSupplier(page, { name: name.toLowerCase() });
    await expect(addModal(page)).toBeVisible();
    await expect(addModal(page).locator('.invalid-feedback', { hasText: 'A supplier with this name already exists.' })).toBeVisible();
  });

  test('Details shows the saved data, working phone and email links, and an empty purchase history', async ({ page }) => {
    const name = uniqueName('Details');
    // A number that starts with +, with a non-breaking space and a hyphen; an email with a plus tag and a query-like tail.
    await addSupplier(page, { name, contact: 'Jane', phone: '+256 700-123 456', email: 'Ops+tag@Acme.test?x=1', address: 'Plot 1', notes: 'Shown in details' });
    await expect(toast(page, 'Supplier added successfully.')).toBeVisible();
    await showOnly(page, name);

    await page.locator(`button[aria-label="View ${name}"]`).click();
    await expect(detailsModal(page)).toBeVisible();
    await expect(detailsModal(page).locator('.modal-title')).toHaveText('Supplier Details');
    await expect(detailsModal(page).locator('[data-detail="name"]')).toHaveText(name);
    await expect(detailsModal(page).locator('[data-detail="contact_person"]')).toHaveText('Jane');
    await expect(detailsModal(page).locator('[data-detail="address"]')).toHaveText('Plot 1');
    await expect(detailsModal(page).locator('[data-detail="notes"]')).toHaveText('Shown in details');
    await expect(detailsModal(page).locator('[data-detail="status"]')).toContainText('Active');
    await expect(detailsModal(page).locator('[data-detail="created"]')).not.toHaveText('—');

    // tel: is the phone with spaces (including the non-breaking one) and hyphens removed, + kept, nothing encoded.
    await expect(detailsModal(page).locator('[data-detail="phone"] a')).toHaveAttribute('href', 'tel:+256700123456');
    // mailto: is the address percent-encoded with the @ kept.
    await expect(detailsModal(page).locator('[data-detail="email"] a')).toHaveAttribute('href', 'mailto:Ops%2Btag@Acme.test%3Fx%3D1');
    await expect(detailsModal(page).locator('[data-detail="email"] a')).toHaveText('Ops+tag@Acme.test?x=1');

    // L9: the real history. A brand-new supplier has no purchases: dashes and the empty sentence, no table.
    await expect(detailsModal(page).locator('.supplier-history h3')).toHaveText('Purchase History');
    await expect(detailsModal(page).locator('[data-history-total]')).toHaveText('—');
    await expect(detailsModal(page).locator('[data-history-last]')).toHaveText('—');
    await expect(detailsModal(page).locator('[data-history-empty]')).toContainText('No purchases recorded for this supplier in');
    await expect(detailsModal(page).locator('[data-history-table]')).toBeHidden();
  });

  test('Details shows dashes for empty values and no links', async ({ page }) => {
    const name = uniqueName('Bare');
    await addSupplier(page, { name });
    await showOnly(page, name);

    await page.locator(`button[aria-label="View ${name}"]`).click();
    await expect(detailsModal(page).locator('[data-detail="phone"]')).toHaveText('—');
    await expect(detailsModal(page).locator('[data-detail="email"] a')).toHaveCount(0);
    await expect(detailsModal(page).locator('[data-detail="contact_person"]')).toHaveText('—');
    await expect(rowFor(page, name).locator('.supplier-address')).toHaveText('—');
  });

  test('Details never turns supplier text into markup', async ({ page }) => {
    const name = `${uniqueName('Xss')} <img src=x onerror=window.__xss=1>`;
    await addSupplier(page, { name, address: '<b>bold</b>', notes: '"><script>window.__xss=1</script>' });
    await expect(toast(page, 'Supplier added successfully.')).toBeVisible();
    await page.goto(`/suppliers?search=${encodeURIComponent('E2E Xss ' + run)}`);

    await page.locator('button[aria-label^="View E2E Xss"]').first().click();
    await expect(detailsModal(page).locator('[data-detail="address"]')).toHaveText('<b>bold</b>');
    await expect(detailsModal(page).locator('[data-detail="notes"]')).toHaveText('"><script>window.__xss=1</script>');
    await expect(detailsModal(page).locator('img, b, script')).toHaveCount(0);
    expect(await page.evaluate(() => window.__xss)).toBeUndefined();
  });

  test('Edit Supplier opens the edit modal for that supplier from Details, and from the row', async ({ page }) => {
    const name = uniqueName('Edit');
    const renamed = `${name} renamed`;
    await addSupplier(page, { name, contact: 'Before', notes: 'old note' });
    await showOnly(page, name);

    // From Details.
    await openModal(page, page.locator(`button[aria-label="View ${name}"]`), '#supplier-details');
    await detailsModal(page).locator('[data-supplier-detail-edit]').click();
    await modalReady(page, '#supplier-edit');
    await expect(page.locator('#supplier-edit-name')).toHaveValue(name);
    await expect(page.locator('#supplier-edit-contact_person')).toHaveValue('Before');
    await expect(page.locator('#supplier-edit-notes')).toHaveValue('old note');
    await editModal(page).locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(editModal(page)).toBeHidden();

    // From the row; a failed edit reopens the edit modal for that record.
    await openModal(page, page.locator(`button[aria-label="Edit ${name}"]`), '#supplier-edit');
    await page.locator('#supplier-edit-name').fill('');
    await editModal(page).locator('button[type="submit"]').click();
    await expect(editModal(page)).toBeVisible();
    await expect(editModal(page).locator('.invalid-feedback', { hasText: 'Supplier name is required.' })).toBeVisible();

    await modalReady(page, '#supplier-edit');
    await page.locator('#supplier-edit-name').fill(renamed);
    await page.locator('#supplier-edit-status').selectOption('Inactive');
    await editModal(page).locator('button[type="submit"]').click();
    await expect(toast(page, 'Supplier updated successfully.')).toBeVisible();

    await showOnly(page, renamed);
    await expect(rowFor(page, renamed).locator('.badge-status')).toHaveText('Inactive');
  });

  test('deactivating and activating go through the confirmation dialog with the prototype texts', async ({ page }) => {
    const name = uniqueName('Status');
    await addSupplier(page, { name });
    await showOnly(page, name);

    await page.locator(`button[aria-label="Deactivate ${name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Deactivate Supplier?');
    await expect(page.locator('#confirmModalText')).toContainText('Existing purchase and stock history will remain unchanged.');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Supplier deactivated successfully.')).toBeVisible();
    await expect(rowFor(page, name).locator('.badge-status')).toHaveText('Inactive');

    await page.locator(`button[aria-label="Activate ${name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Activate Supplier?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Supplier activated successfully.')).toBeVisible();
    await expect(rowFor(page, name).locator('.badge-status')).toHaveText('Active');
  });

  test('search finds a supplier by contact person, phone or email; the status filter, reset and the empty states work', async ({ page }) => {
    const name = uniqueName('Find');
    // Contact, phone and email are unique per call too, so a repeated run (-RepeatEach) finds only this supplier.
    const n = counter;
    const phone = `0700 ${String(900000 + n)}`;
    await addSupplier(page, { name, contact: `Contact${run}n${n}x`, phone, email: `find${run.toLowerCase()}n${n}x@acme.test` });
    await expect(toast(page, 'Supplier added successfully.')).toBeVisible();

    for (const term of [`contact${run}n${n}x`, phone, `FIND${run}N${n}X@ACME`]) {
      await page.goto('/suppliers');
      await page.locator('#filterSearch').fill(term);
      await page.locator('#filterSearch').press('Enter');
      await expect(rowFor(page, name)).toHaveCount(1);
    }
    await expect(page.locator('a', { hasText: 'Reset Filters' })).toBeVisible();

    await page.locator('#filterStatus').selectOption('Inactive');
    await expect(page.locator('.empty-state h2')).toHaveText('No suppliers match your search.');
    await expect(page.locator('.empty-state p')).toHaveText('Try another supplier name, contact, phone or email.');
    await page.locator('.empty-state a', { hasText: 'Reset Filters' }).click();
    await expect(page).toHaveURL(/\/suppliers$/);

    await page.goto('/suppliers?status=Inactive&search=');
    await page.goto('/suppliers?search[]=x');
    await expect(page.locator('h1')).toHaveText('Suppliers');
  });

  test('the template downloads with the headers only', async ({ page }) => {
    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.locator('a', { hasText: 'Download Template' }).click()
    ]);
    expect(download.suggestedFilename()).toBe('suppliers-import-template.csv');
    const stream = await download.createReadStream();
    const chunks = [];
    for await (const chunk of stream) chunks.push(chunk);
    expect(Buffer.concat(chunks).toString('utf8')).toBe('name,contact_person,phone,email,address,notes,status\r\n');
    // Chromium reports a navigation that turned into a download as a failed request; that is expected here.
    problems = problems.filter(problem => !problem.includes('/imports/suppliers/template'));
  });

  test('importing a file with valid and invalid rows shows the preview and then imports only the valid ones', async ({ page }) => {
    const good = uniqueName('Import');
    const second = uniqueName('Import');
    // A file saved from Excel as "CSV UTF-8": BOM, CRLF, a quoted comma, one blank row, one bad phone and one bad status.
    const csv = `﻿name,contact_person,phone,email,address,notes,status\r\n"${good}",Jane,+256 700 111222,jane@acme.test,"Plot 1, Road",,\r\n\r\n${second},,,,,,inactive\r\n${uniqueName('Import')},,12345,,,,\r\n${uniqueName('Import')},,,,,,Pending\r\n`;
    await chooseCsv(page, csv);

    await expect(importModal(page).locator('#csv-import-title')).toHaveText('Import Suppliers CSV');
    await expect(importModal(page)).toContainText('Status: Active or Inactive. Blank status becomes Active.');
    await expect(importModal(page).locator('[data-csv-result]')).toContainText('4 total · 2 valid · 2 invalid');
    await expect(importModal(page).locator('thead th')).toHaveText(['Row', 'name', 'contact_person', 'phone', 'Status', 'Reason']);
    // Row numbers match the spreadsheet: the blank row is row 3, so the next data row is row 4.
    await expect(importModal(page).locator('tbody tr').nth(1).locator('td').first()).toHaveText('4');
    await expect(importModal(page).locator('tbody tr').nth(2)).toContainText('Enter a valid business phone number.');
    await expect(importModal(page).locator('tbody tr').nth(3)).toContainText('Choose a valid status.');

    await importModal(page).locator('[data-csv-import-button]').click();
    await expect(toast(page, '2 suppliers imported; 2 invalid rows skipped.')).toBeVisible();
    await showOnly(page, good);
    await expect(rowFor(page, good)).toContainText('Plot 1, Road');
    await showOnly(page, second);
    await expect(rowFor(page, second).locator('.badge-status')).toHaveText('Inactive');
  });

  test('a rejected file shows its message inside the modal and nothing is imported', async ({ page }) => {
    await chooseCsv(page, 'phone\n0700123456\n');
    await expect(importModal(page).locator('[role="alert"]')).toHaveText('Missing required column: name.');
    await expect(importModal(page).locator('button', { hasText: 'Import Suppliers' })).toBeDisabled();

    await chooseCsv(page, 'name,category_name\nX,Y\n', 'suppliers.csv', { open: false });
    await expect(importModal(page).locator('[role="alert"]')).toContainText('Unsupported column');
  });
});

test.describe('Suppliers (other roles and entry points)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  test('the pharmacist can look but not change, import or download the template', async ({ page }) => {
    await signIn(page, 'pharmacist');

    await expect(page.locator('h1')).toHaveText('Suppliers');
    await expect(page.locator('.page-header-actions')).toHaveCount(0);
    await expect(page.locator('[data-modal-open]')).toHaveCount(0);
    await expect(page.locator('[data-csv-open]')).toHaveCount(0);
    await expect(page.locator('#appSidebar .nav-link-item.active .nav-link-label')).toHaveText('Suppliers');

    const rows = page.locator('tbody tr');
    expect(await rows.count()).toBeGreaterThan(0);
    await rows.first().locator('[data-supplier-details]').click();
    await expect(detailsModal(page)).toBeVisible();
    await expect(detailsModal(page).locator('[data-supplier-detail-edit]')).toHaveCount(0);
    await expect(rows.first().locator('[data-modal-open], [data-confirm-trigger]')).toHaveCount(0);

    const template = await page.request.get('/imports/suppliers/template');
    expect(template.status()).toBe(403);
  });

  test('the cashier has no Suppliers page and no sidebar item', async ({ page }) => {
    const response = await signIn(page, 'cashier');

    expect(response.status()).toBe(403);
    await page.goto('/dashboard');
    await expect(page.locator('#appSidebar .nav-link-label', { hasText: 'Suppliers' })).toHaveCount(0);
  });

  test('the administrator dashboard shortcut Add Supplier opens the list', async ({ page }) => {
    await signIn(page, 'admin', '/dashboard');

    await page.locator('.quick-action', { hasText: 'Add Supplier' }).click();
    await expect(page).toHaveURL(/\/suppliers$/);
  });
});

test.describe('Suppliers at phone width', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.use({ viewport: { width: 390, height: 844 } });

  test('the page does not scroll sideways, the table scrolls inside its card and the modals fit', async ({ page }) => {
    await signIn(page);
    await addSupplier(page, { name: uniqueName('Phone'), contact: 'Phone Width', phone: '+256 700 000000', email: 'phone@acme.test', address: 'A fairly long address line to test truncation on a narrow screen' });
    await page.goto('/suppliers');

    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    const wide = await page.locator('.suppliers-table .table-responsive').evaluate(element => element.scrollWidth > element.clientWidth);
    expect(wide).toBe(true);
    for (const button of await page.locator('.page-header-actions .btn').all()) {
      const box = await button.boundingBox();
      expect(box.x).toBeGreaterThanOrEqual(0);
      expect(box.x + box.width).toBeLessThanOrEqual(390);
    }

    // The three summary cards stack in one column.
    const cards = await page.locator('.summary-grid .stat-card').evaluateAll(nodes => nodes.map(node => node.getBoundingClientRect().x));
    expect(new Set(cards.map(Math.round)).size).toBe(1);

    // The Add modal is one column and stays inside the screen.
    await openModal(page, page.locator('.page-header-actions [data-modal-open="supplier-add"]'), '#supplier-add');
    const name = await page.locator('#supplier-add-name').boundingBox();
    const contact = await page.locator('#supplier-add-contact_person').boundingBox();
    expect(contact.y).toBeGreaterThan(name.y + name.height);
    expect(name.x + name.width).toBeLessThanOrEqual(390);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  });
});
