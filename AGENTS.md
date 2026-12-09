# AGENTS.md

## Pharmacy Management System — Laravel Integration

**Document Type:** AI / Coding Agent Operating Instructions  
**Project:** Pharmacy Management System  
**Primary Market:** Uganda  
**Backend:** Laravel 13  
**Frontend:** Frozen HTML/CSS/JavaScript template being migrated to Laravel Blade  
**Architecture:** SaaS-ready single organization with multiple physical branches  
**Pilot Organization:** JOCINA Pharmacy  
**Pilot Branches:** Main Branch (initial branch; further branches are added later, never seeded)  
**Supported MVP Roles:** Administrator, Pharmacist, Cashier  
**Status:** Governing Implementation Instructions for Laravel Backend Integration

---

# 1. Purpose

This file defines the mandatory operating rules for any AI coding agent working on the Pharmacy Management System.

It is intended for tools such as:

- Claude Code / Claude CLI
- Codex
- Cursor
- other AI-assisted coding environments

This file is the **implementation execution contract**.

It does not independently define product requirements. Product and architecture decisions come from the project's source-of-truth documents listed below.

The agent must:

1. read the relevant source-of-truth documents before implementation;
2. preserve approved product decisions;
3. preserve the frozen frontend UI/UX;
4. implement backend business rules server-side;
5. avoid inventing unapproved features;
6. stop and report material documentation conflicts rather than silently improvising.

---

# 2. Current Development Phase

The project has completed the frontend/template development phase.

The HTML/CSS/JavaScript frontend and its UI/UX are officially frozen after Phase 18.

The project is now entering:

```text
Laravel 13 Backend Integration
```

The backend integration is **not a redesign phase**.

The existing frontend is the visual, interaction, navigation and workflow reference.

The migration target is:

```text
Frozen HTML/CSS/JS
        ↓
Laravel Blade
        ↓
Laravel Controllers / Requests / Policies
        ↓
Application Services
        ↓
Eloquent Models
        ↓
Database
```

The agent must not redesign the frontend merely because Blade/Laravel is being introduced.

---

# 3. Mandatory Source-of-Truth Documents

Before making significant changes, read and understand:

1. `PRODUCT_VISION.md`
2. `MVP_SCOPE.md`
3. `SRS.md`
4. `ROLE_PERMISSION_MATRIX.md`
5. `INFORMATION_ARCHITECTURE.md`
6. `DATABASE_DESIGN.md`
7. `UI_UX_SYSTEM.md`
8. `SAAS_EVOLUTION_PLAN.md`
9. `PILOT_EVALUATION_PLAN.md`
10. `LARAVEL_BACKEND_INTEGRATION_PLAN.md`
11. `AGENTS.md`

If the documents are stored under `docs/`, inspect them there.

`ARCHITECTURAL_CONSISTENCY_AUDIT.md`, if present, is a **historical pre-branch audit** (single pharmacy, 17 entities, no backend approved). It is not a source of truth for the Laravel phase.

The agent must not implement a major business workflow from memory when the governing documentation is available.

---

# 4. Recommended Reading Order

For the Laravel phase, use:

```text
PRODUCT_VISION.md
        ↓
MVP_SCOPE.md
        ↓
SRS.md
        ↓
ROLE_PERMISSION_MATRIX.md
        ↓
INFORMATION_ARCHITECTURE.md
        ↓
DATABASE_DESIGN.md
        ↓
UI_UX_SYSTEM.md
        ↓
SAAS_EVOLUTION_PLAN.md
        ↓
PILOT_EVALUATION_PLAN.md
        ↓
LARAVEL_BACKEND_INTEGRATION_PLAN.md
        ↓
AGENTS.md
```

Each document answers a different question:

- Product Vision → Why are we building this?
- MVP Scope → What belongs in the MVP?
- SRS → What must the system do?
- Role Permission Matrix → Who may do what?
- Information Architecture → Where does functionality live?
- Database Design → What data and relationships support it?
- UI/UX System → How must the interface look and behave?
- SaaS Evolution Plan → What future architecture must remain possible?
- Pilot Evaluation Plan → How will real-world use be evaluated?
- Laravel Integration Plan → How should the frozen frontend become a Laravel application?
- AGENTS → How must implementation be performed?

---

# 5. Documentation Precedence

When documents or implementation assumptions conflict, use this order:

1. Explicitly approved current product decisions
2. `MVP_SCOPE.md`
3. `SRS.md`
4. `ROLE_PERMISSION_MATRIX.md`
5. `INFORMATION_ARCHITECTURE.md`
6. `DATABASE_DESIGN.md`
7. `UI_UX_SYSTEM.md`
8. `LARAVEL_BACKEND_INTEGRATION_PLAN.md`
9. `SAAS_EVOLUTION_PLAN.md` for future/deferred SaaS concerns
10. existing implementation code

However, the agent must use the **newer approved branch/organization architecture** documented in the current `DATABASE_DESIGN.md` and `LARAVEL_BACKEND_INTEGRATION_PLAN.md` rather than obsolete pre-branch statements in older historical text.

Do not silently override documented decisions.

---

# 6. Conflict Handling Rule

If two documents appear inconsistent:

1. identify the exact conflict;
2. determine whether one statement is clearly obsolete;
3. prefer the current approved architecture;
4. do not invent a hidden workaround;
5. record the conflict in the implementation summary;
6. if the conflict materially changes architecture or scope, stop before implementing the affected area.

Never solve an architectural conflict by silently creating:

- new tables;
- new fields;
- new roles;
- new workflows;
- new modules;
- new permissions.

---

# 7. Frozen Frontend Rule

The existing frontend is frozen.

Treat it as the reference for:

- page structure;
- navigation;
- sidebar;
- header;
- footer;
- forms;
- tables;
- cards;
- modals;
- toasts;
- filters;
- responsive behavior;
- icons;
- branding;
- user workflows;
- role-aware visibility;
- print layouts.

Do not redesign the interface during backend integration unless a separate approved change request explicitly authorizes it.

A backend implementation is considered incorrect if it technically works but unnecessarily changes the established UI/UX.

---

# 8. Blade Migration Rule

When converting an existing HTML page to Blade:

1. preserve the existing visual hierarchy;
2. preserve Bootstrap 5 usage;
3. preserve custom CSS;
4. preserve Lucide icons;
5. preserve existing spacing and component patterns;
6. preserve responsive behavior;
7. preserve modal workflows;
8. preserve toast behavior;
9. preserve navigation structure;
10. replace mock data with backend data only where required;
11. introduce Laravel directives without unnecessarily changing markup;
12. reuse shared Blade layouts/components rather than duplicating the shell.

Preferred direction:

```text
Existing HTML
   ↓
Minimal Blade syntax
   ↓
Backend data binding
```

Avoid:

```text
Existing HTML
   ↓
Complete UI rewrite
```

---

# 9. Laravel Architecture Rule

Use a maintainable Laravel architecture.

The preferred responsibility chain is:

```text
Route
  ↓
Middleware
  ↓
Controller
  ↓
Form Request / Validation
  ↓
Policy / Authorization
  ↓
Service / Domain Workflow
  ↓
Eloquent Model
  ↓
Database
```

Controllers should remain thin.

