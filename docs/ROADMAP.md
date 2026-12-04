# ROADMAP.md — PharmaCare Laravel Backend Integration

Practical build roadmap for the JOCINA Pharmacy Management System, from first commit to pilot.

**This file is a working checklist, not a source of truth.** Rules and schema live in `AGENTS.md`, `docs/DATABASE_DESIGN.md` and `docs/LARAVEL_BACKEND_INTEGRATION_PLAN.md`. If this file disagrees with them, they win.

---

## 1. How to use this roadmap

- **One phase = one git branch = one Claude Code session.** Clear the session between phases.
- Start every phase in **plan mode**. Review the plan before any code is written.
- Standing rules stay in `CLAUDE.md` and `AGENTS.md`. The prompt for a phase carries only the task.
- A phase is finished only when its **Done when** items pass. Tick the box, commit, merge, move on.
- **Phase gate:** do not start a dependent phase while the current one has unresolved critical failures.
- **Module freeze:** once a module passes its audit, do not edit it casually while building later modules.
- Run the full suite yourself at the end of each phase: `php artisan test --compact`.

---

## 2. Decisions (status)

| Decision | Answer | Status |
|---|---|---|
| Hosting | Laravel Cloud (non-persistent filesystem, not shared between replicas) | [x] decided |
| Database engine | MySQL 8.4 LTS for development, testing and production, Laravel's `mysql` connection. Local databases `pharmacare` and `pharmacare_test`. No SQLite (it ignores `lockForUpdate()`, so FEFO and concurrency tests would prove nothing) and no MariaDB. The old local MariaDB database is left untouched | [x] decided |
| Sessions, cache, queue | `SESSION_DRIVER=database` and `CACHE_STORE=database` in every non-test environment (framework tables `sessions`, `cache`, `cache_locks`, added in L1; not among the 19 approved tables). Queue stays `sync`, no jobs table | [x] decided |
| File storage | Uploaded files (including temporary CSV files) only through the `Storage` facade and a configured disk. Production uses Laravel Cloud object storage. The S3 Flysystem package is added only with approval, in L4 | [x] decided |
| Password reset table | `password_reset_tokens` is not created; reset email delivery is outside the MVP and the forgot-password screen stays presentation only | [x] decided |
| Scoping mechanism | Explicit Eloquent query scopes (for example `forOrganization()`) plus policies. No hidden global scopes | [x] decided |
| Repo layout | Laravel app at the repository root; prototype pages in `resources/prototype/` | [x] settled in L0 |
| Asset strategy | Prototype assets live under `public/assets` | [x] settled in L0 |
| Mail driver | `log` (the default; no email is sent in the MVP) | [x] settled in L0 |
| Timezone | `Africa/Kampala` in application config | [x] settled in L0 |
| Batch uniqueness | Lot-consistent (plan D17): within an organization, one batch number of one medicine has one expiry date; the same lot with the same expiry may arrive again and is its own batch row; the same number on another medicine is allowed. Checked under a lock at receiving; **no unique index** (the `DATABASE_DESIGN.md` §47 candidate stays a candidate until real supplier data confirms it) | [x] decided |

**Still open (details in the Integration Plan, "Open items from L0"):**

- ~~Before L1: remove Breeze, Tailwind and Alpine~~ — done and merged.
- `npm audit` review (still open after the removal; do not run `npm audit fix` without approval), and the old prototype Playwright specs that cannot run.
- ~~Before L3: Cashier access to Reports and to prescriptions~~ — decided in L2 (D8): the Cashier has neither, as in `ROLE_PERMISSION_MATRIX.md` §29.
- **Before deployment (L21), a separate task:** `composer audit` reports security advisories on the locked packages; L4 upgraded nothing for them (see the plan, "Open items from L0", for the list).
- ~~Invalid UTF-8 (found in the L9 review, not fixed outside Purchases): bytes that are not valid UTF-8 in a text field caused a 500 (MySQL error 1366) on Suppliers, Categories and Medicines~~ — done (branch `fix/invalid-utf8`): `SupplierFieldRules`, `CategoryFieldRules` and `MedicineFieldRules` now run `mb_scrub($value, 'UTF-8')` on every text value before the `Text::` cleaners, as Customers, Users and Purchases do. The bad byte becomes `?`: a phone with one is still refused by its pattern, an email with one is saved with a `?` (as in Customers). The CSV importers were never affected: `CsvParser` refuses a file that is not valid UTF-8 before any row is read. Invalid bytes in list searches and filters give no server error on any list page. No new decision number.
- ~~Before L11: no screen or phase exists for stock adjustments and write-offs.~~ Decided in plan D18: L11 is split into L11A (read-only stock visibility) and L11B (Opening Stock, adjustments and write-offs: two buttons on Stock Details, Administrator only). See the L11A and L11B entries below.
- ~~Before L12: no screen or phase exists for SALE cancellation. (Draft purchase cancellation was built in L9, plan D16.)~~ Decided in plan D20 (decision 1): not built in L12; it becomes the separate phase **L12B** after L12 merges (see its entry).
- **Before deployment, needs a decision (found in L11B, plan D19):** there is no way to correct a batch's number, expiry date or cost once it is recorded, by receiving or by Record Opening Stock (only its quantity can be corrected, with an adjustment). A wrong expiry also blocks that lot: the lot rule compares every later delivery with every batch of the medicine in the organization, depleted ones included (`ReceivingFieldRules::otherLotExpiry`), so the correct expiry is refused from then on. A correction workflow (who may correct, what is kept as history, how it meets the lot rule and the ledger) needs a decision before deployment.

---

## 3. Pre-work (no feature code)

- [ ] Docs from the latest corrected set are in `docs/`
- [ ] `AGENTS.md` and `CLAUDE.md` are at the repository root
- [ ] Laravel skeleton exists and boots
- [ ] `php artisan boost:install` has been run (Boost block present in `CLAUDE.md`)
- [ ] `.env.example` documents every configuration name; `.env` is not committed
- [ ] Pint and Pest run successfully on the empty project
- [ ] Git branch strategy agreed (for example `main` plus one branch per phase)

---

## 4. Frontend inventory (read-only, no code changes)

The prototype has very few HTML files; most of the UI is rendered by JavaScript modules from mock data. Before converting anything, have Claude Code produce a written map:

- which JS module renders which page or section
- the mock data shapes each module expects
- where role-based gating happens in JavaScript
- which `localStorage` keys exist
- where print and receipt layouts live
- which markup is shared (shell, tables, modals, toasts) versus page-specific

**Done when:** you hold a module-to-Blade-view map you agree with. Every later conversion uses it.

- [ ] Inventory complete and reviewed

---

## 5. Phases

### L0 — Laravel foundation and frontend preservation
**Goal:** a styled, running Laravel app that looks exactly like the prototype shell.
- Move existing assets into the agreed Laravel structure without duplicating them
- Preserve Bootstrap 5, custom CSS, Lucide, vanilla JS behaviour
- No starter kits and no new frontend frameworks
- Configure timezone, mail driver, Pint, Pest, Playwright

**Done when:** a placeholder page renders with the prototype styling; `php artisan test` and the Playwright smoke test pass.
- [x] L0 complete (merged)

### Task before L1 — Remove Breeze, Tailwind and Alpine
A separate approved task, not a phase. Remove the Breeze starter code, its tests, Tailwind and Alpine. They depend on the default users table that L1 removes, so this is finished first. No other framework is added.
- [x] Breeze, Tailwind and Alpine removed (merged)

### L1 — Organization and branch foundation
**Goal:** the organization tables, the MySQL 8.4 switch and the clean seed that later phases build on.
- Migrations, models and factories for `organizations`, `branches` and `system_settings` (created now because the organization and its settings row are created together and `system_settings` depends only on `organizations`)
- A local/testing-only setup seeder: `JOCINA Pharmacy`, its `system_settings` row and `Main Branch`, nothing else. It refuses to run in production
- Switch to MySQL 8.4 with `pharmacare` and `pharmacare_test`; tests refuse to run against the development database
- `SESSION_DRIVER=database` and `CACHE_STORE=database`, with the `sessions`, `cache` and `cache_locks` migrations
- Remove the default Laravel users migration (it creates `users`, `password_reset_tokens` and `sessions`, sorts before `organizations` and has no organization, branch or role columns); `users` is created in L2
- Scoping foundation: explicit query scopes such as `forOrganization()` (see section 2)

**Done when:** clean migrate on `pharmacare_test` succeeds, foreign keys verified, the seeded organization, settings row and Main Branch inspected (and nothing else seeded), the seeder refuses production, tests pass.
- [x] L1 complete

### L2 — Authentication and authorization
**Goal:** each role logs in and lands on the right place.
- Migrations for `roles` and `users` (§52 order). Seed the three roles in every environment; seed one fake `.test` user per role in local/testing only, attached to Main Branch, with passwords from `.env` or generated
- Login, logout, forgot-password page (presentation only; no reset email, no `password_reset_tokens`)
- Block inactive users; regenerate the session on login
- Role middleware and gates; branch resolution (Administrator may switch among active branches, stored server-side and validated; Pharmacist and Cashier use their assigned branch)
- Redirect to the single `/dashboard` route; controller renders per role
- Placeholder dashboard inside the real shell: frame from the prototype, **empty values only**, no fake totals
- Rate-limit login and password endpoints
- Consistent 403/404/419/500 pages

**Tests:** correct and incorrect login; inactive user blocked; session regenerated; each role redirected correctly; Cashier opening `/users` gets 403; logout works; login rate-limited; Administrator branch switch rejects a branch outside the organization.

**Done when:** all of the above pass and each role sees only its own sidebar.
- [x] L2 complete

