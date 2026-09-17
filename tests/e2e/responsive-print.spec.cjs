const { test, expect } = require('./audit-test.cjs');
const { loginAs, openPage, chooseBranch, takeAuditScreenshot } = require('./helpers.cjs');

const viewports = [
  { name: 'desktop-1440', width: 1440, height: 900 },
  { name: 'laptop-1366', width: 1366, height: 768 },
  { name: 'laptop-1280', width: 1280, height: 720 },
  { name: 'tablet', width: 768, height: 1024 },
  { name: 'mobile-375', width: 375, height: 812 },
  { name: 'mobile-390', width: 390, height: 844 },
  { name: 'mobile-430', width: 430, height: 932 }
];

test('key branch workflows remain usable at desktop, laptop, tablet, and mobile widths', async ({ page }, testInfo) => {
  await loginAs(page, 'ADMIN');
  const receiptId = await page.evaluate(() => window.PharmaCareState.mockReceipts[0].id);
  const routes = ['dashboard', 'stock', 'purchases', 'sales-history', 'pos', 'prescription-details/601', 'low-stock', 'expiry-alerts', 'branches', `sale-receipt/${receiptId}`];
  for (const viewport of viewports) {
    await page.setViewportSize({ width: viewport.width, height: viewport.height });
    for (const route of routes) {
      await page.goto(`/index.html#${route}`);
      await expect(page.locator('#pageContent')).not.toBeEmpty();
      const overflow = await page.evaluate(() => ({ page: document.documentElement.scrollWidth, viewport: document.documentElement.clientWidth }));
      expect(overflow.page, `${viewport.name} overflow at #${route}`).toBeLessThanOrEqual(overflow.viewport + 1);
    }
    await page.goto('/index.html#dashboard');
    const branch = page.getByLabel('Active branch');
    const branchBox = await branch.boundingBox();
    expect(branchBox.x + branchBox.width).toBeLessThanOrEqual(viewport.width + 1);
    if (viewport.name === 'desktop-1440') {
      await takeAuditScreenshot(page, testInfo, 'admin-main-dashboard');
      await chooseBranch(page, 'Ntinda Branch');
      await takeAuditScreenshot(page, testInfo, 'admin-ntinda-dashboard');
      await page.goto('/index.html#stock');
      await takeAuditScreenshot(page, testInfo, 'current-stock-ntinda');
      await chooseBranch(page, 'Main Branch');
    }
    await page.goto('/index.html#stock');
    await expect(page.locator('#pageContent h1')).toHaveText('Current Stock');
    const tableOverflow = await page.locator('.table-responsive').first().evaluate(element => ({ client: element.clientWidth, scroll: element.scrollWidth }));
    expect(tableOverflow.client).toBeGreaterThan(0);
    expect(tableOverflow.scroll).toBeGreaterThanOrEqual(tableOverflow.client);
    await takeAuditScreenshot(page, testInfo, `${viewport.name}-current-stock`, true);

    if (viewport.width < 992) {
      for (const active of [
        { route: 'low-stock', group: 'alerts' },
        { route: 'expiry-alerts', group: 'alerts' },
        { route: 'branches', group: 'administration' }
      ]) {
        await page.goto(`/index.html#${active.route}`);
        const scrollBefore = await page.evaluate(() => window.scrollY);
        await page.getByRole('button', { name: 'Open navigation' }).evaluate(button => button.click());
        await expect.poll(() => page.evaluate(({ route, group }) => {
          const item = document.querySelector(`[data-page="${route}"]`);
          const nav = document.querySelector('.sidebar-nav');
          const itemRect = item.getBoundingClientRect();
          const navRect = nav.getBoundingClientRect();
          return { visible: itemRect.top >= navRect.top && itemRect.bottom <= navRect.bottom, expanded: document.querySelector(`[data-group="${group}"]`).getAttribute('aria-expanded') };
        }, active)).toEqual({ visible: true, expanded: 'true' });
        expect(await page.evaluate(() => window.scrollY)).toBe(scrollBefore);
        await page.getByRole('button', { name: 'Close navigation' }).evaluate(button => button.click());
        if (viewport.name === 'mobile-390' && active.route === 'low-stock') await takeAuditScreenshot(page, testInfo, 'low-stock-mobile');
      }
    }
    if (viewport.name === 'desktop-1440' || viewport.name === 'mobile-390') {
      await page.goto('/index.html#branches');
      await takeAuditScreenshot(page, testInfo, `branches-${viewport.name}`);
    }
  }
});

test('footer stays in normal document flow below long and short content', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await loginAs(page, 'ADMIN');
  for (const route of ['dashboard', 'purchase-details/1', 'branches']) {
    await page.goto(`/index.html#${route}`);
    await expect(page.locator('#appFooter')).toBeVisible();
    const geometry = await page.evaluate(() => {
      const footer = document.getElementById('appFooter');
      const content = document.getElementById('pageContent');
      const footerRect = footer.getBoundingClientRect();
      const contentRect = content.getBoundingClientRect();
      const style = getComputedStyle(footer);
      return {
        position: style.position,
        footerTop: footerRect.top + window.scrollY,
        contentBottom: contentRect.bottom + window.scrollY,
        footerBottom: footerRect.bottom + window.scrollY,
        documentBottom: document.documentElement.scrollHeight,
        nestedInContent: Boolean(footer.closest('#pageContent, table, .app-card'))
      };
    });
    expect(geometry.position).toBe('static');
    expect(geometry.nestedInContent).toBeFalsy();
    expect(geometry.footerTop).toBeGreaterThanOrEqual(geometry.contentBottom - 1);
    expect(geometry.footerBottom).toBeGreaterThanOrEqual(geometry.documentBottom - 1);
  }
});

test('receipt print media hides application chrome and preserves receipt identity', async ({ page }, testInfo) => {
  await loginAs(page, 'ADMIN');
  await openPage(page, 'Receipts');
  await page.locator('[data-receipt-view]').first().click();
  await expect(page.locator('.receipt')).toBeVisible();
  await expect(page.locator('.receipt')).toContainText('Main Branch');
  await page.emulateMedia({ media: 'print' });
  const printState = await page.evaluate(() => ({
    sidebar: getComputedStyle(document.getElementById('appSidebar')).display,
    topbar: getComputedStyle(document.getElementById('appTopbar')).display,
    footer: getComputedStyle(document.getElementById('appFooter')).display,
    actions: getComputedStyle(document.querySelector('.receipt-actions')).display,
    receipt: getComputedStyle(document.querySelector('.receipt')).display
  }));
  expect(printState.sidebar).toBe('none');
  expect(printState.topbar).toBe('none');
  expect(printState.footer).toBe('none');
  expect(printState.actions).toBe('none');
  expect(printState.receipt).not.toBe('none');
  await takeAuditScreenshot(page, testInfo, 'receipt-print-media');
});
