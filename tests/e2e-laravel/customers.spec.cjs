const { test, expect } = require('playwright/test');
const { modalReady } = require('./helpers.cjs');

// These specs CREATE and CHANGE customers, and a customer can never be deleted, so they only run through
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
const uniqueName = (label = 'Cus') => `E2E ${label} ${run}-${++counter}`;

async function signIn(page, role = 'admin', path = '/customers') {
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
const submit = page => page.locator('.customer-form-actions button[type="submit"]');

async function showOnly(page, name) {
  await page.goto(`/customers?search=${encodeURIComponent(name)}`);
  await expect(rowFor(page, name)).toHaveCount(1);
}

async function fillCustomer(page, { name, phone = '', email = '', address = '', notes = null }) {
  await page.locator('#name').fill(name);
  await page.locator('#phone').fill(phone);
  await page.locator('#email').fill(email);
  await page.locator('#address').fill(address);
  if (notes !== null) await page.locator('#notes').fill(notes);
}

async function addCustomer(page, values) {
  await page.goto('/customers/create');
  await fillCustomer(page, values);
  await submit(page).click();
}

// Opens the import modal, then picks the file. After a first file the server reopens the modal by itself,
// so a second pick passes { open: false } and only waits for it to be visible.
async function chooseCsv(page, content, name = 'customers.csv', { open = true } = {}) {
  if (open) await page.locator('[data-csv-open]').click();
  await expect(importModal(page)).toBeVisible();
  await page.locator('#csvImportFile').setInputFiles({ name, mimeType: 'text/csv', buffer: Buffer.from(content, 'utf8') });
}

const csvRow = (cells) => cells.map(cell => `"${String(cell).replace(/"/g, '""')}"`).join(',') + '\n';
const CSV_HEADER = 'name,phone,email,address,notes\n';

test.describe('Customers (Administrator)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
    await signIn(page);
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('the list shows the frozen layout', async ({ page }) => {
    await expect(page).toHaveTitle(/^Customers \| .+/);
    await expect(page.locator('.breadcrumbs')).toHaveText('Customers');
    await expect(page.locator('h1')).toHaveText('Customers');
    await expect(page.locator('.page-header p')).toHaveText('Maintain optional customer records for sales and prescription workflows.');
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Import CSV', 'Download Template', 'Add Customer']);
    await expect(page.locator('#appSidebar .nav-link-item.active .nav-link-label')).toHaveText('Customers');
    await expect(page.locator('#filterStatus option')).toHaveText(['All Statuses', 'Active', 'Inactive']);
    await expect(page.locator('.stat-card')).toHaveCount(0);
  });

  test('adding shows the toast, opens the details and the row appears in the list', async ({ page }) => {
    const name = uniqueName();
    await addCustomer(page, { name, phone: '+256 700 123456', email: 'jane@mail.test', address: 'Plot 1, Test Road', notes: 'Added by the browser test' });

    await expect(toast(page, 'Customer added successfully.')).toBeVisible();
    await expect(page).toHaveURL(/\/customers\/\d+$/);
    await expect(page.locator('h1')).toHaveText(name);
    await expect(page.locator('.page-header .badge-status')).toContainText('Active');
    await expect(page.locator('.customer-detail-list').first()).toContainText('Added by the browser test');

    await showOnly(page, name);
    const row = rowFor(page, name);
    await expect(row).toContainText('Plot 1, Test Road');
    await expect(row.locator('a[href^="tel:"]')).toHaveAttribute('href', 'tel:+256700123456');
    await expect(row.locator('a[href^="mailto:"]')).toHaveText('jane@mail.test');
    await expect(row.locator('.badge-status')).toHaveText('Active');
    // A new customer has no sales: the frozen zero figures since L12 (pos.spec / sales.spec cover a customer with sales).
    await expect(row.locator('td').nth(3)).toHaveText('0UGX 0');
    await expect(row.locator('td').nth(4)).toHaveText('No completed sales');
  });

  test('a double click on Add Customer saves exactly one customer', async ({ page }) => {
    const name = uniqueName('Double');
    await page.goto('/customers/create');
    await fillCustomer(page, { name });
    await submit(page).dblclick();
    await expect(toast(page, 'Customer added successfully.')).toBeVisible();

    await page.goto(`/customers?search=${encodeURIComponent(name)}`);
    await expect(rowFor(page, name)).toHaveCount(1);
  });

  test('two customers with the same name, phone and email can both be saved', async ({ page }) => {
    const name = uniqueName('Twin');
    await addCustomer(page, { name, phone: '0700123456', email: 'twin@mail.test' });
    await expect(toast(page, 'Customer added successfully.')).toBeVisible();
    await addCustomer(page, { name, phone: '0700123456', email: 'twin@mail.test' });
    await expect(toast(page, 'Customer added successfully.')).toBeVisible();

    await page.goto(`/customers?search=${encodeURIComponent(name)}`);
    await expect(rowFor(page, name)).toHaveCount(2);
  });

  test('a failed save stays on the form with the errors, the typed values and the shared toast', async ({ page }) => {
    await page.goto('/customers/create');
    await page.locator('#phone').fill('12345');
    await page.locator('#address').fill('typed address');
    await submit(page).click();

    await expect(page).toHaveURL(/\/customers\/create$/);
    await expect(page.locator('.invalid-feedback', { hasText: 'Customer name is required.' })).toBeVisible();
    await expect(page.locator('.invalid-feedback', { hasText: 'Enter a valid phone number with at least 7 digits.' })).toBeVisible();
    await expect(page.locator('#phone')).toHaveValue('12345');
    await expect(page.locator('#address')).toHaveValue('typed address');
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
  });

  test('the add form is laid out like the frozen one: two columns, the help text, the limits and the field spacing', async ({ page }) => {
    await page.goto('/customers/create');
    await expect(page.locator('h1')).toHaveText('Add Customer');
    await expect(page.locator('.breadcrumbs')).toContainText('Add Customer');
    await expect(page.locator('.page-header p')).toHaveText('Create an optional customer record for sales and prescription workflows.');
    await expect(page.locator('.page-header .btn')).toHaveText('Back to Customers');
    await expect(page.locator('#name')).toHaveAttribute('maxlength', '150');
    await expect(page.locator('#phone')).toHaveAttribute('maxlength', '30');
    await expect(page.locator('#address')).toHaveAttribute('rows', '3');
    await expect(page.locator('#notes')).toHaveAttribute('rows', '4');
    await expect(page.locator('.form-text')).toHaveText('Optional contact number, up to 30 characters.');

    // Name beside Phone; the column gap is the grid's 1.15rem (18.4px). Notes sits one grid gap below Address: the shared
    // field margin (Bootstrap's !important .mb-3) must not add to it.
    const name = await page.locator('#name').boundingBox();
    const phone = await page.locator('#phone').boundingBox();
    expect(Math.abs(name.y - phone.y)).toBeLessThan(2);
    expect(phone.x - (name.x + name.width)).toBeCloseTo(18.4, 0);
    const addressField = await page.locator('#address').locator('xpath=..').boundingBox();
    const notesField = await page.locator('.customer-form-wide').boundingBox();
    expect(notesField.y - (addressField.y + addressField.height)).toBeCloseTo(18.4, 0);
    const margins = await page.locator('.customer-form-grid .mb-3').evaluateAll(nodes => nodes.map(node => getComputedStyle(node).marginBottom));
    expect(margins.every(margin => margin === '0px')).toBe(true);
    const notes = await page.locator('#notes').boundingBox();
    const grid = await page.locator('.customer-form-grid').boundingBox();
    expect(notes.width).toBeGreaterThan(name.width * 1.8);
    expect(grid.y + grid.height - (notes.y + notes.height)).toBeLessThan(2);
  });

  test('Details shows the saved data, working links, the zero sales figures and the prescription section', async ({ page }) => {
    const name = uniqueName('Details');
    await addCustomer(page, { name, phone: '+256 700-123 456', email: 'Ops+tag@Acme.test?x=1', address: 'Plot 1', notes: 'Shown in details' });
    await expect(page).toHaveURL(/\/customers\/\d+$/);

    await expect(page.locator('.page-header p')).toHaveText('Customer record and permitted sales context.');
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Back to Customers', 'Edit Customer']);
    await expect(page.locator('.customer-stat')).toHaveCount(3);
    await expect(page.locator('.customer-stat strong')).toHaveText(['0', 'UGX 0', '—']);   // since L12: no sales yet
    await expect(page.locator('.customer-detail-list a[href^="tel:"]')).toHaveAttribute('href', 'tel:+256700123456');
    await expect(page.locator('.customer-detail-list a[href^="mailto:"]')).toHaveAttribute('href', 'mailto:Ops%2Btag@Acme.test%3Fx%3D1');
    await expect(page.locator('.customer-detail-list').first()).toContainText('Shown in details');
    await expect(page.locator('.customer-detail-list').nth(1)).toContainText('Customer ID');
    await expect(page.locator('.customer-history-card')).toContainText('No sales have been recorded for this customer yet.');
    await expect(page.locator('.customer-detail-card', { hasText: 'Prescription History' })).toContainText('No prescription records are linked to this customer.');
  });

  test('Edit saves the changes, keeps the status, and goes back to the details with the toast', async ({ page }) => {
    const name = uniqueName('Edit');
    await addCustomer(page, { name, phone: '0700123456' });
    await expect(page).toHaveURL(/\/customers\/\d+$/);

    await page.locator('.page-header-actions .btn', { hasText: 'Edit Customer' }).click();
    await expect(page.locator('h1')).toHaveText('Edit Customer');
    await expect(page.locator('.breadcrumbs')).toContainText('Edit Customer');
    await expect(page.locator('#name')).toHaveValue(name);
    await expect(page.locator('.page-header .btn')).toHaveText('Back to Customer');
    await page.locator('#name').fill(`${name} Renamed`);
    await page.locator('#phone').fill('');
    await submit(page).click();

    await expect(toast(page, 'Customer updated successfully.')).toBeVisible();
    await expect(page.locator('h1')).toHaveText(`${name} Renamed`);
    await expect(page.locator('.customer-detail-list').first()).toContainText('—');
  });

  test('Cancel goes back without saving', async ({ page }) => {
    const name = uniqueName('Cancel');
    await addCustomer(page, { name });
    await page.locator('.page-header-actions .btn', { hasText: 'Edit Customer' }).click();
    await page.locator('#name').fill('Never saved');
    await page.locator('.customer-form-actions .btn-secondary').click();

    await expect(page).toHaveURL(/\/customers\/\d+$/);
    await expect(page.locator('h1')).toHaveText(name);
  });

  test('deactivate and activate ask first, show the toast and flip the badge', async ({ page }) => {
    const name = uniqueName('Status');
    await addCustomer(page, { name });
    await showOnly(page, name);

    await page.locator(`button[aria-label="Deactivate ${name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Deactivate Customer?');
    await expect(page.locator('#confirmModalText')).toHaveText('This customer will not be available for selection in new POS sales. Their existing sales, receipts, and prescriptions remain unchanged.');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Customer deactivated successfully.')).toBeVisible();
    await expect(rowFor(page, name).locator('.badge-status')).toHaveText('Inactive');

    await page.locator(`button[aria-label="Activate ${name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Activate Customer?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Customer activated successfully.')).toBeVisible();
    await expect(rowFor(page, name).locator('.badge-status')).toHaveText('Active');
  });

  test('search, the status filter, Reset Filters, the empty states and pagination that keeps the filters', async ({ page }) => {
    const prefix = `E2E Page ${run}`;
    let csv = CSV_HEADER;
    for (let number = 1; number <= 7; number++) csv += csvRow([`${prefix} ${number}`, '', '', '', '']);
    await page.goto('/customers');
    await chooseCsv(page, csv);
    await page.locator('[data-csv-import-button]').click();
    await expect(toast(page, '7 customers imported; 0 invalid rows skipped.')).toBeVisible();

    await page.goto(`/customers?search=${encodeURIComponent(prefix)}`);
    await expect(page.locator('tbody tr')).toHaveCount(5);
    await expect(page.locator('.table-footer > span')).toHaveText('Showing 1–5 of 7 customers');
    await expect(page.getByRole('link', { name: 'Reset Filters' })).toBeVisible();

    await page.locator('.app-pagination a', { hasText: 'Next' }).click();
    await expect(page).toHaveURL(new RegExp(`search=.*page=2|page=2.*search=`));
    await expect(page.locator('tbody tr')).toHaveCount(2);
    await expect(page.locator('#filterSearch')).toHaveValue(prefix);

    // The status select submits when changed and keeps the search.
    await page.locator('#filterStatus').selectOption('Inactive');
    await expect(page.locator('h2', { hasText: 'No customers match your search.' })).toBeVisible();
    await expect(page.locator('.empty-state')).toContainText('Try another search or reset the current filters.');

    await page.goto(`/customers?search=${encodeURIComponent('zzzz-nothing-' + run)}`);
    await expect(page.locator('h2', { hasText: 'No customers match your search.' })).toBeVisible();
    await page.getByRole('link', { name: 'Reset Filters' }).last().click();
    await expect(page).toHaveURL(/\/customers$/);
    await expect(page.getByRole('link', { name: 'Reset Filters' })).toHaveCount(0);
  });

  test('the template downloads as customers-import-template.csv with the headers only', async ({ page }) => {
    const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Download Template' }).click()]);
    expect(download.suggestedFilename()).toBe('customers-import-template.csv');
    const stream = await download.createReadStream();
    let content = '';
    for await (const chunk of stream) content += chunk.toString();
    expect(content).toBe('name,phone,email,address,notes\r\n');
    // Chromium reports a navigation that turned into a download as a failed request; that is expected here.
    problems = problems.filter(problem => !problem.includes('/imports/customers/template'));
  });

  test('an import previews valid and invalid rows, then imports the valid ones and keeps the notes', async ({ page }) => {
    const good = uniqueName('CsvGood');
    const bad = uniqueName('CsvBad');
    await chooseCsv(page, CSV_HEADER + csvRow([good, '0700123456', 'csv@mail.test', 'Plot 9', 'Imported note']) + csvRow([bad, 'abc', '', '', '']));

    await expect(importModal(page)).toBeVisible();
    await expect(importModal(page)).toContainText('2 total · 1 valid · 1 invalid');
    await expect(importModal(page)).toContainText('Enter a valid phone number with at least 7 digits.');
    await expect(importModal(page).locator('thead')).toContainText('name');
    await expect(importModal(page)).not.toContainText('Imported note');
    await importModal(page).locator('[data-csv-import-button]').click();

    await expect(toast(page, '1 customer imported; 1 invalid row skipped.')).toBeVisible();
    await showOnly(page, good);
    await page.locator(`a[aria-label="View ${good}"]`).click();
    await expect(page.locator('.customer-detail-list').first()).toContainText('Imported note');
    await page.goto(`/customers?search=${encodeURIComponent(bad)}`);
    await expect(rowFor(page, bad)).toHaveCount(0);
  });

  test('a file with a status column is refused in the modal', async ({ page }) => {
    await chooseCsv(page, 'name,status\nSomeone,Inactive\n');
    await expect(importModal(page)).toBeVisible();
    await expect(importModal(page)).toContainText('Unsupported column: status.');
  });
});

test.describe('Customers (Pharmacist)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  test('can add and import and sees the notes, but has no Activate or Deactivate', async ({ page }) => {
    const name = uniqueName('Pharm');
    await signIn(page, 'pharmacist');
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Import CSV', 'Download Template', 'Add Customer']);

    await addCustomer(page, { name, notes: 'Pharmacist note' });
    await expect(toast(page, 'Customer added successfully.')).toBeVisible();
    await expect(page.locator('.customer-detail-list').first()).toContainText('Pharmacist note');
    await expect(page.locator('.customer-detail-card', { hasText: 'Prescription History' })).toBeVisible();

    await showOnly(page, name);
    await expect(rowFor(page, name).locator('[data-confirm-trigger]')).toHaveCount(0);
    await expect(rowFor(page, name).getByRole('link', { name: `Edit ${name}` })).toBeVisible();
  });
});

