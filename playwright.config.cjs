const { defineConfig, devices } = require('playwright/test');

// Isolated mode (scripts/e2e-isolated.ps1): the script starts its own server on a test-only database and port,
// so Playwright must neither start nor reuse one. Specs that write records only run in this mode.
const isolated = process.env.E2E_ISOLATED === '1';
const baseURL = process.env.E2E_BASE_URL || 'http://127.0.0.1:8000';

module.exports = defineConfig({
  testDir: './tests/e2e-laravel',
  testMatch: '**/*.spec.cjs',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  timeout: 30_000,
  expect: { timeout: 5_000 },
  outputDir: 'test-results/artifacts',
  reporter: [
    ['list'],
    ['html', { outputFolder: 'test-results/html-report', open: 'never' }]
  ],
  webServer: isolated ? undefined : {
    command: 'php artisan serve --host=127.0.0.1 --port=8000',
    url: 'http://127.0.0.1:8000/up',
    reuseExistingServer: true,
    timeout: 60_000
  },
  use: {
    baseURL,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure'
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] }
    }
  ]
});
