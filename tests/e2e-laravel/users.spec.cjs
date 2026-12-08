const crypto = require('node:crypto');
const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');

// These specs CREATE and CHANGE users, and a user can never be deleted, so they only run through
// scripts/e2e-isolated.ps1: it starts its own server on the throw-away pharmacare_test database, sets
// E2E_ISOLATED=1 and random passwords, and refuses to run against anything else. Without that they are skipped.
//
// The three seeded accounts are only SIGNED IN with (never edited, deactivated or given a new password). Every other
// account is created here, with a password made up at run time; no password appears in this file.
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);
const baseURL = process.env.E2E_BASE_URL;

const run = Date.now().toString(36);
let counter = 0;
const newPassword = () => `${crypto.randomBytes(12).toString('hex')}Aa1`;
// Each call gives a person nobody else has: a unique name, email and username. The closing `x` keeps a search for
// "...-1x" from also finding "...-12x" (a search is a "contains" match; -RepeatEach keeps counting).
function person(label = 'Person') {
  const n = ++counter;
  return { name: `E2E ${label} ${run}-${n}x`, email: `e2e.${label.toLowerCase()}.${run}.${n}@example.test`, username: `e2e${label.toLowerCase()}${run}${n}x`, password: newPassword() };
}

async function signIn(page, identity, password, path = '/users') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(identity);
  await page.locator('#loginPassword').fill(password);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  return path ? page.goto(path) : null;
}
const signInAs = (page, role, path) => signIn(page, `${role}@jocina.test`, passwords[role], path);

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const addModal = page => page.locator('#user-add');
const editModal = page => page.locator('#user-edit');
const detailsModal = page => page.locator('#user-details');
const rowFor = (page, text) => page.locator('tbody tr', { hasText: text });

async function showOnly(page, text) {
  await page.goto(`/users?search=${encodeURIComponent(text)}`);
  await expect(rowFor(page, text)).toHaveCount(1);
}

async function fillAdd(page, { name, email, username = '', phone = '', role = 'CASHIER', branch = 'Main Branch', password, status = 'Active' }) {
  await openModal(page, page.locator('.page-header-actions [data-modal-open="user-add"]'), '#user-add');
  await page.locator('#user-add-name').fill(name);
  await page.locator('#user-add-email').fill(email);
  await page.locator('#user-add-phone').fill(phone);
  await page.locator('#user-add-username').fill(username);
  await page.locator('#user-add-role').selectOption(role);
  if (role !== 'ADMIN') await page.locator('#user-add-branch_id').selectOption({ label: branch });
  await page.locator('#user-add-status').selectOption(status);
  await page.locator('#user-add-password').fill(password);
}

async function addUser(page, who, options = {}) {
  await fillAdd(page, { ...who, ...options });
  // Wait for the server's answer before looking for the toast, so a slow redirect is not mistaken for a missing toast.
  const answered = page.waitForResponse(response => new URL(response.url()).pathname === '/users' && response.request().method() === 'POST');
  await addModal(page).locator('button[type="submit"]').click();
  const response = await answered;
  expect(response.status()).toBe(302); // the form posts, then redirects back to the list
}

