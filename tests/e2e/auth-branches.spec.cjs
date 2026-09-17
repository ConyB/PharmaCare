const { test, expect } = require('./audit-test.cjs');
const { loginAs, monitorRuntime, openPage, chooseBranch, takeAuditScreenshot, expectNoRuntimeErrors } = require('./helpers.cjs');

test.describe('authentication, role authorization, and branch context', () => {
  for (const role of ['ADMIN', 'PHARMACIST', 'CASHIER']) {
    test(`${role} receives the correct branch control and navigation`, async ({ page }) => {
      const errors = monitorRuntime(page);
      await loginAs(page, role);
      if (role === 'ADMIN') {
        await expect(page.getByLabel('Active branch')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Branches', exact: true })).toBeVisible();
      } else {
        await expect(page.getByLabel('Active branch')).toHaveCount(0);
        await expect(page.locator('.topbar-branch-readonly')).toContainText('Main Branch');
        await expect(page.getByRole('button', { name: 'Branches', exact: true })).toHaveCount(0);
      }
      if (role === 'CASHIER') {
        await expect(page.getByRole('button', { name: 'Purchases', exact: true })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Suppliers', exact: true })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Prescriptions', exact: true })).toHaveCount(0);
      }
      expectNoRuntimeErrors(errors);
    });
  }

  test('staff cannot tamper with active branch in browser state or a deep link', async ({ page }) => {
    for (const role of ['PHARMACIST', 'CASHIER']) {
      await loginAs(page, role);
      const result = await page.evaluate(() => ({
        before: window.PharmaCareState.activeBranchId,
        accepted: window.PharmaCareState.setActiveBranch(2),
        after: window.PharmaCareState.activeBranchId
      }));
      expect(result).toEqual({ before: 1, accepted: false, after: 1 });
      await page.goto('/index.html#branches');
      await expect(page).toHaveURL(/#dashboard$/);
      await expect(page.locator('#pageContent h1')).toContainText('Welcome back');

      await page.goto('/login.html');
      await page.evaluate(selectedRole => {
        sessionStorage.setItem('pharmacare-demo-role', selectedRole);
        sessionStorage.setItem('pharmacare-active-branch-id', '2');
      }, role);
      await page.goto('/index.html#dashboard');
      expect(await page.evaluate(() => window.PharmaCareState.activeBranchId)).toBe(1);
      await expect(page.locator('.topbar-branch-readonly')).toContainText('Main Branch');
    }
  });

  test('logout clears role context and assigned staff never inherit the administrator branch', async ({ page }) => {
    await loginAs(page, 'ADMIN');
    await chooseBranch(page, 'Ntinda Branch');
    await page.locator('#accountTrigger').click();
    await page.getByRole('menuitem', { name: 'Logout' }).click();
    await page.locator('#confirmModal').getByRole('button', { name: 'Log Out' }).click();
    await expect(page).toHaveURL(/login\.html/);
    await page.getByLabel('Email address').fill('cashier@demo.local');
    await page.getByLabel('Password', { exact: true }).fill('DemoPass123!');
    await page.getByRole('button', { name: 'Sign In' }).click();
    await expect(page.locator('.topbar-branch-readonly')).toContainText('Main Branch');
    expect(await page.evaluate(() => window.PharmaCareState.activeBranchId)).toBe(1);
  });

  test('administrator switching is isolated, persistent, and binds once', async ({ page }, testInfo) => {
    const errors = monitorRuntime(page);
    await loginAs(page, 'ADMIN');
    const mainMetrics = await page.locator('.dashboard-kpis').innerText();
    const collectionCounts = await page.evaluate(() => {
      const state = window.PharmaCareState;
      return [state.mockSales.length, state.mockPurchases.length, state.mockBatches.length, state.mockStockMovements.length, state.mockReceipts.length, state.mockPrescriptions.length];
    });
    await page.evaluate(() => {
      const state = window.PharmaCareState;
      const original = state.setActiveBranch.bind(state);
      window.__branchSetCalls = 0;
      state.setActiveBranch = value => { window.__branchSetCalls += 1; return original(value); };
    });
    await chooseBranch(page, 'Ntinda Branch');
    expect(await page.evaluate(() => window.__branchSetCalls)).toBe(1);
    expect(await page.locator('.dashboard-kpis').innerText()).not.toBe(mainMetrics);
    await expect(page.locator('.dashboard-header')).toContainText('Ntinda Branch');

    await openPage(page, 'Purchases');
    await expect(page.locator('#pageContent')).toContainText('PUR-2026-000007');
    await expect(page.locator('#pageContent')).not.toContainText('PUR-2026-000001');
    await page.reload();
    await expect(page).toHaveURL(/#purchases$/);
    await expect(page.getByLabel('Active branch')).toHaveValue('2');
    await expect(page.locator('#pageContent')).toContainText('PUR-2026-000007');

    await page.goto('/index.html#purchase-details/7');
    await expect(page.locator('#pageContent h1')).toHaveText('PUR-2026-000007');
    await page.reload();
    await expect(page).toHaveURL(/#purchase-details\/7$/);
    await expect(page.getByLabel('Active branch')).toHaveValue('2');
    await expect(page.locator('#pageContent h1')).toHaveText('PUR-2026-000007');
    await chooseBranch(page, 'Main Branch');
    await expect(page).toHaveURL(/#purchases$/);
    await expect(page.locator('#pageContent h1')).toHaveText('Purchases');
    await takeAuditScreenshot(page, testInfo, 'admin-main-branch-purchases');
    expect(await page.evaluate(() => {
      const state = window.PharmaCareState;
      return [state.mockSales.length, state.mockPurchases.length, state.mockBatches.length, state.mockStockMovements.length, state.mockReceipts.length, state.mockPrescriptions.length];
    })).toEqual(collectionCounts);
    expectNoRuntimeErrors(errors);
  });

  test('administrator branch selector supports keyboard operation', async ({ page }) => {
    await loginAs(page, 'ADMIN');
    const selector = page.getByLabel('Active branch');
    await selector.focus();
    await page.keyboard.press('End');
    await expect(selector).toHaveValue('2');
    expect(await page.evaluate(() => window.PharmaCareState.activeBranchId)).toBe(2);
    await selector.focus();
    await page.keyboard.press('Home');
    await expect(selector).toHaveValue('1');
    expect(await page.evaluate(() => window.PharmaCareState.activeBranchId)).toBe(1);
  });
});

test.describe('branch management CRUD', () => {
  test('administrator can create, validate, edit, deactivate, activate, and assign one main branch', async ({ page }, testInfo) => {
    const errors = monitorRuntime(page);
    await loginAs(page, 'ADMIN');
    await openPage(page, 'Branches');
    await page.locator('#branchSearch').fill('Ntinda');
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await expect(page.locator('tbody')).toContainText('Ntinda Branch');
    await page.getByRole('button', { name: 'Reset Filters' }).click();
    await page.getByRole('button', { name: 'Add Branch', exact: true }).first().click();
    const modal = page.locator('#appModal');
    await expect(modal).toBeVisible();
    await modal.locator('#branchName').fill('Audit Branch');
    await modal.locator('#branchCode').fill('AUD');
    await modal.locator('#branchPhone').fill('+256 700 111 222');
    await modal.locator('#branchEmail').fill('audit@example.test');
    await modal.locator('#branchAddress').fill('Audit Road, Kampala');
    await modal.getByRole('button', { name: 'Add Branch', exact: true }).click();
    await expect(modal).toBeHidden();
    let row = page.locator('tbody tr').filter({ hasText: 'Audit Branch' });
    await expect(row).toContainText('Active');
    await expect(page.getByLabel('Active branch').locator('option', { hasText: 'Audit Branch' })).toHaveCount(1);
    expect(await page.evaluate(() => window.PharmaCareState.mockBranches.filter(branch => branch.code === 'AUD').length)).toBe(1);
    await expect(page.locator('.app-toast').filter({ hasText: 'Branch added successfully.' })).toHaveCount(1);

    await row.getByRole('button', { name: 'Edit Audit Branch' }).click();
    await modal.locator('#branchName').fill('Audit Branch Renamed');
    await modal.locator('#branchPhone').fill('+256 700 333 444');
    await modal.getByRole('button', { name: 'Save Changes' }).click();
    await expect(modal).toBeHidden();
    row = page.locator('tbody tr').filter({ hasText: 'Audit Branch Renamed' });
    await expect(row).toContainText('+256 700 333 444');

    await row.getByRole('button', { name: 'Deactivate Audit Branch Renamed' }).click();
    await page.locator('#confirmModal').getByRole('button', { name: 'Deactivate' }).click();
    await expect(row).toContainText('Inactive');
    const inactiveGuard = await page.evaluate(() => {
      const state = window.PharmaCareState;
      const branch = state.mockBranches.find(row => row.code === 'AUD');
      return { accepted: state.setActiveBranch(branch.id), active: state.activeBranchId };
    });
    expect(inactiveGuard).toEqual({ accepted: false, active: 1 });
    await row.getByRole('button', { name: 'Activate Audit Branch Renamed' }).click();
    await page.locator('#confirmModal').getByRole('button', { name: 'Activate' }).click();
    await expect(row).toContainText('Active');

    await page.getByRole('button', { name: 'Add Branch', exact: true }).first().click();
    await modal.locator('#branchName').fill('Duplicate Code Branch');
    await modal.locator('#branchCode').fill('MAIN');
    await modal.locator('#branchAddress').fill('Duplicate Road');
    await modal.getByRole('button', { name: 'Add Branch', exact: true }).click();
    await expect(modal.getByText('Branch code must be unique.')).toBeVisible();
    await modal.getByRole('button', { name: 'Cancel' }).click();

    const mainRow = page.locator('tbody tr').filter({ hasText: 'Main Branch' }).first();
    await mainRow.getByRole('button', { name: /Deactivate Main Branch/ }).click();
    await expect(page.getByText('Assign another active branch as the Main Branch before deactivating this branch.')).toBeVisible();

    await row.getByRole('button', { name: 'Edit Audit Branch Renamed' }).click();
    await modal.locator('#branchMain').check();
    await modal.getByRole('button', { name: 'Save Changes' }).click();
    const invariant = await page.evaluate(() => ({
      mains: window.PharmaCareState.mockBranches.filter(branch => branch.isMain).map(branch => branch.id),
      activeMains: window.PharmaCareState.mockBranches.filter(branch => branch.isMain && branch.status === 'Active').length
    }));
    expect(invariant.mains).toHaveLength(1);
    expect(invariant.activeMains).toBe(1);

    await page.locator('tbody tr').filter({ hasText: 'Main Branch' }).getByRole('button', { name: 'Edit Main Branch' }).click();
    await modal.locator('#branchMain').check();
    await modal.getByRole('button', { name: 'Save Changes' }).click();
    expect(await page.evaluate(() => window.PharmaCareState.mockBranches.filter(branch => branch.isMain).map(branch => branch.id))).toEqual([1]);

    await page.evaluate(() => {
      const state = window.PharmaCareState;
      for (let index = 0; index < 4; index += 1) {
        const id = Math.max(...state.mockBranches.map(branch => branch.id)) + 1;
        state.mockBranches.push({ id, name: `Pagination Branch ${index + 1}`, code: `PG${index + 1}`, phone: '', email: '', address: 'Pagination fixture', status: 'Active', isMain: false, createdAt: new Date().toISOString(), updatedAt: new Date().toISOString() });
      }
      window.PharmaCareApp.refreshPage();
    });
    const next = page.getByRole('button', { name: 'Next' });
    await expect(next).toBeEnabled();
    await next.click();
    await expect(page.locator('.table-footer')).toContainText('of 7 branches');
    await takeAuditScreenshot(page, testInfo, 'branch-management-main-invariant');
    expectNoRuntimeErrors(errors);
  });
});
