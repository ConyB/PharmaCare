# CLAUDE.md — PharmaCare (JOCINA Pharmacy Management System)

Laravel 13 backend integration for a frozen HTML/CSS/JS frontend. Developed by BaCorn Tech.
Repository: https://github.com/ConyB/PharmaCare

## How to use this file

- This file is the quick-start brief. **`AGENTS.md` is the full implementation contract** (91 rules) — read it before any substantial work. If this file and `AGENTS.md` ever disagree, `AGENTS.md` wins.
- Governing documents live in `docs/`. `ARCHITECTURAL_CONSISTENCY_AUDIT.md` is a **historical, pre-branch** audit (marked as such in the file). Do not treat it as a source of truth for the Laravel phase. Precedence when documents conflict: approved product decisions → `MVP_SCOPE.md` → `SRS.md` → `ROLE_PERMISSION_MATRIX.md` → `INFORMATION_ARCHITECTURE.md` → `DATABASE_DESIGN.md` → `UI_UX_SYSTEM.md` → `LARAVEL_BACKEND_INTEGRATION_PLAN.md` → `SAAS_EVOLUTION_PLAN.md` → existing code.
- Read the docs relevant to the task before implementing. Do not build a business workflow from memory when a document defines it.
- If two documents conflict and it changes architecture or scope, **stop and report it**. Never resolve it by silently adding tables, fields, roles, permissions, modules or workflows.
- Documentation edits: `AGENTS.md` §85 and the integration plan §134 require updating the affected source-of-truth doc when an approved architectural change is made. That is the exception to Boost's "no documentation files" rule. For significant backend decisions, add a lightweight decision-log entry (decision, reason, affected modules, migration/frontend/SaaS impact).
- Everything below the `</project-context>` marker is the Laravel Boost block. Boost regenerates it, so keep project rules in this section only.

<project-context>

## Project snapshot

| Item | Value |
|---|---|
| Product | Branch-aware Pharmacy Management System, primary market Uganda |
| Pilot | JOCINA Pharmacy — starts with Main Branch; further branches are added later |
| Backend | Laravel 13, PHP 8.5, Pest |
| Hosting | Laravel Cloud (non-persistent filesystem: database sessions and cache, files only through the Storage facade, queue `sync`) |
| Database | MySQL 8.4 LTS (`mysql` connection) for development, testing and production; local databases `pharmacare` and `pharmacare_test`. No SQLite, no MariaDB |
| Frontend | Blade + Bootstrap 5 + Lucide icons + vanilla JS (migrating from frozen static HTML) |
| Browser tests | Playwright + Chromium (`tests/e2e`, `playwright.config.cjs`) — keep and reuse |
| Currency / timezone | UGX, `DECIMAL(15,2)`; application timezone `Africa/Kampala` |
| Payment methods (MVP) | Cash, Mobile Money |
| Architecture | SaaS-ready: one organization → many branches. Not SaaS-feature-complete |

**Phase:** the frontend is frozen (Phase 18 audit passed). This is backend integration, **not a redesign**. The existing HTML/CSS/JS is the visual, interaction, navigation and workflow reference.