Business-critical workflows must not be implemented as large controller methods.

Use services for workflows such as:

- purchase receiving;
- sale checkout;
- FEFO allocation;
- stock adjustment;
- prescription dispensing;
- receipt creation;
- reference generation.

---

# 10. Organization Architecture

The current system is:

```text
ONE ORGANIZATION
      ↓
MULTIPLE BRANCHES
```

The pilot starts as:

```text
JOCINA Pharmacy
└── Main Branch
```

Further branches are added later. They are never seeded or copied from the frontend prototype.

The database must already understand:

```text
organizations
    ↓
branches
    ↓
operational records
```

This is **SaaS-ready architecture**, not full SaaS functionality.

Do not remove organization ownership merely because the pilot currently contains one organization.

---

# 11. Organization Isolation Rule

Every organization-owned query must be scoped to the authenticated organization.

Never trust an arbitrary browser-submitted:

```text
organization_id
```

as proof of ownership.

Prefer server-side resolution such as:

```php
auth()->user()->organization_id
```

or an equivalent trusted organization context.

The server must verify that the requested record belongs to the authenticated organization.

---

# 12. Branch Architecture Rule

Operational records are branch-specific where defined by `DATABASE_DESIGN.md`.

Branch-specific MVP operations include:

- purchases;
- medicine batches;
- stock movements;
- prescriptions;
- sales;
- receipts.

Shared organization-level master data includes:

- medicines;
- categories;
- suppliers;
- customers;
- branding/settings.

Do not create cross-branch stock visibility where the current role is not authorized to see it.

---

# 13. Branch Isolation Rule

Never mix physical inventory between branches.

Every stock-related workflow must resolve through:

```text
organization
+
branch
+
medicine/batch context
```

This applies to:

- current stock;
- medicine batches;
- expiry alerts;
- low-stock alerts;
- FEFO;
- purchases;
- receiving;
- sales;
- receipts;
- prescriptions;
- dispensing;
- stock movements;
- operational dashboards.

The backend must enforce this independently of frontend controls.

---

# 14. Branch Switching Rule

Administrator:

```text
May switch among active branches
within the current organization.
```

Pharmacist:

```text
Assigned branch only.
```

Cashier:

```text
Assigned branch only.
```

`All Branches` is a reporting/filter scope.

It is not a physical branch and must never be represented as:

```text
branch_id = "all"
```

---

# 15. Historical Branch Rule

A transaction's branch is historical data.

Changing:

- the active branch;
- a user's assigned branch;
- the current session branch;

must never rewrite the branch of an existing:

- purchase;
- batch;
- stock movement;
- sale;
- receipt;
- prescription.

---

# 16. Approved Roles

The MVP supports exactly:

```text
Administrator
Pharmacist
Cashier
```

Do not introduce:

- Super Admin;
- Branch Manager;
- Storekeeper;
- Accountant;
- Procurement Officer;
- Sales Manager;

unless the project documentation is formally updated.

A future Platform Administrator belongs to the future SaaS/platform layer and is not part of the current operational MVP.

---

# 17. Authorization Rule

Frontend visibility is not authorization.

Every protected operation must be enforced server-side using appropriate Laravel mechanisms such as:

- middleware;
- gates;
- policies;
- authorization checks;
- service-level business rules.

Do not rely on:

```text
hidden button
disabled button
hidden sidebar item
```

as security.

---

# 18. Role Permission Rule

Before implementing any protected action, consult:

`ROLE_PERMISSION_MATRIX.md`

Verify:

- module access;
- create permission;
- edit permission;
- delete/deactivate permission;
- process permission;
- sensitive-field visibility;
- branch scope.

Never expand permissions simply because the implementation is easier that way.

---

# 19. Authentication Rule

Laravel authentication must be implemented using secure framework-supported mechanisms.

Requirements include:

- password hashing;
- authenticated sessions;
- login validation;
- inactive-user rejection;
- logout;
- CSRF protection;
- appropriate password handling;
- authorization after authentication.

Never store plaintext passwords.

Never hardcode production credentials.

---

# 20. Database Authority Rule

`DATABASE_DESIGN.md` is the authoritative database design.

Before creating:

- migration;
- model;
- relationship;
- foreign key;
- validation rule;
- service query;

check the database design.

Do not create duplicate concepts with different names.

---

# 21. Medicine vs Batch Rule

A medicine is a master/catalog entity.

A batch is an inventory instance.

Never collapse:

```text
Medicine
+
Batch
+
Expiry
+
Purchase Cost
+
Stock Quantity
```

into one medicine record.

Medicine master data must not directly store:

- batch number;
- expiry date;
- received quantity;
- current stock;
- purchase cost.

Those belong to batch/procurement/inventory context.

---

# 22. Batch Rule

A medicine may have multiple batches.

A batch belongs to:

```text
Organization
+
Branch
+
Medicine
```

and may be linked to its procurement source.

Batch-level data includes:

- batch number;
- quantity received;
- quantity remaining;
- purchase cost;
- manufacture date;
- expiry date;
- received date.

Batch state is derived and never stored: a batch is depleted when `quantity_remaining = 0` and expired when `expiry_date < today`. The MVP has no stored batch status column.

Never use one medicine-level expiry date to represent all stock.

---

# 23. Stock Rule

Stock is controlled inventory.

Do not implement free-edit current stock.

The conceptual flow is:

```text
Purchase
   ↓
Receiving
   ↓
Medicine Batch
   ↓
Stock Movement
   ↓
Sale / Adjustment
   ↓
Stock Movement
```

The batch's remaining quantity is the operational balance.

Stock movement records provide historical traceability.

Every stock figure on a page (current/saleable stock, physical stock, stock status, nearest valid expiry, expiry risk, the stock cards) comes from `App\Support\CurrentStock` for the active branch (L11A, plan D18). Never write a second formula in a controller, a view, an alert or a report; "today" is read once in Africa/Kampala and bound into the SQL, never `CURDATE()`.

---

# 24. Stock Movement Rule

Meaningful inventory changes must produce stock movements.

Examples include:

```text
PURCHASE_RECEIPT
SALE
ADJUSTMENT_IN
ADJUSTMENT_OUT
EXPIRED
DAMAGED
```

`SALE_CANCELLED` (direction IN, L12B) is written only by the approved sale cancellation (`SaleCancellationService`): one movement per allocation of the cancelled sale, giving each batch back exactly what the sale took. It is not a return.

`RETURN_IN` and `RETURN_OUT` are deferred with returns and refunds.

`EXPIRED` and `DAMAGED` are write-off movements (direction OUT) created only by the approved stock-adjustment workflow; they reduce the batch's remaining quantity in the same transaction.

Stock movement records are historical ledger records.

Do not casually edit or delete them. No code updates or deletes a movement, including through the query builder (a test scans `app/`). Adjustments and write-offs are recorded only by the Administrator from Stock Details (plan D18, L11B); the Stock Movements ledger is view-only.

---

# 25. Expiry Rule

Expiry is batch-specific.

A batch is not normally saleable when:

```text
expiry_date < today
```

Expired inventory may remain historically recorded but must not be included in normal saleable stock.