L2 notes: the shared shell (layout, sidebar, topbar, footer, toast partial) was started here, so L3 extends it and adds the table, form, pagination and modal components. The `/users` 403 test used a test-only route and must be repeated on the real route in L8. Decisions are in plan D8.

### L3 — Shared Blade shell
**Goal:** every page extends one layout.
- `resources/views/layouts/app.blade.php` plus `partials/` (sidebar, topbar, footer, toast, breadcrumbs)
- Role-aware sidebar with correct active states on nested routes
- Footer: `Developed with love [Lucide Heart] by BaCorn Tech`
- Top-right toasts; success toast only after the backend operation succeeds
- Reusable table, form, pagination and modal components
- The shared toast partial reads the `toast` session flash and calls the existing `showToast()`
- The shared mechanism that reopens a modal after failed validation
- Pest tests for both of the above

**Done when:** no view duplicates the shell; Playwright confirms navigation per role; toast and modal-reopen tests pass.
- [x] L3 complete

L3 notes: shared components, the form-modal mechanism and the preview page are described in plan decision D9. Views are organised by feature, not by role; `resources/views/admin/` was deleted.

### L3B — Branch management
Added after L3 without renumbering other phases. `Administration → Branches` at `/branches`, Administrator only, enforced server-side. List, search, status filter, view, add, edit, activate/deactivate and main-branch transfer, in modals as the prototype does (`FRONTEND_INVENTORY.md` section 1.3, no mock values).
- There is always exactly one main branch; the main branch, or a branch with active assigned staff, cannot be deactivated
- Field rules: name required max 150; code required, upper case, max 20, unique within the organization; phone optional max 30 (prototype pattern); email optional, lower case, max 150; address required max 500
- Never delete a branch; never rewrite the branch on existing transactions

**Tests:** Administrator-only access (Pharmacist and Cashier get 403); code uniqueness per organization; field rules; exactly one main branch after a transfer; both deactivation guards; another organization's branch returns 404; success toast only after save; a failed modal reopens with errors and old input.

**Done when:** the Administrator manages branches through `/branches` and all tests pass.
- [x] L3B complete

### L4 — Categories
Categories CRUD, deactivate-not-delete where history exists, organization-scoped. Also builds the shared CSV import mechanism (parser, preview, confirm, headers-only template) per the CSV Import Contract in `AGENTS.md` section 67; later phases reuse it. This is the first phase that uploads a file: the files go only through the `Storage` facade and a configured private disk, and the S3 Flysystem package for Laravel Cloud object storage is added only with approval here.
**Done when:** CRUD, validation, authorization, scoping and shared CSV import tests pass.
- [x] L4 complete.

### L5 — Medicines
Catalog only. **No** batch number, expiry, stock or cost on `medicines`. A duplicate is the same name, strength and dosage form (case and accents ignored) within the organization; validation only, no unique index (a lock inside the save keeps two requests from both succeeding, plan D12). CSV import reuses the L4 mechanism. No delete: a medicine is deactivated (D12).
**Changes L5 made to Categories:** the Medicines column and the Medicine Count show the real count (every status), Category Details lists the first four medicine names with "+N more" and the empty notice, and View Medicines opens the Medicines list. The Add and Edit Medicine category select lists Active categories only (the current category stays selectable on edit), CSV `category_name` resolves to an Active category (never created), and the Cashier has the contextual category filter on Medicines.
**Stock is not tracked until L10/L11, so L5 shows dashes (never 0 or "Out of Stock"). What later phases must change:**
- ~~**L10:** fill the "Batch / Expiry Context" table on Medicine Details (first 4 batches), "Number of Batches" and "Nearest Valid Expiry".~~ Done in L10 (plan D17): the active branch's batches, the ones with stock first by nearest expiry, then the depleted ones; the status reads "Safe" rather than "In Stock".
- ~~**L11:** fill the Current Stock and Stock Status columns, "Current Saleable Stock" and "Stock Status" on Medicine Details, the Low Stock and Out of Stock cards; enable the disabled Stock Status filter (`#medicineStockFilter`); turn the View Stock buttons (`data-unavailable="Current Stock"`) into links to `/stock`.~~ Done in L11A (plan D18), all from `App\Support\CurrentStock` for the active branch; every View Stock button opens Stock Details (`/stock/{medicine}`).
- ~~**L12:** the POS must refuse an Inactive medicine.~~ Done in L12 (plan D20): the POS lists Active medicines only, and the checkout refuses a medicine that became inactive on its locked row.
- ~~**L15:** fill the Expiring Batches card.~~ Moved to L11A and done (plan D18): it counts the branch's batches with stock that are Expiring Soon, the same figure as the Current Stock card.
**Done when:** CRUD plus search and filters work; price changes never touch history; tests pass.
- [x] L5 complete

### L6 — Suppliers
Suppliers at `/suppliers`: list, search, filter, Details, Add, Edit (all modals on the list) and status-based deactivation. Administrator: everything, including CSV import and the template; Pharmacist: look only; Cashier: 403. **No delete** (a supplier is retired by deactivation, plan D13). CSV import reuses the L4 mechanism with one class and one config line. A duplicate is the same name (case and accents ignored, inactive included), checked under a lock on the organization row (D13).
**Purchase history does not exist until purchases do.** The Details modal shows only the prototype's notice. What later phases must change:
- **L9 (done, plan D16):** the notice was replaced by the working branch's purchase history (Total Purchases and Last Purchase Date from Received purchases only, and the newest 10 purchases of every status). There is no Purchase Count in the list. The purchase form lists Active suppliers plus the purchase's current supplier when editing. Purchases refer to a supplier with a restrictive foreign key; a supplier with history is deactivated, never deleted.
- **L10 (done):** `medicine_batches.supplier_id` is copied from the purchase (it will feed the Supplier line of the L11 batch details); nothing changed on the Suppliers page, and a received purchase now counts in the supplier history with no change to its query.
- ~~**L16:** the Add Supplier dashboard shortcut already links to the list.~~ Done: unchanged in L16 (D25).
- [x] L6 complete

### L7 — Customers
Customers at `/customers` as **full pages** (list, Add, Edit, details), as the frozen screen has them. All three roles list, search, filter, view, add, edit and import (the Cashier writes customers here); only the Administrator activates and deactivates. **No delete** (a customer is retired by deactivation, plan D14) and **no uniqueness rule**: two customers may share a name, phone or email. Walk-in sales use `customer_id = NULL`; never create a fake walk-in customer row. CSV import reuses the L4 mechanism (one class, one config line); there is no status column and imported customers are Active. **Notes are for the Administrator and the Pharmacist only**: the Cashier's forms, details page and CSV have no Notes (a deliberate difference from the frozen details page, D14), and neither does the Cashier see Prescription History.
**Sales and prescriptions do not exist until L12-L14, so L7 shows a dash for every figure that comes from them (never 0 or UGX 0). What later phases must change:**
- ~~**L12 (POS and Sales):**~~ Done in L12 (plan D20), as listed below, through `App\Support\CustomerSalesSummary` and `SalePolicy::limitToVisible()`. A deliberate addition: the customer's Sales History table is paged at 10 (the frozen table lists every sale). View Sale of another branch's sale (the Administrator's organization-wide view) opens the "belongs to another branch, switch branch" page.
  - Fill the **Purchases** column (count and total spent under it) and **Last Purchase** (sale reference and date) in the list (`customers/index.blade.php`), the three summary cards (Completed Purchases, Total Spent, Last Purchase) and the record counter beside the **Sales History** heading on the details page (`customers/show.blade.php`). Replace the Sales History empty row with the sales table (Sale Reference, Date / Time, Total, Receipt, View Sale), newest first.
  - Add the **"Sales" row button** on the list, shown only for a customer that has sales visible to the user (it opens the details page).
  - **Only Completed sales count** towards the purchase count, total spent and last purchase; the Sales History table lists the sales the role may see.
  - **Visibility, as the prototype (`customers.js` `canViewSale`):** the Administrator sees every sale of the organization; the Pharmacist sees the sales of the active branch; the Cashier sees only the sales of the active branch that the Cashier made. These rules also decide the purchase count, the total spent and the last purchase, so the figures differ by role.
  - **The POS offers only Active customers** (Walk-in is `customer_id = NULL`), and checkout re-checks that the chosen customer is still Active ("The selected customer is no longer active. Choose an active customer or use Walk-in Customer.").
  - `sales.customer_id` refers to `customers` with a **restrictive foreign key** (a customer with history is deactivated, never deleted).
- ~~**L13 (Receipts):** the Receipt column of the Sales History table shows the receipt number as a link for a Completed sale and a dash otherwise.~~ Done in L13 (plan D22).
- ~~**L14 (Prescriptions):** fill the **Prescription History** table (reference, date, prescriber, status) on the details page for the Administrator and the Pharmacist, with the prototype's empty text kept for none. **The Cashier never sees prescription history on this page** (the section is not rendered). `prescriptions.customer_id` refers to `customers` with a restrictive foreign key. The prescription and POS forms keep an inactive customer as the "current" option while editing (FRONTEND_INVENTORY.md question 16, decide then).~~ Done in L14 (plan D23): the Administrator sees the customer's prescriptions of the whole organization, the Pharmacist those of the active branch, 10 per page newest first, the reference links to the prescription; the Edit Prescription form keeps an inactive customer as "(Inactive — current link)"; dispensing refuses an inactive customer with the frozen text.
- **L8, L18, L19:** reuse `App\Support\PhoneRules` for the Phone B check (Users, Profile, System Settings).
- [x] L7 complete

### L8 — Users and Staff
Administrator-only. Branch assignment, role assignment, deactivation, password handling. Protect the last active Administrator from deactivation or demotion. Reassigning a user never rewrites historical records.

**Built in L8 (plan D15):** `/users` with Details, Add and Edit as modals, activate/deactivate, search, Role, Branch and Status filters, 6 per page; `UserService` (locks: branches, then Administrators, then the target), `UserFieldRules`, `UserPolicy`; sessions and the remember token end on deactivation and on an Administrator's password reset. No delete, no CSV import, no migration.

**What later phases must respect:**
- **L9-L14 (purchases, batches, movements, sales, receipts, prescriptions):** every foreign key to `users` (`created_by`, `received_by`, `user_id`) is **restrictive**; a user is deactivated, never deleted. The branch of a purchase, batch, movement, sale, receipt or prescription comes from **the record**, never from the user's current branch, so reassigning or demoting a user rewrites nothing. A POS or receiving screen refuses an inactive user through the existing `EnsureUserIsActive`.
- **L18 (Profile):** your own password is changed there, **with the current password** (the Users screen refuses it); reuse `PhoneRules`, `UserFieldRules::passwordError` (same password rules) and the same username and email rules; a user can never change their own role; on a password change consider ending the user's other sessions (D15 item 8 does it for an Administrator's reset only).
- **L21 (hardening):** at `/login` a null character in the password returns a 500 for an unknown identity and the normal redirect for a known one (`Hash::make` throws only on the unknown path), which reveals which accounts exist; fix without changing the generic error. Also the known array-identity 500 (D14).
- [x] L8 complete

