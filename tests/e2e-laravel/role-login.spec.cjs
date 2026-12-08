const { test, expect } = require('playwright/test');
const { modalReady } = require('./helpers.cjs');

// Credentials come from the environment and are never stored in the repository.
// Set E2E_ADMIN_PASSWORD, E2E_PHARMACIST_PASSWORD and E2E_CASHIER_PASSWORD (same values as the
// local SEED_* keys). Without them these tests are skipped.
const roles = [
  { name: 'Administrator', identity: process.env.E2E_ADMIN_IDENTITY || 'admin@jocina.test', password: process.env.E2E_ADMIN_PASSWORD, present: ['Users', 'System Settings', 'Branches', 'Reports', 'Suppliers'], absent: [], switcher: true },
  { name: 'Pharmacist', identity: process.env.E2E_PHARMACIST_IDENTITY || 'pharmacist@jocina.test', password: process.env.E2E_PHARMACIST_PASSWORD, present: ['Reports', 'Prescriptions', 'Categories', 'Suppliers'], absent: ['Users', 'System Settings', 'Branches'], switcher: false },
  { name: 'Cashier', identity: process.env.E2E_CASHIER_IDENTITY || 'cashier@jocina.test', password: process.env.E2E_CASHIER_PASSWORD, present: ['Point of Sale', 'Receipts', 'Customers'], absent: ['Reports', 'Prescriptions', 'Categories', 'Stock Movements', 'Suppliers', 'Purchases', 'Users', 'System Settings'], switcher: false }
];

for (const role of roles) {
  test.describe(role.name, () => {
    test.skip(!role.password, `E2E password for ${role.name} is not set`);

    test(`${role.name} signs in, sees the right sidebar and signs out`, async ({ page }) => {
      const problems = [];
      page.on('pageerror', error => problems.push(error.message));
      page.on('requestfailed', request => problems.push(`${request.url()} failed`));

      await page.goto('/login');
      await page.locator('#loginEmail').fill(role.identity);
      await page.locator('#loginPassword').fill(role.password);
      await page.locator('#loginSubmit').click();

      await expect(page).toHaveURL(/\/dashboard$/);
      await expect(page.locator('.dashboard-header h1')).toContainText('Welcome back');
      // Real figures since L16 (a count or UGX), never a dash.
      await expect(page.locator('.stat-value').first()).toHaveText(/^(UGX )?[\d,]+(\.\d{2})?$/);
      await expect(page.locator('#activeBranch')).toHaveCount(role.switcher ? 1 : 0);

      for (const label of role.present) {
        await expect(page.locator('#appSidebar .nav-link-label', { hasText: new RegExp(`^${label}$`) })).toHaveCount(1);
      }
      for (const label of role.absent) {
        await expect(page.locator('#appSidebar .nav-link-label', { hasText: new RegExp(`^${label}$`) })).toHaveCount(0);
      }

      // Since L19 no item says "not available yet", for any role: the Administrator's System Settings is a page, opened
      // from the sidebar and from the account menu; the Pharmacist and the Cashier have neither.
      await expect(page.locator('[data-unavailable]')).toHaveCount(0);
      if (role.switcher) {
        await page.locator('#appSidebar a.nav-link-item[title="System Settings"]').click();
        await expect(page).toHaveURL(/\/settings$/);
        await expect(page.locator('.settings-page h1')).toHaveText('System Settings');
        await page.locator('#accountTrigger').click();
        await page.locator('#accountDropdown a', { hasText: 'System Settings' }).click();
        await expect(page).toHaveURL(/\/settings$/);
        await page.goto('/dashboard');
      } else {
        await page.locator('#accountTrigger').click();
        await expect(page.locator('#accountDropdown', { hasText: 'System Settings' })).toHaveCount(0);
        await page.locator('#accountTrigger').click();
      }

      // Profile is a page for every role since L18.
      await page.locator('#appSidebar a.nav-link-item[title="Profile"]').click();
      await expect(page).toHaveURL(/\/profile$/);
      await expect(page.locator('#profileTitle')).toHaveText('My Profile');
      await page.goto('/dashboard');

      // Log out through the account menu and its confirmation.
      await page.locator('#accountTrigger').click();
      await page.locator('#logoutButton').click();
      await modalReady(page, '#confirmModal');
      await page.locator('#confirmModalAction').click();
      await expect(page).toHaveURL(/\/login$/);

      // The Back button must not show the dashboard again.
      await page.goBack();
      await expect(page).toHaveURL(/\/(login|dashboard)$/);
      await page.reload();
      await expect(page).toHaveURL(/\/login$/);
      expect(problems).toEqual([]);
    });
  });
}