Current repo state: Phases L0 to L12 are complete; L12B is built (plan D21) and waits for the developer's sign-off. The Laravel 13 app lives at the repository root (`app/`, `routes/`, `resources/`, `database/`, `public/`, `tests/`). The static prototype pages are in `resources/prototype/` (`index.html`, `login.html`, `forgot-password.html`) and its assets in `public/assets/`; the Laravel pages are the sign-in and forgot-password pages, the per-role `/dashboard` and the error pages (`/` goes to `/dashboard`, which sends guests to `/login`). `tests/e2e/` holds the old prototype Playwright specs (they cannot run, because the prototype pages moved), `tests/e2e-laravel/` holds the Laravel browser specs, and `.github/workflows/` holds the workflow. Breeze, Tailwind and Alpine have been removed (merged); `resources/css/app.css` and `resources/js/app.js` are empty placeholders, and Vite stays. Views are organised **by feature, not by role** (`dashboard/`, later `inventory/`, `procurement/`, `sales/`, `administration/`); role differences use permission checks, and different screens such as the dashboards are separate files in the feature folder; create a folder only when it has a file (`resources/views/admin/` was deleted in L3). The app and the tests use MySQL 8.4 on `pharmacare` and `pharmacare_test`; `tests/TestCase.php` aborts any test run whose connected database is not `pharmacare_test`. L1 added the `organizations`, `branches` and `system_settings` tables (plus the framework tables `sessions`, `cache`, `cache_locks`), their models, factories and an explicit `forOrganization()` scope on `Branch` and `SystemSetting`, the `RecordStatus` enum, and `LocalSetupSeeder` (local/testing only: JOCINA Pharmacy, `Main Branch`, its settings row). L2 added `roles` and `users` (restrictive foreign keys; no `email_verified_at`, no `password_reset_tokens`), the `RoleCode` enum, `Role`/`User` models and factories, `RoleSeeder` (every environment) and `LocalUserSeeder` (local/testing only; passwords from `SEED_*_PASSWORD` through `config/seed.php`), login by email or username (Active users only, session regenerated, 5 failed attempts per minute, remember me 7 days), POST logout, the presentation-only forgot-password page (rate limited), `EnsureRole` (`role:ADMIN,...`), `EnsureUserIsActive`, `NoStore` and the `is-admin`/`is-pharmacist`/`is-cashier` gates. `App\Support\ActiveBranch` decides the active branch (Pharmacist/Cashier: assigned branch; Administrator: validated session choice, else assigned branch, else the active main branch; an Administrator is never logged out for an inactive branch). `App\Support\Navigation` defines the sidebar once (Cashier has no Reports or Prescriptions). `App\Support\Brand` gives the shell the `system_settings` name/logo; guest pages use it only when exactly one organization exists. **The shared shell was started in L2** (`layouts/app`, `partials/{sidebar,topbar,footer,toast,breadcrumbs}`, `public/assets/js/shell.js`) and L3 extends it; sidebar items without a page are focusable buttons that toast "<Name> is not available yet.". `shell.js` also keeps the sidebar scroll position from page to page (sessionStorage, a number only) and shows the active item with a 20px margin, instantly, except in the collapsed desktop sidebar (L8 fix, plan D15). Dashboards show `—` and empty states only. Decisions: plan D8 and D9. **L3 added the shared anonymous components** in `resources/views/components/` (`page-header`, `stat-card`, `filter-bar`, `table-card` with `vendor/pagination/app`, `status-badge`, `empty-state`, `form/input|select|textarea`, `form-modal`, `modal-button`, `confirm-form`; each has a usage comment) and `public/assets/js/forms.js`. Modal forms post hidden `_modal` and `_record`; the shell toast partial shows the one "Please correct the highlighted fields." toast when a modal form fails, so modules add nothing. Filters are GET forms (search by Enter/Search button, status on change). The sidebar stays active on nested routes (`categories.index` is active on `categories.*`). The developer-only `/_preview/components` page and its demo routes (local and testing, Administrator, never write a record) replaced `/foundation-check`; the signed-in Playwright specs read `E2E_ADMIN_PASSWORD` etc. and skip when unset. Before L3B/L4, read the usage comments in the components instead of writing new markup. **L3B added Administration → Branches** at `/branches` (`BranchController`, `StoreBranchRequest`/`UpdateBranchRequest`, `BranchPolicy`, `BranchService`, `views/administration/branches/`, `public/assets/js/branch-details.js`). Routes are `branches.index|store|update|activate|deactivate`; there is no delete and no details page (Details is a modal filled from the row). `Route::bind('branch')` finds only the Administrator's own organization's branch (404 otherwise). `BranchService` locks all of the organization's branch rows in one transaction and enforces exactly one main branch, "only an active branch can be main", "the main branch cannot be deactivated" and "no deactivation with active staff"; it throws `BranchRuleViolation`, shown inline on Add/Edit and as a **warning** toast on Activate/Deactivate (plan D10, an exception to AGENTS §57). Shared additions: `x-form.checkbox`, display-only fields (`data-display-only`, `data-lock-when-record-true`) in `forms.js`, `App\Support\ListFilter` (use it for every `search`/`status` filter and for `like()` escaping), opt-in props `status-badge :icon`, `empty-state :card`, class passthrough on `page-header` and `filter-bar`, and `Navigation::isActive()` widening only for `.index` routes. Browser specs that write records run only through `scripts/e2e-isolated.ps1` (own server on port 8001, `pharmacare_test`, random passwords). **L4 added `Inventory → Categories`** at `/categories` (`CategoryController`, `StoreCategoryRequest`/`UpdateCategoryRequest`, `MedicineCategoryPolicy`, `App\Support\CategoryFieldRules` (the one place the field rules live), `views/inventory/categories/`, `category-details.js`; table `medicine_categories`, model `MedicineCategory` with `forOrganization()` and `addTo()`). Administrator: list, add, edit, activate/deactivate, import, template; Pharmacist: list, search, filter and details; Cashier: 403 (`ROLE_PERMISSION_MATRIX.md` §8 wins over the older IA text). Add, Edit and Details are modals, there is no delete, and `Route::bind('category')` gives 403 to non-administrators before any lookup and 404 for another organization's category. The Medicines column and Medicine Count show the real count since L5. `App\Support\Text` trims and collapses text for forms and CSV alike. **The shared CSV import** (`app/Services/CsvImport/`: `CsvParser`, `CsvImportService`, the `CsvImportModule` interface, `CategoryCsvImport`; `CsvImportController`; `config/csv_import.php`; routes `imports.template|upload|confirm` at `/imports/{module}`; `<x-csv-import-modal>` and `csv-upload.js`) keeps uploads on the private `CSV_IMPORT_DISK`, previews by running the real import in a transaction that is always rolled back, and confirms by re-reading and re-validating the file for the session's recorded upload only. A module adds one class and one line in the config; `createRecord()` must only write to the database. Row numbers are the Excel row numbers (blank rows counted). `league/flysystem-aws-s3-v3` was added for Laravel Cloud. The browser script is now `scripts/e2e-isolated.ps1` (runs every module's specs). Decision: plan D11. Open before deployment: the `composer audit` advisories listed in the plan. **L5 added `Inventory → Medicines`** at `/medicines`, as full pages (`views/inventory/medicines/{index,create,show,edit}` plus the partials `_form` and `_status-button`; `MedicineController`, `StoreMedicineRequest`/`UpdateMedicineRequest`, `MedicinePolicy`, `MedicineService`, `App\Support\MedicineFieldRules` (the one place the field rules and the dosage form and unit lists live), `App\Support\Money` (`UGX 25,000`, string maths, never a float), `MedicineCsvImport`; table `medicines` with NO unique index, model `Medicine` with `forOrganization()`, `duplicateExists()` and `addTo()`). Everyone: list, search, filter (Category lists the Active categories, which is the Cashier's only use of categories), details. Administrator and Pharmacist: add, edit, import, template. Administrator only: activate/deactivate and the status (a Pharmacist's new medicine is Active and their edit never changes the status). There is no delete (plan D12); a medicine is retired by deactivation. A duplicate is the same name, strength and dosage form, case and accents ignored, inactive medicines included. It is validated, then checked again in `MedicineService` inside a transaction whose first statement locks the organization row (`SELECT ... FOR UPDATE`), so two requests (or an import) cannot both save one; the CSV import takes the same lock at the start of every row. `EnsureUserIsActive`, `NoStore` and `EnsureRole` now run before route model binding (`bootstrap/app.php`), so a wrong role gets 403 and an inactive user is signed out whether or not the record exists, and `{medicine}` is only an organization-scoped lookup. Current Stock, Stock Status, the Low Stock, Out of Stock and Expiring Batches cards, the Stock Status filter and View Stock were placeholders until L11A filled them (see L11A below; the details batch table is filled since L10; what L12 must change is in `ROADMAP.md`). Categories show the real medicine count and the Details preview (first four names by an Eloquent eager load limited per category, "+N more", the empty notice) and a View Medicines link. Full-page forms post a hidden `_page_form` so a failed save shows the shared error toast. The dashboard Add Medicine shortcut links to the form for the Administrator and the Pharmacist. A stray `.` that disabled `medicines.css` phone rules was removed. Decision: plan D12. **L6 added `Procurement → Suppliers`** at `/suppliers`: `SupplierController`, `StoreSupplierRequest`/`UpdateSupplierRequest`, `SupplierPolicy`, `SupplierService`, `App\Support\SupplierFieldRules` (the one place the field rules live), `SupplierCsvImport`, `views/procurement/suppliers/{index,_fields}`, `supplier-details.js`; table `suppliers` with NO unique index, model `Supplier` with `forOrganization()`, `duplicateExists()` and `addTo()`. Administrator: list, search, filter, details, add, edit, activate/deactivate, import, template; Pharmacist: list, search, filter and details; Cashier: 403 and no sidebar item. Details, Add and Edit are modals on the list, there is no delete (plan D13) and `{supplier}` is bound like `{medicine}` (role middleware first, then an organization-scoped lookup). The Status select is validated and saved on Add and on Edit. A duplicate is the same name (case and accents ignored by the collation, inactive included), checked again in `SupplierService` inside a transaction whose first statement locks the organization row, as in `MedicineService`; the CSV import takes the same lock for every row. Phone and email use the frozen JavaScript patterns (`[0-9]`, not `\d`, because `\d` under `/u` accepts non-ASCII digits); capitals in an email are kept. Details builds `tel:` (spaces and hyphens removed, `+` kept) and `mailto:` (encoded, `@` kept) links in `supplier-details.js`. Purchase History is only the prototype's notice until L9 (what L9 and L10 add is in `ROADMAP.md`). The administrator dashboard's Add Supplier shortcut links to the list. Decision: plan D13. **L7 added `Customers`** at `/customers` as full pages (list, `/create`, `/{customer}`, `/{customer}/edit`; `CustomerController`, `StoreCustomerRequest`/`UpdateCustomerRequest`, `CustomerPolicy`, `App\Support\CustomerFieldRules` (the one place the field rules live), `App\Support\PhoneRules` (Phone B, reusable by L8/L18/L19), `CustomerCsvImport`; table `customers` with NO unique index, model `Customer` with `forOrganization()`, `addTo()`, `telHref()` and `mailtoHref()`; views in `resources/views/customers/`). All three roles list, search, filter, view, add, edit and import (the Cashier writes customers here for the first time); only the Administrator activates and deactivates (`role:ADMIN` before the `{customer}` lookup). There is no delete and no uniqueness rule: two customers may share a name, phone or email, so there is no service and no lock. **Notes are for the Administrator and the Pharmacist only** (`CustomerPolicy::viewNotes`, the one place that decides it): the Cashier's forms, details page and CSV have no Notes, and for a user without it the cleaned input, the rules and the saved values contain NO `notes` key at all, so a Cashier add, edit or import can never set, change or clear notes. Prescription History is also not rendered for the Cashier. Sales and prescriptions do not exist until L12-L14, so the Purchases and Last Purchase columns, the three summary cards and the Sales History counter show a dash and there is no "Sales" row button (what L12-L14 add is in `ROADMAP.md`). The status is never read from a request; an edit saves only the changed columns, so it cannot undo a deactivation. `Text::JS_SPACE` now holds the JavaScript whitespace list (the supplier patterns use it, behaviour unchanged). `x-form.input` takes an `autocomplete` value (default `off`), `x-page-header` an optional `title-aside` slot, and `x-form.input|textarea|select` show an empty field instead of crashing when a hand-made request flashes an array as old input. Page title `Customers` on all four pages. Decision: plan D14. Known and not fixed: the login and forgot-password pages print `old('identity')` directly and return a 500 for an array.
**L8 added `Administration → Users & Staff`** at `/users` (Administrator only; role middleware before the `{user}` lookup, then `UserPolicy`): `UserController`, `StoreUserRequest`/`UpdateUserRequest`, `UserService`, `App\Support\UserFieldRules` (the one place the field and password rules live), `UserRuleViolation`, `views/administration/users/{index,_fields}`, `user-details.js`, `user-form.js`. Routes `users.index|store|update|activate|deactivate`; Details, Add and Edit are modals, there is no delete, no CSV import and no migration (`/users/create` and `/users/{id}` do not exist; plan D15). Add reads the status (editable, default Active); Edit shows it disabled, never reads it and saves only changed columns. An Administrator is saved with `branch_id` NULL; staff need an active branch. **`UserService` locks, in one transaction and this order: all the organization's branch rows (same as `BranchService`), then all its Administrator rows, then the target; never the organization row (a branch insert needs a shared lock on it).** Guards: last active Administrator (kept in the service), own account (no deactivation, no role change, no own password here: that is Profile, L18). Password: at least 8 characters, at most 72 bytes, not only spaces, no null character, never flashed (use `withInput($request->except('password'))`). Deactivating and an Administrator's password reset delete the user's sessions (configured session connection and table, database driver) and cycle `remember_token`; `LoginController` no longer moves `updated_at`. `x-filter-bar` has an optional `:active` prop. Usernames: ASCII letters, digits, `.`, `-`, `_`; email and username unique across the whole table. Known and not fixed: a null character in the password at `/login` is a 500 for an unknown identity (reveals which accounts exist; L21). `ROADMAP.md` lists what L9-L14, L18 and L21 must respect. Decision: plan D15.
**L9 added `Procurement → Purchases`** at `/purchases` as full pages in the ACTIVE branch (`PurchaseController`, `StorePurchaseRequest`/`UpdatePurchaseRequest`, `PurchasePolicy`, `PurchaseService`, `ReferenceNumberService`, `App\Support\{PurchaseFieldRules, PurchaseSaveToken, PurchaseBranchGuard, SupplierPurchaseHistory}`, `views/procurement/purchases/`, `purchase-form.js`; tables `purchases` and `purchase_items`, models `Purchase`/`PurchaseItem` with `forOrganization()`/`inBranch()`). Routes `purchases.index|show` (Administrator and Pharmacist) and `purchases.create|store|edit|update|cancel` (Administrator); the Cashier gets 403; `{purchase}` is bound like `{medicine}` and the branch is checked by `PurchaseBranchGuard` (another branch's purchase is a 404, an Administrator is told it belongs to another branch, with no data). The frozen list is 8 per page with a Previous/Next-only pager (`vendor/pagination/previous-next`, `x-table-card pager=`), search over reference and supplier, Status, Supplier and From/To filters. A purchase takes organization, branch (the active one), creator, reference, status and totals from the server; a Draft is saved with its items in ONE transaction under a fixed lock order (branch rows via `Branch::lockAllOf()`, acting user, organization row, purchase row, supplier, medicines; the organization row always before supplier and medicine rows, read `PurchaseService`), the reference comes from `ReferenceNumberService` under that lock (`PUR-YYYY-NNNNNN`, year of creation, refused after 999999), money is exact integer cents (`Money::toCents/fromCents`, never a float, a total that does not fit DECIMAL(15,2) is a message), a one-time save token stops a double submit (remembered 24 hours), a stale Edit is refused (`updated_at` version), at most 100 rows and the form's last field `form_complete` refuse a cut-off request. Cancel Draft is Administrator only, one-way, never a delete. Receiving was added in L10 (below). Supplier Details shows the working branch's purchase history (Total Purchases and Last Purchase Date from Received purchases only, a dash when none). `scripts/concurrency-check.php` proves the locks with parallel processes on `pharmacare_test` (it wipes it). `Branch::lockAllOf()` replaced the branch lock in BranchService and UserService after it found a deadlock caused by the optimizer reading the rows in two different orders. Decision: plan D16.
**L10 added Receiving and Batches**: tables `medicine_batches` and `stock_movements` (models `MedicineBatch`, `StockMovement` with `forOrganization()`/`inBranch()`, nothing mass assignable, NO unique index on batches; `StockMovement` refuses Eloquent updates and deletes), enums `MovementType` (only `PURCHASE_RECEIPT`), `MovementDirection`, `ExpiryStatus` (section 30). `/purchases/{purchase}/receive` (`purchases.receive|receive.store`, Administrator and Pharmacist, active branch, Draft only; `PurchaseReceivingController`, `ReceivePurchaseRequest`, `PurchasePolicy::receive`, `App\Support\ReceivingFieldRules` (the one place the receive rules live), `receive.blade.php`, `_batch-row.blade.php`, `receive-form.js`; the confirm dialog is the shared `forms.js` one). **`PurchaseService::receive()`** is the one transaction: branch FOR SHARE (first), acting user (`lockActingUser`: active, same role, a Pharmacist still in the purchase's branch), organization FOR SHARE, purchase FOR UPDATE (Draft), its items FOR UPDATE (posted items must be exactly these, else stale), supplier FOR SHARE, medicines FOR UPDATE in id order (Active), then the lot check, then one batch and one `PURCHASE_RECEIPT`/`IN` movement per row, `quantity_received`, Received. Rules (plan D17): exact totals (no partial receiving), expiry after today (Kampala, no default) and not after 2099, manufacture date optional, from 2000, not after today, batch number max 100 and once per item ignoring case, a lot (medicine + number) has one expiry in the organization, an inactive medicine refuses the receive (an inactive supplier does not), 20 rows per item and 200 per receive, `form_complete`, the `PurchaseSaveToken` (used up only after the commit). `purchase_items` batch columns stay NULL. Purchase details: Batches column, View Batches modals (server-rendered), Received By; list and details Receive Stock links. Medicine Details: the active branch's first four batches (stock first by nearest expiry, then depleted; "Safe" not "In Stock"), Number of Batches, Nearest Valid Expiry (`App\Support\MedicineBatchContext`, `App\Support\ExpiryWarning` with `DEFAULT_DAYS`). The Pharmacist's Receive Stock shortcut links to the purchase list. `scripts/concurrency-check.php` rounds G-K. Decision: plan D17.
**L11 is split (plan D18) into L11A (read-only, complete) and L11B (complete, see below).** L11A added **`App\Support\CurrentStock`, the ONE place of the stock rule** (organization, ACTIVE branch, one "today" in Africa/Kampala read once and bound into the SQL, never `CURDATE()`; the organization's expiry warning days): `addTo()` joins per-medicine batch totals (forced `medicine_batches_stock_index`) and adds `saleable_stock` (batches with `expiry_date >= today`; the medicine's own status is not part of the figure, as frozen), `physical_stock`, `batch_count`, `nearest_expiry`, `stock_status` (`App\Enums\StockStatus`, `reorder_level` only; `default_low_stock_threshold` is unused) and `expiry_risk` (`App\Enums\ExpiryRisk`, the frozen `risk()` over batches with stock); `whereStatus()` / `whereRisk()` filter in SQL; `forMedicine()`; `summary()` gives the cards (Active medicines for saleable units, Low and Out of Stock; every batch with stock for Expiring Batches and Expired Quantity); `expiryStatusOf()`, `isAvailable()`, `isSaleable()` (stock, not expired, medicine Active). Pages: `/stock` (`stock.index`, every role; `StockController`, `MedicineBatchPolicy::viewAny`; 5 per page, Previous/Next, inactive medicines listed, one empty row), `/stock/{medicine}` (`stock.show`, every role; Batch Visibility 10 per page in the frozen order, the Stock Summary over every batch, the expired-units note, page title "Current Stock" as frozen) with the server-rendered Batch Details modal `inventory/stock/_batch-modal.blade.php` (the Cashier gets no receiving or cost fields or columns: `MedicineBatchPolicy::viewReceivingDetails`, absent from the HTML), and `/stock-movements` (`stock-movements.index`, `role:ADMIN,PHARMACIST`, `StockMovementController`, `StockMovementPolicy`; the frozen cards, filters (types present, users with a movement in the branch, Today / Last 7 / Last 30 Days / Custom Range with From and To), newest first, 10 per page, numbered pages, a server-rendered Movement Details modal per row with View Batch; Reference Type in the modal for the Administrator only, a display difference, not a permission; `stock-movement-filters.js`). No `{movement}` or `{batch}` route and no JSON. `MovementType::label()/badgeClass()`, `MovementDirection::label()/badgeClass()/icon()`. The Medicines list (Current Stock and Stock Status columns, the Stock Status filter `stock=`, the Low Stock, Out of Stock and Expiring Batches cards) and Medicine Details (all four Stock Summary figures; `MedicineBatchContext` keeps only its four-row table) use the same rule, and every View Stock opens Stock Details. The sidebar links Current Stock (every role) and Stock Movements (staff). New migration: `stock_movements_ledger_index (organization_id, branch_id, occurred_at)` and `stock_movements_type_index (organization_id, branch_id, movement_type)`; concurrency rounds A-K still 0 retries. `stock.css` got the `.stock-details > div, > aside {min-width:0}` phone fix. `scripts/e2e-stock-fixture.php` adds an expired and a depleted batch for `stock.spec.cjs` (isolated run only). Nothing in L11A writes stock. **L11B (complete, plan D19)** added Opening Stock, Adjustment In, Adjustment Out, Expired and Damaged on Stock Details, Administrator only: `StockAdjustmentController` (`stock.adjustments.store`, `stock.opening-stock.store`, `POST /stock/{medicine}/adjustments|opening-stock`, `role:ADMIN` before the lookup), `StoreStockAdjustmentRequest` / `StoreOpeningStockRequest`, `MedicineBatchPolicy::adjust`, **`App\Services\StockAdjustmentService`** (one transaction per action: branch FOR SHARE first, acting user FOR SHARE through `App\Support\ActingUser` (moved from `PurchaseService`), organization FOR UPDATE, medicine FOR UPDATE, batch FOR UPDATE, then the lot check / the highest `ADJ-` number / a FOR SHARE guard read of the new number, then the writes; exactly one movement per action), `App\Support\StockAdjustmentFieldRules` (the one place of the rules, messages and the notes format `"<Reason>: <note>"`, a contract for L17), `App\Support\StockAdjustmentToken`, `App\Exceptions\StockAdjustmentRuleViolation`, enums `MovementType` (+ `ADJUSTMENT_IN`, `ADJUSTMENT_OUT`, `EXPIRED`, `DAMAGED`, `direction()`, `adjustable()`), `ReferenceType::Adjustment`, `StockAdjustmentReason`; migration `stock_movements_reference_index (organization_id, reference_number)` (not unique); views `inventory/stock/_adjust-modal` and `_opening-stock-modal` (shared modal components; `x-form.select` gained an opt-in `option-data` prop), `stock-adjustment.js` (batch options per type, the confirm step through the shared dialog; Opening Stock's confirm lists the values that can never be changed). `ReceivingFieldRules::batchFieldErrors` / `otherLotExpiry` / `quantity` are shared with receiving (behaviour unchanged). Rules: In up to `quantity_received` (an expired batch too), Out and Damaged up to the balance, Expired only on a batch that expired before today; reason and note for In / Out, note for Damaged; an Inactive medicine refuses Opening Stock and Adjustment In; a balance that changed since the page was loaded is refused. `scripts/concurrency-check.php` rounds L-Q (0 retries). Open before deployment: correcting a batch's number, expiry or cost (`ROADMAP.md`). Decision: plan D19.
**L12 (complete, plan D20) added the Point of Sale, Sales History and Sale Details**: tables `sales` (no `prescription_id` until L14, no discount column), `sale_items` (the `unit_price` snapshot), `sale_item_batches`, `receipts` (one per sale, created at checkout; its pages are L13); models `Sale`, `SaleItem`, `SaleItemBatch`, `Receipt` (nothing mass assignable, Eloquent updates and deletes refused; the `StockTablesTest` source scan covers them); enums `SaleStatus` (Completed / Cancelled), `PaymentMethod` (Cash / Mobile Money), `MovementType::Sale` (OUT, "Sale", `info`), `ReferenceType::Sale` / `Receipt` (`SAL-` / `RCP-<year>-<6 digits>`). `/pos` (`pos.index`, POST `pos.checkout`, every role, the ACTIVE branch; `PosController`, `StoreSaleRequest`, `SalePolicy::create`): the catalog of Active medicines with `CurrentStock` saleable units, filtered by `pos.js` (at most 60 matching tiles), the cart in page memory, ONE normal form post (medicine ids and quantities, `shown_total_cents` only compared), Post/Redirect/Get to Sale Details; a refused checkout returns with the cart refilled and one message in `#posError`; a changed branch clears the cart with the frozen warning. **`App\Services\SaleCheckoutService` is the one checkout transaction**: branch FOR SHARE (first), acting user FOR SHARE (`ActingUser`, staff still in the branch), ORGANIZATION FOR UPDATE, customer FOR SHARE, medicines FOR UPDATE in id order, then per medicine **`App\Services\FefoAllocationService`** (FOR UPDATE, forced `medicine_batches_stock_index`, `quantity_remaining > 0`, `expiry_date >= today` bound in Kampala, ordered by expiry, received date, id), then the SAL / RCP numbers, then the sale, items, allocations, batch decrements, one SALE / OUT movement per batch (`reference_type` Sale, `reference_id` the sale) and the receipt. `App\Support\SaleFieldRules` (the one place of the checkout rules and messages: 50 lines, 10,000 per line, duplicates refused, a line priced 0 refused, Cash at least the total and at most UGX 1,000,000 above it, a changed price refuses with the new total), `SaleCheckoutToken` (double submit), `SaleRuleViolation`. `/sales` (`sales.index`) and `/sales/{sale}` (`sales.show`; `SaleController`, `SaleBranchGuard`, views `sales/{pos,index,show,_allocation-modal,unavailable}`): the frozen Sales History (search over reference, customer, Processed By and Walk-in Customer; Payment Method, Status, Date presets and From/To in Kampala; 10 per page) and Sale Details (Batch Allocation modal per item, View Batch opens `inventory/stock/_batch-modal`, the receipt number as text until L13, the frozen integrity warnings). **`SalePolicy` is the one place of sale visibility** (`view()` / `limitToVisible()` / `viewOthersSales`): the active branch for every role, the Cashier's own sales only; another branch's sale is a 404 (the Administrator is told to switch), another user's sale a 403 for the Cashier. Customers: Purchases, Last Purchase, the Sales button, the three cards and the Sales History table (paged at 10) through `App\Support\CustomerSalesSummary` (the Administrator's view is organization-wide). Sidebar links Point of Sale and Sales History (Receipts stays unavailable until L13); the dashboards link Open POS / New Sale / Sales History / View All Sales and the two View Current Stock actions; figures stay empty until L16. `stock-movement-filters.js` finds the Date select by `data-date-preset`. `ReferenceNumberService` (every type) reads the highest number as `ORDER BY <reference> DESC LIMIT 1` (one index step; `MAX()` with the LIKE read the whole year), and the Cashier's Sales History forces `sales_user_history_index` (EXPLAIN in plan D20). `scripts/concurrency-check.php` rounds R-Z (0 retries; it prints how long a checkout holds the organization row) and `scripts/e2e-sales-fixture.php` (real checkouts for the isolated browser run). Decision: plan D20.
**L12B (built, plan D21) added sale cancellation**: Cancel Sale on Sale Details (header actions, outline danger) for the Administrator only, on a Completed sale of the active branch made the same Kampala day (otherwise disabled with "Only a sale made today can be cancelled."; never rendered for the Pharmacist or the Cashier); the shared form modal `sales/_cancel-modal` (reason from `App\Enums\SaleCancellationReason`: Wrong item or quantity, Duplicate sale, Payment not received, Other; note required for Other, max 1000; Keep Sale / Cancel Sale; no script; `x-form-modal` gained opt-in `cancel` and `submit-class` props). `PATCH /sales/{sale}/cancel` (`sales.cancel`, `role:ADMIN` before the binding; `CancelSaleRequest` checks `SalePolicy::cancel` and `SaleBranchGuard` before the fields; `SaleCancellationController`; PRG with "Sale cancelled. Stock returned to its batches."; "already cancelled" and "not today" are warning toasts, every other refusal reopens the modal). **`App\Services\SaleCancellationService` is the one cancellation transaction**: branch S (first), acting user S (`ActingUser`), organization X, sale X (still Completed, same Kampala day), receipt X (must exist), `sale_items` and `sale_item_batches` S (locking reads; allocations must add up), medicines X in id order, batches X in id order by primary key in the sale's branch, then the batch limit (`quantity_remaining` + returned ≤ `quantity_received`, else refused whole naming the batch), then the writes: each batch back by exactly its allocation, one `SALE_CANCELLED` / IN movement per allocation (`reference_type` Sale, the sale id and SAL- number, "Stock returned by sale cancellation."), `Sale::markCancelled()`, `Receipt::markVoided()`. `App\Support\SaleCancellationFieldRules` (only reason, note and `form_complete` are read; its own cut-off message) and `SaleCancellationRuleViolation`. Schema (new migrations): `sales.cancelled_by` (restrictive FK to users), `cancelled_at`, `cancellation_reason`, `cancellation_note`, the CHECK `sales_cancellation_check`, `receipts.voided_at`. **`Sale::markCancelled()` and `Receipt::markVoided()` are the only update paths** of a sale and a receipt (the models refuse everything else; `StockTablesTest` allows only `SaleCancellationService` to call them). `MovementType::SaleCancelled` (IN, "Sale Cancelled", neutral). No form token (the locked status re-check stops a double submit). Display: the Cancellation Information card (Cancelled By with name and role for every role), "Receipt RCP-… was voided on …" (the frozen no-receipt text stays for a cancelled sale without a receipt row), Sale Cancelled rows in the ledger; Customers already count Completed sales only. The factories derive the cancellation columns and `voided_at` from the status. `scripts/concurrency-check.php` rounds AA-AG, the stricter `saleIntegrityProblems()` and `batchLedgerProblems()`; `scripts/e2e-sales-fixture.php` takes an optional quantity. What L13, L14, L16, L17 and L20 must respect is in `ROADMAP.md`. Next: L13 receipts. Decision: plan D21.

## Non-negotiables

1. **Frozen UI.** Migrate HTML → Blade with minimal markup change. Preserve Bootstrap 5, custom CSS, Lucide icons, spacing, modals, top-right toasts, responsive behaviour, print styles, branding and the sidebar/topbar shell. No generic Laravel starter UI, no new frameworks (no React, Vue, Alpine, Tailwind, Livewire, Inertia) unless formally approved.
2. **Organization isolation.** Every organization-owned query is scoped to the authenticated user's organization, resolved server-side. Never trust a browser-submitted `organization_id`.
3. **Branch isolation.** Purchases, medicine batches, stock movements, prescriptions, sales and receipts are branch-owned. Never mix or borrow stock across branches. Enforce this in the backend regardless of what the UI hides.
4. **`All Branches` is a reporting scope only** — never a branch, never `branch_id = "all"`.
5. **Historical branch is immutable.** Switching branch or reassigning a user never rewrites an existing transaction's branch.
6. **Server-side authorization.** Hidden buttons and sidebar items are not security. Use middleware, gates, policies and service-level checks. Consult `ROLE_PERMISSION_MATRIX.md` before implementing any protected action.
7. **Server-derived ownership.** `organization_id`, `branch_id`, `role_id`, `status`, `created_by`, `received_by`, `user_id` are never mass-assignable from a normal request.
8. **No unapproved features.** No new modules, roles, dashboards, reports, settings, permissions or database concepts.
9. **Clean application, no prototype data.** The JS prototype is a UI reference only. Never copy its mock data (branches, medicines, customers, suppliers, users, prices, stock) into Blade views, migrations, seeders, factories or tests. Views render controller data and show empty states when there is none. Seed only what `AGENTS.md` §48 allows. If unsure, ask.

## Roles (exactly three)

| Role | Branch scope | Summary |
|---|---|---|
| Administrator | May switch among active branches in the organization | Full access, including Users, System Settings, branding |
| Pharmacist | Assigned branch only | Medicines (add/edit), stock, receiving, prescriptions, customers, POS, relevant reports |
| Cashier | Assigned branch only | POS, sales history, receipts, customers (add/edit), current stock and alert viewing, profile. **No standalone Categories, Stock Movements or Reports pages, and no Suppliers/Purchases/Users/Settings** |

Do not add Super Admin, Branch Manager, Storekeeper, Accountant, Procurement Officer or Sales Manager. The Platform Administrator is a deferred future layer.

## Database (`docs/DATABASE_DESIGN.md` is authoritative)

The 19 approved tables (the framework tables `sessions`, `cache` and `cache_locks` are Laravel infrastructure, not business tables, and are not counted). Migration order (`DATABASE_DESIGN.md` §52, dependency-safe):

`organizations` → `branches` → `roles` → `users` → `medicine_categories` → `medicines` → `suppliers` → `customers` → `purchases` → `purchase_items` → `medicine_batches` → `prescriptions` → `prescription_items` → `sales` → `sale_items` → `sale_item_batches` → `receipts` → `stock_movements` → `system_settings`

Do not create tables or models for anything else (no subscriptions, tenants, transfers, refunds, etc.).

Key rules:
- **Medicine ≠ Batch.** Medicines are catalog data. Batch number, expiry, received quantity, remaining quantity and purchase cost live on `medicine_batches`, never on `medicines`.
- **`medicine_batches.quantity_remaining` is the authoritative balance.** Branch stock for a medicine is the sum of valid batches for that organization and branch. There is no free-edit stock field.
- **Every meaningful stock change writes a `stock_movements` row.** Movements are a ledger: do not casually edit or delete them.
- **`sale_item_batches` is required.** One sale item can consume several batches; allocations must sum to the sale item quantity. Never collapse this into a single `batch_id` on `sale_items`.
- **Snapshots are intentional.** `sale_items.unit_price` and `purchase_items.unit_cost` never change when current prices change.
- **Deactivate, don't delete,** users, medicines, suppliers, customers, categories and branches that have history. Use status-based deactivation rather than blanket soft deletes. Use restrictive foreign keys on historical records.
- **No refunds, no discounts (decided).** `sales.status` is `Completed` / `Cancelled` only, and `sales` has no discount column. `purchases.status` is Draft / Received / Cancelled. `RETURN_IN` / `RETURN_OUT` movements are deferred too.
- **Expiry and depleted state are derived, never stored (decided).** `medicine_batches` has no `status` column in the MVP. Expired means `expiry_date < today` in `Africa/Kampala`; a batch expiring today is still saleable that day. Depleted means `quantity_remaining = 0`. Apply the `expiry_date >= today` filter inside the locked FEFO query so a batch that expires mid-checkout is excluded. Do not add a scheduled job or flag to maintain expiry.
- **Expired stock leaves the books by write-off.** It stays physical stock until an approved adjustment creates an `EXPIRED` (or `DAMAGED`) movement, direction OUT, and reduces `quantity_remaining` in the same transaction.
- **Movement types** use the `DATABASE_DESIGN.md` §20 names (`PURCHASE_RECEIPT`, `SALE`, `SALE_CANCELLED` (L12B), `ADJUSTMENT_IN`, `ADJUSTMENT_OUT`, `EXPIRED`, `DAMAGED`) plus the separate `direction` column (IN/OUT). The integration plan's shorthand ("PURCHASE / IN") means type + direction. Opening stock is an `ADJUSTMENT_IN` with reason "Opening Stock".
- **Column names come from `DATABASE_DESIGN.md`,** not from shorthand in other docs (for example `medicine_batch_id`, not `batch_id`; `sale_reference`, not `reference`).
- **References are unique per organization (decided).** Composite unique index, for example `(organization_id, sale_reference)`; one sequence per organization, reference type and calendar year, generated server-side inside the creating transaction and safe under concurrency (lock and/or retry on unique violation). No counter table or 20th table without approval.
- Naming: plural `snake_case` tables, `snake_case` columns, `singular_id` foreign keys, unsigned integers for quantities, `DECIMAL(15,2)` for money, real date/time types.
- Unique references and the recommended unique constraints are listed in `DATABASE_DESIGN.md` §47. Batch uniqueness is not yet confirmed against real supplier data — do not enforce a strict composite constraint without approval.

## Business workflows (services, not fat controllers)

Put these in dedicated service classes (for example `PurchaseReceivingService`, `SaleCheckoutService`, `FefoAllocationService`, `StockAdjustmentService`, `PrescriptionDispensingService`, `ReceiptService`, `ReferenceNumberService`; final names follow the project's convention). Controllers only validate, authorize, call a service and return a view or response.

- **Purchases:** statuses Draft / Received / Cancelled. Receiving creates batches and stock movements atomically, blocks duplicate receiving, and takes its branch from the purchase.
- **Sale checkout:** validate cart, branch, medicine status and stock → FEFO allocation → lock batch rows → create sale, sale items, allocations → decrement batches → create stock movements → create receipt → commit. Use `DB::transaction()` + `lockForUpdate()` + re-check quantity. Never trust browser stock values or a browser-chosen batch.
- **FEFO:** eligible batches for the current organization and branch, exclude expired batches (there is no blocked state in the MVP), order by earliest expiry.
- **Expiry:** batch-specific. A batch with `expiry_date < today` is not normally saleable. Expiry and low-stock alerts are branch-aware.
- **Prescriptions:** creating one never reduces stock. Dispensing goes through the same sales/FEFO engine and must happen exactly once.
- **Reference numbers** are generated server-side: `PUR-2026-000001`, `SAL-…`, `RCP-…`, `PRE-…`, `ADJ-…`.
- **Reports and alerts are read-only** consumers of transaction data.

## Routes and navigation

Follow `INFORMATION_ARCHITECTURE.md`; keep readable routes such as `/dashboard`, `/medicines`, `/categories`, `/stock`, `/stock-movements`, `/suppliers`, `/purchases`, `/pos`, `/sales`, `/prescriptions`, `/customers`, `/reports`, `/users`, `/profile`, `/settings`, and preserve sidebar active states on nested routes. Batches are a contextual entity (medicine details, stock, purchases, expiry alerts), not a permanent sidebar item. Prefer named routes and `route()`. Server-rendered Blade with normal form POST/redirect is the default; use JSON/AJAX only where the frozen UI clearly needs in-place updates. Do not build a separate SPA API.

**Scoping and safety details from the integration plan**
- Route model binding must not expose records across organizations or outside the user's branch scope. Never call bare `Model::findOrFail($id)` on tenant-owned models; use scoped queries plus policies.
- An Administrator's selected branch lives in the server-side session after validation. Pharmacist and Cashier always use their assigned branch. A submitted `branch_id` is always verified against organization and role.
- Walk-in sales use `customer_id = NULL`. Do not create a fake walk-in customer row.
- Purchase branch is immutable after creation. Protect the last active Administrator from deactivation or demotion.
- No tenant switcher and no platform-level screens.
- Whitelist sortable fields. Rate-limit login and password endpoints. Provide consistent 403/404/419/500 pages that never leak debug details.
- Store the logo with Laravel Storage as a path (never base64). The favicon stays a bundled static asset.
- Never cache stock. Keep receipt print layouts separate from the app shell.

## Frontend and Blade conventions

- Build a shared shell once (layout, sidebar, topbar, footer, toasts, table/form/pagination/modal components). Never duplicate the shell per view. Reuse → extend → refactor → create new.
- Discounts are out of the MVP. If the frozen POS prototype still renders a Discount row, remove it as the smallest documented UI change and list it in the phase summary. Do not build discount logic.
- Colors, radii and shadows come from the existing centralized CSS variables. Do not scatter one-off colors.
- Page titles follow `[Page Name] | JOCINA Pharmacy`. Keep the logo, favicon and organization branding behaviour.
- Footer stays: `Developed with love by BaCorn Tech` with the subtle heart Lucide icon.
- Toasts are top-right, and a success toast only appears after the backend operation actually succeeds.
- Feedback and validation follow `AGENTS.md` §57: Form Requests are authoritative; forms POST then redirect; success/error toasts come from a `toast` session flash read by one shared toast partial that calls the existing `showToast()`; validation errors show inline with old input plus one error toast; a failed modal form reopens the same modal; no `fetch`/JSON submission unless a phase prompt approves it; no `alert()`.
- Use modals only where the frozen UI already does (small category and supplier forms, confirmations; Customers and Medicines use full pages). Never turn POS, receiving, multi-item purchases or reports into oversized modals.
- Forms: CSRF, method spoofing, visible validation errors, old input retained, no server-controlled ownership fields as trusted inputs.
- Replace mock/localStorage logic gradually. Don't remove working UI behaviour before its Laravel replacement works. Never import the prototype's mock data while doing so.
- Validate uploads (logo, profile image) for type, size, extension and storage path. Never trust client filenames or MIME types.
- CSV import (categories, medicines, suppliers, customers only) follows the CSV Import Contract in AGENTS.md section 67.

## Explicitly deferred (do not build)

Subscriptions and billing, tenant onboarding, Platform Administrator UI, payment gateway, accounting, payroll, insurance, hospital/lab modules, e-commerce, delivery, supplier portal, customer mobile app, advanced CRM, loyalty, complex warehouse management, enterprise procurement, **inter-branch stock transfers**, credit sales, split payments, discounts/promotions, refunds, sales and purchase returns, a stored batch status. Also not among the 19 approved tables: an audit-log table (the plan says to consider one before commercial launch, not for the pilot). `organizations` and `branches` are **included now**.

## Build order (one phase at a time)

Phases follow `LARAVEL_BACKEND_INTEGRATION_PLAN.md`:

L0 Laravel foundation and frontend preservation → L1 Organization/Branch foundation → L2 Authentication and authorization → L3 Shared Blade shell → L3B Branch management → L4 Categories → L5 Medicines → L6 Suppliers → L7 Customers → L8 Users & Staff → L9 Purchases → L10 Receiving/Batches → L11A Current Stock/Stock Movements ledger (read-only) → L11B Opening Stock/adjustments/write-offs → L12 POS/Sales/FEFO → L13 Receipts → L14 Prescriptions/Dispensing → L15 Alerts → L16 Dashboard → L17 Reports → L18 Profile & Password → L19 System Settings/Branding → L20 Cross-module integration audit → L21 Pilot hardening.

- Start with L0–L3. Do not begin Medicines or POS first, and do not start POS before receiving and inventory are stable. Reports and dashboard come after their source modules; never create independent totals.
- **Phase gate:** do not move to the next critical dependency while the current one has unresolved critical failures. **Module freeze:** once a module passes its audit, do not casually change it while integrating later modules.
- Per-module pattern: documentation review → database/model review → route/controller/service → validation → authorization → Blade data binding → CRUD/workflow tests → cross-module reconciliation → Playwright audit → freeze.
- Blade structure (plan §16): `resources/views/layouts/app.blade.php` plus `partials/` (sidebar, topbar, footer, toast, breadcrumbs) and folders per area. Move static assets into the appropriate `public`/build location without duplicating copies.
- Per phase: context audit → plan → implement → tests → browser verification → review → sign-off. Touch only the files the phase needs. Record unrelated discoveries and report them instead of fixing them silently.

## Testing

- Pest feature tests are the default; unit tests for FEFO, stock calculations and reference generation. Create tests with `php artisan make:test --pest`. Use model factories. Tests must not depend on seeded or prototype data.
- The `testing-best-practices` skill that the Boost block mentions is not installed. Before writing tests, read its files in `vendor/laravel/boost/.ai/laravel/skill/testing-best-practices/`. Where they differ from `AGENTS.md` or `docs/`, the project documents win.
- Keep the Playwright suite for real workflows, responsive behaviour, modals, toasts, printing and role-specific UI.
- **Mandatory high-risk coverage:** cross-branch stock cannot be consumed; cross-organization access is blocked; unauthorized roles are blocked; duplicate receiving is blocked; expired stock cannot be sold; FEFO ordering is correct; one sale can span multiple batches; double submission never double-decrements; no negative batch balances; a batch that expires between cart and checkout is excluded, a batch expiring today is still saleable and one that expired yesterday is not; expired write-off creates an `EXPIRED` movement and reduces the balance exactly once; references are unique per organization under concurrent creation; receipts keep their original branch; prescription creation leaves stock unchanged and dispensing reduces it exactly once; user reassignment and price changes never rewrite history.
- After generating migrations: migrate a clean database, verify foreign keys, run the approved seeders (§48), inspect the seeded roles, organization, initial branch and test users (and confirm nothing else was seeded), verify relationships, run tests — only then build higher-level workflows.
- Data integrity checks to test: allocations sum to sale item quantity; completed sale ⇒ receipt + stock movements + reduced batches; received purchase ⇒ batches + stock movements.

## Seed data (clean by default — full rule in `AGENTS.md` §48)

- **Always seeded:** the three roles only.
- **Local/testing only (refuse to run in production):** one organization (`JOCINA Pharmacy`) with its `system_settings` row, ONE initial branch (`Main Branch`), and one fake `.test` user per role for testing authentication and role dashboards. Passwords come from `.env` or are generated; never hardcoded.
- **Not seeded:** categories, medicines, batches, suppliers, customers, purchases, sales, prescriptions, extra branches or extra users. No sample data unless the developer explicitly asks for it in the current phase, and then only through a separate, never-default `DemoDataSeeder` built from factories.
- "Ntinda Branch" in the prototype is fictional and must not appear in backend code.
- Branch management (Administration → Branches: add, edit, activate/deactivate; Administrator-only) is an approved feature. Extra branches are created through it once built, never seeded. Until then, create no extra branch unless the developer asks in the current phase.

## Working agreements

- Never commit `.env`, secrets, keys or `vendor/`, `node_modules/`, `test-results/`, `playwright-report/` or `*.log`. Document configuration names in `.env.example`.
- Check `git status` before major phases, commit stable work with descriptive messages, avoid destructive resets, and never force-push without explicit approval.
- Don't add Composer or npm dependencies without approval, and never one that Laravel already covers.
- Never disable authorization, bypass branch or organization filters, decrement stock outside a controlled workflow, or delete historical records to make something work.
- End each meaningful phase with a summary: what changed, files changed, business rules implemented, tests run, browser checks performed, known issues, documentation assumptions, recommended next phase. Do not claim tests or browser checks that weren't run.
- Priority order when trade-offs appear: correctness → security → data integrity → authorization → historical traceability → UI preservation → maintainability → performance.

</project-context>

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

The Laravel Boost guidelines are specifically curated by Laravel maintainers for this application. These guidelines should be followed closely to ensure the best experience when building Laravel applications.

## Foundational Context

This application is a Laravel application running on PHP 8.5. You are an expert with the Laravel ecosystem. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If the user doesn't see a frontend change reflected in the UI, it could mean they need to run `npm run build`, `npm run dev`, or `composer run dev`. Ask them.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

## Replies

- Be concise in your explanations - focus on what's important rather than explaining obvious details.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists (settled decisions, non-obvious traps, standing constraints). Framework and package guidelines that only apply to specific paths (testing, frontend, components) also live there, under `.ai/rules/boost` — this is not just recorded decisions, it is load-bearing guidance you have not seen inline. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Test every code change by adding or updating a test.
- Run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

## Vite Error

- If you receive an "Illuminate\Foundation\ViteException: Unable to locate file in Vite manifest" error, you can run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.
- After the feature tests pass, ask the user to run the complete suite with `php artisan test --compact`.

</laravel-boost-guidelines>
