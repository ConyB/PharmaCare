# PharmaCare — JOCINA Pharmacy Management System

A branch-aware Pharmacy Management System for Uganda, built with Laravel and a Bootstrap 5 frontend. The pilot customer is **JOCINA Pharmacy** (starting with Main Branch; further branches are added later through Branch management).

**Status:** the frontend UI/UX is complete and frozen. The project is now in **Laravel backend integration**: the static HTML/CSS/JS prototype is being converted to Blade and connected to a real database, without redesigning the interface.

## What it does

- **Inventory:** medicines (catalog), categories, batches with their own expiry dates, current stock and a full stock-movement ledger
- **Procurement:** suppliers, purchases and stock receiving
- **Sales:** point of sale with FEFO (first-expiry, first-out) batch allocation, sales history and printable receipts
- **Clinical:** customers and prescriptions with dispensing
- **Oversight:** low-stock and expiry alerts, dashboard, reports, users, system settings and branding

## Key decisions

| Area | Decision |
|---|---|
| Architecture | One organization with many branches. Organization and branch ownership are in the data model from day one (SaaS-ready, not SaaS-complete) |
| Roles | Administrator, Pharmacist, Cashier. Pharmacists and Cashiers are limited to their assigned branch |
| Stock | Medicines are catalog records. Quantity and expiry live on batches. Stock changes only through controlled workflows that write stock movements |
| Expiry | Always derived from the batch expiry date (application timezone `Africa/Kampala`). Never stored as a status. Expired stock is not saleable and is written off through an `EXPIRED` movement |
| Payments | Cash and Mobile Money (recorded manually) in UGX |
| Not in the MVP | Refunds, discounts, returns, credit sales, inter-branch transfers, subscriptions and billing, payment gateways |

**Current stock** (since L11A) is never stored: `App\Support\CurrentStock` derives it for the active branch from the batch balances (saleable = batches that have not expired; status from the reorder level; expiry risk from the batches with stock), so every page shows the same figure.

**Opening Stock, adjustments and write-offs** (since L11B): the Administrator records them from Stock Details (Record Opening Stock; Adjust / Write Off for Adjustment In, Adjustment Out, Expired and Damaged). Each action is one transaction in `App\Services\StockAdjustmentService` that writes exactly one stock movement with its own `ADJ-<year>-<number>` reference and changes one batch's balance by exactly that quantity (never below zero). A batch's number, expiry and cost cannot be corrected afterwards yet (an open item before deployment, see `docs/ROADMAP.md`).

**Point of Sale and Sales History** (since L12): every role sells at `/pos` in its working branch. The cart lives in the page; Complete Sale posts one normal form, and `App\Services\SaleCheckoutService` completes the sale in one transaction: it locks the branch, the user, the organization row, the customer, the medicines and then the FEFO batches (nearest expiry first, expired batches never), re-checks stock and prices on the locked rows, and writes the sale (`SAL-<year>-<number>`), its items at the price of that moment, the batch allocations, one `SALE` movement per batch and the receipt row (`RCP-<year>-<number>`), or nothing at all. Sales History (`/sales`) and Sale Details show the working branch's sales (the Cashier's own only). A completed sale opens its receipt.

**Sale cancellation** (since L12B): the Administrator cancels a Completed sale of the working branch made the same day (Africa/Kampala) with Cancel Sale on Sale Details: a reason from a fixed list and a note (required for Other). `App\Services\SaleCancellationService` does it in one transaction: it locks the branch, the user, the organization row, the sale, its receipt, its lines and allocations, the medicines and then exactly the batches the sale took from, gives each batch back exactly its units (refused whole if a batch would hold more than it received), writes one `SALE_CANCELLED` movement per allocation with the sale's own number, marks the sale Cancelled (who, when, why) and voids its receipt. Nothing of the sale is edited or deleted; refunds and returns stay out of the MVP.

**Receipts** (since L13): the Receipts list (`/receipts`), the receipt page and a separate print page (`/receipts/{id}/print`, opened in a new tab, no app shell, the browser's print dialog once) for every role in its working branch; a receipt is visible exactly when its sale is (the Cashier's own sales only). The receipt shows the branch it was issued in and the sale's own numbers and prices; the pharmacy name, logo, header and footer come from the current settings. A cancelled sale's receipt stays viewable, marked VOID, and is never printed. Nothing on these pages writes.

