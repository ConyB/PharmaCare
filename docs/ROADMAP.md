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

## 2. Decisions to settle before L0

| Decision | Recommendation | Status |
|---|---|---|
| Database engine | MySQL/MariaDB or PostgreSQL for development **and** tests. Do not use SQLite for FEFO or concurrency tests: it ignores `lockForUpdate()`, so those tests would pass without proving anything | [ ] |
| Repo layout | Where the Laravel app lives relative to the old static prototype (`index.html`, `assets/`). Record the answer in `CLAUDE.md` | [ ] |
| Asset strategy | How the existing CSS/JS/Lucide assets map to Laravel `public/` or Vite build paths, without duplicate copies | [ ] |
| Mail driver | `log` for development (needed by forgot-password) | [ ] |
| Timezone | `Africa/Kampala` in application config | [ ] |
| Scoping mechanism | How organization/branch filters are applied (global scopes vs explicit scoped queries). Pick one, log it, use it everywhere | [ ] |
| Batch uniqueness | Still unconfirmed against real supplier data. Do not enforce a strict composite constraint without approval | [ ] |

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
- [ ] L0 complete

### L1 — Organization and branch foundation
**Goal:** the identity tables and seed data that authentication depends on.
- Migrations in the `DATABASE_DESIGN.md` §52 order: `organizations` → `branches` → `roles` → `users`
- Models, factories, seeders: JOCINA Pharmacy, Main Branch, Ntinda Branch, one Administrator, one Pharmacist, one Cashier
- Scoping foundation (per the decision in section 2)

**Done when:** clean migrate and seed succeed, foreign keys verified, seeded relationships inspected, tests pass.
- [ ] L1 complete

### L2 — Authentication and authorization
**Goal:** each role logs in and lands on the right place.
- Login, logout, forgot-password page (log mail driver)
- Block inactive users; regenerate the session on login
- Role middleware and gates; branch resolution (Administrator may switch among active branches, stored server-side and validated; Pharmacist and Cashier use their assigned branch)
- Redirect to the single `/dashboard` route; controller renders per role
- Placeholder dashboard inside the real shell: frame from the prototype, **empty values only**, no fake totals
- Rate-limit login and password endpoints
- Consistent 403/404/419/500 pages

**Tests:** correct and incorrect login; inactive user blocked; session regenerated; each role redirected correctly; Cashier opening `/users` gets 403; logout works; login rate-limited; Administrator branch switch rejects a branch outside the organization.

**Done when:** all of the above pass and each role sees only its own sidebar.
- [ ] L2 complete

### L3 — Shared Blade shell
**Goal:** every page extends one layout.
- `resources/views/layouts/app.blade.php` plus `partials/` (sidebar, topbar, footer, toast, breadcrumbs)
- Role-aware sidebar with correct active states on nested routes
- Footer: `Developed with love [Lucide Heart] by BaCorn Tech`
- Top-right toasts; success toast only after the backend operation succeeds
- Reusable table, form, pagination and modal components

**Done when:** no view duplicates the shell; Playwright confirms navigation per role.
- [ ] L3 complete

### L4 — Categories
Categories CRUD, deactivate-not-delete where history exists, organization-scoped.
**Done when:** CRUD, validation, authorization and scoping tests pass.
- [ ] L4 complete

### L5 — Medicines
Catalog only. **No** batch number, expiry, stock or cost on `medicines`.
**Done when:** CRUD plus search and filters work; price changes never touch history; tests pass.
- [ ] L5 complete

### L6 — Suppliers
Suppliers CRUD with status-based deactivation.
- [ ] L6 complete

### L7 — Customers
Customers CRUD. Walk-in sales use `customer_id = NULL`; never create a fake walk-in customer row.
- [ ] L7 complete

### L8 — Users and Staff
Administrator-only. Branch assignment, role assignment, deactivation, password handling. Protect the last active Administrator from deactivation or demotion. Reassigning a user never rewrites historical records.
- [ ] L8 complete

