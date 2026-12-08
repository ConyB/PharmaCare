const fs = require('node:fs');
const path = require('node:path');
const { test, expect } = require('playwright/test');

// L20B (plan D29 decision 5, D30 decision 1): the read-only browser sweep. It opens every page each role can reach, at
// three widths and in print, and looks; it creates and changes nothing.
//
// Why "zz-": Playwright runs the spec files in alphabetical order, so this one runs LAST, after every other spec has
// created its records (purchases, sales, receipts, prescriptions...), and the details pages it opens exist. It reads
// the records it finds; it never depends on one being there (a list with no row is an annotation, not a failure).
//
// Read-only by construction:
//  * the only POST is the sign-in (it writes only the session and last_login_at); after it, any non-GET request is a
//    problem, so a click that submits a form cannot pass unnoticed
//  * every page is opened with page.goto() (GET). The only click is the phone menu toggle, which opens the sidebar
//    with a class and changes no data
//  * a download is a problem; the export and template links are never followed
//  * no Sign Out (a POST): each role's browser context is simply closed
//  * no password field is ever filled except at sign-in, before any screenshot, and a password input never shows its value
//
// It runs only through scripts/e2e-isolated.ps1 (pharmacare_test, its own server, random passwords).
const passwords = {
  admin: process.env.E2E_ADMIN_PASSWORD,
  pharmacist: process.env.E2E_PHARMACIST_PASSWORD,
  cashier: process.env.E2E_CASHIER_PASSWORD
};
const isolated = process.env.E2E_ISOLATED === '1';
const ready = Boolean(passwords.admin && passwords.pharmacist && passwords.cashier && isolated);

// ---- The data of the sweep --------------------------------------------------------------------------------------------
const WIDTHS = [
  { label: '1366', width: 1366, height: 768 },
  { label: '768', width: 768, height: 1024 },
  { label: '390', width: 390, height: 844 }
];
// A4 at 96 dpi: what the print preview lays the page out on.
const PRINT_VIEWPORT = { width: 794, height: 1123 };
// Below 992 px the shell hides the sidebar behind the menu toggle (responsive.css breakpoint 991.98px).
const PHONE_SHELL_MAX = 991;

// Lists opened with a status filter only to FIND more records (a Draft purchase has Edit and Receive, a Pending
// prescription Edit and Dispense, a voided receipt its own page). They are not swept as pages themselves.
const FILTERED_LISTS = ['/purchases?status=Draft', '/prescriptions?status=Pending', '/receipts?status=Valid', '/receipts?status=Void'];

// From ROLE_PERMISSION_MATRIX.md: pages each role must get the 403 page on. A function adds the address of a record
// read from a list the role may open (null: no record, an annotation).
const FORBIDDEN = {
  admin: [],
  pharmacist: ['/branches', '/users', '/settings', '/purchases/create', { from: '/purchases?status=Draft', pattern: /^\/purchases\/\d+$/, suffix: '/edit' }],
  cashier: [
    '/categories', '/stock-movements', '/suppliers', '/purchases', '/purchases/create', '/prescriptions', '/prescriptions/create',
    '/reports', '/reports/sales', '/medicines/create', { from: '/medicines', pattern: /^\/medicines\/\d+$/, suffix: '/edit' },
    '/branches', '/users', '/settings'
  ]
};

const ROLES = [
  { key: 'admin', name: 'Administrator', identity: 'admin@jocina.test' },
  { key: 'pharmacist', name: 'Pharmacist', identity: 'pharmacist@jocina.test' },
  { key: 'cashier', name: 'Cashier', identity: 'cashier@jocina.test' }
];

const SHOTS = path.join('test-results', 'sweep');

