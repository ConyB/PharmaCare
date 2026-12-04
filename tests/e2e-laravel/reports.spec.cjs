const { test, expect } = require('playwright/test');
const { execFileSync } = require('node:child_process');

// L17A: the Reports shell and the Inventory, Low Stock and Expiry reports. These specs CREATE records (a branch, a
// category, nine medicines by CSV import, an Opening Stock batch), so they only run through scripts/e2e-isolated.ps1 (its
// own server on the throw-away pharmacare_test, E2E_ISOLATED=1, random passwords). scripts/e2e-stock-fixture.php
// (unchanged) adds an expired and a depleted batch to the first medicine. Other specs share the database, so every report
// is narrowed by this run's id. No password is written here: they come from the environment.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

const run = Date.now().toString(36).toUpperCase();
const names = {
  branch: `E2E RepBranch ${run}`,
  category: `E2E RepCat ${run}`,
  // Medicine 1: 5 units by Opening Stock (reorder level 10, Low Stock) plus an expired and a depleted batch; 2 to 9: none.
  medicine: number => `E2E RepMed ${run} ${number}`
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
const rows = page => page.locator('.reports-page table tbody tr');
const row = (page, text) => page.locator('.reports-page table tbody tr', { hasText: text });
const card = (page, label) => page.locator('.report-summary .stat-card', { has: page.locator('.stat-label', { hasText: new RegExp(`^${label}$`) }) }).locator('.stat-value');
const noSidewaysScroll = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

async function searchFor(page, term) {
  await page.locator('#reportSearch').fill(term);
  await Promise.all([page.waitForNavigation(), page.locator('#reportSearch').press('Enter')]);
}

test.describe('Reports (L17A)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: a second branch, nine medicines by CSV import, one with low, expiring, expired and depleted stock', async ({ page }) => {
    await signIn(page, 'admin', '/branches');
    await page.locator('.page-header-actions [data-modal-open="branch-add"]').click();
    await page.locator('#branch-add-name').fill(names.branch);
    await page.locator('#branch-add-code').fill(`R${run}`.slice(0, 20));
    await page.locator('#branch-add-phone').fill('+256 700 111222');
    await page.locator('#branch-add-address').fill('1 Report Road');
    await page.locator('#branch-add button[type="submit"]').click();
    await expect(toast(page, 'Branch added successfully.')).toBeVisible();

    await page.goto('/categories');
    await page.locator('.page-header-actions [data-modal-open="category-add"]').click();
    await page.locator('#category-add-name').fill(names.category);
    await page.locator('#category-add button[type="submit"]').click();
    await expect(toast(page, 'Category added successfully.')).toBeVisible();

    await page.goto('/medicines');
    const header = 'name,generic_name,category_name,dosage_form,strength,unit,selling_price,reorder_level,description,status\r\n';
    const lines = [1, 2, 3, 4, 5, 6, 7, 8, 9].map(number => `"${names.medicine(number)}",,"${names.category}",Tablet,500 mg,Pack,2500,10,,Active\r\n`).join('');
    await page.locator('[data-csv-open]').click();
    await page.locator('#csvImportFile').setInputFiles({ name: 'medicines.csv', mimeType: 'text/csv', buffer: Buffer.from(header + lines, 'utf8') });
    await expect(page.locator('#csv-import [data-csv-result]')).toContainText('9 total · 9 valid · 0 invalid');
    await page.locator('#csv-import [data-csv-import-button]').click();
    await expect(toast(page, '9 medicines imported; 0 invalid rows skipped.')).toBeVisible();

    await page.goto(`/stock?search=${encodeURIComponent(names.medicine(1))}`);
    await page.locator('.stock-table tbody tr', { hasText: names.medicine(1) }).locator('a[aria-label^="View stock details"]').click();
    await page.locator('.page-header-actions [data-modal-open="stock-opening"]').click();
    await page.locator('#stock-opening-batch_number').fill(`SOON-${run}`);
    await page.locator('#stock-opening-quantity').fill('5');
    await page.locator('#stock-opening-expiry_date').fill(soon);
    await page.locator('#stock-opening-unit_cost').fill('1500');
    await page.locator('#stock-opening button[type="submit"]').click();
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, `Opening stock recorded: batch SOON-${run}`)).toBeVisible();

    execFileSync('php', ['scripts/e2e-stock-fixture.php', names.medicine(1), run], { stdio: 'pipe' });
  });

  test('the administrator opens Reports from the sidebar, searches, pages, filters and opens Stock Details from a row', async ({ page }) => {
    await signIn(page, 'admin');
    await page.locator('#appSidebar a[title="Reports"]').click();
    await expect(page).toHaveURL(/\/reports\/inventory$/);
    await expect(page).toHaveTitle(/^Reports \| /);
    await expect(page.locator('.reports-heading h1')).toHaveText('Inventory Report');
    await expect(page.locator('#appSidebar a[title="Reports"]')).toHaveClass(/active/);
    await expect(page.locator('.report-summary .stat-label')).toHaveText(['Physical Units', 'Saleable Units', 'Low Stock', 'Out of Stock']);

    await searchFor(page, run);
    await expect(page.locator('.report-table-heading > span')).toHaveText('9 results');
    await expect(rows(page)).toHaveCount(8);
    await expect(row(page, names.medicine(1)).locator('td')).toHaveText([names.medicine(1) + '500 mg', names.category, '10', '5', '10', 'Low Stock', /\d{2} \w{3} \d{4}/, 'View']);
    await expect(row(page, names.medicine(2)).locator('td').nth(5)).toHaveText('Out of Stock');

    await Promise.all([page.waitForNavigation(), page.locator('.table-footer a', { hasText: '2' }).first().click()]);
    await expect(page).toHaveURL(/page=2/);
    await expect(page).toHaveURL(new RegExp(`search=${run}`));
    await expect(rows(page)).toHaveCount(1);

    await Promise.all([page.waitForNavigation(), page.locator('#reportStatus').selectOption('Low Stock')]);
    await expect(rows(page)).toHaveCount(1);
    await expect(rows(page).first()).toContainText(names.medicine(1));

    await row(page, names.medicine(1)).locator('a', { hasText: 'View' }).click();
    await expect(page.locator('h1')).toHaveText(`${names.medicine(1)} — Stock Details`);
  });

  test('the administrator switches tabs: Low Stock (Out of Stock first) and Expiry (Expired first); L17B items say not available', async ({ page }) => {
    await signIn(page, 'admin', '/reports/inventory');
    await page.locator('.report-tab', { hasText: 'Low Stock Report' }).click();
    await expect(page).toHaveURL(/\/reports\/low-stock$/);
    await expect(page.locator('.report-summary .stat-label')).toHaveText(['Low Stock', 'Out of Stock', 'Affected Branches', 'Calculation']);
    await expect(card(page, 'Calculation')).toHaveText('Shared');
    await searchFor(page, run);
    await expect(page.locator('.report-table-heading > span')).toHaveText('9 results');
    await expect(rows(page).first().locator('td').nth(4)).toHaveText('Out of Stock');
    await Promise.all([page.waitForNavigation(), page.locator('.table-footer a', { hasText: '2' }).first().click()]);
    await expect(rows(page)).toHaveCount(1);
    await expect(rows(page).first().locator('td')).toHaveText([names.medicine(1), names.category, '5', '10', 'Low Stock', /\d{2} \w{3} \d{4}/]);

    await page.locator('.report-tab', { hasText: 'Expiry Report' }).click();
    await expect(page).toHaveURL(/\/reports\/expiry$/);
    await searchFor(page, run);
    await expect(rows(page)).toHaveCount(2);                              // the depleted batch is not an alert
    await expect(rows(page).nth(0).locator('td')).toHaveText([names.medicine(1), `EXP-${run}`, '5', /\d{2} \w{3} \d{4}/, 'Expired 1 day ago', 'Expired']);
    await expect(rows(page).nth(1).locator('td').nth(1)).toHaveText(`SOON-${run}`);
    await expect(rows(page).nth(1).locator('td').nth(4)).toHaveText(/^Expires in (9|10) days$/);   // soon is a UTC date; Kampala is UTC+3
    await expect(rows(page).nth(1).locator('td').nth(5)).toHaveText('Expiring Soon');

    // aria-disabled="true" (approved, D26) makes Playwright wait for the button to be enabled; a person's click still
    // reaches it and the shell shows the toast, so these two clicks skip that wait (force) and check the toast.
    await page.locator('.report-tab', { hasText: 'Overview' }).click({ force: true });
    await expect(toast(page, 'Overview is not available yet.')).toBeVisible();
    await page.locator('.report-toolbar [data-unavailable="Export CSV"]').click({ force: true });
    await expect(toast(page, 'Export CSV is not available yet.')).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`/reports/expiry\\?.*search=${run}`));   // neither click navigated
  });

  test('All Branches adds the Branch column, keeps the top bar branch, and prints only the report', async ({ page }) => {
    await signIn(page, 'admin', `/reports/inventory?search=${run}`);
    const topBranch = await page.locator('#activeBranch').inputValue();

    await Promise.all([page.waitForNavigation(), page.locator('#reportScope').selectOption('all')]);
    await expect(page).toHaveURL(/scope=all/);
    await expect(page.locator('.reports-page table thead th').first()).toHaveText('Branch');
    await expect(page.locator('.report-meta')).toContainText('Scope: All Branches');
    await searchFor(page, run);
    await expect(page).toHaveURL(/scope=all/);
    await expect(page.locator('#activeBranch')).toHaveValue(topBranch);

    // One medicine: one row per branch of the organization (branches.spec adds a few, so at most 8 here). View only on
    // the active branch's row; another branch's row is "Branch-aware".
    await searchFor(page, names.medicine(2));
    const branchRow = name => rows(page).filter({ has: page.locator('td.report-branch', { hasText: new RegExp(`^${name}$`) }) });
    await expect(branchRow('Main Branch')).toHaveCount(1);
    await expect(branchRow('Main Branch').locator('td.table-actions')).toHaveText('View');
    await expect(branchRow(names.branch)).toHaveCount(1);
    await expect(branchRow(names.branch).locator('td.table-actions')).toHaveText('Branch-aware');
    await expect(branchRow(names.branch).locator('.badge-status')).toHaveText('Out of Stock');

    // The tabs keep the scope.
    await page.locator('.report-tab', { hasText: 'Low Stock Report' }).click();
    await expect(page).toHaveURL(/\/reports\/low-stock\?scope=all$/);
    await expect(page.locator('#reportScope')).toHaveValue('all');

    // Print Report calls window.print(); the print view hides the shell, the toolbar and the tabs.
    await page.evaluate(() => { window.printed = 0; window.print = () => { window.printed += 1; }; });
    await page.locator('[data-report-action="print"]').click();
    expect(await page.evaluate(() => window.printed)).toBe(1);
    await page.emulateMedia({ media: 'print' });
    await expect(page.locator('.app-sidebar')).toBeHidden();
    await expect(page.locator('.report-toolbar')).toBeHidden();
    await expect(page.locator('.report-tabs')).toBeHidden();
    await expect(page.locator('.report-print-header')).toBeVisible();
    await expect(page.locator('.report-print-footer')).toBeVisible();
    await page.emulateMedia({ media: 'screen' });
    await expect(page.locator('.report-print-footer')).toBeHidden();
  });

  test('the pharmacist sees the frozen disabled assigned-branch scope; scope=all changes nothing', async ({ page }) => {
    await signIn(page, 'pharmacist');
    await page.locator('#appSidebar a[title="Reports"]').click();
    await expect(page).toHaveURL(/\/reports\/inventory$/);
    await expect(page.locator('#reportScope')).toBeDisabled();
    await expect(page.locator('#reportScope option')).toHaveText([/^Assigned Branch \(.+\)$/]);

    await page.goto(`/reports/inventory?scope=all&search=${run}`);
    await expect(page.locator('.reports-page table thead th').first()).toHaveText('Medicine');
    await expect(rows(page)).toHaveCount(8);
    await expect(page.locator('.report-meta')).not.toContainText('All Branches');
  });

  test('the cashier has no Reports item and gets Access Denied', async ({ page }) => {
    await signIn(page, 'cashier');
    await expect(page.locator('#appSidebar .nav-link-label', { hasText: /^Reports$/ })).toHaveCount(0);
    for (const path of ['/reports', '/reports/inventory', '/reports/low-stock', '/reports/expiry']) {
      expect((await page.request.get(path)).status()).toBe(403);
    }
    await page.goto('/reports/inventory');
    await expect(page.locator('body')).toContainText('Access denied');
  });

  test('at phone width the page does not scroll sideways; only the table scrolls inside its card', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'admin', `/reports/inventory?search=${run}`);
    expect(await noSidewaysScroll(page)).toBe(true);
    await expect(page.locator('.report-toolbar-actions .btn')).toHaveCount(4);
    for (const button of await page.locator('.report-toolbar-actions .btn').all()) {
      await expect(button).toBeVisible();
    }
    await expect(card(page, 'Physical Units')).toBeVisible();
    const responsive = page.locator('.reports-page .table-responsive');
    expect(await responsive.evaluate(element => element.scrollWidth > element.clientWidth)).toBe(true);

    await page.goto(`/reports/expiry?scope=all&search=${run}`);
    expect(await noSidewaysScroll(page)).toBe(true);
  });
});
