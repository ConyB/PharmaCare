# DATABASE_DESIGN.md
## Pharmacy Management System

**Document Type:** Database Design Specification  
**Project:** Pharmacy Management System  
**Product / Pilot Organization:** JOCINA Pharmacy  
**Primary Market:** Uganda  
**Planned Backend:** Laravel 13  
**Frontend Status:** HTML/CSS/JavaScript UI/UX officially frozen after Phase 18  
**Database Direction:** Relational Database  
**Architecture:** SaaS-ready single-organization pilot with multiple physical branches  
**Supported MVP Roles:** Administrator, Pharmacist, Cashier  

**Parent / Related Documents:**
- `PRODUCT_VISION.md`
- `MVP_SCOPE.md`
- `ROLE_PERMISSION_MATRIX.md`
- `INFORMATION_ARCHITECTURE.md`
- `SRS.md`
- `UI_UX_SYSTEM.md`
- `SAAS_EVOLUTION_PLAN.md`
- `PILOT_EVALUATION_PLAN.md`
- `LARAVEL_BACKEND_INTEGRATION_PLAN.md`
- `AGENTS.md`

---

# 1. Document Purpose

This document defines the authoritative logical database design for the Pharmacy Management System MVP and the Laravel 13 backend integration.

It translates the approved product, requirements, branch architecture, permissions, and frozen frontend workflows into a relational data model that will guide:

- Laravel migrations;
- Eloquent models;
- foreign-key relationships;
- validation;
- authorization-aware queries;
- service-layer workflows;
- reporting;
- seeders;
- backend integration;
- automated testing.

This document is the **source of truth for persistent application data**.

No Laravel migration should be created without checking this document.

Where an older document conflicts with this version, the newer approved architecture in this document and `LARAVEL_BACKEND_INTEGRATION_PLAN.md` takes precedence.

---

# 2. Approved Architecture

The current production/pilot architecture is:

```text
ONE ORGANIZATION
       ↓
MULTIPLE BRANCHES
       ↓
USERS + BRANCH OPERATIONS
```

Current pilot:

```text
JOCINA Pharmacy
└── Main Branch
```

Further branches are added later and are never seeded.

The application is being built in **SaaS-ready single-organization mode**.

This means:

- only JOCINA Pharmacy exists during the pilot;
- the database nevertheless understands organization ownership from the beginning;
- unrelated pharmacy organizations are deferred;
- subscription/billing functionality is deferred;
- Platform Administrator functionality is deferred;
- the data model must not require a later destructive rewrite when additional organizations are introduced.

---

# 3. Ownership Hierarchy

The long-term ownership hierarchy is:

```text
Platform
   ↓
Organization
   ↓
Branch
   ↓
Users + Transactions
```

The pilot contains one organization:

```text
Organization
└── JOCINA Pharmacy
    └── Main Branch
```

## 3.1 Organization-owned data

The following records belong to an organization:

- users;
- branches;
- medicine categories;
- medicines;
- suppliers;
- customers;
- system settings;
- purchases;
- medicine batches;
- stock movements;
- prescriptions;
- sales;
- receipts.

## 3.2 Branch-owned operational data

The following operational records must also identify their branch:

- purchases;
- medicine batches;
- stock movements;
- prescriptions;
- sales;
- receipts.

Purchase items, sale items, prescription items and similar child records resolve branch ownership through their parent transaction and therefore do not require a redundant `branch_id` unless a later approved requirement demonstrates a genuine need.

## 3.3 Organization and branch authority

Normal tenant ownership must be resolved server-side.

The application must prefer:

```php
auth()->user()->organization_id
```

over trusting an arbitrary submitted `organization_id`.

Branch access must also be verified server-side against:

```text
current organization
+
current user's branch permissions
```

---

# 4. Database Design Goals

The database should:

- preserve data integrity;
- support organization isolation;
- support branch isolation;
- support medicine batch tracking;
- support expiry tracking by batch;
- support purchase-to-stock traceability;
- support sale-to-stock traceability;
- preserve historical transactions;
- minimize duplicated data;
- support practical reporting;
- remain understandable and maintainable;
- avoid unnecessary enterprise complexity;
- support Laravel 13;
- remain ready for later SaaS expansion;
- prevent cross-branch stock leakage;
- support FEFO inventory allocation;
- support transaction-safe receiving and checkout.

---

# 5. Core Database Principles

## 5.1 Stable Primary Keys

Major tables should use stable internal primary keys.

Recommended Laravel direction:

```text
BIGINT UNSIGNED
Laravel id()
```

## 5.2 Foreign-Key Integrity

Relationships should use foreign keys where appropriate.

Historical business records must not be silently broken by deletion of referenced records.

## 5.3 Historical Transactions Must Be Preserved

Completed records such as:

- purchases;
- purchase items;
- sales;
- sale items;
- sale-item batch allocations;
- receipts;
- stock movements;
- prescriptions;

must remain available for historical reporting and audit.

## 5.4 Deactivation Preferred Over Destructive Deletion

For entities such as:

- users;
- medicines;
- suppliers;
- customers;
- categories;
- branches;

deactivation should normally be preferred when historical records exist.

## 5.5 Batch-Level Inventory

Expiry, purchase cost and received quantity belong to medicine batches rather than the medicine master.

A medicine must not contain one universal:

- batch number;
- expiry date;
- purchase cost;
- current stock quantity.

## 5.6 Controlled Stock

Stock must be changed only through approved inventory workflows.

There must be no free-edit current-stock field.

---

# 6. Approved Core Tables

The approved MVP/Laravel database consists of:

### Organization and administration
1. `organizations`
2. `branches`
3. `roles`
4. `users`

### Inventory master data
5. `medicine_categories`
6. `medicines`

### Procurement
7. `suppliers`
8. `purchases`
9. `purchase_items`
10. `medicine_batches`

### Inventory ledger
11. `stock_movements`

### Customers and prescriptions
12. `customers`
13. `prescriptions`
14. `prescription_items`

### Sales
15. `sales`
16. `sale_items`
17. `sale_item_batches`
18. `receipts`

### Configuration
19. `system_settings`

Future SaaS tables such as subscriptions are **not part of the current implementation**.

### Framework infrastructure tables (not counted)

Laravel Cloud's filesystem is not persistent and is not shared between replicas, so sessions and cache use the database. The framework tables `sessions`, `cache` and `cache_locks` are created by L1. They are Laravel infrastructure, not business tables, hold no business data and do not change the list of 19 approved tables. `password_reset_tokens` is not created (password reset email delivery is outside the MVP) and there is no `jobs` table (the queue stays `sync`). The default `migrations` table is also framework-owned.

---

# 7. High-Level Relationship Map

```text
organizations
├── branches
├── users
├── medicine_categories
├── medicines
├── suppliers
├── customers
├── system_settings
├── purchases
│    └── purchase_items
│         └── medicine_batches
│              └── stock_movements
├── prescriptions
│    └── prescription_items
│         └── medicines
├── sales
│    ├── sale_items
│    │    └── sale_item_batches
│    │         └── medicine_batches
│    └── receipts
└── stock_movements
```

Operational ownership:

```text
Organization
   ↓
Branch
   ↓
Purchase → Purchase Items → Batches → Stock Movements
   ↓
Sale → Sale Items → Sale Item Batches → Stock Movements
   ↓
Receipt
```

---

# 8. Naming Conventions

Recommended conventions:

- table names: plural `snake_case`;
- column names: `snake_case`;
- foreign keys: singular entity + `_id`;
- timestamps: `created_at`, `updated_at`;
- monetary values: fixed decimal types;
- quantities: unsigned integer types;
- status fields: controlled values;
- organization ownership: `organization_id`;
- branch ownership: `branch_id`.

Examples:

```text
organization_id
branch_id
role_id
medicine_category_id
supplier_id
purchase_id
purchase_item_id
medicine_id
medicine_batch_id
sale_id
sale_item_id
customer_id
prescription_id
user_id
```

---

# 9. Table: organizations

## Purpose

Represents a pharmacy organization/tenant.

Only one organization is active during the pilot:

```text
JOCINA Pharmacy
```

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| name | VARCHAR(180) | No | | Organization name |
| slug | VARCHAR(180) | No | UNIQUE | Stable URL/system identifier |
| status | VARCHAR(20) | No | INDEX | Active / Inactive |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- The pilot has exactly one organization. It is created by the local setup seeder (§53) or the production setup step, never from prototype data.
- Branches must belong to an organization.
- Organization ownership must be enforced server-side.
- Subscription fields are not required in the initial migration.

---

# 10. Table: branches

## Purpose

Stores physical pharmacy branches belonging to an organization.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| name | VARCHAR(150) | No | | Branch name |
| code | VARCHAR(50) | No | | Branch code |
| phone | VARCHAR(30) | Yes | | Branch phone |
| email | VARCHAR(150) | Yes | | Branch email |
| address | TEXT | Yes | | Physical address |
| status | VARCHAR(20) | No | INDEX | Active / Inactive |
| is_main | BOOLEAN | No | | Main branch designation |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- A branch belongs to exactly one organization.
- Branch code should be unique within an organization.
- An inactive branch cannot be selected as an operational branch context.
- The organization must retain at least one valid operational branch.
- There must never be a fake branch called `All Branches`.
- `All Branches` is only a reporting/filter scope.

---

# 11. Table: roles

## Purpose

Stores approved application roles.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| name | VARCHAR(50) | No | UNIQUE | Administrator, Pharmacist, Cashier |
| code | VARCHAR(30) | No | UNIQUE | ADMIN, PHARMACIST, CASHIER |
| description | VARCHAR(255) | Yes | | Description |
| is_active | BOOLEAN | No | | Default true |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Seed Values

```text
Administrator
Pharmacist
Cashier
```

No additional role should be introduced without updating `ROLE_PERMISSION_MATRIX.md`.

---

# 12. Table: users