test.describe('Users & Staff (Administrator)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
    await signInAs(page, 'admin');
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('the page shows the frozen layout', async ({ page }) => {
    await expect(page).toHaveTitle(/^Users & Staff \| .+/);
    await expect(page.locator('.breadcrumbs')).toContainText('Administration');
    await expect(page.locator('h1')).toHaveText('Users & Staff');
    await expect(page.locator('.page-header p')).toHaveText('Manage pharmacy staff accounts, roles and branch assignments.');
    await expect(page.locator('.page-header-actions .btn')).toHaveText(['Add User']);
    await expect(page.locator('#filterRole option')).toHaveText(['All Roles', 'Administrator', 'Pharmacist', 'Cashier']);
    await expect(page.locator('#filterStatus option')).toHaveText(['All Statuses', 'Active', 'Inactive']);
    await expect(page.locator('thead th')).toHaveText(['User', 'Role', 'Branch', 'Phone', 'Status', 'Actions']);
    await expect(page.locator('#appSidebar .nav-link-item.active .nav-link-label')).toHaveText('Users');
    // Search for the seeded account: once enough users exist (a long run, -RepeatEach) it is no longer on the first page.
    await showOnly(page, 'admin@jocina.test');
    await expect(rowFor(page, 'admin@jocina.test')).toContainText('Organization-wide');
    await expect(rowFor(page, 'admin@jocina.test').locator('small')).toHaveText('admin@jocina.test · @admin');
  });

  test('the add modal has its defaults, and the Branch field follows the role', async ({ page }) => {
    await openModal(page, page.locator('.page-header-actions [data-modal-open="user-add"]'), '#user-add');

    await expect(page.locator('#user-add-role')).toHaveValue('CASHIER');
    await expect(page.locator('#user-add-status')).toHaveValue('Active');
    await expect(page.locator('#user-add-status')).toBeEnabled();
    // Other specs may have added branches by now: the placeholder comes first, the main branch is offered, nothing else is a placeholder.
    const branchOptions = await page.locator('#user-add-branch_id option').allTextContents();
    expect(branchOptions[0]).toBe('Select active branch');
    expect(branchOptions).toContain('Main Branch');
    await expect(page.locator('#user-add [data-branch-field]')).toBeVisible();

    await page.locator('#user-add-role').selectOption('ADMIN');
    await expect(page.locator('#user-add [data-branch-field]')).toBeHidden();
    await page.locator('#user-add-role').selectOption('PHARMACIST');
    await expect(page.locator('#user-add [data-branch-field]')).toBeVisible();
    await expect(page.locator('#user-add-branch_id')).toHaveValue('');
  });

  test('the modal fields are spaced like the frozen screen', async ({ page }) => {
    await openModal(page, page.locator('.page-header-actions [data-modal-open="user-add"]'), '#user-add');

    // Two columns: name beside email, phone beside username, one 16px gap between the columns.
    const name = await page.locator('#user-add-name').boundingBox();
    const email = await page.locator('#user-add-email').boundingBox();
    const phone = await page.locator('#user-add-phone').boundingBox();
    expect(Math.abs(name.y - email.y)).toBeLessThan(2);
    expect(email.x - (name.x + name.width)).toBeCloseTo(16, 0);
    // The phone field is as wide as the name field (it used to be narrower on Customers).
    expect(Math.abs(phone.width - name.width)).toBeLessThan(2);
    const gap = phone.y - (name.y + name.height);
    expect(gap).toBeGreaterThan(40);
    expect(gap).toBeLessThan(70);
    // The last row adds no margin of its own: the modal body ends 19.2px (its padding) below the last field.
    const status = await page.locator('#user-add-status').boundingBox();
    const password = await page.locator('#user-add-password').boundingBox();
    const footer = await page.locator('#user-add .modal-footer').boundingBox();
    expect(footer.y - (Math.max(status.y + status.height, password.y + password.height))).toBeGreaterThan(18);
  });

  test('adding shows the toast and the row; a double click adds one user', async ({ page }) => {
    const who = person('Add');
    await fillAdd(page, { ...who, username: who.username, phone: '+256 700 123456' });
    await addModal(page).locator('button[type="submit"]').dblclick();

    await expect(toast(page, 'User added successfully.')).toBeVisible();
    await showOnly(page, who.email);
    const row = rowFor(page, who.email);
    await expect(row).toContainText(who.name);
    await expect(row).toContainText('Cashier');
    await expect(row).toContainText('Main Branch');
    await expect(row).toContainText('+256 700 123456');
    await expect(row.locator('small')).toHaveText(`${who.email} · @${who.username}`);
    await expect(row).toContainText('Active');
  });

  test('a failed save reopens the modal with errors, old input and no password', async ({ page }) => {
    const who = person('Fail');
    await addUser(page, { ...who, email: 'not-an-email' });

    await expect(addModal(page)).toBeVisible();
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    await expect(page.locator('#user-add [data-error-for="email"]')).toHaveText('Enter a valid email address.');
    await expect(page.locator('#user-add-name')).toHaveValue(who.name);
    await expect(page.locator('#user-add-password')).toHaveValue('');
    expect(await page.content()).not.toContain(who.password);
  });

  test('a duplicate email and a short password show their messages', async ({ page }) => {
    await addUser(page, { ...person('Dup'), email: 'admin@jocina.test', password: 'short' });

    await expect(addModal(page)).toBeVisible();
    await expect(page.locator('#user-add [data-error-for="email"]')).toHaveText('Email must be unique.');
    await expect(page.locator('#user-add [data-error-for="password"]')).toHaveText('Initial password must contain at least 8 characters.');
  });

  test('the password can be shown and hidden', async ({ page }) => {
    await openModal(page, page.locator('.page-header-actions [data-modal-open="user-add"]'), '#user-add');
    await page.locator('#user-add-password').fill('visible-test-value');

    const toggle = page.locator('#user-add [data-user-password-toggle]');
    await expect(page.locator('#user-add-password')).toHaveAttribute('type', 'password');
    await toggle.click();
    await expect(page.locator('#user-add-password')).toHaveAttribute('type', 'text');
    await expect(toggle).toHaveAttribute('aria-label', 'Hide password');
    await toggle.click();
    await expect(page.locator('#user-add-password')).toHaveAttribute('type', 'password');
    await expect(toggle).toHaveAttribute('aria-label', 'Show password');
  });

  test('details show the fields, and Edit User opens the edit modal for that user', async ({ page }) => {
    const who = person('Detail');
    await addUser(page, { ...who, username: who.username, phone: '0700 123 456' });
    await expect(toast(page, 'User added successfully.')).toBeVisible();
    await showOnly(page, who.email);

    await page.locator(`button[aria-label="View ${who.name}"]`).click();
    await expect(detailsModal(page)).toBeVisible();
    await expect(detailsModal(page).locator('[data-detail="name"]')).toHaveText(who.name);
    await expect(detailsModal(page).locator('[data-detail="email"]')).toHaveText(who.email);
    await expect(detailsModal(page).locator('[data-detail="username"]')).toHaveText(`@${who.username}`);
    await expect(detailsModal(page).locator('[data-detail="role"]')).toHaveText('Cashier');
    await expect(detailsModal(page).locator('[data-detail="branch"]')).toHaveText('Main Branch');
    await expect(detailsModal(page).locator('[data-detail="status"]')).toHaveText('Active');
    await expect(detailsModal(page).locator('[data-detail="created"]')).toHaveText(/^\d{2} \w{3} \d{4}$/);

    await modalReady(page, '#user-details');
    await detailsModal(page).locator('[data-user-detail-edit]').click();
    await expect(editModal(page)).toBeVisible();
    await expect(page.locator('#user-edit-name')).toHaveValue(who.name);
  });

  test('editing changes the fields, shows the status disabled and keeps the password when blank', async ({ page }) => {
    const who = person('Edit');
    await addUser(page, who);
    await expect(toast(page, 'User added successfully.')).toBeVisible();
    await showOnly(page, who.email);

    await openModal(page, page.locator(`button[aria-label="Edit ${who.name}"]`), '#user-edit');
    await expect(page.locator('#user-edit-status')).toBeDisabled();
    await expect(page.locator('#user-edit-status')).toHaveValue('Active');
    await expect(page.locator('#user-edit-password')).toHaveValue('');
    await expect(page.locator('#user-edit')).toContainText('Leave blank to keep the current password.');
    await page.locator('#user-edit-name').fill(`${who.name} Renamed`);
    await page.locator('#user-edit-role').selectOption('PHARMACIST');
    await editModal(page).locator('button[type="submit"]').click();

    await expect(toast(page, 'User updated successfully.')).toBeVisible();
    await showOnly(page, who.email);
    await expect(rowFor(page, who.email)).toContainText(`${who.name} Renamed`);
    await expect(rowFor(page, who.email)).toContainText('Pharmacist');
  });

  test('an administrator is organization-wide, and the unchanged password still signs in', async ({ page, browser }) => {
    const who = person('Chief');
    await addUser(page, who, { role: 'ADMIN' });
    await expect(toast(page, 'User added successfully.')).toBeVisible();
    await showOnly(page, who.email);
    await expect(rowFor(page, who.email)).toContainText('Organization-wide');

    // Edit with the password left blank, then sign in with the original one in a second browser.
    await openModal(page, page.locator(`button[aria-label="Edit ${who.name}"]`), '#user-edit');
    await expect(page.locator('#user-edit [data-branch-field]')).toBeHidden();
    await page.locator('#user-edit-phone').fill('0700 111 222');
    await editModal(page).locator('button[type="submit"]').click();
    await expect(toast(page, 'User updated successfully.')).toBeVisible();

    const context = await browser.newContext({ baseURL });
    const other = await context.newPage();
    await signIn(other, who.username, who.password, '/users');
    await expect(other.locator('h1')).toHaveText('Users & Staff');
    await context.close();
  });

  test('deactivating and activating ask first, and a deactivated user is signed out and cannot come back with the old session', async ({ page, browser }) => {
    const who = person('Gone');
    await addUser(page, who);
    await expect(toast(page, 'User added successfully.')).toBeVisible();

    const context = await browser.newContext({ baseURL });
    const staff = await context.newPage();
    await signIn(staff, who.email, who.password, '/dashboard');
    await expect(staff.locator('#appSidebar')).toBeVisible();

    await showOnly(page, who.email);
    await page.locator(`button[aria-label="Deactivate ${who.name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Deactivate User?');
    await expect(page.locator('#confirmModalText')).toHaveText('This account will no longer be able to sign in. Historical transactions remain unchanged.');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'User deactivated successfully.')).toBeVisible();
    await expect(rowFor(page, who.email)).toContainText('Inactive');

    await staff.goto('/dashboard');
    await expect(staff).toHaveURL(/\/login$/);

    await showOnly(page, who.email);
    await page.locator(`button[aria-label="Activate ${who.name}"]`).click();
    await expect(page.locator('#confirmModalTitle')).toHaveText('Activate User?');
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, 'User activated successfully.')).toBeVisible();

    // The old session did not come back: they must sign in again, and then it works.
    await staff.goto('/dashboard');
    await expect(staff).toHaveURL(/\/login$/);
    await signIn(staff, who.email, who.password, '/dashboard');
    await expect(staff.locator('#appSidebar')).toBeVisible();
    await context.close();
  });

  test('a user added as Inactive cannot sign in', async ({ page, browser }) => {
    const who = person('Idle');
    await addUser(page, who, { status: 'Inactive' });
    await expect(toast(page, 'User added successfully.')).toBeVisible();
    await showOnly(page, who.email);
    await expect(rowFor(page, who.email)).toContainText('Inactive');

    const context = await browser.newContext({ baseURL });
    const idle = await context.newPage();
    await idle.goto('/login');
    await idle.locator('#loginEmail').fill(who.email);
    await idle.locator('#loginPassword').fill(who.password);
    await idle.locator('#loginSubmit').click();
    await expect(idle).toHaveURL(/\/login$/);
    await context.close();
  });

  test('the guards warn and nothing changes', async ({ page }) => {
    await showOnly(page, 'admin@jocina.test');
    // Your own row: the deactivate button warns at once.
    await page.locator('button[aria-label="Deactivate Test Administrator"]').click();
    await expect(toast(page, 'You cannot deactivate your current account.')).toBeVisible();

    // The sole administrator cannot change their own role: the warning, with the modal still open and the typed text kept.
    await openModal(page, page.locator('button[aria-label="Edit Test Administrator"]'), '#user-edit');
    await expect(page.locator('#user-edit-password')).toBeDisabled();
    await expect(page.locator('#user-edit')).toContainText('Change your own password from your Profile page.');
    await page.locator('#user-edit-role').selectOption('PHARMACIST');
    await page.locator('#user-edit-branch_id').selectOption({ label: 'Main Branch' });
    await editModal(page).locator('button[type="submit"]').click();

    // Another administrator may exist by now (an earlier spec adds one), which gives the own-account warning instead; the order of the two is tested in Pest.
    await expect(page.locator('.app-toast', { hasText: /At least one active Administrator must remain.|You cannot deactivate or change the role of your current account./ })).toBeVisible();
    await expect(editModal(page)).toBeVisible();
    await expect(page.locator('#user-edit-role')).toHaveValue('PHARMACIST');
    await expect(rowFor(page, 'admin@jocina.test')).toContainText('Administrator');
  });

  test('search, filters and pagination work and keep each other', async ({ page }) => {
    // Unique per call, so -RepeatEach (same worker, same `run`) finds only this repeat's seven users;
    // the closing `x` stops tag n1x from matching the users of a later tag n17x.
    const tag = `Pg${run}n${++counter}x`;
    const people = [];
    for (let i = 0; i < 7; i++) {
      const who = { ...person(tag), role: i === 0 ? 'PHARMACIST' : 'CASHIER' };
      people.push(who);
      await page.goto('/users');
      await addUser(page, who, { role: who.role });
      await expect(toast(page, 'User added successfully.')).toBeVisible();
    }

    await page.goto(`/users?search=${tag}`);
    await expect(page.locator('tbody tr')).toHaveCount(6);
    await expect(page.locator('.table-footer > span')).toHaveText('Showing 1–6 of 7 users');
    await page.locator('.app-pagination a', { hasText: '2' }).first().click();
    await expect(page.locator('.table-footer > span')).toHaveText('Showing 7–7 of 7 users');
    expect(page.url()).toContain(`search=${tag}`);

    // Role filter: auto-submits, keeps the search.
    await page.goto(`/users?search=${tag}`);
    await page.locator('#filterRole').selectOption('PHARMACIST');
    await expect(page).toHaveURL(/role=PHARMACIST/);
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await expect(page.getByRole('link', { name: 'Reset Filters' })).toBeVisible();

    await page.locator('#filterStatus').selectOption('Inactive');
    await expect(page.locator('tbody')).toContainText('No users match the selected filters.');
    await page.getByRole('link', { name: 'Reset Filters' }).click();
    await expect(page).toHaveURL(/\/users$/);
    await expect(page.getByRole('link', { name: 'Reset Filters' })).toHaveCount(0);

    // A branch filter lists staff only: the Administrator is organization-wide.
    await page.locator('#filterBranch').selectOption({ label: 'Main Branch' });
    await expect(page.locator('tbody')).not.toContainText('admin@jocina.test');
    await expect(page.getByRole('link', { name: 'Reset Filters' })).toBeVisible();
  });

  test('the Manage Users shortcut on the dashboard opens the list', async ({ page }) => {
    await page.goto('/dashboard');
    await page.getByRole('link', { name: /Manage Users/ }).click();
    await expect(page).toHaveURL(/\/users$/);
    await expect(page.locator('h1')).toHaveText('Users & Staff');
  });
});

test.describe('Users & Staff (other roles)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  for (const role of ['pharmacist', 'cashier']) {
    test(`the ${role} gets 403 on /users, never sees the item and cannot post`, async ({ page }) => {
      await signInAs(page, role, null);
      await expect(page.locator('#appSidebar .nav-link-label', { hasText: /^Users$/ })).toHaveCount(0);

      const response = await page.goto('/users');
      expect(response.status()).toBe(403);

      const post = await page.request.post('/users', { form: { name: 'X' } });
      expect([403, 419]).toContain(post.status());
    });
  }
});

test.describe('Users & Staff (phone)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.use({ viewport: { width: 390, height: 844 } });

  test('the page and the modals do not overflow on a phone', async ({ page }) => {
    await signInAs(page, 'admin');
    const overflow = () => page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(await overflow()).toBeLessThanOrEqual(0);
    const scrolls = await page.locator('.users-table .table-responsive').evaluate(element => element.scrollWidth > element.clientWidth);
    expect(scrolls).toBe(true);

    await openModal(page, page.locator('.page-header-actions [data-modal-open="user-add"]'), '#user-add');
    expect(await overflow()).toBeLessThanOrEqual(0);
    const name = await page.locator('#user-add-name').boundingBox();
    const phone = await page.locator('#user-add-phone').boundingBox();
    expect(Math.abs(name.width - phone.width)).toBeLessThan(2);
    expect(name.x + name.width).toBeLessThanOrEqual(390);
  });
});
