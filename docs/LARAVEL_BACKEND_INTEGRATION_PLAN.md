# LARAVEL_BACKEND_INTEGRATION_PLAN.md

**Project:** JOCINA Pharmacy Management System  
**Product Owner / Developer:** BaCorn Tech  
**Backend Framework:** Laravel 13  
**Frontend Status:** HTML/CSS/JavaScript UI/UX officially frozen after Phase 18  
**Architecture Direction:** SaaS-ready single-organization pilot → multi-tenant SaaS later  
**Initial Organization:** JOCINA Pharmacy  
**Initial Branch:** Main Branch (further branches are added later through Branch management)\
**Pilot Strategy:** Internal / Founding Pilot before commercial rollout  
**Document Purpose:** Define the safest implementation order for converting the frozen frontend into a working Laravel application without breaking the approved workflows or painting the project into an architectural corner.

---

# 1. Purpose

This document defines how the frozen Pharmacy Management System frontend should be integrated with Laravel.

The implementation must preserve the approved UI/UX and the business rules already validated during frontend development.

The Laravel stage is NOT a redesign phase.

The objective is to replace frontend mock/persisted state with real backend behavior while preserving:

- page structure;
- navigation;
- role permissions;
- Branch behavior;
- workflow order;
- FEFO rules;
- inventory integrity;
- receipt behavior;
- report logic;
- centralized settings;
- organization branding;
- responsive behavior.

The guiding migration pattern is:

```text
FROZEN HTML/CSS/JS
        ↓
Blade Layouts / Partials
        ↓
Laravel Authentication
        ↓
Database Models
        ↓
Authorization
        ↓
Services / Transactions
        ↓
CRUD Integration
        ↓
Business Workflows
        ↓
Reports / Settings
        ↓
Pilot Hardening
```

---

# 2. Related Planning Documents

This plan should be used together with:

```text
docs/SAAS_EVOLUTION_PLAN.md
docs/PILOT_EVALUATION_PLAN.md
```

The three documents have distinct roles:

```text
SAAS_EVOLUTION_PLAN.md
→ where the product is going

PILOT_EVALUATION_PLAN.md
→ how the first real pharmacy will validate it

LARAVEL_BACKEND_INTEGRATION_PLAN.md
→ how the frozen frontend becomes the working product
```

---

# 3. Non-Negotiable Development Rule

The frozen frontend is the implementation target.

Do NOT:

- redesign the application during backend integration;
- rename modules casually;
- reorganize role permissions without approval;
- add SaaS subscription screens now;
- add Platform Administrator screens now;
- introduce unrelated ERP features;
- replace approved workflows with developer-preferred shortcuts;
- hardcode business truth in JavaScript;
- bypass service-layer business rules from controllers.

If a backend requirement exposes a genuine frontend flaw, document it first and apply the smallest approved UI change.

---

# 4. Current Product Architecture

The first production version is:

```text
ONE ORGANIZATION
        ↓
MULTIPLE BRANCHES
```

Initial Organization:

```text
JOCINA Pharmacy
```

Initial Branch:

```text
Main Branch
```

Further branches are added later through Branch management (Phase L3B). They are never seeded.

Current roles:

```text
Administrator
Pharmacist
Cashier
```

The application must be built in:

> **SaaS-ready single-organization mode**

This means the backend should understand Organization ownership from the beginning, even though only JOCINA Pharmacy exists during the pilot.

---

# 5. Future-Safe Ownership Hierarchy

The backend should preserve:

```text
Platform
   ↓
Organization
   ↓
Branch
   ↓
Users + Transactions
```

During the pilot only:

```text
Organization
└── JOCINA Pharmacy
    ├── Main Branch
    └── Second Branch (added later through Branch management)
```

Future unrelated pharmacy organizations are deferred.

---

# 6. Recommended Core Database Ownership

Every tenant-owned record should ultimately resolve to:

```text
organization_id
```

Branch-operational records should also resolve to:

```text
branch_id
```

Examples:

```text
users
- organization_id

branches
- organization_id

medicines
- organization_id

suppliers
- organization_id

customers
- organization_id

purchases
- organization_id
- branch_id

medicine_batches
- organization_id
- branch_id

stock_movements
- organization_id
- branch_id

sales
- organization_id
- branch_id

prescriptions
- organization_id
- branch_id
```

Do not rely on frontend state as the ownership authority.

---

# 7. Organization Context Rule

For normal pharmacy users, Laravel should derive organization ownership from the authenticated user/context.

Prefer:

```text
auth()->user()->organization_id
```

over trusting:

```text
$request->organization_id
```

for ordinary tenant operations.

This avoids a future cross-tenant security problem.

---

# 8. Branch Context Rule

Branch access should also be resolved server-side.

Expected behavior:

```text
Administrator
→ may switch among active Branches in the Organization

Pharmacist
→ assigned active Branch only

Cashier
→ assigned active Branch only
```

A submitted `branch_id` must always be verified against:

```text
current organization
+
current user's permission
```

---

# 9. "All Branches" Rule

`All Branches` must remain:

```text
a reporting/filter scope
```

It must never become:

```text
a Branch record
branch_id = "all"
activeBranchId = "all"
```

This rule remains frozen.

---

# 10. Laravel Application Layers

Use a clear separation of responsibilities.

Recommended conceptual layers:

```text
Routes
   ↓
Middleware
   ↓
Controllers
   ↓
Form Requests
   ↓
Policies
   ↓
Services
   ↓
Models / Repositories if genuinely useful
   ↓
Database
```

Do not force every layer into every feature.

Use the smallest maintainable structure that preserves business rules.

---

# 11. Controller Principle

Controllers should coordinate HTTP requests.

They should NOT contain large transaction workflows.

Avoid:

```text
300-line SalesController::store()
```

Prefer:

```text
SalesController
→ validates request
→ authorizes request
→ calls SalesCheckoutService
→ returns response
```

---

# 12. Service-Layer Principle

Critical business rules should live in dedicated services.

Recommended services may include:

```text
OrganizationContextService
BranchContextService
PurchaseReceivingService
InventoryService
SalesCheckoutService
ReceiptService
PrescriptionDispensingService
StockAdjustmentService
ReportService
SettingsService
```

Exact names may vary.

---

# 13. Database Transaction Rule

Use database transactions for workflows that must succeed or fail atomically.

Mandatory examples:

```text
Purchase Receiving
Sale Checkout
Prescription Dispensing
Stock Adjustment
Critical User/Branch reassignment where multiple records are affected
```

If any critical step fails:

```text
ROLL BACK
```

No partial business state.

---

# 14. Backend Source of Truth

After Laravel integration, business truth must come from the backend.

Move out of frontend mock/local persistence:

```text
Medicines
Customers
Suppliers
Users
Purchases
Batches
Movements
Sales
Receipts
Prescriptions
Settings
```

Frontend/browser state should remain limited to presentation concerns such as:

- currently open modal;
- current table page;
- search text;
- selected filter;
- sidebar collapsed state;
- temporary unsaved form values.

---

# 15. Frontend Conversion Strategy

Convert the frozen frontend gradually.

Recommended path:

```text
Static HTML
    ↓
Blade Layout
    ↓
Blade Includes / Components
    ↓
Laravel Routes
    ↓
Real Data
    ↓
Form Submissions
    ↓
Validation
    ↓
Authorization
```

Do not convert the entire application in one uncontrolled operation.

---

# 16. Recommended Blade Structure

A possible structure:

```text
resources/views/
├── layouts/
│   └── app.blade.php
├── partials/
│   ├── sidebar.blade.php
│   ├── topbar.blade.php
│   ├── footer.blade.php
│   ├── toast.blade.php
│   └── breadcrumbs.blade.php
├── auth/
├── dashboard/
├── inventory/
├── procurement/
├── sales/
├── prescriptions/
├── customers/
├── alerts/
├── reports/
├── administration/
├── profile/
└── settings/
```

The exact folders may follow the current source tree if that provides a cleaner migration.

---

# 17. Reusable Shell

Extract the frozen application shell first:

```text
Sidebar
Topbar
Main Content Wrapper
Footer
Global Assets
Global Toast Container
```

The application footer must remain:

```text
Developed with love [Lucide Heart] by BaCorn Tech
```

Receipt print layouts should remain separate.

---

# 18. Asset Strategy

Move static assets into appropriate Laravel public/build locations.

Preserve:

- CSS tokens;
- Bootstrap usage;
- Lucide integration;
- favicon;
- logo fallbacks;
- responsive rules.

Do not duplicate asset copies across module folders.

---

# 19. JavaScript Strategy

Keep vanilla JavaScript where it provides presentation behavior.

Reduce JavaScript responsibility for business state.

Examples that can remain client-side:

```text
modal interactions
sidebar behavior
input formatting
confirmation dialogs
toast presentation
search debounce
local unsaved UI state
```

Examples that must become backend-owned:

```text
stock quantity
FEFO allocation
sale totals committed to database
purchase receiving
user permissions
subscription state later
```

---

# 20. Response Style Strategy

Use the simplest interaction model compatible with the frozen UI.

Possible options include:

- normal Blade form POST/redirect;
- JSON/AJAX for interactions that clearly need in-place updates.

Do not convert every form to API/AJAX merely because it is possible.

Prefer maintainability.

---

# 21. Validation Strategy

Use Laravel Form Requests or equivalent organized validation.

Validation must exist server-side even when frontend validation exists.

Example:

```text
frontend validation
→ user convenience

Laravel validation
→ data integrity
```

Never trust browser validation alone.

---

# 22. Authorization Strategy

Use:

```text
Middleware
Policies
Role/permission checks
Organization scope
Branch scope
```

Do not rely only on hiding sidebar links.

Every protected action must be authorized server-side.

---

# 23. Authentication Strategy

Implement Laravel authentication before module CRUD.

Requirements:

- login;
- logout;
- session protection;
- inactive-user blocking;
- password hashing;
- role-based redirect;
- logout/back-button protection;
- authenticated User context;
- organization context;
- branch context.

Use the chosen Laravel 13-compatible authentication approach in the project.

Avoid building custom authentication primitives unless necessary.

---

# 24. Password Handling

Passwords must be:

```text
hashed
never stored plaintext
never exposed back to forms
never displayed in Users tables
```

Password change must require the current password according to the approved Profile workflow.

---

# 25. User Session Context

After login, the application must know:

```text
user
role
organization
allowed branch context
```

For Administrators:

```text
selected active branch
```

may be stored in server-side session after validation.

For Pharmacists/Cashiers:

```text
active branch = assigned branch
```

No arbitrary switching.

---

# 26. Phase Order Overview

Recommended backend integration order:

```text
Phase L0  Laravel Foundation & Frontend Preservation
Phase L1  Organization / Branch Foundation
Phase L2  Authentication & Authorization
Phase L3  Shared Blade Shell
Phase L3B Branch Management
Phase L4  Categories
Phase L5  Medicines
Phase L6  Suppliers
Phase L7  Customers
Phase L8  Users & Staff
Phase L9  Purchases
Phase L10 Receiving / Batches
Phase L11 Stock Movements / Current Stock
Phase L12 POS / Sales / FEFO
Phase L13 Receipts
Phase L14 Prescriptions / Dispensing
Phase L15 Alerts
Phase L16 Dashboard
Phase L17 Reports
Phase L18 Profile & Password
Phase L19 System Settings / Branding
Phase L20 Cross-Module Integration Audit
Phase L21 Pilot Hardening
```

This order may be adjusted slightly if the actual database dependencies require it, but do not integrate POS before inventory foundations are reliable.

Phase L3B was added after L3 without renumbering the other phases. The separate task "Remove Breeze, Tailwind and Alpine" runs after L0 and **before L1** (see "Open items from L0"); it is a task, not a phase.

---

# 27. PHASE L0 — Laravel Foundation & Frontend Preservation

Objectives:

- confirm Laravel 13 project runs;
- establish environment configuration;
- configure database;
- preserve frozen frontend;
- establish testing baseline;
- establish Git checkpoint.

Tasks:

```text
1. Create/verify Laravel project.
2. Configure .env.
3. Configure database connection.
4. Verify migrations run.
5. Establish asset build if required.
6. Copy frozen frontend into controlled integration branch.
7. Create clean Git commit/tag before integration.
8. Preserve existing Playwright tests.
9. Add Laravel test infrastructure.
10. Do not change business workflows.
```

Acceptance:

```text
Laravel boots
Database connects
Frontend still renders
No frozen UI regression
```

## Open items from L0

Found while completing L0. Decided items carry their answer; open items name the phase that needs the decision.

**Decided**

- Database engine: MySQL 8.4 LTS for development, testing and production, using Laravel's `mysql` connection. SQLite and MariaDB are not used (decision log, section 135).
- Existing default tables in the old local MariaDB `pharmacare` database: left untouched. L1 starts on a fresh MySQL 8.4 database with the same name.
- Test database: `pharmacare_test` on the same MySQL 8.4 server. Tests must refuse to run against the development database (L1).
- `password_reset_tokens`: not created. Password reset email delivery is outside the MVP; the forgot-password screen stays presentation only.

**Open**

- **Done and merged:** Breeze, Tailwind and Alpine removed, with the Breeze tests and `tailwind.config.js` / `postcss.config.js`. Vite stays. `resources/views/admin/` (five empty files, not Breeze) was **deleted in L3** (decision D9).
- `npm audit` reported vulnerabilities. Review them; do not run `npm audit fix` without approval. Not tied to a phase. **Still open after the Breeze removal.**
- The old prototype Playwright specs in `tests/e2e` cannot run because the prototype HTML files moved to `resources/prototype/`. Not tied to a phase.
- ~~Cashier access to Reports and to prescriptions~~: decided in L2 (D8). The Cashier has neither, following `ROLE_PERMISSION_MATRIX.md` §29.
- **`composer audit` advisories (found in L4; handle in a separate task before deployment, not in L4).** Nothing was upgraded for them. Installed versions on 2026-11-28 and the first fixed version named by each advisory:

  | Package | Installed | Fixed in | Advisory (severity) |
  |---|---|---|---|
  | `laravel/framework` | 13.30.1 | 13.40.0 | PKSA-yxbx-3c9s-cjt9, task output injection in the Concurrency process (low) |
  | `league/commonmark` | 2.10.1 | a release after 2.10.1 (not yet named) | PKSA-m2dq-1fhr-29b1 (medium), PKSA-m4t9-vsgq-8khn (high) |
  | `symfony/http-foundation` | 8.1.6 | 8.1.11 (8.1.7 for the ReDoS) | PKSA-xmwy-rmx5-m7h4 (high), PKSA-nxjs-s6hn-vb6m, PKSA-7b9s-mkdg-qfhs, PKSA-qgp8-6q73-5w6n, PKSA-mfk7-7n9q-vfyt, PKSA-24ph-xkrh-y79j |
  | `symfony/http-kernel` | 8.1.6 | 8.1.12 | PKSA-k1tg-4k6j-w4xf, PKSA-3gxv-7xhq-mgmz |
  | `symfony/mailer` | 8.1.5 | 8.1.12 | PKSA-vqxj-j8fm-1q3k, PKSA-9r8k-3vgs-8f3v |
  | `symfony/mime` | 8.1.6 | 8.1.10 | PKSA-wtxr-p26d-nn42 (medium) |
  | `symfony/routing` | 8.1.6 | 8.1.12 | PKSA-pbtx-4qgh-mmkh, PKSA-2vy6-qchn-f13r, PKSA-y8c5-1b7f-r1gj |
  | `symfony/yaml` | 8.1.6 | 8.1.11 | PKSA-nktx-f1n1-b4yd |

  Re-run `composer audit` before upgrading: the list changes. The MVP sends no email, which lowers the exposure of the mailer advisories.
- No screen or phase exists for stock adjustments and write-offs. Decide **before L11**.
- No screen or phase exists for SALE cancellation. Decide **before L12**. (Draft purchase cancellation was built in L9, decision D16.) **Decided in D20 (decision 1):** the separate phase L12B, after L12 merges.

---

# 28. PHASE L1 — Organization / Branch Foundation

This should happen early because future SaaS readiness depends on it.

Implement:

```text
organizations
branches
system_settings
```

`system_settings` is created in L1 because the organization and its settings row are created together and `system_settings` depends only on `organizations` (see `DATABASE_DESIGN.md` section 52).

Deliver:

- migrations, models and factories for the three tables;
- a local/testing-only setup seeder that creates `JOCINA Pharmacy`, its `system_settings` row and `Main Branch` (nothing else). It refuses to run when `APP_ENV` is `production` (`AGENTS.md` section 48);
- switch the application to MySQL 8.4 (`mysql` connection), with the `pharmacare` and `pharmacare_test` databases;
- `SESSION_DRIVER=database` and `CACHE_STORE=database` in every non-test environment, with the framework migrations for `sessions`, `cache` and `cache_locks`;
- a test safeguard: tests refuse to run if the connected database is not `pharmacare_test`;
- remove the default Laravel users migration (below). No roles, users or test accounts are created in L1.

**Default users migration.** `database/migrations/0001_01_01_000000_create_users_table.php` creates `users`, `password_reset_tokens` and `sessions` in one file. It sorts before `organizations`, has no organization, branch or role columns, and creates the unapproved `password_reset_tokens`. L1 therefore deletes that file (git history keeps it; it has not been run against the new MySQL database) and adds a separate `sessions` migration. The approved `users` table is created in L2 in the `DATABASE_DESIGN.md` section 52 order. Because the Breeze code and tests depend on the default users table, the separate task "Remove Breeze, Tailwind and Alpine" must be finished before L1.

Key rules:

```text
Branch belongs to Organization
Inactive Branch cannot be operational context
Main Branch designation remains valid
No fake "All Branches" Branch
Organization and branch scoping uses explicit query scopes (section 74)
```

Acceptance:

```text
Clean migrate on pharmacare_test succeeds
JOCINA exists as one Organization with its settings row
Main Branch belongs to JOCINA, and no other branch exists
The setup seeder refuses to run in production
Tests refuse to run against the development database
Branch relationships are enforced
```

---

# 29. Organization Model

Initial organization scope should remain simple.

Do not add subscription fields directly into the first migration unless they are clearly required.

Keep future SaaS concerns separable.

Potential core fields:

```text
id
name
slug
status
timestamps
```

Use the final approved database design as authority.

---

# 30. PHASE L2 — Authentication & Authorization

Implement:

- User model;
- Organization ownership;
- role;
- Branch assignment;
- status;
- login;
- logout;
- inactive-user protection;
- protected routes;
- role policies/middleware.

Create the approved `roles` and `users` tables (the default Laravel users migration was removed in L1).

Seed:

```text
Every environment:
  Administrator, Pharmacist and Cashier roles

Local development and testing only (refuse to run in production):
  one fake .test user per role, attached to Main Branch.
  Passwords come from .env or are generated; never hardcoded.
```

Acceptance:

```text
Admin logs in
Pharmacist logs in
Cashier logs in
Invalid login blocked
Inactive User blocked
Unauthorized module access blocked
```

---

# 31. Role Rules

Preserve frozen permissions.

Administrator:

```text
full approved pharmacy MVP access
```

Pharmacist:

```text
approved inventory/pharmacy/sales/alert/report access
no Users/System Settings
```

Cashier:

```text
approved POS/Sales/Receipts/Customers/limited stock awareness
no admin-only modules
```

Use ROLE_PERMISSION_MATRIX.md as authority.

---

# 32. PHASE L3 — Shared Blade Shell

Convert:

```text
Sidebar
Topbar
Footer
Page Title
Favicon
Toast
Global Scripts
```

Use route-aware active navigation.

Preserve:

- sidebar parent expansion;
- active item visibility;
- desktop collapse;
- mobile offcanvas;
- favicon;
- page titles.

Build the feedback contract of `AGENTS.md` section 57 once, in the shell:

- the shared toast partial (`partials/toast.blade.php`), which reads the `toast` session flash and calls the existing `showToast()`;
- the shared mechanism that reopens a modal (same record, errors and old input) after failed validation.

Add Pest tests for both: a `toast` flash renders the toast call and no flash renders nothing; a failed modal form reopens the right modal with errors and old input.

Acceptance:

```text
Toast flash renders through the single shared partial
Failed modal validation reopens the same modal
All representative routes render through shared shell
No duplicated shell markup
Frozen responsive behavior preserved
```

---

# 32A. PHASE L3B — Branch Management

Added after L3 without renumbering other phases. It needs the shared shell, modal and feedback mechanisms from L3.

Scope: `Administration → Branches` at `/branches`, Administrator only, enforced server-side (middleware and policy; a hidden sidebar item is not security). Take the behaviour from `FRONTEND_INVENTORY.md` section 1.3 and the validation from section 10.3, with no mock values:

- list (main branch first, then by name), search, status filter, reset, empty states;
- view (Branch Details modal);
- add and edit (modal);
- activate / deactivate (confirm modal);
- main-branch transfer.

Rules:

```text
There is always exactly one main branch.
The main branch cannot be deactivated.
A branch with active assigned staff cannot be deactivated.
Status is changed only by Activate/Deactivate, not in the edit form.
Branch is always scoped to the authenticated user's organization.
A branch is never deleted; the historical branch on transactions is never rewritten.
If the Administrator's active branch is deactivated, the active branch falls back to the active main branch.
```

Branch field rules (decided):

```text
name     required, max 150
code     required, stored upper case, max 20, unique within the organization
phone    optional, max 30, same pattern as the prototype (/^[+\d][\d\s-]{5,29}$/)
email    optional, lower case, max 150
address  required, max 500
```

These are Form Request rules. The column definitions in `DATABASE_DESIGN.md` are unchanged (`code` is `VARCHAR(50)`, `address` is nullable `TEXT`); the Form Request is deliberately stricter than the column.

Tests:

```text
Administrator can list, view, add, edit, activate, deactivate and transfer main
Pharmacist and Cashier get 403 on every /branches route
Code is upper-cased and unique per organization (the same code is allowed in another organization)
Field rules above, including required address and the maximum lengths
A second main branch cannot exist; a transfer leaves exactly one main
The main branch cannot be deactivated
A branch with active assigned staff cannot be deactivated
Another organization's branch returns 404
Submitted organization_id and status values are not trusted
Editing or deactivating a branch never changes existing transactions' branch
Success toast appears only after the change is saved
Failed validation reopens the same modal with errors and old input
```

Acceptance:

```text
Administrator manages branches through /branches
Exactly one main branch at all times
Non-administrators are blocked server-side
```

---

# 33. PHASE L4 — Categories

Integrate Medicine Categories first because Medicines depend on them.

Implement:

```text
index
create
store
edit
update
status/deactivate/delete only if approved
search
pagination
```

Also build the **shared CSV import mechanism** here (parser, preview, confirm, headers-only template download) and use it for categories. It follows the CSV Import Contract in `AGENTS.md` §67. Later phases reuse it; they must not write a second parser or preview.

Scope by:

```text
organization_id
```

Acceptance:

```text
real DB data only
no hardcoded category business data
correct validation
correct permissions
```

Shared CSV import tests (written once here, reused by L5-L7):

```text
permissions (import and template follow the module's Add permission)
organization isolation
file limits (2 MB, 1,000 data rows)
malformed files and bad headers
duplicate rows (against the organization and within the file)
a failed transaction saves nothing
another user cannot confirm an upload
an expired upload is rejected
uploading a new CSV deletes expired CSV files and keeps unexpired ones belonging to other users
```

---

# 34. PHASE L5 — Medicines

Implement Medicine master data.

Important architecture:

```text
Medicine ≠ Batch
```

Do NOT place:

```text
current stock
expiry date
batch number
purchase cost
```

directly on Medicine if the approved database assigns those to batches/transactions.

Implement:

- CRUD;
- category relationship;
- active status;
- selling price;
- reorder level;
- search/filter/pagination;
- CSV import, reusing the shared mechanism built in L4 (no second parser or preview).

Duplicate medicine rule: a duplicate is the same name, strength and dosage form (case-insensitive) within the organization. It applies to both the Add/Edit Form Request and CSV import. It is validation only; do not add a unique index. L5 keeps two requests from both saving one by re-checking under a lock on the organization row (decision D12). There is no delete route or button for medicines (D12).

Acceptance:

```text
Medicine CRUD works
stable IDs used
historical Sales not affected by future price changes
```

CSV import tests specific to medicines:

```text
unknown category_name is rejected
inactive category_name is rejected
a category is never created by a medicine import
Pharmacist imports are always Active; only Administrator can set status
```

---

# 35. PHASE L6 — Suppliers

Implement Supplier master.

Scope:

```text
organization_id
```

Implement:

```text
CRUD
search
filter
pagination
status if approved
```

Supplier changes must not rewrite historical Purchase snapshots/relationships improperly.

Also add supplier CSV import, reusing the shared mechanism built in L4 (no second parser or preview). It is Administrator-only, like Add Supplier.

Built in L6 as `Procurement → Suppliers` at `/suppliers`; see decision D13.

---

# 36. PHASE L7 — Customers

Implement Customer master.

Scope:

```text
organization_id
```

Preserve:

```text
Walk-in Customer = customer_id NULL
```

Do NOT create a fake Walk-in Customer row unless later deliberately approved.

Also add customer CSV import, reusing the shared mechanism built in L4 (no second parser or preview). Imported customers are Active.

Built in L7 as `Customers` at `/customers` (full pages, no delete, no uniqueness rule); see decision D14.

Acceptance:

```text
Customer CRUD works
Walk-in Sale works with NULL customer
Customer history resolves correctly
```

CSV import tests specific to customers:

```text
Cashier imports do not set notes (Administrator and Pharmacist imports may)
```

---

# 37. PHASE L8 — Users & Staff

Integrate Users & Staff after authentication foundation is stable.

Implement:

- create staff;
- edit approved fields;
- role assignment;
- Branch assignment;
- activate/deactivate;
- search/filter;
- last-active-admin protection.

Rules:

```text
Admin
→ organization-wide

Pharmacist/Cashier
→ one active Branch
```

Never store:

```text
branch_id = "all"
```

Acceptance:

```text
inactive User cannot login
last active Admin protected
Branch reassignment affects future scope only
historical transactions unchanged
```

---

# 38. PHASE L9 — Purchases

Implement Purchase header/items.

Dependencies:

```text
Supplier
Medicine
Branch
User
```

Purchase belongs to:

```text
Organization
Branch
Supplier
Created By User
```

Statuses:

use approved values from DATABASE_DESIGN.md.

Important:

Purchase Branch becomes immutable after creation according to frozen architecture.

Built in L9 (decision D16): `/purchases` as full pages in the active branch, Create / Edit Draft / Cancel Draft, `PurchaseService` under a fixed lock order, `ReferenceNumberService`, exact integer-cent totals, and the purchase history in Supplier Details. Receiving was built in L10 (decision D17).

Acceptance:

```text
Purchase creation works
Purchase Items persist
Branch persists
supplier relationship correct
no stock changes yet until receiving
```

---

# 39. PHASE L10 — Purchase Receiving / Batches

This is a critical transaction phase.

Implement:

```text
PurchaseReceivingService
```

Flow:

```text
Purchase
→ Purchase Items
→ Receive
→ Medicine Batch
→ PURCHASE_RECEIPT (direction IN) Stock Movement
→ Current Stock changes
```

Support multi-batch receiving.

Rules:

```text
Purchase Branch determines Batch Branch
Purchase Branch determines Movement Branch
active Branch switch must not redirect receiving
```

Use DB transaction.

Acceptance:

```text
one receive action
=
one consistent committed inventory result
```

Duplicate receiving must be blocked.

Built in L10 (decision D17): the receiving transaction is `PurchaseService::receive()` (not a separate `PurchaseReceivingService`: it shares the purchase lock helpers, so the one lock order lives in one class), the rules are `App\Support\ReceivingFieldRules`, the page is `PurchaseReceivingController` with `ReceivePurchaseRequest`.

---

# 40. Medicine Batch Model

Batch must preserve:

```text
organization_id
branch_id
medicine_id
purchase_item/source relationship
batch_number
expiry_date
quantity_received
quantity_remaining
purchase_cost where approved
```

Expired is derived from:

```text
expiry_date
```

Do not persist a manual `expired = true/false` flag or an `Expired` batch status. Depleted state is derived from `quantity_remaining = 0`. The MVP has no stored batch status column.

---

# 41. PHASE L11 — Stock Movements / Current Stock

Split by decision D18 into L11A (read-only: Current Stock, Stock Details, the Batch Details modal, the ledger and its
indexes; built) and L11B (Opening Stock, adjustments and write-offs). The stock rule lives in `App\Support\CurrentStock`.

Implement immutable movement ledger.

Examples:

```text
PURCHASE_RECEIPT (IN)
SALE (OUT)
ADJUSTMENT_IN
ADJUSTMENT_OUT
EXPIRED / DAMAGED (write-off, OUT)
```

Current Stock should be derived from controlled inventory state.

Do NOT implement free-edit stock.

Rules:

```text
Movement Branch = Batch Branch = source transaction Branch
```

Opening stock should use:

```text
ADJUSTMENT_IN
Reason: Opening Stock
```

---

# 42. InventoryService Responsibilities

The Inventory service should centralize:

- stock availability;
- saleable stock;
- batch balances;
- stock adjustments;
- movement creation;
- expired exclusion rules.

Avoid rewriting inventory formulas independently in multiple controllers.

Since L11A (D18) the read side (saleable and physical stock, stock status, nearest valid expiry, expiry risk, the stock
cards) is `App\Support\CurrentStock`; the writing workflows (L11B adjustments, L12 checkout) live in their own services and
use the same saleable rule.

---

# 43. Physical vs Saleable Stock

Preserve distinction:

```text
Physical Stock
→ quantity physically present

Saleable Stock
→ quantity eligible for sale
```

Expired stock may still physically exist.

Expired stock must not be saleable.

---

# 44. PHASE L12 — POS / Sales / FEFO

This is one of the highest-risk phases.

Implement:

```text
SalesCheckoutService
```

Responsibilities:

```text
validate User
validate Organization
validate Branch
validate Medicine active state
validate quantities
calculate totals
resolve FEFO Batches
lock required rows
create Sale
create Sale Items
create sale_item_batches
create SALE (OUT) movements
create Receipt
commit atomically
```

Built in L12 (decision D20) as `App\Services\SaleCheckoutService` (the name the ROADMAP gives) with `App\Services\FefoAllocationService`; the lock order and every rule are in D20 and ROADMAP.md (L12).

---

# 45. FEFO Rule

Backend FEFO sequence:

```text
Current Organization
      ↓
Current/Transaction Branch
      ↓
Requested Medicine
      ↓
Eligible Batches
      ↓
Exclude expired / unsaleable
      ↓
Order by earliest expiry
      ↓
Allocate requested quantity
```

No cross-Branch borrowing.

---

# 46. Database Locking

During Sale checkout, use an appropriate locking strategy to prevent two Cashiers from overselling the same stock.

Conceptually:

```text
begin transaction
→ lock eligible batch rows
→ recalculate available quantity
→ allocate
→ save
→ commit
```

Do not rely on a quantity checked several seconds earlier in the browser.

---

# 47. Sale Model

Preserve:

```text
organization_id
branch_id
customer_id nullable
user_id
prescription_id nullable
reference
status
totals
payment method
payment values
timestamps
```

Use exact approved schema.

---

# 48. Sale Item Snapshot Rule

A Sale Item must snapshot historical commercial values needed to preserve the transaction.

Changing:

```text
Medicine Name
Current Selling Price
```

later must not rewrite historical Sale facts where snapshots are required.

---

# 49. Sale Item Batch Allocation

Preserve:

```text
sale_item_batches
```

because one Sale Item may be fulfilled from more than one Batch.

Do not simplify this relationship away.

---

# 50. Sale Status

Use approved statuses.

Frozen MVP:

```text
Completed
Cancelled
```

Do not add:

- refunds;
- partial refunds;
- credit sales;
- split payments;
- discounts;

unless approved later.

---

# 51. Payment Methods

Current MVP:

```text
Cash
Mobile Money
```

Mobile Money remains manual at this stage.

Do not integrate a payment gateway into pharmacy POS during initial backend conversion.

---

# 52. PHASE L13 — Receipts

Receipt should be generated from completed Sale.

Rule:

```text
one completed Sale
→ one Receipt
```

Receipt identity:

```text
Organization branding
+
historical Sale Branch
```

Never use current active Branch to determine an old Receipt's Branch.

---

# 53. Receipt Rendering Rule

Receipt data should resolve:

```text
Receipt
→ Sale
→ Branch
→ Organization settings
```

Changing Organization branding may update presentation.

Changing Branch context must not change historical Sale ownership.

---

# 54. PHASE L14 — Prescriptions / Dispensing

Implement Prescription records.

Creating/editing Prescription must have:

```text
0 stock effect
```

Dispensing must reuse:

```text
SalesCheckoutService
```

Do NOT create a second stock deduction engine.

Flow:

```text
Prescription
→ Dispense
→ Sale
→ FEFO
→ Sale Item Batches
→ SALE (OUT)
→ Receipt
```

Duplicate dispensing must be blocked.

**Built in L14 (decision D23):** dispensing is `SaleCheckoutService::dispense()`, the same checkout as the Point of Sale with one locked step (4b) for the prescription; at most one Completed sale per prescription, checked under that lock; cancelling the sale returns the prescription to Pending.

---

# 55. PHASE L15 — Alerts

Implement Low Stock and Expiry as derived queries/services.

Do NOT create mutable "alert records" unless there is a later clear need.

Low Stock:

```text
saleable stock
vs
reorder level
```

Per Branch.

Expiry:

```text
Batch expiry date
vs
central expiryWarningDays
```

