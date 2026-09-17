const { test, expect } = require('./audit-test.cjs');
const { loginAs, monitorRuntime, chooseBranch, expectNoRuntimeErrors, takeAuditScreenshot } = require('./helpers.cjs');
test.setTimeout(60_000);

// Test-only credentials remain inside this fixture and are not shown in UI artifacts or reports.
const accounts = {
  admin: { email: 'profile.audit.admin@example.test', username: 'profileauditadmin', password: 'ProfileAudit16!' },
  cashier: { email: 'profile.audit.cashier@example.test', username: 'profileauditcashier', password: 'ProfileAudit16!' },
  pharmacist: { email: 'profile.audit.pharmacist@example.test', username: 'profileauditpharmacist', password: 'ProfileAudit16!' }
};

async function login(page, identity, password, succeeds = true) {
  await page.goto('/login.html');
  await page.getByLabel('Email address').fill(identity);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign In' }).click();
  if (succeeds) await expect(page).toHaveURL(/index\.html/);
  else await expect(page.locator('#loginError')).toBeVisible();
}
async function clearAuth(page) { await page.evaluate(() => { sessionStorage.removeItem('pharmacare-demo-role'); sessionStorage.removeItem('pharmacare-demo-user-id'); }); }
async function logout(page) { await page.locator('#accountTrigger').click(); await page.getByRole('menuitem', { name: 'Logout' }).click(); await page.locator('#confirmModal').getByRole('button', { name: 'Log Out' }).click(); await expect(page).toHaveURL(/login\.html/); }
async function openProfile(page) { await page.locator('#accountTrigger').click(); await page.getByRole('menuitem', { name: 'My Profile' }).click(); await expect(page.locator('#profileTitle')).toHaveText('My Profile'); }
async function seedAccounts(page) {
  await loginAs(page, 'ADMIN');
  await page.evaluate(seed => {
    const state = window.PharmaCareState;
    const add = (key, name, roleId, branchId) => {
      if (state.mockUsers.some(user => user.email === seed[key].email)) return;
      const id = Math.max(...state.mockUsers.map(user => user.id)) + 1, source = seed[key];
      state.mockUsers.push({ id, roleId, branchId, status: 'Active', name, initials: name.split(' ').map(part => part[0]).join(''), email: source.email, username: source.username, phone: '+256 700 991 000', password: source.password, profileImage: null, lastLoginAt: null, createdAt: new Date().toISOString(), updatedAt: new Date().toISOString() });
    };
    add('admin', 'Profile Audit Administrator', 1, null); add('cashier', 'Profile Audit Cashier', 3, 1); add('pharmacist', 'Profile Audit Pharmacist', 2, 2); state.persist();
  }, accounts);
  await clearAuth(page);
}
const businessSnapshot = page => page.evaluate(() => {
  const state = window.PharmaCareState;
  return JSON.stringify({ sales: state.mockSales.map(x => [x.id, x.userId, x.branchId]), purchases: state.mockPurchases.map(x => [x.id, x.createdBy, x.receivedBy, x.branchId]), batches: state.mockBatches.map(x => [x.id, x.quantityRemaining, x.branchId]), movements: state.mockStockMovements.map(x => [x.id, x.userId, x.branchId]), receipts: state.mockReceipts.map(x => [x.id, x.branchId]), prescriptions: state.mockPrescriptions.map(x => [x.id, x.branchId]) });
});

