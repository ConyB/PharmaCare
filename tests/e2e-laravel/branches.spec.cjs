const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// These specs CREATE and CHANGE branches, and a branch can never be deleted, so they only run through
// scripts/e2e-isolated.ps1: it starts its own server on the throw-away pharmacare_test database, sets
// E2E_ISOLATED=1 and random passwords, and refuses to run against anything else. Without that they are skipped.
const identity = process.env.E2E_ADMIN_IDENTITY || 'admin@jocina.test';
const password = process.env.E2E_ADMIN_PASSWORD;
const isolated = process.env.E2E_ISOLATED === '1';

// Names are unique per run so repeated runs on the same database never collide. The closing `x` keeps a search
// for "...-1x" from also finding "...-12x" (a search is a "contains" match; -RepeatEach keeps counting).
const run = Date.now().toString(36).toUpperCase();
let counter = 0;
const uniqueBranch = () => {
  counter += 1;
  return { name: `E2E Branch ${run}-${counter}x`, code: `E${run}${counter}` };
};

async function signIn(page) {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(identity);
  await page.locator('#loginPassword').fill(password);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  await page.goto('/branches');
  await expect(page.locator('.page-header h1')).toHaveText('Branches');
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const addModal = page => page.locator('#branch-add');
const editModal = page => page.locator('#branch-edit');
const detailsModal = page => page.locator('#branch-details');
const rowFor = (page, name) => page.locator('tbody tr', { hasText: name });

async function showOnly(page, name) {
  await page.goto(`/branches?search=${encodeURIComponent(name)}`);
  await expect(rowFor(page, name)).toHaveCount(1);
}

async function addBranch(page, { name, code, phone = '+256 700 111222', address = '1 Test Road' }, { main = false } = {}) {
  await openModal(page, page.locator('.page-header-actions [data-modal-open="branch-add"]'), '#branch-add');
  await page.locator('#branch-add-name').fill(name);
  await page.locator('#branch-add-code').fill(code);
  await page.locator('#branch-add-phone').fill(phone);
  await page.locator('#branch-add-address').fill(address);
  if (main) await page.locator('#branch-add-is_main').check();
  await addModal(page).locator('button[type="submit"]').click();
}

test.describe('Branches', () => {
  test.skip(!password || !isolated, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
    await signIn(page);
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('the page shows the frozen layout with the main branch first', async ({ page }) => {
    await expect(page).toHaveTitle(/^Branches \| .+/);
    await expect(page.locator('.breadcrumbs')).toContainText('Administration');
    await expect(page.locator('th', { hasText: 'Contact' })).toBeVisible();
    await expect(page.locator('tbody tr').first()).toContainText('Main Branch');
    await expect(page.locator('tbody tr').first().locator('.badge-status.info')).toHaveText('Main Branch');
    await expect(page.locator('.table-footer')).toContainText(/Showing 1.\d of \d+ branches/);
    await expect(page.locator('#appSidebar .nav-link-item.active .nav-link-label')).toHaveText('Branches');
    await expect(page.locator('label[for="filterSearch"]')).toHaveText('Search branches');
  });

  test('adding a branch shows the toast and the row, with a disabled Status and an unticked main box', async ({ page }) => {
    const branch = uniqueBranch();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="branch-add"]'), '#branch-add');
    await expect(page.locator('#branch-add-status')).toBeDisabled();
    await expect(page.locator('#branch-add-status')).toHaveValue('Active');
    await expect(page.locator('#branch-add-is_main')).not.toBeChecked();
    await expect(page.locator('#branch-add-is_main')).toBeEnabled();
    await page.locator('#branch-add .btn-close').click();
    await expect(addModal(page)).toBeHidden();

    await addBranch(page, branch);
    await expect(toast(page, 'Branch added successfully.')).toBeVisible();

    await showOnly(page, branch.name);
    await expect(rowFor(page, branch.name)).toContainText(branch.code);
    await expect(rowFor(page, branch.name).locator('.badge-status.neutral, .badge-status.success')).toHaveText('Active');
  });

  test('a failed save reopens the same modal with the error, the typed values and the ticked box; a fresh Add is clean', async ({ page }) => {
    await openModal(page, page.locator('.page-header-actions [data-modal-open="branch-add"]'), '#branch-add');
    await page.locator('#branch-add-phone').fill('0700 555666');
    await page.locator('#branch-add-is_main').check();
    await addModal(page).locator('button[type="submit"]').click();

    await expect(addModal(page)).toBeVisible();
    await expect(addModal(page).locator('.invalid-feedback', { hasText: 'Branch name is required.' })).toBeVisible();
    await expect(page.locator('#branch-add-phone')).toHaveValue('0700 555666');
    await expect(page.locator('#branch-add-is_main')).toBeChecked();
    await expect(page.locator('#branch-add-is_main')).toBeEnabled();
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    await expect(editModal(page).locator('.is-invalid')).toHaveCount(0);

    await modalReady(page, '#branch-add');
    await addModal(page).locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(addModal(page)).toBeHidden();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="branch-add"]'), '#branch-add');
    await expect(page.locator('#branch-add-phone')).toHaveValue('');
    await expect(page.locator('#branch-add-is_main')).not.toBeChecked();
    await expect(addModal(page).locator('.is-invalid')).toHaveCount(0);
  });

  test('Details shows the saved data and its Edit Branch button opens the edit modal for that branch', async ({ page }) => {
    const branch = uniqueBranch();
    await addBranch(page, branch);
    await showOnly(page, branch.name);

    await page.locator(`button[aria-label="View ${branch.name}"]`).click();
    await expect(detailsModal(page)).toBeVisible();
    await expect(detailsModal(page).locator('[data-detail="name"]')).toHaveText(branch.name);
    await expect(detailsModal(page).locator('[data-detail="code"]')).toHaveText(branch.code);
    await expect(detailsModal(page).locator('[data-detail="type"]')).toHaveText('Branch');
    await expect(detailsModal(page).locator('[data-detail="status"]')).toHaveText('Active');
    await expect(detailsModal(page).locator('[data-detail="assigned_users"]')).toHaveText('0');
    await expect(detailsModal(page).locator('[data-detail="created"]')).not.toHaveText('—');

    await modalReady(page, '#branch-details');
    await detailsModal(page).locator('[data-branch-detail-edit]').click();
    await expect(editModal(page)).toBeVisible();
    await expect(page.locator('#branch-edit-name')).toHaveValue(branch.name);
    await expect(page.locator('#branch-edit-code')).toHaveValue(branch.code);
    await expect(page.locator('#branch-edit-status')).toBeDisabled();
    await expect(page.locator('#branch-edit-is_main')).toBeEnabled();
  });

  test('editing saves, and a failed edit of a non-main branch keeps the ticked box and the real status', async ({ page }) => {
    const branch = uniqueBranch();
    await addBranch(page, branch);
    await showOnly(page, branch.name);

    await openModal(page, page.locator(`button[aria-label="Edit ${branch.name}"]`), '#branch-edit');
    await page.locator('#branch-edit-name').fill('');
    await page.locator('#branch-edit-is_main').check();
    await editModal(page).locator('button[type="submit"]').click();

    await expect(editModal(page)).toBeVisible();
    await expect(editModal(page).locator('.invalid-feedback', { hasText: 'Branch name is required.' })).toBeVisible();
    await expect(page.locator('#branch-edit-is_main')).toBeChecked();
    await expect(page.locator('#branch-edit-is_main')).toBeEnabled();
    await expect(page.locator('#branch-edit-status')).toHaveValue('Active');

    await modalReady(page, '#branch-edit');
    await page.locator('#branch-edit-name').fill(`${branch.name} renamed`);
    await page.locator('#branch-edit-is_main').uncheck();
    await editModal(page).locator('button[type="submit"]').click();
    await expect(toast(page, 'Branch updated successfully.')).toBeVisible();
    await showOnly(page, `${branch.name} renamed`);
  });

  test('the main branch box is checked and locked, even after a failed edit', async ({ page }) => {
    await openModal(page, page.locator('tbody tr').first().locator('button[aria-label^="Edit "]'), '#branch-edit');
    await expect(page.locator('#branch-edit-is_main')).toBeChecked();
    await expect(page.locator('#branch-edit-is_main')).toBeDisabled();
    await expect(editModal(page).locator('[data-help-locked]')).toBeVisible();

    await page.locator('#branch-edit-address').fill('');
    await editModal(page).locator('button[type="submit"]').click();
    await expect(editModal(page)).toBeVisible();
    await expect(editModal(page).locator('.invalid-feedback', { hasText: 'Branch address is required.' })).toBeVisible();
    await expect(page.locator('#branch-edit-is_main')).toBeChecked();
    await expect(page.locator('#branch-edit-is_main')).toBeDisabled();
  });

  test('ticking the main box transfers the designation and leaves one main branch', async ({ page }) => {
    const branch = uniqueBranch();
    await addBranch(page, branch);
    await showOnly(page, branch.name);

    await openModal(page, page.locator(`button[aria-label="Edit ${branch.name}"]`), '#branch-edit');
    await page.locator('#branch-edit-is_main').check();
    await editModal(page).locator('button[type="submit"]').click();
    await expect(toast(page, 'Main branch updated successfully.')).toBeVisible();

    await page.goto('/branches');
    await expect(page.locator('tbody tr').first()).toContainText(branch.name);
    await expect(page.locator('tbody .badge-status.info')).toHaveCount(1);

    // Hand the designation back so later specs find the original main branch first. Search for it: once enough
    // branches exist (a long run, -RepeatEach) the seeded one is no longer on the first page.
    await page.goto(`/branches?search=${encodeURIComponent('Main Branch')}`);
    await openModal(page, page.locator('tbody tr', { hasText: 'Main Branch' }).filter({ hasNotText: branch.name }).locator('button[aria-label^="Edit "]'), '#branch-edit');
    // The seeded main branch has no address yet, and an address is required on save.
    await page.locator('#branch-edit-address').fill('1 Main Road');
    await page.locator('#branch-edit-is_main').check();
    await editModal(page).locator('button[type="submit"]').click();
    await expect(toast(page, 'Main branch updated successfully.')).toBeVisible();
    await expect(page.locator('tbody tr').first()).toContainText('Main Branch');
  });

  test('deactivate and activate go through the confirmation dialog, and the topbar follows', async ({ page }) => {
    const branch = uniqueBranch();
    await addBranch(page, branch);
    await showOnly(page, branch.name);
    await expect(page.locator(`#activeBranch option`, { hasText: branch.name })).toHaveCount(1);

    await page.locator(`button[aria-label="Deactivate ${branch.name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Deactivate Branch?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModal button[data-bs-dismiss="modal"]').click();
    await expect(page.locator('.app-toast')).toHaveCount(0);

    await page.locator(`button[aria-label="Deactivate ${branch.name}"]`).click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Branch deactivated successfully.')).toBeVisible();
    await expect(rowFor(page, branch.name).locator('.badge-status')).toHaveText('Inactive');
    await expect(page.locator('#activeBranch option', { hasText: branch.name })).toHaveCount(0);

    await page.locator(`button[aria-label="Activate ${branch.name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Activate Branch?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'Branch activated successfully.')).toBeVisible();
    await expect(rowFor(page, branch.name).locator('.badge-status')).toHaveText('Active');
  });

  test('deactivating the main branch is blocked with a warning and no dialog', async ({ page }) => {
    const mainRow = page.locator('tbody tr').first();
    await mainRow.locator('button[aria-label^="Deactivate "]').click();

    await expect(toast(page, 'Assign another active branch as the Main Branch before deactivating this branch.')).toBeVisible();
    await expect(page.locator('#confirmModal')).toBeHidden();
    await expect(mainRow.locator('.badge-status').last()).toHaveText('Active');
  });
});

test.describe('Branches at phone width', () => {
  test.skip(!password || !isolated, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.use({ viewport: { width: 390, height: 844 } });

  test('the page does not scroll sideways, the table scrolls inside its card and the modal fits', async ({ page }) => {
    await signIn(page);

    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    const wide = await page.locator('.branches-table .table-responsive').evaluate(element => element.scrollWidth > element.clientWidth);
    expect(wide).toBe(true);
    await expect(page.locator('.page-header-actions .btn')).toBeVisible();

    await openModal(page, page.locator('.page-header-actions [data-modal-open="branch-add"]'), '#branch-add');
    const box = await addModal(page).locator('.modal-content').boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(390);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  });
});
