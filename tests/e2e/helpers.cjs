const { expect } = require('playwright/test');

const accounts = {
  ADMIN: { email: 'admin@demo.local', password: 'DemoPass123!' },
  PHARMACIST: { email: 'pharmacist@demo.local', password: 'DemoPass123!' },
  CASHIER: { email: 'cashier@demo.local', password: 'DemoPass123!' }
};

function monitorRuntime(page) {
  const errors = [];
  page.on('pageerror', error => errors.push(`pageerror: ${error.message}`));
  page.on('console', message => {
    if (message.type() === 'error' && !/^Failed to load resource:/i.test(message.text())) {
      errors.push(`console: ${message.text()}`);
    }
  });
  page.on('requestfailed', request => {
    const url = new URL(request.url());
    if (url.hostname === '127.0.0.1') errors.push(`request failed: ${url.pathname} (${request.failure()?.errorText || 'unknown'})`);
  });
  page.on('response', response => {
    const url = new URL(response.url());
    if (url.hostname === '127.0.0.1' && response.status() >= 400) {
      errors.push(`response ${response.status()}: ${url.pathname}`);
    }
  });
  return errors;
}

async function loginAs(page, role = 'ADMIN') {
  const account = accounts[role];
  await page.goto('/login.html');
  await page.getByLabel('Email address').fill(account.email);
  await page.getByLabel('Password', { exact: true }).fill(account.password);
  await page.getByRole('button', { name: 'Sign In' }).click();
  await expect(page).toHaveURL(/index\.html/);
  await expect(page.locator('#pageContent h1')).toBeVisible();
}

async function openPage(page, label) {
  const link = page.getByRole('button', { name: label, exact: true }).first();
  if (!(await link.isVisible())) {
    const group = page.locator('.nav-group-toggle').filter({ hasText: label }).first();
    if (await group.count()) await group.click();
  }
  await link.click();
}

async function chooseBranch(page, name) {
  const selector = page.getByLabel('Active branch');
  await selector.selectOption({ label: name });
  await expect(selector.locator('option:checked')).toHaveText(name);
}

async function takeAuditScreenshot(page, testInfo, name, fullPage = true) {
  const path = testInfo.outputPath(`${name}.png`);
  await page.screenshot({ path, fullPage });
  await testInfo.attach(name, { path, contentType: 'image/png' });
}

function expectNoRuntimeErrors(errors, allowExternal = true) {
  const actionable = errors.filter(message => {
    if (!allowExternal) return true;
    return !/cdn\.jsdelivr\.net|unpkg\.com|ERR_(NAME_NOT_RESOLVED|INTERNET_DISCONNECTED|CONNECTION)/i.test(message);
  });
  expect(actionable, actionable.join('\n')).toEqual([]);
}

module.exports = { accounts, monitorRuntime, loginAs, openPage, chooseBranch, takeAuditScreenshot, expectNoRuntimeErrors };