## Purpose

Stores authenticated application users.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | User's organization |
| branch_id | BIGINT UNSIGNED | Yes | FK | Assigned branch; Administrator may be organization-wide |
| role_id | BIGINT UNSIGNED | No | FK | Approved role |
| name | VARCHAR(150) | No | | Full name |
| email | VARCHAR(150) | No | UNIQUE | Login/contact email |
| phone | VARCHAR(30) | Yes | | Contact number |
| username | VARCHAR(100) | Yes | UNIQUE | Optional login identifier |
| password | VARCHAR(255) | No | | Hashed by Laravel |
| profile_image | VARCHAR(255) | Yes | | Stored path/filename |
| status | VARCHAR(20) | No | | Active / Inactive |
| last_login_at | TIMESTAMP | Yes | | Optional |
| remember_token | VARCHAR(100) | Yes | | Laravel authentication |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- Every user belongs to one organization.
- Pharmacists and Cashiers have one assigned operational branch.
- Administrators may operate across branches within their organization.
- `branch_id` must never contain an artificial `all` value.
- Inactive users must not authenticate.
- Users with history should normally be deactivated rather than deleted.
- Users must not change their own role through profile editing.
- Branch reassignment affects future scope only.
- Historical transactions must remain unchanged.
- `email` and `username` are unique across the whole table, not per organization; the column collation ignores case and accents.
- An Administrator is saved with `branch_id` NULL; a Pharmacist or Cashier has one active branch (checked under a lock, plan D15).
- Every foreign key from a later table to `users` is restrictive: a user is deactivated, never deleted.
- `remember_token` is cycled when a user is deactivated or an Administrator resets their password.

---

# 13. Table: medicine_categories

## Purpose

Organizes medicines into practical categories.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| name | VARCHAR(120) | No | | Category name |
| description | TEXT | Yes | | Optional |
| status | VARCHAR(20) | No | INDEX | Active / Inactive |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- Category names should be unique within an organization.
- Categories referenced historically should not be destructively deleted.

---

# 14. Table: medicines

## Purpose

Stores the organization-wide medicine master catalog.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| medicine_category_id | BIGINT UNSIGNED | No | FK | Category |
| name | VARCHAR(180) | No | INDEX | Brand/product name |
| generic_name | VARCHAR(180) | Yes | INDEX | Generic name |
| dosage_form | VARCHAR(80) | Yes | | Tablet, Syrup, Capsule, etc. |
| strength | VARCHAR(80) | Yes | | e.g. 500mg |
| unit | VARCHAR(50) | No | | Tablet, Bottle, Pack, etc. |
| selling_price | DECIMAL(15,2) | No | | Current selling price |
| reorder_level | INT UNSIGNED | No | | Low-stock threshold |
| description | TEXT | Yes | | Additional information |
| status | VARCHAR(20) | No | INDEX | Active / Inactive |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Important Rules

Do not store directly on `medicines`:

- batch number;
- expiry date;
- purchase cost;
- current stock quantity;
- quantity received.

These belong to inventory/transaction records.

Medicine master data is organization-owned and shared across the organization's branches.

---

# 15. Table: suppliers

## Purpose

Stores organization-wide supplier information.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| name | VARCHAR(180) | No | INDEX | Supplier/business name |
| contact_person | VARCHAR(150) | Yes | | Contact |
| phone | VARCHAR(30) | Yes | | Phone |
| email | VARCHAR(150) | Yes | | Email |
| address | TEXT | Yes | | Address |
| notes | TEXT | Yes | | Notes |
| status | VARCHAR(20) | No | INDEX | Active / Inactive |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

Historical supplier relationships must remain available.

---

# 16. Table: purchases

## Purpose

Stores purchase transaction headers.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| branch_id | BIGINT UNSIGNED | No | FK | Branch where purchase belongs |
| supplier_id | BIGINT UNSIGNED | No | FK | Supplier |
| created_by | BIGINT UNSIGNED | No | FK | User who created purchase |
| received_by | BIGINT UNSIGNED | Yes | FK | User who received purchase |
| purchase_reference | VARCHAR(80) | No | UNIQUE with organization_id | System reference |
| supplier_invoice_number | VARCHAR(100) | Yes | INDEX | Supplier reference |
| purchase_date | DATE | No | INDEX | Purchase date |
| status | VARCHAR(30) | No | INDEX | Draft / Received / Cancelled |
| subtotal | DECIMAL(15,2) | No | | Calculated |
| total_amount | DECIMAL(15,2) | No | | Final total |
| notes | TEXT | Yes | | Notes |
| received_at | TIMESTAMP | Yes | | Receiving time |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- Purchase branch is fixed at creation.
- Changing the active branch must not redirect an existing purchase.
- Draft purchases may be edited.
- Received purchases must not be freely edited.
- Cancelled purchases must not create stock.
- Purchase references must be unique within the organization.
- Receiving creates the authoritative medicine batches and stock movements.
- Built in L9: `received_by` and `received_at` stay empty until the purchase is received (L10 sets both, with the status Received, in the receiving transaction; a Received purchase is never edited, cancelled or received again). Only a Draft is edited or cancelled; cancelling changes `status` to Cancelled and nothing else (there is no cancelled-by or cancelled-at column). `subtotal` and `total_amount` are equal (no tax, discount or other charge) and are calculated by the server in exact cents. A purchase is never deleted (restrictive foreign keys).

---

# 17. Table: purchase_items

## Purpose

Stores individual medicine lines belonging to a purchase.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| purchase_id | BIGINT UNSIGNED | No | FK | Parent purchase |
| medicine_id | BIGINT UNSIGNED | No | FK | Purchased medicine |
| quantity_ordered | INT UNSIGNED | No | | Ordered quantity |
| quantity_received | INT UNSIGNED | No | | Received quantity |
| unit_cost | DECIMAL(15,2) | No | | Purchase unit cost |
| line_total | DECIMAL(15,2) | No | | Quantity × cost |
| batch_number | VARCHAR(100) | Yes | | Initial batch information where applicable |
| manufacture_date | DATE | Yes | | Optional |
| expiry_date | DATE | Yes | INDEX | Expiry where applicable |
| notes | TEXT | Yes | | Notes |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

Branch and organization ownership resolve through `purchase_id`.

The backend must support multi-batch receiving where a purchase item is received from multiple batches.