test('authenticated profiles resolve only the current user and deny unauthenticated access', async ({ page }, testInfo) => {
  const errors = monitorRuntime(page); await seedAccounts(page);
  await login(page, accounts.admin.email, accounts.admin.password); await chooseBranch(page, 'Ntinda Branch'); await openProfile(page);
  await expect(page.locator('.profile-hero')).toContainText('Profile Audit Administrator'); await expect(page.locator('.profile-access-card')).toContainText('Organization-wide'); await expect(page.locator('.profile-access-card')).toContainText('Ntinda Branch'); await takeAuditScreenshot(page, testInfo, 'administrator-profile');
  await logout(page); await page.goto('/index.html#profile'); await expect(page).toHaveURL(/login\.html/);
  await login(page, accounts.cashier.email, accounts.cashier.password); await openProfile(page); await expect(page.locator('.profile-hero')).toContainText('Profile Audit Cashier'); await expect(page.locator('.profile-access-card')).toContainText('Main Branch'); await page.goto('/index.html#profile/1'); await expect(page).toHaveURL(/#profile$/); await expect(page.locator('.profile-hero')).toContainText('Profile Audit Cashier'); await takeAuditScreenshot(page, testInfo, 'cashier-profile');
  await logout(page); await login(page, accounts.pharmacist.email, accounts.pharmacist.password); await openProfile(page); await expect(page.locator('.profile-hero')).toContainText('Profile Audit Pharmacist'); await expect(page.locator('.profile-access-card')).toContainText('Ntinda Branch'); await takeAuditScreenshot(page, testInfo, 'pharmacist-profile');
  expectNoRuntimeErrors(errors);
});

test('self-edit is synchronized, authorization-safe, normalized, and business-history immutable', async ({ page }) => {
  const errors = monitorRuntime(page); await seedAccounts(page); await login(page, accounts.cashier.email, accounts.cashier.password);
  const beforeBusiness = await businessSnapshot(page);
  const before = await page.evaluate(() => { const s = window.PharmaCareState, u = s.currentUser; return { id: u.id, roleId: u.roleId, branchId: u.branchId, status: u.status, activeBranchId: s.activeBranchId, count: s.mockUsers.length, name: u.name }; });
  await openProfile(page); await page.getByRole('button', { name: 'Save Changes', exact: true }).click(); await expect(page.locator('.app-toast').last()).toContainText('Profile updated successfully.'); await page.waitForTimeout(400); await page.locator('#profileName').fill('Unsaved Profile Name'); await page.getByRole('button', { name: 'Dashboard', exact: true }).click(); await openProfile(page); await expect(page.locator('#profileName')).toHaveValue(before.name);
  await page.locator('#profileName').fill('  Profile   Audit Cashier Updated  '); await page.locator('#profilePhone').fill('+256 700 991 123'); await page.locator('#profileEmail').fill('  profile.audit.cashier.updated@example.test '); await page.locator('#profileUsername').fill('ProfileAuditCashierUpdated'); await page.evaluate(() => { const original = window.PharmaCareComponents.showToast; window.__profileSuccessToasts = 0; window.PharmaCareComponents.showToast = (...args) => { if (args[1] === 'Profile updated successfully.') window.__profileSuccessToasts += 1; return original(...args); }; }); await page.getByRole('button', { name: 'Save Changes', exact: true }).dblclick();
  expect(await page.evaluate(() => window.__profileSuccessToasts)).toBe(1); await expect(page.locator('.account-copy strong')).toHaveText('Profile Audit Cashier Updated');
  const updated = await page.evaluate(() => { const s = window.PharmaCareState, u = s.currentUser; return { id: u.id, roleId: u.roleId, branchId: u.branchId, status: u.status, activeBranchId: s.activeBranchId, count: s.mockUsers.length, name: u.name, email: u.email, username: u.username }; });
  expect(updated).toEqual({ ...before, name: 'Profile Audit Cashier Updated', email: 'profile.audit.cashier.updated@example.test', username: 'ProfileAuditCashierUpdated' });
  await page.waitForTimeout(400);
  const toastCount = await page.locator('.app-toast').count(); await page.locator('#profileEmail').fill(accounts.admin.email.toUpperCase()); await page.getByRole('button', { name: 'Save Changes', exact: true }).click(); await expect(page.locator('[data-error-for="email"]')).toContainText('unique'); expect(await page.locator('.app-toast').count()).toBe(toastCount); expect(await page.evaluate(() => window.PharmaCareState.currentUser.email)).toBe(updated.email);
  await page.locator('#profileEmail').fill(updated.email); await page.locator('#profileUsername').fill(accounts.admin.username.toUpperCase()); await page.getByRole('button', { name: 'Save Changes', exact: true }).click(); await expect(page.locator('[data-error-for="username"]')).toContainText('unique'); expect(await page.evaluate(() => window.PharmaCareState.currentUser.username)).toBe(updated.username);
  await page.evaluate(() => document.getElementById('profileInformationForm').insertAdjacentHTML('beforeend', '<input name="roleId" value="1"><input name="branchId" value="2"><input name="status" value="Inactive">'));
  await page.locator('#profileEmail').fill(updated.email); await page.locator('#profileUsername').fill(updated.username); await page.getByRole('button', { name: 'Save Changes', exact: true }).click(); expect(await page.evaluate(() => { const s = window.PharmaCareState, u = s.currentUser; return [u.roleId, u.branchId, u.status, s.activeBranchId]; })).toEqual([before.roleId, before.branchId, before.status, before.activeBranchId]); expect(await businessSnapshot(page)).toBe(beforeBusiness);
  await logout(page); await login(page, accounts.cashier.email, accounts.cashier.password, false); await login(page, updated.email, accounts.cashier.password); await openProfile(page); await expect(page.locator('#profileName')).toHaveValue(updated.name);
  await logout(page); await login(page, accounts.admin.email, accounts.admin.password); await page.getByRole('button', { name: 'Users', exact: true }).click(); await page.locator('#userSearch').fill(updated.email); await expect(page.locator('tbody tr')).toHaveCount(1); await expect(page.locator('tbody')).toContainText(updated.name); expect(await page.evaluate(data => { const u = window.PharmaCareState.mockUsers.find(x => x.email === data.email); return { id: u.id, count: window.PharmaCareState.mockUsers.filter(x => x.id === u.id).length }; }, updated)).toEqual({ id: before.id, count: 1 });
  expectNoRuntimeErrors(errors);
});

test('password verification, policy, privacy, toggles, persistence, and reauthentication are secure', async ({ page }) => {
  const errors = monitorRuntime(page); await seedAccounts(page); await login(page, accounts.pharmacist.email, accounts.pharmacist.password); await openProfile(page);
  const before = await page.evaluate(() => { const u = window.PharmaCareState.currentUser; return { id: u.id, roleId: u.roleId, branchId: u.branchId, status: u.status, password: u.password }; });
  await expect(page.locator('#currentPassword')).toHaveValue(''); await expect(page.locator('#newPassword')).toHaveValue(''); await expect(page.locator('#confirmNewPassword')).toHaveValue(''); await expect(page.locator('#pageContent')).not.toContainText(before.password);
  for (const id of ['currentPassword', 'newPassword', 'confirmNewPassword']) { const button = page.locator(`[data-password-toggle="${id}"]`); await button.click(); await expect(page.locator(`#${id}`)).toHaveAttribute('type', 'text'); await expect(button).toHaveAccessibleName(/Hide/); await button.click(); await expect(page.locator(`#${id}`)).toHaveAttribute('type', 'password'); await expect(button).toHaveAccessibleName(/Show/); }
  await page.locator('#currentPassword').fill('not-the-current-password'); await page.locator('#newPassword').fill('ValidNewPassword16!'); await page.locator('#confirmNewPassword').fill('ValidNewPassword16!'); await page.getByRole('button', { name: 'Change Password', exact: true }).click(); await expect(page.locator('[data-error-for="currentPassword"]')).toContainText('incorrect'); expect(await page.evaluate(() => window.PharmaCareState.currentUser.password)).toBe(before.password);
  await page.locator('#currentPassword').fill(before.password); await page.locator('#confirmNewPassword').fill('DifferentPassword16!'); await page.getByRole('button', { name: 'Change Password', exact: true }).click(); await expect(page.locator('[data-error-for="confirmNewPassword"]')).toContainText('do not match'); expect(await page.evaluate(() => window.PharmaCareState.currentUser.password)).toBe(before.password);
  await page.locator('#newPassword').fill('short'); await page.locator('#confirmNewPassword').fill('short'); await page.getByRole('button', { name: 'Change Password', exact: true }).click(); await expect(page.locator('[data-error-for="newPassword"]')).toContainText('at least 8 characters'); expect(await page.evaluate(() => window.PharmaCareState.currentUser.password)).toBe(before.password);
  await page.locator('#currentPassword').fill(before.password); await page.locator('#newPassword').fill('ValidNewPassword16!'); await page.locator('#confirmNewPassword').fill('ValidNewPassword16!'); await page.getByRole('button', { name: 'Change Password', exact: true }).click(); await expect(page.locator('.app-toast').filter({ hasText: 'Password changed successfully.' })).toHaveCount(1); await expect(page.locator('#currentPassword')).toHaveValue(''); await expect(page.locator('#newPassword')).toHaveValue(''); await expect(page.locator('#confirmNewPassword')).toHaveValue(''); expect(await page.evaluate(() => { const u = window.PharmaCareState.currentUser; return { id: u.id, roleId: u.roleId, branchId: u.branchId, status: u.status }; })).toEqual({ id: before.id, roleId: before.roleId, branchId: before.branchId, status: before.status }); await page.reload(); await expect(page.locator('#profileTitle')).toBeVisible();
  await logout(page); await login(page, accounts.pharmacist.email, before.password, false); await login(page, accounts.pharmacist.email, 'ValidNewPassword16!'); await openProfile(page); expect(errors.some(message => message.includes(before.password) || message.includes('ValidNewPassword16!'))).toBeFalsy(); expectNoRuntimeErrors(errors);
});

test('branch/session isolation, inactive denial, accessibility, responsive layout, and clean navigation hold', async ({ page }, testInfo) => {
  const errors = monitorRuntime(page); await seedAccounts(page); await login(page, accounts.admin.email, accounts.admin.password); await chooseBranch(page, 'Ntinda Branch'); await openProfile(page); await expect(page.locator('.profile-access-card')).toContainText('Organization-wide'); await expect(page.locator('.profile-access-card')).not.toContainText('All Branches'); await page.getByRole('button', { name: 'Dashboard', exact: true }).click(); expect(await page.evaluate(() => window.PharmaCareState.activeBranchId)).toBe(2);
  await logout(page); await login(page, accounts.cashier.email, accounts.cashier.password); await openProfile(page); await expect(page.locator('.topbar-branch-readonly')).toContainText('Main Branch'); await page.locator('#profileName').focus(); await page.keyboard.press('Tab'); await expect(page.locator('#profileEmail')).toBeFocused(); expect(await page.evaluate(() => window.PharmaCareState.activeBranchId)).toBe(1);
  for (const viewport of [{ width: 1440, height: 900 }, { width: 1366, height: 768 }, { width: 1280, height: 720 }, { width: 768, height: 1024 }, { width: 375, height: 812 }, { width: 390, height: 844 }, { width: 430, height: 932 }]) { await page.setViewportSize(viewport); await page.reload(); await expect(page.locator('#profileTitle')).toBeVisible(); await expect(page.locator('#profileInformationForm')).toBeVisible(); await expect(page.locator('#profileSecurity')).toBeVisible(); expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBeTruthy(); }
  await takeAuditScreenshot(page, testInfo, 'mobile-profile');
  await page.evaluate(() => { const user = window.PharmaCareState.currentUser; user.status = 'Inactive'; window.PharmaCareState.persist(); }); await page.reload(); await expect(page).toHaveURL(/login\.html/); await page.goto('/index.html#profile'); await expect(page).toHaveURL(/login\.html/); expectNoRuntimeErrors(errors);
});
