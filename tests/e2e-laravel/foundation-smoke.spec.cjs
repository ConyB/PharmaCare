const { test, expect } = require('playwright/test');

test('foundation check page loads the frozen assets without errors', async ({ page }) => {
  const problems = [];
  page.on('pageerror', error => problems.push(error.message));
  page.on('console', message => {
    if (message.type() === 'error') problems.push(message.text());
  });
  page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  page.on('response', response => {
    if (response.status() >= 400) problems.push(`${response.url()} returned ${response.status()}`);
  });

  await page.goto('/foundation-check');
  await expect(page).toHaveTitle('Foundation Check | JOCINA Pharmacy');
  await expect(page.locator('#foundation-check-heading')).toBeVisible();

  const stylesApplied = await page.locator('.btn-primary').first().evaluate(
    element => getComputedStyle(element).backgroundColor !== 'rgba(0, 0, 0, 0)'
  );
  expect(stylesApplied).toBe(true);

  await expect(page.locator('svg.lucide').first()).toBeVisible();
  expect(problems).toEqual([]);
});
