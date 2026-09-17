const { test, expect } = require('./audit-test.cjs');
const { loginAs, openPage, monitorRuntime, expectNoRuntimeErrors } = require('./helpers.cjs');

test('browser titles are page-specific and retain the JOCINA favicon', async ({ page }) => {
  const errors = monitorRuntime(page);

  await page.goto('/login.html');
  await expect(page).toHaveTitle('Login | JOCINA Pharmacy');
  const favicon = page.locator('link[rel="icon"]');
  await expect(favicon).toHaveAttribute('href', 'assets/images/JOCINA_logo.png');
  const faviconResponse = await page.request.get('/assets/images/JOCINA_logo.png');
  expect(faviconResponse.ok()).toBeTruthy();

  await loginAs(page, 'ADMIN');
  await expect(page).toHaveTitle('Dashboard | JOCINA Pharmacy');

  const pages = [
    ['Medicines', 'Medicines | JOCINA Pharmacy'],
    ['Categories', 'Categories | JOCINA Pharmacy'],
    ['Current Stock', 'Current Stock | JOCINA Pharmacy'],
    ['Stock Movements', 'Stock Movements | JOCINA Pharmacy'],
    ['Suppliers', 'Suppliers | JOCINA Pharmacy'],
    ['Purchases', 'Purchases | JOCINA Pharmacy'],
    ['Point of Sale', 'Point of Sale | JOCINA Pharmacy'],
    ['Sales History', 'Sales History | JOCINA Pharmacy'],
    ['Receipts', 'Receipts | JOCINA Pharmacy'],
    ['Prescriptions', 'Prescriptions | JOCINA Pharmacy'],
    ['Customers', 'Customers | JOCINA Pharmacy'],
    ['Low Stock', 'Low Stock Alerts | JOCINA Pharmacy'],
    ['Expiry Alerts', 'Expiry Alerts | JOCINA Pharmacy'],
    ['Reports', 'Reports | JOCINA Pharmacy'],
    ['Branches', 'Branches | JOCINA Pharmacy'],
    ['Users', 'Users & Staff | JOCINA Pharmacy'],
    ['Profile', 'My Profile | JOCINA Pharmacy'],
    ['System Settings', 'System Settings | JOCINA Pharmacy']
  ];

  for (const [label, expectedTitle] of pages) {
    await openPage(page, label);
    await expect(page).toHaveTitle(expectedTitle);
    await expect(page.locator('link[rel="icon"]')).toHaveAttribute('href', 'assets/images/JOCINA_logo.png');
  }

  expectNoRuntimeErrors(errors);
});
