const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');
const { execFileSync } = require('node:child_process');

// L11A: Current Stock, Stock Details, the Batch Details modal and the Stock Movements ledger. These specs CREATE records (a
// category, a supplier, medicines, a branch, a purchase they RECEIVE through the app), so they only run through
// scripts/e2e-isolated.ps1 (its own server on the throw-away pharmacare_test, E2E_ISOLATED=1, random passwords). The app
// cannot make an expired or a depleted batch yet, so scripts/e2e-stock-fixture.php adds one of each to medicine A (it
// refuses to run anywhere but that isolated database). No password is written here: they come from the environment.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Date.now().toString(36).toUpperCase();
const names = {
  category: `E2E StkCat ${run}`,
  supplier: `E2E StkSup ${run}`,
  medicineA: `E2E StkMedA ${run}`,
  medicineB: `E2E StkMedB ${run}`,
  branch: `E2E StkBranch ${run}`
};
const nextYear = new Date().getFullYear() + 1;
const soon = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);   // within the 30-day warning period
let purchase;

async function signIn(page, role = 'admin', path = '/stock') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  return page.goto(path);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const stockRow = (page, name) => page.locator('.stock-table tbody tr', { hasText: name });
const metric = (page, label) => page.locator('.stock-metric', { has: page.locator('span', { hasText: new RegExp(`^${label}$`) }) }).locator('strong');
const noSidewaysScroll = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

async function addMedicine(page, name, reorder) {
  await page.goto('/medicines/create');
  await page.locator('#name').fill(name);
  await page.locator('#medicine_category_id').selectOption({ label: names.category });
  await page.locator('#dosage_form').selectOption('Tablet');
  await page.locator('#strength').fill('500 mg');
  await page.locator('#unit').selectOption('Pack');
  await page.locator('#selling_price').fill('2500');
  await page.locator('#reorder_level').fill(String(reorder));
  await page.locator('form button[type="submit"]').click();
  await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
}

// Sets a date input and fires ONE change event, as a person picking a date does (so the form submits once).
async function chooseDate(page, selector, value) {
  await Promise.all([
    page.waitForNavigation(),
    page.locator(selector).evaluate((input, date) => { input.value = date; input.dispatchEvent(new Event('change', { bubbles: true })); }, value)
  ]);
}

async function search(page, path, term) {
  await page.goto(`${path}?search=${encodeURIComponent(term)}`);
}

