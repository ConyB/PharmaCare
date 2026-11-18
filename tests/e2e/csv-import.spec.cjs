const { test, expect } = require('./audit-test.cjs');
const { loginAs, openPage, monitorRuntime } = require('./helpers.cjs');
const fs = require('node:fs');

const modules = [
  { route: 'categories', template: 'name,description,status\r\n' },
  { route: 'medicines', template: 'name,generic_name,category_name,dosage_form,strength,unit,selling_price,reorder_level,description,status\r\n' },
  { route: 'suppliers', template: 'name,contact_person,phone,email,address,notes,status\r\n' },
  { route: 'customers', template: 'name,phone,email,address,notes\r\n' }
];

async function route(page, name) {
  await page.goto(`/index.html#${name}`);
  await expect(page.locator('#pageContent h1')).toBeVisible();
}

async function upload(page, content, name = 'import.csv') {
  await page.locator('#csvImportFile').setInputFiles({ name, mimeType: 'text/csv', buffer: Buffer.from(content, 'utf8') });
}

test('each module downloads its exact headers-only CSV template', async ({ page }) => {
  const errors = monitorRuntime(page);
  await loginAs(page, 'ADMIN');
  await openPage(page, 'Categories');
  for (const item of modules) {
    await route(page, item.route);
    const event = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Download Template' }).click();
    const download = await event;
    expect(download.suggestedFilename()).toBe(`${item.route}-import-template.csv`);
    expect(fs.readFileSync(await download.path(), 'utf8')).toBe(item.template);
  }
  expect(errors).toEqual([]);
});

test('valid imports update all four shared lists, including BOM and quoted commas', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  const cases = [
    { route: 'categories', csv: '\uFEFF Name , Description , STATUS\r\n"CSV, Category","Line one\nLine two",Active\r\n', name: 'CSV, Category', collection: 'mockCategories' },
    { route: 'medicines', csv: 'name,generic_name,category_name,dosage_form,strength,unit,selling_price,reorder_level,description,status\nCSV Medicine,,"CSV, Category",tablet,25 mg,bottle,2500,2,,Active\n', name: 'CSV Medicine', collection: 'mockMedicines' },
    { route: 'suppliers', csv: 'name,contact_person,phone,email,address,notes,status\nCSV Supplier,Jane,+256 700 123456,jane@example.com,,,Active\n', name: 'CSV Supplier', collection: 'mockSuppliers' },
    { route: 'customers', csv: 'name,phone,email,address,notes\nCSV Customer,+256 700 765432,customer@example.com,,\n', name: 'CSV Customer', collection: 'mockCustomers' }
  ];
  for (const item of cases) {
    await route(page, item.route);
    await page.getByRole('button', { name: 'Import CSV' }).click();
    await upload(page, item.csv);
    await expect(page.locator('#csvImportResult')).toContainText('1 valid');
    await page.locator('#appModalFooter .btn-primary').click();
    await expect(page.locator('#appModal')).not.toBeVisible();
    const record = await page.evaluate(({ collection, name }) => window.PharmaCareState[collection].find(item => item.name === name), item);
    expect(record).toBeTruthy();
    expect(record.id).toBeGreaterThan(0);
    expect(record.createdAt).toBeTruthy();
    expect(record.updatedAt).toBeTruthy();
  }
  await route(page, 'medicines');
  await page.getByPlaceholder('Search medicines...').fill('CSV Medicine');
  await expect(page.locator('.medicines-table')).toContainText('CSV Medicine');
});

test('invalid and duplicate rows are skipped with visible reasons', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await route(page, 'categories');
  await page.getByRole('button', { name: 'Import CSV' }).click();
  await upload(page, 'name,description,status\nCSV Valid,,Active\nCSV Valid,,Active\n,,Active\n');
  await expect(page.locator('#csvImportResult')).toContainText('3 total · 1 valid · 2 invalid');
  await expect(page.locator('#csvImportResult')).toContainText('A category with this name already exists.');
  await expect(page.locator('#csvImportResult')).toContainText('Category name is required.');
  await page.locator('#appModalFooter .btn-primary').click();
  await expect(page.locator('#appModal')).not.toBeVisible();
  const matches = await page.evaluate(() => window.PharmaCareState.mockCategories.filter(item => item.name === 'CSV Valid').length);
  expect(matches).toBe(1);
});

test('file type and category errors block import; inactive category is rejected', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await route(page, 'medicines');
  await page.getByRole('button', { name: 'Import CSV' }).click();
  await upload(page, 'not csv', 'records.xlsx');
  await expect(page.locator('#csvImportResult')).toContainText('Choose a .csv file.');
  await expect(page.locator('#appModalFooter .btn-primary')).toBeDisabled();
  const inactive = await page.evaluate(() => window.PharmaCareState.mockCategories.find(item => item.status === 'Inactive')?.name);
  const csv = `name,category_name,dosage_form,strength,unit,selling_price,reorder_level\nUnknown CSV,No Such Category,Tablet,10 mg,Tablet,1000,1\nInactive CSV,${inactive},Tablet,10 mg,Tablet,1000,1\n`;
  await upload(page, csv);
  await expect(page.locator('#csvImportResult')).toContainText('2 invalid');
  await expect(page.locator('#csvImportResult')).toContainText('Choose an active medicine category.');
  await expect(page.locator('#appModalFooter .btn-primary')).toBeDisabled();
});

