const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// These specs CREATE and CHANGE purchases (a purchase is cancelled, never deleted) and one extra branch, so they only run through
// scripts/e2e-isolated.ps1: it starts its own server on the throw-away pharmacare_test database, sets E2E_ISOLATED=1 and random
// passwords, and refuses to run against anything else. Without that they are skipped. The records made here have unique names
// (this run's id) and the extra branch is deactivated at the end, so the other specs are not disturbed.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Date.now().toString(36).toUpperCase();
const names = {
  category: `E2E PurCat ${run}`,
  supplier: `E2E PurSup ${run}`,
  pagingSupplier: `E2E PurPage ${run}`,
  medicineA: `E2E PurMedA ${run}`,
  medicineB: `E2E PurMedB ${run}`,
  medicineC: `E2E PurMedC ${run}`,
  branch: `E2E PurBranch ${run}`
};
const label = name => `${name} · 500 mg`;

async function signIn(page, role = 'admin', path = '/purchases') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  return page.goto(path);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const rows = page => page.locator('#purchaseItems tr[data-purchase-item]');
const formError = page => page.locator('[data-form-error]');

async function createCategory(page, name) {
  await page.goto('/categories');
  await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
  await page.locator('#category-add-name').fill(name);
  await page.locator('#category-add button[type="submit"]').click();
  await expect(toast(page, 'Category added successfully.')).toBeVisible();
}

async function createSupplier(page, name) {
  await page.goto('/suppliers');
  await openModal(page, page.locator('.page-header-actions [data-modal-open="supplier-add"]'), '#supplier-add');
  await page.locator('#supplier-add-name').fill(name);
  await page.locator('#supplier-add button[type="submit"]').click();
  await expect(toast(page, 'Supplier added successfully.')).toBeVisible();
}

async function createMedicine(page, name, category) {
  await page.goto('/medicines/create');
  await page.locator('#name').fill(name);
  await page.locator('#medicine_category_id').selectOption({ label: category });
  await page.locator('#dosage_form').selectOption('Tablet');
  await page.locator('#strength').fill('500 mg');
  await page.locator('#unit').selectOption('Pack');
  await page.locator('#selling_price').fill('25000');
  await page.locator('#reorder_level').fill('20');
  await page.locator('form button[type="submit"]').click();
  await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
}

// Fills the form's item rows; adds rows as needed.
async function fillItems(page, items) {
  for (let index = 0; index < items.length; index += 1) {
    if (await rows(page).count() <= index) await page.locator('[data-add-item]').click();
    const row = rows(page).nth(index);
    await row.locator('select').selectOption({ label: label(items[index].medicine) });
    await row.locator('input[name$="[quantity]"]').fill(String(items[index].quantity));
    await row.locator('input[name$="[unit_cost]"]').fill(String(items[index].cost));
  }
}

async function createPurchase(page, { supplier = names.supplier, invoice = '', items }) {
  await page.goto('/purchases/create');
  await page.locator('#supplier_id').selectOption({ label: supplier });
  if (invoice) await page.locator('#supplier_invoice_number').fill(invoice);
  await fillItems(page, items);
  await page.locator('#purchaseForm button[type="submit"]').click();
  await expect(toast(page, 'Draft purchase created successfully.')).toBeVisible();
  return (await page.locator('h1').innerText()).trim();
}