test.describe('Stock (L11A)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: receive medicine A (12) and B (3) into Main Branch, add an expired and a depleted batch to A, add a branch', async ({ page }) => {
    await signIn(page, 'admin', '/categories');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await page.locator('#category-add-name').fill(names.category);
    await page.locator('#category-add button[type="submit"]').click();
    await expect(toast(page, 'Category added successfully.')).toBeVisible();

    await page.goto('/suppliers');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="supplier-add"]'), '#supplier-add');
    await page.locator('#supplier-add-name').fill(names.supplier);
    await page.locator('#supplier-add button[type="submit"]').click();
    await expect(toast(page, 'Supplier added successfully.')).toBeVisible();

    await addMedicine(page, names.medicineA, 5);
    await addMedicine(page, names.medicineB, 100);

    await page.goto('/purchases/create');
    await page.locator('#supplier_id').selectOption({ label: names.supplier });
    const items = [[names.medicineA, 12], [names.medicineB, 3]];
    for (let index = 0; index < items.length; index += 1) {
      if (await page.locator('#purchaseItems tr[data-purchase-item]').count() <= index) await page.locator('[data-add-item]').click();
      const row = page.locator('#purchaseItems tr[data-purchase-item]').nth(index);
      await row.locator('select').selectOption({ label: `${items[index][0]} · 500 mg` });
      await row.locator('input[name$="[quantity]"]').fill(String(items[index][1]));
      await row.locator('input[name$="[unit_cost]"]').fill('1500');
    }
    await page.locator('#purchaseForm button[type="submit"]').click();
    await expect(toast(page, 'Draft purchase created successfully.')).toBeVisible();
    purchase = (await page.locator('h1').innerText()).trim();

    await page.locator('.page-header-actions a', { hasText: 'Receive Stock' }).click();
    const card = name => page.locator('.receiving-item', { has: page.locator('h2', { hasText: name }) });
    await card(names.medicineA).locator('input[name$="[batch_number]"]').fill(`RCV-A-${run}`);
    await card(names.medicineA).locator('input[name$="[expiry_date]"]').fill(`${nextYear}-06-30`);
    await card(names.medicineB).locator('input[name$="[batch_number]"]').fill(`RCV-B-${run}`);
    await card(names.medicineB).locator('input[name$="[expiry_date]"]').fill(soon);
    await page.locator('#receiveForm [data-confirm-trigger]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Stock received successfully.')).toBeVisible();

    execFileSync('php', ['scripts/e2e-stock-fixture.php', names.medicineA, run], { stdio: 'pipe' });

    await page.goto('/branches');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="branch-add"]'), '#branch-add');
    await page.locator('#branch-add-name').fill(names.branch);
    await page.locator('#branch-add-code').fill(`S${run}`.slice(0, 20));
    await page.locator('#branch-add-phone').fill('+256 700 111222');
    await page.locator('#branch-add-address').fill('1 Stock Road');
    await page.locator('#branch-add button[type="submit"]').click();
    await expect(toast(page, 'Branch added successfully.')).toBeVisible();
  });

  test('Current Stock: frozen layout, figures, filters, reset and the Previous / Next pager', async ({ page }) => {
    await signIn(page, 'admin', '/stock');
    await expect(page).toHaveTitle(/^Current Stock \| .+/);
    await expect(page.locator('h1')).toHaveText('Current Stock');
    await expect(page.locator('.page-header p')).toHaveText('Monitor availability, batches and expiry risk for Main Branch.');
    await expect(page.locator('.stock-grid .stat-label')).toHaveText(['Total Saleable Units', 'Low Stock Medicines', 'Out of Stock Medicines', 'Expiring Batches', 'Expired Quantity']);
    await expect(page.locator('#appSidebar a.nav-link-item.active .nav-link-label')).toHaveText('Current Stock');
    await expect(page.locator('.stock-table thead th')).toHaveText(['Medicine', 'Category', 'Saleable Stock', 'Reorder Level', 'Stock Status', 'Batches', 'Nearest Valid Expiry', 'Expiry Risk', 'Actions']);

    // At least the two medicines of this spec; in a full run the other specs made many more: 5 per page, Previous / Next.
    await expect(page.locator('.previous-next-pager span', { hasText: 'Previous' })).toHaveClass(/disabled/);
    const next = page.locator('.previous-next-pager a', { hasText: 'Next' });
    if (await next.count()) {
      await expect(page.locator('.stock-table tbody tr')).toHaveCount(5);
      await next.click();
      await expect(page).toHaveURL(/page=2/);
      await expect(page.locator('.previous-next-pager a', { hasText: 'Previous' })).toHaveCount(1);
    }

    await search(page, '/stock', run);
    const a = stockRow(page, names.medicineA);
    await expect(a.locator('td')).toHaveText([new RegExp(names.medicineA), names.category, '12', '5', 'In Stock', '3', `30 Jun ${nextYear}`, 'Expired Stock Present', '']);
    const b = stockRow(page, names.medicineB);
    await expect(b.locator('td').nth(2)).toHaveText('3');
    await expect(b.locator('td').nth(4)).toHaveText('Low Stock');
    await expect(b.locator('td').nth(7)).toHaveText('Expiring Soon');

    await page.locator('#stockStatus').selectOption('Low Stock');
    await expect(page).toHaveURL(/stock=Low(\+|%20)Stock/);
    await expect(stockRow(page, names.medicineB)).toHaveCount(1);
    await expect(stockRow(page, names.medicineA)).toHaveCount(0);
    await page.locator('#stockStatus').selectOption('all');
    await page.locator('#stockExpiry').selectOption('Expired Stock Present');
    await expect(stockRow(page, names.medicineA)).toHaveCount(1);
    await expect(stockRow(page, names.medicineB)).toHaveCount(0);
    await page.locator('#stockCat').selectOption({ label: names.category });
    await expect(stockRow(page, names.medicineA)).toHaveCount(1);

    await page.locator('#filterSearch').fill(`no-such-medicine-${run}`);
    await page.locator('#filterSearch').press('Enter');
    await expect(page.locator('h2', { hasText: 'No medicines match the selected filters.' })).toBeVisible();
    await page.locator('.filter-actions a', { hasText: 'Reset Filters' }).click();
    await expect(page).toHaveURL(/\/stock$/);
  });

  test('Stock Details: expired and depleted batches, the summary, the note and the Batch Details modal', async ({ page }) => {
    await signIn(page, 'admin', `/stock?search=${encodeURIComponent(names.medicineA)}`);
    await stockRow(page, names.medicineA).locator('a[aria-label^="View stock details"]').click();
    await expect(page).toHaveURL(/\/stock\/\d+$/);
    await expect(page.locator('h1')).toHaveText(`${names.medicineA} — Stock Details`);
    await expect(page.locator('.page-header p')).toHaveText('Batch visibility for Main Branch.');
    await expect(page.locator('#appSidebar a.nav-link-item.active .nav-link-label')).toHaveText('Current Stock');

    await expect(metric(page, 'Saleable Stock')).toHaveText('12');
    await expect(metric(page, 'Physical Remaining Quantity')).toHaveText('17');
    await expect(metric(page, 'Stock Status')).toHaveText('In Stock');
    await expect(metric(page, 'Number of Batches')).toHaveText('3');
    await expect(page.locator('.stock-note')).toHaveText('5 expired units excluded from saleable stock.');

    // Frozen order: expiry first. The expired batch, then the received one, then the depleted one (two years away).
    const rows = page.locator('.stock-table tbody tr');
    await expect(rows.locator('td:first-child')).toHaveText([`EXP-${run}`, `RCV-A-${run}`, `DEP-${run}`]);
    await expect(rows.nth(0).locator('.badge-status')).toHaveText(['Expired', 'Available']);
    await expect(rows.nth(2).locator('.badge-status')).toHaveText(['Safe', 'Depleted']);
    await expect(rows.nth(1).locator('td').nth(7)).toHaveText('UGX 1,500');

    await rows.nth(1).locator('button[aria-label^="View batch"]').click();
    const modal = page.locator('.modal.show');
    await expect(modal.locator('.modal-title')).toHaveText('Batch Details');
    await expect(modal.locator('.category-view-item', { hasText: 'Supplier' }).locator('dd')).toHaveText(names.supplier);
    await expect(modal.locator('.category-view-item', { hasText: 'Purchase Reference' }).locator('dd')).toHaveText(purchase);
    await expect(modal.locator('.category-view-item', { hasText: 'Saleability' }).locator('dd')).toHaveText('Saleable');
    await modal.locator('.modal-footer button', { hasText: 'Close' }).click();
    await expect(page.locator('.modal.show')).toHaveCount(0);

    await rows.nth(0).locator('button[aria-label^="View batch"]').click();
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Supplier' }).locator('dd')).toHaveText('—');
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Saleability' }).locator('dd')).toHaveText('Not Saleable');
  });

  test('the cashier sees Stock Details and the batch modal without received or cost details, and gets 403 on the ledger', async ({ page }) => {
    await signIn(page, 'cashier', `/stock?search=${encodeURIComponent(names.medicineA)}`);
    await expect(page.locator('#appSidebar .nav-link-label', { hasText: /^Stock Movements$/ })).toHaveCount(0);
    await stockRow(page, names.medicineA).locator('a[aria-label^="View stock details"]').click();
    await expect(page.locator('.stock-table thead th')).toHaveText(['Batch Number', 'Quantity Remaining', 'Expiry Date', 'Expiry Status', 'Availability', 'Actions']);
    await page.locator('.stock-table tbody tr').nth(1).locator('button[aria-label^="View batch"]').click();
    const labels = page.locator('.modal.show dt');
    await expect(labels).toHaveText(['Medicine', 'Batch Number', 'Branch', 'Quantity Remaining', 'Expiry Date', 'Expiry Status', 'Availability', 'Saleability']);
    expect(await page.content()).not.toContain(names.supplier);

    const response = await page.goto('/stock-movements');
    expect(response.status()).toBe(403);
  });

  test('the pharmacist sees the cost and supplier in the batch modal', async ({ page }) => {
    await signIn(page, 'pharmacist', `/stock?search=${encodeURIComponent(names.medicineA)}`);
    await stockRow(page, names.medicineA).locator('a[aria-label^="View stock details"]').click();
    await page.locator('.stock-table tbody tr').nth(1).locator('button[aria-label^="View batch"]').click();
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Purchase Cost' }).locator('dd')).toHaveText('UGX 1,500');
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Supplier' }).locator('dd')).toHaveText(names.supplier);
  });

  test('Stock Movements: cards, filters, presets, the custom range, the detail modal and View Batch', async ({ page }) => {
    await signIn(page, 'admin', '/stock-movements');
    await expect(page).toHaveTitle(/^Stock Movements \| .+/);
    await expect(page.locator('.page-header p')).toHaveText('Track inventory changes for Main Branch.');
    await expect(page.locator('.movements-grid .stat-label')).toHaveText(['Total Movements', 'Units Moved In', 'Units Moved Out', "Today's Movements"]);
    await expect(page.locator('#appSidebar a.nav-link-item.active .nav-link-label')).toHaveText('Stock Movements');

    await search(page, '/stock-movements', run);
    const rows = page.locator('.movements-table tbody tr');
    await expect(rows).toHaveCount(2);   // the two receipts (the fixture batches have no movement)
    await expect(page.locator('.table-footer span').first()).toHaveText('Showing 1–2 of 2 movements');
    const a = rows.filter({ hasText: names.medicineA });
    await expect(a.locator('td').nth(2)).toHaveText(`RCV-A-${run}`);
    await expect(a.locator('td').nth(3)).toHaveText('Purchase Receipt');
    await expect(a.locator('td').nth(4)).toHaveText('IN');
    await expect(a.locator('td').nth(5)).toHaveText('12Pack');
    await expect(a.locator('.movement-reference')).toHaveText(purchase);

    await page.locator('#movementDirection').selectOption('OUT');
    await expect(page.locator('h2', { hasText: 'No stock movements match your search.' })).toBeVisible();
    await page.locator('#movementDirection').selectOption('IN');
    await page.locator('#movementDate').selectOption('today');
    await expect(rows).toHaveCount(2);

    // Choosing a date switches the Date select to Custom Range (frozen).
    await chooseDate(page, '#movementFrom', `${nextYear}-01-01`);
    await expect(page).toHaveURL(/date=custom/);
    await expect(page.locator('#movementDate')).toHaveValue('custom');
    await expect(page.locator('h2', { hasText: 'No stock movements match your search.' })).toBeVisible();
    await chooseDate(page, '#movementTo', `${nextYear - 1}-01-01`);
    await expect(page.locator('.invalid-feedback')).toHaveText('From date must be before the to date.');
    await page.locator('.filter-actions a', { hasText: 'Reset Filters' }).click();
    await expect(page).toHaveURL(/\/stock-movements$/);

    await search(page, '/stock-movements', `RCV-A-${run}`);
    await rows.first().locator('button[aria-label^="View stock movement"]').click();
    const modal = page.locator('.modal.show');
    await expect(modal.locator('.modal-title')).toHaveText('Movement Details');
    await expect(modal.locator('.category-view-item', { hasText: 'Reference Type' }).locator('dd')).toHaveText('Purchase');
    await expect(modal.locator('.category-view-item', { hasText: 'Notes / Reason' }).locator('dd')).toHaveText('Stock received through controlled purchase receiving.');
    await modal.locator('.modal-footer button', { hasText: 'View Batch' }).click();
    await expect(page.locator('.modal.show .modal-title')).toHaveText('Batch Details');
    await expect(page.locator('.modal.show')).toHaveCount(1);
    await expect(page.locator('.modal.show .category-view-item', { hasText: 'Batch Number' }).locator('dd')).toHaveText(`RCV-A-${run}`);
  });

  test('the pharmacist ledger modal has no Reference Type row, while the table shows it', async ({ page }) => {
    await signIn(page, 'pharmacist', `/stock-movements?search=${encodeURIComponent(`RCV-B-${run}`)}`);
    const row = page.locator('.movements-table tbody tr').first();
    await expect(row.locator('.medicine-secondary').nth(1)).toHaveText('Purchase');
    await row.locator('button[aria-label^="View stock movement"]').click();
    await expect(page.locator('.modal.show dt', { hasText: 'Reference Type' })).toHaveCount(0);
    await page.locator('.modal.show .modal-footer a', { hasText: 'View Medicine' }).click();
    await expect(page.locator('h1')).toHaveText(names.medicineB);
  });

  test('a branch switch changes every figure: the new branch has none of this stock', async ({ page }) => {
    await signIn(page, 'admin', '/stock');
    await page.locator('#activeBranch').selectOption({ label: names.branch });
    await expect(page.locator('.page-header p')).toHaveText(`Monitor availability, batches and expiry risk for ${names.branch}.`);
    await search(page, '/stock', names.medicineA);
    await expect(stockRow(page, names.medicineA).locator('td').nth(2)).toHaveText('0');
    await expect(stockRow(page, names.medicineA).locator('td').nth(4)).toHaveText('Out of Stock');
    await page.goto('/stock-movements');
    await expect(page.locator('.movements-grid .stat-value').first()).toHaveText('0');
    await page.locator('#activeBranch').selectOption({ label: 'Main Branch' });
    await expect(page.locator('.page-header p')).toHaveText('Track inventory changes for Main Branch.');
  });

  test('at phone width the pages do not scroll sideways; only the tables scroll inside their cards', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'admin', `/stock?search=${encodeURIComponent(names.medicineA)}`);
    expect(await noSidewaysScroll(page)).toBe(true);
    await stockRow(page, names.medicineA).locator('a[aria-label^="View stock details"]').click();
    expect(await noSidewaysScroll(page)).toBe(true);
    await expect(page.locator('.stock-metrics')).toBeVisible();
    await page.goto('/stock-movements');
    expect(await noSidewaysScroll(page)).toBe(true);
    expect(await page.locator('.movements-table .table-responsive').evaluate(element => element.scrollWidth > element.clientWidth)).toBe(true);
  });
});
