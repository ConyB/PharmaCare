const { test, expect } = require('playwright/test');

// The sidebar keeps its scroll position from page to page and shows the active item (public/assets/js/shell.js).
// The window is short on purpose, so the menu has to scroll. The spec only signs in with the seeded Administrator
// (read-only), but, like the other signed-in specs, it needs the passwords from scripts/e2e-isolated.ps1.
const password = process.env.E2E_ADMIN_PASSWORD;
const ready = Boolean(password && process.env.E2E_ISOLATED === '1');

async function signIn(page) {
  await page.goto('/login');
  await page.locator('#loginEmail').fill('admin@jocina.test');
  await page.locator('#loginPassword').fill(password);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

const nav = page => page.locator('#appSidebar .sidebar-nav');
const link = (page, label) => page.locator('#appSidebar .nav-link-item', { has: page.locator('.nav-link-label', { hasText: new RegExp(`^${label}$`) }) });
const scrollTop = page => nav(page).evaluate(element => element.scrollTop);
const stored = page => page.evaluate(() => sessionStorage.getItem('pharmacare-sidebar-scroll'));

// The active item lies fully inside the visible part of the menu.
async function expectActiveInView(page, label) {
  const active = page.locator('#appSidebar .nav-link-item.active');
  await expect(active.locator('.nav-link-label')).toHaveText(label);
  const rects = await page.evaluate(() => {
    const box = document.querySelector('#appSidebar .sidebar-nav').getBoundingClientRect();
    const item = document.querySelector('#appSidebar .nav-link-item.active').getBoundingClientRect();
    return { itemTop: item.top, itemBottom: item.bottom, boxTop: box.top, boxBottom: box.bottom };
  });
  expect(rects.itemTop).toBeGreaterThanOrEqual(rects.boxTop - 0.5);
  expect(rects.itemBottom).toBeLessThanOrEqual(rects.boxBottom + 0.5);
}

test.describe('Sidebar scroll (desktop, short window)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.use({ viewport: { width: 1366, height: 520 } });

  test('the menu really scrolls in this window', async ({ page }) => {
    await signIn(page);
    expect(await nav(page).evaluate(element => element.scrollHeight - element.clientHeight)).toBeGreaterThan(100);
  });

  test('clicking Users keeps the menu position and shows the active item', async ({ page }) => {
    await signIn(page);
    await nav(page).evaluate(element => { element.scrollTop = element.scrollHeight; });
    const before = await scrollTop(page);
    expect(before).toBeGreaterThan(0);

    await link(page, 'Users').click();
    await expect(page).toHaveURL(/\/users$/);

    // Not back at the top: the same position, and the item is in view.
    expect(Math.abs((await scrollTop(page)) - before)).toBeLessThanOrEqual(1);
    await expectActiveInView(page, 'Users');
    expect(Number(await stored(page))).toBeCloseTo(await scrollTop(page), 0);
  });

  test('the position is applied at once, without an animation', async ({ page }) => {
    await signIn(page);
    await nav(page).evaluate(element => { element.scrollTop = element.scrollHeight; });
    const before = await scrollTop(page);
    await link(page, 'Users').click();
    await expect(page).toHaveURL(/\/users$/);
    // Read right after load: already in place (a smooth scroll would still be moving).
    const first = await scrollTop(page);
    await page.waitForTimeout(400);
    expect(await scrollTop(page)).toBe(first);
    expect(Math.abs(first - before)).toBeLessThanOrEqual(1);
  });

  test('a direct visit (no stored position) shows the active item', async ({ page }) => {
    await signIn(page);
    await page.evaluate(() => sessionStorage.clear());
    await page.goto('/users');

    expect(await scrollTop(page)).toBeGreaterThan(0);
    await expectActiveInView(page, 'Users');
  });

  test('an item near the top still works, and a stored position that hides it is corrected', async ({ page }) => {
    await signIn(page);
    await nav(page).evaluate(element => { element.scrollTop = element.scrollHeight; });
    await page.goto('/medicines'); // Medicines is near the top; the stored position is at the bottom
    await expectActiveInView(page, 'Medicines');

    await page.goto('/dashboard');
    await expectActiveInView(page, 'Dashboard');
    expect(await scrollTop(page)).toBe(0);
  });

  test('a stored value that is not a number is ignored', async ({ page }) => {
    await signIn(page);
    await page.evaluate(() => sessionStorage.setItem('pharmacare-sidebar-scroll', 'not-a-number'));
    await page.goto('/users');

    await expectActiveInView(page, 'Users');
  });
});

test.describe('Sidebar scroll (phone menu)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.use({ viewport: { width: 390, height: 520 } });

  test('the phone menu opens with the active item in view', async ({ page }) => {
    await signIn(page);
    await page.goto('/users');
    await page.locator('#mobileMenuToggle').click();
    await expect(page.locator('#appSidebar')).toHaveClass(/is-mobile-open/);
    await page.waitForTimeout(500); // the menu slides in

    await expectActiveInView(page, 'Users');
    expect(await scrollTop(page)).toBeGreaterThan(0);
  });
});