Built in L9: `quantity_received` is 0 (the column default); the purchase form does not capture batch information. **Decided in L10 (plan D17):** receiving sets `quantity_received` (the sum of the item's batch rows, which must equal `quantity_ordered`). `batch_number`, `manufacture_date` and `expiry_date` **stay NULL**: one item can arrive in several batches, and `medicine_batches` is the only place batch facts live (the item reaches its batches through `medicine_batches.purchase_item_id`). The columns are kept as designed and never written. `unit_cost` and `line_total` are snapshots. Editing a Draft replaces ALL its items (new ids) in the same transaction as the header; a Received purchase's items are never replaced. No unique `(purchase_id, medicine_id)` index: validation stops a duplicate medicine.

---

# 18. Table: medicine_batches

## Purpose

Stores actual medicine stock batches received into a branch.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| branch_id | BIGINT UNSIGNED | No | FK | Stock branch |
| medicine_id | BIGINT UNSIGNED | No | FK | Medicine |
| purchase_item_id | BIGINT UNSIGNED | Yes | FK | Source purchase item |
| supplier_id | BIGINT UNSIGNED | Yes | FK | Source supplier |
| batch_number | VARCHAR(100) | No | INDEX | Manufacturer/supplier batch |
| quantity_received | INT UNSIGNED | No | | Original quantity |
| quantity_remaining | INT UNSIGNED | No | INDEX | Current balance |
| purchase_cost | DECIMAL(15,2) | No | | Unit cost |
| manufacture_date | DATE | Yes | | Optional |
| expiry_date | DATE | No | INDEX | Batch expiry |
| received_date | DATE | No | INDEX | Inventory entry date |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- A batch belongs to one medicine and one branch.
- A batch belongs to one organization.
- `quantity_remaining` must never become negative.
- Expired stock must not be sold normally.
- Depleted batches remain historically available.
- Batch state is **derived, never stored**: a batch is depleted when `quantity_remaining = 0` and expired when `expiry_date < today` (see section 30). The MVP has no stored batch `status` column; a blocked/quarantined state may be added later only through a formally approved change.
- Expired stock remains physical stock until it is written off through an approved adjustment that creates an `EXPIRED` stock movement.
- Batch quantity changes only through controlled inventory workflows.
- Branch ownership must never change because a user changes active branch.
- Built in L10 (plan D17): receiving creates one row per batch row of the Receive Stock form, with organization, branch and `supplier_id` from the purchase, `purchase_item_id` and `medicine_id` from the item, `quantity_received` = `quantity_remaining`, `purchase_cost` = the item's `unit_cost` snapshot and `received_date` = the receiving date in Africa/Kampala. Every foreign key is restrictive. Indexes: `(organization_id, branch_id, medicine_id, expiry_date)` (Medicine Details; later stock and FEFO) and `(organization_id, medicine_id, batch_number)` (the lot check), plus the foreign-key indexes; single-column indexes on `quantity_remaining`, `expiry_date` and `received_date` are added when a query needs them. **No unique index** (see section 47). L10 never reduces `quantity_remaining` (unsigned, so it can never be negative).
- Built in L11B (plan D19): Record Opening Stock creates a batch with `purchase_item_id` and `supplier_id` NULL, organization and branch from the active branch, `quantity_received` = `quantity_remaining` = the quantity, `purchase_cost` = the unit cost (greater than 0, exact through `Money`), the typed dates (receiving's rules and the lot rule) and `received_date` = today in Africa/Kampala. Adjustment In, Adjustment Out, Expired and Damaged change `quantity_remaining` by exactly the movement's quantity, never below 0 and (Adjustment In) never above `quantity_received`; `quantity_received` never changes. No batch's number, expiry date or cost can be corrected afterwards (open item in ROADMAP.md).

---

# 19. Inventory Calculation Strategy

The approved model uses a controlled hybrid strategy.

## Batch Balance

```text
medicine_batches.quantity_remaining
```

is the authoritative current balance for each batch.

## Medicine Stock

Current stock for a medicine within a branch is:

```text
SUM(quantity_remaining)
for valid batches
where organization_id = current organization
and branch_id = current branch
```

Expired stock may physically exist but must not count as normal saleable stock.

Built in L11A (plan D18): `App\Support\CurrentStock` computes it for the active branch in SQL (never stored, never cached): saleable stock is the sum of `quantity_remaining` of the batches with `expiry_date >= today` (Africa/Kampala, read once per request and bound as a value); physical stock includes the expired batches. The displayed figure does not look at the medicine's own status (as the frozen screens): an Inactive medicine can show saleable units while each of its batches shows "Not Saleable" (section 31), the Active-only stock cards leave it out, and the POS refuses it.

## Stock Movement Ledger

Every meaningful increase or decrease is also recorded in `stock_movements`.

This provides:

```text
Current operational balance
+
Historical traceability
```

---

# 20. Table: stock_movements

## Purpose

Stores the immutable inventory movement ledger.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| branch_id | BIGINT UNSIGNED | No | FK | Movement branch |
| medicine_id | BIGINT UNSIGNED | No | FK | Affected medicine |
| medicine_batch_id | BIGINT UNSIGNED | Yes | FK | Affected batch |
| user_id | BIGINT UNSIGNED | Yes | FK | Responsible user |
| movement_type | VARCHAR(40) | No | INDEX | Controlled movement type |
| direction | VARCHAR(10) | No | | IN / OUT |
| quantity | INT UNSIGNED | No | | Absolute quantity |
| reference_type | VARCHAR(50) | Yes | INDEX | Purchase, Sale, Adjustment, etc. |
| reference_id | BIGINT UNSIGNED | Yes | INDEX | Related record |
| reference_number | VARCHAR(100) | Yes | INDEX | Human-readable reference |
| notes | TEXT | Yes | | Context |
| occurred_at | TIMESTAMP | No | INDEX | Business event time |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Movement Types

Approved operational types include:

```text
PURCHASE_RECEIPT
SALE
SALE_CANCELLED
ADJUSTMENT_IN
ADJUSTMENT_OUT
EXPIRED
DAMAGED
```

Only approved workflows may create these movements. `SALE_CANCELLED` was added by L12B (plan D21).

`RETURN_IN` and `RETURN_OUT` are deferred together with sales and purchase returns and are not part of the MVP.

## Rules

- Movement quantity must be greater than zero.
- Movement records should not be freely edited or deleted.
- Movement branch must equal the source transaction/batch branch.
- Organization scope must always match the source transaction.
- Opening stock should use an approved `ADJUSTMENT_IN` workflow (reason: Opening Stock).
- `EXPIRED` and `DAMAGED` are write-off movements with direction `OUT`. They are created only by the approved stock-adjustment workflow and reduce `medicine_batches.quantity_remaining` in the same transaction.
- Built in L10 (plan D17): receiving writes one `PURCHASE_RECEIPT` / `IN` movement per batch, with the batch, the acting user, the purchase's branch and organization, `reference_type` = `Purchase`, `reference_id` = the purchase id, `reference_number` = the purchase reference, the note "Stock received through controlled purchase receiving." and `occurred_at` = the receiving time. `movement_type` and `direction` are PHP enums; the type enum has only the cases a built workflow writes (each later workflow adds its own). The model refuses Eloquent updates and deletes. ~~Only the foreign-key indexes exist; the ledger indexes come with the L11 ledger queries.~~
- Built in L11A (plan D18): the read-only Stock Movements ledger. A new migration adds `stock_movements_ledger_index (organization_id, branch_id, occurred_at)` (page order, date presets, From/To, search) and `stock_movements_type_index (organization_id, branch_id, movement_type)` (the type options and filter). ~~There is no `reference_number` index: the ledger searches it with `LIKE '%…%'`; L11B adds `(organization_id, reference_number)` with its `ADJ-` sequence query if that query needs it.~~ (L11B added it; see section 46.) No code updates or deletes a movement, not even through the query builder (a test scans `app/`). L11B adds `ADJUSTMENT_IN`, `ADJUSTMENT_OUT`, `EXPIRED` and `DAMAGED` (plan D18: Administrator only; Opening Stock is an `ADJUSTMENT_IN` with the reason "Opening Stock" that creates a batch with `purchase_item_id` and `supplier_id` NULL; references `ADJ-YYYY-NNNNNN`, `reference_type` = `Adjustment`; reason and note in `notes`).
- Built in L11B (plan D19, `App\Services\StockAdjustmentService`): `MovementType` has `ADJUSTMENT_IN` (IN), `ADJUSTMENT_OUT` (OUT), `EXPIRED` (OUT) and `DAMAGED` (OUT) with the frozen labels ("Adjustment In", "Adjustment Out", "Expired Stock", "Damaged Stock") and badges (adjustments warning, write-offs neutral); each type has one direction, never read from a request. Every adjustment action writes exactly ONE movement: the batch, its medicine, branch and organization, the acting Administrator, the quantity, `reference_type` = `Adjustment`, `reference_id` NULL, `reference_number` = its own `ADJ-` number (section 41), `occurred_at` = now, and `notes`:
  - `ADJUSTMENT_IN` / `ADJUSTMENT_OUT`: `"<Reason>: <note>"`, the reason being `Count Correction` or `Other`; Record Opening Stock: `"Opening Stock"` or `"Opening Stock: <note>"`
  - `EXPIRED`: the note, or `"Expired stock written off."` when none was typed; `DAMAGED`: the note (required)
  - **The `"<Reason>: "` prefix of `ADJUSTMENT_IN` / `ADJUSTMENT_OUT` notes (and the `"Opening Stock"` prefix) is written ONLY by `App\Support\StockAdjustmentFieldRules::notesFor()` / `openingStockNotes()` and is a contract the L17 reports rely on to read the reason back (there is no reason column). Never change it without updating L17.**
- **Outdated since L11B:** the L11A statement that nothing takes a locking read on `stock_movements` (ROADMAP.md L11A, plan D18 item 11, and the L11A ledger-index migration comment, which is left as written). The ADJ guard reads the new number FOR SHARE through `(organization_id, reference_number)`. It cannot block anyone: every writer of `stock_movements` (receiving, adjustments, later sales) locks the organization row before inserting, and an adjustment holds that row FOR UPDATE.
- Built in L12 (plan D20, `App\Services\SaleCheckoutService`): `MovementType::Sale` (`SALE`, direction OUT, label "Sale", the frozen `info` badge). A checkout writes ONE movement per batch it took (a line taken from two batches writes two): the batch, its medicine, the sale's branch and organization, the selling user, the allocated quantity, `reference_type` = `Sale`, `reference_id` = the sale's id, `reference_number` = its `SAL-` number (shared by the sale's movements, so not unique; the sale's own unique index keeps the number unique), the note "Stock issued through FEFO POS sale." and `occurred_at` = the sale time. Reconciliation per batch (L20): received or Opening Stock + Adjustment In - Adjustment Out - Expired - Damaged - Sale = `quantity_remaining`.
- Built in L12B (plan D21, `App\Services\SaleCancellationService`): `MovementType::SaleCancelled` (`SALE_CANCELLED`, direction IN, label "Sale Cancelled", the frozen `neutral` badge; not a return: `RETURN_IN` stays deferred). A sale cancellation writes ONE movement per `sale_item_batches` row of the sale: the batch, its medicine, the sale's branch and organization, the cancelling Administrator as `user_id`, the allocated quantity, `reference_type` = `Sale`, `reference_id` = the sale's id, `reference_number` = the SAME `SAL-` number (no new number sequence, no new reference type), the note "Stock returned by sale cancellation." and `occurred_at` = the cancellation time; each batch's `quantity_remaining` goes up by exactly its allocation in the same transaction, never above `quantity_received` (otherwise the whole cancellation is refused). Searching the SAL- number in the ledger shows the sale and its reversal together. **Reconciliation per batch (L20), since L12B:** received or Opening Stock + Adjustment In + Sale Cancelled - Adjustment Out - Expired - Damaged - Sale = `quantity_remaining`. A Cancelled sale has exactly one `SALE_CANCELLED` movement per allocation, with the same quantities, and a voided receipt; a Completed sale has none.

---

# 21. Table: customers

## Purpose

Stores organization-wide customer records.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| name | VARCHAR(150) | No | INDEX | Customer name |
| phone | VARCHAR(30) | Yes | INDEX | Phone |
| email | VARCHAR(150) | Yes | | Email |
| address | TEXT | Yes | | Address |
| notes | TEXT | Yes | | Notes |
| status | VARCHAR(20) | No | INDEX | Active / Inactive |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

A walk-in sale uses:

```text
customer_id = NULL
```

Do not create a fake global Walk-in Customer row unless separately approved.

---

# 22. Table: prescriptions

## Purpose

Stores pharmacy-facing prescription headers.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| branch_id | BIGINT UNSIGNED | No | FK | Prescription branch |
| customer_id | BIGINT UNSIGNED | Yes | FK | Optional customer |
| created_by | BIGINT UNSIGNED | No | FK | Recording user |
| prescription_reference | VARCHAR(80) | No | UNIQUE with organization_id | System reference |
| prescriber_name | VARCHAR(150) | No | | Prescriber |
| prescription_date | DATE | No | INDEX | Prescription date |
| status | VARCHAR(30) | No | INDEX | Pending / Processing / Dispensed / Cancelled |
| notes | TEXT | Yes | | Notes |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- Prescription branch is fixed at creation.
- Recording a prescription does not reduce stock.
- Dispensing must use the approved sales/inventory engine.
- Final dispensed records must not be casually deleted.
- Prescription reference must be unique within the organization.
- Built in L14 (plan D23): every column above, with restrictive foreign keys to organizations, branches, customers (nullable: a walk-in / unlinked prescription) and users (`created_by`). Indexes: the unique `prescriptions_reference_unique (organization_id, prescription_reference)`, `prescriptions_list_index (organization_id, branch_id, prescription_date)` (the list, newest date first) and `prescriptions_customer_index (customer_id, prescription_date)` (a customer's Prescription History). **No index on `status` yet** (approved): no screen filters a large set by status alone; L16 adds `(organization_id, branch_id, status)` if its Pending count needs it. Organization, branch (the active one), creator, reference (`PRE-<year>-<6 digits>` from `ReferenceNumberService`, under the organization row lock) and status (`Pending`) come from the server. The header (customer, prescriber, date, notes) changes only while the prescription is Pending or Processing; organization, branch, creator and reference never change. The status changes only through four model methods, each called by one service (a test scans `app/`): `markProcessing()` (Pending → Processing) and `cancelBeforeDispensing()` (Pending or Processing → Cancelled, for good) by `PrescriptionService`; `markDispensed()` (Pending or Processing → Dispensed) by `SaleCheckoutService::dispense()` in the dispensing sale's transaction; `returnToPending()` (Dispensed → Pending) by `SaleCancellationService` when it cancels the dispensing sale. A prescription is never deleted.

---

# 23. Table: prescription_items

## Purpose

Stores medicine lines belonging to prescriptions.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| prescription_id | BIGINT UNSIGNED | No | FK | Parent prescription |
| medicine_id | BIGINT UNSIGNED | No | FK | Prescribed medicine |
| quantity | INT UNSIGNED | No | | Prescribed quantity |
| dosage_instructions | VARCHAR(255) | Yes | | Instructions |
| duration | VARCHAR(100) | Yes | | Duration |
| notes | TEXT | Yes | | Item notes |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

Branch and organization ownership resolve through `prescription_id`.

Built in L14 (plan D23): every column above, with restrictive foreign keys to `prescriptions` and `medicines`, and the unique `prescription_items_medicine_unique (prescription_id, medicine_id)`: a medicine appears once per prescription (the frozen rule; a violation that slips past validation shows the frozen "A medicine can appear only once in a prescription.", never an error page). At most 50 items, 1 to 10,000 units each; only a medicine of the organization that is Active (or already on the prescription) can be chosen. Items are written only by `PrescriptionService`: an edit of a Pending or Processing prescription deletes its items and inserts the new ones in the same transaction (new ids, which is what the Edit and Dispense fingerprints rely on); the model refuses Eloquent updates and deletes, and nothing else deletes an item (a test scans `app/`). Items never hold stock, batch, price or sale data: dispensing reads the medicine and quantity and sells them through the normal checkout.

---

# 24. Table: sales

## Purpose

Stores sale transaction headers.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| branch_id | BIGINT UNSIGNED | No | FK | Sale branch |
| customer_id | BIGINT UNSIGNED | Yes | FK | Nullable for walk-in |
| user_id | BIGINT UNSIGNED | No | FK | Processing user |
| prescription_id | BIGINT UNSIGNED | Yes | FK | Optional prescription |
| sale_reference | VARCHAR(80) | No | UNIQUE with organization_id | System reference |
| sale_date | TIMESTAMP | No | INDEX | Sale time |
| subtotal | DECIMAL(15,2) | No | | Calculated |
| total_amount | DECIMAL(15,2) | No | | Final total (equals subtotal in the MVP) |
| payment_method | VARCHAR(30) | No | INDEX | Approved payment method |
| amount_paid | DECIMAL(15,2) | No | | Amount received |
| change_amount | DECIMAL(15,2) | No | | Change |
| status | VARCHAR(30) | No | INDEX | Completed / Cancelled |
| cancelled_by | BIGINT UNSIGNED | Yes | FK | The Administrator who cancelled (L12B) |
| cancelled_at | TIMESTAMP | Yes | | Cancellation time (L12B) |
| cancellation_reason | VARCHAR(40) | Yes | | Fixed reason (L12B) |
| cancellation_note | TEXT | Yes | | Note, required for Other (L12B) |
| notes | TEXT | Yes | | Notes |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- Sale branch is fixed at creation.
- Walk-in sales may have `customer_id = NULL`.
- Completed sales require at least one sale item.
- Sale completion must reduce stock atomically.
- Expired or insufficient stock must block completion.
- Historical sale values must not change when master data changes.
- Completed sales are not ordinary editable CRUD records.
- Discounts and refunds are not part of the MVP. The sales table intentionally has no discount column and no `Refunded` status.
- Built in L12 (plan D20): every column above **except `prescription_id`**, which L14 adds together with its foreign key to `prescriptions` (that table does not exist yet; a column without its key would invite bad data). Restrictive foreign keys to organizations, branches, customers (nullable, walk-in = NULL) and users. Written only by `SaleCheckoutService`: organization, branch (the active one), user, reference, date, subtotal = total (from the locked prices, exact integer cents), payment method (Cash or Mobile Money), amount paid (Cash: as typed, at least the total and at most UGX 1,000,000 above it; Mobile Money: the total), change and status (`Completed`; `Cancelled` is written by L12B) all come from the server; `notes` stays NULL (the frozen POS has no notes field). The model refuses Eloquent updates and deletes, and no code updates or deletes a sale (a test scans `app/`); L12B cancellation is the one approved change, decided before it is built.
- Built in L12B (plan D21): the cancellation columns above, by a new migration. `cancelled_by` is a restrictive foreign key to `users`; `cancelled_at` is a timestamp like `sale_date`; `cancellation_reason` is one of `Wrong item or quantity`, `Duplicate sale`, `Payment not received`, `Other` (`App\Enums\SaleCancellationReason`); `cancellation_note` is optional except for Other (at most 1000 characters). All four are NULL while the sale is Completed; `cancelled_by`, `cancelled_at` and the reason are set when it is Cancelled; `notes` is not used for cancellation. The CHECK constraint `sales_cancellation_check` makes the database refuse anything else:
  ```sql
  CHECK ((status = 'Completed' AND cancelled_by IS NULL AND cancelled_at IS NULL
          AND cancellation_reason IS NULL AND cancellation_note IS NULL)
      OR (status = 'Cancelled' AND cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL
          AND cancellation_reason IN ('Wrong item or quantity', 'Duplicate sale', 'Payment not received', 'Other')))
  ```
  **The one approved update path:** `Sale::markCancelled()`, called only by `App\Services\SaleCancellationService` (a test scans `app/`). The model's updating guard lets through exactly Completed to Cancelled with who, when and why set and no other column changed; every other update and every delete is still refused. Only a Completed sale of the active branch made the same day (Africa/Kampala) can be cancelled, by the Administrator; never a partial cancellation, an edit of its lines or a refund.
- Built in L14 (plan D23): `prescription_id`, by a new migration, nullable, after `user_id`, with a restrictive foreign key to `prescriptions` and the index `sales_prescription_index (prescription_id, status)` (the "exactly once" read and the prescription's sales). It is set ONLY by `SaleCheckoutService::dispense()` (a posted `prescription_id` is never read; a Point of Sale sale keeps NULL) and never changes. A prescription has **at most one Completed sale**: the dispense checks it with a FOR SHARE read under the prescription row's FOR UPDATE lock, and every writer of sales holds the organization row FOR UPDATE, so nothing can insert into the gap that read locks. A cancelled dispensing sale stays linked to its prescription (its history), and the prescription can be dispensed again by a new sale.

---

# 25. Table: sale_items

## Purpose

Stores individual medicine lines within a sale.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| sale_id | BIGINT UNSIGNED | No | FK | Parent sale |
| medicine_id | BIGINT UNSIGNED | No | FK | Medicine |
| quantity | INT UNSIGNED | No | | Total quantity sold for this medicine |
| unit_price | DECIMAL(15,2) | No | | Selling price snapshot |
| line_total | DECIMAL(15,2) | No | | Quantity × price |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

A sale item does **not** store a single batch ID because one sale line may consume multiple batches under FEFO.

Historical selling price is stored in `unit_price`.

Built in L12 (plan D20): one row per medicine of the cart (the same medicine twice is refused), in the order the lines were added; `unit_price` is the medicine's `selling_price` read on the medicine row locked FOR UPDATE by the checkout, `line_total` = quantity x unit price in exact cents. A medicine priced 0 cannot be sold. Restrictive foreign keys; never updated or deleted.

---

# 26. Table: sale_item_batches

## Purpose

Maps a sale item to the actual medicine batches consumed.

This table is **required**, not optional, for the approved Laravel implementation.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| sale_item_id | BIGINT UNSIGNED | No | FK | Sale item |
| medicine_batch_id | BIGINT UNSIGNED | No | FK | Consumed batch |
| quantity | INT UNSIGNED | No | | Quantity taken from batch |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

One sale item may have multiple batch allocations:

```text
Sale Item
├── Batch A → 5
├── Batch B → 3
└── Batch C → 2
```

The sum of allocation quantities must equal the sale item's quantity.

FEFO allocation must occur server-side.

The backend must:

1. identify eligible batches;
2. exclude expired/blocked batches;
3. order by earliest expiry;
4. lock relevant rows during checkout;
5. allocate required quantities;
6. reduce batch balances;
7. create stock movements.

Built in L12 (plan D20, `App\Services\FefoAllocationService`): the eligible batches are read with ONE locking read per medicine (FOR UPDATE, forced through `medicine_batches_stock_index`): organization, branch (the active one), medicine, `quantity_remaining > 0` and `expiry_date >= today` (Africa/Kampala, read once per checkout and bound as a value), ordered by `expiry_date`, `received_date`, `id`, taken in that order until the line is covered. A line the locked batches cannot cover refuses the whole sale ("Only N saleable units of <Medicine> are currently available."). The allocations of an item add up to its quantity, every batch is in the sale's branch, and each batch's `quantity_remaining` goes down by exactly its allocation in the same transaction. Restrictive foreign keys; never updated or deleted (L12B cancellation returns stock to exactly these batches).

---

# 27. Table: receipts

## Purpose

Stores receipt identity and historical receipt metadata.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK | Owning organization |
| branch_id | BIGINT UNSIGNED | No | FK | Historical receipt branch |
| sale_id | BIGINT UNSIGNED | No | FK UNIQUE | One receipt per sale in MVP |
| receipt_number | VARCHAR(80) | No | UNIQUE with organization_id | Receipt reference |
| issued_by | BIGINT UNSIGNED | No | FK | Issuing user |
| issued_at | TIMESTAMP | No | INDEX | Receipt time |
| voided_at | TIMESTAMP | Yes | | Set when its sale is cancelled (L12B) |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- Receipt organization and branch must match the sale at creation.
- Historical receipt branch must not change when users switch branches.
- Receipt content should normally be derived from the linked sale and sale items.
- Receipt records must remain available historically.
- Built in L12 (plan D20 decision 2): one receipt row inside every checkout transaction, with the sale's organization and branch, `issued_by` = the selling user and `issued_at` = the sale time, numbered `RCP-<year>-<6 digits>`. Unique `(organization_id, receipt_number)` and unique `sale_id`. The Receipts list, the receipt page and its print layout are L13, which also adds the `(organization_id, branch_id, issued_at)` index with its list query. ~~There is no column to mark a receipt void; L12B must decide that (a schema change needs approval).~~ Never updated or deleted, except as below.
- Built in L12B (plan D21): `voided_at`, by a new migration, set to the cancellation time in the cancellation's transaction by `Receipt::markVoided()` (the one approved update path, called only by `SaleCancellationService`; voided once, nothing else changes). Who cancelled and why is stored once, on the sale. A voided receipt is never deleted and its number is never reused. A CHECK cannot look at `sales`, so "voided exactly when the sale is Cancelled" is kept by the service and checked by `scripts/concurrency-check.php` (L20). L13 shows a voided receipt marked VOID and never prints it as valid.
- Built in L13 (plan D22): `receipts_list_index (organization_id, branch_id, issued_at)` for the Receipts list (newest first; EXPLAIN in D22, no index hint, also for the Cashier). Rendering sources, read-only (no snapshot column): number and time from `receipts`; the branch's name, address and phone from `receipts.branch_id`; the SAL number, payment method, paid, change and total from `sales`; each line's quantity and line total from `sale_items` (the price snapshot); the customer (or Walk-in Customer), Processed By (`sales.user_id`) and medicine names as they are now; the pharmacy name, logo, receipt header and footer from the receipt organization's `system_settings` as they are now (the default name when the row is missing). A receipt is void when `voided_at` is set; it is shown marked VOID and never printed.

---

# 28. Table: system_settings

## Purpose

Stores organization-level pharmacy configuration and branding.

## Columns

| Column | Type | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| organization_id | BIGINT UNSIGNED | No | FK UNIQUE | Owning organization |
| pharmacy_name | VARCHAR(180) | No | | Display/business name |
| logo_path | VARCHAR(255) | Yes | | Logo |
| phone | VARCHAR(30) | Yes | | Contact phone |
| email | VARCHAR(150) | Yes | | Contact email |
| address | TEXT | Yes | | Address |
| currency_code | VARCHAR(10) | No | | UGX |
| receipt_header | TEXT | Yes | | Optional |
| receipt_footer | TEXT | Yes | | Optional |
| default_low_stock_threshold | INT UNSIGNED | Yes | | Global fallback |
| expiry_warning_days | INT UNSIGNED | No | | Warning period |
| created_at | TIMESTAMP | Yes | | Laravel timestamp |
| updated_at | TIMESTAMP | Yes | | Laravel timestamp |

## Rules

- One active settings record per organization.
- Branding is organization-wide unless a later approved branch-branding requirement is introduced.
- Current settings changes must not rewrite historical transaction ownership.
- `default_low_stock_threshold` is unused in the MVP (plan D18): the stock status uses `medicines.reorder_level`, which is NOT NULL and required on every medicine, so a fallback can never apply, and the frozen settings screen has no input for it. Any use is a later decision (L19 at the earliest).

---

# 29. Status Values

## users.status

```text
Active
Inactive
```

## branches.status

```text
Active
Inactive
```

## medicine_categories.status

```text
Active
Inactive
```

## medicines.status

```text
Active
Inactive
```

## suppliers.status

```text
Active
Inactive
```

## Medicine batch state (derived, not stored)

The MVP does not store a batch status. Batch state is computed:

```text
quantity_remaining = 0   → Depleted
expiry_date < today      → Expired
otherwise                → Available
```

A blocked/quarantined state is a possible future addition and requires a formally approved change.

## purchases.status

```text
Draft
Received
Cancelled
```

## prescriptions.status

```text
Pending
Processing
Dispensed
Cancelled
```

## sales.status

```text
Completed
Cancelled
```

`Cancelled` is written only by the L12B sale cancellation (plan D21), with `cancelled_by`, `cancelled_at` and `cancellation_reason` (section 24); a Cancelled sale never becomes Completed again.

Refunds are deferred beyond the MVP.

---

# 30. Derived Status Rules

## Stock Status

```text
current_stock = 0
→ Out of Stock

current_stock > 0
AND current_stock <= reorder_level
→ Low Stock

current_stock > reorder_level
→ In Stock
```

## Expiry Status

```text
expiry_date < today
→ Expired

expiry_date >= today
AND expiry_date <= today + warning_days
→ Expiring Soon

expiry_date > today + warning_days
→ Safe
```

`today` is the current date in the application timezone, configured as `Africa/Kampala`. A batch whose `expiry_date` is today is still saleable through the end of that day. For products whose packaging shows only month and year, record the last day of that month.

Do not unnecessarily store derived labels.

---

# 31. Saleable Stock Logic

A batch is saleable only when:

- its medicine is Active;
- quantity remaining is greater than zero;
- it is not expired (`expiry_date >= today`);
- it is not otherwise blocked (no blocking mechanism exists in the MVP);
- its organization matches the current organization;
- its branch matches the current operational branch.

Saleable medicine quantity is the sum of saleable batch quantities for the current branch.

The stock figure shown on Current Stock, Stock Details and Medicines (L11A, plan D18) leaves out only the medicine-status condition: it is the non-expired balance of the branch, so an Inactive medicine still shows its units there (section 19). A batch's own "Saleability" (Batch Details) applies every condition above, and the L12 checkout must too, inside its locked FEFO query.

---

# 32. FEFO Allocation Rule

The system must use:

**First Expiry, First Out (FEFO)**

Example:

```text
Panadol 500mg

Batch A
Expiry: 2026-12-31
Quantity: 20

Batch B
Expiry: 2027-05-31
Quantity: 50
```

A sale requiring 25 units should allocate:

```text
Batch A → 20
Batch B → 5
```

The allocation must never cross branches.

The backend must perform FEFO allocation, not trust a batch choice supplied by the browser.

The expiry filter (`expiry_date >= today`) must be applied inside the locked checkout query, not only when the cart is built. A batch that expires while a sale is in progress must therefore be excluded at completion time.

---

# 33. Purchase Receiving Flow

The approved receiving flow is:

```text
Supplier
   ↓
Purchase
   ↓
Purchase Items
   ↓
Receive
   ↓
Medicine Batch
   ↓
PURCHASE_RECEIPT / IN Stock Movement
   ↓
Current Stock Increases
```

Rules:

- receiving must be transactional;
- duplicate receiving must be blocked;
- purchase branch determines batch branch;
- purchase branch determines movement branch;
- active branch switching must not redirect an existing purchase.

---

# 34. Sale Completion Flow

The approved sale flow is:

```text
Customer (optional)
   ↓
Sale
   ↓
Sale Item
   ↓
FEFO Batch Allocation
   ↓
Medicine Batch quantity decreases
   ↓
SALE / OUT Stock Movement
   ↓
Receipt
```

Sale completion must be atomic.

---

# 35. Prescription Flow

Prescription creation:

```text
Customer
   ↓
Prescription
   ↓
Prescription Items
   ↓
Medicine
```

Prescription creation alone does **not** reduce stock.

Dispensing:

```text
Prescription
   ↓
Dispensing
   ↓
Sales / Inventory Engine
   ↓
FEFO
   ↓
Stock Reduction
```

The dispensing workflow must prevent duplicate stock reduction.

As built in L14 (plan D23): dispensing IS a sale. `SaleCheckoutService::dispense()` builds the cart from the prescription's customer and items and runs the normal checkout transaction with one extra step after the customer lock: the prescription FOR UPDATE (Pending or Processing, in the branch), no Completed sale for it (FOR SHARE), its items FOR SHARE matching the fingerprint the dispensing page showed. The sale carries `prescription_id`, and the prescription becomes Dispensed as the last write of the same transaction, so either the sale, its stock movements, its receipt and the Dispensed status all exist, or none does. Cancelling that sale (L12B) returns its stock and the prescription to Pending in one transaction, after which it can be dispensed again by a new sale.

---

# 36. Transaction Integrity Requirements

Critical backend workflows must use database transactions.

## 36.1 Purchase Receiving

One transaction should include:

1. validate purchase;
2. verify receiving eligibility;
3. create medicine batch records;
4. update received quantities;
5. create stock movements;
6. record receiving user;
7. mark purchase received;
8. commit.

If any step fails:

```text
ROLLBACK
```

Built in L10 (`PurchaseService::receive`, plan D17). Lock order: the purchase's branch row FOR SHARE (the first statement), the acting user FOR SHARE, the organization row FOR SHARE, the purchase row FOR UPDATE, its items FOR UPDATE, the supplier row FOR SHARE, the medicine rows FOR UPDATE in id order; only then the first plain read (the lot check), then the inserts and updates. Eligibility checked on the locked rows: the branch is Active, the purchase is a Draft of that branch, the acting user is still active in the same role (a Pharmacist still assigned to that branch), every medicine is Active (an inactive supplier does not block), the posted items are exactly the Draft's items, and each item's batch quantities total exactly its ordered quantity (partial receiving is not built).

## 36.2 Sale Checkout

One transaction should include:

1. validate cart;
2. verify organization;
3. verify branch;
4. verify medicine availability;
5. identify eligible batches;
6. lock required batch rows;
7. perform FEFO allocation;
8. create sale;
9. create sale items;
10. create sale-item batch allocations;
11. reduce batch quantities;
12. create stock movements;
13. create receipt;
14. update prescription status where applicable;
15. commit.

If any step fails:

```text
ROLLBACK
```

Built in L12 (`App\Services\SaleCheckoutService`, plan D20; step 14 comes with L14). Lock order: the active branch row FOR SHARE (the first statement, must be Active), the acting user FOR SHARE (still active, same role; a Pharmacist or Cashier still assigned to the branch), the organization row FOR UPDATE, the customer row FOR SHARE (if any; must be Active), the medicine rows FOR UPDATE in id order (Active, priced above 0; the price snapshot is read here), then the FEFO locking reads of the batches per medicine in id order (section 26); only then the first plain reads (the highest SAL and RCP numbers), then the inserts and the batch updates. Checked on the locked rows: branch, user, customer, medicine status, the price the page showed (a changed price refuses the sale with the new total), the Cash amount and the saleable stock of every line. One transaction; any failure rolls back everything. A one-time form token stops a double submit.

## 36.3 Stock Adjustment

Stock adjustments must use approved adjustment workflows and transactions.

There must be no direct editing of batch quantity through ordinary CRUD.

Decided in plan D18, built in L11B (`App\Services\StockAdjustmentService`, plan D19): Opening Stock, Adjustment In, Adjustment Out, Expired and Damaged, Administrator only, from Stock Details. One transaction locks the branch (shared, first statement), the acting user (shared), the organization row FOR UPDATE (it serializes the `ADJ-` reference numbers), the medicine row FOR UPDATE and then the batch row FOR UPDATE (not for Opening Stock), re-checks the batch's ownership and balance on the locked row (a balance that changed since the page was loaded is refused; never below 0; Adjustment In never above `quantity_received`; Expired only on a batch with `expiry_date` before today), then runs the first plain reads (the lot check for Opening Stock, the `ADJ-` number and its locking-read guard), writes exactly one movement and changes `quantity_remaining` by exactly its quantity (or creates the Opening Stock batch). Any failure rolls everything back. There is no edit, reversal or delete of an adjustment: a mistake in a quantity is corrected by another adjustment. **Not correctable:** a batch's number, expiry date and cost (receiving or Opening Stock); see ROADMAP.md (open item before deployment).

---

# 37. Concurrency Protection

During sale completion, the backend must prevent two users from consuming the same remaining stock simultaneously.

Recommended Laravel/database strategy:

```text
DB transaction
+
row locking
+
lockForUpdate()
+
recheck stock inside transaction
```

This is especially important for POS checkout.

---

# 38. Organization and Branch Isolation

Every tenant-owned query must be scoped to the authenticated organization.

Examples:

```text
medicines
WHERE organization_id = current organization
```

```text
suppliers
WHERE organization_id = current organization
```

Branch operational queries must additionally use:

```text
branch_id = current operational branch
```

Examples:

- current stock;
- batches;
- purchases;
- sales;
- receipts;
- prescriptions;
- stock movements.

The backend must never trust a browser-supplied organization or branch ID without server-side verification.

---

# 39. Branch Switching Rules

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

`All Branches`:

```text
Reporting/filter scope only.
```

It must never be represented as:

```text
branch_id = "all"
```

Historical transactions retain their original branch.

---

# 40. Historical Immutability Rules

## Medicine price changes

Changing `medicines.selling_price` must not change historical `sale_items.unit_price`.

## User reassignment

Changing a user's role or branch affects future permissions only.

Historical records continue to reference the original user.

## Branch switching

Changing the active branch does not modify old purchases, sales, prescriptions, receipts or stock movements.

## Supplier deactivation

Old purchases remain linked to the historical supplier.

## Organization branding

Changing current branding must not rewrite transaction ownership.

---

# 41. Reference Number Strategy

Suggested formats:

```text
Purchase      PUR-2026-000001
Sale          SAL-2026-000001
Receipt       RCP-2026-000001
Prescription  PRE-2026-000001
Adjustment    ADJ-2026-000001
```

Approved decisions:

- References are unique **within an organization**: the unique index is composite, for example `(organization_id, sale_reference)`. This keeps the MVP correct with one organization and prevents collisions when more organizations are added later.
- The sequence runs per organization, per reference type, per calendar year. The year is part of the reference.
- References are generated server-side inside the same transaction that creates the record and must be safe under concurrent requests (for example by serializing on a lock and/or retrying on a unique-violation).
- No separate counter table is part of the MVP. Adding one requires a formal change to this document.
- Browser-submitted references must never be trusted.
- Built in L9 for purchases (`ReferenceNumberService`): the next number is the highest saved number of that organization, type and year plus one, read under a lock that serializes the creators (the organization's branch rows, locked first by PurchaseService). The year is the year of creation (Africa/Kampala); the suffix is a fixed six digits and a sequence that reaches 999999 is refused, never widened. The unique index is the safety net. Later reference types (sales, receipts, prescriptions) add one `ReferenceType` case each and may serialize or retry on the unique violation (see ROADMAP.md, L9).
- Built in L11B for adjustments (plan D19): `ReferenceType::Adjustment` (`ADJ-<year>-<6 digits>`), stored in `stock_movements.reference_number` of the action's ONE movement, `reference_type` = `Adjustment`, `reference_id` NULL (there is no adjustments table; nothing reads `reference_id` for it). One number per action, its own sequence per organization and year, never shared with `PUR-`. **How uniqueness is guaranteed without a unique index** (`reference_number` cannot be unique: receiving writes one `PUR-` number on several movements): every adjustment locks the organization row FOR UPDATE before it reads the highest `ADJ-` number, so two adjustments of one organization run one after the other and the second one's read sees the first one's commit; then a locking read of the new number (it reads the latest commit, not the snapshot) refuses the save if the number is already used. `scripts/concurrency-check.php` round M creates four adjustments at once and checks four distinct consecutive numbers.
- Built in L12 for sales and receipts (plan D20 decision 4): `ReferenceType::Sale` (`SAL-<year>-<6 digits>`, `sales.sale_reference`) and `ReferenceType::Receipt` (`RCP-<year>-<6 digits>`, `receipts.receipt_number`), not the prototype's five-digit numbers. One SAL and one RCP number per checkout, each its own sequence per organization and year (independent of PUR and ADJ and of the branch). The checkout holds the organization row FOR UPDATE before it reads the highest numbers, so checkouts of one organization run one after the other and each reads the previous one's commit; the unique indexes `(organization_id, sale_reference)` and `(organization_id, receipt_number)` are the safety net (a collision refuses the sale; there is no retry of our own). `scripts/concurrency-check.php` round S runs four checkouts in two branches at once and checks distinct consecutive numbers. **Changed in L12 for every type:** `ReferenceNumberService` reads the highest number as `ORDER BY <reference> DESC LIMIT 1` (one backward step along the `(organization_id, reference)` index, index only) instead of `MAX()`, which with the `LIKE '<prefix>-<year>-%'` condition read every number of the organization's year (EXPLAIN on 3,000 sample sales: `ref` through another index, about 1,500 rows; now a backward index scan that stops at the first row). The result is the same (six-digit suffixes sort as numbers); it matters because a checkout runs this read while it holds the organization row.

---

# 42. Monetary Data Rules

Primary currency:

```text
UGX
```

Recommended type:

```text
DECIMAL(15,2)
```

Use fixed decimals rather than floating-point fields for:

- medicine selling price;
- purchase unit cost;
- purchase totals;
- sale unit price;
- sale totals;
- amount paid;
- change.

---

# 43. Date and Time Rules

Use proper database date/time types.

Examples:

```text
purchase_date     → DATE
expiry_date       → DATE
sale_date         → TIMESTAMP
received_at       → TIMESTAMP
occurred_at       → TIMESTAMP
```

Do not store dates as arbitrary strings.

The application timezone is `Africa/Kampala`. Store timestamps consistently, and compute date-based rules such as expiry against the current date in that timezone. The MVP has no timezone column in `system_settings`.

---

# 44. Deletion and Foreign-Key Strategy

Prefer restrictive foreign-key behavior for historical records.

Examples:

- medicines referenced by sale items;
- suppliers referenced by purchases;
- users referenced by sales;
- purchases referenced by batches;
- batches referenced by sale-item allocations.

Use `SET NULL` only where losing the active reference is acceptable and historical integrity is preserved.

Deactivation is preferred over destructive deletion for operational master data.

---

# 45. Soft Delete Strategy

Soft deletes should not automatically be applied to every table.

For MVP, status-based deactivation is preferred for:

- medicines;
- suppliers;
- customers;
- users;
- branches;
- categories.

Transaction records should remain historically available.

---

# 46. Indexing Strategy

Indexes should support common searches, joins and scope filters.

Important indexes include:

## Organization/branch ownership

```text
organization_id
branch_id
organization_id + branch_id
```

where appropriate.

## medicines

```text
organization_id
medicine_category_id
name
generic_name
status
```

## medicine_batches

```text
organization_id
branch_id
medicine_id
batch_number
expiry_date
quantity_remaining
```

## purchases

```text
organization_id
branch_id
supplier_id
purchase_reference
purchase_date
status
```

## sales

```text
organization_id
branch_id
sale_reference
customer_id
user_id
sale_date
payment_method
status
```

Built in L12 (plan D20): `sales_reference_unique (organization_id, sale_reference)` UNIQUE (the SAL sequence and the organization key), `sales_history_index (organization_id, branch_id, sale_date)` (Sales History of the Administrator and the Pharmacist, date presets), `sales_user_history_index (organization_id, branch_id, user_id, sale_date)` (the Cashier's own sales; Sales History forces it for the Cashier, because without the hint MySQL intersected the branch and user foreign-key indexes and sorted all the Cashier's sales: EXPLAIN on 3,000 sample sales after ANALYZE; with it, a backward index scan and no sort), `sales_customer_index (customer_id, status, sale_date)` (the Customers figures and table, and the customer key); `branch_id` and `user_id` keep MySQL's foreign-key indexes. `sale_items` and `sale_item_batches` have their foreign-key indexes only. `receipts`: `receipts_number_unique (organization_id, receipt_number)` and `receipts_sale_unique (sale_id)`; `receipts_list_index (organization_id, branch_id, issued_at)` was added in L13 (plan D22) with the Receipts list. `medicine_batches` gets no new index: the FEFO locking read forces `medicine_batches_stock_index` (EXPLAIN, plan D20: without the hint MySQL reads the `medicine_id` foreign-key index and would lock that medicine's batches in every branch; with it, a range on all four columns and a small filesort for the received-date / id tie-break).

## stock_movements

```text
organization_id
branch_id
medicine_id
medicine_batch_id
movement_type
occurred_at
reference_number
```

Built (L11A, plan D18): the foreign-key indexes plus `(organization_id, branch_id, occurred_at)` and `(organization_id, branch_id, movement_type)`. ~~`reference_number` waits for a query that can use it (L11B).~~ Built in L11B (plan D19): `stock_movements_reference_index (organization_id, reference_number)`, NOT unique (receiving writes one `PUR-` number on several movements). It serves the `ADJ-` sequence query (EXPLAIN without it: every movement of the organization read from the table rows; with it: a range read of the `ADJ-<year>-` keys from the index alone) and the guard's locking read of the new number. **Outdated since L11B:** the L11A statement that nothing takes a locking read on `stock_movements` (ROADMAP.md L11A, plan D18 item 11, and the L11A ledger-index migration comment, which is left as written): the ADJ guard reads the new number FOR SHARE. It cannot block anyone, because every writer of `stock_movements` locks the organization row before inserting and the adjustment holds it FOR UPDATE.

## prescriptions

```text
organization_id
branch_id
prescription_reference
customer_id
prescription_date
status
```

Finalize indexes against actual Laravel query patterns.

---

# 47. Unique Constraints

Recommended unique fields include:

```text
roles.name
roles.code
users.email
users.username (if used)
medicine_categories.organization_id + name
branches.organization_id + code
organizations.slug
purchases.organization_id + purchase_reference
prescriptions.organization_id + prescription_reference
sales.organization_id + sale_reference
receipts.organization_id + receipt_number
receipts.sale_id
system_settings.organization_id
```

Medicine batch uniqueness should be confirmed against real supplier data before enforcing a strict composite constraint.

**Decided in L10 (plan D17, decision 1): lot-consistent, with no unique index.** Within an organization, one batch number of one medicine has one expiry date: receiving refuses the same medicine and batch number with a different expiry (any branch). The same number with the same expiry is the same lot in a second delivery and becomes its own row; the same number on another medicine is allowed. The rule is checked inside the receiving transaction after the medicine rows are locked FOR UPDATE, so two receives cannot both pass it. The database collation decides "the same number" (case and accents ignored). The candidate below stays a candidate until real supplier data confirms it.

A reasonable candidate is:

```text
organization_id
+
branch_id
+
medicine_id
+
batch_number
+
expiry_date
```

---

# 48. Data That Should Be Calculated

The following should generally be derived:

- current total medicine stock;
- saleable stock;
- stock status;
- expiry status;
- days until expiry;
- medicine batch count;
- purchase line total;
- purchase subtotal;
- sale line total;
- sale subtotal;
- sale grand total;
- change amount where appropriate;
- customer purchase count;
- dashboard activity metrics.

This reduces inconsistent duplicate data.

---

# 49. Snapshot Data Principle

Some values should intentionally be copied into transactions to preserve history.

Examples:

## Sale Item Unit Price

```text
sale_items.unit_price
```

must remain unchanged even when the current medicine selling price changes.

## Purchase Item Unit Cost

```text
purchase_items.unit_cost
```

must remain unchanged even when future batches have different costs.

This historical duplication is intentional.

---

# 50. UI-to-Database Mapping

The database must remain aligned with the frozen frontend.

## Medicine Form

```text
Medicine Name     → medicines.name
Generic Name      → medicines.generic_name
Category          → medicines.medicine_category_id
Dosage Form       → medicines.dosage_form
Strength          → medicines.strength
Unit              → medicines.unit
Selling Price     → medicines.selling_price
Reorder Level     → medicines.reorder_level
Description       → medicines.description
Status            → medicines.status
```

Not editable as medicine master fields:

```text
Current Stock
Batch Number
Expiry Date
Purchase Cost
```

## Purchase Form

```text
Supplier          → purchases.supplier_id
Purchase Date     → purchases.purchase_date
Supplier Invoice  → purchases.supplier_invoice_number
Notes             → purchases.notes
```

Purchase item:

```text
Medicine          → purchase_items.medicine_id
Quantity          → purchase_items.quantity_ordered
Unit Cost         → purchase_items.unit_cost
```

The purchase form has NO batch number, expiry date or manufacture date (the frozen screen has none): batch number, expiry date and manufacture date are entered on the Receive Stock page (L10) and saved on `medicine_batches` only (`purchase_items.batch_number`, `expiry_date` and `manufacture_date` stay NULL, plan D17), and `line_total`, `subtotal` and `total_amount` are calculated by the server.

## POS

```text
Customer          → sales.customer_id
Payment Method    → sales.payment_method
Prescription      → sales.prescription_id
Notes             → sales.notes
```

Sale item:

```text
Medicine          → sale_items.medicine_id
Quantity          → sale_items.quantity
Unit Price        → sale_items.unit_price
Line Total        → sale_items.line_total
```

The backend determines actual batch allocation.

## Prescription

```text
Customer          → prescriptions.customer_id
Prescriber        → prescriptions.prescriber_name
Prescription Date → prescriptions.prescription_date
Notes             → prescriptions.notes
```

Items:

```text
Medicine          → prescription_items.medicine_id
Quantity          → prescription_items.quantity
Dosage            → prescription_items.dosage_instructions
Duration          → prescription_items.duration
Notes             → prescription_items.notes
```

---

# 51. Recommended Eloquent Relationships

## Organization

```text
hasMany Branches
hasMany Users
hasMany MedicineCategories
hasMany Medicines
hasMany Suppliers
hasMany Customers
hasMany Purchases
hasMany MedicineBatches
hasMany StockMovements
hasMany Prescriptions
hasMany Sales
hasOne SystemSetting
```

## Branch

```text
belongsTo Organization
hasMany Users
hasMany Purchases
hasMany MedicineBatches
hasMany StockMovements
hasMany Prescriptions
hasMany Sales
hasMany Receipts
```

## User

```text
belongsTo Organization
belongsTo Branch
belongsTo Role
hasMany Sales
hasMany CreatedPurchases
hasMany ReceivedPurchases
hasMany StockMovements
hasMany Prescriptions
hasMany Receipts
```

## MedicineCategory

```text
belongsTo Organization
hasMany Medicines
```

## Medicine

```text
belongsTo Organization
belongsTo MedicineCategory
hasMany PurchaseItems
hasMany MedicineBatches
hasMany SaleItems
hasMany PrescriptionItems
hasMany StockMovements
```

## Supplier

```text
belongsTo Organization
hasMany Purchases
hasMany MedicineBatches
```

## Purchase

```text
belongsTo Organization
belongsTo Branch
belongsTo Supplier
belongsTo CreatedBy User
belongsTo ReceivedBy User
hasMany PurchaseItems
```

## PurchaseItem

```text
belongsTo Purchase
belongsTo Medicine
hasMany MedicineBatches
```

## MedicineBatch

```text
belongsTo Organization
belongsTo Branch
belongsTo Medicine
belongsTo PurchaseItem
belongsTo Supplier
hasMany StockMovements
hasMany SaleItemBatches
```

## Customer

```text
belongsTo Organization
hasMany Sales
hasMany Prescriptions
```

## Prescription

```text
belongsTo Organization
belongsTo Branch
belongsTo Customer
belongsTo CreatedBy User
hasMany PrescriptionItems
mayHaveRelated Sale
```

## Sale

```text
belongsTo Organization
belongsTo Branch
belongsTo Customer
belongsTo User
belongsTo Prescription
hasMany SaleItems
hasOne Receipt
```

## SaleItem

```text
belongsTo Sale
belongsTo Medicine
hasMany SaleItemBatches
```

## SaleItemBatch

```text
belongsTo SaleItem
belongsTo MedicineBatch
```

## Receipt

```text
belongsTo Organization
belongsTo Branch
belongsTo Sale
belongsTo IssuedBy User
```

---

# 52. Recommended Migration Order

Dependency-safe Laravel migration order:

```text
1.  organizations
2.  branches
3.  roles
4.  users
5.  medicine_categories
6.  medicines
7.  suppliers
8.  customers
9.  purchases
10. purchase_items
11. medicine_batches
12. prescriptions
13. prescription_items
14. sales
15. sale_items
16. sale_item_batches
17. receipts
18. stock_movements
19. system_settings
```

The final migration timestamps must preserve dependency order.

`system_settings` stays at position 19 in this list, but its migration, model and factory are created in L1 together with `organizations` and `branches`, because the organization and its settings row are created together and `system_settings` depends only on `organizations`. The `roles` and `users` tables follow in L2. The framework tables `sessions`, `cache` and `cache_locks` (not counted among the 19) are also created in L1.

---

# 53. Seeder Direction

The database starts **clean**. Migrations create structure only and never insert rows. Data from the frontend prototype's JavaScript files (including the fictional "Ntinda Branch") is never imported. See `AGENTS.md` §48 for the full rule.

## Seeded in every environment

### Roles

```text
Administrator
Pharmacist
Cashier
```

## Seeded in local development and testing only (never in production)

### Organization and settings

```text
Organization: JOCINA Pharmacy
system_settings row for that organization:
  currency_code: UGX
  expiry_warning_days: approved default
```

`system_settings` is organization-scoped (`organization_id` is required), so its row is created together with the organization and never on its own.

### Branch

```text
Main Branch
```

Only one branch is seeded. Additional branches are never seeded.

### Test users

One user per role (Administrator, Pharmacist, Cashier), attached to the initial branch, with fake `.test` email addresses, used only to test authentication, authorization and role-based dashboard landing. Passwords come from `.env` or are generated; they are never hardcoded in a committed file. These seeders must refuse to run when `APP_ENV` is `production`.

## Production

Production credentials are never hardcoded. How the first production organization, branch and administrator are created is decided in Phase L21.

## Not seeded by default

Categories, medicines, medicine batches, suppliers, customers, purchases, sales, receipts, prescriptions, stock movements, additional branches and additional users.

Sample data of this kind is created only when the developer explicitly requests it, through a separate `DemoDataSeeder` that is never called from `DatabaseSeeder`, never runs in production, uses factories with generic invented names, and is clearly distinguishable from real data.

---

# 54. Data Integrity Examples

## Example 1 — Medicine Price Change

If a medicine changes from:

```text
UGX 2,000
```

to:

```text
UGX 2,500
```

old sale items must retain:

```text
UGX 2,000
```

where that was the historical price.

## Example 2 — Branch Reassignment

If a pharmacist moves from Main Branch to another branch (illustrative name: Second Branch):

- future operations use Second Branch;
- old Main Branch transactions remain Main Branch transactions;
- old stock movements remain Main Branch movements.

## Example 3 — User Deactivation

If a cashier leaves:

- historical sales still show that user;
- the user can no longer authenticate.

## Example 4 — Branch Switch During POS

If an Administrator switches from Main Branch to another branch (illustrative name: Second Branch):

- new operational queries use Second Branch;
- an already-created Main Branch sale remains Main Branch;
- its stock movements and receipt remain Main Branch.

---

# 55. Security Principles

During Laravel implementation:

- passwords must be hashed;
- mass assignment must be controlled;
- authorization must be server-side;
- organization ownership must be server-side;
- branch ownership must be server-side;
- direct ID manipulation must not bypass permissions;
- validation must occur before persistence;
- sensitive queries must respect organization and branch scope;
- uploaded files must be validated;
- transaction workflows must use database transactions;
- critical inventory rows must be protected against concurrency errors.

Frontend restrictions are not security controls.

---

# 56. Future SaaS Readiness

The current database intentionally includes:

```text
organizations
```

from the beginning.

This avoids a later destructive migration from:

```text
single pharmacy
```

to:

```text
multi-tenant SaaS
```

However, the following remain deferred:

- subscriptions;
- billing;
- subscription expiry enforcement;
- Platform Administrator UI;
- tenant onboarding;
- commercial multi-tenancy workflows;
- payment gateway integration.

The current organization model is therefore **SaaS-ready but not SaaS-feature-complete**.

---

# 57. Explicitly Deferred Tables / Features

The following are not part of the current MVP unless scope is formally changed:

```text
subscriptions
subscription_plans
billing_records
payroll
accounting_ledgers
insurance_claims
deliveries
riders
hospitals
laboratories
tax_integrations
loyalty_points
marketing_campaigns
reference_sequences
```

Also deferred beyond the MVP: discounts and promotions, refunds, sales returns, purchase returns, and a stored batch status column.

Important distinction:

```text
organizations → INCLUDED NOW
branches      → INCLUDED NOW
```

They are foundational architecture, not future features.

---

# 58. Backend Business Rules That Must Not Live Only in JavaScript

The following must be backend-owned:

- organization isolation;
- branch isolation;
- role authorization;
- medicine availability;
- stock quantities;
- FEFO allocation;
- purchase receiving;
- batch creation;
- sale totals committed to database;
- stock movement creation;
- receipt creation;
- prescription dispensing;
- historical transaction integrity;
- concurrency protection.

JavaScript may continue handling presentation behavior such as:

- modals;
- sidebar behavior;
- confirmation dialogs;
- toast presentation;
- search debounce;
- temporary unsaved UI state.

---

# 59. Database Audit Checklist Before Migrations

Before Laravel migrations are created, verify:

## Organization / Branch

- [ ] organizations table exists;
- [ ] branches belong to organizations;
- [ ] JOCINA Pharmacy is the pilot organization;
- [ ] the initial Main Branch exists (local setup seeder) and no other branch is seeded;
- [ ] no fake All Branches branch exists;
- [ ] branch scope is enforced server-side.

## Authentication

- [ ] users belong to organizations;
- [ ] role relationships are correct;
- [ ] branch assignment is correct;
- [ ] inactive users cannot authenticate.

## Inventory

- [ ] medicine is separate from batch;
- [ ] batches are branch-specific;
- [ ] expiry is batch-based;
- [ ] current stock is not stored on medicines;
- [ ] negative stock cannot occur;
- [ ] expired stock is not saleable;
- [ ] expiry and depleted state are derived, not stored;
- [ ] `sales.status` is limited to Completed / Cancelled and no discount column exists;
- [ ] references are unique per organization;
- [ ] stock movements preserve traceability;
- [ ] FEFO allocation is supported.

## Procurement

- [ ] purchases belong to organizations and branches;
- [ ] purchase items belong to purchases;
- [ ] receiving creates batches;
- [ ] duplicate receiving is blocked;
- [ ] receiving is transactional.

## Sales

- [ ] sales belong to organizations and branches;
- [ ] sale items belong to sales;
- [ ] sale item batch allocations are implemented;
- [ ] FEFO is server-side;
- [ ] completed sales are protected;
- [ ] receipt branch is retained historically.

## Prescriptions

- [ ] prescriptions are branch-specific;
- [ ] prescription creation does not reduce stock;
- [ ] dispensing uses the approved sales/inventory engine;
- [ ] duplicate dispensing is prevented.

## Historical Integrity

- [ ] price changes do not rewrite historical sales;
- [ ] branch changes do not rewrite historical transactions;
- [ ] user reassignment does not rewrite history;
- [ ] supplier deactivation does not remove historical purchases.

## UI Alignment

- [ ] every required UI field has a valid data source;
- [ ] every displayed value is stored or derived;
- [ ] no UI field depends on nonexistent database data;
- [ ] the frozen frontend remains the visual/interaction reference.

---

# 60. Final Approved Entity List

## Organization / Administration

```text
Organization
Branch
Role
User
```

## Inventory

```text
MedicineCategory
Medicine
MedicineBatch
StockMovement
```

## Procurement

```text
Supplier
Purchase
PurchaseItem
```

## Customer / Pharmacy

```text
Customer
Prescription
PrescriptionItem
```

## Sales

```text
Sale
SaleItem
SaleItemBatch
Receipt
```

## Configuration

```text
SystemSetting
```

---

# 61. Final Database Architecture Summary

The Pharmacy Management System is centered around:

```text
Organization
    ↓
Branch
    ↓
Controlled Operations
```

Inventory is centered around:

```text
Medicine
    ↓
Medicine Batch
    ↓
Stock Movement
```

Procurement is:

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

Sales are:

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

Prescription workflow is:

```text
Customer
    ↓
Prescription
    ↓
Prescription Item
    ↓
Medicine
    ↓
Optional Dispensing
    ↓
Sales / Inventory Engine
```

The design prioritizes:

- organization isolation;
- branch isolation;
- batch-level expiry;
- FEFO stock allocation;
- purchase traceability;
- inventory integrity;
- historical sales accuracy;
- user accountability;
- transaction safety;
- Laravel compatibility;
- future SaaS extensibility;
- preservation of the frozen frontend.

---

# 62. Approval Status

**Status:** Updated for Laravel 13 Backend Integration — Ready for Migration Planning

This document supersedes the older pre-Phase-13 branch architecture statements.

The following decisions are now frozen for Laravel implementation:

1. `organizations` is included now.
2. `branches` is included now.
3. Organization ownership is established from the beginning.
4. Branch ownership is established for operational records from the beginning.
5. `sale_item_batches` is required.
6. FEFO is a backend business rule.
7. `All Branches` is a reporting scope, not a branch record.
8. Historical transaction branch ownership is preserved.
9. Stock is controlled through batches and movement workflows.
10. Subscription and Platform Administrator features remain deferred.
11. The frozen frontend remains the UI/UX and workflow reference.
12. Sales have no discounts and no `Refunded` status in the MVP.
13. Batch expiry and depleted state are derived, never stored; expired stock leaves the books only through an `EXPIRED` write-off movement.
14. Business references are unique per organization (composite unique with `organization_id`), generated server-side and safe under concurrency.
15. The application timezone is `Africa/Kampala`.

Before Laravel migrations are generated, this document must be reviewed together with:

```text
ROLE_PERMISSION_MATRIX.md
MVP_SCOPE.md
SRS.md
LARAVEL_BACKEND_INTEGRATION_PLAN.md
```

The next implementation-level planning stage is the Laravel foundation and organization/branch foundation described in:

```text
LARAVEL_BACKEND_INTEGRATION_PLAN.md
```