test.describe('Customers (Cashier)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  test('the dashboard shortcut Add Customer opens the add page', async ({ page }) => {
    await signIn(page, 'cashier', '/dashboard');
    await page.locator('.quick-action', { hasText: 'Add Customer' }).click();
    await expect(page).toHaveURL(/\/customers\/create$/);
    await expect(page.locator('h1')).toHaveText('Add Customer');
  });

  test('adds and edits a customer with no Notes field, imports without notes, and never sees notes or prescriptions', async ({ page, browser }) => {
    const name = uniqueName('Cashier');
    await signIn(page, 'cashier', '/customers/create');
    await expect(page.locator('#notes')).toHaveCount(0);
    await fillCustomer(page, { name, phone: '0700123456' });
    await submit(page).click();
    await expect(toast(page, 'Customer added successfully.')).toBeVisible();

    // The Cashier's details page renders no Notes and no Prescription History.
    await expect(page.locator('.customer-detail-list').first()).not.toContainText('Notes');
    await expect(page.locator('body')).not.toContainText('Prescription History');
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Back to Customers', 'Edit Customer']);

    await page.locator('.page-header-actions .btn', { hasText: 'Edit Customer' }).click();
    await expect(page.locator('#notes')).toHaveCount(0);
    await page.locator('#address').fill('Cashier address');
    await submit(page).click();
    await expect(toast(page, 'Customer updated successfully.')).toBeVisible();

    // The Cashier imports; the notes cell is dropped, and a too-long one does not invalidate the row.
    const imported = uniqueName('CashierCsv');
    await page.goto('/customers');
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Import CSV', 'Download Template', 'Add Customer']);
    await chooseCsv(page, CSV_HEADER + csvRow([imported, '', '', '', 'x'.repeat(2000)]));
    await expect(importModal(page)).toContainText('1 total · 1 valid · 0 invalid');
    await importModal(page).locator('[data-csv-import-button]').click();
    await expect(toast(page, '1 customer imported; 0 invalid rows skipped.')).toBeVisible();

    // No Activate or Deactivate for the Cashier.
    await showOnly(page, name);
    await expect(rowFor(page, name).locator('[data-confirm-trigger]')).toHaveCount(0);

    // The Administrator sees that the Cashier's rows have no notes.
    const adminContext = await browser.newContext();
    const adminPage = await adminContext.newPage();
    await signIn(adminPage, 'admin', `/customers?search=${encodeURIComponent(imported)}`);
    await adminPage.locator(`a[aria-label="View ${imported}"]`).click();
    await expect(adminPage.locator('.customer-detail-list').first()).toContainText('Notes');
    await expect(adminPage.locator('.customer-detail-field', { hasText: 'Notes' }).locator('dd')).toHaveText('—');
    await adminContext.close();
  });
});

