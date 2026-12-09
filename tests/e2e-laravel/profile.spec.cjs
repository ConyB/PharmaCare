const crypto = require('node:crypto');
const { test, expect } = require('playwright/test');
const { openModal } = require('./helpers.cjs');

// My Profile (L18, plan D27). These specs CREATE a user and CHANGE their password, so they only run through
// scripts/e2e-isolated.ps1 (its own server, the throw-away pharmacare_test database, random passwords); otherwise they
// are skipped.
//
// The seeded accounts are only SIGNED IN with: the Administrator creates the Pharmacist whose details and password
// change, and the seeded Cashier only opens the page. Every password here is made up at run time and is never printed:
// no console output, no test title and no step name contains one. (Playwright's trace of a FAILED run records what was
// typed: delete test-results/ after a failed run.)
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const ready = Boolean(passwords.admin && passwords.cashier && process.env.E2E_ISOLATED === '1');

const run = Date.now().toString(36);
const newPassword = () => `${crypto.randomBytes(12).toString('hex')}Aa1`;

async function signIn(page, identity, password) {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(identity);
  await page.locator('#loginPassword').fill(password);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });

function watchProblems(page) {
  const problems = [];
  page.on('pageerror', error => problems.push(error.message));
  page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  return problems;
}

/** The Administrator adds a Pharmacist on Users & Staff, as a real Administrator would. */
async function addPharmacist(page, who) {
  await page.goto('/users');
  await openModal(page, page.locator('.page-header-actions [data-modal-open="user-add"]'), '#user-add');
  await page.locator('#user-add-name').fill(who.name);
  await page.locator('#user-add-email').fill(who.email);
  await page.locator('#user-add-username').fill(who.username);
  await page.locator('#user-add-role').selectOption('PHARMACIST');
  await page.locator('#user-add-branch_id').selectOption({ label: 'Main Branch' });
  await page.locator('#user-add-status').selectOption('Active');
  await page.locator('#user-add-password').fill(who.password);
  const answered = page.waitForResponse(response => new URL(response.url()).pathname === '/users' && response.request().method() === 'POST');
  await page.locator('#user-add button[type="submit"]').click();
  expect((await answered).status()).toBe(302);
  await expect(page.locator('tbody tr', { hasText: who.email })).toHaveCount(1);
}

async function submitPassword(page, current, next, confirmation = next) {
  await page.locator('#currentPassword').fill(current);
  await page.locator('#newPassword').fill(next);
  await page.locator('#confirmNewPassword').fill(confirmation);
  await page.locator('#profilePasswordForm button[type="submit"]').click();
}

test.describe('My Profile', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  test('a Pharmacist edits their details and changes their password; their other browser is signed out', async ({ browser }) => {
    const who = { name: `E2E Profile ${run}`, email: `e2e.profile.${run}@example.test`, username: `e2eprofile${run}`, password: newPassword() };

    const adminContext = await browser.newContext();
    const admin = await adminContext.newPage();
    await signIn(admin, 'admin@jocina.test', passwords.admin);
    await addPharmacist(admin, who);
    await adminContext.close();

    const mainContext = await browser.newContext();
    const page = await mainContext.newPage();
    const problems = watchProblems(page);
    await signIn(page, who.email, who.password);

    // My Profile from the account menu: the details form.
    await page.locator('#accountTrigger').click();
    await page.getByRole('menuitem', { name: 'My Profile' }).click();
    await expect(page).toHaveURL(/\/profile$/);
    await expect(page.locator('#profileTitle')).toHaveText('My Profile');
    await expect(page.locator('#profileEmail')).toHaveValue(who.email);

    const renamed = `${who.name} Renamed`;
    await page.locator('#profileName').fill(renamed);
    await page.locator('#profilePhone').fill('0700 123 456');
    await page.locator('#profileInformationForm button[type="submit"]').click();
    await expect(toast(page, 'Profile updated successfully.')).toBeVisible();
    await expect(page.locator('.account-copy strong')).toHaveText(renamed);
    await expect(page.locator('.profile-hero-copy h2')).toHaveText(renamed);
    await expect(page.locator('#profilePhone')).toHaveValue('0700 123 456');

    // Change Password from the account menu while already on My Profile: only the #hash changes (no page load), and
    // the page still scrolls to Security and focuses Current Password; the menu closes.
    await page.locator('#accountTrigger').click();
    await page.getByRole('menuitem', { name: 'Change Password' }).click();
    await expect(page).toHaveURL(/\/profile#profileSecurity$/);
    await expect(page.locator('#currentPassword')).toBeFocused();
    await expect(page.locator('#accountDropdown')).not.toHaveClass(/is-open/);
    await expect(page.locator('#profileSecurity')).toBeInViewport();

    // The show/hide button.
    await page.locator('#currentPassword').fill('typed');
    await page.getByRole('button', { name: 'Show current password' }).click();
    await expect(page.locator('#currentPassword')).toHaveAttribute('type', 'text');
    await page.getByRole('button', { name: 'Hide current password' }).click();
    await expect(page.locator('#currentPassword')).toHaveAttribute('type', 'password');

    // A wrong current password: the frozen message under the field, the shared error toast, nothing typed comes back.
    const next = newPassword();
    await submitPassword(page, `${who.password}x`, next);
    await expect(page).toHaveURL(/\/profile#profileSecurity$/);
    await expect(page.locator('[data-error-for="current_password"]')).toHaveText('Your current password is incorrect.');
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    await expect(page.locator('#currentPassword')).toBeFocused();
    for (const id of ['#currentPassword', '#newPassword', '#confirmNewPassword']) {
      await expect(page.locator(id)).toHaveValue('');
    }

    // A second browser signed in as the same Pharmacist.
    const otherContext = await browser.newContext();
    const other = await otherContext.newPage();
    await signIn(other, who.email, who.password);

    // The real change: this browser stays signed in, the other one is signed out.
    await submitPassword(page, who.password, next);
    await expect(toast(page, 'Password changed successfully.')).toBeVisible();
    await page.goto('/dashboard');
    await expect(page).toHaveURL(/\/dashboard$/);

    await other.reload();
    await expect(other).toHaveURL(/\/login$/);
    await otherContext.close();

    // The old password no longer signs in; the new one does.
    const checkContext = await browser.newContext();
    const check = await checkContext.newPage();
    await check.goto('/login');
    await check.locator('#loginEmail').fill(who.email);
    await check.locator('#loginPassword').fill(who.password);
    await check.locator('#loginSubmit').click();
    await expect(check).toHaveURL(/\/login$/);
    await signIn(check, who.email, next);
    await checkContext.close();

    expect(problems).toEqual([]);
    await mainContext.close();
  });

  test('the seeded Cashier opens My Profile from the sidebar and sees only their own account', async ({ page }) => {
    const problems = watchProblems(page);
    await signIn(page, 'cashier@jocina.test', passwords.cashier);

    await page.locator('#appSidebar a.nav-link-item[title="Profile"]').click();
    await expect(page).toHaveURL(/\/profile$/);
    await expect(page.locator('#appSidebar a.nav-link-item[title="Profile"]')).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('#profileEmail')).toHaveValue('cashier@jocina.test');
    await expect(page.locator('.profile-hero-copy p')).toContainText('Cashier');
    await expect(page.locator('.profile-hero-copy p')).toContainText('Main Branch');
    await expect(page.locator('#appSidebar [data-unavailable]')).toHaveCount(0);

    expect(problems).toEqual([]);
  });
});