### L9 — Purchases
- Header plus items; statuses Draft / Received / Cancelled
- Purchase branch is immutable after creation
- `purchase_items.unit_cost` is a snapshot
- Introduce `ReferenceNumberService` (`PUR-YYYY-NNNNNN`): unique per organization, one sequence per organization, type and year, safe under concurrency, no counter table

**Built in L9 (plan D16):** `Procurement → Purchases` at `/purchases` as full pages in the ACTIVE branch (list 8 per page with search, Status, Supplier and From/To date filters and a Previous/Next pager; details; New Purchase; Edit Draft; Cancel Draft). Administrator: everything; Pharmacist: list and details; Cashier: 403. A purchase of another branch is a 404 (an Administrator is told it belongs to another branch, with no data). `PurchaseService` saves the header and all items in ONE transaction under one fixed lock order; the reference number comes from `ReferenceNumberService` under that lock; totals are exact integer cents; a one-time save token stops a double submit; an edit that is stale is refused; cancel is one-way and never a delete. Receiving columns exist but L9 never fills them. The Supplier Details modal shows the working branch's purchase history. `scripts/concurrency-check.php` proves the locks with real parallel processes on `pharmacare_test`.

**The lock order (every purchase save, and L10 receiving):** (1) the branch row(s): `Branch::lockAllOf()` FOR UPDATE for a create, the one branch row FOR SHARE for an edit, cancel or receive; (2) the acting user FOR SHARE (must still be an active Administrator or Pharmacist as the action requires); (3) the ORGANIZATION row FOR SHARE; (4) the purchase row FOR UPDATE; (5) the supplier row FOR SHARE; (6) the medicine rows FOR SHARE in id order; only then any insert. The first statement is a locking read, and no plain SELECT comes before the purchase row is locked (under REPEATABLE READ the snapshot is taken at the first plain SELECT).
**Correction made in L9:** an earlier draft of the L10 rule went branch, purchase, supplier, medicines, then inserted batches. That can deadlock: a batch insert (`medicine_batches.organization_id`) takes a shared lock on the organization row while receiving already holds the supplier row, and `SupplierService` holds the organization row FOR UPDATE while it waits for that supplier row. The organization row therefore always comes BEFORE the supplier and medicine rows.

**What later phases must respect:**
- ~~**L10 (receiving):** follow the lock order above; check under the lock that the branch is Active and the purchase is still a Draft, use the purchase's own branch, decide inactive supplier / medicine, turn the receive and View Batches buttons into real pages, fill the Batches column and Received By, load the items fresh and never trust posted item ids.~~ Done in L10 (plan D17). The open point is decided: an inactive medicine refuses the whole receive, an inactive supplier does not block it.
- **L11:** the `PURCHASE_RECEIPT` movements carry the purchase reference; nothing else changes in Purchases.
- ~~**L15 (alerts):** a "Go to Purchases" button links to `purchases.index` (Administrator only, as the frozen screen has it); L9 adds no alert.~~ Done in L15 (plan D24).
- ~~**L16 (dashboard):** the Administrator's "Recent Purchases" and the Pharmacist's "Recent Receiving" panels come from the same query as the Purchases list (active branch, newest purchase date first), never a separate total; their "View ..." links already go to `purchases.index`.~~ **Replaced by D25 decision 5:** both panels show the branch's 3 **Received** purchases with the newest `received_at` first (then id), as the frozen panel does, through the Purchases list's own scopes and status (`DashboardData::recentReceivedPurchases()`, one method for both); the "View ..." links still go to `purchases.index`.
- **L17B (reports, plan D26):** a Purchase Report uses `purchases.total_amount` of RECEIVED purchases for money (as Supplier History does), branch-scoped, with `All Branches` only as a reporting scope. ~~Whether the Pharmacist sees it is still FRONTEND_INVENTORY question 4.~~ Answered by D26 decision 1: the Pharmacist sees the Purchases Report for its branch.
- **L12-L14:** `ReferenceNumberService` needs one new `ReferenceType` case each. It does not lock: the caller must hold a lock that serializes it. ~~Taking the all-branches lock serializes every checkout of the organization, so L12 may prefer to retry on the unique-index violation instead (in a NEW transaction), and must then run `scripts/concurrency-check.php` again.~~ Decided in L12 (plan D20 decision 3): `Sale` and `Receipt` were added; the checkout holds the ORGANIZATION row FOR UPDATE (not the branch rows), so checkouts of one organization run one after the other; there is no retry of our own on a unique violation (the unique indexes are the safety net). L14 adds `Prescription`.

**Done when:** purchases create and cancel correctly, references stay unique under concurrent creation, tests pass.
- [x] L9 complete

### L10 — Receiving and Batches
- Receiving creates `medicine_batches` and `PURCHASE_RECEIPT` stock movements **atomically**
- Duplicate receiving is blocked; branch comes from the purchase
- Batch details appear contextually (medicine details, stock, purchases, expiry alerts), not as a sidebar item
- Fill the placeholders L5 left on Medicine Details (the batch table, Number of Batches, Nearest Valid Expiry); see the L5 entry

**Done when:** received purchase ⇒ batches + movements; second receive attempt fails; tests pass.

**Built in L10 (plan D17):** `/purchases/{purchase}/receive` (Administrator and Pharmacist, active branch only, Draft only) as the frozen full page: one card per item, batch rows, Add Batch, the running total, the frozen confirm dialog. `PurchaseService::receive()` creates one `medicine_batches` row and one `PURCHASE_RECEIPT` / `IN` movement per batch row, sets `quantity_received`, `received_by`, `received_at` and the status Received, in ONE transaction. Rules: batch number required (max 100, unique per item ignoring case), whole quantities that total exactly the ordered quantity, expiry after today (Africa/Kampala; no default) and not after 2099, manufacture date optional, from 2000 and not after today; at most 20 batches per item and 200 per receive; the posted items must be exactly the Draft's items (else stale); a one-time save token. Lot rule: a batch number already received for the medicine in the organization with another expiry is refused. An inactive medicine refuses the receive; an inactive supplier does not. `purchase_items.batch_number`, `manufacture_date` and `expiry_date` stay NULL. Purchase details: Batches column, View Batches modal, Received By. Medicine Details: the batch table, Number of Batches, Nearest Valid Expiry. The Pharmacist's Receive Stock shortcut opens the purchase list. Not built: partial receiving, returns, editing or deleting a batch or a movement, the Batch Details modal (`batch-details.js`, it belongs to L11 Stock Details), CSV import of batches.

**The receiving lock order:** (1) the purchase's branch row FOR SHARE (first statement); (2) the acting user FOR SHARE (active, same role; a Pharmacist still assigned to the purchase's branch); (3) the organization row FOR SHARE; (4) the purchase row FOR UPDATE; (5) its items FOR UPDATE; (6) the supplier row FOR SHARE; (7) the medicine rows FOR UPDATE in id order; then the first plain read (the lot check), then the inserts. Every parent row the writes touch is already locked. FOR UPDATE on the medicines makes two receives of one medicine run one after the other, so the lot check cannot be passed twice. `scripts/concurrency-check.php` rounds G-K prove it.

