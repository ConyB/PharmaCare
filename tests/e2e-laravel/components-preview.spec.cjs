const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// These tests sign in as the Administrator and use the developer-only preview page (local only).
// The password comes from the environment and is never stored in the repository:
//   E2E_ADMIN_PASSWORD (required), E2E_ADMIN_IDENTITY (optional, default admin@jocina.test).
// Without the password the whole file is skipped. The demo forms never write a record.
const identity = process.env.E2E_ADMIN_IDENTITY || 'admin@jocina.test';
const password = process.env.E2E_ADMIN_PASSWORD;

test.describe('Components preview', () => {
  test.skip(!password, 'E2E_ADMIN_PASSWORD is not set');

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('console', message => { if (message.type() === 'error') problems.push(message.text()); });
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));

    await page.goto('/login');
    await page.locator('#loginEmail').fill(identity);
    await page.locator('#loginPassword').fill(password);
    await page.locator('#loginSubmit').click();
    await expect(page).toHaveURL(/\/dashboard$/);
    await page.goto('/_preview/components');
    await expect(page.locator('.page-header h1')).toHaveText('Components Preview');
  });

  const addModal = page => page.locator('#preview-add');
  const editModal = page => page.locator('#preview-edit');
  const toast = (page, text) => page.locator('.app-toast', { hasText: text });

  test('the page loads with the frozen styles, icons and no errors', async ({ page }) => {
    await expect(page).toHaveTitle(/^Components Preview \| .+/);
    expect(await page.locator('.btn-primary').first().evaluate(element => getComputedStyle(element).backgroundColor)).not.toBe('rgba(0, 0, 0, 0)');
    await expect(page.locator('svg.lucide').first()).toBeVisible();
    await expect(page.locator('.breadcrumbs svg.lucide').first()).toBeVisible();
    expect(problems).toEqual([]);
  });

  test('a failed add reopens the add modal with its error and old input, and a fresh Add starts clean', async ({ page }) => {
    await openModal(page, page.locator('.page-header-actions [data-modal-open="preview-add"]'), '#preview-add');
    await page.locator('#preview-add-description').fill('Typed text');
    await page.locator('#preview-add-status').selectOption('Inactive');
    await addModal(page).locator('button[type="submit"]').click();

    await expect(addModal(page)).toBeVisible();
    await expect(addModal(page).locator('.invalid-feedback', { hasText: 'Name is required.' })).toBeVisible();
    await expect(page.locator('#preview-add-description')).toHaveValue('Typed text');
    await expect(page.locator('#preview-add-status')).toHaveValue('Inactive');
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    // Other forms stay clean.
    await expect(editModal(page).locator('.is-invalid')).toHaveCount(0);

    await modalReady(page, '#preview-add');
    // Close it and open Add again: defaults, no errors, even though the last submit failed.
    await addModal(page).locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(addModal(page)).toBeHidden();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="preview-add"]'), '#preview-add');
    await expect(page.locator('#preview-add-name')).toHaveValue('');
    await expect(page.locator('#preview-add-description')).toHaveValue('');
    await expect(page.locator('#preview-add-status')).toHaveValue('Active');
    await expect(addModal(page).locator('.is-invalid')).toHaveCount(0);
    await expect(addModal(page).locator('.invalid-feedback', { hasText: 'Name is required.' })).toHaveCount(0);
  });

  test('a failed edit reopens that record; another record shows its own values; the failed one keeps its input', async ({ page }) => {
    const editButton = name => page.locator(`button[aria-label="Edit ${name}"]`);

    await openModal(page, editButton('Sample item A'), '#preview-edit');
    await expect(page.locator('#preview-edit-name')).toHaveValue('Sample item A');
    await expect(page.locator('#preview-edit-description')).toHaveValue('Placeholder description 1');

    await page.locator('#preview-edit-name').fill('');
    await page.locator('#preview-edit-description').fill('Edited text');
    await editModal(page).locator('button[type="submit"]').click();

    // Same modal, same record, with its error and old input; the add modal is untouched.
    await expect(editModal(page)).toBeVisible();
    await expect(editModal(page).locator('.invalid-feedback', { hasText: 'Name is required.' })).toBeVisible();
    await expect(page.locator('#preview-edit-description')).toHaveValue('Edited text');
    await expect(addModal(page).locator('.is-invalid')).toHaveCount(0);
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();

    // Another record: its own values, no old errors.
    await modalReady(page, '#preview-edit');
    await editModal(page).locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(editModal(page)).toBeHidden();
    await openModal(page, editButton('Sample item B'), '#preview-edit');
    await expect(page.locator('#preview-edit-name')).toHaveValue('Sample item B');
    await expect(page.locator('#preview-edit-description')).toHaveValue('Placeholder description 2');
    await expect(editModal(page).locator('.is-invalid')).toHaveCount(0);

    // Back to the failed record: old input and errors are kept.
    await editModal(page).locator('button[data-bs-dismiss="modal"]').first().click();
    await expect(editModal(page)).toBeHidden();
    await editButton('Sample item A').click();
    await expect(editModal(page)).toBeVisible();
    await expect(page.locator('#preview-edit-name')).toHaveValue('');
    await expect(page.locator('#preview-edit-description')).toHaveValue('Edited text');
    await expect(editModal(page).locator('.invalid-feedback', { hasText: 'Name is required.' })).toBeVisible();
  });

  test('a valid edit shows the demo toast and saves nothing', async ({ page }) => {
    await openModal(page, page.locator('button[aria-label="Edit Sample item C"]'), '#preview-edit');
    await page.locator('#preview-edit-name').fill('Renamed item');
    await editModal(page).locator('button[type="submit"]').click();
    await expect(toast(page, 'Nothing was saved.')).toBeVisible();
    await expect(page.locator('td', { hasText: 'Sample item C' })).toBeVisible();
  });

  test('the confirm dialog cancels without submitting and confirms with a toast', async ({ page }) => {
    const deactivate = page.locator('button[aria-label="Deactivate Sample item A"]');

    await deactivate.click();
    await expect(page.locator('#confirmModal')).toBeVisible();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Deactivate item?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModal button[data-bs-dismiss="modal"]').click();
    await expect(page.locator('#confirmModal')).toBeHidden();
    await expect(page.locator('.app-toast')).toHaveCount(0);

    await deactivate.click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'would be deactivated. Nothing was saved.')).toBeVisible();
  });

  test('search submits with Enter, status on change, and pagination keeps the filters', async ({ page }) => {
    await page.locator('#filterSearch').fill('Sample');
    await page.locator('#filterSearch').press('Enter');
    await expect(page).toHaveURL(/search=Sample/);

    await page.locator('#filterStatus').selectOption('Active');
    await expect(page).toHaveURL(/status=Active/);
    await expect(page.locator('.table-footer')).toContainText('of 6 sample items');

    await page.locator('.app-pagination a.page-link', { hasText: '2' }).click();
    await expect(page).toHaveURL(/page=2/);
    await expect(page).toHaveURL(/status=Active/);
    await expect(page).toHaveURL(/search=Sample/);

    await page.getByRole('link', { name: 'Reset Filters' }).click();
    await expect(page).toHaveURL(/\/_preview\/components$/);
    await expect(page.getByRole('link', { name: 'Reset Filters' })).toHaveCount(0);
  });

  test('the sidebar item for the dashboard is not highlighted on the preview page', async ({ page }) => {
    await expect(page.locator('#appSidebar .nav-link-item.active')).toHaveCount(0);
  });
});

test.describe('Components preview at phone width', () => {
  test.skip(!password, 'E2E_ADMIN_PASSWORD is not set');
  test.use({ viewport: { width: 390, height: 844 } });

  test('the page does not scroll sideways and the table scrolls inside its card', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#loginEmail').fill(identity);
    await page.locator('#loginPassword').fill(password);
    await page.locator('#loginSubmit').click();
    await expect(page).toHaveURL(/\/dashboard$/);
    await page.goto('/_preview/components');

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBeLessThanOrEqual(0);
    await expect(page.locator('.page-header-actions .btn').first()).toBeVisible();
    expect(await page.locator('.table-responsive').first().evaluate(element => element.scrollWidth > element.clientWidth)).toBe(true);

    // The modal fits the phone screen.
    await openModal(page, page.locator('.page-header-actions [data-modal-open="preview-add"]'), '#preview-add');
    const box = await page.locator('#preview-add .modal-content').boundingBox();
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(390);
  });
});
