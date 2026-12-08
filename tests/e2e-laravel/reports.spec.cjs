const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');

// L17A: the Reports shell and the Inventory, Low Stock and Expiry reports (L17B, below: the Overview, the periods and the
// Sales, Purchases and Stock Movement reports). These specs CREATE records (a branch, a category, ten medicines, Opening
// Stock batches, a supplier, a Draft purchase, ten sales and a cancellation), so they only run through scripts/e2e-isolated.ps1 (its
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
    await openModal(page, page.locator('.page-header-actions [data-modal-open="branch-add"]'), '#branch-add');
    await page.locator('#branch-add-name').fill(names.branch);
    await page.locator('#branch-add-code').fill(`R${run}`.slice(0, 20));
    await page.locator('#branch-add-phone').fill('+256 700 111222');
    await page.locator('#branch-add-address').fill('1 Report Road');
    await page.locator('#branch-add button[type="submit"]').click();
    await expect(toast(page, 'Branch added successfully.')).toBeVisible();

    await page.goto('/categories');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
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
    await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
    await page.locator('#stock-opening-batch_number').fill(`SOON-${run}`);
    await page.locator('#stock-opening-quantity').fill('5');
    await page.locator('#stock-opening-expiry_date').fill(soon);
    await page.locator('#stock-opening-unit_cost').fill('1500');
    await page.locator('#stock-opening button[type="submit"]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, `Opening stock recorded: batch SOON-${run}`)).toBeVisible();

    execFileSync('php', ['scripts/e2e-stock-fixture.php', names.medicine(1), run], { stdio: 'pipe' });
  });

  test('the administrator opens Reports from the sidebar (the Overview, L17B) and the Inventory report from its grid, searches, pages, filters and opens Stock Details', async ({ page }) => {
    await signIn(page, 'admin');
    await page.locator('#appSidebar a[title="Reports"]').click();
    await expect(page).toHaveURL(/\/reports$/);
    await page.locator('.report-card-link', { hasText: 'Inventory Report' }).click();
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

  test('the administrator switches tabs: Low Stock (Out of Stock first) and Expiry (Expired first); Export CSV keeps the filters; the Overview tab opens', async ({ page }) => {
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

    // L17C: Export CSV is a link to this report's export with the search on screen (the downloads are checked in the L17B
    // part below).
    await expect(page.locator('.report-toolbar [data-report-export]')).toHaveAttribute('href', new RegExp(`/reports/expiry/export\\?(.+&)?search=${run}(&|$)`));

    // L17B: the Overview tab is a link (the tabs keep the scope and the period, not the search).
    await page.locator('.report-tab', { hasText: 'Overview' }).click();
    await expect(page).toHaveURL(/\/reports$/);
    await expect(page.locator('.reports-heading h1')).toHaveText('Reports');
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
    await expect(page).toHaveURL(/\/reports$/);   // the Overview (L17B)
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
    for (const path of ['/reports', '/reports/sales', '/reports/inventory', '/reports/purchases', '/reports/low-stock', '/reports/expiry', '/reports/movements']) {
      expect((await page.request.get(path)).status()).toBe(403);
    }
    for (const path of ['/reports', '/reports/sales', '/reports/inventory']) {
      await page.goto(path);
      await expect(page.locator('body')).toContainText('Access denied');
    }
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

// L17B: the Overview, the periods and the Sales, Purchases and Stock Movement reports. They use their own id (`period`,
// never containing `run`), so the L17A searches above keep their counts. Created in Main Branch today: a medicine with
// Opening Stock, a supplier and one DRAFT purchase, ten sales through scripts/e2e-sales-fixture.php (nine Cash, one
// Mobile Money, by the Administrator), one of them cancelled through the UI. The specs that sort after this one search for
// their own records (checked in the L17B report).
const period = Math.random().toString(36).slice(2, 8).toUpperCase();
const periodNames = {
  medicine: `E2E PeriodMed ${period}`,
  supplier: `E2E PeriodSup ${period}`
};
const nextYear = new Date().getFullYear() + 1;
const periodSales = (count, payment = 'Cash') => execFileSync('php', ['scripts/e2e-sales-fixture.php', periodNames.medicine, String(count), 'admin@jocina.test', payment], { encoding: 'utf8' })
  .trim().split(/\r?\n/);
const resultCount = async page => Number((await page.locator('.report-table-heading > span').innerText()).match(/^(\d+) results?$/)[1]);

async function choose(page, selector, value) {
  await Promise.all([page.waitForNavigation(), page.locator(selector).selectOption(value)]);
}

// A CSV file's rows (L17C): quoted fields with doubled quotes, "\r\n" line endings, the BOM checked and removed.
function parseCsv(text) {
  const rows = [];
  let cells = [], cell = '', quoted = false;
  for (let i = 0; i < text.length; i += 1) {
    const char = text[i];
    if (quoted) {
      if (char === '"' && text[i + 1] === '"') { cell += '"'; i += 1; } else if (char === '"') quoted = false; else cell += char;
    } else if (char === '"') quoted = true;
    else if (char === ',') { cells.push(cell); cell = ''; } else if (char === '\r' && text[i + 1] === '\n') { cells.push(cell); rows.push(cells); cells = []; cell = ''; i += 1; } else cell += char;
  }
  return rows;
}

// Clicks Export CSV, waits for the download and saves it in this test's output folder (git ignores it).
async function exportCsv(page, saveAs) {
  const [download] = await Promise.all([page.waitForEvent('download'), page.locator('.report-toolbar [data-report-export]').click()]);
  const path = test.info().outputPath(saveAs);
  await download.saveAs(path);
  const text = fs.readFileSync(path, 'utf8');
  return { name: download.suggestedFilename(), bom: text.charCodeAt(0) === 0xFEFF, rows: parseCsv(text.replace(/^﻿/, '')) };
}

async function chooseDate(page, selector, value) {
  await Promise.all([page.waitForNavigation(), page.locator(selector).fill(value)]);   // fill() fires change: the form submits
}

let cashReferences = [];
let mobileReference = '';
let cancelledReference = '';

test.describe('Reports (L17B)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    // L17C: Chromium reports the click on Export CSV as a failed request (net::ERR_ABORTED) because the navigation turns
    // into a download instead of a page; that one case is expected. Every other failed request is still a problem.
    page.on('requestfailed', request => {
      const download = /\/reports\/[a-z-]+\/export(\?|$)/.test(new URL(request.url()).pathname + new URL(request.url()).search) && request.failure()?.errorText === 'net::ERR_ABORTED';
      if (!download) problems.push(`${request.url()} failed`);
    });
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: a medicine with Opening Stock, a Draft purchase, ten sales and one cancelled through the UI', async ({ page }) => {
    await signIn(page, 'admin', '/medicines/create');
    await page.locator('#name').fill(periodNames.medicine);
    await page.locator('#medicine_category_id').selectOption({ label: names.category });
    await page.locator('#dosage_form').selectOption('Tablet');
    await page.locator('#strength').fill('500 mg');
    await page.locator('#unit').selectOption('Pack');
    await page.locator('#selling_price').fill('2500');
    await page.locator('#reorder_level').fill('5');
    await page.locator('form button[type="submit"]').click();
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();

    await page.goto(`/stock?search=${encodeURIComponent(periodNames.medicine)}`);
    await page.locator('.stock-table tbody tr', { hasText: periodNames.medicine }).locator('a[aria-label^="View stock details"]').click();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
    await page.locator('#stock-opening-batch_number').fill(`PER-${period}`);
    await page.locator('#stock-opening-quantity').fill('50');
    await page.locator('#stock-opening-expiry_date').fill(`${nextYear}-10-01`);
    await page.locator('#stock-opening-unit_cost').fill('1000');
    await page.locator('#stock-opening button[type="submit"]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, `Opening stock recorded: batch PER-${period}`)).toBeVisible();

    await page.goto('/suppliers');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="supplier-add"]'), '#supplier-add');
    await page.locator('#supplier-add-name').fill(periodNames.supplier);
    await page.locator('#supplier-add button[type="submit"]').click();
    await expect(toast(page, 'Supplier added successfully.')).toBeVisible();
    await page.goto('/purchases/create');
    await page.locator('#supplier_id').selectOption({ label: periodNames.supplier });
    await page.locator('#supplier_invoice_number').fill(`INV-${period}`);
    const item = page.locator('#purchaseItems tr[data-purchase-item]').first();
    await item.locator('select').selectOption({ label: `${periodNames.medicine} · 500 mg` });
    await item.locator('input[name$="[quantity]"]').fill('5');
    await item.locator('input[name$="[unit_cost]"]').fill('1000');
    await page.locator('#purchaseForm button[type="submit"]').click();
    await expect(toast(page, 'Draft purchase created successfully.')).toBeVisible();

    cashReferences = periodSales(9);
    [mobileReference] = periodSales(1, 'Mobile Money');
    expect(cashReferences).toHaveLength(9);
    cancelledReference = cashReferences[0];

    await page.goto(`/sales?search=${cancelledReference}`);
    await page.locator('.sales-list-table tbody tr', { hasText: cancelledReference }).locator('a', { hasText: 'View' }).click();
    await page.locator('.sale-detail-actions').getByRole('button', { name: 'Cancel Sale' }).click();
    await page.locator('#sale-cancel-reason').selectOption('Duplicate sale');
    await page.locator('#sale-cancel button[type="submit"]').click();
    await expect(toast(page, 'Sale cancelled. Stock returned to its batches.')).toBeVisible();
  });

  test('the Overview from the sidebar: four cards, no Search, Export or Print; each report from its grid and back with Reports Overview', async ({ page }) => {
    await signIn(page, 'admin');
    await page.locator('#appSidebar a[title="Reports"]').click();
    await expect(page).toHaveURL(/\/reports$/);
    await expect(page.locator('.reports-heading h1')).toHaveText('Reports');
    await expect(page.locator('#appSidebar a[title="Reports"]')).toHaveClass(/active/);
    await expect(page.locator('.report-summary .stat-label')).toHaveText(['Sales Revenue', 'Purchases', 'Low Stock', 'Expiry Alerts']);
    await expect(page.locator('#reportSearch')).toHaveCount(0);
    await expect(page.locator('[data-report-export], [data-report-action="print"]')).toHaveCount(0);
    await expect(page.locator('#reportPeriod')).toHaveValue('last30');
    await expect(page.locator('.report-overview-note')).toContainText('Reports are analytical views only.');

    const reports = [
      ['Sales Report', /\/reports\/sales$/], ['Inventory Report', /\/reports\/inventory$/], ['Purchases Report', /\/reports\/purchases$/],
      ['Low Stock Report', /\/reports\/low-stock$/], ['Expiry Report', /\/reports\/expiry$/], ['Stock Movement Report', /\/reports\/movements$/]
    ];
    await expect(page.locator('.report-card-link strong')).toHaveText(reports.map(([label]) => label));
    for (const [label, url] of reports) {
      await page.locator('.report-card-link', { hasText: label }).click();
      await expect(page).toHaveURL(url);
      await expect(page.locator('.reports-heading h1')).toHaveText(label);
      await page.locator('.reports-heading a', { hasText: 'Reports Overview' }).click();
      await expect(page).toHaveURL(/\/reports$/);
    }

    // The period follows the Overview's links.
    await choose(page, '#reportPeriod', 'today');
    await expect(page.locator('.report-card-link', { hasText: 'Sales Report' })).toHaveAttribute('href', /\/reports\/sales\?period=today$/);
  });

  test('the Sales report: a preset, paging that keeps the period, the custom range and its message, a cancelled sale, View to Sale Details', async ({ page }) => {
    await signIn(page, 'admin', '/reports/sales');
    await expect(page.locator('.report-summary .stat-label')).toHaveText(['Sales Revenue', 'Completed Transactions', 'Average Sale Value', 'Mobile Money']);
    await choose(page, '#reportPeriod', 'today');
    await expect(page).toHaveURL(/period=today/);
    await expect(page.locator('.report-meta')).toContainText('Period: Today');

    const total = await resultCount(page);
    expect(total).toBeGreaterThanOrEqual(10);   // this spec's ten sales; other specs may have sold today too
    await expect(rows(page)).toHaveCount(8);
    await Promise.all([page.waitForNavigation(), page.locator('.table-footer a', { hasText: '2' }).first().click()]);
    await expect(page).toHaveURL(/period=today/);
    await expect(page).toHaveURL(/page=2/);
    await expect(rows(page)).toHaveCount(Math.min(8, total - 8));

    // Custom Range shows the two dates; a start after the end is refused with the frozen message, no rows, zero cards.
    await choose(page, '#reportPeriod', 'custom');
    await expect(page.locator('#reportFrom')).toBeVisible();
    await expect(page.locator('#reportTo')).toBeVisible();
    const today = await page.locator('#reportFrom').getAttribute('max');
    await chooseDate(page, '#reportFrom', today);
    await chooseDate(page, '#reportTo', '2020-01-01');
    await expect(page.locator('.report-validation')).toHaveText('Start date cannot be after end date.');
    await expect(page.locator('.reports-page table')).toContainText('No sales found for the selected period and scope.');
    await expect(card(page, 'Sales Revenue')).toHaveText('UGX 0');

    // A cancelled sale keeps its original total and its own badge.
    await page.goto(`/reports/sales?period=today&search=${cancelledReference}`);
    await expect(rows(page)).toHaveCount(1);
    await expect(rows(page).first().locator('td').nth(5)).toHaveText('UGX 2,500');
    await expect(rows(page).first().locator('.badge-status')).toHaveText('Cancelled');

    await searchFor(page, mobileReference);
    await expect(rows(page).first().locator('td').nth(4)).toHaveText('Mobile Money');
    await rows(page).first().locator('a', { hasText: 'View' }).click();
    await expect(page.locator('h1')).toHaveText('Sale Details');
    await expect(page.locator('.sale-detail-reference')).toHaveText(mobileReference);
  });

  test('All Branches on the Sales report: the Branch column, the top-bar branch unchanged, the tabs keep scope and period', async ({ page }) => {
    await signIn(page, 'admin', '/reports/sales?period=today');
    const topBranch = await page.locator('#activeBranch').inputValue();
    await choose(page, '#reportScope', 'all');
    await expect(page).toHaveURL(/scope=all/);
    await expect(page).toHaveURL(/period=today/);
    await expect(page.locator('.reports-page table thead th').nth(2)).toHaveText('Branch');
    await searchFor(page, mobileReference);
    await expect(rows(page)).toHaveCount(1);
    await expect(rows(page).first().locator('td.report-branch')).toHaveText('Main Branch');
    await expect(rows(page).first().locator('a', { hasText: 'View' })).toHaveCount(1);
    await expect(page.locator('#activeBranch')).toHaveValue(topBranch);

    await page.locator('.report-tab', { hasText: 'Stock Movement Report' }).click();
    await expect(page).toHaveURL(/\/reports\/movements\?scope=all&period=today$/);
    await expect(page.locator('.reports-page table thead th').nth(1)).toHaveText('Branch');
  });

  test('the Purchases report shows the Draft purchase; the Stock Movement report shows the ledger with In / Out', async ({ page }) => {
    await signIn(page, 'admin', '/reports/purchases?period=today');
    await searchFor(page, `INV-${period}`);
    await expect(rows(page)).toHaveCount(1);
    await expect(rows(page).first().locator('td')).toHaveText([/^PUR-\d{4}-\d{6}$/, `INV-${period}`, /\d{2} \w{3} \d{4}/, periodNames.supplier, 'Draft', 'UGX 5,000', /.+/, 'View']);
    await expect(rows(page).first().locator('.badge-status')).toHaveClass(/info/);

    await page.goto('/reports/movements?period=today');
    await searchFor(page, periodNames.medicine);
    // Opening Stock (Adjustment In), ten sales and the cancellation.
    await expect(page.locator('.report-table-heading > span')).toHaveText('12 results');
    await choose(page, '#reportMovement', 'SALE_CANCELLED');
    await expect(rows(page)).toHaveCount(1);
    await expect(rows(page).first().locator('td')).toHaveText([/\d{2} \w{3} \d{4} \d{1,2}:\d{2} [AP]M/, periodNames.medicine, `PER-${period}`, 'Sale Cancelled', 'In', '1', cancelledReference, /.+/]);
    await choose(page, '#reportMovement', 'SALE');
    await expect(page.locator('.report-table-heading > span')).toHaveText('10 results');
    await expect(rows(page).first().locator('.badge-status')).toHaveText('Out');
    await expect(page.locator('#reportMovement option')).toHaveCount(8);   // All Movement Types and the seven types
  });

  test('the pharmacist: the disabled scope, all seven tabs, its branch\'s figures', async ({ page }) => {
    await signIn(page, 'pharmacist', '/reports?period=today');
    await expect(page.locator('#reportScope')).toBeDisabled();
    await expect(page.locator('.report-tab')).toHaveText(['Overview', 'Sales Report', 'Inventory Report', 'Purchases Report', 'Low Stock Report', 'Expiry Report', 'Stock Movement Report']);
    const revenue = await card(page, 'Sales Revenue').innerText();
    await page.locator('.report-card-link', { hasText: 'Sales Report' }).click();
    await expect(page).toHaveURL(/\/reports\/sales\?period=today$/);
    await expect(card(page, 'Sales Revenue')).toHaveText(revenue);
    await searchFor(page, mobileReference);
    await expect(rows(page)).toHaveCount(1);   // the Administrator's sale: the Pharmacist sees every seller of its branch
  });

  // L17C: Export CSV downloads every row of the report on screen (the file is written to this test's output folder, which
  // git ignores). The specs that sort after this one are not affected: an export writes nothing.
  test('the administrator exports the Sales report: the file name, the BOM, the header row, every row of the page count, the success toast; then All Branches', async ({ page }) => {
    await signIn(page, 'admin', '/reports/sales?period=today');
    const total = await resultCount(page);
    expect(total).toBeGreaterThanOrEqual(10);   // more than one page: the file holds every page

    let file = await exportCsv(page, 'sales-current.csv');
    expect(file.name).toMatch(/^sales-current-branch-today-\d{4}-\d{2}-\d{2}\.csv$/);
    expect(file.bom).toBe(true);
    expect(file.rows[0]).toEqual(['Branch', 'Sale Reference', 'Date / Time', 'Customer', 'Processed By', 'Payment', 'Total', 'Status']);
    expect(file.rows).toHaveLength(total + 1);
    expect(new Set(file.rows.slice(1).map(cells => cells[0]))).toEqual(new Set(['Main Branch']));   // one branch: the current one
    expect(file.rows.map(cells => cells[1])).toEqual(expect.arrayContaining([mobileReference, cancelledReference]));
    const cancelled = file.rows.find(cells => cells[1] === cancelledReference);
    expect(cancelled.slice(5)).toEqual(['Cash', '2500.00', 'Cancelled']);   // plain money, the original total
    expect(cancelled[2]).toMatch(/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/);
    await expect(toast(page, 'Filtered report CSV prepared.')).toBeVisible();

    await choose(page, '#reportScope', 'all');
    const allTotal = await resultCount(page);
    file = await exportCsv(page, 'sales-all.csv');
    expect(file.name).toMatch(/^sales-all-branches-today-\d{4}-\d{2}-\d{2}\.csv$/);
    expect(file.rows).toHaveLength(allTotal + 1);
    expect(file.rows.slice(1).every(cells => cells[0] !== '')).toBe(true);   // the Branch column is filled on every row
    expect(file.rows.find(cells => cells[1] === mobileReference)[0]).toBe('Main Branch');
  });

  test('a filter with no rows: Export CSV shows the warning toast and downloads nothing', async ({ page }) => {
    await signIn(page, 'admin', `/reports/sales?period=today&search=NO-ROWS-${period}`);
    await expect(page.locator('.report-table-heading > span')).toHaveText('0 results');
    let downloads = 0;
    page.on('download', () => { downloads += 1; });

    await page.locator('.report-toolbar [data-report-export]').click();

    await expect(toast(page, 'There are no filtered report rows to export.')).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`/reports/sales\\?period=today&search=NO-ROWS-${period}$`));
    expect(downloads).toBe(0);
  });

  test('the pharmacist exports the Inventory report of its branch; scope=all changes nothing', async ({ page }) => {
    await signIn(page, 'pharmacist', `/reports/inventory?scope=all&search=${run}`);
    await expect(page.locator('.report-table-heading > span')).toHaveText('9 results');

    const file = await exportCsv(page, 'inventory-pharmacist.csv');

    expect(file.name).toMatch(/^inventory-current-branch-\d{4}-\d{2}-\d{2}\.csv$/);
    expect(file.rows[0]).toEqual(['Branch', 'Medicine', 'Strength', 'Category', 'Physical', 'Saleable', 'Reorder Level', 'Status', 'Nearest Valid Expiry']);
    expect(file.rows).toHaveLength(10);
    expect(new Set(file.rows.slice(1).map(cells => cells[0]))).toEqual(new Set(['Main Branch']));
    expect(file.rows.find(cells => cells[1] === names.medicine(1)).slice(1, 8)).toEqual([names.medicine(1), '500 mg', names.category, '10', '5', '10', 'Low Stock']);
    await expect(toast(page, 'Filtered report CSV prepared.')).toBeVisible();
  });

  test('the cashier gets Access Denied on an export address', async ({ page }) => {
    await signIn(page, 'cashier');
    expect((await page.request.get('/reports/sales/export')).status()).toBe(403);
    await page.goto('/reports/inventory/export');
    await expect(page.locator('body')).toContainText('Access denied');
  });

  test('phone width: the Sales report with Custom Range open and the Overview do not scroll sideways', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'admin', '/reports/sales?period=custom');
    await expect(page.locator('#reportFrom')).toBeVisible();
    expect(await noSidewaysScroll(page)).toBe(true);
    for (const button of await page.locator('.report-toolbar-actions .btn').all()) {
      await expect(button).toBeVisible();
    }

    await page.goto('/reports');
    expect(await noSidewaysScroll(page)).toBe(true);
    // The lone Reset keeps the frozen full width.
    const widths = await page.evaluate(() => [document.querySelector('.report-toolbar-actions').getBoundingClientRect().width, document.querySelector('.report-toolbar-actions .btn').getBoundingClientRect().width]);
    expect(Math.abs(widths[1] - widths[0])).toBeLessThan(1);
  });
});
