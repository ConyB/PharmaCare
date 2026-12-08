const zlib = require('node:zlib');
const { test, expect } = require('playwright/test');
const { modalReady, openModal } = require('./helpers.cjs');
const { execFileSync } = require('node:child_process');

// L19: System Settings (plan D28). These specs CHANGE the organization's settings and upload, replace and remove a logo,
// and they create a category, a medicine, a batch and a sale for the receipt checks, so they only run through
// scripts/e2e-isolated.ps1 (E2E_ISOLATED=1, the throw-away pharmacare_test, random passwords). No password is written
// here: they come from the environment.
//
// The specs after this file (sidebar-scroll, stock-adjustments, stock, suppliers, users) rely on the seeded settings,
// stock.spec.cjs on the 30-day warning window in particular, so the last test puts back every value it found and the
// logo is removed (the start refuses to run if a logo already exists: it would not know how to put it back).
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && process.env.E2E_ISOLATED === '1');

const run = Math.random().toString(36).slice(2, 8).toUpperCase();
const names = { pharmacy: `E2E Pharmacy ${run} & "Co"`, category: `E2E SettingsCat ${run}`, medicine: `E2E SettingsMed ${run}` };
const nextYear = new Date().getFullYear() + 1;

// A real PNG of any size, built from bytes (no image library needed): 8-bit grayscale, every pixel one shade.
const crcTable = Array.from({ length: 256 }, (_, n) => { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; return c >>> 0; });
const crc32 = buffer => { let c = 0xffffffff; for (const byte of buffer) c = crcTable[(c ^ byte) & 0xff] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; };
function png(width, height, shade) {
  const chunk = (type, data) => {
    const length = Buffer.alloc(4); length.writeUInt32BE(data.length);
    const crc = Buffer.alloc(4); crc.writeUInt32BE(crc32(Buffer.concat([Buffer.from(type), data])));
    return Buffer.concat([length, Buffer.from(type), data, crc]);
  };
  const header = Buffer.alloc(13); header.writeUInt32BE(width, 0); header.writeUInt32BE(height, 4); header[8] = 8;
  const rows = Buffer.alloc((width + 1) * height, shade);
  for (let y = 0; y < height; y++) rows[y * (width + 1)] = 0;
  return Buffer.concat([Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]), chunk('IHDR', header), chunk('IDAT', zlib.deflateSync(rows)), chunk('IEND', Buffer.alloc(0))]);
}