test('missing columns, oversized files, and row limits give clear errors', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await route(page, 'categories');
  await page.getByRole('button', { name: 'Import CSV' }).click();
  await upload(page, 'description,status\nExample,Active\n');
  await expect(page.locator('#csvImportResult')).toContainText('Missing required column: name.');
  await upload(page, `name\n${'a'.repeat(2 * 1024 * 1024)}\n`);
  await expect(page.locator('#csvImportResult')).toContainText('2 MB or smaller');
  await upload(page, `name\n${Array.from({ length: 1001 }, (_, index) => `Limit ${index}`).join('\n')}\n`);
  await expect(page.locator('#csvImportResult')).toContainText('at most 1,000 data rows');
  await expect(page.locator('#appModalFooter .btn-primary')).toBeDisabled();
});

test('medicine CSV rejects duplicate catalog rows and non-plain numbers', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  await route(page, 'medicines');
  const category = await page.evaluate(() => window.PharmaCareState.mockCategories.find(item => item.status === 'Active').name);
  await page.getByRole('button', { name: 'Import CSV' }).click();
  await upload(page, `name,category_name,dosage_form,strength,unit,selling_price,reorder_level\nCSV Duplicate,${category},Tablet,30 mg,Tablet,1000,1\nCSV Duplicate,${category},tablet,30 mg,Tablet,1000,1\nCSV Currency,${category},Tablet,30 mg,Tablet,UGX 1000,1\nCSV Exponent,${category},Tablet,30 mg,Tablet,1e3,1\n`);
  await expect(page.locator('#csvImportResult')).toContainText('4 total · 1 valid · 3 invalid');
  await expect(page.locator('#csvImportResult')).toContainText('A medicine with this name, strength and dosage form already exists.');
  await expect(page.locator('#csvImportResult')).toContainText('Enter a valid non-negative selling price.');
});

test('new header controls and preview remain inside desktop, laptop, tablet, and mobile viewports', async ({ page }) => {
  await loginAs(page, 'ADMIN');
  for (const width of [1440, 1280, 768, 390]) {
    await page.setViewportSize({ width, height: 850 });
    for (const item of modules) {
      await route(page, item.route);
      const geometry = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, viewport: document.documentElement.clientWidth }));
      expect(geometry.scroll, `${item.route} overflows at ${width}px`).toBeLessThanOrEqual(geometry.viewport + 1);
      for (const name of ['Import CSV', 'Download Template']) {
        const box = await page.getByRole('button', { name }).boundingBox();
        expect(box.x, `${name} left edge at ${width}px`).toBeGreaterThanOrEqual(0);
        expect(box.x + box.width, `${name} right edge at ${width}px`).toBeLessThanOrEqual(width + 1);
      }
    }
  }
  await route(page, 'categories');
  await page.getByRole('button', { name: 'Import CSV' }).click();
  await upload(page, `name\n${Array.from({ length: 30 }, (_, index) => `Preview ${index}`).join('\n')}\n`);
  await expect(page.locator('.csv-import-preview')).toBeVisible();
  const bounds = await page.locator('.csv-import-preview').evaluate(element => ({ height: element.clientHeight, scroll: element.scrollHeight }));
  expect(bounds.height).toBeLessThanOrEqual(320);
  expect(bounds.scroll).toBeGreaterThan(bounds.height);
});

for (const [role, visible] of [
  ['ADMIN', ['categories', 'medicines', 'suppliers', 'customers']],
  ['PHARMACIST', ['medicines', 'customers']],
  ['CASHIER', ['customers']]
]) {
  test(`${role} sees CSV controls only where Add is permitted`, async ({ page }) => {
    await loginAs(page, role);
    for (const item of modules) {
      await route(page, item.route);
      const count = await page.getByRole('button', { name: 'Import CSV' }).count();
      expect(count).toBe(visible.includes(item.route) ? 1 : 0);
      expect(await page.getByRole('button', { name: 'Download Template' }).count()).toBe(count);
    }
  });
}

test('Pharmacist medicine import forces Active and Cashier customer import ignores notes', async ({ browser }) => {
  const pharmacist = await browser.newPage();
  await loginAs(pharmacist, 'PHARMACIST');
  await route(pharmacist, 'medicines');
  const category = await pharmacist.evaluate(() => window.PharmaCareState.mockCategories.find(item => item.status === 'Active').name);
  await pharmacist.getByRole('button', { name: 'Import CSV' }).click();
  await upload(pharmacist, `name,category_name,dosage_form,strength,unit,selling_price,reorder_level,status\nPharmacist CSV,${category},tablet,20 mg,tablet,1000,1,Inactive\n`);
  await pharmacist.locator('#appModalFooter .btn-primary').click();
  await expect(pharmacist.locator('#appModal')).not.toBeVisible();
  expect(await pharmacist.evaluate(() => window.PharmaCareState.mockMedicines.find(item => item.name === 'Pharmacist CSV').status)).toBe('Active');
  await pharmacist.close();

  const cashier = await browser.newPage();
  await loginAs(cashier, 'CASHIER');
  await route(cashier, 'customers');
  await cashier.getByRole('button', { name: 'Import CSV' }).click();
  await upload(cashier, 'name,notes\nCashier CSV,Private note\n');
  await cashier.locator('#appModalFooter .btn-primary').click();
  await expect(cashier.locator('#appModal')).not.toBeVisible();
  expect(await cashier.evaluate(() => window.PharmaCareState.mockCustomers.find(item => item.name === 'Cashier CSV').notes)).toBe('');
  await cashier.close();
});