**Prescriptions and dispensing** (since L14): the Administrator and the Pharmacist record, edit, process and cancel prescriptions (`/prescriptions`, `PRE-<year>-<number>`) in their working branch; the Cashier has no access to prescriptions. Recording or editing a prescription never changes stock. Dispense opens a locked checkout page (`/prescriptions/{id}/dispense`) with the prescription's customer and items; Complete Sale makes a normal sale through the same `SaleCheckoutService` as the Point of Sale (FEFO batches, movements, receipt), which also locks the prescription and refuses a second Completed sale for it, so a prescription is dispensed at most once. Cancelling that sale returns the prescription to Pending, so it can be dispensed again.

**Low Stock and Expiry Alerts** (since L15): `/alerts/low-stock` lists the working branch's Active medicines that are Low Stock or Out of Stock (Out of Stock first), and `/alerts/expiry` lists its batches with stock left that have expired or expire within the warning period (expired first). Every card and row comes from `App\Support\CurrentStock`, so the alerts always agree with Current Stock and the Medicines list; nothing is stored and nothing on these pages writes. Every role sees them; the Cashier sees the same rows for awareness, without buttons or cost data. Expired stock leaves the list when the Administrator writes it off on Stock Details.

**Dashboards** (since L16): each role's dashboard shows real figures and tables for its working branch, taken from the same code as the module pages, so a figure always equals its page: stock and alert counts from Current Stock, sales from Sales History (Completed sales of the Africa/Kampala day; the Cashier's own only), receipts from the Receipts list (valid receipts only), pending prescriptions (Pending and Processing) from the Prescriptions list, and the newest received purchases. Active Medicines counts the whole catalog. Top Selling ranks the units of Completed sales in the last 30 days. Reference numbers open their details pages. The Cashier sees no purchase, supplier, cost or prescription data. Nothing on the dashboard writes or is stored.

**Reports** (L17A built; L17B complete; L17C Export CSV complete): the Administrator and the Pharmacist open Reports (`/reports`); the Cashier has no Reports page (Sales History and Receipts are its sales views). Three "As of today" stock reports are built: the **Inventory Report** (every medicine with its physical and saleable units, reorder level, status and nearest valid expiry), the **Low Stock Report** and the **Expiry Report**. Each takes its rows and cards from `App\Support\CurrentStock`, so it always equals Current Stock and the Low Stock and Expiry Alerts pages for the same branch and filters. The Administrator can switch a report to **All Branches** (every branch of the organization, inactive ones included, with a Branch column): each branch is measured on its own and the results are combined, so All Branches always equals the sum of the branch reports, and the working branch in the top bar never changes. The Pharmacist sees its own branch only. Print Report prints the page on screen with a header naming the pharmacy, the report, the scope and the day (or the period). Since L17B, `/reports` opens the **Overview** (Sales Revenue and Purchases for the chosen period, Low Stock and Expiry Alerts as of today, and links to the six reports), and three period reports are built: the **Sales Report** (every sale of the period, cancelled ones with their original totals; revenue, transactions, average and Mobile Money from completed sales), the **Purchases Report** (purchases by purchase date; Purchase Value from received purchases only) and the **Stock Movement Report** (the stock ledger, all seven movement types, In / Out). The period is Today, Last 7 Days, Last 30 Days (the default), This Month or a Custom Range, counted in Kampala days. Each period report takes its rows from the same rules as Sales History, Purchases and Stock Movements, so for one branch it always equals that page for the same dates and filters, and All Branches always equals the branch reports put together. Since L17C, **Export CSV** on the six report tabs downloads every row of the report on screen (all pages, the same scope, period and filters) as a CSV file that opens in Excel: the Branch column first, plain numbers and sortable dates, and any text that could run as a spreadsheet formula made harmless. With no rows it shows a warning instead. The Overview has no export. Nothing on a report page or in an export writes or is stored.

**My Profile** (since L18): every role opens `/profile` from the sidebar Profile item or the account menu (My Profile, Change Password). It shows only the signed-in user's own account; there is no user id in any address or form, so nobody can open or change someone else's profile. A user edits their own name, email, phone and username (the same rules and messages as Users & Staff); role, branch and account status are shown read only and can only be changed by an Administrator. A user changes their own password with their current password; after five wrong current passwords in a minute the form asks them to wait. A successful change signs the user out everywhere else (their other sessions end and "remember me" stops working) while this browser stays signed in. No password is ever sent back to the page. There is no profile picture yet (planned for L21, after the logo upload is proven on Laravel Cloud).