Expiry is always derived from `expiry_date` compared with today's date in the application timezone (`Africa/Kampala`). Never store or schedule an `Expired` flag. A batch whose expiry date is today is still saleable through the end of that day.

Expired stock leaves the books only through an approved write-off (`EXPIRED` stock movement).

Expiry alerts must be branch-aware.

---

# 26. FEFO Rule

The system must use:

**First Expiry, First Out (FEFO)**

During sale checkout:

1. identify the medicine;
2. resolve the current organization;
3. resolve the current authorized branch;
4. find eligible batches;
5. exclude expired batches (`expiry_date >= today` is part of the locked query, so a batch that expires during checkout is excluded);
6. order by earliest expiry;
7. lock required rows;
8. allocate quantities;
9. reduce batch balances;
10. create stock movements.

The browser must not be trusted to choose an arbitrary batch.

---

# 27. Sale Item Batch Allocation Rule

The relationship:

```text
sale_items
    ↓
sale_item_batches
    ↓
medicine_batches
```

is required.

One sale item may consume multiple batches.

Example:

```text
Sale Item: 25 Panadol

Batch A → 20
Batch B → 5
```

The sum of allocations must equal the sale item quantity.

Do not simplify this to one `batch_id` on `sale_items`.

---

# 28. Sale Transaction Rule

Sales are transactional workflows, not ordinary CRUD.

A completed sale must:

- validate cart;
- validate customer/prescription context where applicable;
- validate branch;
- validate medicine status;
- validate available stock;
- perform FEFO;
- lock relevant batch rows;
- create sale;
- create sale items;
- create batch allocations;
- reduce batch quantities;
- create stock movements;
- create receipt;
- commit atomically.

---

# 29. Sale Concurrency Rule

Two simultaneous users must not be able to consume the same remaining stock.

Use database transactions and appropriate row locking.

Recommended pattern:

```text
DB::transaction()
+
lockForUpdate()
+
re-check quantity
+
allocate
+
decrement
+
record movement
```

Never assume browser-side stock values are sufficient.

## Lock order (added in L9, plan D16)