async function signIn(page, role = 'admin') {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(`${role}@jocina.test`);
  await page.locator('#loginPassword').fill(passwords[role]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
}

const toast = (page, text) => page.locator('.app-toast', { hasText: text });
const noSidewaysScroll = page => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

async function uploadLogo(page, file) {
  await page.locator('#logoFile').setInputFiles(file);
  await page.locator('#settingsBrand button[type="submit"]', { hasText: 'Save Branding' }).click();
}

// What the settings were before this file ran, read from the form (filled in by the first test).
const original = { name: '', phone: '', email: '', address: '', header: '', footer: '', days: '' };
const shared = { receiptUrl: '', firstLogo: '' };

test.describe('System Settings (L19)', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');
  test.describe.configure({ mode: 'serial' });

  let problems;

  test.beforeEach(async ({ page }) => {
    problems = [];
    page.on('pageerror', error => problems.push(error.message));
    page.on('requestfailed', request => problems.push(`${request.url()} failed`));
  });

  test.afterEach(() => { expect(problems).toEqual([]); });

  test('setup: no logo yet; the saved values are noted; a sale gives a receipt to look at', async ({ page }) => {
    await signIn(page);
    await page.goto('/settings');
    await expect(page).toHaveTitle(/^System Settings \| /);
    await expect(page.locator('.brand-preview img'), 'a logo already exists: this spec cannot put it back, so it stops').toHaveCount(0);
    Object.assign(original, {
      name: await page.locator('#settingName').inputValue(), phone: await page.locator('#settingPhone').inputValue(),
      email: await page.locator('#settingEmail').inputValue(), address: await page.locator('#settingAddress').inputValue(),
      header: await page.locator('#receiptHeader').inputValue(), footer: await page.locator('#receiptFooter').inputValue(),
      days: await page.locator('#expiryWarningDays').inputValue()
    });
    expect(original.name).not.toBe('');

    await page.goto('/categories');
    await openModal(page, page.locator('.page-header-actions [data-modal-open="category-add"]'), '#category-add');
    await page.locator('#category-add-name').fill(names.category);
    await page.locator('#category-add button[type="submit"]').click();
    await expect(toast(page, 'Category added successfully.')).toBeVisible();
    await page.goto('/medicines/create');
    await page.locator('#name').fill(names.medicine);
    await page.locator('#medicine_category_id').selectOption({ label: names.category });
    await page.locator('#dosage_form').selectOption('Tablet');
    await page.locator('#strength').fill('250 mg');
    await page.locator('#unit').selectOption('Pack');
    await page.locator('#selling_price').fill('1500');
    await page.locator('#reorder_level').fill('2');
    await page.locator('form button[type="submit"]').click();
    await expect(toast(page, 'Medicine added successfully.')).toBeVisible();
    await page.goto(`/stock?search=${encodeURIComponent(names.medicine)}`);
    await page.locator('.stock-table tbody tr', { hasText: names.medicine }).locator('a[aria-label^="View stock details"]').click();
    await openModal(page, page.locator('.page-header-actions [data-modal-open="stock-opening"]'), '#stock-opening');
    await page.locator('#stock-opening-batch_number').fill(`SET-${run}`);
    await page.locator('#stock-opening-quantity').fill('10');
    await page.locator('#stock-opening-expiry_date').fill(`${nextYear}-09-01`);
    await page.locator('#stock-opening-unit_cost').fill('500');
    await page.locator('#stock-opening button[type="submit"]').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(toast(page, `Opening stock recorded: batch SET-${run}`)).toBeVisible();

    const sale = execFileSync('php', ['scripts/e2e-sales-fixture.php', names.medicine, '1', 'cashier@jocina.test'], { encoding: 'utf8' }).trim();
    expect(sale).toMatch(/^SAL-\d{4}-\d{6}$/);
    await page.goto(`/receipts?search=${sale}`);
    shared.receiptUrl = await page.locator('.sales-list-table tbody tr', { hasText: sale }).getByRole('link', { name: /^View receipt / }).getAttribute('href');
    expect(shared.receiptUrl).toMatch(/\/receipts\/\d+$/);
  });

  test('the Administrator opens System Settings from the account menu; the page fits a phone', async ({ page }) => {
    await signIn(page);
    await page.locator('#accountTrigger').click();
    await page.locator('#accountDropdown a', { hasText: 'System Settings' }).click();
    await expect(page).toHaveURL(/\/settings$/);
    await expect(page.locator('#appSidebar a.nav-link-item[title="System Settings"]')).toHaveAttribute('aria-current', 'page');
    await expect(page.locator('.settings-card h2')).toHaveText(['Pharmacy Profile', 'Receipt Settings', 'Inventory & Expiry', 'Branding']);
    // Loaded at phone width (as receipts.spec.cjs does): measuring right after a resize catches the sidebar mid-slide.
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/settings');
    await expect(page.locator('#settingsBrand')).toBeVisible();
    expect(await noSidewaysScroll(page)).toBe(true);
  });

  test('Pharmacy Profile: a bad email is refused inline with the toast; a new name shows at once in the sidebar and the title', async ({ page }) => {
    await signIn(page);
    await page.goto('/settings');
    await page.locator('#settingEmail').fill('not-an-email');
    await page.locator('#settingsProfile button[type="submit"]').click();
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    await expect(page.locator('#settingEmail')).toHaveClass(/is-invalid/);
    await expect(page.locator('[data-error-for="email"]')).toHaveText('Enter a valid email address.');
    await expect(page.locator('#settingEmail')).toHaveValue('not-an-email');
    await page.locator('#settingEmail').fill('');
    await expect(page.locator('#settingEmail')).not.toHaveClass(/is-invalid/);

    await page.locator('#settingName').fill(names.pharmacy);
    await page.locator('#settingEmail').fill('Shop@Example.TEST');
    await page.locator('#settingsProfile button[type="submit"]').click();
    await expect(toast(page, 'Pharmacy profile updated successfully.')).toBeVisible();
    await expect(page.locator('#settingEmail')).toHaveValue('shop@example.test');
    await expect(page.locator('.brand-copy strong')).toHaveText(names.pharmacy);
    await expect(page).toHaveTitle(`System Settings | ${names.pharmacy}`);
  });

  test('Receipt Settings and Inventory & Expiry save; the receipt shows the new header and footer', async ({ page }) => {
    await signIn(page);
    await page.goto('/settings');
    await page.locator('#receiptHeader').fill(`Plot ${run}\nKampala Road`);
    await page.locator('#receiptFooter').fill(`Thank you ${run}`);
    await page.locator('#settingsReceipt button[type="submit"]').click();
    await expect(toast(page, 'Receipt settings updated successfully.')).toBeVisible();

    await page.locator('#expiryWarningDays').fill('0');
    await page.locator('#settingsInventory button[type="submit"]').click();
    await expect(page.locator('[data-error-for="expiry_warning_days"]')).toHaveText('Enter a whole number from 1 to 365.');
    await page.locator('#expiryWarningDays').fill('60');
    await page.locator('#settingsInventory button[type="submit"]').click();
    await expect(toast(page, 'Inventory settings updated successfully.')).toBeVisible();
    await expect(page.locator('#expiryWarningDays')).toHaveValue('60');

    await page.goto(shared.receiptUrl);
    const receipt = page.locator('.receipt');
    await expect(receipt.locator('h1')).toHaveText(names.pharmacy);
    await expect(receipt).toContainText(`Plot ${run}`);
    await expect(receipt).toContainText('Kampala Road');
    await expect(receipt).toContainText(`Thank you ${run}`);
  });

  test('Branding: wrong files are refused and the button stays usable; a PNG becomes the logo everywhere', async ({ page }) => {
    await signIn(page);
    await page.goto('/settings');

    // The browser's own checks (settings-page.js): nothing chosen, then a GIF. The button is not locked afterwards.
    await page.locator('#settingsBrand button[type="submit"]', { hasText: 'Save Branding' }).click();
    await expect(page.locator('[data-error-for="logo_file"]')).toHaveText('Choose a logo image.');
    await uploadLogo(page, { name: 'logo.gif', mimeType: 'image/gif', buffer: Buffer.from('GIF89a') });
    await expect(page.locator('[data-error-for="logo_file"]')).toHaveText('Use PNG, JPG or WEBP up to 1 MB.');
    await expect(page.locator('#settingsBrand button[type="submit"]', { hasText: 'Save Branding' })).toBeEnabled();

    // A text file named .png passes the browser check (its type comes from the name) and is refused by the server.
    await uploadLogo(page, { name: 'logo.png', mimeType: 'image/png', buffer: Buffer.from('just some text') });
    await expect(toast(page, 'Please correct the highlighted fields.')).toBeVisible();
    await expect(page.locator('[data-error-for="logo_file"]')).toHaveText('Use PNG, JPG or WEBP up to 1 MB.');
    await expect(page.locator('.brand-preview img')).toHaveCount(0);

    // The bundled JOCINA logo (751 KB, 1254 x 1254): within 1 MB and 2000 x 2000.
    await uploadLogo(page, 'public/assets/images/JOCINA_logo.png');
    await expect(toast(page, 'Branding updated successfully.')).toBeVisible();
    const preview = page.locator('.brand-preview img');
    await expect(preview).toHaveAttribute('alt', `${names.pharmacy} logo`);
    shared.firstLogo = await preview.getAttribute('src');
    expect(shared.firstLogo).toMatch(/\/branding\/logo\/[A-Za-z0-9]{40}\.png$/);
    expect(await preview.evaluate(image => image.complete && image.naturalWidth)).toBe(1254);
    await expect(page.locator('#appSidebar .brand-mark img')).toHaveAttribute('src', shared.firstLogo);
    await expect(page.locator('#settingsBrand .btn-outline-danger')).toHaveText('Remove Logo');

    // After logging out, the sign-in page shows it too (one organization in this database).
    await page.locator('#accountTrigger').click();
    await page.locator('#logoutButton').click();
    await modalReady(page, '#confirmModal');
    await page.locator('#confirmModalAction').click();
    await expect(page).toHaveURL(/\/login$/);
    // The sign-in page shows the brand twice (the wide-screen panel and the phone header).
    const authLogos = page.locator('.auth-custom-logo');
    await expect(authLogos).toHaveCount(2);
    for (const logo of await authLogos.all()) {
      await expect(logo).toHaveAttribute('src', shared.firstLogo);
    }
    expect(await authLogos.first().evaluate(image => image.complete && image.naturalWidth)).toBe(1254);
  });

  test('the receipt logo is limited in size on screen and in print', async ({ page, context }) => {
    // Stands in for the print dialog the print page opens on load (as receipts.spec.cjs does).
    await context.addInitScript(() => { window.print = () => {}; });
    await signIn(page);
    await page.goto(shared.receiptUrl);
    const logo = page.locator('.receipt-logo');
    await expect(logo).toHaveAttribute('src', shared.firstLogo);
    await expect(logo).toHaveAttribute('alt', `${names.pharmacy} logo`);
    let box = await logo.boundingBox();
    expect(box.width).toBeLessThanOrEqual(110.5);
    expect(box.height).toBeLessThanOrEqual(100.5);

    await page.goto(`${shared.receiptUrl}/print`);
    await page.emulateMedia({ media: 'print' });
    box = await page.locator('.receipt-logo').boundingBox();
    expect(box.width).toBeLessThanOrEqual(85.5);
    expect(box.height).toBeLessThanOrEqual(75.5);
  });

  test('replacing the logo: the new one shows, the old address answers 404', async ({ page }) => {
    await signIn(page);
    await page.goto('/settings');
    await uploadLogo(page, { name: 'second.png', mimeType: 'image/png', buffer: png(120, 120, 0xc0) });
    await expect(toast(page, 'Branding updated successfully.')).toBeVisible();
    const second = await page.locator('.brand-preview img').getAttribute('src');
    expect(second).not.toBe(shared.firstLogo);
    expect((await page.request.get(shared.firstLogo)).status()).toBe(404);
    const answer = await page.request.get(second);
    expect(answer.status()).toBe(200);
    expect(answer.headers()['content-type']).toBe('image/png');
    expect(answer.headers()['x-content-type-options']).toBe('nosniff');
    shared.firstLogo = second;
  });

  test('Remove Logo: the initials come back and the old address answers 404', async ({ page }) => {
    await signIn(page);
    await page.goto('/settings');
    await page.locator('#settingsBrand .btn-outline-danger', { hasText: 'Remove Logo' }).click();
    await expect(toast(page, 'Logo removed successfully.')).toBeVisible();
    await expect(page.locator('.brand-preview img')).toHaveCount(0);
    await expect(page.locator('.brand-preview span')).toHaveText(names.pharmacy.slice(0, 2).toUpperCase());
    await expect(page.locator('#settingsBrand .btn-outline-danger')).toHaveCount(0);
    await expect(page.locator('#appSidebar .brand-mark img')).toHaveCount(0);
    expect((await page.request.get(shared.firstLogo)).status()).toBe(404);
  });

  test('the Pharmacist and the Cashier have no way in and get 403', async ({ page }) => {
    for (const role of ['pharmacist', 'cashier']) {
      await signIn(page, role);
      await expect(page.locator('#appSidebar [title="System Settings"]')).toHaveCount(0);
      const answer = await page.goto('/settings');
      expect(answer.status()).toBe(403);
      await page.goto('/dashboard');
      await page.locator('#accountTrigger').click();
      await page.locator('#logoutButton').click();
      await modalReady(page, '#confirmModal');
      await page.locator('#confirmModalAction').click();
      await expect(page).toHaveURL(/\/login$/);
    }
  });

  test('cleanup: every value found at the start is put back (the later specs rely on them)', async ({ page }) => {
    await signIn(page);
    await page.goto('/settings');
    await page.locator('#settingName').fill(original.name);
    await page.locator('#settingPhone').fill(original.phone);
    await page.locator('#settingEmail').fill(original.email);
    await page.locator('#settingAddress').fill(original.address);
    await page.locator('#settingsProfile button[type="submit"]').click();
    await expect(toast(page, 'Pharmacy profile updated successfully.')).toBeVisible();
    await page.locator('#receiptHeader').fill(original.header);
    await page.locator('#receiptFooter').fill(original.footer);
    await page.locator('#settingsReceipt button[type="submit"]').click();
    await expect(toast(page, 'Receipt settings updated successfully.')).toBeVisible();
    await page.locator('#expiryWarningDays').fill(original.days);
    await page.locator('#settingsInventory button[type="submit"]').click();
    await expect(toast(page, 'Inventory settings updated successfully.')).toBeVisible();

    await expect(page.locator('#settingName')).toHaveValue(original.name);
    await expect(page.locator('#expiryWarningDays')).toHaveValue(original.days);
    await expect(page.locator('.brand-preview img')).toHaveCount(0);
  });
});