**What later phases must respect:**
- **L11 (current stock, ledger, adjustments):** ~~current stock for a medicine in a branch is the sum of `quantity_remaining` of its batches with `expiry_date >= today` (organization, branch, medicine), read through the `(organization_id, branch_id, medicine_id, expiry_date)` index, never cached and never stored. Movements are append-only (`StockMovement` refuses Eloquent updates and deletes; no query-builder update or delete may be written either). Add the ledger indexes (for example `organization_id, branch_id, occurred_at`, `movement_type`, `reference_number`) with the ledger queries. The Batch Details modal (`batch-details.js`) and the Supplier line of a batch belong to Stock Details.~~ Done in L11A (plan D18). Still for L11B: add each new `MovementType` case with its workflow; an adjustment or write-off locks branch (S), user (S), the organization row (**FOR UPDATE**, changed by D18 item 7), the medicine rows FOR UPDATE in id order, then the batch rows FOR UPDATE in id order, re-checks the balance and writes its movement in the same transaction. ~~**Suggestion only, not a rule:** Opening Stock could be an `ADJUSTMENT_IN` that creates a batch whose `purchase_item_id` and `supplier_id` are NULL (the columns allow it). Where stock adjustments and write-offs live is still undecided (section 2).~~ Decided in D18 (items 2 to 5): see the L11B entry.
- ~~**L12 (FEFO):** the medicine rows are locked BEFORE any batch row, in id order (a FEFO locking read takes next-key locks on the batch index; a receive inserting into that range while holding the medicine row would otherwise close a circle with a checkout that holds batch locks and then needs the medicine row for its `sale_items` insert). The `expiry_date >= today` filter sits INSIDE the locked FEFO query. Run `scripts/concurrency-check.php` again with checkouts against receives.~~ Done in L12 (plan D20); round U of the concurrency check runs checkouts against receives of the same medicine.
- ~~**L15 (alerts):** use `App\Enums\ExpiryStatus` and `App\Support\ExpiryWarning` (system_settings.expiry_warning_days, today in Africa/Kampala); alerts are branch-aware and count batches with `quantity_remaining > 0`, as the frozen screen does.~~ Done in L15 (plan D24), through `CurrentStock` (which reads `ExpiryWarning` once per request).
- ~~**L16 (dashboard):** the frozen "Recent Receiving" panel orders received purchases by `received_at` (falling back to the purchase date), while D16 says it uses the Purchases list query (newest purchase date first). Decide which in L16; do not create a separate total.~~ Decided in L16 (D25 decision 5): newest `received_at` first. `PurchaseService::receive()` is the only way to Received and always sets `received_at`, so no fallback is needed in the order (the time shown falls back to the purchase date only defensively).
- [x] L10 complete

### L11 — Stock Movements and Current Stock (split into L11A and L11B, plan D18)
The decision asked for here (where adjustments and write-offs live, and which roles) is made in plan D18.

### L11A — Current Stock and the Stock Movements ledger (read-only)
- Current stock derived from valid batches per branch, never stored, never cached, no stock column anywhere
- Fill the placeholders L5 left on Medicines (see the L5 entry)
- Movement ledger view (Administrator and Pharmacist; the Cashier has no page) and its indexes
- Expiry and depleted state are derived; no stored batch status

**Built in L11A (plan D18):** `App\Support\CurrentStock` is the ONE place of the stock rule (active branch, one "today" in Africa/Kampala read once per request and bound into every query): saleable stock (batches with `expiry_date >= today`), physical stock, batch count, nearest valid expiry, Stock Status (`reorder_level` only; `default_low_stock_threshold` is unused) and Expiry Risk, all in SQL through the forced `(organization_id, branch_id, medicine_id, expiry_date)` index, so filters, counts and pagination agree. `/stock` (`stock.index`, every role; 5 cards, search, Category, Stock Status, Expiry State, 5 per page, Previous/Next, inactive medicines listed, one empty row), `/stock/{medicine}` (`stock.show`, every role; Batch Visibility 10 per page in the frozen order with id as tie-break, the Stock Summary over every batch, the expired-units note, a server-rendered Batch Details modal per row; the Cashier gets no Quantity Received, Received Date, Manufacture Date, Supplier, Purchase Reference or Purchase Cost, absent from the HTML: `MedicineBatchPolicy::viewReceivingDetails`), `/stock-movements` (`stock-movements.index`, `role:ADMIN,PHARMACIST`; 4 cards, search over medicine, generic name, batch, reference and user, Direction, Movement Type (types present), Medicine, Performed By (users with a movement in the branch), Today / Last 7 / Last 30 Days / Custom Range with From and To, newest first then id, 10 per page with numbered pages, the frozen empty states, a server-rendered Movement Details modal per row with View Batch and View Medicine; Reference Type in the modal for the Administrator only, a display difference, not a permission; the table shows it to both roles as frozen). Medicines list and Medicine Details show the same figures (the Expiring Batches card moved here from L15). New migration: `stock_movements_ledger_index (organization_id, branch_id, occurred_at)` and `stock_movements_type_index (organization_id, branch_id, movement_type)`; no `reference_number` index (the ledger searches it with `LIKE '%…%'`). The indexes change no lock of the L10 receive (inserts only, no locking read on the table, no unique index): `scripts/concurrency-check.php` rounds A-K still give 0 retries. Nothing in L11A writes a batch, a movement or a quantity.

**What later phases must respect:**
- **L11B:** see its entry. Every figure shown after a write comes from `CurrentStock`; the movement types are added to `MovementType` with their frozen labels and badges (`label()`, `badgeClass()`), so the ledger needs no change.
- ~~**L12 (FEFO):** use the same "saleable" rule as `CurrentStock` (`quantity_remaining > 0`, `expiry_date >= today`, plus the medicine Active) INSIDE the locked FEFO query, with "today" read once per checkout in Africa/Kampala and bound as a value (never `CURDATE()`: the MySQL session time zone is not Kampala). After a sale, Current Stock equals the old figure minus the quantity sold. A `SALE` movement gets `MovementType::Sale` with the frozen label "Sale" and the `info` badge.~~ Done in L12 (plan D20); `StockConsistencyTest` checks every stock page and the ledger after a checkout.
- ~~**L15 (alerts):** Low Stock alerts use `CurrentStock::whereStatus()` (Active medicines, Low Stock or Out of Stock); Expiry alerts use `ExpiryStatus` on batches with stock. Both must equal the `CurrentStock::summary()` figures; never a second formula.~~ Done in L15 (plan D24): `CurrentStock::lowStockAlerts()` / `expiryAlerts()`; `AlertFiguresTest` proves the cards equal the lists and the Current Stock and Medicines cards.
- ~~**L16 (dashboard):** stock figures and alert counts come from `CurrentStock::summary()`, never a separate total.~~ Done in L16 (D25): `summary()` runs once per dashboard request.
- **Known UI choices to keep:** Stock Details is titled "Current Stock" (frozen); the Current Stock empty row and the Stock Details batch pagination are approved additions (D18).
- **Outdated since L11B (plan D19):** "no locking read on the table" above (and in plan D18 item 11 and the L11A ledger-index migration comment, left as written): the L11B ADJ guard reads the new `ADJ-` number FOR SHARE through `(organization_id, reference_number)`. It blocks nobody, because every writer of `stock_movements` locks the organization row before inserting and the adjustment holds it FOR UPDATE.

**Done when:** every page shows the same figure for the same medicine and branch; another branch or organization never appears; the Cashier gets 403 on the ledger; tests pass.
- [x] L11A complete

### L11B — Opening Stock, adjustments and write-offs
**Decided in plan D18 (items 2 to 7), built here:**
- **Where:** two buttons on Stock Details for the active branch, **Record Opening Stock** and **Adjust / Write Off**, each opening a modal. The ledger stays view-only. (A deliberate addition: the frozen prototype has no adjustment UI.)
- **Roles:** only the Administrator records Opening Stock, Adjustment In, Adjustment Out, Expired and Damaged in the MVP.
- **Reasons and limits (no approval step):** Adjustment In and Out need a reason from a fixed list (Count Correction, Other) and a note. Expired only on an expired batch, up to its remaining quantity (the full remaining quantity by default), optional note. Damaged on any batch with stock, up to its remaining quantity, note required. Adjustment In on an existing batch only up to its `quantity_received`. Every action has a confirm step. The reason and note go into `stock_movements.notes` ("Notes / Reason").
- **Opening Stock:** an `ADJUSTMENT_IN` movement with the reason "Opening Stock" that creates a new batch with `purchase_item_id` and `supplier_id` NULL, using the receiving rules (batch number, expiry required with no default, optional manufacture date, the lot rule) and a required unit cost greater than 0.
- **References:** `ADJ-<year>-<6 digits>`, one per adjustment action, `reference_type` = `Adjustment`, through `ReferenceNumberService` (a new `ReferenceType::Adjustment` case reading `stock_movements.reference_number`; add an `(organization_id, reference_number)` index with that query if its EXPLAIN needs one).
- **The lock order (changed by D18 item 7):** branch FOR SHARE (first statement), acting user FOR SHARE (an active Administrator), the **organization row FOR UPDATE** (not FOR SHARE: `stock_movements.reference_number` has no unique index, so this is what stops two adjustments taking the same ADJ number), the medicine rows FOR UPDATE in id order, the batch rows FOR UPDATE in id order, re-check the balance (never below 0; Adjustment In never above `quantity_received`) and the batch's branch and expiry, then the reference number, then the inserts and the `quantity_remaining` change, in one transaction. A purchase save or a receive waits at the organization row holding only shared branch and user locks, so no circle can form; L11B must prove it with new rounds in `scripts/concurrency-check.php` (adjustments against each other, against receives, purchase saves and medicine saves).

**Built in L11B (plan D19):** `App\Services\StockAdjustmentService` (one transaction per action; `adjust()` and `recordOpeningStock()`), `App\Support\StockAdjustmentFieldRules` (the one place of the rules, messages and the notes format), `StockAdjustmentToken`, `StockAdjustmentController` with `StoreStockAdjustmentRequest` / `StoreOpeningStockRequest`, `MedicineBatchPolicy::adjust` (Administrator only), routes `stock.adjustments.store` and `stock.opening-stock.store` (`POST /stock/{medicine}/adjustments|opening-stock`, `role:ADMIN` before the lookup), the two modals `inventory/stock/_adjust-modal` and `_opening-stock-modal` (shared modal components; `x-form.select` gained an opt-in `option-data` prop) and `stock-adjustment.js` (batch options per type, Reason only for In / Out, the Expired quantity filled in, the confirm step through the shared dialog). `MovementType` has the four new cases with the frozen labels, badges and one direction each; `ReferenceType::Adjustment`; new index `stock_movements_reference_index (organization_id, reference_number)` (not unique). Rules: Adjustment In on any batch of the medicine in the branch (an expired one too) up to `quantity_received`; Out and Damaged up to `quantity_remaining`; Expired only on a batch whose expiry is before today (Kampala), up to `quantity_remaining`; reason (Count Correction / Other) and note for In and Out, note for Damaged, optional for Expired, at most 1000 characters; Opening Stock with receiving's batch number and date rules, the lot rule and a unit cost above 0; an Inactive medicine refuses Opening Stock and Adjustment In (Stock Details warns; the button is disabled) and allows the three outgoing types; a balance that changed since the page was loaded is refused with the current quantity; the branch shown is compared with the working branch. `ActingUser::lock` and `ReceivingFieldRules::batchFieldErrors` / `otherLotExpiry` / `quantity` were extracted unchanged so receiving and adjustments share them. `scripts/concurrency-check.php` rounds L-Q: 0 retries.