Every transaction that locks rows takes its locks in ONE fixed order, so two requests can never wait for each other in a circle. Purchases and receiving lock, in this order: the branch row(s) (`Branch::lockAllOf()` for a create, the one branch row FOR SHARE otherwise), the acting user, the ORGANIZATION row FOR SHARE, the purchase row FOR UPDATE, (receiving only, L10) the purchase's items FOR UPDATE, the supplier row, the medicine rows in id order (FOR SHARE for a purchase save, FOR UPDATE for receiving, so two receives of one medicine run one after the other and the lot check cannot pass twice), and only then the first plain read and the inserts (plan D17). Any later workflow that locks batch rows (L11 adjustments, L12 FEFO) locks the medicine rows first, in id order, and the batch rows after them. **Change made by plan D18 (item 7) for L11B adjustments and write-offs:** the organization row is locked FOR UPDATE, not FOR SHARE (branch FOR SHARE, acting user FOR SHARE, organization FOR UPDATE, medicines FOR UPDATE in id order, batches FOR UPDATE in id order), because `stock_movements.reference_number` has no unique index and this lock is what stops two adjustments getting the same `ADJ-` number; L11B must prove it deadlock-free in `scripts/concurrency-check.php`. **As built in L11B (plan D19, `StockAdjustmentService`):** branch FOR SHARE (first statement), acting user FOR SHARE, organization FOR UPDATE, medicine FOR UPDATE, batch FOR UPDATE (not for Opening Stock), then the first plain reads (the lot check, the highest `ADJ-` number), then a locking read (FOR SHARE) of the new `ADJ-` number as the guard a unique index would give, then the inserts and the batch update; rounds L-Q of the concurrency check, 0 retries. **Every writer of `stock_movements` locks the organization row (FOR SHARE or FOR UPDATE) before inserting a movement** (receiving, adjustments and sales do): the ADJ guard's gap lock on `(organization_id, reference_number)` blocks nobody only because of this. **The checkout lock order (L12, plan D20 decision 3; it replaces the "organization FOR SHARE" once recorded for L12), as built in `App\Services\SaleCheckoutService`:** the active branch row FOR SHARE (first statement, must be Active), the acting user FOR SHARE (`ActingUser`: active, same role; a Pharmacist or Cashier still assigned to this branch), the ORGANIZATION row FOR UPDATE (checkouts of one organization run one after the other, which serializes the `SAL-` and `RCP-` numbers; the unique indexes are the safety net), the customer row FOR SHARE if one was chosen (must be Active), the medicine rows FOR UPDATE in id order (status and selling price read on the locked rows), then per medicine in id order the FEFO locking read of the batches (`FefoAllocationService`: organization, branch, medicine, `quantity_remaining > 0`, `expiry_date >= today` bound in Africa/Kampala, forced through `medicine_batches_stock_index`, ordered by expiry, received date, id, FOR UPDATE), then the first plain reads (the highest SAL and RCP numbers), then the inserts and the batch updates (sale, items, allocations, `quantity_remaining`, one SALE / OUT movement per batch used, receipt). Every parent row the writes touch is locked before them. Rounds R-Z of `scripts/concurrency-check.php` prove it with 0 retries. Anything slow (rendering) stays outside the transaction: it holds the organization row. **The sale cancellation lock order (L12B, plan D21), as built in `App\Services\SaleCancellationService`:** the active branch row FOR SHARE (first statement, must be Active), the acting user FOR SHARE (`ActingUser`: still an active Administrator), the ORGANIZATION row FOR UPDATE (cancellations, checkouts and adjustments of one organization take turns), the sale row FOR UPDATE (still Completed: this re-check stops a double submit; made the same day in Africa/Kampala), its receipt row FOR UPDATE, its `sale_items` and `sale_item_batches` FOR SHARE (locking reads, so the snapshot is not taken early), the medicine rows FOR UPDATE in id order, the allocated batch rows FOR UPDATE in id order (by primary key, in the sale's branch), then the batch limit (`quantity_remaining` + returned never above `quantity_received`, else nothing is saved), then the writes (each batch up by exactly its allocation, one `SALE_CANCELLED` / IN movement per allocation with the sale's own reference, `Sale::markCancelled()`, `Receipt::markVoided()`). Every parent row the writes touch is locked before them. Rounds AA-AG of `scripts/concurrency-check.php` prove it with 0 retries. The first statement of the transaction is a locking read and no plain SELECT comes before the last lock (MySQL's REPEATABLE READ takes its snapshot at the first plain SELECT). The organization row always comes before a supplier or medicine row, because SupplierService and MedicineService hold it FOR UPDATE and then their own row. A lock on all of an organization's rows must be forced through one index (`Branch::lockAllOf()`), because InnoDB locks rows in the order the optimizer reads them. **My Profile (L18, plan D27; `UserService::updateOwnProfile()` / `changeOwnPassword()`)** locks ONE row, the user's own, FOR UPDATE as its first statement, and nothing else (role and status never change there, so no branch, Administrator or organization row): a transaction that holds one row and waits for nothing else cannot be part of a circle with the Users screen's branches → Administrators → target order; rounds AQ-AR prove it. **System Settings (L19, plan D28; `SystemSettingService`)** locks ONE row, the organization's `system_settings` row, FOR UPDATE as its first statement, and nothing else: no stock, sale, purchase or user workflow locks or writes `system_settings` (they read it without a lock), and a settings save changes no foreign key; the logo file is stored before the transaction and the old file deleted after the commit, so no file work happens while the row is held; rounds AS-AT prove it. **The integrity audit (L20A, plan D29; `App\Support\IntegrityAudit`, `php artisan pharmacare:audit`) takes no locks:** the command reads inside ONE `START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY` (REPEATABLE READ) ended by a rollback, with plain consistent reads only (no FOR UPDATE, no FOR SHARE); the only thing it holds is each table's metadata lock until the rollback, which blocks a migration, never a sale. It refuses to start inside an open transaction. Round AU proves it during checkouts and cancellations. A change to a locking service is checked with `scripts/concurrency-check.php` (real parallel processes on `pharmacare_test`).

---

# 30. Purchase Rule

Purchases are transactional workflows.

Approved states:

```text
Draft
Received
Cancelled
```

Received purchases must not behave like ordinary freely editable records.

---

# 31. Receiving Rule

Receiving must connect:

```text
Purchase
   ↓
Purchase Item
   ↓
Medicine Batch
   ↓
Stock Movement
   ↓
Current Stock
```

Receiving must be transactional.

Duplicate receiving must be prevented.

The purchase branch must determine the resulting batch and movement branch.

---

# 32. Prescription Rule

Creating a prescription does not reduce stock.

Prescription creation:

```text
Prescription
   ↓
Prescription Items
```

Dispensing:

```text
Prescription
   ↓
Approved dispensing workflow
   ↓
Sales / inventory engine
   ↓
FEFO
   ↓
Stock reduction
```

Duplicate dispensing must be prevented.

---

# 33. Historical Transaction Rule

Do not casually delete or rewrite:

- completed sales;
- receipts;
- received purchases;
- stock movements;
- dispensed prescriptions;
- historical batches.

Historical data must remain traceable.

---

# 34. Snapshot Rule

Historical transaction values must be stored where required.

Examples:

```text
sale_items.unit_price
purchase_items.unit_cost
```

Changing current medicine pricing must not rewrite historical sale prices.

Changing future supplier pricing must not rewrite historical purchase costs.

---

# 35. Deactivation Rule

Prefer deactivation over destructive deletion for:

- users;
- medicines;
- suppliers;
- customers;
- categories;
- branches;

when historical relationships exist.

Historical records must remain valid.

---

# 36. Validation Rule

Validation must occur server-side.

Use Laravel Form Requests or an equivalent approved validation mechanism.

Validate:

- required fields;
- data types;
- ranges;
- dates;
- relationships;
- organization ownership;
- branch ownership;
- stock quantities;
- status transitions;
- unique references;
- upload constraints.

Never trust frontend validation alone.

---

# 37. Mass Assignment Rule

Protect sensitive fields from uncontrolled mass assignment.

Never allow a normal request to arbitrarily assign fields such as:

```text
organization_id
branch_id
role_id
status
created_by
received_by
user_id
```

unless the specific workflow explicitly authorizes the assignment.

Prefer server-derived values for ownership and actor identity.

---

# 38. Transaction Rule

Use database transactions for multi-step business workflows.

At minimum:

### Purchase receiving

```text
validate
→ create/update batches
→ create stock movements
→ update receiving state
→ commit
```

### Sale checkout

```text
validate
→ FEFO
→ lock rows
→ create sale
→ create sale items
→ create allocations
→ reduce batches
→ create movements
→ create receipt
→ commit
```

### Prescription dispensing

Use the approved sales/inventory transaction path and prevent duplicate stock reduction.

If a critical step fails:

```text
ROLLBACK
```

---

# 39. Reference Number Rule

Use consistent business references such as:

```text
PUR-2026-000001
SAL-2026-000001
RCP-2026-000001
PRE-2026-000001
ADJ-2026-000001
```

Reference generation must be server-side.

References are unique **within an organization** (composite unique index with `organization_id`), with one sequence per organization, reference type and calendar year. Generation must be safe under concurrent requests and happen inside the creating transaction. Do not add a counter table without approval.

Do not trust a browser-submitted reference for uniqueness or integrity.

---

# 40. Reporting Rule

Reports must respect organization and branch authorization.

A report must never accidentally combine:

```text
Main Branch
+
Another Branch
```

for a user who is restricted to one branch.

Administrator organization-wide reports may aggregate branches where the relevant report is approved.

`All Branches` remains a reporting scope only.

---

# 41. UI Preservation Rule

Backend integration must preserve:

- page titles;
- descriptions;
- navigation;
- sidebar behavior;
- active states;
- cards;
- tables;
- forms;
- modals;
- toast location/style;
- buttons;
- icons;
- footer;
- branding;
- responsive behavior.

Do not replace the existing UI with a generic Laravel starter interface.

---

# 42. Shared Layout Rule

The Blade migration should establish reusable components/layouts for:

- application shell;
- sidebar;
- topbar;
- footer;
- alerts/toasts;
- forms;
- tables;
- pagination;
- common buttons;
- modal patterns where appropriate.

Do not duplicate the full shell in every view.

---

# 43. Asset Preservation Rule

Preserve the approved:

- Bootstrap 5;
- custom CSS;
- JavaScript;
- Lucide icons;
- logo;
- favicon/tab image;
- branding assets;
- print styles.

Before replacing an asset, inspect whether the existing asset is part of the frozen design.

---

# 44. No Unapproved Feature Rule

Do not introduce new:

- modules;
- roles;
- dashboards;
- reports;
- workflows;
- navigation groups;
- settings;
- database concepts;
- permissions;

unless the relevant source-of-truth document is formally updated.

---

# 45. Explicitly Deferred Scope

Do not implement the following as part of the current MVP unless formally approved:

- subscription billing;
- subscription expiry enforcement;
- commercial tenant onboarding;
- Platform Administrator UI;
- payment gateway integration;
- accounting;
- payroll;
- insurance processing;
- hospital modules;
- laboratory modules;
- e-commerce;
- delivery tracking;
- supplier portal;
- customer mobile application;
- advanced CRM;
- loyalty points;
- complex warehouse management;
- enterprise procurement;
- inter-branch stock transfers;
- credit sales;
- split payments;
- refunds/partial refunds;
- discounts and promotions;
- sales returns and purchase returns;
- other explicitly deferred features in the current MVP documentation.

`sales.status` is limited to `Completed` and `Cancelled` in the MVP. Do not add a discount column or a `Refunded` status.

Important:

```text
organizations → INCLUDED NOW
branches      → INCLUDED NOW
```

These are foundational architecture, not deferred features.

---

# 46. SaaS Readiness Rule

The system is SaaS-ready but not SaaS-feature-complete.

Build the current Laravel foundation so that:

```text
Platform
   ↓
Organization
   ↓
Branch
   ↓
Users + Operations
```

remains possible.

Do not build subscriptions or commercial SaaS administration now.

Do not remove `organization_id` simply because the pilot has one organization.

---

# 47. Pilot Rule

The first real-world pilot is JOCINA Pharmacy.

The pilot should validate:

- usability;
- workflow fit;
- data correctness;
- branch isolation;
- role permissions;
- inventory behavior;
- reporting usefulness;
- real operational adoption.

Do not introduce pilot-specific hacks into the core architecture.

If a pilot request appears, classify it as appropriate:

```text
Bug
Usability Issue
Workflow Issue
MVP Gap
Post-MVP Feature
Client-Specific Request
Training Issue
Data Issue
```

---

# 48. Seed Data and Clean Application Rule

The application starts **clean**. The frozen frontend's JavaScript files contain mock data (branch names, medicines, customers, suppliers, users, prices, stock, sales). That data exists only to make the prototype screens look populated. The branch name "Ntinda Branch" in the prototype is a fictional placeholder and must never appear in backend code.

## Prototype is a UI reference, never a data source

1. Use the HTML/CSS/JS files for layout, markup, behavior and workflow only.
2. Never copy mock or sample data from the prototype into Blade views, migrations, seeders, factories or tests.
3. Blade views render only data supplied by controllers and services. With an empty database every page shows a proper empty state (for example, "No medicines yet"), never placeholder rows.
4. Migrations create structure only. They never insert rows.

## What may be seeded

```text
Always (every environment):
  - the three roles: Administrator, Pharmacist, Cashier

Local development and testing only (never run in production):
  - a setup seeder that creates one organization, its system_settings row
    and ONE initial branch
  - one test user per role (Administrator, Pharmacist, Cashier), attached to
    that initial branch, used only to test authentication, authorization and
    role-based dashboard landing
```

Rules for the local setup and test-user seeders:

- Organization name `JOCINA Pharmacy`, initial branch `Main Branch`. No other branch is created.
- Test users use obviously fake `.test` email addresses and are clearly marked as development accounts.
- Passwords come from `.env` or are generated and printed once. They are never hardcoded in a committed file and never reused in production.
- The seeders must refuse to run when `APP_ENV` is `production`.
- `system_settings` is organization-scoped, so its row is created together with the organization (UGX currency and the approved default expiry warning period), never as a standalone row.

## What must NOT be seeded unless the developer explicitly asks in the current phase

Categories, medicines, medicine batches, suppliers, customers, purchases, sales, receipts, prescriptions, stock movements, additional branches, additional users.

If sample data is requested for UI testing, create it in a separate `DemoDataSeeder` that:

- is never called from `DatabaseSeeder` and never runs in production;
- uses generic invented names and clearly demo-marked records;
- is built from factories, not from the prototype's JS arrays.

## Production

Production credentials and the first real administrator are never hardcoded. How the first production organization, branch and administrator are created (for example an `.env`-driven or interactive artisan command) is decided in Phase L21. Do not invent it earlier.

## Branches

Branch management (Administration → Branches: view, add, edit, activate/deactivate; Administrator-only) is an approved MVP feature of the frozen UI (see `INFORMATION_ARCHITECTURE.md` and `ROLE_PERMISSION_MATRIX.md`). Further branches are created through that screen once it is built, never seeded. Until it is built, do not create additional branches unless the developer explicitly asks for one in the current phase.

## Tests

Tests build their own data with factories inside the test. They never depend on seeded or prototype data.

## When unsure

If it is unclear whether something counts as seed or sample data, ask. Do not add it.

---

# 49. Migration Rule

Before creating migrations:

1. read `DATABASE_DESIGN.md`;
2. verify organization/branch architecture;
3. verify foreign-key dependencies;
4. verify role structure;
5. verify batch/sale allocation structure;
6. verify historical rules;
7. verify deferred features are excluded.

Recommended dependency direction:

```text
organizations
    ↓
branches
    ↓
users / master data
    ↓
purchases
    ↓
purchase_items
    ↓
medicine_batches
    ↓
prescriptions
    ↓
sales
    ↓
sale_items
    ↓
sale_item_batches
    ↓
receipts / stock movements
```

Use the exact approved migration order in `DATABASE_DESIGN.md`.

---

# 50. Model Rule

Eloquent models should represent the approved domain entities.

Do not create a model for a concept that is not approved.

Use explicit relationships.

Examples include:

```text
Organization hasMany Branches
Branch belongsTo Organization
User belongsTo Organization
User belongsTo Branch
Medicine belongsTo Category
Medicine hasMany Batches
Purchase hasMany PurchaseItems
PurchaseItem hasMany MedicineBatches
Sale hasMany SaleItems
SaleItem hasMany SaleItemBatches
SaleItemBatch belongsTo MedicineBatch
MedicineBatch hasMany StockMovements
Sale hasOne Receipt
```

Do not invent alternative relationship structures without architectural justification.

---

# 51. Controller Rule

Controllers should coordinate requests rather than contain large business algorithms.

Good:

```text
validate
authorize
call service
return response/view
```

Avoid:

```text
controller
    ↓
500 lines of FEFO + stock + receipt + validation logic
```

Complex business workflows belong in services/domain-oriented classes.

---

# 52. Service Rule

Prefer dedicated services for critical workflows.

Examples:

```text
PurchaseReceivingService
SaleCheckoutService
FefoAllocationService
StockAdjustmentService
PrescriptionDispensingService
ReceiptService
ReferenceNumberService
```

Exact class naming may follow the project's final implementation convention.

Services must enforce business rules even if a controller or UI already attempted to enforce them.

---

# 53. Policy Rule

Use Laravel Policies/Gates where resource authorization is appropriate.

Policies must consider:

```text
authenticated user
+
organization
+
role
+
branch
+
resource
+
operation
```

A user who can view a medicine does not automatically gain permission to edit it.

---

# 54. Route Rule

Routes must follow the approved Information Architecture.

Do not invent unrelated route structures.

Prefer readable routes such as:

```text
/dashboard
/medicines
/categories
/stock
/stock-movements
/suppliers
/purchases
/pos
/sales
/prescriptions
/customers
/reports
/users
/profile
/settings
```

Nested/detail routes should preserve the existing navigation and active-state behavior.

---

# 55. Form Rule

Blade forms must:

- match approved database fields;
- preserve existing labels;
- use correct relationships;
- display validation errors clearly;
- retain submitted values after validation failure where appropriate;
- use CSRF protection;
- use method spoofing for PUT/PATCH/DELETE where appropriate;
- avoid exposing server-controlled ownership fields as trusted inputs.

---

# 56. Search and Filter Rule

Search/filter controls must correspond to meaningful data.

Do not add decorative non-functional filters.

Common examples:

```text
Medicines
→ name, generic name, status, category

Suppliers
→ name, contact person, phone

Customers
→ name, phone, email

Sales
→ reference, customer, date, payment method

Purchases
→ reference, supplier, date, status

Stock
→ medicine, batch, expiry, stock status
```

---

# 57. Toast and Feedback Rule

Preserve the frozen toast behavior:

```text
Top-right
```

Use the existing semantic styling.

Success feedback should appear only after the backend operation actually succeeds.

Do not show a success toast before a database transaction has completed.

Validation and operation failures should use the approved error presentation.

## Feedback and Validation Contract

The frozen UI already defines how feedback looks. This contract defines how Laravel triggers it, so every module behaves the same way.

1. **Server-side validation is authoritative.** Use one Form Request class per create/update action. JavaScript validation in the frozen UI may remain for instant feedback, but it is never relied upon. Its rules must match the Form Request rules. If they differ, the Form Request wins and the difference is reported, not silently resolved.
2. **Submission method.** Forms use a standard POST (CSRF and method spoofing where needed), then a redirect (Post/Redirect/Get). No `fetch`/JSON form submission unless the current phase prompt explicitly approves it. POS (Phase L12) is expected to be decided separately.
3. **Success.** The controller redirects with a `toast` session flash (`type`, `message`, optional `title`) only after the operation and its database transaction have completed.
4. **Operation failure** (for example insufficient stock). Redirect back with an error `toast` flash and a plain-language message. Never show exception text, SQL or stack traces.
5. **Validation failure.** Use Laravel's standard redirect back with `$errors` and old input. Show each message under its field using the existing `is-invalid` and `invalid-feedback` styling, keep entered values with `old()`, and show one error toast: "Please correct the highlighted fields."
6. **One toast mechanism.** A single shared partial in the Blade shell (`partials/toast.blade.php`) reads the `toast` flash on page load and calls the existing frozen `showToast()`. Do not rewrite, duplicate or replace the toast JavaScript. No browser `alert()`, no second notification library, no inline popups.
7. **Modal forms.** When a modal form fails validation, the same modal (Add or Edit, for the same record) must reopen with its errors and old input. Build this once as a shared mechanism in the shell, never separately per module.
8. **Messages** are short, plain language and never reveal technical details.

---

# 58. Modal Rule

Use modals only where the frozen frontend already uses them or where the workflow is genuinely compact.

Appropriate examples:

- small category forms;
- small supplier forms;
- confirmation dialogs.

Avoid replacing complex workflows such as:

- POS;
- receiving;
- multi-item purchases;
- complex reports;

with oversized modals.

---

# 59. Print Rule

Preserve existing receipt print styling.

Receipt output must use the historical sale/receipt data.

Changing current:

- medicine price;
- organization branding;
- user branch;

must not change the historical transaction's core identity.

---

# 60. Branding Rule

Preserve approved organization branding behavior:

- pharmacy logo;
- favicon/tab image;
- login branding;
- sidebar branding;
- receipt branding;
- organization contact details;
- approved slogan/slogan placement where present.

Current branding is organization-level in the MVP.

---

# 61. Footer Rule

Preserve:

```text
Developed with love by BaCorn Tech
```

with the approved subtle heart Lucide icon.

Do not replace the footer with a generic Laravel footer.

---

# 62. Code Reuse Rule

Before creating new:

- Blade components;
- CSS;
- JavaScript;
- modals;
- tables;
- form patterns;
- buttons;
- badges;
- cards;
- toast logic;

inspect existing implementation first.

Preferred order:

```text
Reuse
→ Extend
→ Refactor
→ Create New
```

---

# 63. No Duplication Rule

Do not create multiple implementations of the same concept.

Avoid:

```text
medicine-table.blade.php
medicine-list-table.blade.php
medicines-grid-table.blade.php
medicine-custom-table.blade.php
```

when one reusable component or view pattern is appropriate.

The same applies to CSS and JavaScript.

---

# 64. Commenting Rule

Code should contain useful comments around non-obvious business rules.

Especially comment:

- FEFO allocation;
- stock locking;
- transaction boundaries;
- historical snapshot logic;
- branch isolation;
- organization isolation;
- prescription dispensing;
- unusual compatibility code during Blade migration.

Do not fill ordinary code with meaningless comments.

---

# 65. Logging Rule

Use appropriate Laravel logging for important failures and operational events.

Do not log:

- passwords;
- authentication secrets;
- unnecessary sensitive data.

Errors should be diagnosable without exposing sensitive information to users.

---

# 66. Error Handling Rule

User-facing errors should be understandable.

Do not expose:

- SQL errors;
- stack traces;
- raw exception dumps;
- internal file paths;

in production UI.

Development environments may log detailed diagnostics.

---

# 67. File Upload Rule

For:

- pharmacy logo;
- user profile images;
- other approved uploads;

validate:

- MIME/type;
- file size;
- extension;
- storage location;
- filename/path handling.

Do not trust the client-provided filename or content type.

Preserve the existing UI behavior for image previews and fallback images.

**As built for the logo (L19, plan D28):** stored on the private `BRANDING_DISK` (never a public disk) at `logos/<organization id>/<UploadedFile::hashName()>` (random name, extension guessed from the content); checked by content (`mimes`), file-name extension (`extensions`), size and dimensions; SVG and GIF refused; served only through the application's own `branding.logo` route, which serves only the organization's current file name (never `Storage::url()`); the old file deleted after the commit, the new file deleted when the save fails; no re-encoding (an L21 note). A later upload (the profile image, L21) follows the same pattern.

## CSV Import Contract

1. Only Medicine Categories, Medicines, Suppliers and Customers offer CSV import
   and a headers-only template download. Never import batches, stock, purchases,
   sales, prescriptions, users or branches.
2. Both controls follow the module's Add permission in ROLE_PERMISSION_MATRIX.md,
   enforced server-side.
3. Columns (required columns marked):
   - categories: name (required), description, status
   - medicines: name, generic_name, category_name, dosage_form, strength, unit,
     selling_price, reorder_level, description, status. Required: name,
     category_name, dosage_form, strength, unit, selling_price, reorder_level
   - suppliers: name (required), contact_person, phone, email, address, notes, status
   - customers: name (required), phone, email, address, notes
4. Files are UTF-8 CSV, at most 2 MB and 1,000 data rows. Accept a BOM, CRLF or LF,
   quoted commas and newlines, blank lines, and trimmed case-insensitive headers.
   Reject missing required columns, unsupported or duplicate headers and malformed
   files with a clear message.
5. Server validation is authoritative. Each row follows the same rules as the
   manual Add form, including duplicates against the organization's records and
   within the file. Import only creates records; it never edits existing ones.
6. category_name must resolve to an Active category in the user's organization.
   Never create a category during a medicine import.
7. Pharmacist medicine imports are always Active. Imported customers are Active.
   Cashier customer imports do not set notes.
8. organization_id comes from the authenticated user. These four record types are
   shared across branches.
9. Flow, with no fetch/JSON: upload (POST), redirect, reopen the import modal with
   a preview (row number, key fields, valid or error, reason, totals), then confirm
   (POST). The upload form submits automatically when a file is chosen, using a few
   lines of plain JavaScript, so no extra upload button is needed. Confirm
   re-validates every row on the server and never trusts preview data sent back by
   the browser.
10. Valid rows are saved in one database transaction; invalid rows are skipped and
    reported. The success toast appears only after the commit.
11. The uploaded file is stored through the configured private disk (Laravel's
    Storage facade), never under public/ and never at a hard-coded local path, and the
    session records it together with the user, organization and module. Confirm
    accepts only that recorded file. The file expires after 60 minutes. It is
    deleted after confirm or when the user uploads a replacement, and expired CSV
    files are deleted whenever a new one is uploaded. No scheduler, no new table
    and no new package without approval. Preview text is escaped.

---

# 68. Testing Rule

Laravel integration requires multiple testing layers.

## Unit Tests

Test isolated business logic such as:

- FEFO allocation;
- stock calculations;
- reference generation;
- validation helpers.

## Feature Tests

Test:

- authentication;
- authorization;
- branch isolation;
- organization isolation;
- CRUD;
- receiving;
- sales;
- prescriptions;
- reports;
- settings.

## Browser / Playwright Tests

Retain browser testing for:

- real user workflows;
- responsive behavior;
- navigation;
- modals;
- toasts;
- printing;
- role-specific UI;
- frontend/backend integration.

## Browser specs (`tests/e2e-laravel/`)

- Specs that create or change records run only through `scripts/e2e-isolated.ps1`, on `pharmacare_test`, never at the same time as Pest. The specs share one database and run in alphabetical order, so a spec must not depend on another spec's records unless it says so (for example, `purchases.spec.cjs` assumes no purchase exists yet).
- A spec that opens a modal and then types into it or closes it first waits until the modal is ready: use `openModal()` or `modalReady()` from `tests/e2e-laravel/helpers.cjs`. A modal is visible before its fade ends; until then a close is ignored, and the focus move can take the typing.
- Fix a flaky test at its cause. Never add `retries`, a longer timeout or `waitForTimeout`. Values a spec searches for are unique per call, so the spec still passes with `-RepeatEach`.
- `zz-audit-sweep.spec.cjs` runs last and must stay read-only: GET pages only (signing in is the only POST), never a submit, a data-changing click or a download. It reads each role's pages from the sidebar and the account menu, so a new page in the sidebar needs no change to the sweep. A page reached only from a page the sweep does not open must be added to the sweep's list.

---

# 69. Mandatory High-Risk Tests

At minimum, verify:

- cross-branch stock cannot be consumed;
- cross-organization data cannot be accessed;
- unauthorized roles cannot perform restricted actions;
- duplicate purchase receiving is blocked;
- expired stock cannot be sold;
- FEFO is correct;
- sale allocation can consume multiple batches;
- double sale submission does not double-decrement stock;
- receipt retains original branch;
- prescription creation does not reduce stock;
- dispensing reduces stock exactly once;
- user reassignment does not rewrite history;
- historical sale prices remain unchanged;
- insufficient stock cannot produce negative batch balances;
- a batch that expires between cart creation and checkout is excluded from allocation;
- a batch expiring today is still saleable, and one that expired yesterday is not;
- expired write-off creates an `EXPIRED` movement and reduces the batch balance exactly once;
- references are unique per organization and stay unique under concurrent creation.

---

# 70. Migration Verification Rule

After migrations are generated:

1. run migrations on a clean database;
2. verify foreign keys;
3. run the approved seeders (roles; and, in local/testing only, the setup and test-user seeders from §48);
4. inspect the seeded roles, organization, initial branch and test users, and confirm nothing else was seeded;
5. verify relationships;
6. run automated tests;
7. only then continue to higher-level workflows.

Never assume a migration is correct because it executes successfully.

---

# 71. Data Integrity Rule

A technically valid database is not enough.

The system must maintain business integrity.

Examples:

```text
sale_item_batches allocation total
=
sale_item quantity
```

```text
sum(batch.quantity_remaining)
=
current branch stock
```

where the relevant stock definition is applied.

```text
completed sale
→ receipt exists
→ stock movements exist
→ batch quantities are reduced
```

```text
received purchase
→ batches exist
→ stock movements exist
```

These relationships must be tested.

## The integrity audit (added in L20A, plan D29)

These relationships are checked in ONE place, `App\Support\IntegrityAudit`, which Pest, `php artisan pharmacare:audit` and `scripts/concurrency-check.php` all call. **A new writer (a service that inserts or updates business rows) or a new table with `organization_id` adds its facts to `IntegrityAudit` in the same phase:** the check, or the new foreign key in `IntegrityAudit::LINKS`, plus a test that breaks one row and expects exactly that problem. The audit only reads; it never fixes data.

---

# 72. Performance Rule

Do not prematurely optimize.

First establish:

- correctness;
- authorization;
- data integrity;
- clear relationships.

Then optimize obvious query issues.

Use:

- appropriate indexes;
- eager loading where appropriate;
- pagination;
- scoped queries;
- efficient aggregate queries.

Avoid loading an entire organization or branch dataset merely to display a paginated list.

---

# 73. Query Scope Rule

Where appropriate, use reusable query scopes or services for:

- organization ownership;
- branch ownership;
- active records;
- saleable batches;
- expiring batches;
- low-stock medicines.

However, scopes must not hide critical authorization logic in a way that makes it difficult to audit.

---

# 74. No Trust in Submitted Ownership Rule

The following should normally be derived or verified server-side:

```text
organization_id
branch_id
created_by
received_by
user_id
role_id
status transitions
```

A hidden HTML input is not a security boundary.

---

# 75. Existing Frontend Mock Logic Rule

Mock/localStorage logic may be removed gradually as backend functionality becomes available.

Do not delete functioning UI behavior before its Laravel replacement is ready.

Removing mock logic never means importing mock data. Prototype mock data is not carried into the backend (§48).

During migration:

```text
Working UI
+
Laravel endpoint/data source
=
Incremental replacement
```

Avoid breaking the entire frontend just to connect one module.

---

# 76. Migration Strategy Rule

Prefer incremental module migration.

Recommended conceptual sequence:

```text
Foundation
    ↓
Authentication
    ↓
Organization / Branch Context
    ↓
Blade Shell
    ↓
Master Data
    ↓
Procurement
    ↓
Inventory
    ↓
Sales / POS
    ↓
Prescriptions
    ↓
Reports
    ↓
Settings / Branding
    ↓
Final Browser Audit
```

Do not attempt the entire backend in one uncontrolled generation step.

---

# 77. Phase-Based AI Workflow Rule

For substantial implementation work, use explicit phases.

A phase should normally contain:

```text
Context Audit
→ Plan
→ Implementation
→ Tests
→ Browser/functional verification
→ Review
→ Sign-off
```

Do not allow an AI coding agent to make broad unrelated changes merely because it discovers them during implementation.

---

# 78. Change Boundary Rule

A task should modify only the files necessary for the approved phase.

If an agent discovers an unrelated issue:

1. record it;
2. avoid silently expanding scope;
3. finish the current approved work;
4. report the issue for a later phase.

---

# 79. No Backend-Driven UI Drift

Backend requirements must not be used as an excuse to introduce:

- generic CRUD pages;
- generic admin dashboards;
- different table layouts;
- different form patterns;
- new navigation;
- different color systems;
- different icon systems.

The backend serves the frozen product design.

---

# 80. Definition of Done — Backend Module

A module is not complete merely because its controller and migration exist.

A backend-integrated module should have:

- approved route;
- authorization;
- validation;
- model relationships;
- correct organization scope;
- correct branch scope;
- service/business logic where required;
- Blade integration;
- preserved UI;
- success feedback;
- error handling;
- relevant automated tests;
- browser verification where applicable.

---

# 81. Definition of Done — Transaction Workflow

A critical transaction is complete only when:

```text
UI
+
Validation
+
Authorization
+
Database Transaction
+
Business Rules
+
Historical Traceability
+
Tests
+
Browser Verification
```

are all verified.

This particularly applies to:

- receiving;
- POS checkout;
- dispensing;
- stock adjustment.

---

# 82. Git Safety Rule

Before major implementation phases:

- inspect Git status;
- commit stable work;
- use descriptive commit messages;
- avoid destructive resets;
- do not delete unrelated work;
- review diffs before committing.

Do not rewrite history or force-push without explicit authorization.

---

# 83. Environment Safety Rule

Never commit:

```text
.env
production credentials
API secrets
private keys
database passwords
```

Use `.env.example` for documented configuration names.

---

# 84. Dependency Rule

Do not add Laravel/PHP packages merely because they are convenient.

Before adding a dependency:

1. verify that Laravel/framework functionality does not already solve the problem;
2. verify that the package is necessary;
3. check compatibility with Laravel 13;
4. consider maintenance implications;
5. document the reason.

---

# 85. Documentation Update Rule

If implementation introduces an approved architectural change, update the relevant source-of-truth documentation.

Do not allow code and documentation to diverge.

If implementation reveals a genuine documentation conflict, stop before encoding a contradictory design into migrations or services.

---

# 86. Implementation Summary Rule

At the end of each meaningful phase, report:

```text
1. What changed
2. Files changed
3. Business rules implemented
4. Tests run
5. Browser checks performed
6. Known issues
7. Documentation assumptions
8. Recommended next phase
```

Do not claim tests or browser verification that were not actually performed.

---

# 87. Forbidden Shortcuts

Never:

- disable authorization to make a feature work;
- trust hidden form fields for ownership;
- bypass branch filtering;
- bypass organization filtering;
- decrement stock directly without a controlled workflow;
- create sale records without stock validation;
- mark a purchase received without creating appropriate inventory effects;
- allow expired stock into normal POS saleability;
- hardcode production credentials;
- silently modify the frozen UI;
- invent unapproved features;
- delete historical records to simplify implementation;
- use JavaScript-only security;
- hide database errors by ignoring failed operations.

---

# 88. Final Architecture Contract

The approved core architecture is:

```text
Organization
    ↓
Branch
    ↓
Users + Operations
```

Inventory:

```text
Medicine
    ↓
Medicine Batch
    ↓
Stock Movement
```

Procurement:

```text
Supplier
    ↓
Purchase
    ↓
Purchase Item
    ↓
Medicine Batch
    ↓
Stock Movement
```

Sales:

```text
Customer (optional)
    ↓
Sale
    ↓
Sale Item
    ↓
Sale Item Batch Allocation
    ↓
Medicine Batch
    ↓
Stock Movement
    ↓
Receipt
```

Prescription:

```text
Prescription
    ↓
Prescription Item
    ↓
Optional Dispensing
    ↓
Approved Sales / Inventory Engine
    ↓
FEFO
    ↓
Stock Reduction
```

---

# 89. Current Frozen Decisions

The following are considered frozen for the current Laravel integration unless project documentation is formally changed:

1. Laravel 13 is the backend framework.
2. The existing frontend UI/UX is frozen.
3. Bootstrap 5 remains part of the frontend.
4. Lucide remains the approved icon system.
5. The pilot organization is JOCINA Pharmacy.
6. The pilot starts with one initial branch, Main Branch. Additional branches are not seeded.
7. Organizations are part of the database now.
8. Branches are part of the database now.
9. Organization isolation is required.
10. Branch isolation is required.
11. Administrator may switch branches.
12. Pharmacist and Cashier are branch-restricted.
13. Medicine and Medicine Batch are separate entities.
14. FEFO is required.
15. `sale_item_batches` is required.
16. Expired stock is not normally saleable.
17. Stock is controlled through approved workflows.
18. Stock movements provide historical traceability.
19. Completed transactions remain historically available.
20. Prescription creation alone does not reduce stock.
21. Dispensing must use the approved sales/inventory engine.
22. Critical workflows use database transactions.
23. Sale checkout requires concurrency protection.
24. Server-side authorization is mandatory.
25. Organization and branch ownership are server-controlled.
26. Subscription/billing functionality is deferred.
27. Platform Administrator functionality is deferred.
28. Inter-branch stock transfers are deferred.
29. The pilot is for validation, not for introducing client-specific architectural hacks.
30. Discounts and refunds are not part of the MVP; `sales.status` is Completed / Cancelled.
31. Batch expiry and depleted state are derived, never stored.
32. Business references are unique per organization and generated server-side.
33. The application timezone is `Africa/Kampala`.
34. The application starts clean: the prototype's mock data is never imported, and only the seeding allowed by §48 is permitted.
35. Feedback and validation follow the §57 contract: Form Requests are authoritative, forms POST then redirect, and toasts are triggered from a `toast` session flash through the existing `showToast()`.
36. CSV import is limited to the four shared master-data modules and follows the
    CSV Import Contract in section 67.
37. Hosting is Laravel Cloud and the database is MySQL 8.4 LTS (Laravel's `mysql`
    connection) for development, testing and production, with local databases
    `pharmacare` and `pharmacare_test`. SQLite and MariaDB are not used. Laravel
    Cloud's filesystem is not persistent and not shared between replicas, so
    `SESSION_DRIVER=database` and `CACHE_STORE=database` in every non-test
    environment; the framework tables `sessions`, `cache` and `cache_locks` are
    infrastructure, not business tables, and do not change the 19 approved tables;
    uploaded files (including temporary CSV files) go only through the `Storage`
    facade and a configured disk; the queue stays `sync` (no jobs table);
    `password_reset_tokens` is not created. Organization and branch scoping uses
    explicit Eloquent query scopes plus policies, never hidden global scopes.

---

# 90. Final Pre-Implementation Checklist

Before beginning a new Laravel phase, confirm:

### Documentation

- [ ] Relevant source-of-truth documents have been read.
- [ ] `DATABASE_DESIGN.md` is the current synchronized version.
- [ ] No known architectural conflict is being ignored.

### Architecture

- [ ] Organization scope is understood.
- [ ] Branch scope is understood.
- [ ] Role permissions are understood.
- [ ] Historical data rules are understood.
- [ ] Deferred scope is understood.

### UI

- [ ] Existing frontend has been inspected.
- [ ] Shared layout/components have been identified.
- [ ] UI/UX changes are not being introduced unnecessarily.

### Backend

- [ ] Authorization is server-side.
- [ ] Validation is server-side.
- [ ] Organization ownership is server-side.
- [ ] Branch ownership is server-side.
- [ ] Business workflows are placed in appropriate services.
- [ ] Transactions are used where required.

### Testing

- [ ] Relevant automated tests exist or are planned.
- [ ] High-risk branch/inventory cases are covered.
- [ ] Browser verification is planned where applicable.

---

# 91. Governing Principle

The central implementation principle is:

> **Build the Laravel backend to faithfully operationalize the approved Pharmacy Management System — do not redesign the product while integrating the backend.**

The agent should prefer:

```text
Correctness
→ Security
→ Data Integrity
→ Authorization
→ Historical Traceability
→ UI Preservation
→ Maintainability
→ Performance
```

over shortcuts that merely make a workflow appear to work.

The frozen frontend, approved documentation, and Laravel integration plan together define the product that is being implemented.

**Status: Ready for phased Laravel backend integration.**