### L9 — Purchases
- Header plus items; statuses Draft / Received / Cancelled
- Purchase branch is immutable after creation
- `purchase_items.unit_cost` is a snapshot
- Introduce `ReferenceNumberService` (`PUR-YYYY-NNNNNN`): unique per organization, one sequence per organization, type and year, safe under concurrency, no counter table

**Done when:** purchases create and cancel correctly, references stay unique under concurrent creation, tests pass.
- [ ] L9 complete

### L10 — Receiving and Batches
- Receiving creates `medicine_batches` and `PURCHASE_RECEIPT` stock movements **atomically**
- Duplicate receiving is blocked; branch comes from the purchase
- Batch details appear contextually (medicine details, stock, purchases, expiry alerts), not as a sidebar item

**Done when:** received purchase ⇒ batches + movements; second receive attempt fails; tests pass.
- [ ] L10 complete

### L11 — Stock Movements and Current Stock
- Current stock derived from valid batches per branch (never a free-edit field)
- Movement ledger view (role-restricted; Cashier has no standalone page)
- Stock adjustments: `ADJUSTMENT_IN` / `ADJUSTMENT_OUT`, Opening Stock reason, and `EXPIRED` / `DAMAGED` write-offs that reduce the batch balance in the same transaction
- Expiry and depleted state are derived; no stored batch status

**Done when:** no negative balances possible; every change writes a movement; cross-branch stock cannot be touched; tests pass.
- [ ] L11 complete

### L12 — POS, Sales and FEFO
Dedicated services: `FefoAllocationService`, `SaleCheckoutService`. Checkout flow:
validate cart, branch, medicine status and stock → FEFO allocation → lock batch rows → create sale, sale items, `sale_item_batches` → decrement batches → create `SALE` movements → create receipt → commit.
Use `DB::transaction()`, `lockForUpdate()` and re-check quantity. The `expiry_date >= today` filter sits **inside the locked query**.

**Mandatory tests:** cross-branch stock cannot be consumed; expired stock cannot be sold; a batch expiring today is saleable and one that expired yesterday is not; a batch expiring between cart and checkout is excluded; FEFO ordering; one sale spans multiple batches; allocations sum to sale item quantity; double submission never double-decrements; no negative balances; sale price snapshot preserved.

**Done when:** all mandatory tests pass against the real database engine.
- [ ] L12 complete

### L13 — Receipts
Receipt creation inside checkout, print layout kept separate from the app shell, receipts keep their original branch. Receipt numbers unique per organization.
- [ ] L13 complete

### L14 — Prescriptions and Dispensing
Creating a prescription never reduces stock. Dispensing goes through the same sales/FEFO engine and happens **exactly once**.
- [ ] L14 complete

### L15 — Alerts
Branch-aware, read-only views derived from stock and expiry. No alert tables.
- [ ] L15 complete

### L16 — Dashboard
Replace placeholder values with real aggregates from source modules. Never create independent totals.
**Done when:** dashboard figures reconcile with their module pages.
- [ ] L16 complete

### L17 — Reports
Sales, Stock, Low Stock, Expiry, Purchase and Stock Movement reports. Read-only, role-restricted, branch-scoped; `All Branches` is a reporting scope only.
- [ ] L17 complete

### L18 — Profile and Password
Own profile, own password change, profile image validated for type, size and storage path.
- [ ] L18 complete

### L19 — System Settings and Branding
Administrator-only. Logo stored with Laravel Storage as a path (never base64); favicon stays a bundled static asset; validate uploads.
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
Backups, error pages, rate limits, logging, seed data clearly separated from production data, no hardcoded credentials, deployment checklist.
- [ ] L21 complete

---

## 6. Standing checks for every phase

- [ ] Only files the phase needs were touched; unrelated findings were reported, not silently fixed
- [ ] Organization and branch scoping applied to every owned query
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