**Built in L15 (decision D24):** no service and no alert records: Low Stock rows are `CurrentStock::lowStockAlerts()` (`addTo()` + Active + `whereStatus()`), Expiry rows are `CurrentStock::expiryAlerts()` (the branch's batches with stock left whose expiry is on or before `today + warning days`), and every card comes from `CurrentStock::summary()` (which gained `expiredBatches` and `unitsAtRisk`), with one "today" per request. All three roles, the active branch only; the Cashier gets "Awareness only". No index (EXPLAIN in D24).

---

# 56. Expiry Rules

Preserve:

```text
Expired
→ expiry_date < relevant current date boundary

Expiring Soon
→ within configured threshold
```

Changing warning days must NOT change:

- expiry date;
- stock quantity;
- movements;
- Branch;
- saleability rules except where already defined.

---

# 57. PHASE L16 — Dashboard

Only integrate Dashboard after core transactions exist.

Dashboard should consume real services/queries.

Do not store dashboard totals independently.

Examples:

```text
Today's Sales
Current Stock metrics
Low Stock count
Expiry count
Recent activity
```

All must derive from domain data.

---

# 58. PHASE L17 — Reports

Reports are read-only consumers.

Implement after source modules are stable.

Preserve:

```text
Current Branch
All Branches
```

for authorized reports.

`All Branches` means:

```text
all Branches in current Organization
```

Never platform-wide.

---

# 59. Report Service Principle

Centralize repeated reporting calculations.

Do not have:

```text
Dashboard revenue formula A
Sales Report revenue formula B
Export revenue formula C
```

where all should mean the same thing.

Reuse authoritative queries/services.

---

# 60. Report Immutability

Filtering, printing and exporting Reports must never modify transaction records.

---

# 61. PHASE L18 — Profile & Password

Implement self-service Profile.

Editable:

only approved own-profile fields.

Read-only:

```text
Role
Branch
Status
```

User cannot self-promote, self-reassign or reactivate themselves.

Password change:

```text
verify current password
validate new password
hash
save
invalidate/use appropriate session behavior
```

**As built in L18 (D27):** `/profile` for every role, own account only; the current password is verified (rate limited per user), the new one follows `UserFieldRules::passwordError()`, the hash comes from the model cast, the user's other sessions and remember-me token end, and this browser keeps a regenerated session id.

---

# 62. PHASE L19 — System Settings / Branding

Move centralized organization settings into backend persistence.

Settings include approved fields such as:

- Organization name;
- logo;
- slogan/tagline;
- Organization contacts;
- Receipt footer;
- expiry warning days;
- currency/timezone where applicable.

Do not duplicate Branch details into System Settings.

**As built in L19 (D28):** `/settings`, Administrator only, the frozen four forms: pharmacy name, phone, email and address; receipt header and footer; expiry warning days (1 to 365); the logo. Currency is shown read-only as UGX. Not editable: slogan (no column), the low-stock default, timezone, `organizations.name`, currency. The organization's phone, email and address appear only on this page; receipts print the branch's contact (D22).

---

# 63. Logo Storage

Use Laravel Storage.

Prefer storing:

```text
logo_path
```

rather than base64 blobs in settings.

Validate:

- file type;
- file size;
- image safety;
- replacement behavior.

When a logo is replaced, avoid leaving unnecessary orphan files where safe cleanup is possible.

**As built (L19, plan D28 decisions 2 and 3):** `logo_path` holds `logos/<organization id>/<random 40 characters>.<extension from the content>` on the private disk named by `BRANDING_DISK` (`config/branding.php`, default `local`; a private Laravel Cloud bucket in L21); `Brand::logoDisk()` refuses a public disk. Validated: required, a file, at most 1 MB, PNG / JPG / WEBP by content (`mimes`) and by file-name extension (`extensions`), at most 2000 × 2000 pixels; SVG and GIF refused. The file is stored before the transaction; the old file is deleted only after the new path is committed; a failed save deletes the new file; only files inside the organization's own `logos/<id>/` folder are ever deleted; a failed delete is logged. No re-encoding (L21 note). The logo is served only by `GET /branding/logo/{file}` (`branding.logo`), which serves the requesting organization's CURRENT file name only (404 otherwise) with `nosniff`, a long private cache and a sandbox CSP; `Storage::url()` is not used (on the private `local` disk it gave a `/storage/...` address that the framework refuses unsigned).

---

# 64. Branding Consumers

Central settings should drive:

```text
Sidebar
Login
Receipts
Reports
```

Favicon may remain a bundled static application asset unless deliberately made tenant-configurable later.

**As built (L19, plan D28):** the pharmacy name drives the page titles, the sidebar, the sign-in and forgot-password pages (`Brand`; a guest sees it only when exactly one organization exists), the reports print header and footer, the receipt and print pages (`ReceiptBranding`, read LIVE, D22) and the settings preview; the logo drives the sidebar, the sign-in pages, the receipt and print pages and the preview, all through `Brand::logoUrl()` (one method). The receipt header and footer drive the receipt and print pages. A change shows on the next page load everywhere and never changes a receipt's numbers, money, branch or items. The favicon stays the bundled `JOCINA_logo.png`.

---

# 65. Currency

Current MVP should remain:

```text
UGX
```

Do not pretend to support multiple currencies by changing a label.

Multi-currency accounting is deferred.

---

# 66. Timezone

Use the explicitly configured application timezone, `Africa/Kampala`. Expiry and other date-based rules compare against the current date in that timezone.

Store timestamps consistently.

Render using the approved local context.

Do not rewrite historical timestamps when display settings change.

---

# 67. PHASE L20 — Cross-Module Integration Audit

After all modules are connected:

run a complete Laravel + browser audit.

Cover:

```text
Authentication
Authorization
Organization isolation
Branch isolation
CRUD
Purchasing
Receiving
Inventory
FEFO
Sales
Receipts
Prescriptions
Alerts
Reports
Users
Profile
Settings
Branding
Responsive UI
Printing
```

This is the backend equivalent of the Phase 18 frontend certification.

**Split (D29) into L20A (the data audit) and L20B (the browser review and the test fixes).**

**As built for L20A (D29):** `App\Support\IntegrityAudit` checks the stored data against what the writers promise, one organization at a time: Batch ledger, Movements, Sales, Prescriptions, Purchases, Reference numbers, Organization links and Settings. Each check is a few grouped queries that return only the broken rows, plus problem lines with ids, reference numbers, statuses, movement types and counts only. The class has three callers. Pest proves each check with clean data and one broken row per problem kind (`tests/Feature/Audit/`). `php artisan pharmacare:audit` runs the checks on a real database inside one read-only consistent snapshot. `scripts/concurrency-check.php` calls the class between its rounds, and round AU runs the command during checkouts and cancellations. Pest alone covers what the command cannot see: history is never rewritten (`HistoryNeverRewrittenTest`), and a busy day in two organizations and two branches reconciles every report, export, alert and dashboard figure against the module pages, with nothing crossing between organizations or branches (`BusyDayTest`). The findings, and the coverage map of the twenty areas above and of the Phase 18 spec, are in `docs/L20_AUDIT_FINDINGS.md`. Responsive UI and Printing are L20B.

**As built for L20B (D30):** Responsive UI and Printing are covered by the read-only sweep `tests/e2e-laravel/zz-audit-sweep.spec.cjs`, which runs last in every isolated run. It opens every page each role can reach (read from the role's own sidebar and account menu, the first record of each list and the links under it, the forbidden pages for a 403) at 1366, 768 and 390 px and in print media. It fails on a wrong status, a console or page error, a failed request, page-level sideways scroll, a phone menu that does not open, or the shell showing in print. The written checklist `docs/L20_BROWSER_REVIEW.md` is ticked by BaCorn on the practice database for what only a person can judge. L20B also fixed the two sign-in server errors and a third sign-in fault found on the way (F6, F12), the flaky `PurchaseDetailsTest`, `CurrentStockPageTest` and `StockDetailsTest` (F1, F3), the flaky modal specs through one shared `modalReady()` helper (F7), and `e2e-isolated.ps1 -Specs` with several specs plus `-RepeatEach` (F8). The browser review found no problem (F14). L20 is complete when L20B is signed off.

---

# 68. PHASE L21 — Pilot Hardening

Before JOCINA Pharmacy starts real use:

- remove demo data;
- create approved pilot records;
- configure backups;
- test restore;
- test printer;
- validate production environment;
- confirm role accounts;
- run stock-opening process;
- confirm Branch data;
- verify receipt formatting;
- verify error logging;
- verify deployment rollback procedure;
- run `php artisan pharmacare:audit` on production after the first real day (D29; read-only) and record every problem in `docs/L20_AUDIT_FINDINGS.md`.

Then use:

```text
docs/PILOT_EVALUATION_PLAN.md
```

as the operational pilot guide.

---

# 69. Database Migration Discipline

Migrations should be:

- small;
- ordered;
- reversible where practical;
- committed to source control.

Do not manually create production-only database columns outside migrations.

---

# 70. Seeder Strategy

`AGENTS.md` section 48 is the rule. In summary:

```text
Every environment:
  roles (Administrator, Pharmacist, Cashier)                      - L2

Local development and testing only (refuse to run in production):
  JOCINA Pharmacy, its system_settings row and Main Branch        - L1
  one fake .test user per role, passwords from .env or generated  - L2
```

Not seeded: categories, medicines, batches, suppliers, customers, purchases, sales, receipts, prescriptions, stock movements, extra branches or extra users. Extra branches are created through Branch management. Sample data exists only in a separate, never-default `DemoDataSeeder` built from factories, and only when the developer asks for it in the current phase.

Do not seed fake production sales/purchases into the pilot environment.

---

# 71. Factories

Use factories for automated tests.

Factories are preferable to massive hardcoded test arrays.

Create factories for key models such as:

```text
Organization
Branch
User
Medicine
Supplier
Customer
Purchase
Batch
Sale
Prescription
```

as needed.

---

# 72. Eloquent Relationship Integrity

Define relationships clearly.

Examples:

```text
Organization hasMany Branches
Organization hasMany Users
Organization hasMany Medicines

Branch belongsTo Organization

Purchase belongsTo Organization
Purchase belongsTo Branch
Purchase belongsTo Supplier
Purchase hasMany PurchaseItems

Medicine hasMany Batches

Sale belongsTo Branch
Sale hasMany SaleItems
Sale hasOne Receipt

SaleItem belongsToMany / allocation relation with Batches through sale_item_batches
```

Use exact implementation according to final schema.

---

# 73. Route Model Binding Safety

Do not allow route model binding to expose records across Organizations.

Example risk:

```text
/sales/123
```

must not return Sale 123 just because it exists.

It must also be authorized within current Organization/role/Branch scope.

---

# 74. Query Scoping

Every tenant-owned query should be Organization-scoped.

Avoid raw usage like:

```php
Sale::findOrFail($id);
```

without subsequent authorization/scoping.

Use consistent scoped queries/policies.

**Scoping mechanism (decided):** explicit Eloquent query scopes, for example `forOrganization()`, together with policies. No hidden global scopes. Every tenant-owned query visibly calls its scope, and the high-risk tests prove that cross-organization and cross-branch access is blocked. The scope helpers are introduced in L1 and used by every later module.

---

# 75. Soft Deletes

Use soft deletes only where they genuinely help preserve lifecycle history.

Do not apply soft deletes to every table automatically.

Never casually delete transaction history such as:

```text
Sales
Stock Movements
Receipts
```

Historical integrity is more important than CRUD convenience.

---

# 76. Reference Number Generation

References such as:

```text
PUR-
SAL-
RCP-
PRE-
```

must be generated server-side.

Requirements:

- unique within intended scope;
- safe under concurrency;
- not based solely on browser logic;
- unique per organization (composite unique index with `organization_id`), with one sequence per organization, reference type and calendar year;
- no separate counter table in the MVP.

Do not rely on JavaScript to create final references.

---

# 77. Money Storage

Use:

```text
DECIMAL(15,2)
```

or the approved database specification.

Do NOT use floating-point types for money.

---

# 78. Date Handling

Use proper database date/datetime types.

Avoid storing dates as arbitrary display strings.

Example:

```text
expiry_date
```

must be queryable as a real date.

---

# 79. Stock Quantity Types

Use suitable numeric types consistent with whether products are sold only in whole units or may later support fractional quantities.

Follow approved MVP rules.

Do not silently change quantity semantics during integration.

---

# 80. Error Handling

Users should receive clear safe errors.

Examples:

```text
Insufficient stock
Purchase already received
Prescription already dispensed
Inactive account
Unauthorized action
Validation failed
```

Do not expose:

- stack traces;
- SQL errors;
- internal filesystem paths;

in production.

---

# 81. Toast Integration

Preserve the frozen toast UI.

Backend success/failure should trigger the existing toast system.

Rules:

```text
successful database commit
→ success toast

validation/business failure
→ no false success toast
```

---

# 82. Optimistic UI Caution

Avoid showing final success before the backend transaction commits.

Example:

Do NOT show:

```text
Sale Completed
```

until Laravel confirms the Sale transaction succeeded.

---

# 83. Pagination

Use Laravel pagination for real datasets.

Preserve the frozen table UI.

Filters should integrate with pagination consistently.

Keep query strings where useful.

---

# 84. Search

Use backend search for production records once datasets are database-backed.

Avoid loading all records into the browser simply to filter them.

---

# 85. Sorting

Server-side sorting is preferable for large operational tables.

Whitelist sortable fields to avoid unsafe dynamic query behavior.

---

# 86. File Upload Security

For logo and future attachments:

- validate MIME/type;
- limit file size;
- generate safe filenames;
- store outside source code;
- never trust original filename;
- prevent executable upload abuse.

Laravel Cloud's filesystem is not persistent and is not shared between replicas. Read and write uploaded files (including temporary CSV files) only through Laravel's `Storage` facade and a configured disk, never a hard-coded local path. Production uses Laravel Cloud object storage. The S3 Flysystem package it needs is added only with approval, in the first phase that uploads a file (L4).

---

# 87. CSRF

Use Laravel CSRF protection for state-changing web forms.

Do not disable CSRF just to make forms easier.

---

# 88. Mass Assignment

Use deliberate model fillable/guarded strategy.

Do not treat:

```php
protected $guarded = [];
```

as automatically appropriate for every production model.

Sensitive fields such as:

```text
organization_id
role
status
branch_id
password
```

should be assigned carefully through trusted backend logic.

---

# 89. Logging

Use structured logs for technical failures.

Avoid logging:

- plaintext passwords;
- authentication tokens;
- unnecessary customer/prescription details.

Critical transaction failures should include enough safe context to diagnose issues.

---

# 90. Audit Trail

Before commercial launch, consider a focused audit log for critical actions.

Candidates:

```text
User role/status change
Branch reassignment
Stock adjustment
Purchase receiving
Sale cancellation
Settings changes
```

Do not block pilot completion on a massive enterprise audit system.

---

# 91. Testing Layers

Use three complementary layers.

## 91.1 Unit Tests

For isolated logic such as:

```text
expiry classification
reference generation
money calculations
```

## 91.2 Feature Tests

For:

```text
authentication
authorization
CRUD
tenant/Branch scoping
business workflows
database state
```

## 91.3 Playwright E2E

For:

```text
real browser flows
responsive behavior
modals
printing
navigation
role UI
frontend/backend integration
```

---

# 92. High-Priority Automated Tests

Must include:

```text
Inactive user cannot login
Cashier cannot access Settings
Pharmacist cannot access Users
Admin can switch valid Branch
Cashier cannot switch Branch
Purchase receiving credits correct Branch
Duplicate receiving blocked
Expired stock excluded from saleable stock
FEFO uses correct Branch
Cross-Branch stock borrowing blocked
Double Sale submission blocked
Receipt uses historical Sale Branch
Prescription creation has zero stock effect
Duplicate prescription dispensing blocked
User reassignment does not rewrite history
Settings changes do not rewrite Branch data
```

---

# 93. Concurrency Tests

Where practical, test:

```text
two Sales competing for same stock
two receiving requests
duplicate checkout submit
duplicate dispensing submit
```

The database must protect integrity even when the UI behaves unexpectedly.

**As built:** `scripts/concurrency-check.php` runs these with real parallel processes on `pharmacare_test` (it wipes it): rounds A-F purchases (D16), G-K receiving (D17), L-Q stock adjustments (D19), R-Z checkouts (D20), AA-AG sale cancellations (D21), AH-AP prescriptions and dispensing (D23), AQ-AR My Profile against the Users edit and a deactivation (D27), AS-AT System Settings: logo uploads, Remove Logo and the other settings forms (D28), AU the integrity audit command during checkouts and cancellations (D29). Since L20A the books are checked between the rounds by `App\Support\IntegrityAudit`. The next new round is **AV**.

---

# 94. Production Configuration

Before pilot:

```text
APP_ENV=production
APP_DEBUG=false
```

Use secure secrets.

Configure:

- database;
- mail if used;
- storage;
- session driver;
- queue if used;
- scheduler if used;
- logging.

On Laravel Cloud (decided): MySQL 8.4, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=sync` (no jobs table), uploads through the `Storage` facade on object storage. Roles must exist in production (the roles seeder runs in every environment); the local/testing setup seeder and test users must not run there. The first production administrator is still decided in L21.

---

# 95. HTTPS

Pilot production should use HTTPS.

Do not send login credentials over plain HTTP on a public network.

---

# 96. Session Security

Use secure session configuration appropriate to deployment.

Verify:

- logout invalidates session appropriately;
- session regeneration on login;
- protected pages unavailable after logout;
- CSRF works.

---

# 97. Backups

Before pilot:

```text
Automated database backup
Uploaded file backup
Retention policy
Restore test
```

A successful restore test is mandatory before commercial onboarding.

On Laravel Cloud, use the platform's managed database backups and object-storage durability as the starting point, then prove a restore. Do not rely on the application filesystem for anything that must survive a deploy.

---

# 98. Deployment Workflow

Use a repeatable deployment process.

Recommended conceptual flow:

```text
Develop
→ Test
→ Commit
→ Backup
→ Deploy
→ Migrate
→ Clear/warm caches as required
→ Smoke test
→ Monitor
```

Do not edit production source files manually as normal practice.

On Laravel Cloud, migrations run as a deploy command (`php artisan migrate --force`). The roles seeder must have run in production before the first login. The seeders that create the organization, branch and test users never run there.

---

# 99. Rollback Strategy

Before high-risk releases:

- database backup;
- previous application version;
- migration awareness;
- rollback procedure.

Not every database migration can be safely reversed after production data transforms, so plan carefully.

---

# 100. Pilot Data Migration

The approved frontend CSV contract covers only categories (`name,description,status`), medicines (`name,generic_name,category_name,dosage_form,strength,unit,selling_price,reorder_level,description,status`), suppliers (`name,contact_person,phone,email,address,notes,status`), and customers (`name,phone,email,address,notes`). Future server import must retain these column names. Resolve `category_name` to `medicine_category_id` within the organization; reject unknown or inactive categories. Server validation is authoritative and must enforce module permissions, field rules, duplicates, limits, and secure upload handling. Execute each import in one database transaction. Enforce Organization isolation while keeping these four master-data types shared across branches. Stock and batch import is deferred; if later approved, it must go through an approved stock operation.

The binding rules for this import (flow, limits, storage, permissions, transaction) are in the CSV Import Contract, `AGENTS.md` §67.

If existing pharmacy records need importing, create deliberate import routines.

Do not paste large uncontrolled datasets directly into production tables.

Validate:

- Medicines;
- stock;
- expiry;
- Branch;
- Supplier;
- customer data;
- prices.

---

# 101. Data Cleanup Before Pilot

Remove:

- fake development Sales;
- fake Purchases;
- fake Receipts;
- duplicate test Customers;
- temporary Users;
- placeholder logos;
- debug records.

Keep seeders/factories for development environments only.

---

# 102. Opening Stock Cutover

Choose a cutover date/time.

At cutover:

```text
perform physical/approved stock count
→ enter controlled Opening Stock
→ verify Branch totals
→ start live transactions
```

Do not mix old and new stock methods indefinitely.

---

# 103. Pilot User Creation

Create real role accounts.

Example:

```text
Pharmacy Administrator
Pharmacist
Cashier
```

Avoid shared accounts where possible.

Individual accounts improve accountability.

---

# 104. Laravel Integration Acceptance Standard

A module is not "integrated" merely because data saves.

Each module must pass:

```text
CRUD/operation
validation
authorization
organization scope
Branch scope where applicable
persistence
reload
responsive UI
toast behavior
cross-module consistency
automated tests
```

---

# 105. Module Freeze Rule

After a backend module passes its integration audit:

```text
freeze behavior
```

Avoid casually changing it while integrating later modules.

This mirrors the successful frontend phase approach.

---

# 106. Recommended Per-Module Integration Pattern

For each module:

```text
Phase A — Documentation Review
Phase B — Database/Model Review
Phase C — Route/Controller/Service Integration
Phase D — Validation
Phase E — Authorization
Phase F — Blade Data Binding
Phase G — CRUD/Workflow Testing
Phase H — Cross-Module Reconciliation
Phase I — Playwright Audit
Phase J — Freeze
```

This should become the standard implementation discipline.

---

# 107. Backend Integration Order Rationale

The order intentionally moves from low-risk dependencies to high-risk transactions.

Example:

```text
Categories
→ Medicines
→ Suppliers
→ Purchases
→ Receiving
→ Inventory
→ Sales
```

This prevents POS from being built on unstable inventory foundations.

---

# 108. Do Not Implement Reports First

Reports are consumers.

They should be integrated after reliable transactional sources exist.

Otherwise developers are tempted to recreate fake report data.

---

# 109. Do Not Implement Dashboard Totals First

Dashboard metrics should be derived from actual domain data.

Do not create independent counters/totals that later require reconciliation.

---

# 110. Do Not Implement Subscriptions Yet

During this backend plan:

```text
Subscriptions = DEFERRED
Platform Administrator = DEFERRED
Multi-tenant customer onboarding = DEFERRED
Payment gateway = DEFERRED
```

However:

```text
Organization ownership = IMPLEMENT EARLY
```

This is the bridge between today's pilot and tomorrow's SaaS.

---

# 111. Do Not Add Tenant Switcher

The JOCINA pilot does not need a tenant selector.

A Pharmacy user belongs to JOCINA.

Future Platform Administration will manage multiple Organizations separately.

---

# 112. Future SaaS Compatibility Checkpoints

At major backend milestones verify:

```text
Does this table belong to Organization?
Does this record also belong to Branch?
Can another Organization ever see it?
Would adding Pharmacy #2 require redesign?
```

If the answer indicates future leakage, fix the ownership model early.

---

# 113. Branch Historical Integrity

Changing a User's Branch later must not rewrite:

```text
old Sales
old Purchases
old Receipts
old Prescriptions
old Movements
```

Transactions must snapshot/store their actual Branch ownership.

---

# 114. User Historical Integrity

Deactivating or editing a User must not break historical references.

Old transactions should still show who processed them.

---

# 115. Master Data Historical Integrity

Deleting referenced Medicine/Supplier/Customer records can break history.

Prefer:

```text
inactive/status lifecycle
```

where appropriate.

Hard deletion should be restricted once records are referenced by transactions.

---

# 116. Reference Integrity

Foreign keys should be used where appropriate.

Examples:

```text
purchase_items.purchase_id
medicine_batches.medicine_id
stock_movements.batch_id
sale_items.sale_id
sale_item_batches.sale_item_id
receipts.sale_id
prescription_items.prescription_id
```

Do not replace stable IDs with display-name matching.

---

# 117. Cascades

Use cascade deletes carefully.

Avoid cascading deletion from:

```text
User
Medicine
Supplier
Customer
```

into historical financial/inventory records.

Historical records should survive entity deactivation.

---

# 118. Report Export

If CSV/PDF export is added during backend integration:

- scope correctly;
- authorize;
- preserve Branch filters;
- avoid leaking other Organization data;
- do not mutate records.

---

# 119. Print Behavior

Keep receipt/report print styles validated.

Backend integration must not reintroduce:

- giant logo;
- wrong Branch identity;
- sidebar in print;
- broken whitespace;
- stale branding.

---

# 120. Browser Identity

Preserve:

```text
favicon
[Page Name] | JOCINA Pharmacy
```

or final approved organization-aware convention.

Do not accidentally hardcode obsolete titles during Blade conversion.

---

# 121. Error Pages

Provide consistent:

```text
403
404
419
500
```

experiences appropriate to the UI.

Do not expose debug information in production.

---

# 122. Unauthorized vs Missing

Return proper authorization behavior.

Do not deliberately return another tenant's record details in an error message.

For future multi-tenancy, consider safe record-not-found behavior where appropriate.

---

# 123. Rate Limiting

Apply sensible rate limiting to:

- login attempts;
- password endpoints;
- future public APIs.

Do not aggressively rate-limit normal POS operations without reason.

---

# 124. Queues

Do not require queues for basic transaction correctness.

Queues may later handle:

- email;
- heavy exports;
- notifications;
- background reports.

Core Sale/stock commit must not depend on an unreliable background job.

---

# 125. Scheduler

Laravel Scheduler may later handle:

- expiry reminders;
- subscription reminders;
- scheduled backups/report notifications.

Do not use Scheduler as the only source of truth for expiry/subscription access.

---

# 126. Performance Considerations

Before pilot, monitor:

- slow queries;
- N+1 queries;
- heavy Report queries;
- POS search response;
- inventory lookup.

Use eager loading and indexes deliberately.

Do not prematurely over-engineer caching.

---

# 127. Caching

Use caching only when measurements justify it.

Never cache stock in a way that can become inconsistent with transaction commits.

If caching reference/master data later, define invalidation clearly.

---

# 128. Indexing

Likely useful indexes include:

```text
organization_id
branch_id
status
created_at
medicine_id
expiry_date
reference
```

Composite indexes should follow actual query patterns.

---

# 129. Search Scalability

For pilot size, normal indexed SQL search may be sufficient.

Do not introduce Elasticsearch or another search infrastructure prematurely.

---

# 130. API Strategy

The initial Laravel product can remain server-rendered Blade.

Do not build a separate SPA API merely because future React/Flutter clients may exist.

When a mobile/API requirement becomes real, expose a deliberate versioned API.

---

# 131. Mobile Future-Proofing

Keep business logic in backend services.

This allows a future React Native/Flutter application to reuse:

```text
same Sales rules
same Inventory rules
same authorization
same Organization/Branch scope
```

without duplicating business logic.

---

# 132. Security Review Before Pilot

Perform at minimum:

```text
Authentication test
Authorization test
CSRF test
ID tampering test
Branch tampering test
File upload test
Input escaping test
Session test
Password test
Production debug test
```

---

# 133. Security Review Before SaaS

Before Pharmacy #2:

add dedicated cross-tenant tests.

Test all major models for Organization isolation.

---

# 134. Documentation During Integration

Keep docs updated when architecture genuinely changes.

Relevant files:

```text
DATABASE_DESIGN.md
ROLE_PERMISSION_MATRIX.md
SRS.md
SAAS_EVOLUTION_PLAN.md
PILOT_EVALUATION_PLAN.md
LARAVEL_BACKEND_INTEGRATION_PLAN.md
```

Do not let code silently diverge from documented ownership rules.

---

# 135. Change Decision Log

For significant backend changes, record:

```text
Decision
Reason
Affected modules
Migration impact
Frontend impact
SaaS impact
```

This can be a lightweight ADR/decision log.

## Decision log

**D1 — Hosting, database and filesystem (approved)**

```text
Decision:   Host on Laravel Cloud. MySQL 8.4 LTS for development, testing and production
            (mysql connection; local databases pharmacare and pharmacare_test; no SQLite or
            MariaDB). SESSION_DRIVER=database and CACHE_STORE=database in every non-test
            environment. Queue stays sync (no jobs table). Files only through the Storage
            facade and a configured disk; production uses Laravel Cloud object storage.
Reason:     Laravel Cloud's filesystem is not persistent and is not shared between replicas.
            MySQL matches production, and SQLite ignores lockForUpdate().
Affected:   L1 (migrations, config, test safeguard), L4 and later uploads, CSV import,
            L19 logo, L21 deployment and backups.
Migration:  Adds the framework tables sessions, cache and cache_locks in L1. They are
            infrastructure, not business tables; the 19 approved tables are unchanged.
            The default Laravel users migration is removed in L1; users is created in L2.
Frontend:   None.
SaaS:       None. Object storage and database sessions suit multiple replicas.
```

**D2 — password_reset_tokens is not created (approved)**

```text
Decision:   No password_reset_tokens table. The forgot-password screen stays presentation only.
Reason:     Password reset email delivery is outside the MVP (MVP_SCOPE.md; SRS.md says
            delivery may be implemented later).
Affected:   L2, L8, L18.
Migration:  None.   Frontend: None.   SaaS: revisit when reset delivery is approved.
```

**D3 — Scoping mechanism (approved)**

```text
Decision:   Explicit Eloquent query scopes (for example forOrganization()) plus policies.
            No hidden global scopes.
Reason:     Visible, testable scoping; no query silently changes behaviour.
Affected:   Every tenant-owned model, from L1.
Migration:  None.   Frontend: None.   SaaS: the same scopes carry into the multi-tenant phase.
```

**D4 — Branch Management phase L3B and field rules (approved)**

```text
Decision:   Add Phase L3B (Branches at /branches, Administrator only). Field rules:
            name required max 150; code required, upper case, max 20, unique per
            organization; phone optional max 30 with the prototype pattern; email optional,
            lower case, max 150; address required max 500.
Reason:     Branch management is an approved feature that had no phase, route or permission row.
Affected:   L3B, INFORMATION_ARCHITECTURE.md, ROLE_PERMISSION_MATRIX.md, FRONTEND_INVENTORY.md.
Migration:  None. Form Request rules are stricter than the columns (code VARCHAR(50),
            address nullable).   Frontend: as the prototype.   SaaS: None.
```

**D5 — Clean seeding and one initial branch (approved)**

```text
Decision:   Seed only what AGENTS.md section 48 allows. The fictional second branch is removed
            from every description of seeded or initial data.
Affected:   L1, L2, section 70, README, ROADMAP, SAAS_EVOLUTION_PLAN, PILOT_EVALUATION_PLAN.
Migration:  None.   Frontend: None.   SaaS: None.
```

**D7 — L1 seed values and status representation (approved)**

```text
Decision:   Organization slug jocina-pharmacy; main branch code MAIN; system_settings
            expiry_warning_days 30 (currency UGX). Active/Inactive is stored as
            VARCHAR(20) and cast to the string-backed enum App\Enums\RecordStatus.
            The local setup seeder finds the main branch by organization and
            is_main = true (not by code), so an edited code or name never causes a
            second branch.
Reason:     The documents named the organization, branch name and currency but not these values.
Affected:   L1 seeder and factories; later phases reuse RecordStatus.
Migration:  None.   Frontend: None.   SaaS: None.
```

**D6 — Breeze, Tailwind and Alpine removal moves before L1 (approved)**

```text
Decision:   Remove them as a separate approved task before L1.
Reason:     The Breeze code and tests depend on the default users table that L1 removes.
Affected:   L1, L2.   Migration: None.   Frontend: None.   SaaS: None.
```

**D8 — L2 authentication, authorization and shell decisions (approved)**

```text
Decision:   1. Test users admin/pharmacist/cashier@jocina.test (usernames admin, pharmacist,
               cashier); passwords from SEED_ADMIN_PASSWORD, SEED_PHARMACIST_PASSWORD,
               SEED_CASHIER_PASSWORD via config/seed.php, generated and printed once if empty.
            2. Remember me works with Laravel's remember token, limited to 7 days.
            3. Login: 5 failed attempts per minute per identity + IP. POST /forgot-password
               is rate limited too.
            4. Login is refused (generic message) if the user, role or organization is
               inactive, or a Pharmacist/Cashier has no branch or an inactive branch. Mid-session
               the same users are logged out on the next request. An Administrator is NOT
               logged out for an inactive branch: they fall back to the active main branch.
            5. An Administrator starts on their assigned active branch, else the main branch.
            6. Forgot password says reset by email is not available and to ask the
               administrator; nothing is sent or stored.
            7. Sidebar items without a page are keyboard-accessible, styled as in the
               prototype, and show the toast "<Name> is not available yet."
            8. Empty dashboard values show "—" with the prototype's empty states.
            9. Guest pages use system_settings name/logo only when exactly one organization
               exists; otherwise the prototype default brand. Error pages need no database,
               session or user.
            10. Cashier sidebar follows ROLE_PERMISSION_MATRIX §29: no Reports, no
               Prescriptions (resolves the open item "Cashier access to Reports and
               prescriptions").
            The shared shell (layout, sidebar, topbar, footer, toast) is started in L2; L3
            extends it. The /users 403 test uses a test-only route in L2 and must be
            repeated on the real route in L8.
Reason:     The documents left these open.
Affected:   L2, L3, L8.   Migration: roles, users.   Frontend: shell and auth
            pages converted to Blade.   SaaS: guest branding rule avoids showing one tenant's
            brand when several exist.
```

**D9 — L3 shared components, feedback and view folders (approved)**

```text
Decision:   1. Views are organised by FEATURE, not by role (inventory/, procurement/,
               sales/, administration/, dashboard/ ...). Role differences use permission
               checks; genuinely different screens (the dashboards) are separate files in
               the feature folder. Folders are created only when they hold a file.
               resources/views/admin/ (five empty files) was deleted.
            2. Shared anonymous Blade components in resources/views/components: page-header,
               stat-card, filter-bar, table-card (+ vendor/pagination/app), status-badge,
               empty-state, form/input, form/select, form/textarea, form-modal,
               modal-button and confirm-form. Their small vanilla script is
               public/assets/js/forms.js. No new package or framework.
            3. The component preview page (/_preview/components) replaces the temporary
               foundation-check page. It and its demo POST/PUT/PATCH routes exist only in
               local and testing, require sign-in as Administrator, validate and flash a
               toast, and never write a record. A middleware also answers 404 anywhere
               else, before sign-in.
            4. Modal forms post hidden _modal (form name) and _record (integer id). Field
               errors and old input show only in the modal whose name matches, so other
               forms stay clean. A failed edit rebuilds its action with route() from the
               integer id; the update route still scopes and authorizes the record. Edit
               buttons carry only the named form fields, escaped, set as field values.
               Add always opens with defaults and no errors; Edit of another record shows
               its own values; the failed record keeps its old input and errors.
            5. The shared toast partial shows the one "Please correct the highlighted
               fields." error toast whenever a modal form (posting _modal) fails
               validation, so controllers and Form Requests need no extra code. The sign-in
               pages post no _modal and keep their own inline errors.
            6. Filters are normal GET forms. Search submits with Enter or a visible Search
               button, status submits on change. This is a DELIBERATE difference from the
               live-updating prototype (a request per keystroke is not wanted). No noscript
               fallback.
            7. A sidebar item stays active on nested routes of its module: route
               `categories.index` is also active on `categories.*`. The sidebar is still
               defined only in App\Support\Navigation.
            8. Generic CSS (.page-header, .summary-grid, .filter-actions, .row-actions) was
               added to components.css; categories.css and branches.css are unchanged.
               Where they differed, the categories values were kept.
            9. LoginRequest: an unknown user costs one Hash::make, equal to one Hash::check
               for a wrong password (was two operations).
Reason:     One mechanism per concern, built once before L3B and L4 use it.
Affected:   L3, L3B, L4 and every later module screen.   Migration: None.
            Frontend: components and forms.js added; foundation-check page removed.
            SaaS: None.
```

**D10 — L3B Branch management decisions (approved)**

```text
Decision:   1. Branches at /branches, Administrator only (role middleware + BranchPolicy). {branch} is bound
               to the Administrator's own organization only (Route::bind): another organization's
               branch is a 404. No delete route, no details page; Details is a modal.
            2. BranchService locks ALL of the organization's branch rows (in (organization_id, code) index order since L9, Branch::lockAllOf) inside one
               transaction and checks the rules under the lock: exactly one main branch, only an active
               branch can be main, the main branch cannot be deactivated, a branch with active assigned
               staff cannot be deactivated. A submitted is_main=0 on the main branch is refused; an
               absent box (disabled) changes nothing. Status changes only through Activate/Deactivate,
               which are safe to repeat (an "already active/inactive" info toast, never a flip).
            3. A deactivation refused by a business rule uses a WARNING toast, as the frozen screen does.
               This is a stated exception to AGENTS.md section 57 (which names an error toast for a
               failed operation). Unexpected failures still use the error toast. The row button shows
               the same warning at once (server-rendered data-blocked-message); the server enforces it anyway.
            4. Shared fixes: x-form.checkbox; display-only fields (status, main lock) always come from the
               saved record, never from old input; the main box is locked only for the current main branch,
               otherwise a failed submit keeps what was ticked; ListFilter reads search/status as plain
               text only and escapes LIKE wildcards; Navigation::isActive() widens only for .index routes;
               opt-in component props (status-badge :icon, empty-state :card, class on page-header and filter-bar).
            5. Browser specs that write records run only through scripts/e2e-isolated.ps1 (named e2e-branches.ps1 until L4, see D11): it sets its
               own environment (pharmacare_test, APP_ENV=testing), asks the database server what it is
               connected to before migrating, starts its own server (artisan serve --no-reload, port 8001),
               signs in once with random seeded passwords to prove the server uses that database, and
               restores everything in finally. In that mode Playwright starts no server of its own.
            6. REQUIREMENT FOR L8 (Users): assigning, moving or reactivating a user must lock the branch
               row (SELECT ... FOR UPDATE) and re-check that the branch is active inside the same
               transaction, so it cannot race a branch deactivation. BranchService takes the same
               locks, which is what makes the two exclude each other.
Reason:     The rules must hold when two requests arrive at once; the frozen screen's warning behaviour is kept.
Affected:   L3B, L8, shared components, playwright.config.cjs.   Migration: None.
            Frontend: branch-details.js added; branches.css gained a few rules.   SaaS: None.
```

**D11 — L4 Categories and the shared CSV import (approved)**

```text
Decision:   1. Categories at /categories, view inventory/categories/index.blade.php. Administrator:
               list, add, edit, activate/deactivate, import CSV, template. Pharmacist: list, search, filter and
               details only. Cashier: 403 (ROLE_PERMISSION_MATRIX.md section 8 ranks above
               INFORMATION_ARCHITECTURE.md, which said "Cashier: View" and was corrected). Add, Edit and Details
               are modals (plan section 33 listed create/edit pages; the frozen screen uses modals). No delete
               route. {category} is bound like {branch}: 403 for non-administrators before any lookup, 404 for
               another organization's category. Activate/deactivate is one conditional UPDATE, safe to repeat.
            2. One set of field rules (App\Support\CategoryFieldRules) is used by the Add/Edit Form Requests and by
               the CSV import. Names are trimmed and whitespace-collapsed (including non-breaking spaces), a
               description's line breaks count as one character, and "the same name" is decided by the database
               unique index (organization_id, name), including case and accents. A duplicate that slips past
               validation (two requests at once) is caught as a unique-key violation and shown as the normal
               duplicate message.
            3. The Medicines column and Medicine Count show a dash until L5; the medicines preview and the View
               Medicines button are left out until L5 (changes listed under L5 in ROADMAP.md).
            4. Shared CSV import (app/Services/CsvImport, config/csv_import.php, routes /imports/{module}):
               - The parser is a port of the prototype's state machine (PHP's fgetcsv()/str_getcsv() accept
                 malformed quotes). It rejects invalid UTF-8 and NUL bytes, and keeps the prototype's messages.
                 ROW NUMBERS DIFFER FROM THE PROTOTYPE: blank rows are counted, so the number shown is the row in
                 Excel (the prototype numbered after dropping blank rows).
               - File checks: the .csv extension, a text or usual CSV content type (finfo, including
                 application/vnd.ms-excel), at most 2 MB and 1,000 data rows; the content checks decide.
               - The preview runs the real import inside a transaction that is ALWAYS rolled back (try/finally),
                 so duplicates follow the database index and a preview never disagrees with the confirm. Only a
                 unique-constraint violation is caught per row; deadlocks and other errors are not swallowed.
                 CsvImportModule::createRecord() must only write to the database. A preview uses up
                 auto-increment ids (cosmetic).
               - Confirm sends only the upload's token. It checks the "already imported" marker first, takes a
                 cache lock, checks the session record (user, organization, module, token, 60 minutes), re-reads
                 and re-validates the file, saves the valid rows in one transaction (retried on deadlock) and
                 deletes the file. A stale token (a newer upload) imports nothing.
               - Files live on a private disk (CSV_IMPORT_DISK, default local); a public disk is refused. File
                 names carry their upload time, so expired files are found without opening them and are deleted
                 whenever a new CSV is uploaded. Uploads and confirms are rate limited.
               - A file over PHP's post_max_size cannot be answered with a redirect (the session has not started),
                 so errors/413 shows "The file is too large. CSV files must be 2 MB or smaller."
            5. league/flysystem-aws-s3-v3 ^3.0 was added (5 new packages, no upgrades) for Laravel Cloud object
               storage; on Cloud attach a PRIVATE bucket and set CSV_IMPORT_DISK to its disk name.
            6. The details-list styles moved from branches.css to components.css. scripts/e2e-branches.ps1 was
               renamed scripts/e2e-isolated.ps1 (it runs every module's specs; safety checks unchanged).
Reason:     Categories are the first master data and the CSV import must be written once for L5-L7.
Affected:   L4, L5-L7 (CSV import), plan section 33 and 86, INFORMATION_ARCHITECTURE.md section 11,
            UI_UX_SYSTEM.md (import modal), FRONTEND_INVENTORY.md, ROADMAP.md.
Migration:  medicine_categories (DATABASE_DESIGN.md section 13); no other table.
Frontend:   Categories as the prototype (search is a GET form, D9); new csv-import-modal component and csv-upload.js.
SaaS:       None. Every query is scoped to the user's organization.
```

**D12 — L5 Medicines (approved)**

```text
Decision:   1. Medicines at /medicines as FULL PAGES (list, /create, /{medicine}, /{medicine}/edit), as the
               frozen screen does (the IA allowed a modal for Add). Everyone: list, search, filter, details.
               Administrator and Pharmacist: add, edit, CSV import and template. Administrator only: activate,
               deactivate and the status in a form or CSV. A Pharmacist's new medicine is always Active and
               their edit never reads or changes the status. NO DELETE route or button (the documents allowed
               "delete where valid"; the frozen screen has none): a medicine is retired by deactivation.
               MVP_SCOPE, ROLE_PERMISSION_MATRIX and the IA were reworded for the medicine delete only.
            2. "The same medicine" is name + strength + dosage form within the organization, inactive medicines
               included. Name and strength are trimmed and whitespace-collapsed (as for categories) and compared
               by the column collation, so case and accents are ignored (Panadol = PANADOL, Cafe = Café);
               "500mg" and "500 mg" stay different. Dosage form and unit are saved in the standard spelling.
               The form, the CSV and the re-check all use Medicine::duplicateExists().
            3. No unique index, so MedicineService creates and updates inside a transaction whose FIRST statement is
               SELECT ... FOR UPDATE on the organization row, then re-checks the duplicate and the category, then
               saves. Under MySQL's default REPEATABLE READ a locking read takes no snapshot, so the first plain
               SELECT after the lock sees everything the previous lock holder committed. The CSV import takes the
               same lock at the start of every row's check (the preview and the confirm run in a transaction, so
               it is held until the rollback or the commit). Other medicine writes of that organization wait; other
               organizations do not. Proven with two real processes on pharmacare_test (the second waited for the
               first and was then refused as a duplicate, another organization did not wait); the Pest tests
               simulate the lost race and check that the lock is the first query.
            4. EnsureUserIsActive, NoStore and EnsureRole run BEFORE route model binding (bootstrap/app.php, in that
               order), so a wrong role gets 403 whether or not the record exists, an inactive user is signed out
               instead of getting 403/404, and 403/404 carry the no-store header. {medicine} is only an
               organization-scoped lookup (another organization's medicine is a 404). L6 and L7 reuse this.
            5. Full-page forms post a hidden _page_form; partials/toast.blade.php shows the one "Please correct the
               highlighted fields." toast for it as it does for _modal. Money is a DECIMAL(15,2) string end to end
               (App\Support\Money for display and the edit field: 25000.00 shows as 25000, 25000.50 stays). Price: plain
               digits, at most two decimals, at most 13 whole digits. Reorder level: whole number up to 4,294,967,295.
               Dosage form, strength, unit and category are required by the Form Request and the CSV although the
               first two columns are nullable.
            6. STOCK DOES NOT EXIST until L10/L11: Current Stock, Stock Status and the Low Stock, Out of Stock and
               Expiring Batches cards show a dash (never 0 or "Out of Stock"), the Stock Status filter is shown
               disabled, View Stock buttons use the "<Name> is not available yet." toast and the details batch table
               and stock summary say so. L10/L11/L12/L15 changes are listed in ROADMAP.md.
            7. Categories: the Medicines column and Medicine Count use one withCount (every status), the Details
               preview uses an Eloquent eager load limited to 4 per category (name, id order, scoped to the
               organization), and View Medicines links to the Medicines list. Deactivating a category leaves its
               medicines unchanged.
            8. The Administrator and Pharmacist dashboards' "Add Medicine" shortcut links to the form (the other
               shortcuts wait for L16). The stray "." in public/assets/css/medicines.css (".@media") that made
               browsers drop all of its phone rules was removed (the only change to that frozen file besides two
               added rules).
            9. Measured on pharmacare_test with MySQL 8.4: a 1,000-row medicine CSV takes about 4.8 s to preview and
               4.3 s to confirm (5 queries per row: lock, category, category re-check, duplicate, insert). No
               cache was added; revisit in L21 if the hosted database is slower.
Reason:     The catalog must stay free of duplicates without an index the design does not have, and the frozen
            screen, the role matrix and the later stock phases must fit together without invented numbers.
Affected:   L5, L6-L7 (middleware order, the lock pattern), L10-L12 and L15 (the stock placeholders), L16 (dashboard).
Migration:  medicines (DATABASE_DESIGN.md section 14); no other table, no unique index.
Frontend:   Medicines as the prototype (search is a GET form, D9); the category details preview; medicines.css fix.
SaaS:       None. Every query is scoped to the user's organization; the lock is per organization.
```

**D13 — L6 Suppliers (approved)**

```text
Decision:   1. Suppliers at /suppliers (view procurement/suppliers/index.blade.php). Administrator: list, search, filter,
               details, add, edit, activate/deactivate, CSV import, template. Pharmacist: list, search, filter and
               details only. Cashier: 403 and no sidebar item (ROLE_PERMISSION_MATRIX.md section 13). Details, Add and
               Edit are MODALS on the list (the frozen screen; plan section 35 and the IA listed a details page). The
               Edit Supplier button in Details relays to the row's own Edit button (supplier-details.js). 10 per page,
               ordered by name. The role middleware answers 403 before the {supplier} lookup (D12 item 4), and
               {supplier} only finds the signed-in user's organization (another organization's is a 404).
            2. NO DELETE route or button (the matrix and the IA said "Delete where safe"; the frozen screen has none):
               a supplier is retired by deactivation, which keeps purchase history intact. The documents were reworded
               for the supplier delete only.
            3. One set of field rules (App\Support\SupplierFieldRules) is used by the Add/Edit Form Requests, the re-check
               under the lock and the CSV import. The Status select is validated ("Choose a valid status.") and saved on
               Add and on Edit, as for Categories; only the Administrator can write, so status needs no role check.
               organization_id and status are not mass assignable; status is set explicitly (Supplier::addTo, SupplierService).
               Name and contact person are trimmed and whitespace-collapsed (non-breaking spaces included); phone and
               email are trimmed and kept as typed (capitals in an email are kept, unlike Branches, which lower-case);
               address and notes use single "\n" line breaks; an empty optional value is saved as NULL.
            4. Phone and email use the FROZEN JavaScript patterns, not Laravel's `email` rule, so the form and the CSV accept
               what the prototype accepted. Phone: [+0-9][0-9, spaces, hyphen]{5,29}, 6 to 30 characters. [0-9] and not \d,
               because with PHP's /u flag \d also matches Arabic-Indic and full-width digits, which the prototype refuses.
               \s is not the same set in PHP and JavaScript, so JavaScript's whitespace is listed out, and \z replaces $
               (which would allow a final newline). Email: [^\s@]+@[^\s@]+\.[^\s@]+, at most 150 characters. Laravel's
               `email` rule differs for: a@b and user@localhost (it accepts, the pattern refuses); consecutive dots, a leading
               or trailing dot in the local part, a@-b.c and a query tail such as a@b.c?x=1 (the pattern accepts, it refuses).
               Branches use Laravel's `email` rule (L3B), so the two modules differ for those values. Messages for a phone
               or email over its limit are the format messages, as in the prototype's CSV.
            5. "The same name" is decided by the database collation (utf8mb4_unicode_ci), inactive suppliers included,
               exactly as for categories and medicines: case and accents are ignored ("Café" = "Cafe"; the prototype's
               toLocaleLowerCase kept accents apart). Search is also case and accent insensitive, and matches one column at
               a time (name, contact person, phone, email; not address or notes), so a phrase that spans two columns does not
               match (the prototype joined the columns).
            6. No unique index, so SupplierService creates and updates inside a transaction whose FIRST statement is
               SELECT ... FOR UPDATE on the organization row (the D12 pattern, repeated in SupplierService on purpose, not
               shared with MedicineService), re-checks the duplicate, then saves. The CSV import takes the same lock at the
               start of every row. A supplier write and a medicine write of one organization wait for each other; other
               organizations do not. Proven with real processes on pharmacare_test (the second waited about 3 s for the
               first and was then refused as a duplicate; another organization was not blocked). Activate and
               deactivate are one conditional UPDATE, safe to repeat.
            7. Supplier CSV import is one class (SupplierCsvImport) and one line in config/csv_import.php; no shared code
               changed. Blank status means Active, any case is accepted, anything else is "Choose a valid status.".
               Duplicates are found against saved suppliers and earlier rows because each valid row is created before the
               next is checked. Measured on pharmacare_test with MySQL 8.4: a 1,000-row file takes about 2.9 s to preview
               and 2.7 s to confirm (3 queries per row: lock, duplicate check, insert). No cache was added.
            8. Details links: tel: is the phone with spaces (non-breaking ones included) and hyphens removed, the + kept,
               nothing encoded; mailto: is the address percent-encoded with the @ kept, so a ? or # in it cannot add mail
               headers. Both are built in supplier-details.js from the server's escaped data; text is set with textContent.
            9. Purchase History showed only the prototype's notice until L9 (done in L9, decision D16). The
               administrator dashboard's Add Supplier shortcut links to the list (the prototype only navigated there).
           10. Filters follow D9 (a GET form with a Search button), a known difference from the prototype's live search.
               The last field of the modal form drops the shared margin (one rule in suppliers.css) so the modal is the
               frozen height; measured against the prototype at 1366px and 390px, the field positions, widths and the
               modal body height are identical. Dates show "Sep" where the prototype's Intl formatting shows "Sept".
Reason:     The frozen screen, the role matrix and the later purchase phases must fit together, and the supplier list must
            stay free of duplicates without an index the design does not have.
Affected:   L6, L9-L10 (purchase history, supplier on batches), L16 (dashboard), INFORMATION_ARCHITECTURE.md sections 16, 17
            and 54, ROLE_PERMISSION_MATRIX.md sections 13 and 36, MVP_SCOPE.md section 14, FRONTEND_INVENTORY.md, ROADMAP.md.
Migration:  suppliers (DATABASE_DESIGN.md section 15); no other table, no unique index.
Frontend:   Suppliers as the prototype (modals, two-column form, Details with Purchase History notice); supplier-details.js.
SaaS:       None. Every query is scoped to the user's organization; the lock is per organization.
```

**D14 — L7 Customers (approved)**

```text
Decision:   1. Customers at /customers as FULL PAGES (list, /create, /{customer}, /{customer}/edit), as the frozen screen
               has them; AGENTS.md section 58, CLAUDE.md and the IA (which listed small customer modals, a different
               column set, row actions and "Delete where safe") were corrected. All three roles list, search, filter,
               view, add, edit and import; the Cashier writes customers for the first time. Only the Administrator
               activates and deactivates (role:ADMIN runs before the {customer} lookup, D12 item 4). Five per page,
               ordered by name. Page title "Customers" on all four pages (as the prototype). NO DELETE route or button
               (the matrix and the IA said "delete where integrity permits"; the frozen screen has none): a customer is
               retired by deactivation, which keeps history intact.
            2. NO UNIQUENESS RULE: two customers may share a name, phone or email. So there is no duplicate check, no
               service and no lock (unlike D12/D13), and the table has no unique index. A double click is stopped in the
               browser by data-once; no server-side idempotency token (two tabs, or Back and resubmit, can save a
               customer twice, which is allowed by design).
            3. NOTES (a deliberate difference from the frozen screen): the Cashier's Add and Edit forms have no Notes
               (as the prototype), AND the Cashier's details page does not render Notes (the prototype showed them to
               every role) nor Prescription History (as the prototype). Free text may hold medical details and the
               matrix forbids the Cashier sensitive medical data. One ability, CustomerPolicy::viewNotes, decides it for
               the forms, the details page and the CSV. For a user without it the cleaned input, the rules and the saved
               values contain NO notes key at all (not null), so a Cashier add, edit or import can never set, change or
               clear notes, with or without a crafted notes value; a failed Cashier form never shows stored or crafted
               notes. Notes are never loaded for the list and never searched. The Cashier's five-field info list gets one
               CSS rule (.is-odd) so its borders match.
            4. FIGURES THAT DO NOT EXIST YET show a dash (as D12 item 6), never 0, UGX 0 or "No completed sales": the
               Purchases and Last Purchase columns, the three summary cards (notes "Permitted completed sales", "Completed
               sales only", "Available once sales are recorded") and the Sales History counter. The "Sales" row button is
               not rendered. The two empty texts of the history sections are the prototype's. ROADMAP.md lists what
               L12, L13 and L14 must add (visibility per role, only Completed sales count, the Cashier never sees
               prescription history, the POS offers only Active customers, restrictive foreign keys).
            5. One set of field rules (App\Support\CustomerFieldRules) is used by the Form Requests and the CSV import.
               The status is never read: a new customer is Active (Customer::addTo) and an edit fills only the changed
               columns, so it cannot undo a deactivation made while the form was open. organization_id and status are not
               mass assignable. Name: trimmed, whitespace-collapsed (non-breaking spaces and tabs included); phone and
               email trimmed and kept as typed (capitals kept); address and notes with single "\n" breaks; empty optional
               values are NULL. Text that is not valid UTF-8 (only possible by hand) has its bad bytes replaced so the
               database never refuses it.
            6. PHONE B (the customers.js / profile.js pattern, not the Supplier or Branch one) lives in App\Support\
               PhoneRules so L8, L18 and L19 can reuse it: only digits, + ( ) - and whitespace, at least 7 digits (one
               message), then at most 30 characters (its own message), in the prototype's order. [0-9], never \d (under
               /u it accepts non-ASCII digits); the digits are counted with [0-9] too. The JavaScript whitespace list now
               lives in App\Support\Text::JS_SPACE (a public constant) and is used by SupplierFieldRules and the customer
               rules; the Supplier patterns and behaviour did not change (their tests pass unchanged). Email: the
               frozen pattern (the Supplier one), at most 150, capitals kept; Laravel's email rule is not used (the
               differences are listed in D13 item 4). tel: removes JavaScript whitespace and hyphens, keeps + and
               parentheses; mailto: is percent-encoded with the @ kept (a?bcc=x passes the pattern). Both are built in
               Customer::telHref() and mailtoHref() and escaped by Blade. Known differences from JavaScript: lengths
               count characters (an emoji is 1, JavaScript counts 2); search matches one column at a time (name, phone,
               email) and ignores case and accents.
            7. U+FEFF, observed (tests record it): on the FORM a leading or trailing one is removed by Laravel's
               TrimStrings middleware (as JavaScript's trim does); inside a value the name keeps it, the phone accepts it
               (JavaScript whitespace) and the email refuses it. In a CSV CELL nothing removes it at the ends
               (Text::trim does not, and a CSV does not pass through TrimStrings), so a name or address keeps it, a
               phone accepts it and an email with one is refused. Text::trim was not changed (shared by every module).
            8. SHARED FIXES made in L7: (a) x-form.input, x-form.textarea and x-form.select showed a server error when a
               hand-made request flashed an ARRAY as old input (htmlspecialchars on an array; found with Customers and
               present since L3 in Medicines, Categories, Suppliers and Branches). They now show an empty field (no
               selected option) for a value that is not a scalar; select applies the guard before its (string) cast. A
               test posts an array in every text, textarea and select field of the four older modules (modal forms with
               their real _modal and _record) and renders the redirected page, and it fails without the guard. (b)
               x-form.input takes an autocomplete value ("off" stays the default, written once; a caller can replace it),
               x-form.textarea writes one only when asked. (c) x-page-header takes an optional title-aside slot (the
               status badge beside the customer's name).
            9. CSV: one class (CustomerCsvImport) and one line in config/csv_import.php; no shared code changed, so the
               Categories, Medicines and Suppliers imports behave as before. Columns name (required), phone, email,
               address, notes; preview columns name, phone, email; NO status column (a file with one is refused as an
               unsupported column) and every imported customer is Active; no duplicate check against saved customers or
               inside the file. All three roles import and download customers-import-template.csv (headers only, the same
               for every role); for a user without viewNotes the notes cell is dropped before validation, so even an
               over-long value does not invalidate the row. Measured on pharmacare_test with MySQL 8.4: a 1,000-row file
               takes about 1.7 s to preview (1,001 queries) and 1.4 s to confirm (1,000 queries): one INSERT per row, no
               per-row lookup or lock. No cache was added.
           10. Spacing and phone widths were measured against the prototype at 1366px and 390px (Administrator and
               Cashier): Add and Edit are identical, the list header and details header buttons match. The customer
               pages' shared header carries the frozen customers-page-header class; customers.css restores the frozen
               subtitle size, the .65rem details button gap, drops the shared header margin on the form and details
               pages at phone widths, and overrides Bootstrap's !important .mb-3 inside .customer-form-grid (the Notes
               field in .customer-form-wide included). Known differences kept: the list has the Search button of the GET
               filter (D9), and the Cashier's details page has no Notes field.
           11. Problem noticed and NOT fixed in L7: the login and forgot-password pages print old('identity') directly, so
               posting an array as identity returns a server error (reproduced on pharmacare_test only, both pages).
               FIXED in L20B (D30 decision 3, finding F6).
Reason:     The frozen screen, the role matrix and the later sales and prescription phases must fit together, a Cashier
            must never reach free-text notes that may hold medical details, and customers need no uniqueness rule.
Affected:   L7, L8/L18/L19 (PhoneRules), L12-L14 (sales and prescription figures and history on the customer pages), L16
            (dashboard), AGENTS.md section 58, INFORMATION_ARCHITECTURE.md sections 34, 35 and the route list,
            ROLE_PERMISSION_MATRIX.md sections 5, 16, 32 and 36, MVP_SCOPE.md section 17, SRS.md section 13,
            FRONTEND_INVENTORY.md, ROADMAP.md, CLAUDE.md, README.md.
Migration:  customers (DATABASE_DESIGN.md section 21); no other table, no unique index, no seeder, no walk-in row.
Frontend:   Customers as the prototype (full pages, two-column form, details cards); the four shared fixes above.
SaaS:       None. Every query is scoped to the user's organization; customers are shared by all its branches.
```

**D15 — L8 Users & Staff (approved)**

```text
Decision:   1. Users & Staff at /users, Administrator only (role middleware, which answers 403 before the {user} lookup,
               plus UserPolicy). Routes: users.index (GET), users.store (POST), users.update (PUT /users/{user}),
               users.activate and users.deactivate (PATCH). Details, Add and Edit are MODALS on the list (the frozen
               screen); the IA's /users/create and /users/{id} pages, its Email and Last Login columns, "Reset Password
               UI", "profile image" and "Delete only where safe" were corrected. NO delete, NO CSV import, no migration.
               {user} finds only the Administrator's own organization (another organization's user is a 404). 6 per page.
            2. One set of field rules (App\Support\UserFieldRules). Email lower-cased, frozen pattern, unique across the
               WHOLE table (answers FRONTEND_INVENTORY question 15). Username optional, stored as typed, unique ignoring
               case, ASCII letters, digits, dot, hyphen and underscore only (never "@", so it can never look like an
               email at sign-in, and no look-alike letters). Phone B (PhoneRules, with the Users message "Enter a valid
               phone number."; Customers are unchanged). role is posted as the role CODE, branch_id as a number;
               organization_id, role_id, branch_id and status are set by the server.
            3. PASSWORD. Hashed by the cast; never flashed (every redirect built by hand uses withInput(except password)),
               never in a toast, URL, data attribute or JSON. It must be signable-in exactly as typed: at least 8
               characters, at most 72 BYTES (bcrypt silently ignores the rest), not only spaces (LoginRequest's
               `required` would refuse it), no null character (password_hash throws), valid UTF-8; spaces at either end are
               kept (sign-in does not trim). Messages are in UserFieldRules::passwordError. The Add help text is "The user
               signs in with this password. Share it with them privately." You cannot set YOUR OWN password here (the
               server refuses it, the field is disabled on your own Edit): it is changed from Profile (L18), with the
               current password, as plan section 24 requires.
            4. STATUS. Add reads it (an editable Active/Inactive select, default Active, validated, saved); Edit shows it
               disabled and never reads it, and saves only changed columns, so it cannot undo a deactivation made while
               the form was open. A staff user added Inactive still needs an active branch. Activate and Deactivate are
               separate and safe to repeat (an info toast when nothing changed).
            5. ROLE AND BRANCH. An Administrator is organization-wide: branch_id is saved NULL (the first Edit of an
               Administrator who has a stored branch clears it). A Pharmacist or Cashier needs one ACTIVE branch of the
               organization. Activating staff with no active branch is refused. The Branch filter lists staff of that
               branch only. Nobody can deactivate themselves or change their own role. At least one active Administrator
               always remains.
            6. LOCKS (UserService). Every add, edit, activate and deactivate runs in one transaction that locks, in this
               order: (1) all the organization's branch rows (Branch::lockAllOf, locked in (organization_id, code) index order; the same lock as BranchService, so a branch cannot be
               deactivated while a user is assigned to it), (2) all its Administrator rows by id (the acting Administrator
               is one of them, and the last-Administrator count is made on exactly these rows), (3) the target row. The
               branch lock is the FIRST statement. The organization-row lock of Suppliers is deliberately NOT used: a
               branch insert needs a shared lock on that row, which could close a circle with a user transaction. The
               acting Administrator must still be an active Administrator of the organization under the lock (else 403).
               The unique indexes decide a double submit (the field message, never a 500). Tests prove the lock order, the
               stale-data cases and the guards; they cannot prove real parallel interleaving or the absence of deadlocks
               (RefreshDatabase wraps each test in one transaction).
            7. GUARDS. Edit: the last-Administrator guard first, then the own-account one ("You cannot deactivate or
               change the role of your current account."), both warning toasts with the modal reopened with what was typed.
               Deactivate: the own-account guard first ("You cannot deactivate your current account."), then the
               last-Administrator one, which stays in the service. An inactive or missing branch is an inline field error.
            8. SESSIONS (read in vendor SessionGuard, Laravel 13.30.1): a session stores only the user id and every request
               reloads the user, so a role, branch or name change applies from the next request. No AuthenticateSession
               middleware is registered, so a password change does not end other sessions, and a deactivated user who never
               makes another request would keep a session that works again after reactivation. Therefore deactivating and
               an Administrator's password reset delete that user's rows in the configured session table and connection
               (database driver only) and cycle remember_token, in the same transaction. A role, branch or email change
               ends nothing.
            9. LoginController no longer moves updated_at when it saves last_login_at (User::withoutTimestamps), so
               Details' "Last Updated" is not the last sign-in. This is the only change to sign-in.
           10. x-filter-bar got an optional :active prop (default behaviour unchanged for every other module); Users
               passes it so Reset Filters shows only while a filter really narrows the list (unknown values count as "all").
           10b. Shared shell fix found while checking L8: every page is a new page load, so the sidebar always started
               scrolled to the top and the active item (for example Users) was out of sight. shell.js now keeps the
               sidebar's scroll position in sessionStorage (a number only, try/catch), then makes sure the active item is
               in view with the prototype's 20px margin, instantly, and does nothing in the collapsed desktop sidebar. No
               markup or look changed.
           11. Problems noticed and NOT fixed: (a) a null character in the password at /login returns a 500 for an unknown
               identity and the normal redirect for a known one (Hash::make throws only on the unknown path), which reveals
               which accounts exist (reproduced on pharmacare_test); for L21. (b) The array-identity 500 of D14 remains.
               Both FIXED in L20B, not L21 (D30 decision 3, findings F6 and F12).
Reason:     The rules must hold when two requests arrive at once, a saved password must always be usable, and the frozen
            screen's behaviour is kept where it is safe.
Affected:   L8, L18 (own password, Phone B, Profile must not change role), L21 (sign-in timing and null-character leak),
            L9-L14 (restrictive foreign keys to users; the branch of a record comes from the record, never the user's
            current branch), INFORMATION_ARCHITECTURE.md sections 46-48, ROLE_PERMISSION_MATRIX.md section 26,
            DATABASE_DESIGN.md section 12, MVP_SCOPE.md section 25, FRONTEND_INVENTORY.md, ROADMAP.md, CLAUDE.md, README.md.
Migration:  None.
Frontend:   Users as the prototype; Branch field follows the role; Details Edit button; a password show/hide button.
SaaS:       None. Every query is scoped to the user's organization.
```

**D16 — L9 Purchases (approved)**

```text
Decision:   1. Purchases at /purchases (view procurement/purchases/*), full pages, in the ACTIVE branch only. Routes:
               purchases.index and purchases.show (Administrator, Pharmacist), purchases.create|store|edit|update|cancel
               (Administrator). The Cashier gets 403 and has no sidebar item. The role middleware answers before the
               {purchase} lookup (D12 item 4); {purchase} finds only the user's organization (another organization's is a
               404) and PurchaseBranchGuard checks the branch: a Pharmacist gets a plain 404 for another branch's purchase,
               an Administrator gets a 404 page saying it belongs to another branch (no reference, supplier, branch name
               or amount). There is no delete, no CSV import (/imports/purchases stays 404) and no print view. 8 per page,
               newest purchase date first, a Previous/Next-only pager (frozen screen; new vendor.pagination.previous-next
               view and an opt-in `pager` prop on x-table-card, reusable by L11), search over reference and supplier name,
               Status, Supplier and From/To date filters (the date filter is FR-PUR-017; the frozen screen had none).
            2. Two migrations exactly as DATABASE_DESIGN.md sections 16 and 17, restrictive foreign keys, unique
               (organization_id, purchase_reference). The receiving columns exist and L9 never fills them
               (quantity_received default 0). No unique (purchase_id, medicine_id) index. Status is the PurchaseStatus enum.
               Ownership, status, reference and totals are not mass assignable.
            3. CANCEL DRAFT (decision 1 of the L9 prompt): built. Administrator only, Draft only, one-way, never a delete, a
               confirmation button on the details page, safe to repeat (an info toast), a Received purchase is refused. No
               cancelled_by/at column was added. ROADMAP.md and FRONTEND_INVENTORY.md notes that deferred it were corrected.
            4. LOCK ORDER (every purchase save; L10 receiving must follow it): (1) the branch row(s): create locks ALL the
               organization's branch rows FOR UPDATE (Branch::lockAllOf, the same first lock as BranchService and
               UserService, so a purchase, a branch change and a user change of one organization run one after another and
               two creates never read the same "highest number"); edit and cancel lock the ONE branch row FOR SHARE; (2) the
               acting user FOR SHARE (must still be an active Administrator, else 403, as UserService checks); (3) the
               ORGANIZATION row FOR SHARE; (4) the purchase row FOR UPDATE (edit, cancel; a create has no row yet); (5) the
               supplier row FOR SHARE; (6) the medicine rows FOR SHARE in id order; then the inserts. The first statement is a
               locking read and no plain SELECT comes before the purchase row is locked, so the snapshot of REPEATABLE READ
               cannot be older than the lock; the status of the branch, supplier and medicines is read from the locked rows.
               WHY: an insert makes InnoDB take shared locks on the parent rows in the alphabetical order of the constraint
               names (verified: SHOW CREATE TABLE lists them that way), not in an order we choose, so the parents are locked
               explicitly. SupplierService and MedicineService hold the organization row FOR UPDATE and then their own row,
               so a purchase that held a supplier row while waiting for the organization row would close a circle with
               them; and a purchase that locked the organization row FOR UPDATE first would close one with BranchService and
               UserService (they hold branch and user rows and then need a shared lock on the organization row to insert).
               CORRECTION to the L10 rule as first written (branch, purchase, supplier, medicines, then batches): the batch
               insert (medicine_batches.organization_id) takes a shared lock on the organization row while receiving already
               holds the supplier row, and SupplierService holds the organization row FOR UPDATE while it waits for that
               supplier row. The organization row therefore comes BEFORE the supplier and medicine rows (ROADMAP.md, L9).
            5. Retry on the unique violation was not chosen (a retry needs a NEW transaction under REPEATABLE READ, and
               concurrent duplicate-key inserts are a known InnoDB deadlock source); the composite unique index stays the
               safety net. L12-L14 may choose retry for sales (the all-branches lock would serialize every checkout).
            6. REFERENCE NUMBERS: ReferenceNumberService finds the highest saved number of the organization, type and year
               under the caller's lock (it does not lock itself) and adds one. The year is the year of creation (the server
               clock, Africa/Kampala, read inside the transaction). The suffix is a fixed six digits; after 999999 the save is
               refused (ReferenceSequenceFull), never widened. ReferenceType has one case now; L12-L14 add Sale, Receipt and
               Prescription. A rolled-back save leaves nothing behind.
            7. MONEY: exact integer cents (Money::toCents/fromCents), never a float. The multiplication is checked BEFORE it is
               made, so a quantity of 4,294,967,295 at the largest cost cannot overflow; a line total or a total above
               9,999,999,999,999.99 is a validation message, never a database error. unit_cost and line_total are
               snapshots; a catalog change never touches a saved purchase and a purchase never changes a selling price.
            8. FIELDS (PurchaseFieldRules): supplier required, of this organization, Active (an edit keeps the Draft's current
               supplier); purchase date a real date from 2000-01-01 to today; invoice number max 100; notes max 1000; 1 to 100
               rows, each an Active medicine of this organization (or already on the Draft), once, a whole quantity 1 to
               4,294,967,295 (no exponent notation) and a cost with at most two decimals. The frozen messages and the single
               combined item message under the table are kept, plus specific messages for what the frozen screen could not
               have (too many rows, quantity or total too large, a cut-off form); a red border marks the bad cell. PHP drops
               fields beyond max_input_vars silently, so the form's LAST field is form_complete and a missing one refuses
               the save. Nothing a request contains can cause a server error.
            9. A form carries the branch it showed; the server only COMPARES it with its own active branch (a form opened in
               one branch cannot save into another after the Administrator switched branch). The branch must still be
               Active inside the transaction. The branch of a purchase never changes.
           10. DOUBLE SUBMIT: the button is disabled on the first click (forms.js) and every New Purchase form carries a
               one-time token (PurchaseSaveToken): Cache::add (atomic, tied to organization and user, only the hash is
               stored) claims it before the save, the saved purchase id is remembered only AFTER the commit, and the token
               is released on every failure. A repeat is sent to that user's own saved purchase, or told the first request
               is still saving. A saved token is remembered for 24 hours, a pending one for 2 minutes. NOT protected: two
               forms opened separately make two purchases.
           11. EDIT replaces the header and ALL items together (nothing references a Draft's items; the form has no item ids,
               so there is nothing to forge) and always moves updated_at. A stale page (updated_at differs) is refused:
               "changed by someone else ... Reload". A Draft keeps its current supplier and medicines when they are
               deactivated; whether L10 receiving must refuse them was decided in L10 (D17: medicine yes, supplier no). A branch with Drafts may be
               deactivated (BranchService unchanged); its Drafts reappear when it is reactivated.
           12. SUPPLIER HISTORY: Supplier Details shows the working branch's purchases for every role: Total Purchases (the
               exact UGX sum of RECEIVED purchases, a dash when there are none) and Last Purchase Date (Received only), and
               the newest 10 purchases of every status. Read for the page's suppliers in two queries (SupplierPurchaseHistory)
               and embedded in each row's data; no fetch, no new route, no Purchase Count in the list.
           13. DASHBOARD: the section links "View All Purchases" and "View Purchases" and the Administrator's New Purchase
               shortcut are links; the Pharmacist's Receive Stock shortcut stays "Receive Stock is not available yet." until
               L10. x-dashboard.section got an optional `route` prop. Panels are unchanged.
           14. purchases.css had two syntax errors (margin:0 0:.85rem and repeat(2,minmax(0,1fr)} ) that dropped its phone
               rules; fixed (two characters).
           15. FOUND BY scripts/concurrency-check.php AND FIXED: with real parallel processes, BranchService.create,
               UserService.create and Branch deactivate deadlocked intermittently on the all-branches lock statement
               (roughly 1 full run in 3 before the fix; none without purchases in the mix, so the longer overlap that
               purchases cause exposed it). EXPLAIN shows the statement reading the PRIMARY key (a full scan, id order) with
               only a `where` on organization_id, while the same statement can also be planned through the
               (organization_id, code) unique index (code order); InnoDB takes row locks in the order it reads them, so two
               overlapping transactions with different plans lock in opposite orders. A primary key scan also locks the
               rows of every organization it examines. Branch::lockAllOf() forces the unique index (one order, only this
               organization's rows) and is now the one place that statement exists (BranchService, UserService and
               PurchaseService call it; their behaviour is otherwise unchanged and their tests pass unchanged). The cause is
               the most likely one consistent with the plan and with the deadlocks stopping after the change; InnoDB's
               deadlock report is not readable here (no PROCESS privilege).
               After the fix: 7 consecutive full runs of the script (A: 8 purchases together; B x5: purchases with supplier, medicine, user and branch saves; C: 3 different Drafts edited together; D x3: one Draft edited against cancelled; E x3: the same token twice; F x3: a purchase while its Administrator is deactivated) all passed with 0 failed checks and 0 retries (no deadlock). Before the fix about 1 run in 3 failed in the first B round.
Reason:     Purchases are branch-owned money records that L10 and L12 build on, and two requests arriving together must
            never duplicate a number, mix branches, undo each other or wait for each other in a circle.
Affected:   L9, L10 (the lock order, receiving buttons, open question on inactive supplier/medicine), L11, L12-L14 (reference
            numbers), L15, L16, L17 (ROADMAP.md), BranchService and UserService (one line each), INFORMATION_ARCHITECTURE.md
            sections 18-20, ROLE_PERMISSION_MATRIX.md section 14, MVP_SCOPE.md section 15, SRS.md, DATABASE_DESIGN.md
            sections 16, 17, 41 and 50, FRONTEND_INVENTORY.md, AGENTS.md section 29, CLAUDE.md, README.md.
Migration:  purchases and purchase_items (DATABASE_DESIGN.md sections 16 and 17); no other table.
Frontend:   Purchases as the prototype; Previous/Next pager; date filter; red border on a bad item cell; purchase-form.js;
            history in Supplier Details; purchases.css fix.
SaaS:       None. Every query is scoped to the user's organization and branch; the all-branches lock is now per organization
            (it no longer locks other organizations' branches).
```

**D17 — L10 Receiving and Batches (approved)**

```text
Decision:   1. BATCH UNIQUENESS: lot-consistent. Within an organization, one batch number of one medicine has one expiry
               date: receiving refuses the same medicine and number with a different expiry (any branch). The same number
               with the same expiry is the same lot in a second delivery and becomes its own row; the same number on another
               medicine is allowed. No unique index: the DATABASE_DESIGN.md section 47 candidate stays a candidate pending
               real supplier data. Within one receive an item may not repeat a number (case ignored, as the collation does).
            2. INACTIVE LINKS AT RECEIVING: a medicine deactivated since the Draft was made refuses the whole receive
               ("<Medicine> is inactive and cannot be received. Ask an Administrator to reactivate it or to remove it from
               this Draft."; the page warns before anything is typed). An inactive supplier does not block receiving.
            3. DATES: no default expiry (the frozen 180-day default is removed on purpose: a forgotten default is a
               patient-safety risk). Expiry after today in Africa/Kampala (today refused; the prototype actually accepted
               today, FRONTEND_INVENTORY section 10.13 is corrected) and not after 31 December 2099. Manufacture date
               optional, a real date, from 1 January 2000 and not after today (so never after the expiry).
            4. QUANTITIES: exact only, as frozen; each item's batch rows total its ordered quantity. If a delivery differs,
               the Administrator edits the Draft before receiving. Partial receiving is not built.
            5. TABLES: medicine_batches and stock_movements exactly as sections 18 and 20, every foreign key restrictive.
               Indexes only for the L10 queries: (organization_id, branch_id, medicine_id, expiry_date) and
               (organization_id, medicine_id, batch_number). MovementType has one case (PURCHASE_RECEIPT), MovementDirection
               IN/OUT. Neither model is mass assignable; StockMovement refuses Eloquent updates and deletes (it cannot see
               a query-builder update, which no code may write). purchase_items.batch_number, manufacture_date and
               expiry_date stay NULL; quantity_received is set at receiving.
            6. SCREENS: /purchases/{purchase}/receive (purchases.receive, purchases.receive.store), Administrator and
               Pharmacist, active branch only (PurchaseBranchGuard: a plain 404 for the Pharmacist, "Switch to its branch
               before receiving." for the Administrator), a Draft only. The frozen page, with the shared confirm dialog
               (forms.js) and a small receive-form.js. Purchase list and details: real Receive Stock links, the Batches
               column, the View Batches modal (one server-rendered modal per item), Received By. Medicine Details: the active
               branch's first four batches (with stock first by nearest expiry, then the depleted ones: a deliberate
               difference from the prototype's received order), "Safe" instead of "In Stock" (section 30), Number of
               Batches (every batch), Nearest Valid Expiry (stock, not expired). ExpiryWarning gives
               system_settings.expiry_warning_days with a named default (30) when the row is missing. The Pharmacist's
               Receive Stock dashboard shortcut opens the unfiltered purchase list.
            7. THE TRANSACTION (PurchaseService::receive): branch FOR SHARE (first statement), acting user FOR SHARE (active,
               same role; a Pharmacist still assigned to the purchase's branch), organization FOR SHARE, purchase FOR UPDATE
               (still a Draft of this branch), its items FOR UPDATE (the posted items must be exactly these, else stale),
               supplier FOR SHARE, medicines FOR UPDATE in id order (Active), then the first plain read (the lot check), then
               one batch and one PURCHASE_RECEIPT / IN movement per batch row (organization, branch and supplier from the
               purchase; cost = the line's unit_cost snapshot; received_date today; reference_type "Purchase", reference_id,
               reference_number, the frozen note, occurred_at now), the items' quantity_received, then Received,
               received_by, received_at. Every parent row the writes touch is already locked, so they take no new lock.
               FOR UPDATE on the medicines serializes two receives of one medicine (the lot check cannot pass twice);
               MedicineService and SupplierService wait at their first statement (organization FOR UPDATE) holding nothing.
            8. LIMITS: at most 20 batch rows per item and 200 per receive (4 fixed fields + 200 x 4 = 804 of PHP's 1000
               max_input_vars); form_complete is the last field (a cut-off form is refused). Nothing a request contains
               causes a server error (nested arrays, huge numbers, exponents, invalid UTF-8 are refused or scrubbed).
            9. DOUBLE SUBMIT: the same PurchaseSaveToken as New Purchase, claimed only after the Form Request passed,
               released on every failure and remembered only after the commit (a corrected form can be sent again). The
               Draft check under the lock is what stops two DIFFERENT forms from receiving the same purchase.
           10. lockActingAdministrator became lockActingUser (same check for purchase saves). The concurrency check gained
               rounds G-K (two forms on one Draft, receive vs cancel, receive vs edit, the same lot with different
               expiries on two Drafts, receives during purchase/supplier/medicine/user/branch saves): all passed, 0 retries.
           11. CSS (found by the phone-width browser checks; one commented rule each, the L9 precedent): purchases.css
               `.receiving-item{min-width:0}` (the 760px batch table widened the receiving card past a phone screen,
               Add Batch was off-screen) and medicines.css `.medicine-detail-layout > div, > aside {min-width:0}` (the
               680px batch table widened Medicine Details to 728px at 390px; this predates L10, since the empty table had
               the same min-width, and purchases.css already does the same for .purchase-detail-layout).
Reason:     Receiving is the first phase that creates stock: a delivery must be recorded once, completely, in the
            purchase's branch, or not at all, and a lot must never carry two expiry dates.
Affected:   L10; L11 (current stock from quantity_remaining, the ledger, adjustments, the Batch Details modal), L12 (FEFO
            locks medicines before batches, expiry filter inside the locked query), L15 (ExpiryStatus, ExpiryWarning), L16
            (Recent Receiving order); ROADMAP.md, DATABASE_DESIGN.md sections 16-18, 20, 36.1, 47 and 50,
            FRONTEND_INVENTORY.md section 10.13 and questions 8, 9, 16, ROLE_PERMISSION_MATRIX.md sections 14 and 15, SRS.md
            FR-PUR-009, FR-REC-006/007 and VR-BATCH-003, INFORMATION_ARCHITECTURE.md sections 17, 18, 20 and 21,
            MVP_SCOPE.md section 16, AGENTS.md section 29, CLAUDE.md, README.md.
Migration:  medicine_batches and stock_movements (sections 18 and 20); no other table, no stock column anywhere.
Frontend:   Receive Stock page (receive.blade.php, _batch-row.blade.php, receive-form.js); purchase list and details
            (receive links, Batches column, View Batches modals); Medicine Details batch table; Pharmacist dashboard
            shortcut. Deliberate differences: no default expiry, expiry today refused, batch order and "Safe" on Medicine
            Details, View Batches as server-rendered modals (the Blade shell has no #appModal). Two one-line CSS fixes for
            phone width (item 11).
SaaS:       None. Every query is scoped to the organization and the branch; the lot rule is per organization.
```

**D18 — L11 split; L11A Current Stock and the Stock Movements ledger (approved)**

```text
Decision:   1. L11 IS SPLIT: L11A (read-only: Current Stock, Stock Details, the Batch Details modal, the Stock Movements
               ledger and its indexes, the L5 placeholders) and L11B (Opening Stock, adjustments, write-offs, their locking
               and concurrency rounds). ROADMAP.md has both, each with its own tick.
            2. WHERE (built in L11B): two buttons on Stock Details for the active branch, "Record Opening Stock" and
               "Adjust / Write Off", each opening a modal. The Stock Movements ledger stays view-only. A deliberate addition:
               the frozen prototype has no adjustment UI.
            3. ROLES (L11B): only the Administrator records Opening Stock, Adjustment In, Adjustment Out, Expired and
               Damaged in the MVP. The Pharmacist and the Cashier cannot (the matrix default; the Pharmacist may be granted
               Expired and Damaged write-offs later by a new decision). ROLE_PERMISSION_MATRIX.md sections 11 and 12.
            4. NO APPROVAL STEP; REASONS AND LIMITS (L11B): Adjustment In and Out need a reason from a fixed list (Count
               Correction, Other) and a note. Expired only on an expired batch, up to its remaining quantity (the full
               remaining quantity filled in by default), optional note. Damaged on any batch with stock, up to its remaining
               quantity, note required. Adjustment In on an existing batch only up to its quantity_received (a batch never
               holds more than ever arrived). Every action has a confirm step. The reason and note are stored in
               stock_movements.notes (shown as "Notes / Reason").
            5. OPENING STOCK (L11B): an ADJUSTMENT_IN movement with the reason "Opening Stock" that creates a new batch with
               purchase_item_id and supplier_id NULL, using the receiving rules (batch number, expiry required with no
               default, optional manufacture date, the lot rule) and a required unit cost greater than 0 (purchase_cost is
               NOT NULL).
            6. LEDGER VISIBILITY (built in L11A): the Administrator and the Pharmacist see /stock-movements for the active
               branch; the movement detail modal shows Reference Type to the Administrator only, as frozen; this is a
               display difference, not a permission (the ledger table shows the reference type under the reference to both
               roles, as frozen). The Cashier gets 403 and has no sidebar entry. The Cashier sees Current Stock and Stock
               Details without the receiving and cost columns and fields, as frozen.
            7. ADJUSTMENT REFERENCES (L11B): ADJ-<year>-<6 digits>, one per adjustment action, reference_type = Adjustment,
               through ReferenceNumberService. Because stock_movements.reference_number has no unique index and the
               recorded L11 lock order took only shared locks, adjustments lock the ORGANIZATION ROW FOR UPDATE (instead of
               FOR SHARE) so two adjustments cannot get the same number: a change to the L11 lock order (ROADMAP.md L11B,
               AGENTS.md section 29). L11B must prove it deadlock-free in scripts/concurrency-check.php.
            -- Built in L11A --
            8. THE STOCK RULE IN ONE PLACE: App\Support\CurrentStock (organization, ACTIVE branch, one "today" in
               Africa/Kampala read once per request, the organization's expiry warning days). Saleable stock = sum of
               quantity_remaining of batches with expiry_date >= today (the frozen getMedicineSaleableStock: the medicine's
               own status is not part of the figure; the three medicine cards count Active medicines only and the POS
               refuses an Inactive medicine); physical stock = every batch; Stock Status from reorder_level only
               (system_settings.default_low_stock_threshold has no role: reorder_level is NOT NULL and required, and the
               setting has no input); nearest valid expiry = earliest expiry with stock that has not expired; Expiry Risk =
               the frozen risk() over batches with stock (No Stock / Expired Stock Present / Expiring Soon / Safe; the warning
               window ends exactly on today + warning days, as ExpiryStatus::of()). Status and risk are SQL CASE expressions
               on one LEFT JOIN of per-medicine batch totals that FORCES the (organization_id, branch_id, medicine_id,
               expiry_date) index (without it MySQL grouped through the branch_id foreign-key index with a temporary table),
               so filters, cards, counts and pagination agree. Dates are bound values, never CURDATE() (the MySQL session
               time zone is SYSTEM). Medicines list, Medicine Details (MedicineBatchContext keeps only its four-row table),
               Current Stock and Stock Details all use it. New enums StockStatus and ExpiryRisk (badge colours as frozen);
               MovementType gained label() and badgeClass(), MovementDirection label(), badgeClass() and icon().
            9. SCREENS: /stock (stock.index) and /stock/{medicine} (stock.show) for every role (MedicineBatchPolicy::viewAny;
               the existing organization-scoped {medicine} binding lets the Cashier through, another organization's medicine
               is a 404); /stock-movements (stock-movements.index, role:ADMIN,PHARMACIST before anything is read;
               StockMovementPolicy::viewAny). No JSON and no {movement} or {batch} route: the Batch Details and Movement
               Details modals are rendered on the page (L10 precedent), View Batch uses Bootstrap's modal-to-modal toggle.
               The Cashier hiding is MedicineBatchPolicy::viewReceivingDetails (values absent from the HTML). Sidebar:
               Current Stock (every role) and Stock Movements (staff) are links, defined only in Navigation.
           10. APPROVED UI CHOICES: Current Stock shows one empty row ("No medicines have been added yet." or "No medicines
               match the selected filters." with Reset Filters) where the frozen table is blank; Stock Details shows 10
               batches per page in the frozen order (expiry, then id) while the summary covers every batch; Performed By
               lists only users with a movement in the active branch; the Current Stock Category filter lists every category
               of the organization (frozen); the Medicines Expiring Batches card is filled now (moved from L15). Stock
               Details is titled "Current Stock" (frozen). Current Stock and the ledger use the shared filter bar (Search
               button, Reset only while a filter is active) and the shared pagers.
           11. LEDGER INDEXES (new migration): (organization_id, branch_id, occurred_at) for the page order, presets,
               From/To and search; (organization_id, branch_id, movement_type) for the type options (index only) and the
               type filter. No reference_number index (LIKE '%...%' cannot use one). Neither is unique and nothing takes a
               locking read on stock_movements, so the receive's inserts wait for nothing new: concurrency rounds A-K, 0
               retries.
           12. CSS (phone width, one commented rule, the D17 precedent): stock.css `.stock-details > div, > aside
               {min-width:0}` (the 820px batch table widened Stock Details past a 390px screen).
           13. TEST FIXTURE: scripts/e2e-stock-fixture.php adds an expired and a depleted batch for the browser spec (the
               app cannot make either yet); it refuses anything but the isolated pharmacare_test run.
Reason:     Stock must be visible and identical on every page before anything changes it (L11B) or sells it (L12), and the
            adjustment workflow needed written decisions before it is built.
Affected:   L11A, L11B, L12 (same saleable rule inside the locked FEFO query), L15 (alerts use CurrentStock), L16
            (dashboard figures from CurrentStock::summary()); ROADMAP.md, DATABASE_DESIGN.md sections 19, 20, 28, 31, 36.3
            and 46, ROLE_PERMISSION_MATRIX.md sections 11, 12 and 36, INFORMATION_ARCHITECTURE.md sections 9, 12, 13 and 14,
            FRONTEND_INVENTORY.md (screen rows, pagination, mismatches 5 and 12, questions 5, 7 and 12), SRS.md sections 8
            and 9, MVP_SCOPE.md section 13, AGENTS.md sections 23, 24 and 29, CLAUDE.md, README.md.
            NOTE (L11B, D19): item 11's "nothing takes a locking read on stock_movements" is outdated; see D19 item 6.
Migration:  one new migration with the two ledger indexes; no table, no column, no stock column anywhere.
Frontend:   Current Stock, Stock Details, the Batch Details and Movement Details modals, Stock Movements (new views in
            inventory/stock and inventory/stock-movements, stock-movement-filters.js), Medicines list and details figures and
            links, the two sidebar links, one CSS rule. The frozen stock.js, batch-details.js and stock-movements.js are not
            loaded.
SaaS:       None. Every query is scoped to the organization and the active branch.
```

**D19 — L11B Opening Stock, adjustments and write-offs (approved)**

```text
Decision:   Built as decided in D18 items 2 to 7, plus:
            1. INACTIVE MEDICINE (decision 8): Expired, Damaged and Adjustment Out are allowed for an Inactive medicine (its
               remaining stock must still be cleared from the books). Opening Stock and Adjustment In are refused, as receiving
               refuses an inactive medicine (D17): "<Medicine> is inactive. Opening Stock and Adjustment In are not possible
               until an Administrator reactivates it." Stock Details warns the Administrator first and disables Record Opening
               Stock.
            2. ADJUSTMENT IN ON AN EXPIRED BATCH: allowed, up to quantity_received (a recount of expired stock before it is
               written off).
            3. NOTES FORMAT (stock_movements.notes, "Notes / Reason"): Adjustment In / Out "<Reason>: <note>" (Count
               Correction or Other); Opening Stock "Opening Stock" or "Opening Stock: <note>"; Expired the note or "Expired stock
               written off."; Damaged the note. The reason prefix is written only by StockAdjustmentFieldRules::notesFor() /
               openingStockNotes() and is a contract L17 relies on (DATABASE_DESIGN.md section 20).
            4. TOKEN: a small StockAdjustmentToken (the PurchaseSaveToken steps: claimed after the Form Request, released on
               every failure, remembered after the commit; key stock-adjustment:<org>:<user>:<sha256>); one token per modal per
               page load. A resend after success is answered "This stock change was already saved." (the Form Request skips
               its batch checks for a token that already saved). PurchaseSaveToken is unchanged.
            5. LIMITS: Opening Stock quantity 1 to ReceivingFieldRules::MAX_QUANTITY (4,294,967,295, the INT UNSIGNED batch
               column); adjustment quantities whole numbers within each type's limit; unit cost greater than 0 with at most two
               decimals (Money); note at most 1000 characters (as purchase notes).
            6. ADJ UNIQUENESS: the organization row FOR UPDATE (D18 item 7) plus a guard: after ReferenceNumberService gives
               the next number, a LOCKING read (FOR SHARE) of that number refuses the save if it is already used ("The
               adjustment number could not be generated. Please try again."). It reads the latest commit, not the snapshot,
               so it stands in for the unique index stock_movements.reference_number cannot have. Its gap lock blocks nobody:
               every writer of stock_movements locks the organization row before inserting (AGENTS.md section 29). This makes
               D18 item 11's "nothing takes a locking read on stock_movements" outdated (the L11A migration comment is left
               as written; ROADMAP.md and DATABASE_DESIGN.md say so).
            7. REFERENCE INDEX: stock_movements_reference_index (organization_id, reference_number), not unique. EXPLAIN of the
               ADJ max query without it (6,000 sample movements, rolled back): ref on the organization_id prefix of the type
               index, 3,000 rows, "Using where"; with it: range on the new index, 400 rows, "Using index".
            8. BUTTONS: in the Stock Details header actions after "Back to Current Stock": "Adjust / Write Off"
               (outline-primary; disabled when the branch has no batch of the medicine) and "Record Opening Stock" (primary;
               disabled for an Inactive medicine). Administrator only (MedicineBatchPolicy::adjust; the routes also carry
               role:ADMIN, so a wrong role gets 403 before any lookup).
            9. CONFIRM STEP: Save hides the form modal and opens the shared confirm dialog (never two modals at once); Cancel
               brings the form back with what was typed; a form not filled in enough to describe the change is posted without
               it (the server refuses it). The four adjustment types say "Batch B of <Medicine> in <Branch> goes from N to M
               units (+/-q[, Expired Stock | Damaged Stock]). This cannot be undone; a mistake is corrected with another
               adjustment." OPENING STOCK DOES NOT SAY THAT (its batch number, expiry date and cost can never be changed, and a
               wrong expiry would make the lot rule refuse every later delivery of that lot with the correct expiry, depleted
               batches included): it lists Batch Number, Quantity, Expiry Date (dd Mmm yyyy), Manufacture Date (or "none") and
               Unit Cost and says "Check these carefully: the batch number, dates and cost cannot be changed later. Only the
               quantity can be corrected with an adjustment." A correction workflow for a batch's number, expiry or cost (from
               receiving or Opening Stock) does not exist; ROADMAP.md lists it as an open item that needs a decision before
               deployment.
           10. STALE BALANCE: the modal posts the remaining quantity the page showed (shown_remaining); a batch whose balance
               changed since is refused on the locked row with "Batch B changed after you opened this form: it now has N units
               remaining. Check the quantity and try again." and nothing is saved. The branch shown is only compared with the
               working branch (D16 item 9).
           11. SHARED CODE: ActingUser::lock (moved from PurchaseService::lockActingUser) and ReceivingFieldRules::
               batchFieldErrors / otherLotExpiry / quantity (extracted from receiving) are used by both workflows; receiving's
               behaviour and messages are unchanged (its tests pass unedited). x-form.select gained an opt-in option-data prop.
           12. CONCURRENCY: rounds L-Q (two write-offs of one batch beyond its balance: one succeeds, the balance never below 0,
               exactly one movement; four adjustments at once: four distinct consecutive ADJ numbers; a write-off against a
               receive of the same medicine; Opening Stock against a receive of the same lot with another expiry: exactly one;
               adjustments among purchase/medicine/supplier/user/branch saves and a receive; an adjustment while its
               Administrator is deactivated): 0 retries.
Reason:     The first phase that changes stock after receiving: each change must happen once, in the right branch and batch,
            with a recorded reason, exactly one movement and a unique number, and no balance may go below zero.
Affected:   L11B; L12 (organization row before medicines and batches, every movement writer locks the organization row,
            reconciliation per batch), L15 (written-off batches leave the alerts), L17 (reason from the notes prefix); ROADMAP.md,
            DATABASE_DESIGN.md sections 18, 20, 36.3, 41 and 46, ROLE_PERMISSION_MATRIX.md sections 11 and 12,
            FRONTEND_INVENTORY.md, SRS.md, MVP_SCOPE.md section 13, AGENTS.md section 29, CLAUDE.md, README.md.
Migration:  one new migration: stock_movements_reference_index (organization_id, reference_number). No table, no column.
Frontend:   Stock Details: two header buttons, the inactive-medicine warning, two modals (_adjust-modal, _opening-stock-modal),
            stock-adjustment.js. Deliberate additions: the frozen prototype has no adjustment UI.
SaaS:       None. Every query is scoped to the organization and the active branch; ADJ numbers run per organization.
```

**D20 — L12 Point of Sale, Sales and FEFO (approved)**

```text
Decision:   1. SALE CANCELLATION is not built in L12. It becomes the separate small phase L12B after L12 merges: Administrator
               only, returns stock to the exact batches in sale_item_batches with a new movement type, marks the receipt void
               (receipts has no column for it: L12B needs an approved schema change), never a delete or an edit. Its details
               are decided before L12B. The frozen Cancelled badge and Status filter stay (they match nothing until then).
            2. RECEIPTS: L12 creates the receipts table and one receipt row inside every checkout (RCP number, issued_by,
               issued_at = the sale time, the sale's organization and branch). The Receipts list, the receipt page and the
               print layout are L13, which also switches the after-checkout redirect to the receipt page and adds the
               receipt buttons and links. Until then the Sale Details receipt card shows the number and time as text.
            3. CHECKOUT LOCK (App\Services\SaleCheckoutService): branch FOR SHARE (first statement, Active), acting user FOR
               SHARE (ActingUser: active, same role, staff still assigned to the branch), ORGANIZATION FOR UPDATE (replaces
               the "organization FOR SHARE" once recorded for L12 in AGENTS.md section 29 and ROADMAP.md), customer FOR SHARE
               (if any), medicines FOR UPDATE in id order, then per medicine the FEFO locking read of its batches; then the
               first plain reads (the highest SAL and RCP numbers), then the writes. Every parent row the writes touch is
               locked before. The unique indexes stay as a backstop; there is no retry of our own on a unique violation
               (DB::transaction($work, 3) as in the other locking services: Laravel retries only after a deadlock, and the
               concurrency check expects 0 retries). Checkouts of one organization run one after the other: the
               transaction holds only locked reads and inserts (rendering is outside it: Post/Redirect/Get), so it is
               held for milliseconds, which a pharmacy with a few tills never notices.
            4. REFERENCES: SAL-<year>-<6 digits> and RCP-<year>-<6 digits> (ReferenceType::Sale and ::Receipt), not the
               prototype's 5-digit numbers (FRONTEND_INVENTORY.md question 7). Their own sequence per organization and
               year, independent of PUR and ADJ and of the branch.
            5. POS MECHANICS: a full page; the server renders the catalog of Active medicines with their price and the
               active branch's saleable units (CurrentStock); pos.js filters it and keeps the cart in page memory;
               Complete Sale opens the frozen confirm dialog and posts ONE normal form (items[i][medicine_id],
               items[i][quantity], the payment fields, shown_total_cents, form_token, form_branch_id, form_complete last);
               Post/Redirect/Get; no JSON endpoint. A refused checkout returns to /pos with the cart, customer, payment
               method and amount refilled and the one message in the frozen #posError (no toast, as frozen).
            6. PAYMENT: Cash and Mobile Money only; no discounts, credit or split payment. Cash: amount paid required, at
               least the total and at most UGX 1,000,000 above it ("Amount paid cannot be more than UGX 1,000,000 above
               the total. Check the amount."), change = paid - total. Mobile Money: any posted amount is not even read;
               paid = total, change = 0. Money in exact integer cents (Money); a total beyond DECIMAL(15,2) is refused.
            7. VISIBILITY: Sales History and Sale Details are scoped to the ACTIVE branch for every role; the Cashier sees
               only their own sales (FRONTEND_INVENTORY.md section 4.3 item 11). SalePolicy is the one place: view() and
               limitToVisible() (a test checks they agree); viewOthersSales also hides Processed By for the Cashier. The
               Administrator's customer page looks across the organization's branches (ROADMAP.md L7).
            8. FEFO: on the server only (FefoAllocationService, one small class): organization, branch, medicine,
               quantity_remaining > 0 and expiry_date >= today (Africa/Kampala, read once per checkout, bound) INSIDE the
               FOR UPDATE read, forced through medicine_batches_stock_index (without the hint MySQL reads the medicine_id
               foreign-key index and would lock every branch's batches of the medicine), ordered by expiry_date,
               received_date, id. No manual batch choice. Inactive medicines and expired batches are never sold; a batch
               expiring today is.
            9. LEFT OPEN BY THE PROMPT, DECIDED HERE:
               - limits: at most 50 lines ("A sale can have at most 50 items.") and 1 to 10,000 units per line ("Quantity
                 is too large. A sale line can have at most 10,000 units."); the saleable stock is the real limit;
               - the same medicine twice in one request is refused ("Each medicine can appear only once in a sale.");
               - PRICE CHANGE: the page posts the total it showed; the server's total from the locked prices must equal it,
                 else "Prices changed after the Point of Sale was opened. The new total is UGX X. Check the cart and
                 complete the sale again." The unit price saved is the locked selling_price (the snapshot);
               - a line priced 0 is refused ("<Medicine> has no selling price and cannot be sold. Ask an Administrator or
                 Pharmacist to set its price."), so a sale total is never 0;
               - TOKEN: SaleCheckoutToken, a copy of StockAdjustmentToken with its own key (sale-checkout:<org>:<user>:
                 <sha256>): claimed after the Form Request, released on every failure, remembered with the sale id after
                 the commit. A resend after success goes to that sale ("This sale was already completed."); a resend
                 while it is still saving is refused ("This sale is already being completed. Wait a moment, then check
                 Sales History before trying again.");
               - BRANCH SWITCH: the form carries the branch it was rendered for; a different working branch at checkout
                 sells nothing and returns to an empty POS with the frozen warning "The uncommitted sale was cleared when
                 the branch changed." (also shown after a topbar switch while the cart had lines, through a sessionStorage
                 note holding a branch id only; FRONTEND_INVENTORY.md question 19);
               - STATUS CODES: another organization's sale 404 (binding); another branch's sale 404 (the Administrator
                 sees "Sale unavailable. / This sale belongs to another branch. Switch branch context to view it.", with
                 no data of the sale; the Pharmacist and the Cashier a plain 404); another user's sale for the Cashier
                 403 with the frozen recordBoundary ("Access Denied" / "You do not have permission to view this sale." /
                 Back to Sales History); an account changed under the lock 403; an inactive user is signed out;
               - sales.prescription_id is left out; L14 adds it with its foreign key;
               - CATALOG: every Active medicine is rendered (comfortable up to about 2,000); pos.js shows at most 60
                 matching tiles with "Showing 60 of N matching medicines. Type more of the name to narrow the list." (a
                 deliberate difference from the frozen screen); a server-side search for larger catalogs is a later
                 decision;
               - the frozen Sale Details integrity warnings (total, line total and allocation mismatch, allocation
                 unavailable, missing receipt) are KEPT, worked out from the saved rows; a sale L12 writes never triggers
                 them (tests trigger them with broken factory data);
               - SEARCH: Sales History searches the sale reference, the customer name ("Walk-in Customer" for a walk-in
                 sale) and the Processed By name, as the frozen filteredSales() does;
               - the customer's Sales History table is paged at 10, newest first (a deliberate difference: the frozen
                 table lists every sale); the Receipt column shows the number as text until L13; View Sale of another
                 branch's sale opens the "switch branch" page;
               - the frozen Sales History filters are built (search, Payment Method, Status, Date presets, From/To);
                 INFORMATION_ARCHITECTURE.md section 26 (a Cashier filter, receipt-number search, View/Print Receipt row
                 actions) and ROLE_PERMISSION_MATRIX.md section 20 (filter by cashier and by customer) are recorded as
                 differences from the frozen screen;
               - the Sale Details Batch Allocation modal is the Cashier's contextual view of a sale's stock effect (no
                 ledger page; FRONTEND_INVENTORY.md section 4.3 item 12);
               - the Pharmacist's "View Current Stock" quick action and the Cashier's "View Current Stock" heading action
                 now link to Current Stock (they still said "not available yet" after L11A);
               - INDEX PATHS (EXPLAIN on 3,000 committed sample sales after ANALYZE, pharmacare_test): the Administrator's
                 and Pharmacist's list uses sales_history_index (backward scan, no sort) by itself; the Cashier's list
                 FORCES sales_user_history_index (MySQL otherwise intersected the branch and user foreign-key indexes and
                 sorted every one of the Cashier's sales); the medicine lock reads PRIMARY in id order; the customer
                 figures use sales_customer_index. ReferenceNumberService (every type) now reads the highest number as
                 ORDER BY <reference> DESC LIMIT 1 instead of MAX(): with the LIKE '<prefix>-<year>-%' condition MAX() read
                 every number of the organization's year while a checkout holds the organization row; the result is the
                 same. The lock-order tests of purchases and adjustments look for the new statement (same intent).
Reason:     The phase where money and stock leave the pharmacy together: a completed sale must take exactly the stock it
            says it took, from the right branch's non-expired batches in FEFO order, once, at the price recorded at that
            moment, and no batch balance may go below zero.
Affected:   L12; L12B (cancellation), L13 (receipts), L14 (dispensing through the same service, prescription_id), L16
            (dashboard sales figures through SalePolicy), L17 (sales reports from the snapshots), L20 (reconciliation);
            Customers (figures, table, Sales button), the sidebar and dashboards, stock-movement-filters.js (finds the Date
            select by data-date-preset). Documents: ROADMAP.md, AGENTS.md section 29, DATABASE_DESIGN.md sections 20, 24
            to 27, 36.2, 41 and 46, FRONTEND_INVENTORY.md, ROLE_PERMISSION_MATRIX.md, INFORMATION_ARCHITECTURE.md
            section 26, CLAUDE.md, README.md.
Migration:  four new tables: sales, sale_items, sale_item_batches, receipts. No change to an existing table.
Frontend:   /pos (sales/pos.blade.php, pos.js), /sales (sales/index.blade.php), /sales/{sale} (sales/show.blade.php,
            _allocation-modal), sales/unavailable.blade.php; the Customers list and details; the sidebar; the dashboards.
            Deliberate differences: the 60-tile cap and its message, the customer sales table paging, no receipt buttons
            until L13, the Sale Details header uses the shared breadcrumbs.
SaaS:       None. Every query is scoped to the organization and the active branch; SAL and RCP numbers run per
            organization.
```

**D21 — L12B Sale cancellation (approved)**

```text
Decision:   1. SCREEN: a Cancel Sale button on Sale Details (header actions, after Back to Sales History, outline danger) with
               a confirmation modal, the shared form modal: "Cancel Sale <SAL>?", "This returns every unit to the batches it
               was sold from, voids receipt <RCP> and cannot be undone.", the items, units and total, Reason (required),
               Note, Keep Sale / Cancel Sale. Administrator only, Completed sales of the active branch only. A deliberate
               addition to the frozen UI (the prototype has no cancel action). The Pharmacist and the Cashier get no
               button in the HTML and 403 on the route. No new JavaScript: the modal is the confirmation; x-form-modal
               gained two opt-in props (cancel, submit-class), defaults unchanged.
            2. TIME LIMIT: only a sale made on the same Kampala day can be cancelled (sale_date and now both in
               Africa/Kampala, compared in PHP on the locked row; never CURDATE()). The button is disabled otherwise, with
               "Only a sale made today can be cancelled." Later corrections are returns, which are deferred.
            3. REASON: required, from SaleCancellationReason (Wrong item or quantity, Duplicate sale, Payment not received,
               Other), plus a note (required for Other, at most 1000 characters, the L11B messages "Add a note explaining
               this change." / "Note must not exceed 1000 characters."). Stored in its own columns, never in notes.
            4. SCHEMA (two new migrations; the L12 ones untouched): sales.cancelled_by (restrictive FK to users),
               cancelled_at (TIMESTAMP), cancellation_reason (VARCHAR(40)), cancellation_note (TEXT), all NULL while
               Completed; receipts.voided_at (TIMESTAMP). CHECK sales_cancellation_check: Completed => the four NULL;
               Cancelled => cancelled_by, cancelled_at and an approved reason set (it also limits status to the two
               values). MySQL 8.4.13 accepts the CHECK next to the RESTRICT foreign key (probed before the phase; only
               CASCADE / SET NULL actions are forbidden on a checked column). THE ONE UPDATE PATH: Sale::markCancelled()
               and Receipt::markVoided(); the models' updating guards let through exactly that change (Completed to
               Cancelled with who/when/why and no other column; voided_at set once) and refuse every other update and
               every delete; StockTablesTest allows only SaleCancellationService to call them. The query-builder ban on
               sales, items, allocations, receipts and movements keeps NO exception.
            5. MOVEMENT: SALE_CANCELLED / IN, "Sale Cancelled", the neutral badge (what the frozen typeBadge() gives it).
               One movement per sale_item_batches row: the batch, its medicine, the sale's organization and branch, the
               cancelling Administrator, the allocated quantity, reference_type Sale, reference_id the sale, the SAME SAL-
               number, "Stock returned by sale cancellation.", occurred_at = the cancellation time. No new number sequence
               and no new ReferenceType. LOCK ORDER (SaleCancellationService, DB::transaction($work, 3)): branch S (first
               statement, Active), acting user S (ActingUser: still an active Administrator), organization X, sale X
               (still Completed, same Kampala day), receipt X (must exist), sale_items S and sale_item_batches S (locking
               reads through their foreign-key indexes, so no snapshot is taken before the last lock; the allocations must
               add up to each item), medicines X in id order, batches X in id order (by primary key, in the sale's
               branch), then the checks, then the writes. Implicit parent locks of the writes: a movement insert needs the
               organization (held X), branch (S), medicine (X), batch (X) and user (S) rows; setting sales.cancelled_by
               needs the user row (S); the batch and receipt updates change no foreign key. NO CIRCLE: checkouts and
               adjustments take the same branch S, user S, organization X prefix, so they queue at the organization row
               holding only shared locks the holder never needs exclusively (the checkout's FEFO range locks on
               medicine_batches_stock_index and our primary-key batch locks are never held at the same time); purchase
               edits, cancels and receives wait there for their organization S holding shared branch and user locks only;
               MedicineService and SupplierService take the organization row first; BranchService, UserService and
               purchase creation lock every branch row first, so they wait for (or block) our first statement; a
               customer insert only needs a shared lock on the organization row and we never lock customers.
            6. BATCH LIMIT: a cancellation that would take any batch above its quantity_received is refused WHOLE, nothing
               saved: "Batch <number> of <medicine and strength> can take back only N units (received R, remaining M), but
               this sale returns Q. Correct the batch with Adjustment Out first, then cancel the sale." Expired batches get
               their units back and stay unsaleable (CurrentStock unchanged); an inactive medicine or customer does not
               block.
            7. DISPLAY: Sales History: the red Cancelled badge, the Status filter finds it. Sale Details: the Cancelled
               badge; a Cancellation Information card after Payment Information (Cancelled By with name AND ROLE for every
               role that may open the sale, as Processed By on this page; Cancelled At; Reason; the escaped Note with its
               line breaks, one CSS rule); the receipt card "Receipt <RCP> was voided on <date and time>." (a deliberate
               difference: the receipt row exists); the frozen "No receipt is available for this cancelled sale." stays
               for a cancelled sale without a receipt row; "Receipt record not voided." as an integrity warning for broken
               data; the Batch Allocation modal unchanged. Customers: no change (Completed only for the figures; the row
               stays, with "—" for the receipt). Ledger: Sale Cancelled rows (IN) and the type in the filter; searching the
               SAL- number shows the sale and its reversal. Later phases (ROADMAP.md): L13 voided receipt marked VOID,
               never printed as valid, the list shows its state; L14 a rule for a prescription-linked sale; L16 Completed
               only; L17 revenue and cost of goods sold Completed only, the Cancelled filter with original totals, SALE
               and SALE_CANCELLED in the movements report, reasons from sales.cancellation_reason; L20 the per-batch rule
               + Sale Cancelled, and a Cancelled sale has a voided receipt and one SALE_CANCELLED per allocation.
            8. LEFT OPEN BY THE PROMPT, DECIDED HERE:
               - the update path: the two model methods above (not a query-builder update);
               - the CHECK constraint: added (SQL in item 4 and DATABASE_DESIGN.md section 24);
               - NO form token: the Completed re-check under the sale's FOR UPDATE lock stops a double submit (the second
                 request gets "This sale is already cancelled." and writes nothing); forms.js data-once stops a double
                 click; unlike a checkout, a resend has nothing to duplicate;
               - items and allocations read FOR SHARE right after the receipt (item 5);
               - ROUTE: PATCH /sales/{sale}/cancel, sales.cancel, whereNumber; auth, active, no-store, role:ADMIN, then the
                 binding; SaleCancellationController; CancelSaleRequest authorizes SalePolicy::cancel (Administrator, same
                 organization) and runs SaleBranchGuard BEFORE the fields, so another branch's sale always gets the guard
                 page; another organization's sale is a 404 (binding);
               - MESSAGES: "Choose a reason."; the L11B note messages; "The form was not received completely. Nothing was
                 changed. Try again." (form_complete missing); "This sale is already cancelled." and "Only a sale made
                 today can be cancelled." as WARNING TOASTS (the page they return to has no modal any more); the batch
                 limit (item 6), "The branch is no longer active. Switch to an active branch and try again.", "This sale
                 cannot be cancelled: its receipt record is missing." and "This sale cannot be cancelled: its batch
                 allocations do not match its items." reopen the modal; success "Sale cancelled. Stock returned to its
                 batches.";
               - a sale whose receipt row is missing or whose allocations do not add up to its items is REFUSED (never
                 half-reversed), so the L20 rule always holds for a Cancelled sale;
               - the Cashier sees the Cancellation Information card on their own sale, Cancelled By with name and role;
               - the factories derive the cancellation columns and voided_at from the status, so existing tests that make
                 a Cancelled sale keep their intent; scripts/e2e-sales-fixture.php takes an optional quantity.
            9. CONCURRENCY (scripts/concurrency-check.php, rounds AA-AG, 3 repeats each): AA two cancellations of one sale (exactly
               one set of SALE_CANCELLED movements); AB against a checkout of the same batch (both, the batch ends at 5);
               AC against an Adjustment Out; AD against an Adjustment In that refills the batch (exactly one of them, never
               above received); AE against a receive of the same medicine; AF against a price save (the snapshot never
               changes); AG among checkout, write-off, purchase, supplier, medicine, user and branch saves. Full run on
               MySQL 8.4.13 pharmacare_test: ALL CHECKS PASSED, 0 RETRIES (rounds A-Z unchanged, also 0 retries); a
               cancellation held the organization row median 26.9 ms, longest 77.0 ms (24 measured). In AC and AD the
               cancellation reached the locks first in every repeat (the adjustment runs its Form Request reads before its
               transaction), so the adjustment-first order is proven by the sequential Pest tests only. The first run
               failed in the CHECK ITSELF, not the application: batchLedgerProblems() started the script's own batches
               from quantity_received, but the script creates some with room below it (10 of 20 received); they now start
               from the balance the script gave them.
               saleIntegrityProblems() now checks SALE and SALE_CANCELLED per batch and the receipt's voided state per
               status; the new batchLedgerProblems() applies the L20 per-batch rule to every batch of the organization:
               only a batch the script itself made may start from quantity_received, any other batch must have exactly one
               creating movement (receiving or Opening Stock).
Reason:     The first code that undoes a sale: it must give back exactly the units the sale took, to exactly the batches it
            took them from, once, leave a permanent trace (who, when, why) and never edit or delete the sale's lines,
            allocations, receipt or movements.
Affected:   L12B; L13 (voided receipts), L14 (prescription-linked sales), L16 and L17 (Completed only, the Cancelled
            filter, SALE_CANCELLED, reasons), L20 (reconciliation); Sale Details, the ledger, x-form-modal (two opt-in
            props), the sale and receipt factories, scripts/concurrency-check.php, scripts/e2e-sales-fixture.php.
            Documents: ROADMAP.md, AGENTS.md sections 24 and 29, DATABASE_DESIGN.md sections 20, 24, 27 and 29,
            FRONTEND_INVENTORY.md (the screen map, section 4.3 item 6, question 6), ROLE_PERMISSION_MATRIX.md sections 18
            and 21, SRS.md FR-SALE-013, MVP_SCOPE.md (Sales History), CLAUDE.md, README.md.
Migration:  two new migrations: the four sales columns with the foreign key and the CHECK; receipts.voided_at. No table.
Frontend:   Sale Details (the button, the disabled state, sales/_cancel-modal, the Cancellation Information card, the voided
            receipt text), one CSS rule (.sale-cancellation-note). Deliberate addition: the Cancel Sale action. Deliberate
            difference: the voided-receipt text.
SaaS:       None. Every query is scoped to the organization and the active branch; no new number sequence.
```

**D22 — L13 Receipts (approved)**

```text
Decision:   1. BRANDING LIVE, IDENTITY FIXED (FRONTEND_INVENTORY question 17; AGENTS.md section 59 read with plan section
               53): the receipt number and time come from receipts; the BRANCH from receipts.branch_id (that branch's
               current name, address and phone; never the active branch or the user's branch); the SAL number, payment
               method, paid, change and total from sales; each line's quantity and line total from sale_items (the price
               snapshot); the customer, Processed By and medicine names as they are now; the pharmacy name, logo, receipt
               header and footer from the receipt organization's system_settings as they are now (the name falls back to
               Brand::DEFAULT_NAME when the row is missing). No snapshot column, no schema change. A price change never
               changes a receipt; a rename, a branch edit or (L19) a settings edit changes how old receipts look, never
               their numbers or money. The organization's own phone, email and address are not printed (the frozen
               receipt prints the branch's contact). Header and footer are escaped plain text whose line breaks are kept
               by CSS (.receipt-text, white-space: pre-line), never unescaped output.
            2. PRINT LAYOUT (question 18): the receipt page /receipts/{receipt} stays inside the shell, as frozen (Ctrl+P
               there still prints only the card through the frozen @media print rule). Print Receipt opens
               /receipts/{receipt}/print in a NEW TAB (target _blank, rel noopener): its own layout layouts/print.blade.php
               (no sidebar, top bar, footer, branch switcher, toasts, modals or shell script; Bootstrap, app.css,
               components.css, sales.css, settings.css and receipt-print.css), the same receipt partial, Back to Receipt
               (hidden when printing) and ONE script, public/assets/js/receipt-print.js, that calls window.print() once on
               the load event. receipt-print.css: @page { margin: 12mm } with NO size, so the printer's own paper setting
               applies (A4, Letter, or a thermal roll later); the frozen .receipt width (600px) on screen, full width in
               print. app.css was checked for rules that assume the shell: every shell rule is class-scoped (.app-shell,
               .app-sidebar fixed, .app-main margin-left, .app-topbar sticky, .page-content padding), none of which the
               print page uses; the only page-wide rules are box-sizing, html/body min-height 100% and the body's margin,
               font and grey background; the background is overridden to white (.print-body). components.css and
               settings.css are class-scoped too. An 80 mm thermal layout is NOT in L13 (L21, once the printer is known).
            3. VOIDED RECEIPT: viewable; a red band INSIDE the card at the top, so it is also on any printout of the page:
               "VOID — Sale <SAL> was cancelled on <d M Y g:i A>. This receipt is no longer valid." (.alert .alert-danger
               plus .receipt-void in sales.css: 2px danger border, letter-spaced VOID, print-color-adjust exact). Print
               Receipt is a disabled button with "A voided receipt cannot be printed." under it (aria-describedby); the
               print page answers a redirect to the receipt page with that text as a WARNING toast; nothing prints. The
               list shows a red Void badge beside the number, a disabled Print (title and aria-label give the reason) and
               a Status filter All Statuses / Valid / Void (deliberate additions). Void means receipts.voided_at is set;
               ReceiptPolicy::print also requires the sale to be Completed, so a cancelled sale's receipt that was somehow
               not voided (broken data) is not printed either.
            4. REPRINT: every role that may see a valid receipt may print it any number of times. No counter, no print
               log, no COPY marking; the print page adds "Printed <d M Y g:i A> by <name> (<role label>)" (Africa/Kampala,
               the signed-in user) at the bottom of the card, a deliberate addition that tells an original from a reprint.
            5. AFTER CHECKOUT: PosController::completed() redirects to receipts.show of the sale's receipt with the frozen
               toast "Sale completed and receipt generated." (the double-submit path "This sale was already completed."
               too); no automatic printing. A sale without a receipt row (impossible under L12, broken data) falls back to
               Sale Details with the same toast, never an error. The receipt page has Back to Receipts, NEW SALE (pos.index,
               a deliberate addition) and Print Receipt, and NO View Sale button (approved). Sale Details: View Receipt
               (outline) and Print Receipt (primary, new tab) in the header actions after Back to Sales History for a
               Completed sale with its receipt; View Receipt only for a cancelled sale's voided receipt; nothing for a sale
               without a receipt or with an unvoided one on a cancelled sale (the integrity warnings stay). Customer
               details: the Receipt column links a Completed sale's receipt ("—" otherwise); in the Administrator's
               organization-wide view a link to another branch's receipt opens the switch-branch page, as View Sale does.
               Sidebar Receipts is a link (active on receipts.*); the Cashier dashboard's View All Receipts and View
               Receipts open the list; Recent Receipts and Receipts Generated stay empty until L16. The places that said
               Receipts was "not available" were the sidebar item and the two Cashier dashboard links (now links);
               tests and specs that asserted it were changed (SalesNavigationTest, DashboardShellTest, role-login). In
               the list, Print Receipt also opens the print page in a new tab (approved).
            6. LEFT OPEN BY THE PROMPT, DECIDED HERE:
               - POLICY: App\Policies\ReceiptPolicy asks SalePolicy, never repeats its rule. viewAny = SalePolicy::viewAny
                 (every role); view = same organization AND the receipt's sale exists AND SalePolicy::view of that sale;
                 print = view AND not voided AND the sale Completed; limitToVisible() = forOrganization + inBranch(active)
                 + whereHas('sale', SalePolicy::limitToVisible(...)), so the Cashier's receipts are those of their own
                 sales. EXISTS (whereHas) and IN gave identical plans; whereHas was kept.
               - ROUTES: receipts.index GET /receipts, receipts.show GET /receipts/{receipt}, receipts.print GET
                 /receipts/{receipt}/print (whereNumber), all three roles, the same middleware as /sales (auth, active,
                 no-store; no role middleware); {receipt} is an organization-scoped binding (another organization: 404).
                 GET only: no POST, PUT, PATCH or DELETE route for a receipt.
               - BRANCH: SaleBranchGuard::sameBranch() takes a Sale or a Receipt; a receipt must be in the active branch
                 AND its sale too (they are always equal; a difference is broken data and is a 404). Another branch's
                 receipt is a plain 404 for the Pharmacist and the Cashier and the "Receipt unavailable." switch-branch
                 page (404) for the Administrator. Another user's receipt is the frozen Access Denied page (403) for the
                 Cashier, with Back to Receipts. sales/unavailable.blade.php gained optional title, back route and label.
               - BRANDING CLASS: App\Support\ReceiptBranding (name, logoUrl through Storage::url as Brand does, header and
                 footer trimmed, blank = none), not more fields on Brand, which serves the shell and the sign-in pages.
               - PROCESSED BY: sales.user_id (the sale's user, current name; equal to receipts.issued_by since L12).
               - ONE PARTIAL: sales/receipts/_receipt.blade.php (inputs: $receipt with branch, sale.customer, sale.user,
                 sale.items.medicine; $branding; $printedLine, null on the receipt page), so the two pages can never
                 differ (a test compares the cards).
               - LIST: the frozen receipts() screen at 10 per page, newest first by issued_at then id, the numbered pager;
                 search over receipt number, sale reference, customer, Processed By and "Walk-in Customer" (as Sales
                 History); Payment Method; Status; the Date presets and From/To on issued_at in Africa/Kampala, bound as
                 values; a page past the end goes to the last page.
               - INDEX: receipts_list_index (organization_id, branch_id, issued_at), new migration. EXPLAIN on MySQL
                 8.4.13 with 9,000 sample receipts: Administrator / Pharmacist page 1 = backward range scan of
                 receipts_list_index + sales PRIMARY eq_ref, no filesort, 10 rows, 0.75 ms; busy Cashier = the same index,
                 14 rows, 0.6 ms; quiet Cashier (300 own sales) = sales_user_history_index (covering) then
                 receipts_sale_unique, sorts 300 rows, 1.7 ms. NO index hint is needed for the Cashier (unlike Sales
                 History). The Administrator's count query reads receipts_number_unique with the branch filter (9,000
                 rows, 27 ms): noted for L21.
               - NO WRITES: a test snapshots receipts, sales, sale_items, sale_item_batches, stock_movements and
                 medicine_batches and the query log (no INSERT, UPDATE, DELETE or REPLACE) around every L13 page; a source
                 scan keeps save/update/delete/create/insert/increment/forceFill/markVoided out of ReceiptController,
                 ReceiptPolicy and ReceiptBranding; StockTablesTest still allows only SaleCancellationService to call
                 Receipt::markVoided().
               - CONCURRENCY: L13 adds no lock and no write, so no new round. The full check was run again after the
                 redirect change as a regression test. The first run reported 33 failed checks in the rounds that count
                 a completed checkout (U, V, Y, AB, AG): the script's soldOne() still looked for a redirect to
                 /sales/{id}; every round itself said "ok, 0 retries". soldOne() now looks for /receipts/{id} (only the
                 receipt page counts, since a checkout always writes its receipt). Second run on MySQL 8.4.13
                 pharmacare_test: ALL CHECKS PASSED, 0 RETRIES, 95 rounds (A-AG); a checkout held the organization row
                 median 42.9 ms, longest 137.5 ms (42 measured); a cancellation median 32.7 ms, longest 87.8 ms (24).
               - TESTS: ShellStructureTest allows layouts/print.blade.php as a full HTML document (a new layout, plan
                 section 17).
Reason:     The receipt is what the customer takes away: it must show what was sold, at what price and where, exactly as
            recorded, be visible only to those who may see the sale, and never be printed as valid once the sale is
            cancelled.
Affected:   L13; L16 (the Cashier dashboard's receipt figures), L19 (branding is read live), L21 (80 mm layout, optional
            print log, the count query). Sales History is unchanged; Sale Details, Customers, the sidebar and the Cashier
            dashboard gain links. Documents: ROADMAP.md, DATABASE_DESIGN.md section 27, FRONTEND_INVENTORY.md (the screen
            map, questions 17 and 18, the additions and differences), ROLE_PERMISSION_MATRIX.md section 22, MVP_SCOPE.md,
            INFORMATION_ARCHITECTURE.md, CLAUDE.md, README.md.
Migration:  one new migration: receipts_list_index. No table, no column.
Frontend:   Receipts list (Actions, Status filter, Void badge), the receipt page in the shell, the print page and its
            layout, receipt-print.css and receipt-print.js, three sales.css rules (.receipt-void, .receipt-text,
            .receipt-print-unavailable). Deliberate additions: the Status filter, the Void badge, New Sale, the Printed
            line. Deliberate differences: the separate print page in a new tab, the voided receipt visible and marked VOID.
SaaS:       None. Every query is scoped to the organization and the active branch; branding is the receipt
            organization's.
```

**D23 — L14 Prescriptions and Dispensing (approved)**

```text
Decision:   1. SCHEMA: prescriptions (organization, branch, customer nullable, created_by, PRE- reference unique per
               organization, prescriber, date, notes, status; restrictive keys; prescriptions_list_index (organization_id,
               branch_id, prescription_date) and prescriptions_customer_index (customer_id, prescription_date); NO status
               index until L16 shows it is needed), prescription_items (prescription, medicine, quantity, dosage, duration,
               notes; unique (prescription_id, medicine_id)), sales.prescription_id (nullable, restrictive key,
               sales_prescription_index (prescription_id, status)). PrescriptionStatus Pending / Processing / Dispensed /
               Cancelled (the frozen badges); ReferenceType::Prescription (PRE-<year>-<6 digits>, ReferenceNumberService).
               Models: nothing mass assignable; organization, branch, creator and reference never change; the header
               changes only while Pending or Processing; the status only through markProcessing() (PrescriptionService),
               cancelBeforeDispensing() (PrescriptionService), markDispensed() (SaleCheckoutService) and
               returnToPending() (SaleCancellationService), each allowed in ONE class by a source scan; no delete.
            2. ACCESS: Administrator and Pharmacist, the same rights (list, details, add, edit, process, cancel, dispense);
               role:ADMIN,PHARMACIST runs before the {prescription} binding, so the Cashier gets 403 on every route
               whether or not the record exists. The Cashier has NO prescription access, as the frozen prototype has it
               (FRONTEND_INVENTORY questions 3 and 37, ROLE_PERMISSION_MATRIX sections 5 and 17 corrected): no sidebar
               item, no Prescription History (L7), no POS picker (a posted prescription_id is ignored and the sale saved
               with none: CheckoutRequestTest posts a REAL Pending prescription's id and asserts prescription_id NULL and
               the prescription still Pending, approved change 2). Sale Details shows the frozen Prescription row to
               every role that may see the sale: the PRE- number only, a link for the Administrator and the Pharmacist,
               plain text for the Cashier, and never the notes, dosage, duration or item notes (PrescriptionPrivacyTest,
               approved change 4). The ACTIVE branch only (PrescriptionBranchGuard): another branch's prescription is a
               404, with the switch-branch page for the Administrator; another organization's is a 404.
            3. PAGES: the frozen list (5 per page, search over reference, customer, prescriber and medicine names, Status,
               From/To; View, Edit, Process, Dispense, Cancel), details, Add and Edit as full pages (shared _form,
               prescription-form.js; at most 50 items, 10,000 units per item, a medicine once; the date from 1 January
               2000 and not after today in Africa/Kampala; a NEW inactive customer or medicine refused, the current ones
               kept on Edit, question 16), Process and Cancel with the frozen confirmations, the frozen "Prescription
               cannot be edited." page. Edit route: /prescriptions/{prescription}/edit (question 22; IA corrected).
               PrescriptionService (create, update, process, cancel) never touches stock. PrescriptionSaveToken stops a
               double Add or Edit.
            4. EDIT STALE CHECK = THE ITEMS FINGERPRINT (approved change 1): PrescriptionFieldRules::fingerprint() is a
               SHA-256 of the customer and every item's "id:medicine_id:quantity", sorted by id. Every edit replaces the
               item rows, so their ids change: any earlier edit is caught, even within the same second (updated_at has
               one-second precision). The Edit form posts the fingerprint it was rendered with; PrescriptionService
               compares it under the prescription's lock.
            5. DISPENSING = A NORMAL SALE: /prescriptions/{prescription}/dispense (GET prescriptions.dispense, POST
               prescriptions.dispense.store; PrescriptionDispensingController, DispensePrescriptionRequest,
               prescriptions/dispense.blade.php, prescription-dispense.js), the frozen Prescription Dispensing page with
               the customer and lines locked. The page refuses, in the frozen order and as warning toasts on the details
               page: not Pending/Processing, already has a Completed sale, no items, inactive customer, inactive medicine.
               A quantity above the branch's saleable units is shown under its line, #posError says "Some prescribed
               quantities are not available in this branch. Receive stock or edit the prescription before dispensing."
               and Complete Sale is disabled (a deliberate addition). Complete Sale posts once to
               SaleCheckoutService::dispense(), which builds the cart from the prescription's customer and items and runs
               the SAME complete() as the Point of Sale (FEFO, sale_item_batches, SALE / OUT movements, receipt). Read from
               the request: payment method, amount paid, the total shown, the items fingerprint, the one-time
               SaleCheckoutToken and form_complete. Never: medicines, quantities, customer, prices, batches or branch. A
               refusal comes back to the dispensing page with one message in #posError; success opens the receipt with
               the frozen toast; a double submit opens the first receipt.
            6. LOCK ORDER (approved change 5): checkout: branch S, acting user S, organization X, customer S, then step 4b
               prescription X (in this branch, else "not available for dispensing"), its Completed sale S (there must be
               none: the EXACTLY-ONCE check, "This prescription already has a completed dispensing sale."), still Pending
               or Processing, its items S matching the fingerprint the page showed (else "The prescription dispensing
               context changed. Return to the prescription and start dispensing again."), then medicines X in id order,
               FEFO batches X, the SAL / RCP numbers and the writes; sales.prescription_id is set and markDispensed() is
               the LAST write. Sale cancellation: branch S, user S, organization X, sale X, receipt X, then step 5b the
               sale's prescription X (it must be Dispensed, otherwise the whole cancellation is refused: "Prescription
               PRE-... of this sale is not marked Dispensed, so the sale cannot be cancelled. Nothing was changed."),
               sale_items S, allocations S, medicines X, batches X, the writes, returnToPending() LAST. Recording and
               editing: branch S, user S, organization X, (Edit) prescription X and its items S, customer S, medicines S;
               Process and Cancel: branch S, user S, organization X, prescription X. The FOR SHARE read of the Completed
               sale takes a gap lock on sales_prescription_index that could block a sale insert, but every writer of
               sales holds the organization row FOR UPDATE first, so nobody waits in that gap.
            7. SALE CANCELLATION RETURNS THE PRESCRIPTION TO PENDING (ROADMAP L12B note): the prescription can be
               dispensed again; the details page lists each cancelled dispensing sale ("Sale SAL-... was cancelled on
               <date and time>."), the Dispensing Sale card shows only the Completed one, and the list's SAL- line under
               the reference shows only the Completed sale (a deliberate difference: the frozen saleFor() shows any linked
               sale). The Cancel Sale modal says "Prescription PRE-... returns to Pending and can be dispensed again." for
               a dispensing sale ONLY; a normal sale's modal is unchanged (tested; approved change 3).
            8. CUSTOMERS AND DASHBOARD: Prescription History on the customer page (Administrator: the organization;
               Pharmacist: the active branch; 10 per page; never the Cashier). Sidebar Prescriptions is a link; the
               Pharmacist dashboard's View All Prescriptions and Add Prescription link to the pages; the Pending
               Prescriptions figures stay empty until L16.
            9. CONCURRENCY: scripts/concurrency-check.php rounds AH-AP (two dispenses of one prescription; dispense against
               Edit, Cancel Prescription and Process; dispense against a normal checkout of the same 5 units, 4 + 4; sale
               cancellation against a new dispense; 8 prescriptions recorded together (consecutive PRE numbers);
               prescriptions recorded, edited and processed beside checkouts; a mixed round over two branches).
               saleIntegrityProblems() now also checks: a prescription never has two Completed sales; a Dispensed one has
               exactly one and the other statuses none; that sale is in the prescription's branch, for its customer, with
               exactly its items; PRE numbers are unique. Run on MySQL 8.4.13 pharmacare_test: ALL CHECKS PASSED, 0
               RETRIES, 122 rounds (A-AP); a dispense held the organization row median 41.0 ms, longest 172.7 ms (17
               measured); a checkout median 50.0 ms, longest 140.8 ms (54); a cancellation median 30.2 ms, longest
               153.3 ms (30).
Reason:     Dispensing must sell exactly what was prescribed, once, from this branch's stock, through the one checkout that
            already guarantees FEFO, batch allocations, movements and the receipt; recording a prescription must never
            move stock; and the Cashier sees no clinical information.
Affected:   L14; L7 (Prescription History), L12 (SaleCheckoutService step 4b, Sale Details row), L12B (step 5b), L16 (the
            Pharmacist's Pending Prescriptions; a status index if EXPLAIN asks for it), L17 (a dispensing sale is a
            normal sale), L20 (the prescription invariants above). Documents: ROADMAP.md, DATABASE_DESIGN.md sections 22,
            23, 24 and 35, FRONTEND_INVENTORY.md (questions 3, 16, 22, 37, the screen map, section 10.14, mismatch 2),
            ROLE_PERMISSION_MATRIX.md sections 5, 17, 18, 34 and 36, INFORMATION_ARCHITECTURE.md (sections 31 and 32, the
            route list, Prescription → Sale), CLAUDE.md, README.md.
Migration:  new migrations: prescriptions, prescription_items, sales.prescription_id with its key and
            sales_prescription_index.
Frontend:   Prescriptions list, details, Add / Edit, the dispensing page (prescriptions.css, prescription-form.js,
            prescription-dispense.js), the Sale Details Prescription row, the Cancel Sale modal line, Customer
            Prescription History, the sidebar link and two dashboard links. Deliberate additions: the shortage message and
            disabled Complete Sale on the dispensing page, the cancelled-sale lines on details. Deliberate differences:
            the dispensing page has its own route instead of /pos, the list's SAL- line shows only the Completed sale.
SaaS:       None. Every query is scoped to the organization and the active branch; the reference sequence is per
            organization.
```

**D24 — L15 Alerts (approved)**

```text
Decision:   1. ROLES: Low Stock Alerts (/alerts/low-stock, alerts.low-stock) and Expiry Alerts (/alerts/expiry,
               alerts.expiry) for all three roles, GET only, the ACTIVE branch only (CurrentStock::forRequest; a branch id
               from the browser is ignored; no "All Branches", which is a reporting scope for L17). Middleware auth,
               active, no-store and NO role middleware (as /stock); MedicineBatchPolicy::viewAny in the controller. No
               route binding: nothing is looked up by id. The sidebar's Low Stock and Expiry Alerts are links for every
               role. Browser and topbar titles "Low Stock Alerts" and "Expiry Alerts". One thin AlertController
               (lowStock(), expiry()); views resources/views/alerts/{low-stock,expiry,_card}.blade.php.
            2. CASHIER: the same cards and rows; no row buttons, only the frozen "Awareness only"; no Batch Details
               modals (and their receiving relations are not even loaded); no Go to Purchases; no cost or receiving
               field anywhere in the HTML. $showActions (Gate::any is-admin / is-pharmacist) decides the buttons and the
               modals only; it is not a permission.
            3. INACTIVE MEDICINES: excluded from Low Stock (frozen getLowStockAlerts, summary()'s lowStock / outOfStock);
               included in Expiry Alerts (frozen getExpiryAlertBatches, summary()'s batch figures): an inactive
               medicine's expired stock still has to be written off.
            4. FIGURES: CurrentStock::summary() gained expiredBatches (batches with stock, expiry_date < today) and
               unitsAtRisk (remaining units of batches with stock and expiry_date <= today + warning days) in its batch
               query (same bound dates, same forced index); existing callers unchanged. Cards: Low Stock Medicines =
               lowStock, Out of Stock Medicines = outOfStock, Expired Batches = expiredBatches, Expiring Soon =
               expiringBatches (the Current Stock card), Units at Risk = unitsAtRisk. Rows: CurrentStock::lowStockAlerts()
               (addTo() + Active + whereStatus(Low Stock, Out of Stock); whereStatus() now takes one or more statuses)
               and CurrentStock::expiryAlerts() (the branch's batches with quantity_remaining > 0 and expiry_date <=
               warningUntil(); Expired adds expiry_date < today, Expiring Soon expiry_date >= today, all bound values,
               never CURDATE()). ONE CurrentStock per request: the cards, rows, badges, days labels
               (CurrentStock::daysToExpiry() / expiryDaysLabel()) and modals share one "today" even across midnight
               (AlertFiguresTest moves the clock past midnight during the request). Tests prove: the cards equal the
               list totals per status, Units at Risk equals the sum of Quantity Remaining over all expiry rows, and the
               alert cards equal the Current Stock and Medicines cards, with and without filters.
            5. ACTIONS: Low Stock rows (Administrator, Pharmacist): Medicine (pill) and Stock (boxes), frozen. Expiry
               rows: Batch (boxes; opens the shared inventory/stock/_batch-modal, one per row, at most 4), Medicine
               (pill), and a DELIBERATE ADDITION, Stock (boxes, the same label and icon as on Low Stock) to Stock
               Details, where the Administrator writes an expired batch off. Order Batch · Medicine · Stock.
            6. GO TO PURCHASES: Administrator only (@can is-admin), links to purchases.index.
            7. DOUBLED DAYS LABEL: the frozen Expiry screen shows the days label under the date and again in Days to
               Expiry; kept as frozen.
            8. FILTERS: GET parameters search, category, status and page through ListFilter. Status values are exactly
               the frozen labels (Low Stock, Out of Stock; Expired, Expiring Soon); anything else ("In Stock", "Safe",
               junk, an array) and a category that is not the organization's are no filter, never an error. Low Stock
               searches name, generic name and strength; Expiry searches medicine name, generic name and batch number.
               Category lists every category of the organization (as Current Stock). 4 per page, the numbered pager,
               "Showing a–b of n alerts", the "N alert(s)" count of the filtered rows; paging keeps the filters; a page
               past the end redirects to the last page (as Current Stock). Sorts: Low Stock by saleable stock, name, id
               (Out of Stock always has saleable 0, so it sorts first: the frozen order without a CASE); Expiry by
               expiry date, id (every Expired date is before today and every Expiring Soon date is today or later, so
               Expired sorts first: the frozen order without a CASE). Deliberate differences from the frozen screen:
               search submits on Enter or the Search button (frozen: as you type) and Reset Filters shows only while a
               filter is active (frozen: always), both as on Current Stock (the shared x-filter-bar and forms.js
               data-auto-submit; no new JavaScript).
            9. DASHBOARD: links only, figures stay dashes until L16; no sidebar badges. Administrator: Expired Batches →
               alerts.expiry?status=Expired, Out of Stock → alerts.low-stock?status=Out of Stock, Low Stock Items →
               alerts.low-stock?status=Low Stock, Expiring Soon → alerts.expiry?status=Expiring Soon (the frozen
               data-dashboard-alert-filter values). Pharmacist: View All Expiry Alerts, the Expiry Alerts quick action,
               View Low Stock. Cashier: BOTH Stock Awareness cards (Out of Stock, Low Stock Medicines) → Current Stock
               without a filter, as frozen (they were still "not available" after L11A). x-dashboard.alert-cards takes
               an optional url (with an aria-label "View <label>"); dashboard.css styles `.dashboard-alert a` like the
               frozen button.
           10. INDEX: none, and no index hint. EXPLAIN on MySQL 8.4.13, pharmacare_test, after ANALYZE: 2,000 medicines
               (10% inactive), 20 categories, 20,000 batches in the branch (10,000 in another), expiries 2 years back to
               2 years ahead (1,785 alert rows: 1,479 Expired, 306 Expiring Soon).
               - Low Stock (unchanged addTo() plan): medicines ref medicines_status_index (temporary, filesort) + derived
                 batch totals through the forced medicine_batches_stock_index (15,042 rows): page 61 ms, count 60 ms;
                 Out of Stock 59 / 64 ms; Low Stock + search 59 / 59 ms; category 53 / 54 ms. The same per-medicine
                 branch total Current Stock and summary() already compute (summary() 103 ms); no index changes it.
               - Expiry, as built: medicine_batches ref medicine_batches_branch_id_foreign (15,042 rows, filesort of
                 the ~1,800 matches): all 39 ms / count 33 ms; Expired 41 / 33; Expiring Soon 40 / 34; search (+ eq_ref
                 medicines subquery) 49 / 40; category (medicines category index first, then the stock index) 2.3 /
                 1.8 ms. With FORCE INDEX medicine_batches_stock_index: 29 / 30 / 9 / 37 ms.
               - With a temporary (organization_id, branch_id, expiry_date) index (created, measured, dropped): range
                 scan without filesort, page 0.85 / 0.92 / 0.69 / 1.19 ms, but the counts stay 27 / 33 / 1.6 / 43 ms
                 (the range reads every expired batch the branch ever had and checks quantity_remaining row by row).
               Not added: the page cost is dominated by summary() (already paid by every stock page) and the count,
               which the index does not help; it would add a migration and an index on every batch insert. Look again
               in L21 with real volumes.
           11. NO WRITES, NO LOCKS: no alert table or stored alert, no lock, no new concurrency round (the next round
               letter stays AQ); scripts/concurrency-check.php was not run (no locking class changed). AlertNoWritesTest
               snapshots medicines, medicine_batches, stock_movements, sales, receipts and prescriptions and the query
               log (no INSERT, UPDATE, DELETE or REPLACE; sessions and cache are `array` in tests, so nothing is
               excluded) around both pages for each role, and scans the controller and views.
           12. ALSO DECIDED: x-table-card gained an optional `heading` slot (drawn inside the card above the table, the
               frozen .alerts-table-heading); the frozen alerts-summary-card markup is the partial alerts/_card; the
               "strength · dosage form" line drops an empty part on both pages (the frozen Expiry row would print
               "undefined"); the header uses x-page-header class="alerts-header" (breadcrumbs class as on every other
               page). INFORMATION_ARCHITECTURE.md sections 37 and 38 (Shortage column, Expiry Date Range filter, View
               Stock for the Cashier) are older than the frozen alerts.js and ROLE_PERMISSION_MATRIX.md sections 23 and
               24; the frozen screen and the matrix are followed and the IA corrected.
Reason:     Alerts must never disagree with Current Stock or the Medicines list, so they are the same CurrentStock queries
            with the same "today", read-only, for the active branch; the Cashier needs awareness, not actions.
Affected:   L15; L11A (CurrentStock: summary() keys, whereStatus(), lowStockAlerts(), expiryAlerts(), daysToExpiry(),
            expiryDaysLabel()), the dashboards (links), x-table-card, x-dashboard.alert-cards; L16 (dashboard figures and
            tables from summary() and the same two queries), L17 (alert reports reuse the same queries), L21 (look at
            the expiry index again with real volumes). Documents: ROADMAP.md, ROLE_PERMISSION_MATRIX.md sections 23
            and 24, FRONTEND_INVENTORY.md (screen map, role notes, page titles), INFORMATION_ARCHITECTURE.md (sections
            36-38, the route list), CLAUDE.md, README.md.
Migration:  none.
Frontend:   the two alert pages (alerts.css as frozen, medicines.css for .medicine-secondary), the sidebar links, the
            dashboard links (dashboard.css: one selector). Deliberate addition: the Stock button on expiry rows.
            Deliberate differences: search on Enter / Search, Reset Filters only while a filter is active.
SaaS:       None. Every query is scoped to the organization and the active branch.
```

**D25 — L16 Dashboard (approved)**

```text
Decision:   1. SCOPE: every figure and table of the three dashboards is for the ACTIVE branch, for every role, the
               Administrator included (the scope of Current Stock, the alert pages, Sales History, Receipts, Purchases
               and Prescriptions); organization-wide ("All Branches") figures belong to L17 Reports. The one exception
               is Active Medicines: the organization's Active medicines, exactly the Medicines page card (the catalog
               is organization-wide). ONE "today" per request: DashboardData takes the Kampala date of its CurrentStock
               (CurrentStock::forRequest() reads it once) for the stock summary, the sales and receipt windows and the
               header date (x-dashboard.header takes :today, so the date shown cannot belong to another day than the
               figures). Sales "today" is Sales History's Today window, [today 00:00, tomorrow 00:00); the 30-day
               window is its Last 30 Days preset (>= today - 29 days, 00:00). All bound as values, never CURDATE() or
               NOW(). The header copy stays as frozen.
            2. FIGURES, all from existing sources, never an independent total; sales figures Completed only.
               Administrator: Active Medicines (Medicine::forOrganization + Active, the Medicines card query); Saleable
               Stock, Low Stock Medicines (lowStock only, frozen), Expiring Batches ("Within N days", N from the
               expiry warning days) and the four Operational Alerts (expiredBatches, outOfStock, lowStock,
               expiringBatches) from CurrentStock::summary(); Today's Sales (UGX total) and "N completed
               transactions" through SalePolicy::limitToVisible(). Pharmacist: Active Medicines, Low Stock Medicines,
               Expiring Batches, Pending Prescriptions (decision 3), Today's Pharmacy Sales (every seller's sales in
               the branch, as Sales History shows the Pharmacist). Cashier: Today's Sales and Transactions (own
               Completed sales: SalePolicy::limitToVisible() already limits it), Receipts Generated (decision 4), Low
               Stock Awareness = lowStock + outOfStock (frozen), the Stock Awareness cards outOfStock / lowStock. The
               SUM(total_amount) is passed to Money::ugx() as the DECIMAL string MySQL returns, never a float.
               summary() runs ONCE per request (DashboardData::stockSummary() memoizes it; the tests count it).
            3. PENDING PRESCRIPTIONS = Pending + Processing (PrescriptionStatus::isOpen(): a Processing prescription is
               still awaiting dispensing, as in the frozen code), through PrescriptionPolicy::limitToVisible() plus
               inBranch() (the Administrator's limitToVisible() is organization-wide). The table: the 4 newest in the
               Prescriptions list order (prescription_date, then id, descending). A prescription returned to Pending by
               a sale cancellation counts again (tested through the real dispense and cancellation services). No status
               index (decision 9).
            4. RECEIPTS GENERATED AND RECENT RECEIPTS count VALID receipts only (voided_at NULL) through
               ReceiptPolicy::limitToVisible(): the frozen code takes receipts from Completed sales, and a receipt is
               voided exactly when its sale is cancelled (L12B), so the two are the same receipts. Receipts Generated =
               the Receipts list with Date = Today and Status = Valid; Recent Receipts = the 5 newest by issued_at,
               then id.
            5. RECENT PURCHASES AND RECENT RECEIVING = the branch's 3 RECEIVED purchases with the newest received_at,
               then id (frozen), through the Purchases list's own scopes and status (forOrganization, inBranch, Status
               = Received), one method for both panels. THIS REPLACES THE D16 NOTE ("the same query as the Purchases
               list, newest purchase date first"); ROADMAP.md says so. Only PurchaseService::receive() makes a purchase
               Received and it sets received_at in the same save, so a Received purchase always has it; the order needs
               no fallback (the time shown falls back to the purchase date only defensively). Draft and Cancelled never
               show. Recent Receiving is the frozen compact list: reference, "Supplier · N medicine line(s)" (items
               counted by withCount, no N+1), the received time.
            6. TOP SELLING = Completed sales of the active branch in the last 30 days (decision 1), summed by
               sale_items.quantity, top 4, ties by medicine name then id; the current medicine name; "N unit(s)"; the
               frozen empty state. The visible sales are a whereIn subquery (SalePolicy::limitToVisible() + Completed
               + the window, select id) under one grouped sale_items join, so the visibility rule is not written a
               second time as a join condition. DELIBERATE DIFFERENCE: the line reads "Units sold, last 30 days"
               (frozen "Completed sale units", which counted all time). A cancelled sale never counts.
            7. ROWS: Recent Sales 5, Recent Receipts 5, Recent Purchases 3, Recent Receiving 3, Expiry Alerts 4 (the
               first rows of CurrentStock::expiryAlerts(), Expired first), Low Stock 4 (lowStockAlerts(), Out of Stock
               first), Pending Prescriptions 4, Top Selling 4. Recent Sales: the Sales History order (sale_date, then
               id, descending), Completed only; the Administrator's has the Cashier column (Processed By), the
               Cashier's has none (always their own). TIMES: ONE date-and-time format, "j M, g:i A" (e.g. "3 Dec, 4:10
               PM", Kampala, no year), through the component x-dashboard.time (a <time datetime="ISO-8601">); DELIBERATE
               DIFFERENCE (frozen: the time alone, ambiguous once rows come from earlier days). Expiry Date and
               Prescription Date keep the module pages' date format, Recent Purchases' Date the purchase date as on the
               Purchases list. LINKS (DELIBERATE ADDITION): the sale, receipt, purchase and prescription reference
               numbers link to Sale Details, the receipt page, Purchase details and Prescription details, each under
               @can('view', $record), so only a link the user may open is drawn (the target pages keep their own
               checks); the Cashier's Recent Receipts links both the receipt and its sale (the eager-loaded sale carries
               organization_id, branch_id, user_id, customer_id, sale_reference, total_amount and status, the columns
               SalePolicy::view and the row need). Medicine names stay plain text. Every value is escaped by Blade
               (the frozen dashboard.js was not).
            8. READ-ONLY: no table, no write, no lock, no cache, no new concurrency round (the next round letter stays
               AQ); scripts/concurrency-check.php was not run (no locking class changed). DashboardNoWritesTest
               snapshots medicines, medicine_batches, stock_movements, sales, receipts, purchases and prescriptions and
               the query log around each role's dashboard, and scans the controller, DashboardData, views/dashboard and
               components/dashboard for writes and locks.
            9. INDEXES: none added, no migration. One index hint: the Cashier's Recent Sales forces
               sales_user_history_index, as Sales History does (D20). Measured below.
           10. ALSO DECIDED (left open by the prompt): the class App\Support\DashboardData (forRequest(), stockSummary(),
               activeMedicines(), todaysSales(), recentSales(), receiptsIssuedToday(), recentReceipts(),
               recentReceivedPurchases(), topSellingMedicines(), openPrescriptionCount(), openPrescriptions(),
               expiryAlertRows(), lowStockRows()), built once per request by DashboardController::show(Request), which
               passes each role's view only that role's values (the Cashier's: no purchase, supplier, cost or
               prescription value; no prescription query runs for it). The component x-dashboard.time ("j M, g:i A",
               no year) and x-dashboard.recent-sales (show-cashier). Singular wordings: "1 completed transaction",
               "Within 1 day", "1 unit", "1 medicine line". The header date comes from the same "today". The kpi
               `value` and the alert-card `count` are required props now (no dashboard shows a dash). DashboardShellTest's
               "dashboard values are empty" test was replaced (approved) by "with no data, every figure is 0 or UGX 0
               and every table shows its frozen empty state, never a dash", for the three roles.
            MEASURED on MySQL 8.4.13, pharmacare_test (busy fixture, built after migrate:fresh + RoleSeeder, not
            committed): one organization with Main and Second Branch and another organization. 2,050 medicines (2,000
            ours, every tenth Inactive; 50 the other organization's), 20 categories; 30,500 batches (20,000 Main,
            10,000 Second, 500 other; expiries two years back to two years ahead, one in five depleted); 500
            customers, 50 suppliers; 10,300 sales with 30,967 sale items and 10,300 receipts (Main 7,000 with 60
            today; Second 3,000 with 20 today; other 300 with 5 today; one sale in ten Cancelled, so 1,033 voided
            receipts). Main sellers: cashier1 40%, cashier2 20%, cashier3 20%, cashier4 10%, the Administrator and the
            Pharmacist 5% each, cashier5 none (2,794 / 1,377 / 1,396 / 728 / 0 sales). 2,000 purchases (1,400 Main,
            600 Second; 70% Received, 20% Draft, 10% Cancelled; 3 items each); 2,000 prescriptions (1,400 Main, 600
            Second; 10% Pending, 5% Processing, 75% Dispensed, 10% Cancelled; 2 items each).
            One dashboard request through the HTTP kernel (signed-in user set on the guard; warm runs):
               - Administrator: 16 queries, 154-157 ms, SQL 128 ms.
               - Pharmacist: 18 queries, 253-270 ms, SQL 225 ms.
               - Cashier with 2,794 sales (cashier1): 15 queries, 142-144 ms, SQL 116 ms.
               - Cashier with no sale (cashier5): 12 queries (no receipt or customer eager load), 133-137 ms, SQL 118 ms.
               These four were measured before the Cashier hint (decision 9). After adding it, the fixture was rebuilt
               (same seed) and measured again: Administrator 16 queries, 185-198 ms; Pharmacist 18, 288-326 ms;
               cashier1 15, 175-182 ms; cashier5 12, 167-186 ms; the hinted Recent Sales query 0.56 / 0.71 ms. Every
               role was about 20% slower in that run, the Administrator's unchanged code included, so the difference
               is the machine, not the hint; the query counts are the same.
               The counts include the shell's own queries (role, organization, branch, settings). summary() runs once
               in every role (one stock query and one batch query: 60 ms + 45 ms, the same as on Current Stock); the
               Pharmacist's Expiry Alerts (42 ms) and Low Stock (63 ms) tables are the alert pages' queries. Everything
               else is under 14 ms. The tests prove the count does not grow with the rows (1 row = 5 rows).
            EXPLAIN (median of 7 runs):
               - Today's Sales, Administrator / Pharmacist: sales range sales_history_index, 60 rows, 0.5 ms. Cashier:
                 range sales_user_history_index (chosen without a hint), 24 rows, 0.5 ms; cashier5: ref
                 sales_user_id_foreign, 1 row.
               - Recent Sales, Administrator: ref sales_history_index backward index scan, LIMIT 5 stops early, 0.4 ms.
                 Cashier WITHOUT a hint: sales_history_index backward scan filtered by user (EXPLAIN ANALYZE: the scan
                 walks the branch's sales until five of this cashier's are found, so the cost grows with the other
                 cashiers' sales since this one's last; 0.57-0.71 ms here, unbounded for a cashier whose last sale is
                 old); WITH force index (sales_user_history_index): index lookup on this cashier's rows, 5 rows read,
                 0.39-0.55 ms for cashier1-4 and 0.45 ms for cashier5. The same need as D20, so the hint is used.
               - Receipts Generated (Cashier): receipts range receipts_list_index (60 rows) + sales eq_ref PRIMARY,
                 0.8 ms; cashier5: sales ref sales_user_id_foreign first, then receipts_sale_unique, 0.6 ms.
               - Recent Receipts (Cashier): receipts_list_index backward + sales eq_ref, 1.3 ms; cashier5 0.7 ms. The
                 same plan as the Receipts list, which D22 left without a hint; no hint here either.
               - Recent Purchases / Recent Receiving: purchases ref purchases_status_index (1,395 rows) + filesort, the
                 items count by purchase_items_purchase_id_foreign, 4 ms. Not worth an index at this size.
               - Pending Prescriptions count: prescriptions ref prescriptions_branch_id_foreign, 1,400 rows, 2.5 ms;
                 rows: range prescriptions_list_index backward, 0.4 ms. No (organization_id, branch_id, status) index.
               - Top Selling: sales range sales_history_index (670 rows in the window) + sale_items ref
                 sale_items_sale_id_foreign + medicines eq_ref, temporary + filesort of the grouped rows, 13.7 ms.
               - Active Medicines: index_merge of medicines_status_index and the organization key, 1.9 ms.
Reason:     The dashboard is the first page after sign-in and must never disagree with the pages it summarizes, so it
            calls the module pages' own queries and policies with the same "today", for the active branch, and writes
            nothing; organization-wide figures are reports.
Affected:   L16; L11A / L15 (CurrentStock summary(), lowStockAlerts(), expiryAlerts()), L12 / L12B (SalePolicy,
            Completed only), L13 (ReceiptPolicy, valid receipts), L14 (PrescriptionPolicy, Pending + Processing), L9 /
            L10 (Received purchases by received_at; the D16 note replaced), L17 (organization-wide figures and the Top
            Selling rule), L20 (dashboard reconciliation), L21 (the dashboard cost with real volumes). Documents:
            ROADMAP.md, ROLE_PERMISSION_MATRIX.md sections 7 and 34, FRONTEND_INVENTORY.md (screen map, question 24,
            the escaping note), CLAUDE.md, README.md.
Migration:  none.
Frontend:   the three dashboard views (frozen markup, real values), components/dashboard (time and recent-sales new;
            kpi and alert-cards without the dash fallback; header with the shared date). No CSS or JavaScript change.
            Deliberate differences: the Top Selling line and the date-and-time format ("Within N days" is the frozen
            note, replacing the placeholder "Within the expiry warning period"). Deliberate addition: the
            reference links.
SaaS:       None. Every query is scoped to the organization (and the active branch); nothing is stored.
```

**D26 — L17 Reports (approved; L17A built and signed off, L17B built and signed off, L17C built and signed off (Export CSV))**

```text
Decision:   Each item says which part it belongs to.
            1. ACCESS (L17A): the Cashier has NO Reports page: every /reports/* route is role:ADMIN,PHARMACIST (403
               before anything is read; no sidebar item); Sales History and Receipts remain its sales views (answers
               FRONTEND_INVENTORY question 2). The Pharmacist sees all seven tabs, the Purchases Report included (it
               already sees purchase totals on /purchases), for its branch only (answers question 4). The Administrator
               sees all seven. Each action also calls Gate::authorize('viewAny', MedicineBatch::class), as Current
               Stock and the alert pages do. Nothing on the three stock reports is a cost, supplier or receiving value.
            2. SPLIT (L17A / L17B): L17A = the shell (heading, toolbar, the seven tabs, print), the scope, Inventory,
               Low Stock and Expiry ("As of today"); L17B = the periods, Sales, Purchases, Stock Movement, the Overview
               and CSV export on every tab. One route per tab, filters in the query string, server-rendered.
               SPLIT AGAIN (L17B / L17C, decided at L17B planning): L17B = the periods, the Overview and the three period
               reports; L17C = Export CSV on the six report tabs (item 7), which stays the disabled button until then.
            3. SCOPE (L17A, L17B follows it): Administrator: Current Branch (the active branch, default) or All
               Branches on every tab; Pharmacist: its branch only, the frozen disabled "Assigned Branch (<name>)", and a
               scope=all it sends is ignored like any unknown filter value (ReportScope::fromRequest, commented). All
               Branches = every branch of the organization, Active AND Inactive (an inactive branch may still hold
               stock), ordered by name then id, "(Inactive)" after an inactive branch's name; one CurrentStock per
               branch (L17B: one branch-scoped query per branch); the frozen Branch column (first); it never changes the
               active branch in the top bar. View (Inventory) links to Stock Details only on the ACTIVE branch's rows
               (Stock Details is an active-branch page); other rows show the frozen muted "Branch-aware". Answers
               question 26.
            4. PERIODS (L17B): the frozen presets Today, Last 7 Days, Last 30 Days (default), This Month, Custom Range;
               Kampala days bound as values from one "today"; "Start date cannot be after end date."; custom dates not
               after today and not before 1 Jan 2000; either date may be empty; purchases filtered by purchase_date,
               Purchase Value from Received purchases only.
            5. FILTERS (L17A for the stock reports; L17B for the rest): as frozen, read on the server through
               ListFilter (an unknown category id or status value is no filter); Stock Movement lists all 7 real types
               and shows "In" / "Out" instead of the frozen "In Stock" / "Out of Stock" badges (L17B); 8 rows per page
               (frozen PAGE_SIZE) with the numbered pager and "N results"; a page past the end goes to the last page;
               the cards ignore the filters (as L15; DELIBERATE DIFFERENCE: the frozen cards counted the filtered rows).
               Inventory: search name and generic name (Current Stock's), Category, Stock Status (In Stock, Low Stock,
               Out of Stock). Low Stock: search name, generic name and strength (Low Stock Alerts'), Category, Stock
               Status with Low Stock and Out of Stock only (DELIBERATE DIFFERENCE: the frozen report also offered In
               Stock, which can never match a low-stock row). Expiry: search name, generic name and batch number (Expiry
               Alerts'), Category, Expiry Status (Expired, Expiring Soon). The toolbar form sends scope, category and
               status with the value "all" for "no filter" (frozen option values).
            6. NO COST (L17): no cost of goods sold, profit, stock valuation or write-off value in L17; the movement
               report keeps the frozen columns (no reason or value column). The recorded rules stay in ROADMAP.md (L11B,
               L12) for a later approved report.
            7. CSV EXPORT (L17C; was L17B): a server-side GET of the same filtered, policy-limited query, streamed, every row,
               UTF-8 with BOM, plain numbers, a cell starting with =, +, -, @, a tab or a carriage return prefixed with
               '; the frozen toasts ("There are no filtered report rows to export." / "Filtered report CSV prepared.").
               Answers question 25. In L17A and L17B Export CSV is shown disabled (item 11). The Overview has no
               Export (frozen). Built in L17C (item 13).
            8. RECONCILIATION (L17A for the stock reports): every report figure equals its module page (Current Stock,
               Low Stock Alerts, Expiry Alerts; in L17B Sales History, Purchases, Stock Movements); All Branches equals
               the sum of the branch reports, and its rows are exactly the union of the branch reports' rows.
            9. INDEXES (L17A): only where EXPLAIN on the busy fixture shows a need. None needed: no index, no migration
               (measured below).
           10. READ-ONLY (L17): no table, write, lock or cache; no new concurrency round (the next letter stays AQ);
               scripts/concurrency-check.php was not run (no locking class changed). ReportNoWritesTest snapshots the
               stock, sale, receipt, purchase, prescription and branch tables and the query log around each report in
               both scopes, and scans ReportController, ReportScope, StockReports and views/reports for writes.
           11. ALSO DECIDED IN L17A (left open by the prompt):
               - Classes: App\Http\Controllers\ReportController (index(), inventory(), lowStock(), expiry(); the seven
                 tabs in its TABS constant), App\Support\ReportScope (fromRequest(), stocks(), label(), branchLabel(),
                 isActiveBranch(), query()), App\Support\StockReports (inventory(), lowStock(), expiry(); summary()
                 memoized per branch id; combine()). CurrentStock gained forBranch(Branch) (the same organization,
                 today and warning days for another branch of the organization; another organization's branch throws),
                 physicalUnits() and the FIGURE_CASTS constant (addTo()'s casts, named once so a wrapped row reads
                 back exactly like a Current Stock row). CurrentStockRuleTest proves forBranch() and physicalUnits();
                 the existing CurrentStock tests are unchanged and pass.
               - Routes: reports.index (/reports, redirects to reports.inventory until the Overview exists),
                 reports.inventory, reports.low-stock, reports.expiry; GET only.
               - The disabled L17B tabs and Export CSV: <button type="button" data-unavailable="<label>"
                 aria-disabled="true">, the shell's existing "<label> is not available yet." toast (as the sidebar's
                 future pages); in L17B they become links. The browser spec clicks them with force: true (Playwright
                 refuses aria-disabled elements), commented.
               - PHYSICAL UNITS: CurrentStock::physicalUnits() = summary()'s medicine query WITHOUT the Active filter,
                 adding up addTo()'s physical_stock: every remaining unit of the branch's batches, expired included,
                 every medicine (Active and Inactive), so it equals the sum of the Physical column with no filter.
                 Saleable Units, Low Stock and Out of Stock are summary()'s figures, which count ACTIVE medicines only,
                 while the rows list Inactive ones too (Current Stock has the same difference); why-comment in
                 StockReports::inventory().
               - ALL BRANCHES IN SQL: each branch's own CurrentStock query (addTo(), lowStockAlerts(), expiryAlerts(),
                 plus the filters) gets reorder() and SELECT ? AS report_branch_id, ? AS report_branch_position; the
                 parts are joined with UNION ALL inside FROM (...) AS report_rows, and the outer query sorts and
                 paginates (8 rows, withQueryString); the count is SELECT count(*) FROM (...) AS report_rows. PHP
                 receives one page and the total, never every row. Current Branch goes through the same wrapper: with
                 one part MySQL merges report_rows into the outer query (EXPLAIN below), so the plan is the module
                 page's own.
               - CROSS-BRANCH ORDER: the module page's order, then the branch position (name, then id). Inventory: name,
                 id (Current Stock's); Low Stock: saleable_stock, name, id (lowStockAlerts()'s: Out of Stock first);
                 Expiry: expiry_date, id (expiryAlerts()'s). Each outer orderBy has a why-comment naming the
                 CurrentStock method it copies (an ORDER BY inside a UNION part has no effect); the order tests (9+
                 rows with ties) compare with the module pages row for row on pages 1 and 2.
               - DATES: 'd M Y' (the module pages' format) for As of, Nearest Valid Expiry and Expiry Date; Generated
                 'd M Y g:i A' (now(), the one clock read; As of is CurrentStock's today, so across midnight the two may
                 name different days, commented).
               - PHARMACY NAME: Brand::forOrganization() (the name of the page title and the top bar), not
                 ReceiptBranding.
               - SEARCH BUTTON (DELIBERATE ADDITION): the frozen search filtered as you typed; a submit button also
                 makes Enter work (a form with two text fields, Search and the disabled Report Date, does not submit on
                 Enter without one). One phone rule in reports.css: below 768 px the four toolbar buttons sit two by
                 two (390 px overflowed sideways without it).
               - DAYS TO EXPIRY: CurrentStock::expiryDaysLabel() ("Expired N days ago", "Expires today", "Expires in N
                 days"), the Expiry Alerts wording (DELIBERATE DIFFERENCE: frozen "N days").
               - PRINT: Print Report calls window.print() (report-print.js) and prints the page on screen, the current
                 page of 8 rows, as frozen; the print header "<pharmacy name> · <report>", "Operational reporting for
                 one pharmacy organization.", Scope ("All Branches" or the branch name), As of, Generated; the footer
                 "<pharmacy name> · Generated operational report".
               - The Overview's "Reports Overview" heading button is left out until L17B.
               - Tests that expected Reports to be "not available yet" keep their intent with another future page:
                 DashboardShellTest (the sidebar button) and SalesNavigationTest's Pharmacist case use Profile, its
                 Administrator case System Settings, and also checks that View Reports links to reports.index;
                 role-login.spec.cjs checks that no Reports button is left and still clicks Profile.
               - Routes reports.* sit in the auth, active, no-store group, with role:ADMIN,PHARMACIST.
               - INDEX OUTCOME: none (item 9).
            MEASURED on MySQL 8.4.13, pharmacare_test (busy fixture, stock data only, built after migrate:fresh +
            RoleSeeder, not committed; run when Pest and Playwright were not running): one organization with Main,
            Second and Third Branch (Third Inactive) and another organization. 2,050 medicines (2,000 ours, every tenth
            Inactive; 50 the other organization's), 21 categories (20 ours); 35,500 batches (20,000 Main, 10,000 Second,
            5,000 Third, 500 other; expiries two years back to two years ahead, one in five depleted); today 2026-12-04.
            One report request through the HTTP kernel, signed-in Administrator, median ms (queries, summary() runs,
            rows in the report):
               - Inventory Current: page 1 306.5 (15 q, summary x1, 2,000 rows); page 249 318.2; search + category +
                 status 311.8 (2 rows). All Branches: page 1 675.6 (22 q, summary x3, 6,000 rows); page 749 672.1;
                 filtered 643.4 (27 rows), its page 2 555.9.
               - Low Stock Current: page 1 124.8 (14 q, 169 rows); page 20 133.2; filtered 128.0 (1 row). All Branches:
                 489.6 (19 q, 1,846 rows); page 229 500.8; filtered 468.9 (24 rows), page 2 458.9.
               - Expiry Current: page 1 220.1 (14 q, 8,264 rows); page 1032 230.3; filtered 152.1 (207 rows), page 2
                 146.4. All Branches: 448.4 (19 q, 14,524 rows); page 1814 443.3; filtered 252.4 (363 rows), page 2
                 306.4.
               - A Pharmacist's scope=all: 15 q, summary x1, 305.8 ms (the current branch).
               - The module pages for comparison (13 q each), page 1 / later / filtered: /stock 306.8 / 175.4 / 130.0;
                 /alerts/low-stock 275.2 / 261.7 / 254.0; /alerts/expiry 215.6 / 222.4 / 144.5.
               summary() runs once per branch per request (counted). The counts include the shell's own queries; the
               tests prove the count does not grow with the rows.
            EXPLAIN:
               - Inventory Current, rows: medicines index medicines_name_index + <derived3> <auto_key0> (the stock
                 totals through medicine_batches_stock_index, 17,701 rows); NO derived table for report_rows, so MySQL
                 merged the wrapper: the same plan as Current Stock. Rows 57 ms, count 62 ms. Cards: summary()'s
                 medicine query 60 ms (medicines_status_index), its batch query 43 ms, physicalUnits() 56.5 ms
                 (organization key, Using index).
               - All Branches: <derived2> ALL + filesort over about 60,019 estimated rows; inside, each union part runs
                 its branch's own plan. Inventory rows 145 / count 160 ms (filtered 115 / 124); Low Stock 128 / 129
                 (filtered 112 / 111); Expiry 100 / 93 (medicine_batches_branch_id_foreign; filtered 11 / 10).
               - Expiry Current: 45 / 33 ms through medicine_batches_branch_id_foreign + filesort, the Expiry Alerts
                 plan (D24 decided no index).
            A/B of the wrapper (change B), median of 25 alternating runs, the plain CurrentStock query vs the fromSub
            wrapper, rows / count ms: Inventory p1 58.1 / 57.5 and 58.2 / 60.2, p249 70.3 / 70.0 and 59.0 / 60.4,
            filtered 60.8 / 62.0 and 56.9 / 57.4; Low Stock p1 64.9 / 65.8 and 62.3 / 64.1, p20 64.0 / 65.5,
            filtered 59.0 / 59.0 and 58.3 / 58.3; Expiry p1 43.4 / 43.4 and 34.1 / 34.3, p1032 50.9 / 50.3, filtered
            5.8 / 6.0, filtered p24 6.1 / 6.3. The same rows in every case. Page level, median of 15 alternating runs,
            report vs module page: Inventory 309.9 vs 249.3 (filtered 336.3 vs 263.0), Low Stock 268.9 vs 287.8
            (249.0 vs 246.8), Expiry 210.0 vs 211.7 (141.8 vs 143.8). CHOSEN: the fromSub path for Current Branch
            too; the Inventory difference is the Physical Units card (physicalUnits(), about 57-60 ms), not the
            wrapper.
           12. DECIDED IN L17B (built and signed off):
               - Classes: App\Support\ReportPeriod (the ONE place of a period: PRESETS, DEFAULT 'last30', EARLIEST
                 '2000-01-01'; fromRequest($stock->today), isValid(), isCustom(), firstDay(), lastDay(),
                 limitTimestamps(), limitDates(), label(), query()); App\Support\PeriodReports (overview(), sales() /
                 salesCards(), purchases() / purchaseCards(), movements() / movementCards(); one short method per
                 report and one per report's cards); ReportScope::combine() / combined() (moved from StockReports,
                 which now calls them); StockReports::lowStockCards() / expiryCards() (public, read by the Overview);
                 Money::averageToShilling() (half up to a whole shilling, string maths, never a float);
                 MovementDirection::shortLabel() ("In" / "Out").
               - Routes: reports.index now shows the Overview (no redirect); reports.sales (/reports/sales),
                 reports.purchases (/reports/purchases), reports.movements (/reports/movements); GET only, the same
                 group and role middleware. Each action also asks its module's viewAny (Sale, Purchase,
                 StockMovement); the Overview asks Sale, Purchase and MedicineBatch.
               - PERIODS: every day from CurrentStock's one "today" (never today() / now()). ONLY TODAY AND A CUSTOM
                 END DATE HAVE AN END: Last 7 Days (today and the six days before), Last 30 Days (today and the 29
                 before) and This Month (from the 1st) have a start and no end, exactly as Sales History's and Stock
                 Movements' presets, so a report and its module page run the same SQL; no workflow dates anything
                 after today, so "no end" and "up to today" give the same rows. A custom range may leave either date
                 empty.
                 limitTimestamps() (sale_date, occurred_at) binds ">= first day 00:00" and "< the day after the last
                 day, 00:00", exclusive, as Sales History and Stock Movements bind it ("<= 23:59:59" would miss a
                 fraction of a second); limitDates() (purchase_date) compares dates with dates, both ends inclusive, as
                 the Purchases list's From / To. VALIDATION ORDER (custom range only; the first failing check wins):
                 "Dates cannot be after today.", "Dates cannot be before 1 Jan 2000.", "Start date cannot be after end
                 date."; an invalid period shows the message, matches no row (whereRaw('1=0')) and gives zero cards.
                 The date fields carry min 2000-01-01 and max today. label() names the period in the print header (the
                 preset label, or "From <d M Y>", "Up to <d M Y>", "<a> – <b>", "All dates"; DELIBERATE DIFFERENCE:
                 frozen printed "Custom Range" unless both dates were set); query() returns only non-default values,
                 so the tabs, the Overview's links and the "Reports Overview" link keep scope and period.
               - ROWS: each branch's part comes from the module page's OWN scope and filters: Sales =
                 SalePolicy::limitToVisible() by sale_date, Sales History's search (reference, customer, Processed By,
                 Walk-in Customer), Payment Method and Sale Status; Purchases = Purchase::forOrganization()->inBranch()
                 by purchase_date, the frozen search over reference, supplier invoice number and supplier name
                 (DELIBERATE DIFFERENCE: the Purchases list does not search the invoice number), Supplier (Inactive
                 suppliers included), Purchase Status in the frozen order; Stock Movement =
                 StockMovement::forOrganization()->inBranch() by occurred_at, the Stock Movements page's search
                 (medicine name or generic name, batch number, reference, user name) and type. The parts select the
                 WHOLE row (sales.*, purchases.*, stock_movements.*; why-comment): combine() adds the branch columns
                 with selectRaw(), which would replace the default *, and SalePolicy::view() / PurchasePolicy::view()
                 (the View links' bindings) read organization_id and user_id. The outer ORDER BY REPEATS the module
                 page's order (sale_date, id desc; purchase_date, id desc; occurred_at, id desc), because an ORDER BY
                 inside a UNION part has no effect; then report_branch_position, ALWAYS ASCENDING (even when the
                 module order is descending), so All Branches lists tied rows branch by branch in the scope's order.
                 8 per page, numbered pager, "N results".
               - MOVEMENT TYPES: the Movement Type filter lists MovementType::cases() in their enum order
                 (Purchase Receipt, Sale, Sale Cancelled, Adjustment In, Adjustment Out, Expired Stock, Damaged Stock:
                 the frozen four keep their order, Sale Cancelled follows Sale, the two write-offs come last), labelled
                 with label(); every type is offered, not only those present (DELIBERATE DIFFERENCE from the Stock
                 Movements page, which lists the types present in the branch sorted by label; the report's list must
                 not depend on the scope). The direction badge shows "In" / "Out" (shortLabel()); the reference is plain text.
               - CARDS: they follow scope and period, never the filters. Each report's cards are ONE aggregate query
                 over the UNION ALL of the branch parts (PeriodReports::aggregate(), DB::query()->fromSub(...,
                 'report_rows')): never one query per branch per card. DECIMAL sums stay text into Money. Sales:
                 Revenue, Transactions, Average (averageToShilling, half up) and Mobile Money from COMPLETED sales
                 only; Cancelled rows are listed with their original totals. Purchases: total, Received, Purchase
                 Value (Received purchases only, ROADMAP L9) and Drafts. Stock Movement: units In and units Out (every
                 type by its direction, SALE and SALE_CANCELLED included) and the record count; Ledger Status
                 "Read-only".
               - OVERVIEW: Sales Revenue (salesCards()) and Purchases (purchaseCards()) follow scope and period; Low
                 Stock (lowStockCards(): Low + Out of Stock) and Expiry Alerts (expiryCards(): affected batches, units
                 at risk) are "As of today" figures, as frozen, so THEY STILL SHOW ON AN INVALID PERIOD (only the two
                 period cards drop to zero). The six report cards are links keeping scope and period; the frozen note
                 follows. Toolbar: scope, period, Reset (no Search: there is no search field; no Export or Print, as
                 frozen); one reports.css phone rule keeps the lone Reset full width. The six report tabs gain the
                 frozen "Reports Overview" heading button (a link).
               - PURCHASES STATUS BADGE: PurchaseStatus::badgeClass() (Draft = info), as the Purchases page and as the
                 Sales report uses SaleStatus::badgeClass(); DELIBERATE DIFFERENCE from the frozen report (Draft =
                 warning).
               - VIEW: a sale's or a purchase's details open only from the active branch's rows (Sale Details and
                 Purchase Details are active-branch pages); others show "Branch-aware", as Inventory.
               - DATES: sale and movement times 'd M Y g:i A'; purchase dates 'd M Y'.
               - Export CSV stays <button data-unavailable aria-disabled="true"> until L17C.
               - Test support: NavigationActiveTest's two test routes renamed widgets.sales / widgets.stock
                 (/_test/widgets/...), so they no longer shadow the real reports.sales route (same intent: only an
                 index route widens to its module).
               - INDEX OUTCOME: none (measured below).
            MEASURED (L17B) on MySQL 8.4.13, pharmacare_test, the L17A busy fixture plus period data (built after
            migrate:fresh + RoleSeeder, not committed; Pest and Playwright not running; today 2026-12-04): sales Main
            7,000 / Second 2,000 / Third (Inactive) 1,000 / other organization 300; purchases 1,400 / 400 / 200 / 1;
            stock movements 27,705 / 7,940 / 3,963 / 979 (sale 30,861, cancelled 3,183, receipt 4,293, adjustments
            2,250). One request through the HTTP kernel, signed-in Administrator, median ms (queries):
               - Sales Current (13 q): Last 30 Days page 1 27.9, later page 27.4, search 34.6; a year 52.3 / 72.1 /
                 107.3. All Branches (14 q): Last 30 Days 40.9-51.0; a year 198-273.
               - Purchases Current (15 q): 28-41. All Branches (16 q): 38-69.
               - Stock Movement Current (14 q): Last 30 Days 36.5 / 41.9 / 67.0 (search); a year 136.5 / 245.8 /
                 431.8. All Branches (15 q): Last 30 Days 79-139; a year 521 / 560 / 1,203 (search).
               - Overview: Current 133-156 (12 q); All Branches 232-263 (17 q).
               - The module pages for comparison: Sales History 23-82 (10 q); Purchases 23-32 (10 q); Stock Movements
                 240 / 289 / 574 (17 q). A Pharmacist's scope=all: the current branch only.
            EXPLAIN (L17B):
               - Sales: sales_history_index (range, backward index scan) for 30 days; for a year the optimizer picks
                 sales_reference_unique or sales_branch_id_foreign (reads the branch), still at most about 107 ms for
                 one branch.
               - Purchases: purchases_purchase_date_index (range) for 30 days, purchases_branch_id_foreign for a year;
                 at most about 15 ms; EXPLAIN ANALYZE of the All Branches year count 10.8 ms.
               - Stock Movement: stock_movements_ledger_index (range) for 30 days; stock_movements_branch_id_foreign /
                 stock_movements_type_index for a year. The search cost is the dependent name subqueries (the
                 Stock Movements page's own search; a year's search count 341 ms), which an index on stock_movements
                 would not remove. The slowest case, All Branches over a year with a search (1.2 s), is the L21 item
                 in ROADMAP.md.
               CHOSEN: no index, no migration.
           13. DECIDED IN L17C (built and signed off): Export CSV on the six report tabs (item 7).
               - THE FILE IS THE REPORT: each report's rows are ONE Builder, its ...Rows() method
                 (StockReports::inventoryRows() / lowStockRows() / expiryRows(), PeriodReports::salesRows() /
                 purchasesRows() / movementsRows(): ReportScope::combined() of the branch parts with the module order).
                 The page reads it through ReportScope::page() (8 rows, withQueryString; replaces combine()), the
                 export reads every row of the same Builder, so the file cannot disagree with the page (why-comment).
                 Each report's columns are one ...Columns() method next to its rows: column title => the cell of a row.
               - Classes: App\Support\CsvExport (download(), cell(); CHUNK 500, DATE_TIME 'Y-m-d H:i', DATE 'Y-m-d');
                 ReportScope::page(), slug(), branchOf(); ReportPeriod::slug(); the six ...Rows() / ...Columns().
                 ReportController: salesExport(), inventoryExport(), purchasesExport(), lowStockExport(),
                 expiryExport(), movementsExport() and one private export(); TABS gained an 'export' route name (null
                 for the Overview: no Overview export, as frozen, why-comment); the page actions and the export actions
                 share the private filter readers, so both read the same filters.
               - Routes: GET /reports/{sales,inventory,purchases,low-stock,expiry,movements}/export, named
                 reports.<tab>.export, in the same group with role:ADMIN,PHARMACIST (the Cashier gets 403 before
                 anything is read); each action asks the same Gate checks as its page. A Pharmacist's scope=all is
                 ignored as on the page (its current branch, the file name says current-branch).
               - NO ROWS: the export asks exists() on the Builder BEFORE the stream starts (why-comment: once the
                 download has begun it can no longer become a redirect); with no row, an invalid period included, it
                 redirects to the tab with the same query string and the frozen warning toast "There are no filtered
                 report rows to export.". On the page, a report with no rows (also an invalid period) gives the link
                 data-report-empty: report-export.js then shows the same warning without a request.
               - FORMAT: UTF-8 BOM (why-comment: Excel); the header row, then the data rows ONLY (no title, scope,
                 period or totals line); comma separated; "\r\n" (the frozen reports.js line ending); fputcsv with no
                 escape character (a field is quoted only when it needs it, its quotes doubled). Plain numbers:
                 quantities are integers, money is MySQL's DECIMAL text ("2500.00"; no "UGX", no separators). Dates
                 'Y-m-d H:i' and 'Y-m-d' (DELIBERATE DIFFERENCE from the screen's 'd M Y g:i A' / 'd M Y': a
                 spreadsheet sorts them). FORMULA PREFIX: a TEXT cell starting with =, +, -, @, a tab or a carriage
                 return gets a leading ' (why-comment: money and dates always start with a digit and ints are never
                 touched, so only text is checked; "-5" as an invoice number is text and is prefixed). Names are
                 written raw (a CSV is not HTML: no escaping, no entities).
               - COLUMNS (approved at L17C planning): BRANCH ALWAYS FIRST, in both scopes (DELIBERATE DIFFERENCE: the
                 page shows the Branch column with All Branches only; one file layout per report, why-comment in
                 ReportScope::branchOf()); the page's other columns in its order; no Action / View column.
                 Sales: Branch, Sale Reference, Date / Time, Customer, Processed By, Payment, Total, Status.
                 Inventory: Branch, Medicine, Strength, Category, Physical, Saleable, Reorder Level, Status, Nearest
                 Valid Expiry (Medicine and Strength are TWO columns; the page shows the strength under the name).
                 Purchases: Branch, Purchase Reference, Invoice Number, Date, Supplier, Status, Total, Created /
                 Received By.
                 Low Stock: Branch, Medicine, Category, Saleable Stock, Reorder Level, Status, Nearest Valid Expiry.
                 Expiry: Branch, Medicine, Batch Number, Quantity Remaining, Expiry Date, Days to Expiry (the page's
                 label), Status.
                 Stock Movement: Branch, Date / Time, Medicine, Batch, Movement, Direction ("In" / "Out"), Quantity,
                 Reference, User.
                 A dash on the page ("—": no strength, invoice number, batch or reference) is an EMPTY cell. The
                 page's words are kept: "Walk-in Customer", "Unavailable", "Unassigned", "No valid batch"; the branch
                 name with "(Inactive)" as on the page.
               - FILE NAME: <report>-<scope>[-<period>]-<Kampala date>.csv; report words sales, inventory, purchases,
                 low-stock, expiry, movements; scope current-branch or all-branches; the period only on Sales,
                 Purchases and Stock Movement: today, last-7-days, last-30-days, this-month, or a custom range
                 2026-11-01-to-2026-11-30, from-2026-11-01, up-to-2026-11-30, all-dates; the date is CurrentStock's
                 "today" (never now()). Lower-case letters, digits and hyphens only, so the Content-Disposition name
                 needs no escaping.
               - STREAMING: response()->streamDownload(); the Builder's cursor() (the page's SQL once, without the
                 LIMIT; why-comment: lazy() / chunk() would re-run the UNION and its sort with OFFSET for every chunk,
                 lazyById() cannot keep the report's order), 500 rows at a time turned into models with the page's own
                 eager loads (eagerLoadRelations()), then flush(): one to three queries per chunk, never one per row.
                 PDO's MySQL driver BUFFERS the whole result before the first row is read, which is why the eager loads
                 can run while the cursor is open (why-comment) and why the buffer counts against memory_limit
                 (measured below). No unbuffered connection (approved).
               - BUTTON: Export CSV is <a data-report-export href="<the tab's export URL>">, the current request's
                 query string without the page number (why-comment: it exports the rows on screen, NOT filter values
                 typed but not yet searched); data-report-empty when the report has no rows. report-export.js shows the
                 frozen toasts: the warning (no request) or "Filtered report CSV prepared." on the click that starts
                 the download. Without JavaScript the link still downloads, with no toast. The page's query count is
                 unchanged (the link adds no query; ReportShellTest, and the counts per route were compared before and
                 after: 9 to 25 queries, identical).
               - READ-ONLY: no table, index, migration, write, lock, cache or concurrency round (the next letter stays
                 AQ); scripts/concurrency-check.php was not run (no locking class changed). ReportNoWritesTest covers
                 the six exports; ReportTodayTest and ReportNoWritesTest scan CsvExport.
               - BUSY FIXTURE: scripts/report-busy-fixture.php (committed in L17C; the L17A / L17B one was not kept).
                 It refuses to run unless the environment is testing and the database is pharmacare_test on port 3307
                 on a MySQL server (config and server checked, as scripts/concurrency-check.php), and asks for
                 --wipe-pharmacare-test; it wipes pharmacare_test (migrate:fresh + RoleSeeder) and builds the volumes
                 below from the factories with bulk inserts. Never run it against pharmacare.
               - Tests: CsvExportTest (a small export byte for byte against a fixed string: BOM, header, "\r\n", a
                 quoted field, a prefixed field, 2500.00; every formula character; numbers and dates untouched; raw
                 names), ReportExportAccessTest, ReportExportFileTest (names, midnight, no rows, invalid period, page
                 ignored), ReportExportReconciliationTest (every export equals every page of its report, expected
                 values built from the page HTML only, never from the ...Columns() closures or CsvExport; both roles,
                 both scopes, filters, periods), ReportQueriesTest (queries per chunk, 9 / 501 / 1,200 rows),
                 ReportNoWritesTest, ReportTodayTest, ReportShellTest, SalesReportTest, OverviewReportTest;
                 tests/e2e-laravel/reports.spec.cjs (real downloads saved to the ignored test output folder).
            MEASURED (L17C) on MySQL 8.4.13, pharmacare_test, scripts/report-busy-fixture.php (today 2026-12-06;
            sales 7,000 / 2,000 / 1,000 / 300 other; purchases 1,400 / 400 / 200 / 1; batches 20,000 / 10,000 / 5,000 /
            500; 40,707 movements in our three branches); Pest and Playwright not running. One export through the HTTP
            kernel, signed-in Administrator, the whole body read; "a year" = the custom range of the last 365 days.
            PHP 8.5.12, memory_limit 512M, max_execution_time 0 in the local php.ini (no limit; PHP's own default is
            30 s). Rows / first byte / total / peak memory above the start (absolute) / queries / the exists() check:
               - Sales, a year, All Branches: 10,000 / 114 ms / 2.3 s / +8.1 MB (31.5 MB) / 47 / 53-76 ms.
               - Stock Movement, a year, All Branches: 40,707 / 194-261 ms / 10.8-11.5 s / +10.3 MB (36.1 MB) / 251 /
                 177-252 ms. SQL about 1.0 s of it.
               - Stock Movement, a year, Main Branch: 28,260 / 5 ms / 7.3-7.5 s / +8.4 MB (34.7 MB) / 175 / 0.7 ms.
               - Purchases, a year, All Branches: 2,000 / 18-22 ms / 0.43 s / +3.9 MB (29.9 MB) / 18 / 9 ms.
               - Inventory, All Branches: 6,000 / 136 ms / 1.4 s / +4.9 MB (31.0 MB) / 18 / 123 ms.
               - Low Stock, All Branches: 2,361 / 128-138 ms / 0.65 s / +4.1 MB (30.4 MB) / 11 / 120-131 ms.
               - Expiry, All Branches: 14,746 / 93 ms / 4.3 s / +5.5 MB (31.8 MB) / 36 / 86 ms.
            The largest export (Stock Movement, a year, All Branches) uses 36 MB of 512 MB (7%) and 11 s (no local
            limit; 37% of a 30 s limit): both under half, as the approval required. The time is PHP, not MySQL (SQL
            about 1 s; about 0.25 ms per row for the models and the cells; the same total with a 64 KB output buffer).
            The L21 item in ROADMAP.md: check Laravel Cloud's PHP time limit and request timeout against this export.
Reason:     A report must never disagree with the page it reports on, so each branch is measured by the same
            CurrentStock as Current Stock and the alert pages (a stock status is a per-branch fact: adding quantities
            across branches first would invent a status no branch has), and All Branches only combines the branch
            results; MySQL sorts and pages them, so no request loads every row. The Cashier's sales views already
            exist; the Pharmacist runs its branch and already sees its purchase totals.
Affected:   L17A; L11A / L15 (CurrentStock: forBranch(), physicalUnits(), FIGURE_CASTS; summary(), addTo(),
            lowStockAlerts(), expiryAlerts() unchanged), L16 (View Reports link), the sidebar (Navigation), L17B
            (items 2-8 and the notes in ROADMAP.md L9, L11B, L12, L12B, L14, L16), L20 (report reconciliation), L21
            (the All Branches cost with real volumes). Documents: ROADMAP.md (L17 split into L17A and L17B),
            ROLE_PERMISSION_MATRIX.md sections 23-25 and 35, FRONTEND_INVENTORY.md (screen map, questions 2, 4, 25,
            26, mismatches 1 and 3), INFORMATION_ARCHITECTURE.md sections 39 and 41-43, CLAUDE.md, README.md.
            L17B: ReportScope (combine() moved in), StockReports (lowStockCards() / expiryCards()), Money,
            MovementDirection, ReportController, routes/web.php, views/reports; read-only consumers of L12, L12B
            (Cancelled sales and SALE_CANCELLED rows), L9 / L10 (purchases) and L11A / L11B (the ledger); L17C
            (Export CSV of the same queries), L20 (report reconciliation), L21 (the All Branches year-long search).
            Documents: ROADMAP.md (L17B entry, the L17C entry, the fulfilled notes in L9, L11B, L12, L12B, L14,
            L16), ROLE_PERMISSION_MATRIX.md sections 25 and 35, FRONTEND_INVENTORY.md (screen map, questions 4 and
            25), CLAUDE.md, README.md.
            L17C: CsvExport (new), ReportScope (page() replaces combine(); slug(), branchOf()), ReportPeriod (slug()),
            StockReports and PeriodReports (...Rows() / ...Columns()), ReportController, routes/web.php,
            reports/show, report-export.js, scripts/report-busy-fixture.php; L20 (the exports reconcile with their
            pages), L21 (the largest export against Laravel Cloud's limits). Documents: ROADMAP.md (L17C entry, the
            notes in L9, L11B, L12), ROLE_PERMISSION_MATRIX.md sections 25 and 35, FRONTEND_INVENTORY.md (screen
            map, question 25), INFORMATION_ARCHITECTURE.md section 39, CLAUDE.md, README.md.
Migration:  none.
Frontend:   reports/show (shell) and the three report partials with the frozen markup; report-print.js; one phone
            rule in reports.css. Deliberate differences: the cards ignore the filters, the Days to Expiry label, Low
            Stock's two statuses, View only on the active branch's rows. Deliberate addition: the Search button. Until
            L17B: four tabs and Export CSV disabled with the "not available yet" toast; the Overview button left out.
            L17B: reports/_overview, _sales, _purchases, _movements with the frozen markup; every tab is a link; the
            "Reports Overview" button; no new script (Custom Range reuses stock-movement-filters.js); one more
            reports.css phone rule (the Overview's lone Reset). Deliberate differences: the cards ignore the filters,
            the Overview has no Search, the period print labels, the Purchases invoice-number search, Draft = info,
            "In" / "Out", every movement type offered, View only on the active branch's rows. Export CSV disabled
            until L17C.
            L17C: Export CSV becomes a link (same classes and icon) to the tab's export, with report-export.js for the
            frozen toasts. Deliberate differences: Branch first in every file, the 'Y-m-d H:i' / 'Y-m-d' dates,
            Medicine and Strength as two Inventory columns, the file name, no success toast without JavaScript, and
            the link exports the rows on screen (filters typed but not yet searched are not used).
SaaS:       None. Every query is scoped to the organization; All Branches lists only the organization's own branches
            and stays a reporting scope, never a branch.
```

**D27 — L18 Profile and Password (approved; built and signed-off)**

```text
Decision:   1. ONE PAGE, OWN ACCOUNT: /profile with two normal forms, for all three roles, in the auth / active / no-store
               group with NO role middleware: GET /profile (profile.edit), PUT /profile (profile.update), PUT
               /profile/password (profile.password.update). There is no {user} parameter and no user id in any address,
               hidden field or data attribute: ProfileController works on $request->user() only, so nobody can open or
               change another user's profile. A guest is sent to sign in; an inactive user is signed out by
               EnsureUserIsActive before the page (so the frozen "Profile unavailable" state is not needed). Title and
               breadcrumb "My Profile". The old starter-kit PATCH and DELETE /profile stay absent (405; tested).
            2. PROFILE IMAGE deferred to L19, after the logo upload sets the Storage pattern and is proven on Laravel
               Cloud; users.profile_image stays NULL and the initials avatar (User::initials()) stays. No migration.
            3. PERSONAL INFORMATION: name, email, phone and username with the UserFieldRules rules and messages (L8's
               stricter username rule wins over profile.js). The rules for the four fields moved into
               UserFieldRules::personalRules(?int $ignoreUserId), which rules() now spreads, and PERSONAL_FIELDS names
               them: one copy for the Users forms and Profile. UpdateProfileRequest cleans through UserFieldRules::clean()
               and reads ONLY those four fields, so a posted id, user_id, role, role_id, branch_id, status,
               organization_id or password is never read (tested: the rows are compared before and after). No current
               password is needed for this form (frozen; there is no reset by email, so an email change cannot take
               over an account). Only changed columns are saved (Eloquent's dirty check on the locked row); nothing
               changed writes nothing and shows the same "Profile updated successfully." toast. The unique indexes are
               the last word on duplicates (UserService::duplicateViolation(), the user's own row ignored). An empty
               username is saved as NULL (sign-in by email only). Failed save: inline errors, the shared "Please correct
               the highlighted fields." toast, old input of the four fields only.
            4. PASSWORD CHANGE: fields current_password, password, password_confirmation (the framework's dontFlash
               list, so none is ever flashed; the controller's own refusals flash only the page-form marker). Checked in
               this order with the frozen messages: Current Password "Enter your current password." / "Your current
               password is incorrect." (Hash::check; a null character is simply incorrect); New Password "Enter a new
               password." / UserFieldRules::passwordError($value, false) / "Choose a password different from your
               current password." (checked ONLY after the current password was verified, otherwise it would be a second
               way to guess the password that the rate limit does not count); Confirm New Password "Confirm your new
               password." / "New passwords do not match.". The messages are UserFieldRules constants. The errors go into
               the form's own error bag (updatePassword) and the redirect goes to /profile#profileSecurity, so the two
               forms' errors never mix. Success: "Password changed successfully." only; the form is empty.
            5. RATE LIMIT (deliberate addition): 5 wrong current passwords per minute per USER (RateLimiter key
               "profile-password|<user id>", the LoginRequest pattern; the user, not the IP, because the person is
               already signed in and an office shares one IP), then "Too many attempts. Please try again in N
               second(s)." on Current Password without checking the password (even a correct one). A correct current
               password clears the counter; other users are not affected.
            6. SESSIONS: in the same transaction as the new hash, every OTHER stored session of the user is deleted (the
               configured session connection and table, database driver only, id != this browser's session id) and
               remember_token changes: UserService::endSessions() gained an optional $keepSessionId (no second copy).
               After the commit the controller calls session()->regenerate(true): this browser stays signed in with a
               new id, and TRUE destroys the old id's row. Remember-me cookies on every device, this one included, stop
               working. Auth::logoutOtherDevices() is not used: it needs the AuthenticateSession middleware, which this
               application does not register (D15 item 8), and it saves the password itself. Saving the details form
               ends nothing.
            7. LOCKING: UserService::updateOwnProfile() and changeOwnPassword(), each DB::transaction(..., 3) whose first
               statement locks ONLY the user's own row (FOR UPDATE), re-reads it and refuses an account that is no
               longer Active ("Your account is not available. Contact an administrator.", an error toast). No branch,
               Administrator or organization lock: role and status never change here, so the last-Administrator guard
               does not apply, and only name, email, phone, username, password and remember_token are written (no
               foreign key, so InnoDB checks no parent row). A transaction that holds one row and waits for nothing else
               cannot be part of a circle with the Users screen's branches -> Administrators -> target order (AGENTS.md
               section 29). changeOwnPassword() checks the current password AGAIN on the locked row (an Administrator's
               reset in between makes the typed one wrong; the Form Request checked it before the lock).
               CONCURRENCY: scripts/concurrency-check.php rounds AQ and AR (3 rounds each); the next new round is AS.
               AQ: a Cashier's profile phone save, an Administrator's Users edit moving that Cashier to the other
               branch, a third Administrator's profile phone save and admin1's Users edit resetting that Administrator's
               password, all at once: every request succeeds with 0 retries; the Cashier's branch is the new one and
               their role, status, password and token are unchanged; the Administrator is still an Active Administrator,
               the reset password verifies and the token changed; each phone is the new or the old value (printed: which
               save came last). FINDING (approved, not fixed; an L21 note in ROADMAP.md): name, email, phone and
               username are on both forms and each form saves the values it was opened with when they differ from the
               locked row, so between My Profile and the Users edit the LAST save wins for those four columns; only role,
               branch, status, password and remember token are protected (the profile form never carries them).
               AR: a Pharmacist's own password change against admin1 deactivating them, both on the database session
               driver: whichever goes first, the end state is Inactive, none of their sessions left, a new remember
               token, another user's session untouched, the password the new one exactly when the change answered
               "saved" (otherwise the change is refused under the lock and the old password stays), 0 retries.
               RUN (L18, MySQL 8.4.13, pharmacare_test): every round A-AR passed, 0 retries. Every AQ round ended with
               the Users edit saved last (it waits for the profile save's lock) and every AR round with the change
               first, so the opposite orders did not happen in the parallel run; Pest covers them (ProfileUpdateTest:
               only changed columns; ProfileServiceTest: an account deactivated first is refused under the lock).
            8. THE FROZEN PAGE (profile.js render()): the heading and text, the hero ("<Role> • Organization-wide access"
               for the Administrator, "<Role> • <assigned branch>" for staff, the Active badge), Personal information
               (#profileInformationForm, the frozen maxlength / type / autocomplete, "Used to sign in when provided."),
               Role & access (read only, "Managed by your administrator."; the Administrator's Access Scope
               "Organization-wide" and Current Operational Branch from ActiveBranch; staff's Assigned Branch; Account
               Status; the frozen note), Security (#profileSecurity, #profilePasswordForm, the three fields with the
               show/hide buttons and their frozen aria-label / title, "Use at least 8 characters.", Change Password).
               profile-page.js replaces the frozen profile.js (not loaded: it worked on mock users): an error clears on
               input, the show/hide buttons, and Change Password scrolls to Security and focuses Current Password (or
               the first password field with an error) on load AND on hashchange (clicking Change Password while already
               on /profile changes only the #hash). Navigation: the sidebar Profile item links to profile.edit (active
               there); the account menu's My Profile and Change Password (/profile#profileSecurity) are links with the
               same look as the menu buttons (app.css; shell.js closes the menu on a link click); the Users own-Edit help
               text links "Profile page" to /profile#profileSecurity (the server message stays plain text). System
               Settings (Administrator, until L19) is the only "not available yet" item left; the dashboards have no
               Profile shortcut.
            9. SETTLED BY THE L18 PLAN: the names above (ProfileController edit / update / updatePassword,
               UpdateProfileRequest, UpdatePasswordRequest, profile-page.js, the error bag updatePassword, the page-form
               markers "profile" and "profile-password"); the "nothing changed" toast = the same success toast; the
               rate-limit message (decision 5); the Active re-check message (decision 7); the shared session ending
               (endSessions($user, ?$keepSessionId)); the toast partial now shows the validation toast for errors in ANY
               error bag (it looked at the default bag only, which the password form does not use); the password errors
               carry d-block (decision 8 / Frontend).
            FIX TO D15 (approved in the L18 plan): UserService::update() now passes the target's id to
               duplicateViolation(), so a username clash found by the unique index on a Users edit is reported as
               "Username must be unique." on the username field (before, the target's own unchanged email was mistaken
               for the clash and reported on the email field). Test: UserFormTest.
Reason:     Matrix section 27 lets every role manage its own profile and change its own password; the Users screen
            refuses a user's own password (D15), so this is the one place for it. Own-account-only with no id makes
            another user's profile unreachable rather than merely forbidden. Ending the other sessions on a password
            change is what a user changing a leaked password needs. One row lock is enough because nothing here can
            change who is an Administrator.
Affected:   L18; L8 (UserFieldRules::personalRules() split out of rules(), behaviour unchanged; UserService gained
            updateOwnProfile(), changeOwnPassword(), lockOwnRow(), endSessions(?$keepSessionId) and the D15 fix; the
            Users help-text link), the shell (Navigation, topbar, app.css, shell.js, the toast partial), L19 (the
            profile image; System Settings is the last "not available yet" example), L21 (the last-save-wins note).
            Documents: ROADMAP.md (L7 and L8 notes, L16 note, the L18 and L19 entries), ROLE_PERMISSION_MATRIX.md
            section 27, FRONTEND_INVENTORY.md (the Profile row, questions 8, 29 and 31, section 10.10), AGENTS.md
            section 29 (the profile lock), CLAUDE.md, README.md.
Migration:  none (profile_image stays NULL).
Frontend:   profile/edit.blade.php with the frozen markup; profile-page.js. Deliberate differences: no profile image;
            the rate limit; the other sessions and remember-me cookies end on a password change; the L8 username rule;
            no "Profile unavailable" state; the password error lines carry d-block (the show/hide wrapper sits between
            the input and the error, so Bootstrap's sibling rule never showed them); the account menu's My Profile and
            Change Password are links with the buttons' look; the Users help-text link.
SaaS:       None. A user reaches only their own row; the unique email and username stay table-wide, as in D15.
```

**D28 — L19 System Settings and Branding (approved; built and signed off)**

```text
Decision:   1. EDITABLE: the frozen four forms only. Pharmacy Profile: pharmacy name (required, mb_scrub, trimmed and
               whitespace-collapsed, max 180), phone (optional, PhoneRules "Phone B", max 30), email (optional, trimmed
               and lower-cased with mb_strtolower so a non-ASCII capital is lowered too, max 150, the frozen pattern
               /^\S+@\S+\.\S+$/ written as [^<Text::JS_SPACE>]+@...: \S in PHP under /u is not JavaScript's \S, so the
               class lists JavaScript's own whitespace characters), organization address (optional, line breaks kept,
               max 500: deliberate addition, the frozen form had no limit). Receipt Settings: header and footer
               (optional, mb_scrub, line breaks kept, max 300 each). Inventory & Expiry: expiry warning days (a whole
               number 1 to 365; every other value, an array included, gets the one frozen message). The Branding logo.
               Every multi-line value is cleaned by Text::multiline (\r\n becomes \n) BEFORE its length is counted, so
               300 characters typed on several lines in a browser (which posts \r\n) are accepted and 301 are refused.
               Empty optional fields are saved as NULL. Currency is shown read-only as UGX (no name, never posted, never
               read: plan section 65). Not editable and never read from a request: slogan (no column), the low-stock
               default (stock status uses reorder_level only), timezone (config), organizations.name (the displayed
               name is pharmacy_name), currency_code, organization_id, logo_path (set by the upload only). The
               organization's phone, email and address are shown only on this page: receipts print the branch's
               contact (D22). No migration.
            2. LOGO STORAGE (the bug fix): BRANDING_DISK (config/branding.php, default local, the private disk; a private
               Laravel Cloud bucket in L21). Brand::logoDisk() refuses the public disk, a disk with public visibility
               and an unknown disk (LogicException). Files at logos/<organization id>/<UploadedFile::hashName()>: 40
               random characters and the extension guessed from the CONTENT, never the client's name. Before L19,
               Brand and ReceiptBranding called Storage::url() on the local disk, which returns /storage/<path>; the
               framework's storage.local route (serve => true) refuses unsigned requests (403 locally, 404 in
               production), so any logo showed as a broken image. Now ONE method, Brand::logoUrl($logoPath), builds
               route('branding.logo', ['file' => basename($logoPath)]) for the sidebar, the sign-in and forgot-password
               pages, the receipt page, the print page and the settings preview (ReceiptBranding calls it); nothing in
               app/ calls Storage::url() (a test scans for it). No storage:link. The route /branding/logo/{file} does not
               clash with /storage/{path}.
               THE LOGO ROUTE: GET /branding/logo/{file} (branding.logo, BrandingLogoController, invokable), outside the
               auth and no-store groups (the sign-in page shows the logo). The organization is the signed-in user's; for
               a guest the only organization when exactly one exists (Brand::guestOrganizationId(), the forGuest() rule),
               else 404. {file} must EQUAL the base name of that organization's CURRENT logo_path, else 404: an old name,
               a guessed name, another organization's file, '..', '.', an encoded slash or a different case is never
               served, and no path is built from {file}. The content type comes from the stored extension
               (Brand::LOGO_CONTENT_TYPES: png, jpg, jpeg, webp; anything else 404). Headers: Content-Type,
               X-Content-Type-Options: nosniff, Cache-Control: private, max-age=31536000, immutable (a replaced logo has
               a new name, so the address changes), Content-Security-Policy: default-src 'none'; sandbox. No no-store.
               A missing file: 404 and Log::warning('The pharmacy logo file is missing.'); the pages do not check the
               disk on every load, so this repeats on every page load until the logo is replaced or removed (accepted).
            3. UPLOAD: logo_file, checked with bail in this order: required ("Choose a logo image."), file, max:1024
               (kilobytes, 1,048,576 bytes), mimes:png,jpg,webp (the extension guessed from the CONTENT by finfo: a text
               file named .png fails, SVG and GIF are not in the list; SVG can carry script), extensions:png,jpg,jpeg,
               webp (the file NAME: a real PNG named .txt fails), dimensions:max_width=2000,max_height=2000 (deliberate
               addition, read from the image header). Every failure but the two named here: "Use PNG, JPG or WEBP up to
               1 MB."; the dimension failure has its own message "Use an image of at most 2000 × 2000 pixels.". A file
               over upload_max_filesize arrives as a failed upload and gets the frozen message (the uploaded rule). A
               request over post_max_size never reaches the form request: PHP empties the body and ValidatePostSize
               throws PostTooLargeException before the session starts, so nothing can be flashed there; a render
               callback in bootstrap/app.php, for POST settings/logo ONLY, redirects to route('settings.edit',
               ['upload' => 'too-large']) (never a URL from the request; nothing from the request is read or echoed),
               and SystemSettingController::edit() turns that one fixed value into the frozen message under the field
               (bag settingsBrand) once the session exists. Every other too-large request keeps the framework's 413.
               REPLACE (SystemSettingService::replaceLogo): putFile() FIRST, outside the transaction (a slow bucket
               must not hold the row lock; pages keep the old address until the commit); a storage refusal (false or
               an exception) is "The logo could not be saved. Please try again." and changes nothing; then the
               transaction (lock, read the old path, save the new path); on ANY failure after the file was stored (the
               settings row missing, the save throwing, the transaction giving up) the new file is deleted and the
               exception rethrown; AFTER the commit the old file is deleted. Only a path inside the organization's own
               logos/<id>/ folder is ever deleted (a logo_path pointing elsewhere is left alone and logged); a failed
               delete is Log::warning only, never an error for the user. REMOVE LOGO (removeLogo): under the lock
               logo_path = NULL, after the commit the file is deleted; with no logo nothing is written and the same
               "Logo removed successfully." toast is shown. No confirmation (frozen). No re-encoding (it needs GD or
               Imagick): an L21 note.
            4. PROFILE IMAGE moved to L21 (after the logo pattern is proven on Laravel Cloud); users.profile_image stays
               NULL and the initials avatar stays.
            5. EXPIRY WARNING DAYS: read once per request by CurrentStock (ExpiryWarning::days(), the only reader of the
               column), with its one Kampala "today". Every reader goes through it (Expiry Alerts, the Administrator's
               and the Pharmacist's dashboards, the Expiry and Inventory reports and their CSV, the Overview, Medicines,
               Current Stock, Stock Details); the Cashier's dashboard has no expiry figure. Nothing caches it, so a
               change shows everywhere on the next page load and needs no cache clearing; saving it writes only
               system_settings. SettingsExpiryPropagationTest: a batch 45 Kampala days out is Safe at 30 days on every
               reader and Expiring Soon on every reader after saving 60; the one write is the system_settings update.
            6. SERVICE AND LOCKING: SystemSettingService::updateProfile(), updateReceipt(), updateInventory(),
               replaceLogo(), removeLogo(), each DB::transaction(..., 3) whose FIRST statement locks ONLY the
               organization's system_settings row (FOR UPDATE). No organization, branch or user lock: no stock, sale,
               purchase or user workflow locks or writes system_settings (they read it without a lock through
               ExpiryWarning, Brand and ReceiptBranding), and a save changes no foreign key, so InnoDB checks no parent
               row; a transaction that holds one row and waits for nothing else cannot be part of a circle (AGENTS.md
               section 29). Each method fill()s only its own form's columns and save() writes only those that differ
               from the LOCKED row, so two different forms never overwrite each other; the same form saved by two
               Administrators: the last save wins. Nothing changed: the lock is the only statement, no write, the same
               success toast. A missing settings row is refused ("System settings are not available for this
               organization.", an error toast) and never created: every organization is created with its row (AGENTS.md
               section 48); the page shows an empty state instead of the forms.
               CONCURRENCY: scripts/concurrency-check.php rounds AS and AT (3 rounds each), on a throw-away local disk
               in the system temp folder (emptied before, deleted after; never storage/app or a configured
               BRANDING_DISK); the next new round is AU.
               AS: two logo uploads, the Pharmacy Profile, Receipt and Inventory saves and a Cashier's checkout at the
               same instant: every request succeeds with 0 retries; every form's values survive; the row points at one
               of the two new files and that file is the ONLY file in the organization's logo folder.
               AT: a logo upload against Remove Logo: whichever goes first, the folder holds exactly the file the row
               points at, or nothing when the row has no logo; the logo of before is gone; 0 retries.
               RUN (L19, MySQL 8.4.13, pharmacare_test): every round A-AT passed, 0 retries; the throw-away disk was
               removed afterwards. Every AT round ended with the removal first (the upload's file write before its lock
               gives the removal the head start), so the opposite order did not happen in the parallel run; Pest covers
               it (SettingsLogoTest: Remove Logo after an upload deletes the file and clears the path).
            7. ACCESS AND NAVIGATION: /settings is the Administrator's only: role:ADMIN first in the auth / active /
               no-store group, so the Pharmacist and the Cashier get 403 before anything is read. No organization or
               settings id in any address, hidden field or data attribute. The sidebar System Settings item links to
               settings.edit (active there) and the account menu's System Settings is a link with the menu buttons'
               look, both for the Administrator only. No "not available yet" item is left for any role; the shell's
               data-unavailable handler stays for the fallback of the sidebar item and of x-dashboard.section,
               quick-actions and alert-cards when given no route (DashboardShellTest renders them). Other shortcuts to
               System Settings: none (no dashboard, Users or Profile shortcut exists).
            8. SETTLED BY THE L19 PLAN:
               - Names: SystemSettingController (edit, updateProfile, updateReceipt, updateInventory, updateLogo,
                 destroyLogo), BrandingLogoController, UpdatePharmacyProfileRequest, UpdateReceiptSettingsRequest,
                 UpdateInventorySettingsRequest, UploadLogoRequest, SettingFieldRules, SystemSettingService,
                 SystemSettingRuleViolation, config/branding.php, the view administration/settings/edit.blade.php,
                 public/assets/js/settings-page.js.
               - Routes: GET /settings (settings.edit), PUT /settings/profile (settings.profile.update), PUT
                 /settings/receipt (settings.receipt.update), PUT /settings/inventory (settings.inventory.update), POST
                 /settings/logo (settings.logo.update; a real POST, because a too-large body loses _method), DELETE
                 /settings/logo (settings.logo.destroy), GET /branding/logo/{file} (branding.logo).
               - Posted field names: pharmacy_name, phone, email, address, receipt_header, receipt_footer,
                 expiry_warning_days, logo_file. Error bags: settingsProfile, settingsReceipt, settingsInventory,
                 settingsBrand. Page-form markers: settings-profile, settings-receipt, settings-inventory,
                 settings-brand. Old input is shown only in the form that failed.
               - Messages: "Pharmacy name is required.", "Pharmacy name must not exceed 180 characters.", "Enter a valid
                 phone number.", "Enter a valid email address.", "Organization address must not exceed 500
                 characters.", "Receipt header must not exceed 300 characters.", "Receipt footer must not exceed 300
                 characters.", "Enter a whole number from 1 to 365.", "Choose a logo image.", "Use PNG, JPG or WEBP up to
                 1 MB.", "Use an image of at most 2000 × 2000 pixels.", "System settings are not available for this
                 organization.", "The logo could not be saved. Please try again.". Toasts (frozen): "Pharmacy profile
                 updated successfully.", "Receipt settings updated successfully.", "Inventory settings updated
                 successfully.", "Branding updated successfully.", "Logo removed successfully.".
               - Missing settings row: the empty state, every save refused with the error toast, nothing created, an
                 uploaded file deleted again. "Nothing changed" and "no logo to remove": the same success toast, no
                 write.
               - The logo route's headers (decision 2) and the too-large redirect (decision 3).
               - maxlength on name (180), phone (30), email (150) and address (500), and an invalid-feedback element
                 under address, receipt header and footer (deliberate differences).
               - settings-page.js replaces the frozen settings.js (not loaded: it saved mock settings in the browser):
                 an error clears on input or change; Save Branding first runs the frozen checks on the chosen file (none;
                 not image/png, image/jpeg or image/webp; over 1,048,576 bytes) and on a refusal calls preventDefault
                 AND stopPropagation, because forms.js's document-level double-submit guard does not look at
                 defaultPrevented and would otherwise lock Save Branding for good. Remove Logo is a submit button with
                 form="settingsRemoveLogo" (forms cannot be nested): its submit event fires on that separate DELETE form,
                 never on #settingsBrand, so it works with no file chosen; both forms carry data-once.
               - The preview: the logo with alt "<pharmacy name> logo", else the first two characters of the name in
                 capitals (mb_substr and mb_strtoupper on the raw name, escaped after).
Reason:     The settings are the organization's identity and its one expiry rule. A logo served by our own route can be
            private on any disk (local now, a private bucket on Laravel Cloud) and can only ever be the current file of
            the right organization, and it fixes the broken /storage address. Checking the content, not the browser's
            word, keeps script-carrying files out. One row lock keeps the settings writer out of every other lock order.
Affected:   L19; the shell (Navigation, topbar, shell.js comment), Brand and ReceiptBranding (one URL method), the
            sign-in pages, receipts (L13), bootstrap/app.php (the too-large redirect), the tests that used System
            Settings as the "not available yet" example (DashboardShellTest, ProfileNavigationTest,
            SalesNavigationTest, role-login.spec.cjs), GuestBrandTest, ReceiptContentTest and DashboardShellTest's logo
            address, L21 (BRANDING_DISK on a private bucket, re-encoding, the profile image). Documents: ROADMAP.md,
            ROLE_PERMISSION_MATRIX.md sections 27 and 28, FRONTEND_INVENTORY.md, AGENTS.md sections 29 and 67,
            CLAUDE.md, README.md, .env.example, this plan (sections 63, 64, 93).
Migration:  none.
Frontend:   administration/settings/edit.blade.php with the frozen render() markup, settings-page.js. Deliberate
            differences: the address limit (500) and the maxlength attributes; the invalid-feedback elements under
            address, header and footer; the 2000 × 2000 limit with its own message; the preview's two capitals taken
            from the name before escaping; the logo served by the application's own route; the server checks the
            file's content and extension, not the browser's type; Remove Logo is a separate DELETE form; the empty
            state for a missing settings row.
SaaS:       Every read and write is the signed-in Administrator's organization's own row; the logo route serves only
            the requesting organization's current file (a guest only with exactly one organization). A tenant favicon
            stays out (the bundled JOCINA_logo.png).
```

**D29 — L20 split; L20A Integrity Audit (approved; built and signed off)**

```text
Decision:   1. ONE CLASS, THREE CALLERS: App\Support\IntegrityAudit (read-only) is called by Pest, by the read-only
               command `php artisan pharmacare:audit` (App\Console\Commands\IntegrityAuditCommand) and by
               scripts/concurrency-check.php. The script's four functions are now thin wrappers with the same names:
               saleIntegrityProblems() = sales + prescriptions + referenceNumbers, batchLedgerProblems() =
               batchLedger($org, ScriptBatches::$start), duplicateAdjustmentReferences() and duplicateReferences() =
               referenceNumbers. No other line of the script's rounds A-AT changed, and every round passed with 0 retries
               on the class before round AU was added.
            2. THE CHECKS (each a public method returning list<string>, in this order; run() returns all of them keyed
               by name). Every read is a plain query-builder read, never a model (a model throws on a row it considers
               wrong, for example an unknown movement type), and each check is a few grouped queries that return ONLY the
               broken rows. Money is compared in SQL DECIMAL arithmetic (DECIMAL(15,2) x INT), never a float, and no
               amount is read into PHP. Each fact has ONE owner check, so one broken row gives one problem where it can.
               - Batch ledger: exactly one creating movement per batch (a PURCHASE_RECEIPT, or an ADJUSTMENT_IN whose
                 notes are exactly "Opening Stock" or start "Opening Stock: ", compared as binary); the creating movement
                 moved exactly quantity_received; creating + IN - OUT (by the direction column) = quantity_remaining;
                 quantity_remaining <= quantity_received. Optional $startingBalances (batch id => start) for the
                 concurrency script's own batches only: such a batch must have NO creating movement and starts from that
                 balance; everyone else passes nothing, so a factory-made batch is always reported.
               - Movements: has a batch; the batch's organization, branch and medicine are its own; quantity > 0; a known
                 type (MovementType::cases()); the direction is MovementType::direction(); the reference_type values
                 written today: PURCHASE_RECEIPT -> 'Purchase' with reference_id (purchases.purchase_reference), SALE and
                 SALE_CANCELLED -> 'Sale' with reference_id (sales.sale_reference), ADJUSTMENT_IN / ADJUSTMENT_OUT /
                 EXPIRED / DAMAGED -> 'Adjustment' with NO reference_id (its own ADJ- number); a referenced purchase or
                 sale is of the movement's organization and branch and has exactly the number the movement copied. The
                 CASE lists are built from MovementType, so a new type is checked as soon as it exists. MovementType and
                 DATABASE_DESIGN.md section 20 agree.
               - Sales: allocations add up to each item; per batch, one SALE movement per allocation with the same units;
                 a Completed sale has no SALE_CANCELLED movement, a Cancelled one gives every batch back exactly what it
                 took; exactly one receipt, of the sale's organization and branch, void exactly when the sale is
                 Cancelled; every batch in the sale's branch and of the item's medicine; the items' medicines, the
                 customer and the user of its organization; subtotal = total = the sum of the line totals, each line
                 total = quantity x unit price, change = paid - total, a Mobile Money sale paid exactly its total (all
                 hold by design: SaleCheckoutService::totals() computes them in integer cents). sales.status needs no
                 check: the CHECK constraint sales_cancellation_check refuses anything else.
               - Prescriptions: a Dispensed prescription has exactly one Completed sale, any other status none; that sale
                 is for the prescription's customer and sells exactly its items; a dispensing sale (Completed or
                 Cancelled) dispenses a prescription of its own organization and branch; the prescription's customer and
                 medicines are of its organization. After a cancellation the prescription is Pending and may be edited,
                 so only the Completed sale is compared with it.
               - Purchases: a known status; received_by and received_at set exactly when Received; a Received item's
                 batches add up to quantity_ordered and quantity_received equals it (0 for a Draft or Cancelled
                 purchase); each batch of a purchase line is of the purchase's organization and branch, the line's
                 medicine, the purchase's supplier and the line's unit cost, with ONE PURCHASE_RECEIPT movement that
                 refers to that purchase; a Draft or Cancelled purchase has no batch; a PURCHASE_RECEIPT is only on a
                 batch of a purchase line; line_total = quantity_ordered x unit_cost and subtotal = total_amount = the sum
                 (PurchaseFieldRules::calculate() computes them in integer cents). NOT checked: received_date against the
                 date of received_at (finding F2: receive() reads today before now, so a receive across midnight stores
                 two dates legally).
               - Reference numbers: every PUR, SAL, RCP, PRE and ADJ number matches PREFIX-YYYY-NNNNNN, letter case
                 included (REGEXP_LIKE with 'c'). Worth it: ReferenceNumberService::next() reads the year's highest number
                 with a case-insensitive LIKE and refuses to continue from a malformed one, so one bad number would stop
                 every new record of that type in the organization. Duplicates for ADJ only: PUR, SAL, RCP and PRE have
                 unique indexes per organization; stock_movements.reference_number has none.
               - Organization links: no row points at another organization's row, over IntegrityAudit::LINKS (16
                 foreign keys from the migrations): users.branch_id; medicines.medicine_category_id; purchases.branch_id,
                 supplier_id, created_by, received_by; purchase_items.medicine_id (through its purchase, which has the
                 organization); medicine_batches.branch_id, medicine_id, supplier_id; stock_movements.user_id;
                 sales.branch_id, cancelled_by; receipts.issued_by; prescriptions.branch_id, created_by. The other
                 foreign keys between two organization-owned rows are owned by the checks above (a movement's batch,
                 branch and medicine; a sale's customer, user, items, batches and receipt; a sale's prescription; a
                 prescription's customer and medicines; a batch's purchase line). users.role_id is not checked: roles
                 are global. The restrictive foreign keys make sure the parent exists; only this check makes sure it is
                 the same organization's.
               - Settings: exactly one system_settings row (organization_id is unique, so never two); a logo_path, when
                 set, is inside logos/<organization id>/ with no "..". The disk is NOT checked (the L21 bucket question;
                 Brand::logoUrl() already logs a missing file).
               Problem texts hold only ids, reference numbers, statuses, movement types and counts, never a name, phone,
               email or amount; they are sorted by [group, id, position], so two runs print the same lines in the same
               order. The texts in the class are the reference (the tests assert them exactly).
            3. THE COMMAND: `pharmacare:audit {--organization=}` (default: every organization in id order; the option
               must be a positive whole number of an existing organization). It refuses to start when a transaction is
               already open (DB::transactionLevel() > 0 OR the PDO's inTransaction(): starting a transaction would commit
               it, MySQL manual 15.3.1; the PDO flag also catches a raw START TRANSACTION Laravel does not know about).
               Then useWriteConnectionWhenReading() (every read through the PDO that holds the snapshot, even with a
               read replica), SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, START TRANSACTION WITH CONSISTENT SNAPSHOT,
               READ ONLY (manual 15.3.1 and 17.7.2.3: the snapshot is taken at once, so a checkout committed during the
               run is in it entirely or not at all; a consistent read sets no row lock), the checks, and ROLLBACK in a
               finally block. A write inside fails with error 1792 (SQLSTATE 25006); a DB::transaction() inside fails
               because the PDO refuses a second beginTransaction(). The only lock held is each table's metadata lock until
               the rollback: it blocks DDL, never a sale. Output: the title line, the summary line, then per organization
               one line per check (OK or the number of problems) and its problem lines, then the summary again (first and
               last, so a long output still shows the result at both ends; no cap). The summary's time and query count
               cover the snapshot only (from START TRANSACTION to ROLLBACK), not the printing. Exit codes: 0 no problem,
               1 a problem found, 2 could not run (a bad option, an unknown organization, an open transaction, a
               connection lost during the audit (F11: the command keeps the snapshot's PDO object and refuses the result
               when the connection changed, because Laravel reconnects silently at transaction level 0), any
               exception: the class and the database's message only; for a QueryException the PDO message, never the SQL
               or its bound values). It never fixes anything and never suggests a fix.
            4. RUN ON pharmacare: once, read-only, by BaCorn, after he agrees at that step; the output is pasted back and
               every problem becomes a finding. RUN (8 Dec 2026): db:show MySQL 8.4.13, database pharmacare, port
               3307; "no problems in 1 organization. 0.06 s, 25 queries", every check OK, exit 0. No finding from the
               data; db:show also listed pharmacare_test's tables (F10, Note only, an L21 reminder about database rights).
            5. FINDINGS: docs/L20_AUDIT_FINDINGS.md, one row per finding (id, area, what, evidence, class, status) and
               the coverage map of section 67 (twenty areas) and the Phase 18 spec (five checks). Only wrong stock or
               money, a leak between organizations or branches, or an authorization hole is fixed in L20A, after
               approval, in its own commit with a failing test first; everything else is L20B, L21 or a note.
            6. L20B: the browser review (docs/L20_BROWSER_REVIEW.md, every page per role at 1366, 768 and 390 px plus
               printing, and a read-only audit-sweep.spec.cjs that creates nothing), the two sign-in bugs, the flaky
               users.spec.cjs, PurchaseDetailsTest and CurrentStockPageTest (F3, found in L20A), and
               e2e-isolated.ps1 -Specs with several specs. composer audit stays in L21.
            7. ROUND AU (scripts/concurrency-check.php): a new organization made only through the real services
               (Opening Stock, two batches per medicine, a settings row, two parent sales to cancel), then two child
               processes each run the real command `pharmacare:audit --organization=<id>` (Artisan::call) 5 times while
               4 checkouts (one over two batches) and 2 cancellations of that organization commit. Passes when every
               audit run exits 0, no audit statement is a locking read (FOR UPDATE, FOR SHARE, LOCK IN SHARE MODE),
               every checkout and cancellation completes, 0 retries, and the parent's full run() afterwards is clean.
               The next new round is AV.
               RUN (L20A, after commit 5, MySQL 8.4.13, pharmacare_test, nothing else running): every round A-AU
               passed (135 round lines, no PROBLEM line, no late process), 0 retries, 14.3 minutes; AU 8/8 ok.
            8. SETTLED BY THE L20A PLAN AND ITS APPROVAL (items A-K):
               - Names: IntegrityAudit (CHECKS, LINKS, run(), organizationIds(), one method per check),
                 IntegrityAuditCommand, `pharmacare:audit`, --organization, exit codes CLEAN 0 / PROBLEMS_FOUND 1 /
                 COULD_NOT_RUN 2.
               - No chunking: every check is grouped SQL that returns only broken rows, so PHP never loops over healthy
                 data; readability won over a few milliseconds where a check could have been folded into another query.
               - The purchase money check after confirming PurchaseFieldRules::calculate() (A1); SQL DECIMAL only (A2);
                 the summary first and last, problems in check order then id (A3); no existing round weakened (B); the
                 busy-day isolation by reference numbers and distinctive names, never bare ids (C); both refusal checks,
                 each with its own test (D); RefreshDatabase's teardown cited where the command tests leave its
                 transaction, few such tests, the second connection only ever on pharmacare_test (E); ids, references,
                 statuses, types and counts only, exit 2 without SQL or values (I).
               - Tests (tests/Feature/Audit/): BatchLedgerAuditTest, SalesAuditTest, RecordsAuditTest (one test per
                 problem kind, clean data, a problem in B never in A, the starting balances, the source scan that the
                 class never writes, locks or caches, and its self-test), HistoryNeverRewrittenTest (a price change, a
                 role change, a branch move and a deactivation, renames of a branch, medicine and customer),
                 BusyDayTest (two organizations, two branches, every workflow through the real services; the audit is
                 clean, every report, export, alert card and the dashboard's Today's Sales equal the module pages, no
                 page read changes a business row, nothing of one organization or branch on the other's pages),
                 AuditCommandTest (output and exit codes, reads only, the snapshot against a commit from a second
                 connection, both refusals, the source scan). Workflow helpers in tests/Pest.php (receivedPurchase,
                 draftPurchase, openingStockBatch, adjustmentOf, completedSale, cancelSale, recordedPrescription,
                 dispensedPrescription, auditFixture, expectAudit, auditSourceProblems), and the reconciliation
                 converters moved there unchanged from ReportReconciliationTest and PeriodReportReconciliationTest so
                 BusyDayTest reuses them. IntegrityAudit and the command are excluded from no existing scan.
               - Measurements (MySQL 8.4.13 on port 3307, pharmacare_test; a throw-away runner that first printed
                 "environment=testing database=pharmacare_test server="8.4.13" port=3307" and would have stopped on any
                 other database). Busy report fixture (scripts/report-busy-fixture.php: 2,050 medicines, 35,500 batches,
                 10,300 sales, 2,001 purchases, 41,857 movements in two organizations): the snapshot (SQL and the PHP
                 of the checks) 2.47 s and 2.41 s, 49 queries (1 organization list + 24 per organization); the
                 command call 3.6 s with the output discarded and 12.1 s printed to the console (109,884 lines). That
                 fixture is made by factories, not the writers, so the audit rightly reports it (exit 1, 109,863
                 problems: finding F9, Note only). Busy-day data (BusyDayTest's two organizations through the real
                 services): 0 problems, 58-65 ms, 48 queries.
Reason:     The writers each promise facts about the data (a batch's balance is its movements, a sale has its receipt,
            nothing points into another organization). One read-only class states them once, so the tests, the
            concurrency script and a real database are checked by the same rules, and a run on the pilot database can
            find damage no test would see. A consistent read-only snapshot gives an honest answer while the pharmacy is
            selling, without making a till wait.
Affected:   L20A only in code: app/Support/IntegrityAudit.php, app/Console/Commands/IntegrityAuditCommand.php,
            scripts/concurrency-check.php (the four functions, round AU), tests/Pest.php, tests/Feature/Audit/,
            ReportReconciliationTest and PeriodReportReconciliationTest (helpers moved, unchanged). Documents:
            CLAUDE.md, README.md, AGENTS.md (sections 29 and 71), ROADMAP.md (L20 split, the L20 notes, L21), this
            plan (sections 67, 68, 93), docs/L20_AUDIT_FINDINGS.md (new). No writer changed.
Migration:  none.
Frontend:   none.
SaaS:       Every check runs per organization and every link check compares organizations, so the audit stays correct
            with many organizations; the command audits one or all.
```

**D30 — L20B Browser review and test fixes (approved; built; sign-off pending)**

```text
Decision:   D29 decisions 5 and 6 still hold; D30 settles their details.
            1. THE SWEEP: tests/e2e-laravel/zz-audit-sweep.spec.cjs (renamed from D29's audit-sweep.spec.cjs: the "zz-"
               makes it run LAST in the alphabetical order, after the other specs have created the records whose details
               pages it opens). Read-only by construction: page.goto() to GET addresses and looking; signing in is the
               only POST (it writes the session and last_login_at); no form submit, no data-changing click, no Export
               CSV, no sign-out before the role's pages are done. Every later GET still saves the session row (the
               database session driver); the one-time form tokens are only random text in the page (nothing cached on
               a GET).
               - Pages (settled by the plan): guests /login and /forgot-password at the three widths (approval answer
                 6). Per role, every link of the sidebar and the account menu READ FROM THE PAGE (#appSidebar
                 a.nav-link-item[href], #accountDropdown a[href]; /_preview excluded), so a new sidebar page is swept
                 without editing the spec; the filtered lists /purchases?status=Draft, /prescriptions?status=Pending,
                 /receipts?status=Valid and ?status=Void (so Edit Purchase, Receive, Edit Prescription, Dispense and both
                 receipt kinds are found); for each list, the first record of each "{id}" address shape and the links
                 under the list and under that record's details page (Add, Edit, Receive, Dispense, the receipt print
                 page, the report tabs), downloads and exports excluded; for the Administrator every /reports page again
                 with ?scope=all. A list with no row is a test annotation ("skipped: no record"), never a failure. The
                 pages are found once per role per worker (the "find the pages" test).
               - Forbidden pages (settled by the plan, from ROLE_PERMISSION_MATRIX.md): Pharmacist /branches, /users,
                 /settings, /purchases/create and the first Draft purchase's /edit (approval addition B); Cashier
                 /categories, /stock-movements, /suppliers, /purchases, /purchases/create, /prescriptions,
                 /prescriptions/create, /reports, /reports/sales, /medicines/create, the first medicine's /edit,
                 /branches, /users, /settings. Each must give the 403 page (h1 "Access denied").
               - Widths 1366 x 768, 768 x 1024, 390 x 844; print media (page.emulateMedia) on a 794 x 1123 (A4-sized)
                 viewport for the receipt print page and the report tabs, with window.print stubbed by an init script.
               - Checks on every page and width: status 200 (403 where forbidden) and no redirect; no console error,
                 page error, dialog, download, failed same-origin request or same-origin response of 400 or more; no
                 non-GET request once signed in (the check starts AFTER the sign-in POST; approval addition C); no
                 page-level sideways scroll, measured strictly on documentElement (scrollWidth <= clientWidth, no
                 tolerance; approval answer 4; a table scrolling inside its card is fine); below 992 px the menu toggle
                 is visible and opens #appSidebar inside the screen; in print the shell (sidebar, top bar, toasts) is
                 hidden and the .receipt or .report-print-header is visible. Two documented exceptions, each commented
                 in the spec: the browser's own console line for an EXPECTED 403 main document (only that document;
                 approval addition C), and ERR_ABORTED for a request of an earlier page (the browser cancels it when the
                 next page opens).
               - Screenshots (settled by the plan): one full page per page, role and width (and print) in the ignored
                 test-results/sweep/<role>/<label>/<NNN>-<slug>.png; the folder's contents are emptied at the start
                 (not the folder: Windows refuses to delete a folder some process has open). A password field's value
                 is never shown (the sign-in page is captured empty).
               - Time budget per test (approval answer 3): 30 s + 5 s per page. Measured in the full isolated run of
                 8 Dec 2026: 21 tests, about 4.1 minutes (Administrator 53 pages per width, Pharmacist 41, Cashier 19).
            2. THE CHECKLIST: docs/L20_BROWSER_REVIEW.md, ticked by BaCorn on the practice database (port 8002, the
               practice block of his handoff) in Chrome's device toolbar at 1366, 768 and 390 px and with a real print
               preview: Part A hands-on steps H1-H9, B pages per role, C workflows at 390 px, D printing, E results.
               Claude Code stopped for it and recorded Part E as findings. RESULT (8 Dec 2026): Part B ticked from the
               sweep run and the screenshots; Parts C, D and B.1 row 3 ticked by BaCorn by hand on 8 Dec 2026 (steps
               H1-H9); Part E has no problem row (F14: no problems; F5 fixed).
            3. SIGN-IN (F6, F12; inside LoginRequest, ForgotPasswordRequest and the two views only):
               - A non-string identity (and, at /login, password) becomes empty in prepareForValidation(): the frozen
                 "Enter your ..." messages, no limiter hit. A non-scalar remember is unchecked. This cleans only the
                 form request's own copy: Handler::invalid() saves the ORIGINAL request's input as old input, so both
                 views print old('identity') only when it is text (approval answer 1: the views change, with a
                 why-comment; the 500 came from e() on the next GET).
               - A null character in the password or the identity is a wrong sign-in for every account: the same
                 "The email or password you entered is incorrect.", the same one limiter hit, the same one hash
                 operation on the value without the null character (Hash::make for an unknown account, Hash::check
                 first for a known one). password_hash() throws on a null byte (the old 500 for unknown accounts);
                 password_verify() stops reading at it, so "right password\0anything" signed in (F12, approval
                 addition A); MySQL's collation ignores U+0000, so "cash\0ier@..." found the account.
               - A null character at either END of the identity is removed by the TrimStrings middleware before the
                 request sees it, as a space is (approval answer 2: accepted, tested, recorded here).
               - Invalid UTF-8 at sign-in gives no 500: report only (approval addition F), not tested, not changed.
               - Tests: tests/Feature/Auth/SignInInputTest.php (failed before the fix: 9 failures and 2 errors).
            4. FLAKY TESTS, root causes only (no retries, no longer timeouts, no waitForTimeout added):
               - F7: tests/e2e-laravel/helpers.cjs (settled by the plan: a new small file, the specs had no shared
                 helper) with modalReady(page, selector), which waits for the modal to hold the focus
                 (":focus-within": set in the same Bootstrap callback that clears _isTransitioning and fires
                 shown.bs.modal; before it, toBeVisible() is already true, hide() is ignored, and the focus move can
                 take Playwright's typing), and openModal(page, opener, selector). Used in 22 specs for every modal
                 typed into or closed, the shared #confirmModal included (approval addition D). waitForTimeout:
                 categories.spec's 500 ms became modalReady(); sidebar-scroll.spec.cjs lines 67 and 110 wait for the
                 mobile menu slide and stay (approval answer 5, addition E).
               - Repeat safety (found by -RepeatEach 10; settled by the plan): record names end in "x" (a "contains"
                 search for "...-1" also found "...-12"), search values are unique per call, and branches.spec /
                 users.spec search for the seeded main branch and admin account instead of expecting them on page 1.
               - F1: PurchaseDetailsTest compares e($admin->name), with the fixed names "Grace Nakato" and
                 "Sean O'Connell". F3: CurrentStockPageTest reads the cards with statCardValue() and the row with
                 tableRows(); StockDetailsTest (same cause) looks for the exact cell and modal line, not a bare 777.
               - Repeat method (settled by the plan): Pest's --repeat with --filter ran the test once, so each fixed
                 Pest test ran 50 times (StockDetailsTest 40) in a PowerShell loop of separate runs; each fixed spec
                 with e2e-isolated.ps1 -RepeatEach 10.
            5. e2e-isolated.ps1 (F8): -Specs splits every value on commas (powershell -File passes a comma list as ONE
               string), trims, drops empty entries, takes a path or a bare file name from tests/e2e-laravel, and
               checks every file before anything is migrated ("Spec not found: ... Nothing was changed."); new
               optional -RepeatEach <n> (1-100) passed as --repeat-each. Nothing else in the script changed.
            6. FINDINGS: from F12 in docs/L20_AUDIT_FINDINGS.md. Broken or unsafe: fixed in L20B after approval, each
               in its own commit with a failing test first, restoring the prototype's look; cosmetic, wording and
               speed: L21 or a note. The review found none (F14), so no review fix was made (commit 6 empty).
            7. THE DATA AFTER A FULL BROWSER RUN: pharmacare:audit on pharmacare_test once after the full isolated run
               (8 Dec 2026): exit 1, 10 Batch ledger problems, all the EXP-/DEP- batches that
               scripts/e2e-stock-fixture.php makes with factories (F13, Note only, like F9); every other check OK.
            8. HOW THE WORK WAS DONE (approval addition G): the full Pest suite before every commit (3,397 after the
               sign-in fix, 3,398 after F1), Pint on the PHP changes, why-comments where the code relies on a
               non-obvious fact.
Reason:     The data audit (D29) cannot see a page: a sideways scroll, a console error, a role that sees the wrong page
            or a print that loses the shell are only found by opening every page. A sweep that reads the pages from the
            sidebar keeps covering new pages without edits, and a person still judges what a machine cannot. The
            sign-in faults told an attacker which accounts exist (F6) or accepted a wrong password (F12). Flaky tests
            hide real failures, so each was fixed at its cause.
Affected:   app/Http/Requests/LoginRequest.php, ForgotPasswordRequest.php, resources/views/auth/login.blade.php and
            forgot-password.blade.php; tests/Feature/Auth/SignInInputTest.php (new), Purchases/PurchaseDetailsTest,
            Stock/CurrentStockPageTest, Stock/StockDetailsTest; tests/e2e-laravel/helpers.cjs (new),
            zz-audit-sweep.spec.cjs (new) and 22 specs; scripts/e2e-isolated.ps1. Documents: CLAUDE.md, README.md,
            AGENTS.md (section 68), ROADMAP.md (L8, L20B), this plan (sections 67, D14 item 11, D15 item 11, D30),
            docs/L20_AUDIT_FINDINGS.md, docs/L20_BROWSER_REVIEW.md (new). No writer, lock or concurrency round changed
            (the next round stays AV).
Migration:  none.
Frontend:   none, except the two sign-in views printing old('identity') only when it is text (no visible change).
SaaS:       The sweep signs in as each role of the one test organization; organization isolation stays proven by the
            Pest access tests and the audit. The sign-in fixes treat every account of every organization the same.
```

---

# 136. Recommended Git Strategy

At minimum:

```text
main
development/integration branch
feature branches where useful
```

Create checkpoints before major workflow integrations.

Avoid one giant uncommitted backend conversion.

---

# 137. Commit Discipline

Prefer clear commits such as:

```text
feat: integrate medicine categories backend
feat: add purchase receiving transaction service
fix: prevent cross-branch FEFO allocation
test: add duplicate checkout coverage
```

Avoid meaningless:

```text
update files
changes
final
final2
```

---

# 138. Phase Gate Rule

Do not proceed to the next critical dependency when the current one has unresolved critical failures.

Example:

```text
Receiving broken
→ do not start POS
```

This saves rework.

---

# 139. Pilot Readiness Gate

Before launching with JOCINA Pharmacy:

```text
Authentication stable
Roles stable
Branches stable
Inventory stable
Receiving stable
Sales stable
Receipts stable
Prescriptions stable
Reports reconcile
Backups tested
Printer tested
Production security configured
```

---

# 140. Immediate Implementation Roadmap

After this document is approved:

```text
1. Audit current Laravel project structure.
2. Confirm database engine/configuration.
3. Freeze frontend source copy/tag.
4. Create Organization + Branch foundation.
5. Integrate Authentication/Authorization.
6. Convert shared shell to Blade.
7. Integrate master data modules.
8. Integrate procurement/inventory.
9. Integrate Sales/FEFO/Receipts.
10. Integrate prescriptions.
11. Integrate Alerts/Dashboard/Reports.
12. Integrate Users/Profile/Settings.
13. Run final backend regression.
14. Prepare pilot.
```

---

# 141. Recommended First Backend Work Session

The first implementation session should NOT start with Medicines or POS.

Start with:

```text
PHASE L0 — Laravel Foundation
        ↓
PHASE L1 — Organization / Branch
        ↓
PHASE L2 — Authentication / Authorization
        ↓
PHASE L3 — Shared Blade Shell
```

Only then begin functional modules.

This ensures every future record is created inside the correct authenticated Organization/Branch context.

---

# 142. Definition of Backend Completion

Backend integration is complete only when:

```text
all frozen modules use real database data
all critical workflows are transaction-safe
all permissions are enforced server-side
Organization and Branch scope are enforced
frontend mock business state is removed
Reports reconcile
printing works
tests pass
production configuration is ready
pilot setup is complete
```

---

# 143. Definition of SaaS-Ready Pilot Backend

The pilot backend is considered SaaS-ready when:

```text
JOCINA is represented as an Organization
all tenant data belongs to JOCINA
Branches belong to JOCINA
Users belong to JOCINA
all queries can be Organization-scoped
no feature assumes JOCINA is globally the only possible Organization
no Platform Admin or subscription implementation is required yet
```

This is the desired balance between:

```text
build for today
+
avoid rewriting tomorrow
```

---

# 144. Final Architecture Direction

The Laravel implementation should evolve through:

```text
Frozen Frontend
        ↓
SaaS-Ready Single Organization Backend
        ↓
JOCINA Pharmacy Pilot
        ↓
Pilot Refinement
        ↓
True Multi-Tenant Enablement
        ↓
Platform Administrator
        ↓
Subscriptions
        ↓
External Pharmacy Customers
```

---

# 145. Final Non-Negotiable Checklist

Before approving any backend implementation, verify:

```text
[ ] UI/UX remains faithful to frozen frontend
[ ] Organization ownership is preserved
[ ] Branch scope is preserved
[ ] Role permissions are server-enforced
[ ] Medicine remains separate from Batch
[ ] Current Stock is not free-edit
[ ] Receiving creates Batch + Movement atomically
[ ] FEFO is backend-controlled
[ ] FEFO never crosses Branches
[ ] Sale checkout is atomic
[ ] sale_item_batches remains supported
[ ] Receipt resolves historical Sale Branch
[ ] Prescription dispensing reuses Sale engine
[ ] Alerts are derived
[ ] Reports are read-only
[ ] User reassignment does not rewrite history
[ ] Branding is Organization-scoped
[ ] Branch data is not duplicated into Settings
[ ] Money uses decimal storage
[ ] IDs drive relationships
[ ] test coverage exists
[ ] frontend mocks are removed progressively
[ ] subscriptions remain deferred during pilot integration
```

---

# 146. Final Decision

The recommended Laravel implementation strategy is:

> **Build JOCINA Pharmacy first as a fully functional, real Laravel application, but introduce the Organization ownership boundary from the beginning.**

Do not burden the pilot with unfinished Platform Admin or subscription machinery.

Do not build the backend in a way that assumes only one pharmacy can ever exist.

The backend should be:

```text
simple enough for the pilot
structured enough for SaaS
strict enough for pharmacy inventory
testable enough for commercial growth
```

Once JOCINA Pharmacy has proven the real-world workflows, the system can safely evolve into the multi-tenant platform defined in:

```text
docs/SAAS_EVOLUTION_PLAN.md
```

and be evaluated operationally using:

```text
docs/PILOT_EVALUATION_PLAN.md
```

---

**END OF LARAVEL_BACKEND_INTEGRATION_PLAN.md**
