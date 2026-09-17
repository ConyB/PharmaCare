const { test, expect } = require('./audit-test.cjs');
const { loginAs, monitorRuntime, expectNoRuntimeErrors } = require('./helpers.cjs');

test('application launches in Chromium and authenticates', async ({ page }) => {
  const errors = monitorRuntime(page);
  await loginAs(page, 'ADMIN');
  await expect(page.getByRole('button', { name: /Demo Administrator Administrator/ })).toBeVisible();
  await expect(page.getByLabel('Active branch')).toHaveValue('1');
  expectNoRuntimeErrors(errors);
});
