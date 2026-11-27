const { test, expect } = require('playwright/test');

function watchProblems(page) {
  const problems = [];
  page.on('pageerror', error => problems.push(error.message));
  page.on('console', message => {
    if (message.type() === 'error') problems.push(message.text());
  });
  page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  page.on('response', response => {
    if (response.status() >= 400) problems.push(`${response.url()} returned ${response.status()}`);
  });
  return problems;
}

test('the login page loads without console errors or failed assets', async ({ page }) => {
  const problems = watchProblems(page);

  await page.goto('/login');

  await expect(page).toHaveTitle(/^Login \| /);
  await expect(page.locator('#loginForm')).toBeVisible();
  await expect(page.getByText('Development demo accounts')).toHaveCount(0);
  await expect(page.locator('svg.lucide').first()).toBeVisible();
  expect(problems).toEqual([]);
});

test('the password show/hide button works', async ({ page }) => {
  await page.goto('/login');

  await expect(page.locator('#loginPassword')).toHaveAttribute('type', 'password');
  await page.locator('#passwordToggle').click();
  await expect(page.locator('#loginPassword')).toHaveAttribute('type', 'text');
  await page.locator('#passwordToggle').click();
  await expect(page.locator('#loginPassword')).toHaveAttribute('type', 'password');
});

test('empty fields show inline errors without leaving the page', async ({ page }) => {
  await page.goto('/login');
  await page.locator('#loginSubmit').click();

  await expect(page.locator('#loginEmailError')).toHaveText('Enter your email address or username.');
  await expect(page.locator('#loginPasswordError')).toHaveText('Enter your password.');
  await expect(page).toHaveURL(/\/login$/);
});

test('an invalid login shows the generic error', async ({ page }) => {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`nobody-${Date.now()}@example.test`);
  await page.locator('#loginPassword').fill('not-the-password');
  await page.locator('#loginSubmit').click();

  await expect(page.locator('#loginError')).toContainText('The email or password you entered is incorrect.');
  await expect(page).toHaveURL(/\/login$/);
});

test('the forgot-password page does not claim an email was sent', async ({ page }) => {
  const problems = watchProblems(page);

  await page.goto('/forgot-password');
  await page.locator('#resetEmail').fill('someone@example.test');
  await page.locator('#resetSubmit').click();

  await expect(page.getByRole('heading', { name: 'Contact your administrator' })).toBeVisible();
  await expect(page.getByText('Check your inbox')).toHaveCount(0);
  expect(problems).toEqual([]);
});

test('a guest opening the dashboard is sent to login', async ({ page }) => {
  await page.goto('/dashboard');
  await expect(page).toHaveURL(/\/login$/);
});

test('a missing page shows the styled 404 page', async ({ page }) => {
  const response = await page.goto('/no-such-page');
  expect(response.status()).toBe(404);
  await expect(page.getByRole('heading', { name: 'Page not found' })).toBeVisible();
});