test.describe('Purchases', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;
  let firstReference;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: a category, two suppliers and three medicines', async ({ page }) => {
    await signIn(page, 'admin', '/dashboard');
    await createCategory(page, names.category);
    await createSupplier(page, names.supplier);
    await createSupplier(page, names.pagingSupplier);
    for (const medicine of [names.medicineA, names.medicineB, names.medicineC]) await createMedicine(page, medicine, names.category);
  });

  test('the list has the frozen layout and an empty state before any purchase', async ({ page }) => {
    await signIn(page);
    await expect(page).toHaveTitle(/^Purchases \| .+/);
    await expect(page.locator('h1')).toHaveText('Purchases');
    await expect(page.locator('.page-header p')).toContainText('Manage medicine procurement for Main Branch.');
    await expect(page.locator('.page-header-actions a', { hasText: 'New Purchase' })).toBeVisible();
    for (const id of ['#filterSearch', '#pStatus', '#pSupplier', '#pFrom', '#pTo']) await expect(page.locator(id)).toBeVisible();
    await expect(page.locator('#pStatus option')).toHaveText(['All Statuses', 'Draft', 'Received', 'Cancelled']);
    await expect(page.locator('.empty-state h2')).toHaveText('No purchases found.');
    // The sidebar item is a link and is active.
    await expect(page.locator('#appSidebar a.nav-link-item.active .nav-link-label')).toHaveText('Purchases');
  });

  test('create with several items: add rows, remove a row, the last-row warning, then save', async ({ page }) => {
    await signIn(page, 'admin', '/purchases/create');
    await expect(page.locator('#purchaseBranch')).toHaveValue('Main Branch');
    await expect(page.locator('#purchaseBranch')).toHaveAttribute('readonly', '');
    await expect(page.locator('.form-text', { hasText: 'Branch is fixed when the purchase is created.' })).toBeVisible();
    await expect(page.locator('#purchase_date')).toHaveValue(/^\d{4}-\d{2}-\d{2}$/);
    await expect(rows(page)).toHaveCount(1);

    // The only row cannot be removed: a warning toast, the row stays.
    await page.locator('[data-remove-item]').first().click();
    await expect(toast(page, 'A purchase needs at least one item.')).toBeVisible();
    await expect(rows(page)).toHaveCount(1);

    await page.locator('#supplier_id').selectOption({ label: names.supplier });
    await page.locator('#supplier_invoice_number').fill(`INV-${run}`);
    await page.locator('#notes').fill('First line\nSecond <b>line</b>');
    await fillItems(page, [
      { medicine: names.medicineA, quantity: 3, cost: '1500.50' },
      { medicine: names.medicineB, quantity: 1, cost: '999' },
      { medicine: names.medicineC, quantity: 2, cost: '250' }
    ]);
    await expect(rows(page)).toHaveCount(3);

    // Remove the middle row; two rows remain, A and C.
    await rows(page).nth(1).locator('[data-remove-item]').click();
    await expect(rows(page)).toHaveCount(2);

    await page.locator('#purchaseForm button[type="submit"]').click();
    await expect(toast(page, 'Draft purchase created successfully.')).toBeVisible();

    firstReference = (await page.locator('h1').innerText()).trim();
    expect(firstReference).toMatch(/^PUR-\d{4}-\d{6}$/);
    await expect(page.locator('.badge-status', { hasText: 'Draft' }).first()).toBeVisible();
    await expect(page.locator('.purchase-total-summary')).toContainText('UGX 5,001.50');
    await expect(page.locator('#appSidebar a.nav-link-item.active .nav-link-label')).toHaveText('Purchases');
    await expect(page.locator('.category-view-item', { hasText: 'Invoice Number' })).toContainText(`INV-${run}`);
    // The notes keep their line break and are shown as text, not as HTML.
    await expect(page.locator('.category-view-item', { hasText: 'Notes' }).locator('dd br')).toHaveCount(1);
    await expect(page.locator('.category-view-item', { hasText: 'Notes' })).toContainText('<b>line</b>');
    await expect(page.locator('tbody tr')).toHaveCount(2);
  });

  test('details: a Draft links to Receive Stock, shows 0 Batches and an empty View Batches modal', async ({ page }) => {
    await signIn(page, 'admin', `/purchases?search=${encodeURIComponent(firstReference)}`);
    await page.locator(`a[aria-label="View ${firstReference}"]`).click();
    await expect(page.locator('h1')).toHaveText(firstReference);

    await expect(page.locator('.purchase-items-detail tbody tr').first().locator('td').nth(5)).toHaveText('0 Batches');
    await page.locator('button[aria-label="View Batches"]').first().click();
    await expect(page.locator('.modal.show .modal-body')).toHaveText('No batches have been received for this item.');
    await modalReady(page, '.modal.show');
    await page.locator('.modal.show .modal-footer button', { hasText: 'Close' }).click();

    // Receiving itself is covered by receiving.spec.cjs; here only the link is followed (this Draft is cancelled later).
    await page.locator('.page-header-actions a', { hasText: 'Receive Stock' }).click();
    await expect(page.locator('h1')).toHaveText('Receive Stock');
  });

  test('a failed save keeps every row, shows the one message under the table and marks the bad row', async ({ page }) => {
    await signIn(page, 'admin', '/purchases/create');
    await page.locator('#supplier_id').selectOption({ label: names.supplier });
    await page.locator('#notes').fill('Keep this note');
    await fillItems(page, [
      { medicine: names.medicineA, quantity: 2, cost: '10' },
      { medicine: names.medicineB, quantity: 0, cost: '5.5' }
    ]);
    await page.locator('#purchaseForm button[type="submit"]').click();

    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    await expect(page).toHaveURL(/\/purchases\/create$/);
    await expect(rows(page)).toHaveCount(2);
    await expect(formError(page)).toHaveText('Add valid, unique medicine items with whole quantities and non-negative costs.');
    await expect(page.locator('#notes')).toHaveValue('Keep this note');
    await expect(rows(page).nth(0).locator('input[name$="[quantity]"]')).toHaveValue('2');
    await expect(rows(page).nth(1).locator('input[name$="[quantity]"]')).toHaveValue('0');
    await expect(rows(page).nth(1).locator('input[name$="[quantity]"]')).toHaveClass(/is-invalid/);
    await expect(rows(page).nth(0).locator('select')).toHaveValue(/\d+/);
    // The rows are still usable: fix the quantity and save.
    await rows(page).nth(1).locator('input[name$="[quantity]"]').fill('3');
    await page.locator('#purchaseForm button[type="submit"]').click();
    await expect(toast(page, 'Draft purchase created successfully.')).toBeVisible();
  });

  test('a double click on the save button creates one purchase', async ({ page }) => {
    await signIn(page, 'admin', '/purchases/create');
    await page.locator('#supplier_id').selectOption({ label: names.pagingSupplier });
    await fillItems(page, [{ medicine: names.medicineA, quantity: 1, cost: '100' }]);
    await page.locator('#purchaseForm button[type="submit"]').dblclick();
    await expect(toast(page, 'Draft purchase created successfully.')).toBeVisible();

    await page.goto('/purchases');
    await page.goto(`/purchases?supplier=${await page.locator('#pSupplier option', { hasText: names.pagingSupplier }).getAttribute('value')}`);
    await expect(page.locator('tbody tr')).toHaveCount(1);
  });

  test('edit a Draft: the items are replaced and the total is recalculated; cancel it; a cancelled purchase is closed', async ({ page }) => {
    await signIn(page, 'admin', `/purchases?search=${encodeURIComponent(firstReference)}`);
    await page.locator(`a[aria-label="View ${firstReference}"]`).click();
    await page.locator('a', { hasText: 'Edit Draft' }).click();
    await expect(page).toHaveURL(/\/purchases\/\d+\/edit$/);
    await expect(rows(page)).toHaveCount(2);
    await expect(page.locator('#purchaseBranch')).toHaveValue('Main Branch');

    await rows(page).nth(0).locator('input[name$="[quantity]"]').fill('10');
    await page.locator('#purchaseForm button[type="submit"]').click();
    await expect(toast(page, 'Purchase updated successfully.')).toBeVisible();
    await expect(page.locator('h1')).toHaveText(firstReference);
    // 10 x 1,500.50 + 2 x 250
    await expect(page.locator('.purchase-total-summary')).toContainText('UGX 15,505');

    // Cancel: a confirmation first, nothing happens when it is dismissed.
    await page.locator('button[aria-label="Cancel Draft purchase ' + firstReference + '"]').click();
    await expect(page.locator('#confirmModal')).toBeVisible();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Cancel this Draft purchase?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModal [data-bs-dismiss="modal"]').click();
    await expect(page.locator('.badge-status', { hasText: 'Draft' }).first()).toBeVisible();

    await page.locator('button[aria-label="Cancel Draft purchase ' + firstReference + '"]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Purchase cancelled successfully.')).toBeVisible();
    await expect(page.locator('.badge-status.danger', { hasText: 'Cancelled' })).toBeVisible();
    await expect(page.locator('.purchase-cancelled-note')).toHaveText('This purchase was cancelled. No stock was received.');
    await expect(page.locator('a', { hasText: 'Edit Draft' })).toHaveCount(0);
    await expect(page.locator('button', { hasText: 'Cancel Draft' })).toHaveCount(0);
    await expect(page.locator('button', { hasText: 'Receive Stock' })).toHaveCount(0);

    // The edit address of a cancelled purchase goes back to its details with a warning.
    await page.goto(page.url().replace(/\/?$/, '') + '/edit');
    await expect(toast(page, 'Only a Draft purchase can be edited.')).toBeVisible();
    await expect(page.locator('h1')).toHaveText(firstReference);
  });

  test('search, status, supplier and date filters, and the Previous / Next pager', async ({ page }) => {
    test.setTimeout(120_000);
    await signIn(page, 'admin', '/dashboard');
    // Nine purchases of the paging supplier (one exists already from the double-click test): 8 on page 1, 2 on page 2.
    for (let n = 0; n < 9; n += 1) await createPurchase(page, { supplier: names.pagingSupplier, items: [{ medicine: names.medicineB, quantity: 1, cost: String(10 + n) }] });

    await page.goto('/purchases');
    const supplierId = await page.locator('#pSupplier option', { hasText: names.pagingSupplier }).getAttribute('value');
    await page.goto(`/purchases?supplier=${supplierId}`);
    await expect(page.locator('tbody tr')).toHaveCount(8);
    await expect(page.locator('.table-footer > span')).toContainText('of 10 purchases');
    // Previous and Next only, no page numbers.
    await expect(page.locator('.previous-next-pager .btn')).toHaveCount(2);
    await expect(page.locator('.previous-next-pager .btn.disabled')).toHaveText('Previous');
    await page.locator('.previous-next-pager a', { hasText: 'Next' }).click();
    await expect(page).toHaveURL(/page=2/);
    await expect(page).toHaveURL(/supplier=/);
    await expect(page.locator('tbody tr')).toHaveCount(2);
    await expect(page.locator('.previous-next-pager .btn.disabled')).toHaveText('Next');

    // Search by reference, then Reset Filters.
    await page.goto('/purchases');
    await page.locator('#filterSearch').fill(firstReference);
    await page.locator('.filter-actions button[type="submit"]').click();
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await expect(page.locator('tbody tr')).toContainText(firstReference);
    await page.locator('.filter-actions a', { hasText: 'Reset Filters' }).click();
    await expect(page).toHaveURL(/\/purchases$/);

    // Status filter submits when changed.
    await page.locator('#pStatus').selectOption('Cancelled');
    await expect(page).toHaveURL(/status=Cancelled/);
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await expect(page.locator('tbody .badge-status')).toHaveText('Cancelled');

    // A date range that excludes everything: today is the date of every purchase made here.
    await page.goto('/purchases?from=2000-01-01&to=2000-12-31');
    await expect(page.locator('.empty-state h2')).toHaveText('No purchases found.');
    await expect(page.locator('.empty-state a', { hasText: 'Reset Filters' })).toBeVisible();
    // A nonsense date is no filter, never an error.
    await page.goto('/purchases?from=2026-02-30&to=abc&status=zzz');
    await expect(page.locator('tbody tr').first()).toBeVisible();
  });

  test('another branch: switching hides the purchases, a stale form is refused, a purchase of another branch is not shown', async ({ page, context }) => {
    await signIn(page, 'admin', '/branches');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="branch-add"]'), '#branch-add');
    await page.locator('#branch-add-name').fill(names.branch);
    await page.locator('#branch-add-code').fill(`EP${run}`.slice(0, 20));
    await page.locator('#branch-add-phone').fill('+256 700 111222');
    await page.locator('#branch-add-address').fill('1 Test Road');
    await page.locator('#branch-add button[type="submit"]').click();
    await expect(toast(page, 'Branch added successfully.')).toBeVisible();

    // A purchase of the main branch, then its address.
    await page.goto('/purchases');
    const mainRow = page.locator('tbody tr').first();
    const mainHref = await mainRow.locator('a[aria-label^="View"]').getAttribute('href');

    // Open a New Purchase form in a SECOND tab while working in the main branch.
    const stale = await context.newPage();
    await stale.goto('/purchases/create');
    await stale.locator('#supplier_id').selectOption({ label: names.supplier });
    await fillItems(stale, [{ medicine: names.medicineA, quantity: 1, cost: '10' }]);

    // Switch to the new branch in the first tab.
    await page.locator('#activeBranch').selectOption({ label: names.branch });
    await expect(toast(page, `Now working in ${names.branch}.`)).toBeVisible();
    await page.goto('/purchases');
    await expect(page.locator('.page-header p')).toContainText(`Manage medicine procurement for ${names.branch}.`);
    await expect(page.locator('.empty-state h2')).toHaveText('No purchases found.');

    // The main branch's purchase is not shown: the Administrator is told, with no data of it.
    await page.goto(mainHref);
    await expect(page.locator('.empty-state h2')).toHaveText('Purchases unavailable.');
    await expect(page.locator('.empty-state p')).toHaveText('This purchase belongs to another branch. Switch branch context to view it.');
    await expect(page.locator('body')).not.toContainText(/PUR-\d{4}-\d{6}/);

    // The stale form, submitted now, saves nothing and says why; the page then shows the new branch.
    await stale.locator('#purchaseForm button[type="submit"]').click();
    await expect(stale.locator('.alert-danger')).toContainText('The working branch changed after you opened this form.');
    await expect(stale.locator('#purchaseBranch')).toHaveValue(names.branch);
    await expect(stale.locator('#purchaseItems tr[data-purchase-item]')).toHaveCount(1);
    // The user checks the branch and saves again: it is created in the new branch.
    await stale.locator('#purchaseForm button[type="submit"]').click();
    await expect(stale.locator('.app-toast', { hasText: 'Draft purchase created successfully.' })).toBeVisible();
    await expect(stale.locator('.badge-status.neutral')).toHaveText(`Branch: ${names.branch}`);
    await stale.close();

    // Back in the main branch the new branch's purchase is not listed.
    await page.locator('#activeBranch').selectOption({ label: 'Main Branch' });
    await expect(toast(page, 'Now working in Main Branch.')).toBeVisible();
    await page.goto('/purchases');
    await expect(page.locator('tbody tr').first()).toBeVisible();
    await expect(page.locator('.page-header p')).toContainText('Main Branch');

    // Tidy up so the other specs see the same branches: deactivate the extra branch.
    await page.goto(`/branches?search=${encodeURIComponent(names.branch)}`);
    await page.locator(`button[aria-label="Deactivate ${names.branch}"]`).click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Branch deactivated successfully.')).toBeVisible();
  });

  test('the supplier history in Supplier Details', async ({ page }) => {
    await signIn(page, 'admin', `/suppliers?search=${encodeURIComponent(names.supplier)}`);
    await page.locator(`button[aria-label="View ${names.supplier}"]`).click();
    const modal = page.locator('#supplier-details');
    await expect(modal).toBeVisible();
    await expect(modal.locator('.supplier-history h3')).toHaveText('Purchase History');
    await expect(modal.locator('[data-history-scope]')).toHaveText('Purchases in Main Branch.');
    // This spec receives nothing (receiving.spec.cjs uses its own supplier): dashes, never UGX 0. The Cancelled purchase is listed.
    await expect(modal.locator('[data-history-total]')).toHaveText('—');
    await expect(modal.locator('[data-history-last]')).toHaveText('—');
    await expect(modal.locator('[data-history-rows] tr')).not.toHaveCount(0);
    await expect(modal.locator('[data-history-rows] a', { hasText: firstReference })).toHaveAttribute('href', /\/purchases\/\d+$/);
    await expect(modal.locator('[data-history-rows] .badge-status.danger')).toHaveText('Cancelled');
  });

  test('the dashboard links go to the purchase pages', async ({ page }) => {
    await signIn(page, 'admin', '/dashboard');
    await page.locator('.dashboard-section-heading a', { hasText: 'View All Purchases' }).click();
    await expect(page).toHaveURL(/\/purchases$/);
    await page.goto('/dashboard');
    await page.locator('.quick-action', { hasText: 'New Purchase' }).click();
    await expect(page).toHaveURL(/\/purchases\/create$/);
  });

  test('the pharmacist can look but not create, edit or cancel', async ({ page }) => {
    await signIn(page, 'pharmacist', '/purchases');
    await expect(page.locator('h1')).toHaveText('Purchases');
    await expect(page.locator('.page-header-actions a', { hasText: 'New Purchase' })).toHaveCount(0);
    await page.locator('tbody tr').first().locator('a[aria-label^="View"]').click();
    await expect(page.locator('a', { hasText: 'Edit Draft' })).toHaveCount(0);
    await expect(page.locator('button', { hasText: 'Cancel Draft' })).toHaveCount(0);
    const address = page.url();
    const response = await page.goto('/purchases/create');
    expect(response.status()).toBe(403);
    const edit = await page.goto(`${address}/edit`);
    expect(edit.status()).toBe(403);
    // The dashboard shortcut for receiving opens the purchase list (L10).
    await page.goto('/dashboard');
    await page.locator('.quick-action', { hasText: 'Receive Stock' }).click();
    await expect(page).toHaveURL(/\/purchases$/);
  });

  test('the cashier gets 403 and has no Purchases item', async ({ page }) => {
    await signIn(page, 'cashier', '/dashboard');
    await expect(page.locator('#appSidebar .nav-link-label', { hasText: /^Purchases$/ })).toHaveCount(0);
    const response = await page.goto('/purchases');
    expect(response.status()).toBe(403);
  });

  test('at phone width the pages stay usable and the frozen phone rules apply', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'admin', '/purchases');
    // The page itself does not scroll sideways: only the table scrolls inside its card.
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    // purchases.css phone rules: the header stacks and its button is full width (these were dropped by a CSS syntax error before L9).
    expect(await page.locator('.purchases-header').evaluate(element => getComputedStyle(element).display)).not.toBe('flex');
    await page.goto('/purchases/create');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await expect(page.locator('#purchaseForm button[type="submit"]')).toBeVisible();
    expect(await page.locator('.medicine-form-grid').evaluate(element => getComputedStyle(element).gridTemplateColumns.split(' ').length)).toBe(1);
  });
});