**System Settings** (since L19): the Administrator opens `/settings` from the sidebar or the account menu (the Pharmacist and the Cashier get 403). Four separate forms: Pharmacy Profile (name, phone, email, address; the currency is shown as UGX and cannot be changed), Receipt Settings (header and footer), Inventory & Expiry (the expiry warning days, 1 to 365) and Branding (upload, replace or remove the logo: PNG, JPG or WEBP, at most 1 MB and 2000 × 2000 pixels, checked by the file's content). A change shows on the next page load everywhere: the sidebar, the page titles, the sign-in page, receipts and their print page, the reports' print header; a new expiry warning period changes the alerts, dashboards, reports, Medicines and Current Stock at once. Old receipts keep their numbers, money and items; only their branding is read live. The logo is never public: the application serves only the organization's current logo file at `/branding/logo/<name>`.

## Tech stack

- Laravel 13, PHP 8.5, MySQL 8.4 (local databases `pharmacare` and `pharmacare_test`), hosted on Laravel Cloud
- Blade, Bootstrap 5, Lucide icons, vanilla JavaScript
- Pest for backend tests, Playwright for browser tests

## Getting started

```bash
composer install
cp .env.example .env
php artisan key:generate
# In .env set DB_USERNAME and DB_PASSWORD (and DB_PORT=3307 for the local MySQL 8.4 server).
# Create two empty MySQL 8.4 databases: pharmacare (development) and pharmacare_test (tests).
php artisan migrate
# Optional: set SEED_ADMIN_PASSWORD, SEED_PHARMACIST_PASSWORD, SEED_CASHIER_PASSWORD in .env
# (empty = a password is generated and printed once when seeding).
php artisan db:seed              # roles everywhere; local/testing only: JOCINA Pharmacy, Main Branch, settings row,
                                 # and admin@ / pharmacist@ / cashier@jocina.test users (usernames admin, pharmacist, cashier)
npm install
npm run build
```

For local development, run `composer run dev`.

**CSV import** (Categories, Medicines, Suppliers and Customers): uploaded files wait on a private disk between the preview and the confirm. Locally that is the `local` disk (`storage/app/private`). On Laravel Cloud, attach a **private** bucket and set `CSV_IMPORT_DISK` to its disk name; the default disk is not assumed to be private and a public disk is refused. The installed PHP `upload_max_filesize` and `post_max_size` must be at least 2 MB.

**Logo storage** (System Settings): the logo is stored on the private disk named by `BRANDING_DISK` (default `local`, `storage/app/private/logos/<organization id>/`, ignored by git). On Laravel Cloud, set `BRANDING_DISK` to a **private** bucket's disk name; a public disk is refused. No `storage:link` is needed: the application serves the logo itself.

## Testing

```bash
php artisan test --compact       # Pest tests; they run on pharmacare_test and refuse any other database
npx playwright test              # browser tests in tests/e2e-laravel
```

The signed-in browser specs read passwords from environment variables (`E2E_ADMIN_PASSWORD`, `E2E_PHARMACIST_PASSWORD`, `E2E_CASHIER_PASSWORD`; optional `E2E_*_IDENTITY`) and are skipped when they are not set. In local development the developer-only component preview is at `/_preview/components` (Administrator only; it never saves anything).

Specs that create or change records (Branches, Categories, Medicines, Suppliers, Customers, Users, Purchases, Receiving, Stock, Point of Sale, Sales) run only through an isolated script: its own server on port 8001, the `pharmacare_test` database, and random passwords it never prints. It stops if the server is connected to any other database. The Stock and Point of Sale specs also call `scripts/e2e-stock-fixture.php`, which adds an expired and a depleted batch (receiving refuses a past expiry), and the sales specs call `scripts/e2e-sales-fixture.php`, which completes real checkouts through the checkout service (for Sales History paging); both refuse to run anywhere but that isolated run.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\e2e-isolated.ps1
# only some specs: separate them with commas (a path, or a bare file name from tests/e2e-laravel)
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\e2e-isolated.ps1 -Specs tests/e2e-laravel/users.spec.cjs,tests/e2e-laravel/branches.spec.cjs
# run each test 10 times in a row, to prove a flaky test is fixed
powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\e2e-isolated.ps1 -Specs users.spec.cjs -RepeatEach 10
```

Every spec named in `-Specs` is checked before anything is migrated; a missing one stops the run with "Spec not found: … Nothing was changed.". Do not run it at the same time as `php artisan test` (both use `pharmacare_test`).

**Browser sweep and review** (since L20B). The last spec of every isolated run, `tests/e2e-laravel/zz-audit-sweep.spec.cjs`, only reads:

- It signs in as each role and opens every page the role can reach: the sidebar and account menu links, the first record of each list, and the pages linked from it.
- It also opens the pages each role must not reach, which must show the 403 page.
- Every page is opened at 1366, 768 and 390 px wide, and the receipt print page and the reports are also opened as printed.
- It fails on a server error, a console error, a failed request, a page that scrolls sideways, a phone menu that does not open, or the sidebar showing in print.
- It saves a screenshot of every page in `test-results/sweep/<role>/<width>/`.

It submits nothing, so a new page in the sidebar is swept without changing the spec. What only a person can judge (modals, the keyboard, a real print preview, the phone workflows) is in the checklist `docs/L20_BROWSER_REVIEW.md`.

A spec that opens a modal and then types into it waits for the modal first (`openModal()` / `modalReady()` in `tests/e2e-laravel/helpers.cjs`).

**Concurrency check (real parallel processes).** Pest cannot show two requests running at the same moment, so `scripts/concurrency-check.php` starts separate PHP processes that hit the purchase, Receive Stock, stock adjustment and Point of Sale routes and the supplier, medicine, user and branch services together (and prints how long a checkout holds the organization row); since L20A it also runs the integrity audit command during checkouts and cancellations. **It WIPES `pharmacare_test`** and refuses to start unless the environment is `testing`, the server is MySQL (not MariaDB) on port 3307 and the connected database is `pharmacare_test`; the parent and every child process check this first. Run it from the project folder, never together with Pest or Playwright:

```powershell
php scripts/concurrency-check.php --wipe-pharmacare-test
```

Any retry it reports means a deadlock and must be explained (exit code 3).

**Integrity audit** (since L20A). This command checks that the stored data agrees with itself:

```powershell
php artisan pharmacare:audit                      # every organization
php artisan pharmacare:audit --organization=1     # one organization
```

It runs eight checks per organization:

- **Batch ledger:** every batch's balance equals its movements, and it has one creating movement.
- **Movements:** every movement agrees with its batch, its type and what it refers to.
- **Sales:** allocations, stock movements, one receipt (void exactly when the sale is cancelled), and the money.
- **Prescriptions:** a dispensed prescription has exactly one completed sale with exactly its items.
- **Purchases:** received purchases match their batches and movements, and the money.
- **Reference numbers:** every number has its form, and there are no duplicate adjustment numbers.
- **Organization links:** no record points into another organization.
- **Settings:** each organization has one settings row, with the logo path inside its own folder.

**It only reads.** The whole run is one read-only database snapshot, rolled back at the end: it takes no lock, so it never makes a sale wait, and it writes and fixes nothing.

Output and exit codes:

- One line per check (`OK` or the number of problems), then each problem.
- Problems show ids, reference numbers, statuses and counts only, never a name, phone or email.
- A summary line is printed first and last.
- Exit code 0 means no problem, 1 means problems were found, and 2 means the audit could not run.

Run it on production after the first real day of the pilot (L21).

The old prototype specs in `tests/e2e` cannot run, because the prototype pages moved to `resources/prototype/`.

## Documentation

The governing documents are in [`docs/`](docs/):

| Document | Purpose |
|---|---|
| `PRODUCT_VISION.md` | Goals and product direction |
| `MVP_SCOPE.md` | What is in and out of the MVP |
| `SRS.md` | Functional and non-functional requirements |
| `ROLE_PERMISSION_MATRIX.md` | Who can do what |
| `INFORMATION_ARCHITECTURE.md` | Navigation, pages and routes |
| `DATABASE_DESIGN.md` | The approved 19-table schema and data rules |
| `UI_UX_SYSTEM.md` | Design system for the frozen frontend |
| `LARAVEL_BACKEND_INTEGRATION_PLAN.md` | Phased plan for the backend work |
| `SAAS_EVOLUTION_PLAN.md` | Future multi-tenant direction |
| `PILOT_EVALUATION_PLAN.md` | How the pilot will be evaluated |

`ARCHITECTURAL_CONSISTENCY_AUDIT.md` is kept for history only and is superseded by the documents above. `L20_AUDIT_FINDINGS.md` is a working record of the L20 audit's findings and coverage map, and `L20_BROWSER_REVIEW.md` is the L20B browser review checklist; neither is a source of truth.

## Working with AI coding agents

Two files at the repository root guide agents:

- [`AGENTS.md`](AGENTS.md): the full implementation contract
- [`CLAUDE.md`](CLAUDE.md): a quick-start brief plus the Laravel Boost guidelines

If the two disagree, `AGENTS.md` wins. Laravel Boost may regenerate the block inside `<laravel-boost-guidelines>` in `CLAUDE.md`; project rules live above that block and are not overwritten.

---

Developed with love by BaCorn Tech