test.describe('Customers (phone width)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  test.use({ viewport: { width: 390, height: 844 } });

  test('no page overflows sideways at 390px; the table scrolls inside its card and the forms stack', async ({ page }) => {
    const name = uniqueName('Phone');
    await signIn(page, 'admin', '/customers/create');
    await fillCustomer(page, { name, phone: '0700123456', email: 'phone@mail.test', address: 'A long address '.repeat(5), notes: 'Note' });

    // One column: Phone sits below Name.
    const nameBox = await page.locator('#name').boundingBox();
    const phoneBox = await page.locator('#phone').boundingBox();
    expect(phoneBox.y).toBeGreaterThan(nameBox.y + nameBox.height);
    expect(Math.abs(phoneBox.x - nameBox.x)).toBeLessThan(2);
    await submit(page).click();
    await expect(toast(page, 'Customer added successfully.')).toBeVisible();

    const overflow = () => page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(await overflow()).toBeLessThanOrEqual(0);

    await showOnly(page, name);
    expect(await overflow()).toBeLessThanOrEqual(0);
    const scrolls = await page.locator('.customers-table .table-responsive').evaluate(element => element.scrollWidth > element.clientWidth);
    expect(scrolls).toBe(true);

    await page.locator(`a[aria-label="View ${name}"]`).click();
    expect(await overflow()).toBeLessThanOrEqual(0);
    await expect(page.locator('.customer-stat')).toHaveCount(3);
    const first = await page.locator('.customer-stat').nth(0).boundingBox();
    const second = await page.locator('.customer-stat').nth(1).boundingBox();
    expect(second.y).toBeGreaterThan(first.y + first.height - 1);
  });
});
