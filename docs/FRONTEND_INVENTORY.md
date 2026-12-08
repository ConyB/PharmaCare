# FRONTEND_INVENTORY.md

## PharmaCare — Read-only inventory of the frozen frontend

**Status:** descriptive only. This file records what exists in the prototype. It proposes no redesigns or fixes. Where the prototype and a governing document disagree, the difference is listed as an observation or an open question, not resolved.

**Fictional data notice:** the prototype's mock data is fictional demo data. This inventory records collection names, field names, types and record counts only. No mock record values are copied here and none are real.

---

## 0. Scope and method

### 0.1 Files opened (all of them, in full)

| Location | Files |
|---|---|
| `resources/prototype/` | `index.html`, `login.html`, `forgot-password.html` |
| `public/assets/js/` (22 files) | `app.js`, `components.js`, `mock-data.js`, `csv-import.js`, `auth.js`, `dashboard.js`, `branches.js`, `categories.js`, `medicines.js`, `batch-details.js`, `stock.js`, `stock-movements.js`, `alerts.js`, `suppliers.js`, `purchases.js`, `customers.js`, `prescriptions.js`, `sales.js`, `reports.js`, `users.js`, `profile.js`, `settings.js` |
| `public/assets/css/` | `app.css` (first 80 lines read in full; the rest was inspected by grep), `components.css` (first 40 lines read; the rest inspected by grep), `responsive.css` (first 30 lines, each line truncated to 300 characters), `auth.css` (first 8 lines, each truncated to 200 characters), plus grep inspection of every other CSS file. The 15 module CSS files were not read line by line. |
| `public/assets/vendor/` | `bootstrap.min.css`, `bootstrap.bundle.min.js`, `lucide.min.js`. Only the version banner of each was inspected. |
| `public/assets/images/` | `JOCINA_logo.png`, `auth-pharmacy-panel.png`. Directory entries and sizes only. The images were not viewed. |

CSS note: counts of `@media print`, `:root` and `var(--…)` use were taken by grep. The module CSS files were not read in full, so the Section 6 and Section 8 CSS findings are limited to what grep surfaced.

### 0.2 Governing documents read

`CLAUDE.md`, `AGENTS.md` (§7, §8, §41–43, §48, §57–58 read in full; other sections located by heading only), `docs/LARAVEL_BACKEND_INTEGRATION_PLAN.md` (§15–§19, §27), `docs/UI_UX_SYSTEM.md` (headings, §4 and §73 only), `docs/INFORMATION_ARCHITECTURE.md` (headings, §3 navigation, route concepts, customers and users excerpts), `docs/ROLE_PERMISSION_MATRIX.md` (§1, §5, §6, §8–§9, §12–§17, §20–§29, §30 partly), `docs/DATABASE_DESIGN.md` (§9–§28 table definitions; column names and types only).

### 0.3 Prototype files elsewhere

Searching the repository for prototype markers (`PharmaCareState`, `mockMedicines`, `assets/js`, all `*.html`) found **no prototype files outside** `resources/prototype/` and `public/assets/`.

Other observations about the working tree (not prototype files):
- `resources/views/` already contains Laravel starter views: Breeze-style `auth/*`, `layouts/app.blade.php`, `layouts/guest.blade.php`, `layouts/navigation.blade.php`, `components/*`, `profile/*`, `dashboard.blade.php`, `welcome.blade.php`, and an `admin/` folder (`admin_master`, `body/header`, `body/sidebar`, `body/footer`, `index`). **I did not open these files.** Their origin is unknown to me.
- `resources/css/app.css`, `resources/js/app.js`, `tailwind.config.js` and `postcss.config.js` exist, and `public/build/` holds a Vite build. I did not open them.
- **Update (after Phase L0):** `tests/e2e` (the prototype Playwright specs, including `csv-import.spec.cjs`), `tests/e2e-laravel`, `playwright.config.cjs`, `playwright.prototype.config.cjs` and `.github/workflows/` are now present in the working tree. The old prototype specs in `tests/e2e` cannot run, because the prototype HTML files moved to `resources/prototype/`. The original statement, made when the inventory was written, was that these paths were absent. `tests/` also holds `Feature/`, `Unit/`, `Pest.php` and `TestCase.php`. `package.json` and `composer.json` were not opened.
- The three HTML files reference `assets/…` (relative). The files live at `resources/prototype/` while the assets live at `public/assets/`, so those relative paths do not resolve from where the HTML now sits.
- Application source files for modules, controllers and models were not inspected. `app/`, `routes/` and `database/` were listed by file name only.

---

## 1. Page / module map

### 1.1 How the prototype renders pages

`index.html` is a single-page shell with empty containers (`#appSidebar`, `#appTopbar`, `#pageContent`) plus one static footer, toast container and two modals. All pages are drawn client-side by `app.js` into `#pageContent`. Routing is by **URL hash** (`#medicines`, `#medicine-details/101`). `login.html` and `forgot-password.html` are separate static files.

Hash route ids are internal (`activeId`) and are not the same as the INFORMATION_ARCHITECTURE.md routes below.

### 1.2 Map

"Prototype state" shows how the screen is built today. "IA route" is the route in `INFORMATION_ARCHITECTURE.md` where one is defined; "—" means the IA defines none.