**The adjustment lock order (as built):** (1) the active branch row FOR SHARE (first statement, must be Active); (2) the acting user FOR SHARE (`ActingUser`: still an active Administrator); (3) the organization row FOR UPDATE; (4) the medicine row FOR UPDATE; (5) the batch row FOR UPDATE (not for Opening Stock); then the first plain reads (lot check, highest `ADJ-` number), the locking-read guard of the new number, then the inserts and the batch update. Every parent row the writes touch is locked before. Receives and purchase saves wait at the organization row holding only shared branch and user locks; MedicineService and SupplierService wait at their first statement; BranchService and UserService take all branch rows first.

**What later phases must respect:**
- **L12 (POS, FEFO):** ~~a checkout takes the organization row FOR SHARE (branch S, user S, organization S, medicines FOR UPDATE in id order, batches FOR UPDATE)~~ **changed by plan D20 decision 3: the checkout takes the organization row FOR UPDATE** (branch S, user S, organization X, customer S, medicines FOR UPDATE in id order, batches FOR UPDATE), so adjustments and checkouts of one organization run one after the other; keep the organization row before any medicine or batch row. **Every writer of `stock_movements` locks the organization row before inserting** (the ADJ guard's gap lock relies on it). FEFO uses `CurrentStock`'s saleable rule inside the locked query; a written-off batch has 0 left and drops out by itself. Reconciliation per batch (L20): receipt or Opening Stock + Adjustment In - Adjustment Out - Expired - Damaged - Sale = `quantity_remaining`. `stock_movements.reference_number` has no unique index, so a sale's number is kept unique on `sales` (its own unique index), never by the movements. Run `scripts/concurrency-check.php` with checkouts against adjustments.
- ~~**L15 (alerts):** an expired batch that was written off has 0 left and leaves the expiry alerts; low-stock and expiry counts still come from `CurrentStock` and `ExpiryStatus`, never a second formula. An alert may link to Stock Details, where the Administrator writes it off.~~ Done in L15 (plan D24): `ExpiryAlertsTest` writes a batch off and sees it leave; expiry rows have a Stock button (a deliberate addition).
- **L17B (reports, plan D26):** a Stock Movement / adjustment report reads the type, direction, quantity, user, date and branch from columns, and the reason from the fixed notes prefix: `Count Correction`, `Other` or `Opening Stock` before the first `": "` of an `ADJUSTMENT_IN` / `ADJUSTMENT_OUT` note (written only by `StockAdjustmentFieldRules::notesFor()` / `openingStockNotes()`; DATABASE_DESIGN.md section 20). Opening Stock = `ADJUSTMENT_IN` whose notes start with "Opening Stock" (its batch has no purchase item). The value of a write-off is quantity x the batch's `purchase_cost`, in exact cents (`Money`) (no write-off value in L17: D26 decision 6 keeps the frozen movement columns; the rule stays here for a later approved report). `All Branches` is a reporting scope only.
- **Open before deployment:** correcting a batch's number, expiry or cost (see "Still open" at the top of this file).

**Done when:** no negative balance is possible; every change writes exactly one movement; another branch's stock cannot be touched; the concurrency rounds give 0 retries; tests pass.
- [x] L11B complete

### L12 — POS, Sales and FEFO
~~**Decide before starting:** whether to build sale cancellation. No screen or phase exists for it yet (Draft purchase cancellation exists since L9).~~ Decided in plan D20: cancellation is the separate phase L12B (below).
The POS must refuse an Inactive medicine (L5 deactivation says it is "no longer available for new sales").
Dedicated services: `FefoAllocationService`, `SaleCheckoutService`. Checkout flow:
validate cart, branch, medicine status and stock → FEFO allocation → lock batch rows → create sale, sale items, `sale_item_batches` → decrement batches → create `SALE` movements → create receipt → commit.
Use `DB::transaction()`, `lockForUpdate()` and re-check quantity. The `expiry_date >= today` filter sits **inside the locked query**.

**Mandatory tests:** cross-branch stock cannot be consumed; expired stock cannot be sold; a batch expiring today is saleable and one that expired yesterday is not; a batch expiring between cart and checkout is excluded; FEFO ordering; one sale spans multiple batches; allocations sum to sale item quantity; double submission never double-decrements; no negative balances; sale price snapshot preserved.

**Done when:** all mandatory tests pass against the real database engine.

**Built in L12 (plan D20):** tables `sales`, `sale_items`, `sale_item_batches`, `receipts` (no `prescription_id` until L14; no discount column; restrictive keys; unique SAL and RCP numbers per organization and unique `receipts.sale_id`); models that refuse Eloquent updates and deletes; `MovementType::Sale`; `ReferenceType::Sale` / `Receipt` (`SAL-` / `RCP-<year>-<6 digits>`). `/pos` (`pos.index`, POST `pos.checkout`, every role, the ACTIVE branch): the server-rendered catalog of Active medicines with the branch's saleable units (`CurrentStock`), filtered by `pos.js` (at most 60 matching tiles shown, a deliberate addition), the cart in page memory, Cash or Mobile Money, the frozen confirm dialogs; Complete Sale posts ONE normal form (medicine ids and quantities, the shown total for comparison) and the answer is Sale Details with "Sale completed and receipt generated." `App\Services\SaleCheckoutService` + `FefoAllocationService` do the whole sale in one transaction (lock order below); `App\Support\SaleFieldRules` (50 lines, 10,000 per line, duplicates refused, a line priced 0 refused, Cash at least the total and at most UGX 1,000,000 above it, a changed price refuses the sale with the new total), `SaleCheckoutToken` (double submit), a branch switch clears the cart with the frozen warning (also after a topbar switch, through a sessionStorage note). `/sales` (`sales.index`) and `/sales/{sale}` (`sales.show`): the frozen Sales History (search over reference, customer, Processed By and Walk-in Customer; Payment Method, Status, Date presets and From/To in Africa/Kampala; 10 per page) and Sale Details (the Batch Allocation modal per item, View Batch opens the existing Batch Details modal, the receipt number as text, the frozen integrity warnings kept). `SalePolicy` is the one place of visibility (`view()` / `limitToVisible()`): the Administrator and the Pharmacist see every sale of the active branch, the Cashier their own; another branch's sale is a 404 (the Administrator is told to switch), another user's sale is a 403 for the Cashier (the frozen Access Denied). Customers: the Purchases and Last Purchase columns, the Sales button, the three cards and the Sales History table (paged at 10, a deliberate addition). Sidebar: Point of Sale and Sales History; dashboards: Open POS / New Sale / Sales History / View All Sales, and the Pharmacist's and Cashier's View Current Stock links. `scripts/concurrency-check.php` rounds R-Z: 0 retries.

**The checkout lock order (plan D20 decision 3):** (1) the active branch row FOR SHARE, the first statement (Active); (2) the acting user FOR SHARE (`ActingUser`: active, same role; staff still assigned to the branch); (3) the ORGANIZATION row FOR UPDATE; (4) the customer row FOR SHARE if one was chosen (Active); (5) the medicine rows FOR UPDATE in id order (Active, priced above 0, the price snapshot); (6) per medicine in id order the FEFO locking read of the batches (organization, branch, medicine, `quantity_remaining > 0`, `expiry_date >= today` bound in Kampala, forced through `medicine_batches_stock_index`, ordered by expiry, received date, id); then the first plain reads (the highest SAL and RCP numbers), then the writes: the sale, its items, the allocations, the batch decrements, one `SALE` / `OUT` movement per batch used, the receipt. Every parent row the writes touch is locked before them. Receives and purchase saves wait at the organization row holding only shared branch and user locks; adjustments and checkouts queue at it the same way; MedicineService and SupplierService take it first; BranchService, UserService and purchase creation lock every branch row first, so they wait for (or block) the checkout's first statement. Checkouts of one organization therefore run one after the other; the concurrency check prints how long one holds the organization row.

**What later phases must respect:**
- ~~**L12B (cancellation):** see its entry.~~ Built in L12B (plan D21); see its entry.
- ~~**L13 (receipts):** the Receipts list goes through the linked sale and `SalePolicy::limitToVisible()` (the Cashier's receipts are those of their own sales), in the active branch, and adds the `(organization_id, branch_id, issued_at)` index with its query. The receipt page has its own print layout, separate from the shell. L13 switches the after-checkout redirect (`PosController::completed()`) to the receipt page, adds View Receipt and Print Receipt on Sale Details and makes the receipt number in the customer's Sales History a link. Receipt content comes from the sale (items and prices from `sale_items`, the branch from `receipts.branch_id`); whether branding is live or kept is FRONTEND_INVENTORY question 17.~~ Done in L13 (plan D22): branding is live, identity fixed.
- ~~**L14 (dispensing):** dispensing calls `SaleCheckoutService` (never a second checkout) with a prescription context. L14 adds `sales.prescription_id` (nullable, restrictive foreign key to `prescriptions`) by migration, locks the prescription row FOR UPDATE right after the customer and before the medicines, checks under that lock that no Completed sale exists for it ("exactly once") and sets its status in the same transaction. The POS cart for a prescription comes from the prescription's items, not from the browser.~~ Done in L14 (plan D23) exactly so: `SaleCheckoutService::dispense()`, step 4b; see the L14 entry.
- ~~**L16 (dashboards):** sales figures (Today's Sales, Transactions, Recent Sales, the Cashier's own sales) use `SalePolicy::limitToVisible()` and Completed sales, with Kampala days bound as values (as Sales History); Recent Sales is the Sales History query (newest first). The links are already in place.~~ Done in L16 (D25); the Cashier's Recent Sales forces `sales_user_history_index` as Sales History does.
- **L17B (reports, plan D26):** money from `sales.total_amount` of Completed sales; line detail from the `sale_items` snapshots (`unit_price`, `line_total`), never the current price; cost of goods sold = `sale_item_batches.quantity` x the batch's `purchase_cost`, in exact cents (`Money`) (not in L17: D26 decision 6; the rule stays here for a later approved report); sale movements are found by `reference_type` = `Sale` and `reference_id`. Branch-scoped; `All Branches` only as a reporting scope; the Cashier has no reports.
- **L20 (audit):** per batch, received or Opening Stock + Adjustment In - Adjustment Out - Expired - Damaged - Sale = `quantity_remaining`; every Completed sale has its receipt, its allocations add up to each item and one SALE movement exists per allocation (the concurrency check's `saleIntegrityProblems()` does the same). **Extended by L12B (plan D21):** + Sale Cancelled in the per-batch rule, and the Cancelled-sale rule; see the L12B entry.
- [x] L12 complete

### L12B — Sale cancellation
Decided in plan D20 (decision 1); built after L12 merges, as its own small phase. Its details are decided before it starts.
- Administrator only; never a delete or an edit of the sale's lines.
- Returns the stock to EXACTLY the batches recorded in `sale_item_batches` (an expired batch gets its units back and stays not saleable), with a new movement type (to be named and approved; `RETURN_IN` stays deferred with returns) and a reference, in one transaction with the lock order branch S, user S, organization X, sale X, receipt X, medicines X in id order, those batches X in id order.
- Marks the sale `Cancelled` and its receipt void. **`receipts` has no column for that**, so L12B needs an approved schema change. The models' update refusal and the "no code updates a sale or receipt" scan get exactly one exception for this path.
- Customer figures already count Completed sales only; the frozen Cancelled badge and Status filter already exist (they match nothing until L12B).

**Built in L12B (plan D21):** a **Cancel Sale** button on Sale Details (header actions, outline danger), Administrator only, on a Completed sale of the active branch made the same Kampala day; disabled with "Only a sale made today can be cancelled." otherwise; never rendered for the Pharmacist or the Cashier. It opens the shared form modal "Cancel Sale SAL-…?" (what it does, the items, units and total, Reason from the fixed list Wrong item or quantity / Duplicate sale / Payment not received / Other, a Note required for Other and at most 1000 characters, Keep Sale / Cancel Sale; a deliberate addition: the prototype has no cancel action). `PATCH /sales/{sale}/cancel` (`sales.cancel`: active user, no-store, `role:ADMIN`, then the binding; `CancelSaleRequest` checks `SalePolicy::cancel` and `SaleBranchGuard` before the fields; `SaleCancellationController`), Post/Redirect/Get to Sale Details with "Sale cancelled. Stock returned to its batches." `App\Services\SaleCancellationService` with `App\Support\SaleCancellationFieldRules` (only reason, note and `form_complete` are read; the messages) and `SaleCancellationRuleViolation`. Schema: `sales.cancelled_by` (restrictive key to `users`), `cancelled_at`, `cancellation_reason`, `cancellation_note` and the CHECK `sales_cancellation_check`; `receipts.voided_at`. `Sale::markCancelled()` and `Receipt::markVoided()` are the only update paths (the models still refuse every other change; a scan allows only `SaleCancellationService` to call them). `MovementType::SaleCancelled` (`SALE_CANCELLED`, IN, "Sale Cancelled", neutral). No form token: the status re-check under the sale's lock stops a double submit ("This sale is already cancelled.", a warning toast). Display: the Cancelled badge; a Cancellation Information card on Sale Details (Cancelled By with name and role, Cancelled At, Reason, Note) for every role that may open the sale; "Receipt RCP-… was voided on …" (the frozen "No receipt is available for this cancelled sale." stays for a cancelled sale without a receipt row); Sale Cancelled rows in the ledger. `scripts/concurrency-check.php` rounds AA-AG (0 retries; it prints how long a cancellation holds the organization row) and the stricter `saleIntegrityProblems()` / new `batchLedgerProblems()`.

**The cancellation lock order (as built):** (1) the active branch row FOR SHARE (first statement, Active); (2) the acting user FOR SHARE (`ActingUser`: still an active Administrator); (3) the organization row FOR UPDATE; (4) the sale row FOR UPDATE (still Completed, made today in Africa/Kampala); (5) its receipt row FOR UPDATE (it must exist); (6) its `sale_items` and `sale_item_batches` FOR SHARE (locking reads, so no snapshot is taken; the allocations must add up to each item); (7) the medicine rows FOR UPDATE in id order; (8) the batch rows FOR UPDATE in id order, by primary key, in the sale's branch; then the batch limit (`quantity_remaining` + returned ≤ `quantity_received`, else the whole cancellation is refused naming the batch); then the writes: each batch's balance up by exactly its allocation, one `SALE_CANCELLED` / IN movement per allocation (the cancelling Administrator, `reference_type` Sale, the sale's id and SAL- number, "Stock returned by sale cancellation.", `occurred_at` = the cancellation time), `Sale::markCancelled()`, `Receipt::markVoided()`. No new number and no new `ReferenceType`.

**What later phases must respect:**
- ~~**L13 (receipts):** a voided receipt stays viewable, marked VOID; it is never printed or reprinted as a valid receipt; the Receipts list shows its state. Its number is never reused.~~ Done in L13 (plan D22 decision 3).
- ~~**L14 (prescriptions):** cancelling a sale linked to a prescription needs its own rule for the prescription's status; decide it in L14 (`SaleCancellationService` has no prescription step yet).~~ Decided and built in L14 (plan D23): step 5b locks the sale's prescription FOR UPDATE after the receipt; it must be Dispensed (otherwise the whole cancellation is refused) and goes back to Pending as the last write, so it can be dispensed again.
- ~~**L16 (dashboard):** sales figures count Completed sales only.~~ Done in L16 (D25): a cancelled sale leaves Today's Sales, Transactions, Recent Sales and Top Selling, and its voided receipt leaves Receipts Generated and Recent Receipts.
- **L17B (reports, plan D26):** revenue and cost of goods sold count Completed sales only; the Sales Report's Cancelled filter shows cancelled sales with their original totals; the movements report shows both `SALE` and `SALE_CANCELLED`; cancellation reasons are read from `sales.cancellation_reason` (never from notes).
- **L20 (audit):** per batch, received or Opening Stock + Adjustment In + Sale Cancelled − Adjustment Out − Expired − Damaged − Sale = `quantity_remaining`. A Cancelled sale has a voided receipt and exactly one `SALE_CANCELLED` movement per allocation, with the same quantities; a Completed sale has none and a receipt that is not void (`scripts/concurrency-check.php` checks both).
- [x] L12B complete

### L13 — Receipts
Receipt creation inside checkout, print layout kept separate from the app shell, receipts keep their original branch. Receipt numbers unique per organization.

**Built in L13 (plan D22):** `/receipts` (`receipts.index`), `/receipts/{receipt}` (`receipts.show`) and `/receipts/{receipt}/print` (`receipts.print`), GET only, all three roles, the ACTIVE branch. `ReceiptPolicy` asks `SalePolicy` (a receipt is visible exactly when its sale is: the Cashier's own sales only); `limitToVisible()` for the list; another branch's receipt follows `SaleBranchGuard` (404; the Administrator's switch-branch page); another user's receipt is the Cashier's Access Denied (403). The frozen Receipts list (10 per page, newest first, search, Payment Method, Date presets and From/To in Africa/Kampala, Processed By hidden from the Cashier) with a Status filter (Valid / Void) and a Void badge, View Receipt and Print Receipt (new tab; disabled for a voided receipt); new index `receipts_list_index (organization_id, branch_id, issued_at)` (no index hint needed, EXPLAIN in D22). The receipt page inside the shell (Back to Receipts, New Sale, Print Receipt in a new tab) and the print page with its own layout (`layouts/print`, no shell, a "Printed <date> by <name> (<role>)" line, `receipt-print.js` calls `window.print()` once; `@page` margin only, the printer picks the paper). ONE shared partial `sales/receipts/_receipt.blade.php`. Identity and money come from the receipt, its sale and `sale_items`, the branch from `receipts.branch_id`; names and branding (`App\Support\ReceiptBranding`) are read live. A voided receipt is shown with a VOID band inside the card, Print disabled, and its print page redirects back with a warning toast. The checkout now lands on the receipt page (Sale Details if a sale has no receipt row); Sale Details has View Receipt / Print Receipt (View Receipt only for a voided receipt); the customer's Sales History links the receipt number; the sidebar Receipts item and the Cashier dashboard's View All Receipts / View Receipts open the list. Nothing in L13 writes.

**What later phases must respect:**
- ~~**L16 (dashboard):** the Cashier's Receipts Generated figure and Recent Receipts table come from `ReceiptPolicy::limitToVisible()` (the Cashier's own sales, the active branch) with Kampala days bound as values, and decide whether a voided receipt counts (the list shows it with its Void badge; a count of receipts generated should probably exclude it, as sales figures count Completed sales only). The links are already in place.~~ Done in L16 (D25 decision 4): valid receipts only (the Receipts list with Status = Valid).
- **L19 (System Settings and Branding):** receipt branding is read LIVE (D22 decision 1): editing the pharmacy name, logo, receipt header or footer changes how every old receipt looks; its numbers, money, branch and items never change. Keep `ReceiptBranding` reading the receipt organization's settings; header and footer stay plain text (escaped, line breaks kept by CSS). Do not add snapshot columns without a new decision.
- **L21 (pilot hardening):** an 80 mm thermal layout once the real printer is known (receipt-print.css already leaves the paper size to the printer); an optional print log or counter if the pharmacy wants one (none in L13); the Administrator's Receipts count query reads `receipts_number_unique` with the branch filter (27 ms at 9,000 receipts, D22): look again with real volumes.
- [x] L13 complete

### L14 — Prescriptions and Dispensing
Creating a prescription never reduces stock. Dispensing goes through the same sales/FEFO engine and happens **exactly once**.

**Built in L14 (plan D23):** tables `prescriptions` (unique `(organization_id, prescription_reference)`, `prescriptions_list_index (organization_id, branch_id, prescription_date)`, `prescriptions_customer_index (customer_id, prescription_date)`, no status index) and `prescription_items` (unique `(prescription_id, medicine_id)`), and `sales.prescription_id` (nullable, restrictive key, `sales_prescription_index (prescription_id, status)`); `App\Enums\PrescriptionStatus` (Pending, Processing, Dispensed, Cancelled); `ReferenceType::Prescription` (`PRE-<year>-<6 digits>`). Models: nothing mass assignable; a prescription's organization, branch, creator and reference never change, its header changes only while Pending or Processing, and its status only through `markProcessing()`, `cancelBeforeDispensing()`, `markDispensed()` and `returnToPending()` (a source scan allows each in one service); items and prescriptions are never updated through Eloquent or deleted outside `PrescriptionService`'s item replacement. Pages (Administrator and Pharmacist only; `role:ADMIN,PHARMACIST` before the `{prescription}` lookup, so the Cashier gets 403 on every route; the ACTIVE branch only through `PrescriptionBranchGuard`: another branch's prescription is a 404, the Administrator's switch-branch page): the frozen list (5 per page, search over reference, customer, prescriber and medicine names, Status, From/To, row actions View / Edit / Process / Dispense / Cancel, the SAL- number under the reference once dispensed), details (items with the branch's saleable units, the Dispensing Sale card, one line per cancelled dispensing sale), Add and Edit (full pages, `prescription-form.js`, at most 50 items, 10,000 per item, one medicine once), Process and Cancel (the frozen confirmations), the "cannot be edited" page. `PrescriptionService` (create, update, process, cancel; never stock), `PrescriptionFieldRules` (the one place of the rules, messages and the fingerprint), `PrescriptionSaveToken`, `PrescriptionPolicy` (with `limitToVisible()`). The Edit stale check is the **fingerprint** of the customer and every item's id, medicine and quantity (not `updated_at`, which has one-second precision): every edit replaces the item ids, so any earlier edit is caught. Dispensing: `/prescriptions/{prescription}/dispense` (`prescriptions.dispense`, POST `prescriptions.dispense.store`; `PrescriptionDispensingController`, `DispensePrescriptionRequest`, `prescription-dispense.js`): the frozen Prescription Dispensing page with the customer and lines locked; Complete Sale goes to **`SaleCheckoutService::dispense()`**, the same checkout with the prescription's customer and items as the cart (only payment, amount, the total shown and the items fingerprint are read from the request), and ends on the receipt like any sale. Sale Details shows the frozen Prescription row (the PRE- number only; a link for the Administrator and the Pharmacist). Customers: Prescription History (see L7). Sidebar Prescriptions link; the Pharmacist dashboard's View All Prescriptions and Add Prescription. `scripts/concurrency-check.php` rounds AH-AP and the prescription checks in `saleIntegrityProblems()`.

**Lock orders (as built):** recording and editing: branch S, user S, organization X, (Edit: prescription X, then its items S and the fingerprint), customer S (Active, or the current one), medicines S in id order (Active, or current ones), then the PRE- number (Add) and the writes. Process and Cancel: branch S, user S, organization X, prescription X. **Dispensing:** the checkout's order with one step added after the customer: (4b) the prescription FOR UPDATE (in this branch; still Pending or Processing), its Completed sale FOR SHARE (there must be none: the "exactly once" check), its items FOR SHARE (they must match the fingerprint the page showed); then medicines X and FEFO batches X as for any sale; `sales.prescription_id` is set and `markDispensed()` is the last write. **Sale cancellation:** step (5b) after the receipt: the sale's prescription FOR UPDATE; it must be Dispensed, and `returnToPending()` is the last write. Every one of these writers holds the organization row FOR UPDATE, so nothing waits in the gap locked by the FOR SHARE "exactly once" read.

**What later phases must respect:**
- ~~**L16 (dashboard):** the Pharmacist's Pending Prescriptions figure and table are still empty. Fill them from `PrescriptionPolicy::limitToVisible()` in the active branch, status Pending (decide whether Processing counts as "awaiting dispensing"); the "View All Prescriptions" link is in place. There is no status index: if EXPLAIN shows a slow count, add `(organization_id, branch_id, status)` by migration then.~~ Done in L16 (D25 decision 3): Pending + Processing; no status index (the count took 2.5 ms over 1,400 branch prescriptions).
- **L17B (reports, plan D26):** a dispensing sale is a normal sale (revenue, cost of goods sold, movements count it like any other); `sales.prescription_id` tells them apart if a report ever needs to. There is no prescription report in the MVP.
- **L20 (audit):** a prescription has at most one Completed sale; a Dispensed prescription has exactly one and the other statuses none; that sale is in the prescription's branch, for its customer, and sold exactly its items (medicine and quantity); recording, editing, processing and cancelling a prescription never write a stock movement or a sale (`scripts/concurrency-check.php` checks the first three).
- [x] L14 complete

### L15 — Alerts
Branch-aware, read-only views derived from stock and expiry. No alert tables. ~~Fill the Expiring Batches card on Medicines (a dash since L5).~~ Done in L11A (D18). Use `App\Support\CurrentStock` (see the L11A entry).

**Built in L15 (plan D24):** `/alerts/low-stock` (`alerts.low-stock`) and `/alerts/expiry` (`alerts.expiry`), GET only, all three roles (no role middleware, as `/stock`), the ACTIVE branch only, one thin `AlertController`, views in `resources/views/alerts/`. Low Stock: the frozen header (Go to Purchases for the Administrator only), the Low Stock Medicines and Out of Stock Medicines cards, search over name, generic name and strength, Category, Stock Status, rows from `CurrentStock::lowStockAlerts()` (Active medicines only, Out of Stock first), Medicine and Stock buttons. Expiry: the Expired Batches, Expiring Soon and Units at Risk cards, search over medicine name, generic name and batch number, Category, Expiry Status, rows from `CurrentStock::expiryAlerts()` (batches with stock left that are Expired or Expiring Soon, of every medicine, Expired first), the days label (shown twice, as frozen), Batch (the shared Batch Details modal), Medicine and Stock (a deliberate addition) buttons. Both: 4 per page with the numbered pager, the frozen empty states, filters as GET parameters (the frozen status labels as values; unknown values are no filter), a page past the end goes to the last page. The Cashier sees the same cards and rows with "Awareness only": no buttons, no modals, no cost or receiving data. `CurrentStock::summary()` gained `expiredBatches` and `unitsAtRisk`; every card comes from it, with one "today" per request. Sidebar Low Stock and Expiry Alerts are links for every role; the dashboard links are live (below). No index, no lock, no write, no new concurrency round (EXPLAIN in D24).

**What later phases must respect:**
- ~~**L16 (dashboard):** the links are already live (the Administrator's four Operational Alerts cards open the alert pages with the frozen status filter; the Pharmacist's View All Expiry Alerts, Expiry Alerts quick action and View Low Stock; the Cashier's two Stock Awareness cards open Current Stock). The figures and tables are still dashes and empty states: fill the alert counts from `CurrentStock::summary()` (`lowStock`, `outOfStock`, `expiringBatches`, `expiredBatches`) and the Pharmacist's Expiry Alerts and Low Stock tables from `CurrentStock::expiryAlerts()` / `lowStockAlerts()` (the first rows), never a separate total. No sidebar badges (the prototype has none).~~ Done in L16 (D25).
- ~~**L17 (reports):** the Low Stock and Expiry reports reuse `CurrentStock::lowStockAlerts()` / `expiryAlerts()` and `summary()` for a branch; `All Branches` is a reporting scope only (one `CurrentStock` per branch, never `branch_id = "all"`).~~ Done in L17A (plan D26).
- **L21 (hardening):** look at the Expiry list again with real volumes; D24 measured 39 ms (page) + 33 ms (count) at 20,000 batches in a branch without an `(organization_id, branch_id, expiry_date)` index, and why it was not added.
- [x] L15 complete

### L16 — Dashboard
Replace placeholder values with real aggregates from source modules. Never create independent totals. The alert links are already live since L15 (see its entry); the alert figures come from `CurrentStock::summary()`.
**Done when:** dashboard figures reconcile with their module pages.

**Built in L16 (plan D25):** the three role dashboards show real figures and tables instead of dashes and empty states. `DashboardController::show()` builds one `App\Support\DashboardData` per request (read-only: no table, no write, no lock, no cache) and passes each role's view only its own values; the Cashier's view gets no purchase, supplier, cost or prescription value and no prescription query runs for it. **Scope:** the ACTIVE branch for every figure and table and every role; the one exception is Active Medicines (the organization's Active medicines, the Medicines page card). **One "today"** per request: `DashboardData` uses the `CurrentStock` instance's Kampala date for the stock summary, the sales and receipt windows and the header date, bound as values (Sales History's Today and Last 30 Days windows). Sources, never a second rule: `CurrentStock::summary()` (once per request: Saleable Stock, Low Stock, Expiring Batches, the alert cards, Low Stock Awareness), `lowStockAlerts()` / `expiryAlerts()` (the Pharmacist's Low Stock and Expiry Alerts tables, first 4), `SalePolicy::limitToVisible()` + Completed (Today's Sales, Transactions, Recent Sales 5, Top Selling), `ReceiptPolicy::limitToVisible()` + valid (Receipts Generated, Recent Receipts 5), `PrescriptionPolicy::limitToVisible()` + active branch + Pending/Processing (Pending Prescriptions count and 4 rows), the Purchases list's scopes + Received, newest `received_at` (Recent Purchases / Recent Receiving, 3). Top Selling: Completed sales of the last 30 days by quantity, top 4, ties by name then id, "Units sold, last 30 days" (a deliberate difference). Times as "j M, g:i A" through `x-dashboard.time` (a deliberate difference); reference numbers link to their details pages when the user may open them (a deliberate addition); every value escaped. The Cashier's Recent Sales forces `sales_user_history_index` (as Sales History, D20). No index, no migration (EXPLAIN on the busy fixture in D25). The KPI value and the alert-card count are required component props now. Tests: `tests/Feature/Dashboard/` (reconciliation per role against the module pages, Kampala day edges and the midnight test, Top Selling window edges, cancelled sales and voided receipts, links, escaping, query counts, no writes), the empty-dashboard test in `DashboardShellTest` (zeros and empty states, never a dash; approved replacement), `tests/e2e-laravel/dashboard.spec.cjs` (creates no purchase).

**What later phases must respect:**
- **L17 (reports):** organization-wide ("All Branches") and period figures belong to reports, never to the dashboard. Reports reuse the same sources (`CurrentStock` per branch, `SalePolicy` / `ReceiptPolicy` visibility, Completed sales only, valid receipts only, Kampala days bound as values); Top Selling's rule (Completed, by quantity, ties by name then id) is the one to reuse if a report ranks medicines. **Done for the stock part in L17A (plan D26):** `CurrentStock` per branch. **Still open for L17B:** the sales and receipt sources, the Kampala periods and Top Selling's rule.
- **L18 / L19:** the dashboard header greets the user by first name and shows the active branch's day; Profile and System Settings stay buttons until their phases.
- **L20 (audit):** the dashboard figures must equal their module pages (the `tests/Feature/Dashboard/` reconciliation tests are the reference).
- **L21 (hardening):** look at the dashboard cost again with real volumes: on the busy fixture (D25) a load took about 135-330 ms (two runs), most of it `CurrentStock::summary()` and the Pharmacist's two alert tables, the same queries as Current Stock and the alert pages.
- [x] L16 complete

### L17 — Reports (split into L17A and L17B, plan D26)
Sales, Stock, Low Stock, Expiry, Purchase and Stock Movement reports. Read-only, role-restricted, branch-scoped; `All Branches` is a reporting scope only. The Low Stock and Expiry reports reuse the L15 queries (`CurrentStock::lowStockAlerts()` / `expiryAlerts()`, see the L15 entry). Plan D26 decides access (Cashier none; Pharmacist all seven tabs for its branch; Administrator all seven plus All Branches), the split, the scope, the periods, the filters, CSV export, reconciliation and indexes.

### L17A — Reports shell and stock reports (Inventory, Low Stock, Expiry)

**Built in L17A (plan D26):** `ReportController` (one short action per tab), `App\Support\ReportScope` (the one place that decides the branches of a report), `App\Support\StockReports` (the three reports: one `CurrentStock` per branch, the parts combined with `UNION ALL` in a subquery that MySQL sorts and pages, 8 rows per page; `summary()` once per branch per request), `CurrentStock::forBranch()` (the same organization, "today" and warning days for another branch), `CurrentStock::physicalUnits()` (the Physical Units card) and `CurrentStock::FIGURE_CASTS`; routes `reports.index` (redirects to Inventory until the Overview exists), `reports.inventory`, `reports.low-stock`, `reports.expiry` (GET, `role:ADMIN,PHARMACIST`, plus `MedicineBatchPolicy::viewAny`); views `reports/show` (the shell: heading, toolbar, the seven tabs, print header and footer) and `reports/_inventory|_low-stock|_expiry`; `report-print.js`; one phone rule in `reports.css`. The sidebar Reports item and the Administrator dashboard's View Reports are live links for the Administrator and the Pharmacist; the Cashier has no item and gets 403. Inventory: every medicine (Active and Inactive), name order, cards Physical Units / Saleable Units / Low Stock / Out of Stock, View on the active branch's rows only ("Branch-aware" otherwise). Low Stock: `lowStockAlerts()` rows, cards Low Stock / Out of Stock / Affected Branches / Calculation "Shared". Expiry: `expiryAlerts()` rows, the alert page's days label, cards Expired Batches / Expiring Soon / Units at Risk / Affected Batches. The cards ignore the filters. All Branches (Administrator): every branch of the organization, Inactive included, a Branch column, never a change of the active branch. Overview, Sales, Purchases, Stock Movement and Export CSV are shown disabled with the "… is not available yet." toast. No table, no index, no migration, no write, no lock, no cache, no concurrency round (EXPLAIN and timings on the busy fixture in D26). Tests: `tests/Feature/Reports/` (access, reconciliation row for row against Current Stock and the alert pages for one branch and the sum of the branches for All Branches, order with ties, filters, scope, paging, Kampala midnight, print header, tabs, escaping, query counts, no writes), `tests/e2e-laravel/reports.spec.cjs`.

**What later phases must respect:**
- **L17B:** see its entry.
- **L20 (audit):** every report figure equals its module page (the `ReportReconciliationTest` tests are the reference for the stock reports).
- **L21 (hardening):** look at the All Branches cost again with real volumes: on the busy fixture (D26: 2,000 medicines, 35,000 batches over three branches) an All Branches page took about 250-680 ms and a Current Branch page 125-340 ms, the same queries as Current Stock and the alert pages once per branch.

**Done when:** for one branch, each report's rows and cards equal Current Stock, Low Stock Alerts and Expiry Alerts for the same filters; All Branches equals the sum of the branch reports; the Cashier gets 403; tests pass.
- [ ] L17A complete

### L17B — Overview, Sales, Purchases and Stock Movement reports, periods and CSV export
Decided in plan D26 (items 4 to 7 marked L17B), built after L17A merges: the period presets (Today, Last 7 Days, Last 30 Days by default, This Month, Custom Range; Kampala days bound as values from one "today"; "Start date cannot be after end date."; custom dates not after today and not before 1 Jan 2000; either date may be empty), the Sales, Purchases and Stock Movement reports and the Overview, and Export CSV on every tab (server-side GET of the same filtered, policy-limited query, streamed, every row, UTF-8 BOM, plain numbers, formula cells prefixed with `'`). The Pharmacist sees every tab for its branch, the Purchases Report included. No cost of goods sold, profit or stock valuation (D26 decision 6). The notes "L17B (reports)" in the L9, L11B, L12, L12B, L14 and L16 entries apply.
- [ ] L17B complete

### L18 — Profile and Password
Own profile, own password change, profile image validated for type, size and storage path.
- [ ] L18 complete

### L19 — System Settings and Branding
Administrator-only. Logo stored through the Laravel `Storage` facade and a configured disk as a path (never base64); favicon stays a bundled static asset; validate uploads.
- [ ] L19 complete

### L20 — Cross-module integration audit
Run reconciliation checks:
- allocations sum to sale item quantity
- completed sale ⇒ receipt + stock movements + reduced batches
- received purchase ⇒ batches + stock movements
- dashboard and report totals match module data
- user reassignment and price changes never rewrite history

Run the full Pest and Playwright suites; review role-by-role in the browser.
- [ ] L20 complete

### L21 — Pilot hardening
Backups and a proven restore test, error pages, rate limits, logging, seed data clearly separated from production data, no hardcoded credentials, deployment checklist. On Laravel Cloud: migrations run as a deploy command, the roles must exist in production, and the local/testing setup seeder and test users never run there. How the first production organization, branch and administrator are created is decided here.
- [ ] L21 complete

---

## 6. Standing checks for every phase

- [ ] Only files the phase needs were touched; unrelated findings were reported, not silently fixed
- [ ] Organization and branch scoping applied to every owned query through explicit query scopes (no hidden global scopes)
- [ ] Authorization enforced server-side (middleware, gates, policies), never only by hiding UI
- [ ] Ownership fields (`organization_id`, `branch_id`, `role_id`, `status`, `created_by`, `user_id`) are not mass-assignable from requests
- [ ] No new tables, roles, modules, packages or frameworks without approval
- [ ] Pest tests added; Playwright checked where the UI changed
- [ ] `vendor/bin/pint --dirty --format agent` run on changed PHP
- [ ] Phase summary written: what changed, files changed, rules implemented, tests run, browser checks performed, known issues, assumptions, recommended next phase
- [ ] No test or browser check is claimed unless it was actually run

---

## 7. Deferred (do not build)

Refunds, discounts and promotions, sales and purchase returns, credit sales, split payments, inter-branch stock transfers, subscriptions and billing, tenant onboarding, Platform Administrator UI, payment gateways, accounting, payroll, insurance, e-commerce, delivery, supplier portal, customer mobile app, loyalty, a stored batch status column, and any table beyond the 19 approved ones.