// ---- Small helpers --------------------------------------------------------------------------------------------------
const slug = address => address.replace(/^\//, '').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'root';
const addressOf = url => { const u = new URL(url); return u.pathname + u.search; };

// Per-page time budget (approval answer 3): a role's page count is only known once its sidebar has been read, so each
// test sets its own timeout from it. 5 s covers a page load, a full-page screenshot and, on a phone, the menu check.
const budget = pages => test.setTimeout(30_000 + pages * 5_000);

/** Listens to one page for everything the sweep calls a problem; `watch.take()` returns and clears what it saw. */
function watchPage(page, origin) {
  const state = { found: [], generation: 0, startedIn: new WeakMap(), signedIn: false, expected403: null };
  const sameOrigin = url => url.startsWith(origin);

  page.on('console', message => {
    if (message.type() !== 'error') return;
    // The expected-403 exception covers ONLY the main document of a visit that must be forbidden (addition C):
    // Chrome logs its 403 as "Failed to load resource" against that address; any other console error still counts.
    if (state.expected403 && message.location().url === state.expected403 && /\b403\b/.test(message.text())) return;
    state.found.push(`console error: ${message.text()}`);
  });
  page.on('pageerror', error => state.found.push(`page error: ${error.message}`));
  page.on('dialog', dialog => { state.found.push(`dialog: ${dialog.message()}`); dialog.dismiss().catch(() => {}); });
  page.on('download', download => state.found.push(`download started: ${download.url()}`));
  page.on('request', request => {
    state.startedIn.set(request, state.generation);
    // Checked from the moment the sign-in POST has been answered (addition C): from then on nothing may write.
    if (state.signedIn && request.method() !== 'GET') state.found.push(`${request.method()} request: ${request.url()}`);
  });
  page.on('requestfailed', request => {
    if (!sameOrigin(request.url())) return;
    // Leaving a page cancels what it was still loading (net::ERR_ABORTED). That is the browser's choice, not a fault,
    // so it is ignored ONLY for a request started on an earlier page; anything else that fails is a problem.
    const fromEarlierPage = (state.startedIn.get(request) ?? state.generation) < state.generation;
    if (fromEarlierPage && /ERR_ABORTED/.test(request.failure()?.errorText ?? '')) return;
    state.found.push(`request failed: ${request.url()} (${request.failure()?.errorText})`);
  });
  page.on('response', response => {
    if (!sameOrigin(response.url()) || response.status() < 400) return;
    if (state.expected403 && response.url() === state.expected403 && response.status() === 403 && response.request().isNavigationRequest()) return;
    state.found.push(`${response.status()} for ${response.url()}`);
  });

  return {
    state,
    nextPage(expected403 = null) { state.generation += 1; state.expected403 = expected403; },
    take() { const found = state.found; state.found = []; return found; }
  };
}

async function signIn(page, watch, role) {
  await page.goto('/login');
  await page.locator('#loginEmail').fill(role.identity);
  await page.locator('#loginPassword').fill(passwords[role.key]);
  await page.locator('#loginSubmit').click();
  await expect(page).toHaveURL(/\/dashboard$/);
  watch.take();
  watch.state.signedIn = true;
}

/** The pages in the role's sidebar and account menu, read from the page: a new sidebar page is swept without a change here. */
async function menuPages(page, watch) {
  watch.nextPage();
  await page.goto('/dashboard');
  const hrefs = await page.locator('#appSidebar a.nav-link-item[href], #accountDropdown a[href]')
    .evaluateAll(links => links.map(link => link.href));
  const seen = new Set(['/dashboard']);
  for (const href of hrefs) seen.add(new URL(href).pathname);   // "#profileSecurity" is the same page as /profile
  return [...seen].filter(address => !address.startsWith('/_preview'));
}

/**
 * The links in a list page's main content that open a page UNDER that list (/purchases/12, /purchases/12/receive,
 * /purchases/create, /reports/sales): the first link of each shape (/purchases/{id}/receive), so each kind of page is
 * swept once, from the first row. Exports and downloads are never followed.
 */
async function pagesUnder(page, list) {
  const base = new URL(list, page.url()).pathname;
  const hrefs = await page.locator('main a[href]:not([download]):not([data-report-export])').evaluateAll(links => links.map(link => link.href));
  const shapes = new Map();
  for (const href of hrefs) {
    const url = new URL(href);
    if (url.origin !== new URL(page.url()).origin || !url.pathname.startsWith(`${base}/`)) continue;
    if (/\/export$/.test(url.pathname)) continue;
    const shape = url.pathname.replace(/\/\d+(?=\/|$)/g, '/{id}');
    if (!shapes.has(shape)) shapes.set(shape, url.pathname);
  }
  // An empty table (its one colspan row) means the list had no record to open.
  const empty = await page.locator('main table tbody tr td[colspan]').count() > 0 && await page.locator('main table tbody tr').count() === 1;
  return { pages: [...shapes.values()], empty };
}

async function discover(page, watch, role, info) {
  const menu = await menuPages(page, watch);
  const pages = [];
  const add = address => { if (!pages.includes(address)) pages.push(address); };

  // A record's details page can link to pages its list does not (Purchase Details has Edit for a Draft): each
  // details page found is opened once more to read its links under the same list.
  const visit = async (list, base) => {
    watch.nextPage();
    await page.goto(list);
    const found = await pagesUnder(page, list);
    found.pages.forEach(add);
    for (const details of found.pages.filter(address => new RegExp(`^${base}/\\d+$`).test(address))) {
      watch.nextPage();
      await page.goto(details);
      (await pagesUnder(page, base)).pages.forEach(add);
    }
    return found;
  };

  for (const list of menu) {
    add(list);
    const found = await visit(list, list);
    if (found.empty) info.annotations.push({ type: 'skipped', description: `${role.name}: no record on ${list}` });
  }
  for (const list of FILTERED_LISTS) {
    const base = new URL(list, page.url()).pathname;
    if (!menu.includes(base)) continue;   // the role has no such list
    const found = await visit(list, base);
    if (found.empty || found.pages.length === 0) info.annotations.push({ type: 'skipped', description: `${role.name}: no record on ${list}` });
  }
  // The Administrator's All Branches scope adds a Branch column to every report: its own pages.
  if (role.key === 'admin') {
    pages.filter(address => address === '/reports' || address.startsWith('/reports/')).forEach(address => add(`${address}?scope=all`));
  }
  return pages;
}

/** Opens one page and checks it. Returns the problems found, each prefixed with the page and width. */
async function checkPage(page, watch, { address, label, role, number, status = 200, phone = false, print = false }) {
  const problems = [];
  const origin = new URL(page.url()).origin;
  watch.nextPage(status === 403 ? new URL(address, origin).href : null);
  const response = await page.goto(address);
  const where = `${address} @ ${label}`;

  if (!response) {
    problems.push(`${where}: no response`);
  } else if (response.status() !== status) {
    problems.push(`${where}: status ${response.status()}, expected ${status}`);
  }
  if (addressOf(page.url()) !== address) problems.push(`${where}: ended on ${addressOf(page.url())}`);
  if (status === 403 && await page.locator('h1', { hasText: 'Access denied' }).count() !== 1) problems.push(`${where}: not the 403 page`);

  // Page-level sideways scroll is measured on documentElement, the box the window scrolls: a wide table that scrolls
  // inside its own card (.table-responsive) widens only that card, never this. Strict, no tolerance (approval answer 4).
  const overflow = await page.evaluate(() => ({ scroll: document.documentElement.scrollWidth, client: document.documentElement.clientWidth }));
  if (overflow.scroll > overflow.client) problems.push(`${where}: page scrolls sideways (scrollWidth ${overflow.scroll} > clientWidth ${overflow.client})`);

  if (print) {
    const shell = ['#appSidebar', '#appTopbar', '.app-footer', '#toastStack .app-toast'];
    for (const selector of shell) {
      if (await page.locator(selector).filter({ visible: true }).count() > 0) problems.push(`${where}: ${selector} is printed`);
    }
    const card = address.includes('/print') ? '.receipt' : '.report-print-header';
    if (await page.locator(card).filter({ visible: true }).count() === 0) problems.push(`${where}: ${card} is not printed`);
  }

  const file = path.join(SHOTS, role, label, `${String(number).padStart(3, '0')}-${slug(address)}.png`);
  await page.screenshot({ path: file, fullPage: true });

  // On a phone or tablet the shell's sidebar sits behind the menu toggle; it must open inside the screen.
  if (phone && await page.locator('#appSidebar').count() > 0) {
    const toggle = page.locator('#mobileMenuToggle');
    if (!(await toggle.isVisible())) {
      problems.push(`${where}: the menu toggle is not visible`);
    } else {
      await toggle.click();
      const viewport = page.viewportSize();
      const opened = await expect.poll(async () => {
        const box = await page.locator('#appSidebar.is-mobile-open').boundingBox();
        return Boolean(box && box.x >= 0 && box.x + box.width <= viewport.width);
      }).toBe(true).then(() => true, () => false);
      if (!opened) problems.push(`${where}: the menu toggle does not open the sidebar inside the screen`);
    }
  }

  return [...problems, ...watch.take().map(problem => `${where}: ${problem}`)];
}

// ---- The tests ------------------------------------------------------------------------------------------------------
test.describe('Audit sweep', () => {
  test.skip(!ready, 'Run through scripts/e2e-isolated.ps1 (isolated test database)');

  // Empties the screenshot folder instead of deleting it: Windows refuses to delete a folder that a terminal or an
  // Explorer window has open (EPERM), and that must not stop the sweep.
  test.beforeAll(() => {
    fs.mkdirSync(SHOTS, { recursive: true });
    for (const entry of fs.readdirSync(SHOTS)) fs.rmSync(path.join(SHOTS, entry), { recursive: true, force: true });
  });

  test.describe('Guest', () => {
    // Approval answer 6: the two guest pages, with empty fields.
    for (const size of WIDTHS) {
      test(`sign-in pages at ${size.label} px`, async ({ page, baseURL }) => {
        const watch = watchPage(page, new URL(baseURL).origin);
        await page.setViewportSize({ width: size.width, height: size.height });
        await page.goto('/login');
        const problems = [];
        let number = 0;
        for (const address of ['/login', '/forgot-password']) {
          problems.push(...await checkPage(page, watch, { address, label: size.label, role: 'guest', number: ++number }));
        }
        expect(problems).toEqual([]);
      });
    }
  });

  for (const role of ROLES) {
    test.describe(role.name, () => {
      // Not serial: a failing width must not skip the other widths. After a failure Playwright starts a new worker,
      // which runs beforeAll again (a new sign-in) and finds the pages again (ensurePages), so every test stands alone.
      let context;
      let page;
      let watch;
      let pages = null;

      // The role's pages, found once per worker. The time budget covers the lists it opens to find them.
      async function ensurePages(info) {
        if (pages === null) {
          budget(30 + FILTERED_LISTS.length);
          pages = await discover(page, watch, role, info);
          expect(watch.take(), 'problems while finding the pages').toEqual([]);
          return pages.length;
        }
        return 0;
      }

      test.beforeAll(async ({ browser, baseURL }) => {
        context = await browser.newContext({ baseURL, viewport: { width: 1366, height: 768 } });
        // The receipt print page calls window.print() on load; a stub stands in for the print dialog (as receipts.spec.cjs).
        await context.addInitScript(() => { window.print = () => {}; });
        page = await context.newPage();
        watch = watchPage(page, new URL(baseURL).origin);
        await signIn(page, watch, role);
      });

      test.afterAll(async () => { await context?.close(); });

      test('find the pages: the sidebar, the account menu and the first record of each list', async () => {
        pages = null;
        await ensurePages(test.info());
        expect(pages.length).toBeGreaterThan(0);
        test.info().annotations.push({ type: 'pages', description: `${role.name}: ${pages.length} pages: ${pages.join(', ')}` });
      });

      for (const size of WIDTHS) {
        test(`every page at ${size.label} px`, async () => {
          const found = await ensurePages(test.info());
          budget(found + pages.length);
          await page.setViewportSize({ width: size.width, height: size.height });
          const problems = [];
          let number = 0;
          for (const address of pages) {
            problems.push(...await checkPage(page, watch, { address, label: size.label, role: role.key, number: ++number, phone: size.width <= PHONE_SHELL_MAX }));
          }
          expect(problems).toEqual([]);
        });
      }

      test('the report tabs and the receipt print page in print media', async () => {
        const found = await ensurePages(test.info());
        const printable = pages.filter(address => address === '/reports' || /^\/reports\/[a-z-]+$/.test(address) || /^\/receipts\/\d+\/print$/.test(address));
        if (printable.length === 0) test.info().annotations.push({ type: 'skipped', description: `${role.name}: nothing printable found` });
        budget(found + printable.length);
        await page.setViewportSize(PRINT_VIEWPORT);
        await page.emulateMedia({ media: 'print' });
        const problems = [];
        let number = 0;
        try {
          for (const address of printable) {
            problems.push(...await checkPage(page, watch, { address, label: 'print', role: role.key, number: ++number, print: true }));
          }
        } finally {
          await page.emulateMedia({ media: 'screen' });
        }
        expect(problems).toEqual([]);
      });

      test('the forbidden pages give the 403 page', async () => {
        const forbidden = FORBIDDEN[role.key];
        if (forbidden.length === 0) test.info().annotations.push({ type: 'skipped', description: `${role.name}: no forbidden page (full access)` });
        budget(forbidden.length * 2);
        await page.setViewportSize({ width: 1366, height: 768 });
        const problems = [];
        let number = 0;
        for (const item of forbidden) {
          let address = item;
          if (typeof item !== 'string') {
            // A record's page: take the first record the role may list, then ask for the page it may not open.
            watch.nextPage();
            await page.goto(item.from);
            const hrefs = await page.locator('main a[href]').evaluateAll(links => links.map(link => new URL(link.href).pathname));
            const record = hrefs.find(href => item.pattern.test(href));
            problems.push(...watch.take().map(problem => `${item.from}: ${problem}`));
            if (!record) {
              test.info().annotations.push({ type: 'skipped', description: `${role.name}: no record on ${item.from}` });
              continue;
            }
            address = record + item.suffix;
          }
          problems.push(...await checkPage(page, watch, { address, label: 'forbidden', role: role.key, number: ++number, status: 403 }));
        }
        expect(problems).toEqual([]);
      });
    });
  }
});