| Screen | Prototype hash id | JS module (renderer) | Prototype state | IA route | Blade view it should become (proposed folder per plan §16) |
|---|---|---|---|---|---|
| Login | `login.html` | `auth.js` | separate HTML | — (auth, not in IA route list) | `auth/login.blade.php` |
| Forgot password | `forgot-password.html` | `auth.js` | separate HTML, simulated | — | `auth/forgot-password.blade.php` |
| Dashboard (3 role variants) | `#dashboard` | `dashboard.js` | page | `/dashboard` (`dashboard`; every role, the active branch; real figures since L16, plan D25) | `dashboard/{admin,pharmacist,cashier}.blade.php` (one file per role) + the shared `components/dashboard/*` (header, kpi, section, alert-cards, quick-actions, empty, recent-sales, time); every value from `App\Support\DashboardData`. **Deliberate differences (L16):** Top Selling's line reads "Units sold, last 30 days" (frozen "Completed sale units", which counted all time); the time columns use one date-and-time format, "3 Dec, 4:10 PM" (`x-dashboard.time`, Kampala; frozen: the time alone), while Expiry Date and Prescription Date keep the module pages' date format. The Expiring Batches note is the frozen "Within N days" again (N from the expiry warning days). **Deliberate addition (L16):** reference numbers (sale, receipt, purchase, prescription) link to their details pages when the user may open them; the Cashier's Recent Receipts links both the receipt and the sale. Every value is escaped by Blade. |
| Medicines list | `#medicines` | `medicines.js` (`index`) | page | `/medicines` | `inventory/medicines/index.blade.php` (built in L5) |
| Add Medicine | `#medicine-create` | `medicines.js` (`create`) | full page form | `/medicines/create` | `inventory/medicines/create.blade.php` (shares `_form.blade.php` with edit) |
| Medicine details | `#medicine-details/{id}` | `medicines.js` (`details`) | page | `/medicines/{id}` | `inventory/medicines/show.blade.php` (the Activate/Deactivate button is `_status-button.blade.php`) |
| Edit Medicine | `#medicine-edit/{id}` | `medicines.js` (`edit`) | full page form | `/medicines/{id}/edit` | `inventory/medicines/edit.blade.php` |
| Categories | `#categories` | `categories.js` | page + **modal** forms (add/edit/view) | `/categories` | `inventory/categories/index.blade.php` (+ `_fields.blade.php`; Details, Add and Edit are modals on the list; built in L4) |
| Current Stock list | `#stock` | `stock.js` (`index`) | page | `/stock` (`stock.index`, every role; built in L11A, plan D18) | `inventory/stock/index.blade.php` |
| Stock details (per medicine) | `#stock-details/{medicineId}` | `stock.js` (`details`) | page | `/stock/{medicineId}` (`stock.show`, every role; L11A) | `inventory/stock/show.blade.php` |
| Record Opening Stock (L11B, **deliberate addition**: no prototype screen) | — | — | **modal** on Stock Details, Administrator only | `POST /stock/{medicineId}/opening-stock` (`stock.opening-stock.store`, plan D19) | `inventory/stock/_opening-stock-modal.blade.php` (shared modal components; `stock-adjustment.js` confirm step listing the values that cannot be changed later) |
| Adjust / Write Off (L11B, **deliberate addition**: no prototype screen) | — | — | **modal** on Stock Details, Administrator only | `POST /stock/{medicineId}/adjustments` (`stock.adjustments.store`, plan D19) | `inventory/stock/_adjust-modal.blade.php` (Type, Batch, Quantity, Reason for In / Out, Note; `stock-adjustment.js` filters the batches per type and runs the confirm step) |
| Batch details | `#batch-details/{batchId}` | `batch-details.js` | **modal** over stock details | — (batch is contextual per IA §3) | `inventory/stock/_batch-modal.blade.php`, one server-rendered modal per batch on Stock Details and Stock Movements (L11A; no route, no fetch) |
| Stock Movements | `#movements` | `stock-movements.js` | page + detail **modal** | `/stock-movements` (`stock-movements.index`, Administrator and Pharmacist; L11A) | `inventory/stock-movements/index.blade.php` (+ `_movement-modal.blade.php`, one per row; `stock-movement-filters.js` switches the Date select to Custom Range) |
| Suppliers | `#suppliers` | `suppliers.js` | page + **modal** forms (add/edit/view) | `/suppliers` (Details, Add and Edit are modals on the list; there is no `/suppliers/{id}` page) | `procurement/suppliers/index.blade.php` (+ `_fields.blade.php`; built in L6; `supplier-details.js` fills the Details modal) |
| Purchases list | `#purchases` | `purchases.js` (`index`) | page | `/purchases` (`purchases.index`; built in L9, Administrator and Pharmacist) | `procurement/purchases/index.blade.php` (Previous/Next pager: `vendor/pagination/previous-next.blade.php`) |
| New / Edit Draft Purchase | `#purchase-create`, `#purchase-edit/{id}` | `purchases.js` (`form`) | full page form | `/purchases/create` and `/purchases/{id}/edit` (L9, answer to question 23; Administrator only; `purchases.create|store|edit|update`, and `purchases.cancel` is a PATCH from the details page) | `procurement/purchases/create.blade.php`, `edit.blade.php` (shared `_form.blade.php` and `_item-row.blade.php`; `purchase-form.js` adds and removes rows) |
| Purchase details | `#purchase-details/{id}` | `purchases.js` (`details`) | page + batches **modal** | `/purchases/{id}` (`purchases.show`, L9; the batches modal since L10: one server-rendered modal per item) | `procurement/purchases/show.blade.php` |
| Receive Stock | `#purchase-receive/{id}` | `purchases.js` (`receive`) | full page form | `/purchases/{id}/receive` (`purchases.receive`, `purchases.receive.store`, L10) | `procurement/purchases/receive.blade.php` (+ `_batch-row`, `receive-form.js`) |
| Point of Sale | `#pos` | `sales.js` (`pos`) | page (cart in JS memory) | `/pos` (`pos.index`, POST `pos.checkout`; every role; built in L12, plan D20) | `sales/pos.blade.php` (+ `pos.js`). **Deliberate differences:** at most 60 matching tiles are shown, with "Showing 60 of N matching medicines. Type more of the name to narrow the list."; a server refusal shows its own message in `#posError` (the medicine is named in the stock and status messages); the "Sale details changed while confirmation was open" check is not needed (the confirm dialog blocks the cart); the header uses the shared breadcrumbs |
| Prescription dispensing (POS variant) | `#pos` with prescription context | `sales.js` (`prescriptionPos`) | same route, locked cart | `/prescriptions/{id}/dispense` (`prescriptions.dispense`, POST `prescriptions.dispense.store`; Administrator and Pharmacist, the active branch; built in L14, plan D23) | `prescriptions/dispense.blade.php` (+ `prescription-dispense.js`): the frozen page (context card, fixed customer, locked lines, payment, change, Complete Sale, Cancel Dispensing with the frozen confirmations), server-rendered; Complete Sale posts once to `SaleCheckoutService::dispense()` and lands on the receipt like any sale. **Deliberate differences:** its own route instead of `/pos` with a prescription in memory; a line whose quantity is above the branch's saleable units shows "Only N saleable units are currently available." under it, `#posError` shows "Some prescribed quantities are not available in this branch. Receive stock or edit the prescription before dispensing." and Complete Sale stays disabled; a refused dispense comes back to this page with one message in `#posError` (the frozen "The prescription dispensing context changed. Return to the prescription and start dispensing again." when the prescription, its items or its customer changed) |
| Sales History | `#sales-history` | `sales.js` (`history`) | page | `/sales` (`sales.index`; every role, the active branch, the Cashier's own; L12) | `sales/index.blade.php` (the frozen filters; `stock-movement-filters.js` switches the Date select to Custom Range). The Reset Filters button shows only while a filter is on (the shared filter bar), as on every converted list |
| Sale details | `#sale-details/{id}` | `sales.js` (`saleDetails`) | page + allocation **modal** | `/sales/{id}` (`sales.show`; L12) | `sales/show.blade.php` (+ `_allocation-modal.blade.php`, one per item; the Batch Details modals are `inventory/stock/_batch-modal`; `sales/unavailable.blade.php` is the frozen recordBoundary). ~~**Until L13:** no View Receipt / Print Receipt buttons; the receipt card shows the number and time as text.~~ **L13 (plan D22):** the frozen View Receipt and Print Receipt (the print page, in a new tab) in the header actions for a Completed sale; View Receipt only for a cancelled sale's voided receipt; the receipt card keeps its texts. **L12B (plan D21):** a Cancel Sale button and `sales/_cancel-modal.blade.php` (a **deliberate addition**, see the next row), the Cancellation Information card after Payment Information, and for a cancelled sale with a receipt row "Receipt RCP-… was voided on <date and time>." (a **deliberate difference**: the frozen text "No receipt is available for this cancelled sale." stays only for a cancelled sale without a receipt row) |
| Cancel Sale (L12B, **deliberate addition**: the prototype has no cancel action) | — | — | **modal** on Sale Details, Administrator only, a Completed sale of the active branch made the same day (otherwise the button is disabled with "Only a sale made today can be cancelled.") | `PATCH /sales/{saleId}/cancel` (`sales.cancel`, plan D21) | `sales/_cancel-modal.blade.php` (the shared form modal: title "Cancel Sale SAL-…?", what it does, items, units and total, Reason, Note, Keep Sale / Cancel Sale; no script: the modal is the confirmation) |
| Receipts list | `#receipts` | `sales.js` (`receipts`) | page | `/receipts` (`receipts.index`; every role, the active branch, the Cashier's own sales' receipts; L13) | `sales/receipts/index.blade.php` (the frozen columns, search, Payment Method and Date filters, 10 per page; View Receipt and Print Receipt, which opens the print page in a new tab). **Deliberate additions (plan D22):** a Status filter (All Statuses / Valid / Void) and a red Void badge; a voided row's Print Receipt is disabled. **Deliberate difference:** a cancelled sale's receipt stays listed (the prototype leaves it out) |
| Receipt (printable) | `#sale-receipt/{receiptId}` | `sales.js` (`receipt`) | page, print CSS | `/receipts/{id}` (`receipts.show`; L13) | `sales/receipts/show.blade.php` inside the shell (Back to Receipts; **New Sale**, a deliberate addition; Print Receipt opens the print page in a new tab; no View Sale button) with the shared card `sales/receipts/_receipt.blade.php`. **Deliberate difference:** a voided receipt is shown with a VOID band inside the card and Print disabled ("A voided receipt cannot be printed.") |
| Receipt print page (L13, **deliberate difference**: the prototype prints the receipt page itself with the shell hidden) | — | — | page in a new tab, its own layout | `/receipts/{id}/print` (`receipts.print`, plan D22) | `sales/receipts/print.blade.php` on `layouts/print.blade.php` (no shell; the same card plus a "Printed <date> by <name> (<role>)" line, a **deliberate addition**; `receipt-print.css`; `receipt-print.js` calls `window.print()` once). A voided receipt's print page redirects to the receipt page with a warning toast |
| Prescriptions list | `#prescriptions` | `prescriptions.js` (`listing`) | page | `/prescriptions` (`prescriptions.index`; Administrator and Pharmacist, the active branch; L14) | `prescriptions/index.blade.php` (the frozen columns, search, Status and date filters, row actions View / Edit / Process / Dispense / Cancel, the SAL- number under the reference). **Deliberate difference:** the SAL- line under the reference shows only the prescription's Completed dispensing sale (the frozen `saleFor()` shows any linked sale, so a cancelled one too); cancelled dispensing sales are listed on the details page |
| Add / Edit Prescription | `#prescription-create`, `#prescription-edit/{id}` | `prescriptions.js` (`form`) | full page form | `/prescriptions/create` and `/prescriptions/{id}/edit` (`prescriptions.create|store|edit|update`; L14, answer to question 22; Edit only while Pending or Processing, otherwise the frozen "cannot be edited" page) | `prescriptions/create.blade.php`, `edit.blade.php` (shared `_form.blade.php`; `prescription-form.js` adds and removes item rows) |
| Prescription details | `#prescription-details/{id}` | `prescriptions.js` (`details`) | page | `/prescriptions/{id}` (`prescriptions.show`; Process and Cancel are PATCH `prescriptions.process` / `prescriptions.cancel` with the frozen confirmations; L14) | `prescriptions/show.blade.php` (the Dispensing Sale card with the SAL- number, its status, the receipt link and View Sale). **Deliberate addition:** one line per cancelled dispensing sale, "Sale SAL-… was cancelled on <date and time>." (a sale cancellation returns the prescription to Pending, plan D23) |
| Customers list | `#customers` | `customers.js` (`listing`) | page | `/customers` | `customers/index.blade.php` (since L12 the Purchases and Last Purchase columns and the Sales button; the details page's Sales History table is paged at 10, a **deliberate difference**: the frozen table lists every sale) |
| Add / Edit Customer | `#customer-create`, `#customer-edit/{id}` | `customers.js` (`customerForm`) | full page form | `/customers/create`, `/customers/{id}/edit` (L7, answer to question 21) | `customers/create.blade.php`, `edit.blade.php` (shared `_form.blade.php`) |
| Customer details | `#customer-details/{id}` | `customers.js` (`customerDetails`) | page | `/customers/{id}` | `customers/show.blade.php` |
| Low Stock alerts | `#low-stock` | `alerts.js` (`lowStock`) | page | `/alerts/low-stock` (`alerts.low-stock`, every role, L15) | `alerts/low-stock.blade.php` (cards from `alerts/_card.blade.php`) |
| Expiry alerts | `#expiry-alerts` | `alerts.js` (`expiry`) | page | `/alerts/expiry` (`alerts.expiry`, every role, L15) | `alerts/expiry.blade.php` (Batch opens the shared `inventory/stock/_batch-modal`; **deliberate addition:** a Stock button) |
| Reports (7 tabs) | `#reports` | `reports.js` | one page, tab state in JS | **L17A (plan D26):** one route per tab, GET only, `role:ADMIN,PHARMACIST` (the Cashier gets 403): `/reports` (`reports.index`, the Overview since L17B; it redirected to Inventory in L17A), `/reports/inventory` (`reports.inventory`), `/reports/low-stock` (`reports.low-stock`), `/reports/expiry` (`reports.expiry`); **L17B:** `/reports/sales` (`reports.sales`), `/reports/purchases` (`reports.purchases`), `/reports/movements` (`reports.movements`); scope, period, filters and page in the query string | `reports/show.blade.php` (the shell: heading, toolbar, tabs, print header and footer) + `reports/_inventory`, `_low-stock`, `_expiry`; `report-print.js` (Print Report). **Deliberate differences** (D26): the cards ignore the filters (as the L15 alert cards; frozen counted the filtered rows); Days to Expiry uses the alert page's label ("Expired N days ago", "Expires today", "Expires in N days"; frozen "N days"); the Overview, Sales, Purchases and Stock Movement tabs and Export CSV are shown disabled with the shell's "… is not available yet." toast until L17B; Print Report prints the page on screen (the current page of 8 rows, as frozen); a **Search** button (deliberate addition; the frozen search filtered as you typed) with one phone rule in `reports.css` (the four toolbar buttons two by two below 768 px); the Low Stock Report offers only Low Stock and Out of Stock (frozen also offered In Stock, which can never match); with All Branches, View opens Stock Details only on the active branch's rows and the others show "Branch-aware" (frozen showed "Branch-aware" on every All Branches row); the toolbar form sends `scope`, `category` and `status` with the value `all` for "no filter". **L17B adds** `reports/_overview`, `_sales`, `_purchases`, `_movements` (no new script: Custom Range reuses `stock-movement-filters.js`) and these **deliberate differences** (D26): the seven tabs and the Overview's report cards are links (`<a>`) that keep scope and period; the Overview has no Search button (it has no search field) and its lone Reset stays full width on a phone (one `reports.css` rule); the print header shows the period's label ("Last 30 Days", or "From / Up to / a – b" for a custom range); the Purchases Report searches reference, invoice number and supplier (Sales and Stock Movement search as their module pages); the Purchases status badges are the Purchases page's (`PurchaseStatus::badgeClass()`, Draft = info; frozen Draft = warning); Stock Movement shows "In" / "Out" badges and a plain-text reference, and its type filter offers all seven types in `MovementType` order (the Stock Movements page lists only the types present); sale and movement times read `d M Y g:i A` and purchase dates `d M Y`; the cards follow scope and period but never the filters; Export CSV stays the disabled "… is not available yet." button until **L17C**. **L17C adds** `/reports/<tab>/export` (`reports.<tab>.export`) on the six report tabs (not the Overview) and `report-export.js` (the frozen toasts: the warning without a request when the report has no rows, the success toast on the click that downloads); Export CSV is a link with the same classes and icon. **Deliberate differences** (D26 item 13): the file is built on the server (frozen built it in the browser from the page's rows) and holds every row of the report, all pages; the link carries the query string of the page on screen, so it exports the rows on screen, NOT filter values typed but not yet searched; the Branch column is always first, also for Current Branch; dates are `Y-m-d H:i` / `Y-m-d`; the Inventory file has Medicine and Strength as two columns; a dash is an empty cell; the file name is `<report>-<scope>[-<period>]-<Kampala date>.csv`; without JavaScript the link still downloads, with no toast |
| **Administration → Branches** | `#branches` | `branches.js` | page + **modal** forms (view/add/edit), confirm dialog for activate/deactivate | `/branches` (`branches.index`; Administrator only) | `administration/branches/index.blade.php` (+ `_fields.blade.php`; Details, Add and Edit are modals on the same page) |
| Administration → Users & Staff | `#users` | `users.js` | page + **modal** forms (view/add/edit), confirm dialog | `/users` (`users.index`, `users.store`, `users.update`, `users.activate`, `users.deactivate`; Administrator only; the IA's `/users/create` and `/users/{id}` pages were corrected, plan D15) | `administration/users/index.blade.php` (+ `_fields.blade.php`) |
| Profile (also Change Password) | `#profile` | `profile.js` | page, two forms, password section anchor | `/profile` (`profile.edit`), `PUT /profile` (`profile.update`), `PUT /profile/password` (`profile.password.update`); every role, own account only, no id anywhere (L18, plan D27) | `profile/edit.blade.php` with `profile-page.js` (replaces `profile.js`, which worked on the mock users). The frozen markup, labels and messages. **Deliberate differences** (D27): no profile image (deferred to L19; the initials avatar stays); 5 wrong current passwords a minute per user, then "Too many attempts. Please try again in N seconds." (addition); a password change ends the user's other sessions and remember-me cookies, this browser stays signed in; the username follows the L8 rule (ASCII letters, digits, `.`, `-`, `_`; stricter than `profile.js`); no "Profile unavailable" state (an inactive user is signed out by `EnsureUserIsActive` before the page); the password fields' error lines carry `d-block` (the show/hide wrapper sits between the input and the error, so Bootstrap's sibling rule never showed them: a fix); the account menu's My Profile and Change Password are links (`<a>`) instead of buttons, with the same look (app.css: same colours, hover and keyboard focus outline); the Users screen's own-Edit help text "Change your own password from your Profile page." links "Profile page" to `/profile#profileSecurity` (addition). Name, email, phone and username are also on the Users edit: between the two forms the last save wins for those four columns; only role, branch, status, password and remember token are protected (concurrency round AQ; an L21 note) |
| System Settings | `#settings` | `settings.js` | page, four separate forms | `/settings` (`settings.edit`), `PUT /settings/profile` (`settings.profile.update`), `PUT /settings/receipt` (`settings.receipt.update`), `PUT /settings/inventory` (`settings.inventory.update`), `POST /settings/logo` (`settings.logo.update`), `DELETE /settings/logo` (`settings.logo.destroy`); the Administrator only, own organization, no id anywhere (L19, plan D28) | `administration/settings/edit.blade.php` with `settings-page.js` (replaces `settings.js`, which saved mock settings in the browser). The frozen markup, labels, help texts, messages and toasts; each form posts only its own fields, with its own error bag. **Deliberate differences** (D28): the address has a 500-character limit (the frozen form had none) and the name, phone, email and address fields carry `maxlength` (180, 30, 150, 500, the server's limits); an invalid-feedback element under address, receipt header and footer; the logo is at most 2000 × 2000 pixels, with its own message "Use an image of at most 2000 × 2000 pixels."; the preview's two capitals are taken from the name before escaping (the frozen code sliced the already-escaped text); the logo is a file served by the application's own route (`/branding/logo/<name>`), not a data URL; the server checks the file's content and extension, not the browser-reported type (the browser's frozen check still runs first); Remove Logo submits a separate DELETE form; a missing settings row shows an empty state instead of the forms; a request over PHP's `post_max_size` returns to the page with the frozen logo message |

**CSV import controls.** The index pages of Categories, Medicines, Suppliers and Customers (and only those four) show "Import CSV" and "Download Template" buttons beside the Add button, inside a `.csv-header-actions` wrapper. Visibility follows each module's Add permission in the prototype: Categories and Suppliers, `ADMIN`; Medicines, `ADMIN` and `PHARMACIST`; Customers, all three roles. The import opens the shared `#appModal` as `modal-lg` (see Section 2). `csv-import.js` is loaded by `index.html`. **In Laravel (L4)** the import is the `<x-csv-import-modal>` component with the server routes `imports.template|upload|confirm` (`/imports/{module}`), and the browser no longer parses the file.

### 1.3 Administration → Branches (`branches.js`)

Administrator-only. Everything below is what exists in the prototype.

- **View list:** table with columns Branch (name, plus a "Main Branch" badge on the main one), Code, Contact (phone, email), Address, Type ("Main Branch" or "Branch"), Status, Actions. Sorted main branch first, then by name. Page size 5, Previous/Next plus numbered pagination, footer text "Showing a–b of N branches".
- **Search and filter:** a text search over name, code, address and phone; a status select (All, Active, Inactive); a Reset Filters button. Empty states: "No branches have been added yet." (with an Add Branch button) and "No branches match the selected filters."
- **View:** a Branch Details **modal**: branch, code, type, status, phone, email, address, assigned users count (counts all assigned users, not only active), created and last-updated dates, with an Edit Branch button.
- **Add / Edit:** a large **modal** (`modal-lg`) form. Fields: Name, Code, Phone, Email, Address, Status (a disabled select, with the text "Use the Activate/Deactivate action to change operational status safely."), and a "Designate as Main Branch" checkbox (disabled and checked when the branch is already main). Saved on the client. Validation is in Section 10.
- **Activate / Deactivate:** a row button opens the shared confirm modal. Deactivation is blocked with a warning toast when the branch is the main branch or has active assigned staff. If the deactivated branch is the Administrator's active branch, the active branch falls back to the active main branch.
- **Main-branch transfer:** ticking "Designate as Main Branch" on another branch transfers the designation; there is always exactly one main branch.
- **After save or toggle:** the topbar is re-rendered so the branch switcher reflects the change.

### 1.4 Navigation (sidebar) as built in `app.js`

Sidebar entries are defined once in a `navigation` array with `roles` per item. Groups: Dashboard; Operations → Inventory (Medicines, Categories, Current Stock, Stock Movements); Procurement (Suppliers, Purchases); Sales (Point of Sale, Sales History, Receipts); Pharmacy (Prescriptions); Customers; Alerts (Low Stock, Expiry Alerts); Management → Reports; Administration (Branches, Users); Account → Profile; System Settings. Section labels "Operations", "Management" and "Account" are rendered between groups. Active state is computed by `isActive()`, which keeps a parent entry active on nested hash routes (for example `medicine-*` keeps Medicines active; `sale-details` keeps Sales History active; `sale-receipt` keeps Receipts active).

---

## 2. Shared pieces

| Piece | Where it is defined | Notes |
|---|---|---|
| App shell skeleton | `index.html` (`#appShell`, `#appSidebar`, `#sidebarOverlay`, `.app-main`, `#appTopbar`, `#pageContent`, `#appFooter`) | The shell wrapper is static HTML. Sidebar and topbar interiors are **empty in the HTML and built by JS**. |
| Sidebar | `app.js` `renderSidebar()` and `renderNavigationItems()` | Brand block uses `mockSettings.pharmacyName` and `logoPath` (a data URL when set). Collapsible groups with `aria-expanded`. Desktop collapse toggle and mobile off-canvas with overlay. Scroll position is remembered. Expanded groups are tracked in a JS `Set`. |
| Topbar | `app.js` `renderTopbar()` | Context title (set by `renderPage`), branch context, account dropdown (My Profile, Change Password, System Settings for Administrators only, Logout). |
| Branch switcher | `app.js` `renderTopbar()` and `bindTopbarEvents()` | Administrator: a `<select id="activeBranch">` listing active branches. Pharmacist and Cashier: read-only label. On change the POS draft is cleared, a few detail routes fall back to their list, then the page re-renders. |
| Footer | `index.html` lines 44–49, and the `.auth-footer` markup in the two auth HTML files | Text is split into three spans around a `heart` Lucide icon. In `index.html` the app footer has an **inline `style` attribute** forcing static positioning (`position: static !important; …`). Auth pages use the text "Developed with love … by BaCorn Tech" in the same three-span pattern. |
| Toasts | Container `#toastStack` in all three HTML files; behaviour in `components.js` `showToast()`; styles `components.css` lines 72–76 | Fixed top-right. Types `success`, `error`, `warning`, `info` with default titles. Message set with `textContent`. Auto-dismiss at 4500 ms. Close button. |
| Informational modal | `index.html` `#appModal` (title `#appModalTitle`, body `#appModalBody`, footer `#appModalFooter`) | **Reused by every module** for add/edit/view forms and details. Content is injected as HTML strings. `modal-lg` is toggled on the dialog per module. |
| Confirm dialog | `index.html` `#confirmModal`, `components.js` `confirmAction()` | Shared. Button listener is replaced on each call. |
| `showModal()` helper | `components.js` | Defined and exported. No caller found in the other JS files (grep shows one occurrence, the definition). |
| Tables | CSS classes `.app-card`, `.table-card`, `.app-table`, `.table-responsive`, `.table-footer`, `.numeric`, `.table-actions` (`components.css`, `app.css`) | Each module builds its own table HTML string. |
| Status badges | `.badge-status` with `success`, `warning`, `danger`, `info`, `neutral` (`app.css` lines 32–37) | A `badge()` function is re-implemented in most modules. |
| Pagination | Bootstrap `.pagination.pagination-sm.app-pagination` inside `.table-footer` | Hand-built in each module (`categories`, `suppliers`, `branches`, `customers`, `users`, `alerts`, `prescriptions`, `sales`, `reports`, `medicines`). Variants: `stock`, `purchases` and `stock-movements` use Previous/Next buttons (movements also numbered). Page sizes: see Section 2.1. |
| Filter bar | `.filter-bar`, `.filter-control`, `.search-control`, `.input-icon` | Re-implemented per module with module-prefixed ids. |
| Forms | Bootstrap `.form-control`, `.form-select`, `.is-invalid`, `.invalid-feedback`; per-field error slot is either `data-error-for="…"`, `data-medicine-error="…"`, `data-prescription-error="…"`, `data-item-error="…"` or `#<id>Error` | Error slot attribute name differs by module. |
| Empty states | `.empty-state`, `.empty-state-icon` | Built per module. |
| Stat cards | `.stat-card`, `.stat-card-icon`, `.stat-label`, `.stat-value`, `.stat-note` | Used by categories, suppliers, medicines, stock, movements, alerts, reports and dashboard. |
| Breadcrumbs | `.breadcrumbs` and `.medicine-breadcrumbs` (two class names for the same idea) | Built per module; `profile.js` and `dashboard.js` use Bootstrap `.breadcrumb`. |
| Icons | Lucide, `data-lucide="…"` attributes; `components.js` `refreshIcons()` calls `lucide.createIcons()` | Must be re-run after every dynamic render. |
| HTML escaping | `esc` / `escapeHtml` re-declared in almost every module | Same function body repeated. |
| Date formatting | `Intl.DateTimeFormat('en-UG', …)` in most modules; `dashboard.js` uses `en-GB` and `en-US`; money uses `toLocaleString('en-US')` with a literal "UGX " prefix, and `reports.js` uses `Intl.NumberFormat('en-UG', {style:'currency', currency:'UGX'})` | Money formatting is not uniform across modules. |
| CSV import | `csv-import.js` → `window.PharmaCareCsvImport` (`download()`, `open()`); styles `.csv-header-actions` and `.csv-import-preview` in `components.css` | Shared by categories, medicines, suppliers and customers. Each module passes a config (columns, preview columns, help text, `allowed()`, `validate()`, `save()`, `afterImport()`). Parsing, validation and preview run in the browser; nothing is uploaded. The template is a headers-only CSV built as a Blob. |
| Global state | `mock-data.js` → `window.PharmaCareState` | Holds every collection and every derived-value helper. |
| Module globals | `window.PharmaCare{Alerts,App,BatchDetails,Branches,Categories,Components,CsvImport,Customers,Dashboard,Medicines,Prescriptions,Profile,Purchases,Reports,Sales,Settings,StockMovements,Stock,Suppliers,Users}` | 20 module/component globals (now including `PharmaCareCsvImport`) plus `PharmaCareState` (21 in total). `auth.js` defines no global. |
| Branch-scope helper | `PharmaCareState.inBranch()`, `isRecordInActiveBranch()`, `isActiveBranchAuthorized()` | Used across modules for branch filtering. |

### 2.1 Page sizes

Categories 5, Medicines 5, Branches 5, Customers 5, Prescriptions 5, Stock 5, Users 6, Purchases 8, Reports 8, Suppliers 10, Stock Movements 10, Sales History 10, Receipts 10, Alerts 4. Stock Details batches: all in the prototype; 10 per page with the numbered pager in Laravel (L11A, plan D18; the Stock Summary still covers every batch).

### 2.2 Authentication pages

`login.html` and `forgot-password.html` use `auth.css`, `app.css`, `components.css`, Bootstrap CSS and a two-column layout (a visual panel with a background image, and a form panel). Both load `lucide.min.js`, `mock-data.js`, `components.js` and `auth.js`. `login.html` includes a collapsible "Development demo accounts" block that lists three demo accounts and a shared demo password in clear text.

### 2.3 Page titles

`index.html` sets the initial `<title>` to "Dashboard | JOCINA Pharmacy". `app.js` `syncBrowserTitle()` rewrites `document.title` to `<Page> | JOCINA Pharmacy` on each render (with custom labels "Low Stock Alerts", "My Profile", "Users & Staff"). `login.html` is "Login | JOCINA Pharmacy". `forgot-password.html` is **"Forgot Password | Pharmacy Management System"** (different pattern from the others).

---

## 3. Mock data

Source: `public/assets/js/mock-data.js`. Counts are the number of literal records in the file at load, plus records appended by the file's own start-up code. Where a collection is derived at start-up, that is stated. Field types are the JavaScript types of the values as written.

Dates in mock records are **JavaScript ISO date-time strings** computed relative to "now" at page load (a `demoNow` helper), except prescription dates, which are `YYYY-MM-DD` strings.

None of these collections has an `organization_id`, and there is no organizations collection.

"DB table" columns refer to `DATABASE_DESIGN.md` names. "No DB match" is a flag.

### 3.1 Collection inventory

| JS collection | Records | Fields (JS type) | DB table | Field → column mapping and flags |
|---|---|---|---|---|
| `mockRoles` | 3 | `id` (number), `name` (string), `code` (string), `description` (string), `isActive` (boolean) | `roles` | `isActive` → `is_active`. Direct match. |
| `mockUsers` | 3 | `id`, `roleId` (number), `name`, `initials`, `email`, `phone`, `username`, `password`, `profileImage` (null), `status` (string), `branchId` (number or null), `lastLoginAt` (null or ISO string), `createdAt`, `updatedAt`. Added at runtime by `normalizeMockUsers()`: `role` (string), `roleCode` (string) | `users` | `roleId` → `role_id`, `branchId` → `branch_id`, `profileImage` → `profile_image`, `lastLoginAt` → `last_login_at`. **No DB match:** `initials`, `role`, `roleCode` (derived), `password` (held as **plain text** in the prototype and compared client-side; DB stores a hash). No `organization_id` or `remember_token`. |
| `mockBranches` | 2 | `id`, `name`, `code`, `phone`, `email`, `address`, `status`, `isMain` (boolean), `createdAt`, `updatedAt` | `branches` | `isMain` → `is_main`. No `organization_id`. The prototype enforces exactly one main branch in `ensureSingleMainBranch()`; the DB design does not state this. |
| `mockCategories` | 12 | `id`, `name`, `description`, `status`, `createdAt`, `updatedAt` | `medicine_categories` | Direct. No `organization_id`. |
| `mockMedicines` | 10 | `id` (starts at 101), `categoryId`, `name`, `genericName`, `dosageForm`, `strength`, `unit`, `sellingPrice` (number), `reorderLevel` (number), `description`, `status`, `createdAt`, `updatedAt` | `medicines` | `categoryId` → `medicine_category_id`, `genericName` → `generic_name`, `dosageForm` → `dosage_form`, `sellingPrice` → `selling_price` (DECIMAL(15,2); JS values are whole numbers), `reorderLevel` → `reorder_level`. No `organization_id`. |
| `mockSuppliers` | 12 | `id` (starts at 301), `name`, `contactPerson`, `phone`, `email`, `address`, `notes`, `status`, `createdAt`, `updatedAt` | `suppliers` | `contactPerson` → `contact_person`. No `organization_id`. |
| `mockCustomers` | 9 | `id` (starts at 401), `name`, `phone`, `email`, `address`, `notes`, `status`, `createdAt`, `updatedAt` | `customers` | Direct. No `organization_id`. |
| `mockPurchases` | 6 literal + 1 appended by start-up code for a second branch = 7 | `id`, `supplierId`, `createdBy`, `receivedBy` (number or null), `purchaseReference`, `supplierInvoiceNumber`, `purchaseDate` (ISO string), `status`, `subtotal`, `totalAmount`, `notes`, `receivedAt` (ISO or null), `createdAt`, `updatedAt`, `branchId` (added by `normalizeBranchHistory`), `items` (array) | `purchases` | `supplierId` → `supplier_id`, `createdBy` → `created_by`, `receivedBy` → `received_by`, `purchaseReference` → `purchase_reference`, `supplierInvoiceNumber` → `supplier_invoice_number`, `purchaseDate` → `purchase_date` (DB is DATE; JS holds a timestamp string), `totalAmount` → `total_amount`, `receivedAt` → `received_at`, `branchId` → `branch_id`. **No DB match:** `items` (an embedded convenience array, rebuilt from `mockPurchaseItems`). |
| `mockPurchaseItems` | 14 after normalisation + 1 appended = 15. (The array is first built from batches, then replaced by a normalised list.) | `id`, `purchaseId`, `medicineId`, `quantityOrdered`, `quantityReceived`, `unitCost`, `lineTotal`, `manufactureDate` (null), `notes`, `createdAt`, `updatedAt` | `purchase_items` | `quantityOrdered` → `quantity_ordered`, `quantityReceived` → `quantity_received`, `unitCost` → `unit_cost`, `lineTotal` → `line_total`, `manufactureDate` → `manufacture_date`. **DB columns with no JS field after normalisation:** `batch_number`, `expiry_date` (the first, replaced definition carried `batchNumber` and `expiryDate`; the normalised list does not). |
| `mockBatches` | 12 literal + 1 appended for the second branch = 13 | `id` (starts at 201), `medicineId`, `supplierId`, `purchaseId`, `batchNumber`, `quantityReceived`, `quantityRemaining`, `receivedDate` (ISO), `expiryDate` (ISO), `purchaseCost`; added: `purchaseItemId`, `manufactureDate`, `branchId` | `medicine_batches` | `medicineId` → `medicine_id`, `supplierId` → `supplier_id`, `batchNumber` → `batch_number`, `quantityReceived` → `quantity_received`, `quantityRemaining` → `quantity_remaining`, `receivedDate` → `received_date` (DB DATE; JS timestamp), `expiryDate` → `expiry_date` (DB DATE; JS timestamp, with the time defaulting to midday on receiving), `purchaseCost` → `purchase_cost`, `purchaseItemId` → `purchase_item_id`, `manufactureDate` → `manufacture_date`, `branchId` → `branch_id`. **No DB match:** `purchaseId` (the DB reaches the purchase through `purchase_item_id`). No `organization_id`. No `status` field (state is derived, which matches the DB design). |
| `mockSales` | 12 (11 `Completed`, 1 `Cancelled`) | Seed fields: `id`, `reference`, `userId`, `customerId` (number or null), `prescriptionId` (number or null), `paymentMethod`, `soldAt` (ISO), `status`, `items` (array), `totalAmount`. Added by `normalizeBranchHistory` and checkout: `branchId`. Added by POS checkout only: `saleReference`, `saleDate`, `subtotal`, `amountPaid`, `changeAmount`. | `sales` | `reference`/`saleReference` → `sale_reference`, `soldAt`/`saleDate` → `sale_date`, `userId` → `user_id`, `customerId` → `customer_id`, `prescriptionId` → `prescription_id`, `paymentMethod` → `payment_method`, `totalAmount` → `total_amount`, `amountPaid` → `amount_paid`, `changeAmount` → `change_amount`, `branchId` → `branch_id`. **Observation:** seed sales lack `subtotal`, `amountPaid`, `changeAmount`; the UI falls back to `totalAmount`. **No DB match:** `items` (embedded array), and the dual spelling `reference`/`saleReference` and `soldAt`/`saleDate`. DB `notes` has no JS field. |
| `mockSaleItems` | 12 (derived from `mockSales[].items` at load) | `id`, `saleId`, `medicineId`, `quantity`, `unitPrice`, `lineTotal` | `sale_items` | Direct (`saleId` → `sale_id`, `unitPrice` → `unit_price`, `lineTotal` → `line_total`). |
| `mockSaleItemBatches` | 0 literal; **populated at load by `reconcileHistoricalSaleAllocations()`**, which infers allocations from the stock-movement list | `id`, `saleItemId`, `medicineBatchId`, `quantity` | `sale_item_batches` | Direct. The prototype creates these links by inference from movements; the DB design requires them to be written during checkout. |
| `mockReceipts` | 11 (derived: one per completed seed sale) | Seed: `id`, `reference`, `saleId`, `issuedAt`, `totalAmount`. Added by checkout: `branchId`, `receiptNumber`, `issuedBy`. | `receipts` | `reference`/`receiptNumber` → `receipt_number`, `saleId` → `sale_id`, `issuedAt` → `issued_at`, `issuedBy` → `issued_by`, `branchId` → `branch_id`. **No DB match:** `totalAmount` (the DB design says receipt content is derived from the sale). Seed receipts have no `issuedBy`. |
| `mockPrescriptions` | 7 | `id` (starts at 601), `customerId` (number or null), `createdBy`, `prescriptionReference`, `prescriberName`, `prescriptionDate` (`YYYY-MM-DD` string), `status`, `notes`, `createdAt`, `updatedAt`; `branchId` added | `prescriptions` | `customerId` → `customer_id`, `createdBy` → `created_by`, `prescriptionReference` → `prescription_reference`, `prescriberName` → `prescriber_name`, `prescriptionDate` → `prescription_date`, `branchId` → `branch_id`. Direct otherwise. |
| `mockPrescriptionItems` | 7 | `id` (starts at 801), `prescriptionId`, `medicineId`, `quantity`, `dosageInstructions`, `duration`, `notes`, `createdAt`, `updatedAt` | `prescription_items` | `dosageInstructions` → `dosage_instructions`. Direct otherwise. |
| `mockStockMovements` | 27 literal + 1 appended = 28 | `id` (starts at 701), `medicineId`, `medicineBatchId`, `userId`, `movementType`, `direction`, `quantity`, `referenceType`, `referenceId`, `referenceNumber`, `notes`, `occurredAt` (ISO); `branchId` added | `stock_movements` | All map by snake_case. Movement types used in seed: `PURCHASE_RECEIPT`, `SALE`, `ADJUSTMENT_IN`, `ADJUSTMENT_OUT`. `stock-movements.js` `typeLabel` also names `EXPIRED`, `DAMAGED`, `RETURN_IN`, `RETURN_OUT`. **Flag:** `RETURN_IN`/`RETURN_OUT` are labelled in the UI but the DB design defers them. No `organization_id`. |
| `mockSettings` | 1 object | `id`, `pharmacyName`, `logoPath` (null or a **data URL** after upload), `phone`, `email`, `address`, `currencyCode`, `receiptHeader`, `receiptFooter`, `defaultLowStockThreshold` (null), `expiryWarningDays` (number) | `system_settings` | Maps by snake_case. **Flag:** `logoPath` holds a base64 data URL in the prototype; the DB column is a 255-character path. `defaultLowStockThreshold` is carried but has no input anywhere in the UI. No `organization_id`. |

### 3.2 Derived values computed in `mock-data.js` (not stored in any collection)

| Helper | What it returns |
|---|---|
| `getBatchExpiryStatus(batch)` | `'Expired'`, `'Expiring Soon'` or `'Safe'`, using the browser's local date and `mockSettings.expiryWarningDays` |
| `getDaysToExpiry(batch)` | whole days from today to the batch expiry date |
| `getMedicineSaleableStock(id, branch)` | sum of `quantityRemaining` over branch batches that are not `'Expired'` |
| `getMedicinePhysicalStock(id, branch)` | sum of `quantityRemaining` over branch batches |
| `getMedicineStockStatus(medicine, branch)` | `'Out of Stock'`, `'Low Stock'` or `'In Stock'`, comparing saleable stock with `reorderLevel` |
| `getMedicineNearestExpiry(id, branch)` | batch with the earliest expiry among non-expired batches with stock |
| `getLowStockAlerts(branch)`, `getExpiryAlertBatches(branch)` | lists built from the above |

The expiry and stock values here are derived, not stored. They use the browser's clock. **No reference to the `Africa/Kampala` timezone appears in the JS** (grep found none).

### 3.3 Data the prototype generates that the DB design does not

- Reference-number formats: `mock-data.js` builds `PUR-<year>-<6 digits>`, `SAL-<year>-<6 digits>`, `RCP-<year>-<6 digits>` and `PRE-<year>-<6 digits>`-style references for seed records, but `sales.js` checkout writes **`SAL-<5 digits>` and `RCP-<5 digits>` with no year**. `purchases.js` and `prescriptions.js` write `PUR-<year>-<6 digits>` and `PRE-<year>-<6 digits>`. No `ADJ-` generator exists in the UI; adjustment references appear only in seed movements.
- Identifier generation is `Math.max(existing ids) + 1` on the client.
- Seed records include one cancelled sale and one cancelled purchase, though **the UI has no action that cancels a sale or a purchase** (see Section 4.3).
- The start-up code that appends the second-branch purchase gives its purchase item an id that equals the id of an existing item in the normalised list (a mock-data id collision). Stock-movement ids get a collision guard (line near the end of `mock-data.js`); purchase item ids do not.

---

## 4. Role gating in JavaScript

### 4.1 Where roles are checked

Role code comes from `state.currentRole` (set in `mock-data.js` from `sessionStorage`) and is one of `ADMIN`, `PHARMACIST`, `CASHIER`.

| Location | Check |
|---|---|
| `app.js` `navigation` array | `roles` per sidebar item (the table in 4.2) |
| `app.js` `restoreRouteFromHash()`, `navigateMedicine/Purchase/Customer/Prescription()`, `activatePage()` | Hash and navigation guards. Cashier blocked from medicine create/edit; purchase routes require Admin or Pharmacist; purchase create/edit require Admin; prescription routes require Admin or Pharmacist. A blocked `activatePage` shows the warning toast "You do not have access to that workspace." |
| `app.js` `renderTopbar()` | Branch switcher only when `ADMIN`; System Settings item in the account menu only when `ADMIN` |
| `branches.js`, `users.js`, `settings.js` | Whole module `ADMIN` only; non-admins get an "Access Denied" empty state |
| `categories.js` | Page for `ADMIN` and `PHARMACIST`; Add, Edit and Activate/Deactivate for `ADMIN` only |
| `suppliers.js` | Page for `ADMIN` and `PHARMACIST`; Add, Edit and toggle for `ADMIN` only |
| `medicines.js` | `manager` (ADMIN, PHARMACIST) can add and edit; `ADMIN` only can toggle status; the status field in the form is read-only for non-admins |
| `categories.js`, `suppliers.js`, `medicines.js`, `customers.js` (CSV import) | The Import CSV and Download Template buttons use the same check as Add: categories and suppliers `ADMIN`; medicines `manager` (`ADMIN`, `PHARMACIST`); customers `canManage` (all three roles). `medicines.js` sets imported status only for `ADMIN`; `PHARMACIST` imports are always Active. `customers.js` drops imported notes for `CASHIER`. |
| `customers.js` | `canManage` is true for all three roles (add and edit); `canLifecycle` (toggle status) is `ADMIN` only; Cashier does not see the Notes field and cannot see prescription history; sale visibility is restricted for Cashier (own sales only) |
| `stock.js`, `batch-details.js` | Cashier does not see Quantity Received, Received Date or Purchase Cost; batch modal also hides Manufacture Date, Supplier and Purchase Reference for Cashier |
| `stock-movements.js` | Page itself is guarded only by the sidebar and `activatePage`; the detail modal shows "Reference Type" to `ADMIN` only |
| `alerts.js` | `isOperational` (ADMIN, PHARMACIST) gets action buttons; Cashier sees the text "Awareness only"; the "Go to Purchases" button on Low Stock is `ADMIN` only. **Built in L15 (plan D24)** as `alerts.low-stock` / `alerts.expiry` with the same split (`$showActions` decides the row buttons and the Batch modals only). Deliberate differences: a Stock button on Expiry rows (next to Batch and Medicine); search runs on Enter or the Search button (GET form, as every list), the selects submit on change; Reset Filters shows only while a filter is set; the Expiry days label stays shown twice, as frozen; titles "Low Stock Alerts" and "Expiry Alerts" |
| `purchases.js` | `operational` (ADMIN, PHARMACIST) can view and receive; `admin` only can create and edit a Draft; non-operational users get a "Purchases unavailable." empty state |
| `prescriptions.js` | `canManage` (ADMIN, PHARMACIST) for every action; others get "Prescriptions unavailable." |
| `sales.js` | `canViewSale()`: ADMIN and PHARMACIST see all sales in the active branch; CASHIER sees only sales whose `userId` is their own. `preparePrescriptionDispensing()` requires ADMIN or PHARMACIST. |
| `reports.js` | `reportIdsForRole()`: CASHIER gets `overview` and `sales`; others get all seven. Report scope selector is disabled for non-admins; only `ADMIN` can pick "All Branches". CASHIER sales rows are limited to their own sales. |
| `dashboard.js` | Three separate renderers by role |
| `profile.js` | Operates on the current user only |

### 4.2 Sidebar visibility in the prototype

| Item | ADMIN | PHARMACIST | CASHIER |
|---|---|---|---|
| Dashboard | yes | yes | yes |
| Inventory → Medicines | yes | yes | yes |
| Inventory → Categories | yes | yes | no |
| Inventory → Current Stock | yes | yes | yes |
| Inventory → Stock Movements | yes | yes | no |
| Procurement → Suppliers | yes | yes | no |
| Procurement → Purchases | yes | yes | no |
| Sales → Point of Sale | yes | yes | yes |
| Sales → Sales History | yes | yes | yes |
| Sales → Receipts | yes | yes | yes |
| Pharmacy → Prescriptions | yes | yes | no |
| Customers | yes | yes | yes |
| Alerts → Low Stock | yes | yes | yes |
| Alerts → Expiry Alerts | yes | yes | yes |
| Reports | yes | yes | **yes** |
| Administration → Branches | yes | no | no |
| Administration → Users | yes | no | no |
| Profile | yes | yes | yes |
| System Settings | yes | no | no |

### 4.3 Mismatches against `ROLE_PERMISSION_MATRIX.md`

These are observations only. I have not decided which side is correct.

1. **Cashier and Reports.** The prototype shows Reports in the Cashier sidebar and `reports.js` gives Cashier an Overview and a Sales tab (own sales). The matrix §5 ("No standalone Reports workspace"), §25 and §29 (Cashier sidebar has no Reports) say Cashier has no Reports page. CLAUDE.md says the same. **Resolved in L17A (plan D26):** the matrix wins; the Cashier has no Reports item and gets 403 on every `/reports/*` route.
2. **Cashier and Prescriptions.** The prototype hides Prescriptions completely from Cashier (sidebar, routes, and the customer detail page's prescription section). Matrix §5 and §17 say Cashier has "Limited View / Link to Sale" and can "View approved medicine items required for billing" and "Link an existing prescription to a sale". No Cashier prescription view or link exists in the prototype. **Resolved in L14 (plan D23):** the prototype wins. The Cashier has no prescription access at all: no sidebar item, 403 on every prescription route before any lookup, no Prescription History on customer pages, no prescription picker on the POS, and on Sale Details only the PRE- number as plain text; matrix §5 and §17 were corrected.
3. **Pharmacist and Reports.** The prototype gives Pharmacist all seven report tabs, including the Purchases Report. Matrix §25 lists Stock, Low Stock, Expiry, Sales "where required" and Stock Movement "where required", and states the default excluded report is "sensitive procurement financial analysis beyond operational need". The Purchases Report is not named in either list. **Resolved by plan D26:** the prototype wins; the Pharmacist sees all seven tabs, the Purchases Report included, for its branch only (matrix §25 and §35 updated).
4. **Branches in the sidebar documents.** `ROLE_PERMISSION_MATRIX.md` §29 (Administrator sidebar) and `INFORMATION_ARCHITECTURE.md` §3 (navigation) list Administration → Users only. Matrix §1 and IA §1 (Branch Context) approve branch management, but neither defines a Branches route or sidebar entry.
5. **Stock adjustments.** Matrix §12 lets Administrator record approved, damaged and expired-stock adjustments. The prototype has **no UI to record an adjustment or write-off**. Adjustment and write-off movements exist only as seed records. **Resolved by plan D18:** two Administrator buttons on Stock Details (Record Opening Stock, Adjust / Write Off), each a modal, built in L11B (a deliberate addition to the frozen UI). **Built in L11B (plan D19):** the buttons sit in the page header after "Back to Current Stock"; both modals use the shared modal form components and look like the other app modals; the confirm step uses the shared confirm dialog (the form modal is hidden while it shows); an Inactive medicine shows a warning above the batch table and disables Record Opening Stock. Labels and badges of the new ledger rows are the frozen `typeLabel()` / `typeBadge()` ones.
6. **Sale cancellation.** Matrix §21 allows Administrator to cancel under controlled rules. The prototype has **no cancel-sale action**, though a cancelled-status filter and badge exist. **Decided in plan D20:** not in L12; the separate phase L12B (Administrator only, stock back to the exact batches, receipt void). The Cancelled badge and Status filter are built and match nothing until then. **Built in L12B (plan D21):** a Cancel Sale button on Sale Details with a confirmation modal (reason from a fixed list, note), Administrator only, Completed sales of the active branch made the same Kampala day; a deliberate addition. The Cancelled badge, the Status filter and the customer pages' "—" receipt for a cancelled sale are the frozen ones.
7. **Purchase cancellation.** Matrix §14 lets Administrator "Cancel draft purchase". The prototype has no cancel action, though the `Cancelled` status renders and filters. **Resolved in L9 (plan D16):** the Administrator can cancel a Draft (a confirmation button on the details page, one-way, never a delete).
8. **Profile image.** Matrix §27 allows every role to update a profile image. The prototype's profile page has no image control, though `profileImage` exists on the user records. **Resolved in L18 (plan D27 decision 2):** deferred to L19, after the logo upload sets the `Storage` pattern and is proven on Laravel Cloud; My Profile keeps the initials avatar and `profile_image` stays NULL (matrix §27 notes it). **Moved again in L19 (plan D28 decision 4):** to L21, after the logo pattern is proven on Laravel Cloud.
9. **Settings fields.** Matrix §28 mentions configuring currency presentation and low-stock defaults. The prototype's currency field is read-only and `defaultLowStockThreshold` has no input. **Answered as built in L19 (plan D28 decision 1):** the frozen fields only. The currency is shown read-only as UGX and never read from a request (plan §65); there is no low-stock default input (stock status uses each medicine's reorder level); slogan, timezone and `organizations.name` are not editable. The organization's phone, email and address are shown only on this page (receipts print the branch's contact, D22).
10. **Delete.** Matrix grants "Delete where safe" to Administrator in several modules. The prototype has no delete action anywhere; it uses status toggles only.
11. **Administrator sales visibility.** Matrix §20 says Administrator can "View all sales". The prototype scopes Administrator sales lists to the active branch (it also offers an "All Branches" scope in Reports only). **Decided in plan D20 (decision 7), built in L12:** Sales History and Sale Details are scoped to the ACTIVE branch for every role, as the prototype does; the Administrator and the Pharmacist see every sale of that branch, the Cashier only their own (`SalePolicy`, the one place). The Administrator reaches another branch's sales by switching branch; only the Administrator's customer page looks across the organization (ROADMAP.md L7), and `All Branches` stays a reporting scope (L17).
12. **Cashier and Stock Movements.** Matrix §12 says Cashier may see "sale-related stock effects ... contextually within transaction views". The prototype has no contextual movement view for Cashier; the batch allocation modal on sale details is the closest thing. **Resolved by plan D18:** the Cashier has no ledger page (403, no sidebar entry); any contextual view is decided with the sale screens (L12). **Decided in plan D20, built in L12:** the Sale Details Batch Allocation modal IS the Cashier's contextual view of a sale's stock effect (which batches, how many, their expiry; View Batch opens Batch Details without receiving or cost data). There is still no ledger page for the Cashier.
13. **Pharmacist and categories/suppliers.** Matches the matrix (view only). Listed to show it was checked.
14. **Cashier and customers.** Matches the matrix (add/edit basic contact data, no lifecycle).

---

## 5. Browser storage

All storage is `sessionStorage`. `localStorage` is not used anywhere (grep found no `localStorage` calls).

| Key | Set in | Read / removed in | Purpose |
|---|---|---|---|
| `pharmacare-demo-user-id` | `auth.js` on successful login | `mock-data.js` start-up; removed by `app.js` on logout or when the user is not active | Which mock user is "logged in" |
| `pharmacare-demo-role` | `auth.js` on login | `mock-data.js` (fallback lookup by role code); removed by `app.js` on logout | Legacy role fallback |
| `pharmacare-auth-notice` | `auth.js` on login (a welcome message) | `app.js` `initialize()` shows it as a success toast, then removes it | One-time login toast, the nearest equivalent to a Laravel flash message |
| `pharmacare-active-branch-id` | `mock-data.js` `setActiveBranch()` | `mock-data.js` start-up | The Administrator's selected operational branch |
| `pharmacare-demo-state-v11` | `mock-data.js` `persistDemoState()` (called from `state.persist()` in modules and on `beforeunload`) | `mock-data.js` `restoreDemoState()` at start-up; removed if its JSON is invalid | A JSON snapshot of every mock collection so refresh keeps changes. This includes user passwords in clear text and the logo data URL. |

Other client-held state that is **not** persisted: filter, page and search variables in each module's closure; the POS cart, customer, payment method, amount and prescription id (lost on reload); the report tab and scope in `reports.js`; the sidebar expanded groups and scroll position; the current hash route (kept in the URL).

---

## 6. Print and receipt layouts

### 6.1 Print triggers

- Receipt page: a "Print Receipt" button (`data-print`) calls `window.print()`.
- Receipts list and sale details: a "Print Receipt" button navigates to the receipt route and then calls `window.print()` inside `requestAnimationFrame`.
- Reports: a "Print Report" button (non-overview tabs) calls `window.print()`.
- No `window.open`, and no separate print page or print-only HTML file exists. **Receipts print from the same page inside the app shell, with the shell hidden by CSS.**
- **Laravel (L13, plan D22):** Print Receipt (receipt page, Receipts list, Sale Details) is a link that opens `/receipts/{id}/print` in a new tab: its own layout without the shell, the same receipt card plus a "Printed …" line, and `receipt-print.js` calls `window.print()` once on load. The frozen `@media print` rule in `sales.css` is kept, so Ctrl+P on the receipt page still prints only the card. `receipt-print.css` adds the only `@page` rule (a 12 mm margin, no size: the printer's paper setting applies) and a white page background.

### 6.2 Print CSS (the only `@media print` blocks in the CSS folder)

| File | Hides | Adjusts |
|---|---|---|
| `sales.css` (last rule) | `.app-sidebar`, `.app-topbar`, `.app-footer`, `.receipt-actions` | `.app-main` margin 0, `.page-content` padding 0, `.receipt` border and shadow removed |
| `settings.css` | none | `.receipt-logo` max size 85×75 px for print |
| `reports.css` | `.app-sidebar`, `.app-topbar`, `.app-footer`, `.reports-heading`, `.report-toolbar`, `.report-tabs`, `.report-row-action`, `.table-footer` | page and card spacing, 4-column summary, smaller table type, and shows `.report-print-footer` |

Grep found no `@page` rule. No print rule exists in `app.css` or `components.css`. The toast stack, sidebar overlay and modals have no print rule (not verified by running).

### 6.3 Receipt content (`sales.js` `receipt()`)

Optional logo (from settings), pharmacy name, optional receipt header, branch name and address and phone (read from the sale's `branchId`), receipt reference, date-time and sale reference, customer name (or "Walk-in Customer"), processed-by name, line items (`name × quantity` and line total), total, payment method, amount paid, change, optional receipt footer. Layout CSS is in `sales.css` (`.receipt`, `.receipt-line`, `.receipt-meta`, `.receipt-actions`) and `settings.css` (`.receipt-logo`).

The receipt reads the pharmacy name, logo, header and footer from the **current** `mockSettings`, and the item names from the **current** medicine list, not from values frozen at sale time. Line price and total come from the sale item snapshot.

**Laravel (L13, plan D22 decision 1):** the same: branding and names are read live; the number, time, branch (`receipts.branch_id`), money and item quantities and line totals come from the stored receipt, sale and `sale_items`. Header and footer are escaped plain text with their line breaks kept by CSS.

### 6.4 Report print header

`reports.js` builds a `.report-print-header` per tab: pharmacy name and report title, scope, period (or "As of"), and generated time; plus a `.report-print-footer`.

---

## 7. Third-party libraries and fonts

| Library | Version | How it loads | Where |
|---|---|---|---|
| Bootstrap CSS | 5.3.8 (banner) | Local file `assets/vendor/bootstrap/bootstrap.min.css` | `<link>` in all three HTML files |
| Bootstrap JS bundle (includes Popper) | 5.3.8 (banner) | Local `assets/vendor/bootstrap/bootstrap.bundle.min.js` | `index.html` only. Used for modals. The auth pages do not load it. |
| Lucide icons | 0.468.0 (banner) | Local `assets/vendor/lucide/lucide.min.js` | All three HTML files; `lucide.createIcons()` is called from `components.js` |
| Fonts | — | None loaded. `app.css` sets `font-family: Inter, ui-sans-serif, system-ui, …` but there is no `@font-face` or font `<link>`. | — |
| Other | — | No CDN URLs and no `fetch`/`XMLHttpRequest` found in any JS or CSS file (grep). No jQuery, no framework. | — |

Cache-busting: `index.html` appends hand-written query strings (for example `?v=phase-13b2-20260916`, `?v=footer-flow-20260915`) to many CSS and JS URLs.

CSS design tokens are declared once in `app.css` `:root` (colours, radius, shadows, sidebar sizes, transition). The other CSS files declare no `:root` and consume `var(--…)`. `sales.css` and `app.css` also contain some hard-coded colours (for example `#fff`, `#45514d`), which grep surfaced but I did not enumerate.

Responsive breakpoints seen: `991.98px` and `575.98px` (`responsive.css`, `sales.css`, others).

---

## 8. Risks for Blade conversion

Descriptive list of facts that will affect conversion. Nothing here is a recommendation.

### 8.1 JavaScript builds the HTML

1. Every page body is a **JavaScript template-literal string** assigned with `innerHTML` (every module's `render()`). There is no server-renderable HTML for any page except the shell wrapper and the two auth pages.
2. The sidebar and topbar interiors are empty in `index.html` and are built by `app.js`. Sidebar items, active state and role filtering are logic in JS.
3. Add/edit/view forms for categories, suppliers, branches and users are **HTML strings injected into the shared `#appModal`**, with the title, footer buttons and `modal-lg` class set by JS per call.
4. Lists re-render the whole page body on each keystroke or filter change (search inputs are re-created, so focus and caret are restored by code in several modules).
5. Many modules mutate shared arrays in memory and then re-render; there is no request/response step to map to a controller.

### 8.2 Inline handlers, hooks and attributes

- No inline `onclick=`-style HTML attributes in the HTML files or in the JS template strings (grep found none). Handlers are attached in `bind()` functions through `data-*` attributes and `addEventListener` (and, in `purchases.js` and `sales.js`, `.onclick =` / `.onchange =` property assignments).
- `index.html` has one **inline `style` attribute** on the footer.
- Hooks used by JS include `data-page`, `data-group`, `data-*-action`, `data-*-nav`, `data-*-page`, `data-error-for`, `data-medicine-error`, `data-prescription-error`, `data-item-error`, `data-dashboard-page`, `data-alert-nav`, `data-report-tab`, `data-sales-nav`, `data-pharmacy-brand`, `data-pharmacy-logo`. Four `data-testid` attributes exist, all in `users.js`: `user-add`, `user-role-selector`, `user-branch-selector`, `user-save`. The Playwright tests that would use them are not in the working tree.
- `batch-details.js` **monkey-patches** `PharmaCareStock.bind` to append an Actions column and per-row buttons to the stock details table after render, matching rows to batches by array index.

### 8.3 Hash routing

- Navigation is by `location.hash` (`#medicine-details/101`), not real URLs. A `hashchange` listener re-renders. `history.replaceState` keeps the hash in sync.
- Record id is parsed as `Number(rawId)`. All ids are integers.
- Route ids (`movements`, `sales-history`, `sale-receipt`, `stock-details`, `purchase-receive`) do not match the IA routes (`/stock-movements`, `/sales`, `/receipts/{id}`, `/stock/{id}`, `/purchases/{id}/receive`).
- Hash route ids for Add/Edit pages exist for medicines, purchases, customers and prescriptions only. Categories, suppliers, branches and users use modals with no URL of their own.
- IA §18/§19 list Suppliers detail and Users create/detail as pages (`/suppliers/{id}`, `/users/create`, `/users/{id}`); the prototype renders those as modals.
- After a successful action the prototype navigates in JS (for example after saving a medicine it opens details). It does not use a Post/Redirect/Get step.

### 8.4 Hard-coded paths and values

- `assets/…` relative URLs in all three HTML files and in `auth.css` (`../images/auth-pharmacy-panel.png`). `login.html`, `forgot-password.html` and `index.html` link to each other with relative file names (`login.html`, `index.html`, `forgot-password.html`). `app.js` and `auth.js` redirect with `window.location.href = 'login.html'` or `'index.html'`.
- `auth.js` reads the brand name and logo from client state; the auth HTML has fallback text `PharmaCare` inline.
- `app.js` hard-codes the document title suffix `| JOCINA Pharmacy`.
- Currency prefix `UGX` is written literally in several module string templates.
- Page sizes are literals per module.
- Brand name and logo come from `mockSettings`; the logo path is a data URL after upload.
- `forgot-password.html` copy says "we'll simulate sending reset instructions" and the success panel says "This is a UI-only simulation." `login.html` has the development demo-accounts block. `app.js` `placeholderContent()` contains a "planned for a later phase" empty state whose text mentions "Phase 0" (it is reached only for a hash id that has no renderer).
- The Forgot Password page's `<title>` differs in pattern from the others (Section 2.3).

### 8.5 Behaviour that depends on client state

- Authorization decisions, branch scoping, stock status, expiry status and FEFO allocation are all computed in the browser from mock arrays.
- POS totals, change and the "Insufficient amount paid." check are computed in JS; FEFO allocation and the stock decrement are performed in JS (`sales.js` `allocation()` and `finish()`).
- Duplicate-submit protection is a JS flag (`isSaleProcessing`, `saving`, `committed` datasets).
- The POS cart, selected customer and payment fields live in closure variables; branch switch clears them.
- Several forms read values from DOM fields by `name` and validate in JS; there is no `<form action>` or `method` on any form (all use `novalidate` and `submit` event handlers with `preventDefault`).
- Nothing in the prototype sends a CSRF token, an HTTP method override or a form `action`.
- Receiving: `purchases.js` writes batches and movements and flips status in one JS function.

### 8.6 Other conversion-relevant facts

- Only some form controls have `id` / `for` pairs. In `medicines.js` the label elements have no `for` and the inputs have no `id`, so labels are not programmatically tied to controls.
- Modal forms in `categories.js`, `suppliers.js`, `branches.js` and `users.js` use `form="…"` on the footer submit button, because the footer sits outside the form.
- `settings.js` is minified-style (few lines, long); `reports.js`, `sales.js`, `medicines.js` and `dashboard.js` have very long single-line functions. These files are harder to map to Blade partials line by line.
- `dashboard.js` interpolates some values into HTML without escaping (for example sale references, medicine names, reference numbers). The other modules use `esc()`. Server data will not pass through the same JS escape. **Resolved in L16 (plan D25):** the Blade dashboards print every value with `{{ }}` (escaped); `dashboard.js` is not loaded. The dashboard tests put a `<script>` and an apostrophe in customer, medicine and supplier names.
- Dates are formatted in the browser's local timezone. The DB design and CLAUDE.md specify `Africa/Kampala`.
- Three print-related behaviours (shell hidden by CSS, header/footer text, print buttons) depend on the SPA shell wrapping the receipt.
- `app.js` re-creates the sidebar and topbar every navigation, so any Blade partial that has to show active state will need the same nested-route rules as `isActive()`.

---

## 9. Open questions

Each item is a question. I did not guess an answer.

1. **Branches route and permission rows.** `INFORMATION_ARCHITECTURE.md` and `ROLE_PERMISSION_MATRIX.md` approve branch management in their branch-context notes but define no route, page structure or sidebar row for Administration → Branches. What route should the Branches page use (for example `/branches`), and should the IA and matrix sidebar sections be updated?
    **Answered:** `/branches`, Administrator only. The IA and the matrix now carry the route, sidebar entry and permissions. Built in Phase L3B.
2. **Cashier and Reports.** The prototype gives Cashier an Overview and Sales report tab; the matrix and CLAUDE.md say no standalone Reports workspace. Which is correct for the Laravel build?
    **Answered (plan D26 decision 1, built in L17A):** the matrix and CLAUDE.md. The Cashier has no Reports page: every `/reports/*` route answers 403 (`role:ADMIN,PHARMACIST`, before anything is read) and the sidebar has no Reports item. Sales History and Receipts remain the Cashier's sales views.
3. **Cashier and Prescriptions.** Matrix §5 and §17 allow Cashier a "Limited View" and linking an existing prescription to a sale; the prototype gives Cashier nothing. What exactly is the Cashier prescription behaviour to build?
    **Answered (L14, plan D23):** none, as the prototype has it. The Cashier gets 403 on every prescription route (before any lookup), sees no sidebar item and no Prescription History, and Sale Details shows them only the PRE- number as text. Matrix §5 and §17 were corrected.
4. **Pharmacist and the Purchases Report.** Should Pharmacist see the Purchases Report tab (which shows purchase values)?
    **Answered (plan D26 decision 1):** yes, as the prototype has it. The Pharmacist sees all seven tabs, the Purchases Report included (it already sees purchase totals on `/purchases`), for its assigned branch only. The tab was shown (disabled) in L17A; the report is built in L17B, equal row for row to the Purchases list for the same dates and filters.
5. **Stock adjustments and write-offs.** The prototype has no screen for adjustments, damaged stock or expired write-off. Where does this workflow live (a page, a modal on Current Stock, or a modal on Stock Movements), and which roles can use it?
    **Answered (plan D18):** neither: two buttons on **Stock Details** for the active branch, "Record Opening Stock" and "Adjust / Write Off", each opening a modal; the ledger stays view-only. Only the Administrator records Opening Stock, Adjustment In / Out, Expired and Damaged in the MVP. Built in L11B.
6. **Sale and purchase cancellation.** Should a Cancel action for sales and Draft purchases be built? The prototype shows `Cancelled` records but no way to create one. For sales, the matrix says refunds are deferred and reversal must not be simulated as Edit.
    **Answered for Draft purchases (L9):** built, Administrator only, Draft only, one-way, never a delete (plan D16). ~~Sale cancellation is still open (decide before L12).~~ **Answered for sales (plan D20):** not built in L12; the separate phase L12B after L12 merges (Administrator only, stock back to the exact batches of `sale_item_batches` with a new movement type, the receipt void, never a delete or an edit). **Built in L12B (plan D21):** Cancel Sale on Sale Details (see the screen map), `SALE_CANCELLED` / IN movements with the sale's own number, `sales.cancelled_by` / `cancelled_at` / `cancellation_reason` / `cancellation_note` and `receipts.voided_at`; same Kampala day only; returns and refunds stay deferred.
7. **Reference number format for sales and receipts.** `sales.js` writes `SAL-<5 digits>` and `RCP-<5 digits>` (no year); CLAUDE.md and the seed records use `SAL-<year>-<6 digits>`. Which is intended? Is the `ADJ-` reference used only by the future adjustment workflow?
    **Answered for `ADJ-` only (plan D18):** yes, only the adjustment workflow (L11B) uses it: `ADJ-<year>-<6 digits>`, one per adjustment action, `reference_type` = `Adjustment`, through `ReferenceNumberService`. ~~The sale and receipt formats are still open (L12, L13).~~ **Answered for sales and receipts (plan D20, decision 4):** `SAL-<year>-<6 digits>` and `RCP-<year>-<6 digits>` (not the prototype's 5-digit numbers), each its own sequence per organization and year, made in the checkout transaction (the receipt row exists from L12; its page is L13).
8. **Receiving rule for expiry today.** ~~`purchases.js` rejects a batch whose expiry is today.~~ Corrected: `purchases.js` actually ACCEPTS an expiry of today (it refuses a date only when the end of that day has passed). **Decided (plan D17, decision 3):** receiving refuses today; the expiry must be after today in Africa/Kampala, and there is no default expiry. A batch already in stock that expires today is still saleable that day (unchanged).
9. **Batch number uniqueness.** `purchases.js` rejects a batch number that already exists anywhere in the (mock) batch list, across all medicines and branches. **Decided (plan D17, decision 1):** lot-consistent, not globally unique: one batch number of one medicine has one expiry date in the organization; the same lot with the same expiry may arrive again as its own row; the same number on another medicine is allowed; no unique index.
10. **Medicine duplicate rule.** `medicines.js` rejects a medicine with the same name, strength and dosage form (case-insensitive). I found no matching unique constraint in the DB design excerpts I read. Is this uniqueness approved?
    **Answered:** a duplicate is the same name, strength and dosage form (case-insensitive) within the organization, for both the Add/Edit Form Request and CSV import. It is validation only; no unique index is added (Integration Plan, Phase L5). Built in L5 with a lock inside the save (plan D12); accents are ignored too, as for category names.
11. **Medicine fields required in JS but nullable in the DB.** The JS requires dosage form, strength and category; the DB makes dosage form and strength nullable. Which wins?
    **Answered:** the Form Request and the CSV import follow the JS: dosage form, strength, unit and category are required. The two columns stay nullable (plan D12).
12. **Required in JS but nullable in the DB (branches).** Branch address is required in the JS form, but `branches.address` is nullable. Should the Form Request follow the JS or the DB?
    **Answered:** the Form Request follows the JS: address is required, max 500. The column stays nullable (Integration Plan, Phase L3B).
13. **Length differences between JS and DB.** Branch email `maxlength` is 180 in the form but the column is VARCHAR(150). Branch code is limited to 20 in the form but VARCHAR(50) in the DB. Which limit is authoritative?
    **Answered:** email max 150, code max 20 (upper case, unique within the organization). Column sizes are unchanged; the Form Request is stricter (Integration Plan, Phase L3B).
14. **Phone format.** Two different phone patterns are used: `/^[+\d][\d\s-]{5,29}$/` (branches, suppliers) and "digits, +, parentheses, hyphens, spaces with at least 7 digits" (customers, users, profile, settings). Is one pattern intended for all?
    **Answered for Suppliers (L6):** the frozen Phone A and E1 patterns are used as they are, written so PHP matches exactly what JavaScript did (`[0-9]` and not `\d`, which accepts non-ASCII digits under `/u`; JavaScript's whitespace listed out; `\z` and not `$`). Branches keep their own L3B rules; Customers, Users, Profile and Settings (Phone B) are still open for L7, L8, L18 and L19. **Users (L8):** Phone B with the message "Enter a valid phone number." (`PhoneRules` takes the message; Customers are unchanged).
    **Answered for Customers (L7):** Phone B is used as the prototype has it (see section 10.7), written once in `App\Support\PhoneRules` so Users (L8), Profile (L18) and System Settings (L19) can reuse it. The Supplier and Branch rules did not change.
15. **Uniqueness scope.** The JS checks category name, supplier name, branch code, user email and username against the whole in-memory list. The DB design says category names and branch codes are unique "within an organization", while `users.email` and `users.username` are marked UNIQUE without an organization qualifier. Should user email and username uniqueness be global and the others per organization?
    **Answered for Users (L8):** global, as the unique indexes are (an email used in another organization also gives "Email must be unique."); case is ignored by the column collation.
16. **Medicine and customer inactive links.** Prescription and purchase forms keep an inactive customer, supplier or medicine as the "current" option while editing. Should the Laravel forms keep this behaviour?
    **Answered for purchases (L9):** yes. An edit keeps the Draft's current supplier and medicines selectable and savable after they were deactivated; a NEW inactive supplier or medicine is refused. Receiving (L10, plan D17): a deactivated medicine refuses the receive; a deactivated supplier does not. ~~Prescriptions are still open.~~ **Answered for prescriptions (L14, plan D23):** yes, as frozen. An edit keeps the prescription's current customer and medicines selectable (a medicine marked "(Inactive)", the customer "(Inactive — current link)") and savable after they were deactivated; a NEW inactive customer or medicine is refused. Dispensing refuses an inactive customer ("The prescribed customer is no longer active for a new sale.") or medicine ("One or more prescribed medicines are inactive and cannot be dispensed."), as the frozen guards do.
17. **Receipt content frozen or live.** The receipt takes pharmacy name, logo, header and footer from the current settings and medicine names from the current catalogue. AGENTS.md §59 says changing branding must not change a historical transaction's core identity. Should the receipt use frozen values or live settings for header, footer and logo?
    **Answered (plan D22 decision 1, built in L13):** branding live, identity fixed. The pharmacy name, logo, receipt header and footer come from the receipt organization's current settings, and customer, Processed By and medicine names are current; the receipt number and time, the branch (`receipts.branch_id`), the sale number, payment, paid, change, total and each line's quantity and line total come from the stored records. No snapshot columns. A price change never changes a receipt; a rename or (L19) a settings edit changes how old receipts look, never their numbers or money.
18. **Receipt page shell.** The prototype prints the receipt inside the app shell with CSS hiding. The plan §17 says receipt print layouts should remain separate. Is the receipt to be its own layout in Blade?
    **Answered (plan D22 decision 2, built in L13):** both. The receipt page stays inside the shell, as frozen; Print Receipt opens a separate print page (`layouts/print`, no shell) in a new tab, which calls `window.print()` once. Normal-printer width now (the paper size is left to the printer); an 80 mm thermal layout is deferred to L21.
19. **Topbar branch switcher and POS draft.** On branch change the prototype clears the POS draft with a warning toast. Should Laravel preserve this?
    **Answered (plan D20, built in L12):** yes. The cart lives in the page, so a branch switch (which reloads the page) clears it; `pos.js` keeps a sessionStorage note (a branch id only) while the cart has lines, and a reload in another branch shows the frozen warning "The uncommitted sale was cleared when the branch changed." A checkout posted for a branch that is no longer the working branch sells nothing, refills nothing and shows the same warning.
20. **Modals versus pages for Suppliers and Users detail.** IA lists `/suppliers/{id}`, `/users/create` and `/users/{id}` as pages; the prototype uses modals. AGENTS.md §58 allows modals for small supplier forms. Which form should the Laravel views take for these specific routes?
    **Answered for Suppliers (L6):** Details, Add and Edit are modals on `/suppliers`, as the prototype and AGENTS.md §58 have them; the IA was corrected (plan D13).
    **Answered for Users (L8):** Details, Add and Edit are modals on `/users`, as the prototype has them; the IA's `/users/create` and `/users/{id}` pages, its Email and Last Login columns, "Reset Password UI" and "Delete only where safe" were corrected (plan D15).
21. **Customer create/edit routes.** IA defines only `/customers` and `/customers/{id}`; the prototype has separate create and edit pages. Which URLs?
    **Answered (L7):** `/customers/create` and `/customers/{customer}/edit` (full pages, as the frozen screen); the IA was corrected (plan D14).
22. **Prescription edit route.** IA defines `/prescriptions/create` and `/prescriptions/{id}` but no edit URL; the prototype has an edit page.
    **Answered (L14):** `/prescriptions/{prescription}/edit` (`prescriptions.edit`, PUT `prescriptions.update`), Administrator and Pharmacist, a Pending or Processing prescription of the working branch only; dispensing is `/prescriptions/{prescription}/dispense`. The IA was corrected (plan D23).
23. **Purchase edit route.** Same for `/purchases/{id}/edit`.
    **Answered (L9):** `/purchases/{purchase}/edit` (`purchases.edit`, PUT `purchases.update`), Administrator only, a Draft of the working branch only; the IA was corrected (plan D16).
24. **Dashboard role content.** Should the Laravel dashboard keep the three role-specific variants exactly as in the prototype (the Cashier variant shows only that cashier's own sales and receipts)?
    **Answered (L16, plan D25):** yes. The three role variants are kept as frozen (one Blade file per role in `resources/views/dashboard/`), every figure for the active branch; the Cashier's figures and tables are that cashier's own sales and valid receipts, with no purchase, supplier, cost or prescription data.
25. **Reports.** The prototype includes CSV export (client-side Blob) and a seven-tab single page. Matrix §25 mentions "export UI where available". Is CSV export in scope for the MVP? AGENTS.md reports are read-only.
    **Answered (plan D26 decision 7; moved from L17B to L17C when L17 was split again):** yes, in **L17C**, for the six report tabs (the Overview has no Export, as frozen): a server-side GET of the same filtered, policy-limited query, streamed, every row (not only the page on screen), UTF-8 with BOM, plain numbers, a cell starting with `=`, `+`, `-`, `@`, a tab or a carriage return prefixed with `'`, and the frozen toasts. It writes nothing. Until then (L17A and L17B) Export CSV is shown disabled with the "… is not available yet." toast. **As built in L17C (D26 item 13):** `/reports/<tab>/export` downloads every row of the report on screen (its scope, period and filters; the page number is dropped) with the Branch column first and the page's other columns, quantities as integers, money as plain DECIMAL text, dates `Y-m-d H:i` / `Y-m-d`; with no rows it shows the frozen warning ("There are no filtered report rows to export.") and downloads nothing; otherwise the frozen "Filtered report CSV prepared." toast shows on the click. Filter values typed but not yet searched are not exported (the link carries the page's own query string). The seven tabs are one route per tab, not one page with tab state in JavaScript (D26 decision 2).
26. **Report scope "All Branches".** `reports.js` implements it as a read-only reporting scope for Administrator. Should the inventory, low-stock and expiry reports include it as built?
    **Answered (plan D26 decision 3, built in L17A):** yes, for the Administrator only. All Branches is every branch of the organization, Inactive ones included and marked "(Inactive)", ordered by name then id; each branch is measured by its own `CurrentStock` (one "today" for all), and the rows and counts are combined, so All Branches always equals the sum of the branch reports. It adds the frozen Branch column, is kept by the filters, tabs and pager (`scope=all`) and never changes the active branch in the top bar. The Pharmacist's scope select is the frozen disabled "Assigned Branch (<name>)", and a `scope=all` it sends is ignored.
27. **Settings: low-stock default.** `default_low_stock_threshold` exists in the DB and in the mock settings, with no input in the UI. Should the settings form expose it? **Answered as built in L19 (plan D28 decision 1):** no. The column stays unused and is never read from a request; stock status uses `reorder_level` only.
28. **Settings: logo.** The prototype accepts PNG, JPG or WEBP up to 1 MB and stores a data URL. The Laravel build stores a path. Is the 1 MB / three-type rule to be kept in the server validation? Is SVG or GIF intentionally excluded? **Answered as built in L19 (plan D28 decisions 2 and 3):** yes. PNG, JPG or WEBP up to 1 MB, checked on the server by the file's content and its extension (never the browser's type or name), at most 2000 × 2000 pixels (deliberate addition); SVG (it can carry script) and GIF are refused. The file is stored as a path (`logos/<organization id>/<random name>`) on the private `BRANDING_DISK` and served only through the application's own route; no data URL, no re-encoding (an L21 note).
29. **Profile image.** The matrix allows it; no UI exists. Is it in scope? **Answered in L19 (plan D28 decision 4):** not before L21; it follows the logo's storage pattern once that is proven on Laravel Cloud. The initials avatar stays.
    **Answered (plan D27 decision 2):** not in L18; it moves to L19 with the logo upload (see question 8 and the ROADMAP.md L19 entry).
30. **Login identity field.** The login field accepts "email or username"; the forgot-password field only requires something non-empty and its message says "email address or username", though the input type is `email`. Which does the password reset use?
31. **Password rules.** The prototype's only password rule is a minimum of 8 characters (users form, profile change). No complexity rule. The demo password text on the login page is not a rule. Are there further rules for production?
    **Answered (L8 plan D15, L18 plan D27):** no complexity rule. One rule set, `UserFieldRules::passwordError()`, for the Users forms and My Profile: at least 8 characters, at most 72 bytes, not only spaces, no null character, valid UTF-8; leading and trailing spaces are kept. My Profile adds the frozen checks: the current password must be correct (5 wrong ones a minute per user, then a wait), the new one must differ from the current one (checked only after the current one is verified), and the confirmation must match.
32. **Login throttling and error text.** The prototype has no throttle message. Only the text "The email or password you entered is incorrect." exists.
33. **Playwright suite.** CLAUDE.md says `tests/e2e` and `playwright.config.cjs` exist, but they are not in the working tree. Where are they?
    **Answered:** they are present now: `tests/e2e`, `tests/e2e-laravel`, `playwright.config.cjs`, `playwright.prototype.config.cjs` and `.github/workflows/`. The old prototype specs in `tests/e2e` cannot run because the prototype HTML files moved to `resources/prototype/` (see "Open items from L0" in the Integration Plan).
34. **Starter views in `resources/views`.** The working tree already has Breeze-style views, `layouts/app.blade.php` and an `admin/` folder. Should those be replaced by the Blade conversion of this prototype, and do they count as the "generic Laravel starter UI" CLAUDE.md forbids? (I did not open them.)
    **Answered:** the Breeze starter code was removed on `chore/remove-breeze`: `auth/`, `components/`, `layouts/`, `profile/`, `dashboard.blade.php`, `welcome.blade.php`, the Breeze controllers, requests, layout components and tests, `tailwind.config.js`, `postcss.config.js`, and the Tailwind and Alpine code in `app.css` and `app.js` (both now placeholders). **Remains:** `resources/views/admin/` (five empty files, unchanged and still open) and `foundation-check.blade.php`.
35. **`Inter` font.** `app.css` names `Inter` first but no font is loaded; the browser falls back to system fonts. Is that intended?
36. **Asset paths.** Where should `assets/` end up (the integration plan §18 says "appropriate Laravel public/build locations")? It is currently under `public/assets`, while the HTML in `resources/prototype/` still uses relative `assets/…` URLs.
37. **Linking a prescription to a sale.** The POS only receives a prescription through the Administrator/Pharmacist "Dispense" action on the Prescriptions page; the POS itself has no prescription picker. Matrix §17 mentions a Cashier linking an existing prescription to a sale. Is a picker intended?
    **Answered (L14, plan D23):** no picker. A sale is linked to a prescription only by the Administrator's or Pharmacist's Dispense action, which opens the prescription's own dispensing page; the POS checkout never reads a prescription id from the request (a posted `prescription_id` is ignored and the sale is saved with none).
38. **Timezone.** The JS uses the browser's local clock for "today" and expiry. CLAUDE.md requires `Africa/Kampala`. Confirmed intent for server-side date logic?

---

## 10. Form validation in JavaScript

For each form: field, rule and the **exact message** shown. Messages are quoted verbatim. "Attr" means an HTML attribute limit with no JS message. "Toast" means shown as a toast, not under the field. "—" means the prototype has no rule or no message.

Common patterns used below:

- **Normalise:** trim, and collapse runs of whitespace to a single space (name-like fields).
- **Email regex** (`E1`): `/^[^\s@]+@[^\s@]+\.[^\s@]+$/` (settings uses the looser `/^\S+@\S+\.\S+$/`).
- **Phone A:** `/^[+\d][\d\s-]{5,29}$/`.
- **Phone B:** only digits, `+`, `(`, `)`, `-`, spaces, **and** at least 7 digits.
- All form-level submits are blocked while an in-flight `saving` flag is set. Unless noted, an error clears when the form is re-validated.
- None of these forms has server error handling; they only simulate success.

### 10.1 Login (`login.html`, `auth.js`)

| Field | Rule | Message |
|---|---|---|
| identity (`#loginEmail`, name `identity`, type text) | required (non-empty after trim) | "Enter your email address or username." |
| password (`#loginPassword`) | required (non-empty) | "Enter your password." |
| credentials | must match an Active user by email or username (case-insensitive) and password | Inline alert: "The email or password you entered is incorrect." |
| remember me | checkbox, no rule (value is not used) | — |

Behaviour: password show/hide toggle; 650 ms simulated delay with a "Signing in..." spinner button; errors clear on input.

### 10.2 Forgot password (`forgot-password.html`, `auth.js`)

| Field | Rule | Message |
|---|---|---|
| email (`#resetEmail`, type email, `novalidate` on the form) | required (non-empty) only. **No format check.** Uses the same helper as login. | "Enter your email address or username." |

On success: form hidden and a "Check your inbox" panel shown plus a success toast "Password reset instructions have been sent." (a simulation).

### 10.3 Branch (`branches.js`, modal `#branchForm`)

| Field | Rule | Message |
|---|---|---|
| name | required after normalise; Attr max 150 | "Branch name is required." |
| code | required after normalise, converted to upper case; unique among all branches (case-insensitive, ignoring the record being edited); Attr max 20 | "Branch code is required." / "Branch code must be unique." |
| phone | optional; Phone A when present; Attr max 30 | "Enter a valid phone number." |
| email | optional; E1 when present (lower-cased); Attr max 180 | "Enter a valid email address." |
| address | required after normalise; Attr max 500 | "Branch address is required." |
| status | select is **disabled** in the form; value must be Active or Inactive | "Choose a valid status." |
| isMain (checkbox) | disabled and checked if the branch is already main | — |
| Cross-field (shown under Status) | a branch marked Main must be Active | "The Main Branch must remain active." |
| Cross-field | the current Main Branch cannot be un-marked | "Designate another active branch as Main instead of unsetting the only Main Branch." |
| Cross-field | an active Main Branch cannot be set Inactive | "Assign another active branch as the Main Branch before deactivating this branch." |
| Cross-field | an active branch with active assigned staff cannot be set Inactive | "Reassign active staff before deactivating this branch." |

Toggle action (not a form): the same two guards show as warning toasts with the last two messages above. Confirm texts: "Deactivate Branch?" / "Activate Branch?" with messages "The branch will be unavailable for new operational activity. Historical transactions remain unchanged." and "The branch will become available for operational context selection." Success toasts: "Branch added successfully.", "Branch updated successfully.", "Main branch updated successfully.", "Branch deactivated successfully.", "Branch activated successfully.", and an error toast "The selected branch is no longer available."

### 10.4 Category (`categories.js`, modal `#categoryForm`)

| Field | Rule | Message |
|---|---|---|
| name | required after normalise; max 120; unique (case-insensitive, ignoring the record being edited) | "Category name is required." / "Category name must not exceed 120 characters." / "A category with this name already exists." |
| description | optional; max 500 | "Description must not exceed 500 characters." |
| status | Active or Inactive | "Choose a valid status." |

Toasts: "Category added successfully.", "Category updated successfully.", "The selected category is no longer available.", "Category deactivated successfully.", "Category activated successfully.". Confirm: "Deactivate Category?" / "Activate Category?".

### 10.5 Supplier (`suppliers.js`, modal `#supplierForm`)

| Field | Rule | Message |
|---|---|---|
| name | required after normalise; max 180; unique (case-insensitive, normalised) | "Supplier name is required." / "Supplier name must not exceed 180 characters." / "A supplier with this name already exists." |
| contact_person | optional; max 150 | "Contact person must not exceed 150 characters." |
| phone | optional; Phone A | "Enter a valid business phone number." |
| email | optional; E1; Attr max 150 | "Enter a valid email address." |
| address | optional; max 1000 | "Address must not exceed 1000 characters." |
| notes | optional; max 1000 | "Notes must not exceed 1000 characters." |
| status | Active or Inactive | "Choose a valid status." |

Toasts: "Supplier added successfully.", "Supplier updated successfully.", "The selected supplier is no longer available.", "Supplier deactivated successfully.", "Supplier activated successfully.".

**In Laravel (L6):** the rules and messages above are `App\Support\SupplierFieldRules`, shared by the Add/Edit Form Requests, the lock re-check and the CSV import. The Status select is validated and saved on Add and on Edit. Phone and email over their limits show the format messages. "The selected supplier is no longer available." is not used: a missing or foreign id is a 404 page. No delete (plan D13).

### 10.6 Medicine (`medicines.js`, page form `#medicineForm`)

| Field (name) | Rule | Message |
|---|---|---|
| name | required after normalise; Attr max 180; the combination (name, strength, dosage form) must not already exist (case-insensitive, ignoring the record being edited) | "Medicine name is required." / "A medicine with this name, strength and dosage form already exists." |
| generic_name | optional; Attr max 180 | — |
| medicine_category_id | must exist; on create it must be Active; on edit the current (possibly inactive) category is allowed | "Choose an active medicine category." |
| dosage_form | required; one of Tablet, Capsule, Syrup, Suspension, Injection, Cream, Ointment, Drops, Solution, Inhaler, Powder | "Dosage form is required." |
| strength | required; Attr max 80 | "Strength is required." |
| unit | required; one of Tablet, Capsule, Bottle, Vial, Tube, Sachet, Pack | "Unit is required." |
| selling_price | numeric, finite, ≥ 0; input is `type=number min=0 step=1` | "Enter a valid non-negative selling price." |
| reorder_level | integer, ≥ 0; `type=number min=0 step=1` | "Enter a whole non-negative reorder level." |
| description | optional; Attr max 500 | — |
| status | Administrator: select Active/Inactive. Pharmacist: hidden field plus a read-only input and the note "Medicine status is managed by an Administrator." | — |

Submit is disabled when there is no active category ("No active medicine categories are available."). Toasts: "Medicine added successfully.", "Medicine updated successfully.", "Medicine deactivated successfully.", "Medicine activated successfully.". Confirm: "Deactivate Medicine?" / "Activate Medicine?".

**In Laravel (L5):** the same fields and messages, plus these from `medicines.js` (CSV rows) used by the form too: "Medicine name must not exceed 180 characters.", "Generic name must not exceed 180 characters.", "Choose a valid dosage form.", "Choose a valid unit.", "Strength must not exceed 80 characters.", "Description must not exceed 500 characters.", "Choose a valid status.". Selling price: plain digits, at most two decimals, at most 13 whole digits; reorder level: whole number up to 4,294,967,295. The input keeps the prototype's `step=1` (the form is `novalidate`; the server decides). A saved price of 25000.00 is shown in the edit form as 25000, real cents (25000.50) are kept. There is **no delete** (plan D12): the frozen screen has none, a medicine is retired by Deactivate. The status select is for the Administrator only; the Pharmacist sees it read-only and it is never read from their request.

### 10.7 Customer (`customers.js`, page form `#customerForm`)

| Field | Rule | Message |
|---|---|---|
| name | required after normalise; max 150 | "Customer name is required." / "Customer name must not exceed 150 characters." |
| phone | optional; Phone B (allowed characters and ≥ 7 digits), then max 30 | "Enter a valid phone number with at least 7 digits." / "Phone must not exceed 30 characters." |
| email | optional; E1 and max 150 | "Enter a valid email address of up to 150 characters." |
| address | optional; max 1000 | "Address must not exceed 1000 characters." |
| notes | optional; max 1000; field is **not shown to Cashier** (the Cashier edit keeps the stored notes) | "Notes must not exceed 1000 characters." |
| uniqueness | none | — |
| status | not a form field; new customers are created Active | — |

Toasts: "Customer added successfully.", "Customer updated successfully.", "The selected customer is no longer available.", "Customer deactivated successfully.", "Customer activated successfully.".

**In Laravel (L7):** the same fields, limits and messages, from one class (`App\Support\CustomerFieldRules`) used by the Add and Edit Form Requests and the CSV import. Name: trimmed and whitespace-collapsed (non-breaking spaces and tabs included); phone and email trimmed; address and notes with single `\n` line breaks (a typed line break counts as one character); an empty optional value is saved as NULL. **Phone B** (`App\Support\PhoneRules`): only digits, `+`, `(`, `)`, `-` and whitespace, at least 7 digits (one message), then at most 30 characters (its own message), in the prototype's order; `[0-9]` and not `\d` (which accepts non-ASCII digits under `/u`) and JavaScript's whitespace list (`Text::JS_SPACE`). Email: the frozen pattern as for Suppliers, at most 150, capitals kept. The `tel:` link removes JavaScript whitespace and hyphens and keeps `+` and parentheses; the `mailto:` link is percent-encoded with the `@` kept. Known differences from JavaScript: lengths count characters (an emoji is 1, JavaScript counts 2); search matches one column at a time (name, phone, email), where the prototype joined them, and it ignores case and accents (the database collation). **U+FEFF:** on the form a leading or trailing one is removed by Laravel's `TrimStrings` (as JavaScript's `trim()` does); inside a value the name keeps it, the phone accepts it and the email refuses it. In a CSV cell nothing removes it at the ends (`Text::trim()` does not), so a name or address keeps it, a phone accepts it and an email with one is refused. The Status is not a field: a new customer is Active and an edit never reads or writes it. **Notes are not shown, validated, saved or imported for the Cashier** (no `notes` key at all), and the Cashier's details page does not render Notes or Prescription History (plan D14; the frozen details page showed Notes to every role). There is no delete (the frozen screen has none) and no uniqueness rule.

### 10.8 User (`users.js`, modal `#userForm`)

| Field | Rule | Message |
|---|---|---|
| name | required after normalise; Attr max 150 | "Full name is required." |
| email | required; E1 (lower-cased); unique among other users (case-insensitive); Attr max 150 | "Enter a valid email address." / "Email must be unique." |
| phone | optional; Phone B | "Enter a valid phone number." |
| username | optional; unique among other users when present (case-insensitive); Attr max 100 | "Username must be unique." |
| roleId | must be one of the three roles | "Choose an approved role." |
| branchId | required, and the branch must be Active, **unless** the role is Administrator (the field is hidden and cleared for Administrator) | "Choose an active branch for this staff role." |
| status | select is disabled on edit (use the toggle); on create it is Active or Inactive | — |
| password | Create: required, min 8. Edit: optional, min 8 if given. | "Initial password must contain at least 8 characters." / "New password must contain at least 8 characters." |
| Guard (toast) | the last active Administrator cannot be deactivated or demoted | warning toast "At least one active Administrator must remain." |
| Guard (toast) | a user cannot deactivate or change the role of their own account (edit) | warning toast "You cannot deactivate or change the role of your current account." |
| Guard (toast, toggle) | a user cannot deactivate their own account | warning toast "You cannot deactivate your current account." |

Help text on create: "Used only by the frontend login simulation." (replaced in Laravel, see below). Toasts: "User added successfully.", "User updated successfully.", "User deactivated successfully.", "User activated successfully.". Confirm: "Deactivate User?" / "Activate User?".

**In Laravel (L8):** one class (`App\Support\UserFieldRules`) for the Add and Edit Form Requests. The fields are posted as `role` (the role code) and `branch_id`; the form also posts `status` on Add only (an editable Active/Inactive select, default Active, validated and saved; Edit shows it disabled and never reads it). Name: trimmed and whitespace-collapsed, max 150 ("Full name must not exceed 150 characters."). Email: trimmed, lower-cased, the frozen pattern, max 150 (same message), unique across the whole table. Username: optional, max 100, **only ASCII letters, digits, `.`, `-` and `_`** ("Username cannot contain the @ character." / "Username may contain only letters, numbers, dots, hyphens and underscores."), unique ignoring case. Phone B, one message. Password: Add required, Edit optional (blank keeps it); at least 8 characters; at most 72 **bytes** ("Password must not exceed 72 bytes (accented and non-Latin letters count as more than one)."); not only spaces ("Password cannot consist only of spaces."); no null character ("Password cannot contain a null character."); valid UTF-8 ("Password contains characters that are not valid."); leading and trailing spaces are kept. Help text on Add: "The user signs in with this password. Share it with them privately." You cannot set your own password here ("Change your own password from your Profile page."; the field is disabled on your own Edit). An Administrator is saved with `branch_id` NULL; staff need an active branch (a branch no longer active at save time: "This branch is no longer active. Choose an active branch."). The guards are warning toasts with the modal reopened; activating staff without an active branch: "Assign an active branch before activating this user.". Search matches one column at a time (name, email, username) and ignores case and accents; the Branch filter lists staff of that branch only. Deactivating, or an Administrator resetting a password, deletes the user's stored sessions and cycles the remember token (plan D15).

### 10.9 Profile information (`profile.js`, `#profileInformationForm`)

| Field | Rule | Message |
|---|---|---|
| name | required after normalise; Attr max 150 | "Full name is required." |
| email | required; E1 (lower-cased); unique among other users | "Enter a valid email address." / "Email must be unique." |
| phone | optional; Phone B | "Enter a valid phone number." |
| username | optional; unique among other users (case-insensitive); Attr max 100 | "Username must be unique." |

Toast: "Profile updated successfully." Errors clear on input.

### 10.10 Change password (`profile.js`, `#profilePasswordForm`)

| Field | Rule | Message |
|---|---|---|
| currentPassword | required; must equal the stored password | "Enter your current password." / "Your current password is incorrect." |
| newPassword | required; min 8; must differ from the current password | "Enter a new password." / "New password must contain at least 8 characters." / "Choose a password different from your current password." |
| confirmNewPassword | required; must equal the new password | "Confirm your new password." / "New passwords do not match." |

Toast: "Password changed successfully."

**In Laravel (L18, plan D27):** 10.9 uses the L8 rules and messages (`UserFieldRules::personalRules()`, see 10.8), so the username is stricter than `profile.js`; no current password is needed for the details. 10.10 posts `current_password`, `password`, `password_confirmation` (the framework never flashes these names); the messages above in this order, the new password's length and byte rules from `UserFieldRules::passwordError()` ("New password must contain at least 8 characters." etc.), "different from current" only after the current password is verified; errors in their own bag, the page reopens at `#profileSecurity`. After 5 wrong current passwords in a minute (per user): "Too many attempts. Please try again in N seconds." (deliberate addition).

### 10.11 System settings (`settings.js`, four forms)

| Form / field | Rule | Message |
|---|---|---|
| Pharmacy Profile → pharmacyName | required after trim | "Pharmacy name is required." |
| → phone | optional; Phone B | "Enter a valid phone number." |
| → email | optional; `/^\S+@\S+\.\S+$/` | "Enter a valid email address." |
| → address | optional; no limit (Laravel: max 500, deliberate, L19) | — (Laravel: "Organization address must not exceed 500 characters.") |
| → currency | read-only, fixed to UGX (text: "UGX is fixed for this MVP; no conversion is performed.") | — |
| Receipt Settings → receiptHeader, receiptFooter | optional; Attr max 300 each | — |
| Inventory & Expiry → expiryWarningDays | integer, 1 to 365 | "Enter a whole number from 1 to 365." |
| Branding → logoFile | a file must be chosen; MIME type in `image/png`, `image/jpeg`, `image/webp`; size ≤ 1,048,576 bytes (checked in JS using the browser-reported type) | "Choose a logo image." / "Use PNG, JPG or WEBP up to 1 MB." |

**As built in L19 (plan D28):** posted as `pharmacy_name`, `phone`, `email`, `address`, `receipt_header`, `receipt_footer`, `expiry_warning_days`, `logo_file`, with the rules in `App\Support\SettingFieldRules`: name max 180 ("Pharmacy name must not exceed 180 characters."), phone max 30, email lower-cased and max 150, address max 500, header and footer max 300 ("Receipt header must not exceed 300 characters." / "Receipt footer ..."), lengths counted after line endings are normalised; the logo checked on the server by content and extension, at most 2000 × 2000 pixels ("Use an image of at most 2000 × 2000 pixels."); `settings-page.js` keeps the frozen browser checks. A storage failure: "The logo could not be saved. Please try again."; a missing settings row: "System settings are not available for this organization.".

Toasts: "Pharmacy profile updated successfully.", "Receipt settings updated successfully.", "Inventory settings updated successfully.", "Branding updated successfully.", "Logo removed successfully.".

### 10.12 Purchase create / edit (`purchases.js`, `#purchaseForm`)

| Field | Rule | Message |
|---|---|---|
| supplierId | must be an existing supplier (the dropdown lists Active suppliers plus the current one on edit) | "Choose a valid supplier." |
| purchaseDate | required (date input) | "Purchase date is required." |
| invoiceNumber | optional; Attr max 100 | — |
| notes | optional; Attr max 1000 | — |
| items (rows) | at least one row; each row: medicine must exist, medicine unique within the purchase, quantity an integer ≥ 1, unit cost finite and ≥ 0 | one combined message under the item table: "Add valid, unique medicine items with whole quantities and non-negative costs." |
| Remove the last row | blocked | warning toast "A purchase needs at least one item." |
| Branch guard | an active, authorised branch is required | error toast "An active authorized branch is required." |
| Edit guard | only a Draft in the active branch | error toast "This Draft purchase is no longer editable in the active branch." |

Error placement: a single line (first failing rule wins). Toasts: "Draft purchase created successfully.", "Purchase updated successfully.". Branch is shown read-only ("Branch is fixed when the purchase is created.").

**In Laravel (L9):** the same fields, the same combined item message under the table (plus a red border on the bad cell) and the same toasts. Quantity is a whole number from 1 to 4,294,967,295 (no exponent notation), unit cost has at most two decimals, purchase date runs from 1 January 2000 to today, at most 100 item rows, and a request cut off by PHP's `max_input_vars` is refused (the last field of the form is `form_complete`). Totals are calculated by the server in exact cents. Added by the server: a one-time save token (a double submit makes one purchase), a version check on Edit (a stale page is refused), and the branch check (a form opened in one branch cannot save into another).

### 10.13 Receive stock (`purchases.js`, `#receiveForm`)

Per purchase item, one or more batch rows (batch number, quantity, manufacture date, expiry date). Prototype defaults: one row per item with quantity = ordered, and an expiry date 180 days after "now" (**removed in Laravel on purpose**, plan D17: a forgotten default expiry is a patient-safety risk; the first row starts with the ordered quantity and an EMPTY expiry).

| Field / rule | Message |
|---|---|
| at least one batch row per item | "Add at least one batch." |
| sum of batch quantities must equal the ordered quantity exactly | "Batch quantities must total exactly N." (N is the ordered quantity) |
| batch number required | "Every batch needs a number." |
| batch quantity integer > 0 | "Batch quantity must be a whole number greater than zero." |
| expiry date required; the code refuses it only when the END of that day (23:59:59) has already passed, so **an expiry of today is accepted by the prototype** (corrected: an earlier version of this table said today was rejected) | "Every batch needs a future expiry date." |
| manufacture date, if given, not after expiry | "Manufacture date cannot be after expiry." |
| batch number unique within the form and across **all** existing batches (any medicine, any branch) | "Batch numbers must be unique." |

Only the first message per item and the first message overall are displayed. The last batch row cannot be removed (the button does nothing). A confirm dialog "Receive Purchase?" ("This creates batches and stock-in movements for <branch name>.") precedes the commit. Success toast: "Stock received successfully." Guard toast: "Switch to the purchase branch before receiving stock."

**In Laravel (L10, plan D17):** the same page, rows, running total, last-row rule, confirm dialog (the shared one in `forms.js`) and toast; the error placement is the frozen one (first message per item, first overall) plus a red border on the bad cell. Decided differences: **no default expiry**; the expiry must be **after today** in Africa/Kampala (today is refused) and not after 31 December 2099 ("Expiry date cannot be after 31 December 2099."); the manufacture date is optional, a real date, from 1 January 2000 ("Manufacture date cannot be before 1 January 2000.") and not after today ("Manufacture date cannot be in the future."; "Enter a valid manufacture date." for anything else), so "cannot be after expiry" can no longer happen; the batch number is at most 100 characters ("Batch number must not exceed 100 characters."). **Batch numbers are lot-consistent, not globally unique:** within one item a number may appear once (case ignored: "Batch numbers must be unique."); the same number on another medicine is allowed; the same number already received for the same medicine (any branch of the organization) with a different expiry is refused ("Batch <number> of <medicine> was received before with expiry date <date>. Check the expiry date or the batch number."); the same number with the same expiry is allowed and becomes its own batch row. A medicine deactivated since the Draft was made refuses the whole receive ("<Medicine> is inactive and cannot be received. Ask an Administrator to reactivate it or to remove it from this Draft.", warned on the page before anything is typed); an inactive supplier does not block it. Added by the server: at most 20 batches per item and 200 per receive ("An item can have at most 20 batches." / "A receive can have at most 200 batches."), `form_complete` as the last field (a cut-off form is refused), a one-time save token, and a stale check (the posted items must be exactly the Draft's current items: "This purchase was changed after you opened this page. Check the items and receive again."). Another branch's purchase: a plain 404 for the Pharmacist, "This purchase belongs to another branch. Switch to its branch before receiving." for the Administrator. A purchase that is no longer a Draft: "This purchase is not eligible for stock receiving." Quantities must total exactly the ordered quantity: partial receiving is not built.

### 10.14 Prescription (`prescriptions.js`, `#prescriptionForm`)

| Field | Rule | Message |
|---|---|---|
| customerId | optional; if given must exist | "Choose a valid customer." |
| prescriberName | required after normalise; max 150 | "Prescriber name is required." / "Prescriber name must not exceed 150 characters." |
| prescriptionDate | required | "Prescription date is required." |
| notes | optional; max 1000 | "Notes must not exceed 1000 characters." |
| items | at least one | "Add at least one prescription item." |
| items (any row failing) | summary line | "Correct the highlighted medicine items." |
| item medicineId | must exist; unique within the prescription (inactive medicines are listed with "(Inactive)") | "Choose a valid medicine." / "A medicine can appear only once in a prescription." |
| item quantity | integer ≥ 1 | "Enter a whole quantity of at least 1." |
| item dosageInstructions | optional; max 255 | none shown (only the summary line above) |
| item duration | optional; max 100 | none shown (summary line only) |
| item notes | optional; max 1000 | none shown (summary line only) |
| Remove the last item | blocked | warning toast "A prescription must contain at least one medicine item." |
| Branch guard | an active authorised branch is required | error toast "Select an active authorized branch before saving this prescription." |
| Edit guard | only Pending or Processing | error toast "This prescription is no longer eligible for editing." |

Toasts: "Prescription recorded successfully.", "Prescription updated successfully.", "Prescription marked as processing.", "Prescription cancelled.". Confirm dialogs: "Start processing prescription?" and "Cancel prescription?". Dispensing guards (warning toasts): "This prescription is not available for dispensing at this branch.", "This prescription already has a completed dispensing sale.", "This prescription has no medicine items to dispense.", "The prescribed customer is no longer active for a new sale.", "One or more prescribed medicines are inactive and cannot be dispensed."

**In Laravel (L14, plan D23):** the same fields, limits, messages, toasts, confirmations and dispensing guards, from one class (`App\Support\PrescriptionFieldRules`) used by the Add and Edit Form Requests and by `PrescriptionService`. A bad item cell gets a red border; Medicine and Quantity also show their message under the field, and Dosage Instructions, Duration and Notes show none (only the frozen summary line, as frozen; the inputs carry `maxlength`). Decided additions: the prescription date is a real date in Africa/Kampala, from 1 January 2000 ("Prescription date cannot be before 1 January 2000.") and not after today ("Prescription date cannot be in the future."; "Enter a valid prescription date." otherwise); at most 50 items ("A prescription can have at most 50 items.") and 10,000 units per item ("Quantity is too large. A prescription item can have at most 10,000 units."); a NEW inactive customer or medicine is refused, the current ones stay (question 16); `form_complete` as the last field (a cut-off form is refused) and a one-time save token (a double submit opens the saved prescription with "This prescription was already saved."). The Edit guard is the frozen "Prescription cannot be edited." page when the Edit page is opened for a Dispensed or Cancelled prescription, and the frozen error toast "This prescription is no longer eligible for editing." when a save finds it no longer Pending or Processing; an edit of a prescription changed since the page was opened is refused (the items fingerprint, plan D23). Dispensing (the page `/prescriptions/{id}/dispense`): the frozen guards, in the frozen order, as warning toasts on the details page; the checkout's own messages (stock, cash, price change) in `#posError`; "The prescription dispensing context changed. Return to the prescription and start dispensing again." when the prescription, its items or its customer changed after the page was opened.

### 10.15 POS and checkout (`sales.js`)

| Control | Rule | Message |
|---|---|---|
| medicine tile | disabled when saleable stock < 1 | — |
| cart quantity (+/- and number input) | integer ≥ 1 (typed values are floored, minimum 1); not above saleable stock | warning toast "Only N saleable units are currently available." |
| customer | optional; Active customers only (blank = Walk-in); locked to the prescription's customer in dispensing mode | checkout message below |
| payment method | Cash or Mobile Money (select) | — |
| amount paid | `type=number min=0`; for Cash must be ≥ total; for Mobile Money it is read-only and equals the total | "Insufficient amount paid." (shown live) / "Cash received must cover the total." (on click) |
| cart | must not be empty | "Your cart is empty." |
| Checkout (confirm "Complete Sale?" — "This will reduce FEFO batches and create immutable sale, movement and receipt records.") | each re-check shows under the form | "Sale details changed while confirmation was open. Please review and complete the sale again." / "The selected customer is no longer active. Choose an active customer or use Walk-in Customer." / "This prescription already has a completed dispensing sale." / "The prescription dispensing context changed. Return to the prescription and start dispensing again." / "Stock or medicine status changed. Refresh the cart and try again." |
| success | | toast "Sale completed and receipt generated." |
| branch change | clears the draft | warning toast "The uncommitted sale was cleared when the branch changed." |
| clear / cancel | confirm "Clear current sale?" or "Cancel prescription dispensing?" | — |

No discount field exists in the POS markup (verified in `sales.js` `pos()` and `prescriptionPos()`).

### 10.16 Date-range filters (list screens)

| Screen | Rule | Message |
|---|---|---|
| Stock Movements | From date must not be after To date | "From date must be before the to date." (shown under To) and rows return empty |
| Sales History, Receipts | From must not be after To | "From Date must not be later than To Date." |
| Reports (custom period) | start must not be after end | "Start date cannot be after end date." |
| Prescriptions | From/To are applied as string comparison; no message | — |

### 10.17 Other validated actions

- Stock Movements / Batch / Sale detail lookups show error toasts: "Unable to load stock movement details.", "This stock movement belongs to another branch. Switch branch context to view it.", "Unable to load a consistent stock movement record.", "The selected batch is no longer available.", "This batch belongs to another branch. Switch branch context to view it.", "The selected Sale Item is unavailable."
- Alerts and dashboard have no forms.
- Reports: "There are no filtered report rows to export." (warning toast) and "Filtered report CSV prepared." (success).

---

### 10.18 CSV import (`csv-import.js` with the four module configs)

Limits and parsing (client-side in the prototype): `.csv` file, 2 MB, 1,000 data rows. Accepts a BOM, CRLF or LF, quoted commas and newlines, and blank lines. Headers are trimmed and lower-cased.

| Module | Columns (required marked \*) | Preview columns |
|---|---|---|
| Categories | name\*, description, status | name, status |
| Medicines | name\*, generic_name, category_name\*, dosage_form\*, strength\*, unit\*, selling_price\*, reorder_level\*, description, status | name, category_name, strength |
| Suppliers | name\*, contact_person, phone, email, address, notes, status | name, contact_person, phone |
| Customers | name\*, phone, email, address, notes | name, phone, email |

Modal: title "Import {Module} CSV", help text, "Required: … Optional: …" line, a file input, then a preview table (Row, preview columns, Status badge Valid or Error, Reason) with the summary "N total · N valid · N invalid". Buttons: Cancel and "Import {Module}" (disabled until at least one row is valid). The preview area has `aria-live="polite"`.

File-level messages: "Choose a .csv file." / "CSV file must be 2 MB or smaller." / "The CSV file is empty." / "CSV column headers must be unique." / "Missing required column(s): …" / "Unsupported column(s): …" / "CSV files may contain at most 1,000 data rows." / "A quoted CSV value is not closed." / "Unexpected quote in a CSV value." / "Invalid text after a quoted CSV value." Row-level: "This row has more values than column headers." plus each module's own field messages from Sections 10.4 to 10.7 (for example "Choose an active medicine category."). Blank status becomes Active for categories and suppliers.

Success toast: "{n} {module} imported; {m} invalid row(s) skipped." Failure text in the modal: "Import failed: …". Duplicates are checked against existing records and earlier valid rows in the same file. Medicine duplicates use name, strength and dosage form.

## 11. Summary counts (for reference)

- HTML files: 3. JS files: 22 (21 files defining a `window.PharmaCare…` global, including `PharmaCareState`, plus `auth.js`). CSS files: 20 in `public/assets/css/` (`app`, `components`, `responsive`, `auth`, and 16 module files). Vendor files: 3. Image files: 2.
- Mock collections: 17 arrays plus one settings object.
- `sessionStorage` keys: 5. `localStorage` keys: 0.
- `@media print` blocks: 3 (`sales.css`, `settings.css`, `reports.css`).
