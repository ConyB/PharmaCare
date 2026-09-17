# DATABASE_DESIGN.md

## Pharmacy Management System

**Document Type:** Database Design Specification  
**Project:** Pharmacy Management System  
**Primary Market:** Uganda  
**Planned Backend:** PHP / Laravel  
**Current Development Mode:** UI/UX Template First  
**Database Direction:** Relational Database  
**MVP Architecture:** Single pharmacy organization with multiple physical branches  
**Supported Roles:** Administrator, Pharmacist, Cashier  
**Parent Documents:** `PRODUCT_VISION.md`, `MVP_SCOPE.md`, `ROLE_PERMISSION_MATRIX.md`, `INFORMATION_ARCHITECTURE.md`, `SRS.md`

---

## Branch Foundation (Phase 13)

`branches`: `id`, `name`, `code`, `phone`, `email`, `address`, `status`, `is_main`, `created_at`, `updated_at`.

Shared master data: categories, medicines, customers, suppliers, and organization branding. Branch-scoped records: purchases (`branch_id`), medicine batches (`branch_id`), stock movements (`branch_id`), sales (`branch_id`), receipts (derived from linked sale and retained as `branch_id` in the UI model), and prescriptions (`branch_id`). Purchase/sale children resolve branch ownership through their parent. Every stock calculation must filter by `branch_id`; no stock transfers or tenant fields are introduced.

# 1. Document Purpose

This document defines the approved logical database design for the Pharmacy Management System MVP.

It translates the Software Requirements Specification into a relational data model that will later guide:

- Laravel migrations;
- Eloquent models;
- foreign-key relationships;
- validation rules;
- form design;
- table design;
- reporting;
- authorization-aware queries;
- data seeding;
- backend integration.

This document is the source of truth for the application's persistent data structure.

No Laravel migration should be created later without first checking this document.

---

# 2. Database Design Goals

The database should:

- preserve data integrity;
- support medicine batch tracking;
- support expiry tracking by batch;
- support purchase-to-stock traceability;
- support sale-to-stock traceability;
- preserve historical transactions;
- minimize duplicated data;
- support practical reporting;
- remain understandable and maintainable;
- avoid unnecessary enterprise complexity;
- remain suitable for later Laravel implementation;
- remain future-ready for branch expansion without implementing multi-branch functionality now.

---

# 3. Core Database Principles

## 3.1 Stable Primary Keys

Each major table shall use a stable internal primary key.

Recommended Laravel direction:

`BIGINT UNSIGNED` / Laravel `id()`.

---

## 3.2 Foreign-Key Integrity

Relationships shall use foreign keys where appropriate.

Deleting a referenced business record must not silently break historical transaction records.

---

## 3.3 Historical Transactions Must Be Preserved

Completed records such as:

- purchases;
- purchase items;
- sales;
- sale items;
- receipts;
- stock movements;

should normally remain in the database even if related operational records later become inactive.

---

## 3.4 Deactivation Preferred Over Destructive Deletion

For entities such as:

- users;
- medicines;
- suppliers;
- customers;
- categories;

deactivation should generally be preferred when historical records exist.

---

## 3.5 Batch-Level Inventory

Expiry and stock receipt information must be stored at medicine-batch level.

A medicine record must not contain one universal batch number or one universal expiry date.

---

## 3.6 Controlled Stock

Current stock must be derived from authoritative stock records or controlled movement data.

It must not be an arbitrary editable field in the `medicines` table.

---

# 4. Proposed MVP Tables

The MVP database will contain the following primary tables:

1. `roles`
2. `users`
3. `medicine_categories`
4. `medicines`
5. `suppliers`
6. `purchases`
7. `purchase_items`
8. `medicine_batches`
9. `stock_movements`
10. `customers`
11. `prescriptions`
12. `prescription_items`
13. `sales`
14. `sale_items`
15. `receipts`
16. `system_settings`

Optional supporting tables may be added later only if required by approved scope changes.

---

# 5. High-Level Relationship Map

```text
roles
  └── users

medicine_categories
  └── medicines

suppliers
  └── purchases
       └── purchase_items
            └── medicine_batches
                 └── stock_movements

customers
  ├── prescriptions
  │    └── prescription_items
  │         └── medicines
  │
  └── sales
       ├── sale_items
       │    ├── medicines
       │    └── medicine_batches
       │
       └── receipts

users
  ├── purchases
  ├── stock_movements
  ├── prescriptions
  ├── sales
  └── receipts
```

---

# 6. Naming Conventions

Recommended conventions:

- table names: plural snake_case;
- column names: snake_case;
- foreign keys: singular entity + `_id`;
- timestamps: Laravel standard `created_at`, `updated_at`;
- soft deletion only where justified;
- status fields: controlled strings or enums implemented carefully;
- monetary columns: fixed decimal types.

Examples:

- `medicine_category_id`
- `supplier_id`
- `purchase_id`
- `medicine_id`
- `medicine_batch_id`
- `customer_id`
- `user_id`

---

# 7. Table: roles

## Purpose

Stores the approved application roles.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| name | VARCHAR(50) | No | UNIQUE | Administrator, Pharmacist, Cashier |
| code | VARCHAR(30) | No | UNIQUE | ADMIN, PHARMACIST, CASHIER |
| description | VARCHAR(255) | Yes |  | Human-readable role description |
| is_active | BOOLEAN | No |  | Default true |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Seed Values

- Administrator
- Pharmacist
- Cashier

## Rules

No additional roles should be seeded during MVP without updating `ROLE_PERMISSION_MATRIX.md`.

---

# 8. Table: users

## Purpose

Stores authenticated system users.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| role_id | BIGINT UNSIGNED | No | FK | References roles |
| name | VARCHAR(150) | No |  | Full name |
| email | VARCHAR(150) | No | UNIQUE | Login/contact email |
| phone | VARCHAR(30) | Yes |  | Contact number |
| username | VARCHAR(100) | Yes | UNIQUE | Optional login identifier |
| password | VARCHAR(255) | No |  | Hashed by Laravel |
| profile_image | VARCHAR(255) | Yes |  | Stored path/filename |
| status | VARCHAR(20) | No |  | Active / Inactive |
| last_login_at | TIMESTAMP | Yes |  | Optional future use |
| remember_token | VARCHAR(100) | Yes |  | Laravel-compatible |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `role_id` → `roles.id`

## Business Rules

- A user belongs to one approved MVP role.
- Inactive users must not authenticate.
- Users with transaction history should normally be deactivated rather than deleted.
- Users must not change their own role through profile editing.

---

# 9. Table: medicine_categories

## Purpose

Organizes medicines into practical categories.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| name | VARCHAR(120) | No | UNIQUE | Category name |
| description | TEXT | Yes |  | Optional description |
| status | VARCHAR(20) | No |  | Active / Inactive |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Rules

- Category name should be unique.
- Categories referenced by medicines should not be destructively deleted without a safe policy.
- Inactive categories remain available historically.

---

# 10. Table: medicines

## Purpose

Stores the central medicine catalog.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| medicine_category_id | BIGINT UNSIGNED | No | FK | Medicine category |
| name | VARCHAR(180) | No | INDEX | Brand/product name |
| generic_name | VARCHAR(180) | Yes | INDEX | Generic name |
| dosage_form | VARCHAR(80) | Yes |  | Tablet, Syrup, Capsule, etc. |
| strength | VARCHAR(80) | Yes |  | e.g. 500mg |
| unit | VARCHAR(50) | No |  | Tablet, Bottle, Pack, etc. |
| selling_price | DECIMAL(15,2) | No |  | UGX selling price |
| reorder_level | INT UNSIGNED | No |  | Low-stock threshold |
| description | TEXT | Yes |  | Additional information |
| status | VARCHAR(20) | No | INDEX | Active / Inactive |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `medicine_category_id` → `medicine_categories.id`

## Important Rules

Do NOT store these directly on `medicines`:

- batch number;
- expiry date;
- purchase cost;
- current stock quantity;
- quantity received.

These belong to related inventory entities.

## Uniqueness Direction

The system should avoid obvious duplicates.

A strict uniqueness rule may later use a combination such as:

- name;
- strength;
- dosage_form;

if this fits real-world data.

Do not impose an overly restrictive unique constraint until sample pharmacy data is reviewed.

---

# 11. Table: suppliers

## Purpose

Stores pharmacy supplier information.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| name | VARCHAR(180) | No | INDEX | Supplier/business name |
| contact_person | VARCHAR(150) | Yes |  | Main contact person |
| phone | VARCHAR(30) | Yes |  | Supplier phone |
| email | VARCHAR(150) | Yes |  | Supplier email |
| address | TEXT | Yes |  | Physical/contact address |
| notes | TEXT | Yes |  | Optional notes |
| status | VARCHAR(20) | No | INDEX | Active / Inactive |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Rules

- Suppliers with purchase history should normally be deactivated instead of deleted.

---

# 12. Table: purchases

## Purpose

Stores purchase transaction headers.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| supplier_id | BIGINT UNSIGNED | No | FK | Supplier |
| created_by | BIGINT UNSIGNED | No | FK | User who created purchase |
| received_by | BIGINT UNSIGNED | Yes | FK | User who completed receiving |
| purchase_reference | VARCHAR(80) | No | UNIQUE | System-generated reference |
| supplier_invoice_number | VARCHAR(100) | Yes | INDEX | Supplier's invoice/reference |
| purchase_date | DATE | No | INDEX | Purchase date |
| status | VARCHAR(30) | No | INDEX | Draft / Received / Cancelled |
| subtotal | DECIMAL(15,2) | No |  | Calculated |
| total_amount | DECIMAL(15,2) | No |  | Final total |
| notes | TEXT | Yes |  | Optional notes |
| received_at | TIMESTAMP | Yes |  | Completion timestamp |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `supplier_id` → `suppliers.id`
- `created_by` → `users.id`
- `received_by` → `users.id`

## Rules

- Draft purchases may be edited.
- Received purchases should not be freely edited.
- Cancelled purchases must not create stock.
- Purchase references must be unique.

---

# 13. Table: purchase_items

## Purpose

Stores individual medicine lines belonging to purchases.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| purchase_id | BIGINT UNSIGNED | No | FK | Parent purchase |
| medicine_id | BIGINT UNSIGNED | No | FK | Purchased medicine |
| quantity_ordered | INT UNSIGNED | No |  | Ordered quantity |
| quantity_received | INT UNSIGNED | No |  | Default 0 until receiving |
| unit_cost | DECIMAL(15,2) | No |  | Purchase unit cost |
| line_total | DECIMAL(15,2) | No |  | quantity × unit cost |
| batch_number | VARCHAR(100) | Yes |  | Proposed/received batch |
| manufacture_date | DATE | Yes |  | Optional |
| expiry_date | DATE | Yes | INDEX | Required for applicable medicine stock |
| notes | TEXT | Yes |  | Optional item notes |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `purchase_id` → `purchases.id`
- `medicine_id` → `medicines.id`

## Design Note

The purchase item captures what was purchased and expected to be received.

Upon stock receiving, authoritative batch records should be created in `medicine_batches`.

## Future Expansion

If partial receiving becomes complex, a dedicated receiving table could be introduced later.

For MVP, a simple single-receipt completion workflow is preferred.

---

# 14. Table: medicine_batches

## Purpose

Stores actual medicine stock batches received into inventory.

This table is central to inventory and expiry management.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| medicine_id | BIGINT UNSIGNED | No | FK | Medicine |
| purchase_item_id | BIGINT UNSIGNED | Yes | FK | Source purchase item |
| supplier_id | BIGINT UNSIGNED | Yes | FK | Source supplier snapshot reference |
| batch_number | VARCHAR(100) | No | INDEX | Manufacturer/supplier batch |
| quantity_received | INT UNSIGNED | No |  | Original received quantity |
| quantity_remaining | INT UNSIGNED | No | INDEX | Current batch balance |
| purchase_cost | DECIMAL(15,2) | No |  | Unit cost for this batch |
| manufacture_date | DATE | Yes |  | Optional |
| expiry_date | DATE | No | INDEX | Batch expiry |
| received_date | DATE | No | INDEX | Date stock entered inventory |
| status | VARCHAR(30) | No | INDEX | Active / Depleted / Expired / Quarantined if later needed |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `medicine_id` → `medicines.id`
- `purchase_item_id` → `purchase_items.id`
- `supplier_id` → `suppliers.id`

## Important Rules

- One medicine may have many batches.
- A batch belongs to one medicine.
- Expiry is determined from `expiry_date`.
- `quantity_remaining` must never become negative.
- Expired batches must not be used for normal sales.
- Depleted batches remain historically available.
- Batch quantity should change only through controlled inventory operations.

## Unique Constraint Direction

Possible composite uniqueness:

`medicine_id + batch_number + expiry_date`

However, this should be confirmed against actual supplier data before enforcing strictly.

---

# 15. Inventory Calculation Strategy

The MVP should use a practical hybrid approach.

## Authoritative Batch Balance

`medicine_batches.quantity_remaining`

acts as the current available quantity for each batch.

## Medicine Current Stock

Current stock for a medicine is calculated as:

```text
SUM(quantity_remaining)
for valid inventory batches
```

Expired stock may still physically exist but must not count as normal saleable stock.

## Stock Movement Ledger

Every meaningful increase or decrease should also be recorded in `stock_movements`.

This provides:

- current operational balance through batch quantities;
- traceability through movements.

---

# 16. Table: stock_movements

## Purpose

Stores the inventory movement ledger.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| medicine_id | BIGINT UNSIGNED | No | FK | Affected medicine |
| medicine_batch_id | BIGINT UNSIGNED | Yes | FK | Affected batch |
| user_id | BIGINT UNSIGNED | Yes | FK | Responsible user |
| movement_type | VARCHAR(40) | No | INDEX | PURCHASE_RECEIPT, SALE, ADJUSTMENT, EXPIRED, DAMAGED, RETURN |
| direction | VARCHAR(10) | No |  | IN / OUT |
| quantity | INT UNSIGNED | No |  | Absolute movement quantity |
| reference_type | VARCHAR(50) | Yes | INDEX | Purchase, Sale, Adjustment, etc. |
| reference_id | BIGINT UNSIGNED | Yes | INDEX | Related record ID |
| reference_number | VARCHAR(100) | Yes | INDEX | Human-readable reference |
| notes | TEXT | Yes |  | Reason/context |
| occurred_at | TIMESTAMP | No | INDEX | Business event time |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `medicine_id` → `medicines.id`
- `medicine_batch_id` → `medicine_batches.id`
- `user_id` → `users.id`

## Movement Types

Suggested MVP values:

- `PURCHASE_RECEIPT`
- `SALE`
- `ADJUSTMENT_IN`
- `ADJUSTMENT_OUT`
- `EXPIRED`
- `DAMAGED`
- `RETURN_IN`
- `RETURN_OUT`

Only approved workflows should expose these operationally.

## Rules

- Movement quantity must be greater than zero.
- Movement records should not be freely edited or deleted.
- Each completed stock-affecting event should create appropriate movement records.

---

# 17. Table: customers

## Purpose

Stores optional customer records.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| name | VARCHAR(150) | No | INDEX | Customer name |
| phone | VARCHAR(30) | Yes | INDEX | Phone number |
| email | VARCHAR(150) | Yes |  | Email |
| address | TEXT | Yes |  | Address |
| notes | TEXT | Yes |  | Optional notes |
| status | VARCHAR(20) | No | INDEX | Active / Inactive |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Rules

- Customer is optional for ordinary walk-in sales.
- Customers with transaction history should not be casually deleted.

---

# 18. Table: prescriptions

## Purpose

Stores pharmacy-facing prescription headers.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| customer_id | BIGINT UNSIGNED | Yes | FK | Optional patient/customer |
| created_by | BIGINT UNSIGNED | No | FK | User who recorded prescription |
| prescription_reference | VARCHAR(80) | No | UNIQUE | System-generated |
| prescriber_name | VARCHAR(150) | No |  | Prescriber |
| prescription_date | DATE | No | INDEX | Prescription date |
| status | VARCHAR(30) | No | INDEX | Pending / Processing / Dispensed / Cancelled |
| notes | TEXT | Yes |  | General notes |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `customer_id` → `customers.id`
- `created_by` → `users.id`

## Rules

- Customer may be nullable.
- Prescription reference must be unique.
- Final dispensed prescription records should not be casually deleted.

---

# 19. Table: prescription_items

## Purpose

Stores medicine lines belonging to prescriptions.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| prescription_id | BIGINT UNSIGNED | No | FK | Parent prescription |
| medicine_id | BIGINT UNSIGNED | No | FK | Prescribed medicine |
| quantity | INT UNSIGNED | No |  | Prescribed quantity |
| dosage_instructions | VARCHAR(255) | Yes |  | Instructions |
| duration | VARCHAR(100) | Yes |  | Human-readable duration |
| notes | TEXT | Yes |  | Item notes |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `prescription_id` → `prescriptions.id`
- `medicine_id` → `medicines.id`

---

# 20. Table: sales

## Purpose

Stores sale transaction headers.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| customer_id | BIGINT UNSIGNED | Yes | FK | Nullable for walk-in sale |
| user_id | BIGINT UNSIGNED | No | FK | Cashier/user processing sale |
| prescription_id | BIGINT UNSIGNED | Yes | FK | Optional related prescription |
| sale_reference | VARCHAR(80) | No | UNIQUE | System-generated |
| sale_date | TIMESTAMP | No | INDEX | Sale date/time |
| subtotal | DECIMAL(15,2) | No |  | Calculated |
| discount_amount | DECIMAL(15,2) | No |  | Default 0 |
| total_amount | DECIMAL(15,2) | No |  | Final total |
| payment_method | VARCHAR(30) | No | INDEX | Cash / Mobile Money / approved methods |
| amount_paid | DECIMAL(15,2) | No |  | Amount received |
| change_amount | DECIMAL(15,2) | No |  | Change where applicable |
| status | VARCHAR(30) | No | INDEX | Completed / Cancelled / Refunded |
| notes | TEXT | Yes |  | Optional notes |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `customer_id` → `customers.id`
- `user_id` → `users.id`
- `prescription_id` → `prescriptions.id`

## Rules

- Customer may be null.
- Completed sales must contain at least one sale item.
- Completed sales should not be edited as normal CRUD data.
- Sale completion must reduce stock atomically.
- Expired or insufficient stock must block completion.

---

# 21. Table: sale_items

## Purpose

Stores individual medicines sold within a sale.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| sale_id | BIGINT UNSIGNED | No | FK | Parent sale |
| medicine_id | BIGINT UNSIGNED | No | FK | Medicine |
| medicine_batch_id | BIGINT UNSIGNED | Yes | FK | Batch used |
| quantity | INT UNSIGNED | No |  | Quantity sold |
| unit_price | DECIMAL(15,2) | No |  | Selling price snapshot |
| line_total | DECIMAL(15,2) | No |  | quantity × price |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `sale_id` → `sales.id`
- `medicine_id` → `medicines.id`
- `medicine_batch_id` → `medicine_batches.id`

## Important Rule

The sale item stores price at the time of sale.

Future changes to `medicines.selling_price` must not alter historical sales.

---

# 22. Batch Allocation During Sales

The MVP should be designed to support batch-aware stock reduction.

Recommended inventory strategy:

## FEFO Principle

Prefer:

**First Expiry, First Out**

Meaning the system should sell from the earliest valid expiry batch first.

Example:

```text
Medicine: Panadol 500mg

Batch A
Expiry: 2026-12-31
Quantity: 20

Batch B
Expiry: 2027-05-31
Quantity: 50
```

A sale should normally consume Batch A before Batch B.

## Implementation Direction

The later Laravel backend may:

- allocate quantities across one or more batches;
- create multiple sale-item batch allocations if required.

### Important Design Consideration

If one sale line can consume stock from several batches, a more normalized future design would introduce:

`sale_item_batches`

For MVP simplicity, one of two approaches may be chosen during backend design:

### Option A — Split Sale Items by Batch

Create multiple `sale_items` rows for the same medicine when more than one batch is needed.

### Option B — Add `sale_item_batches`

Use:

```text
sale_items
  └── sale_item_batches
       └── medicine_batches
```

**Recommended long-term design: Option B.**

If implementation complexity must remain minimal for Version 1, Option A is acceptable.

The final choice should be frozen before Laravel migrations are generated.

---

# 23. Recommended Optional Table: sale_item_batches

## Status

**Recommended for cleaner inventory traceability, but may be omitted from the simplest MVP implementation.**

## Purpose

Maps sale item quantities to actual medicine batches.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| sale_item_id | BIGINT UNSIGNED | No | FK | Sale item |
| medicine_batch_id | BIGINT UNSIGNED | No | FK | Batch consumed |
| quantity | INT UNSIGNED | No |  | Quantity taken from batch |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Recommended Decision

If the Laravel implementation will automatically enforce FEFO across multiple batches, include this table.

This provides cleaner traceability than storing a single `medicine_batch_id` directly on `sale_items`.

---

# 24. Table: receipts

## Purpose

Stores receipt identity and printable receipt metadata.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| sale_id | BIGINT UNSIGNED | No | FK UNIQUE | One receipt per sale in MVP |
| receipt_number | VARCHAR(80) | No | UNIQUE | Human-readable receipt number |
| issued_by | BIGINT UNSIGNED | No | FK | User |
| issued_at | TIMESTAMP | No | INDEX | Receipt time |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Relationships

- `sale_id` → `sales.id`
- `issued_by` → `users.id`

## Design Note

Receipt line content should normally be derived from the associated sale and sale items.

Avoid duplicating all sale details into the receipt table unless legally or technically necessary.

---

# 25. Table: system_settings

## Purpose

Stores basic configurable pharmacy information.

## Recommended MVP Design

A single settings record is sufficient for the single-organization MVP.

## Columns

| Column | Type Direction | Null | Key | Notes |
|---|---|---:|---|---|
| id | BIGINT UNSIGNED | No | PK | Internal identifier |
| pharmacy_name | VARCHAR(180) | No |  | Business name |
| logo_path | VARCHAR(255) | Yes |  | Logo |
| phone | VARCHAR(30) | Yes |  | Contact phone |
| email | VARCHAR(150) | Yes |  | Contact email |
| address | TEXT | Yes |  | Address |
| currency_code | VARCHAR(10) | No |  | UGX |
| receipt_header | TEXT | Yes |  | Optional header |
| receipt_footer | TEXT | Yes |  | Optional footer |
| default_low_stock_threshold | INT UNSIGNED | Yes |  | Optional global fallback |
| expiry_warning_days | INT UNSIGNED | No |  | e.g. 90 |
| created_at | TIMESTAMP | Yes |  | Laravel timestamp |
| updated_at | TIMESTAMP | Yes |  | Laravel timestamp |

## Rules

- MVP expects one active settings record.
- Medicine-specific `reorder_level` overrides any generic default.

---

# 26. Recommended Status Values

Statuses should be controlled consistently.

## users.status

- Active
- Inactive

## medicine_categories.status

- Active
- Inactive

## medicines.status

- Active
- Inactive

## suppliers.status

- Active
- Inactive

## medicine_batches.status

Suggested:

- Active
- Depleted
- Expired

Optional later:

- Quarantined

## purchases.status

- Draft
- Received
- Cancelled

## prescriptions.status

- Pending
- Processing
- Dispensed
- Cancelled

## sales.status

- Completed
- Cancelled
- Refunded

---

# 27. Derived Status Rules

Some UI statuses should not necessarily be stored directly.

## Stock Status

Derived from:

```text
current_stock
vs
reorder_level
```

Rules:

```text
current_stock = 0
→ Out of Stock

current_stock > 0
AND current_stock <= reorder_level
→ Low Stock

current_stock > reorder_level
→ In Stock
```

---

## Expiry Status

Derived from:

- current date;
- `medicine_batches.expiry_date`;
- `system_settings.expiry_warning_days`.

Example:

```text
expiry_date < today
→ Expired

expiry_date between today and warning threshold
→ Expiring Soon

expiry_date beyond warning threshold
→ Safe
```

Do not unnecessarily store these derived labels.

---

# 28. Reference Number Strategy

The system should generate readable references.

Suggested formats:

## Purchase

`PUR-2026-000001`

## Sale

`SAL-2026-000001`

## Receipt

`RCP-2026-000001`

## Prescription

`PRE-2026-000001`

## Stock Adjustment

`ADJ-2026-000001`

The exact sequence implementation will be decided during Laravel backend work.

References must be unique.

---

# 29. Monetary Data Rules

The primary currency is UGX.

Recommended database type:

`DECIMAL(15,2)`

Use fixed decimal types rather than floating-point fields.

Applies to:

- medicine selling price;
- purchase unit cost;
- purchase totals;
- sale unit price;
- sale totals;
- amount paid;
- change.

---

# 30. Date and Time Rules

Use proper date types.

Examples:

- `purchase_date` → DATE
- `expiry_date` → DATE
- `sale_date` → TIMESTAMP/DATETIME
- `received_at` → TIMESTAMP
- `occurred_at` → TIMESTAMP

Do not store dates as arbitrary strings.

---

# 31. Deletion and Foreign-Key Strategy

Recommended direction:

## Restrict Delete

Use restrictive behavior for historical records.

Examples:

- medicines referenced by sale items;
- suppliers referenced by purchases;
- users referenced by sales;
- purchases referenced by stock batches.

## Nullable Foreign Keys

Use `SET NULL` only where losing the active reference is acceptable but historical data must remain.

Example candidate:

- `customers` on old sales if customer deletion is ever permitted.

However, deactivation is preferred over deleting customers.

---

# 32. Soft Delete Strategy

Soft deletes should not be applied to every table automatically.

Potential candidates:

- medicines;
- suppliers;
- customers;
- users.

However, simple `status`-based deactivation may be enough for MVP.

Recommended MVP direction:

**Prefer status fields and avoid unnecessary soft-delete complexity until backend implementation confirms the need.**

---

# 33. Indexing Strategy

Indexes should support common searches and filters.

Recommended indexed columns include:

## medicines

- name
- generic_name
- status
- medicine_category_id

## medicine_batches

- medicine_id
- batch_number
- expiry_date
- status

## purchases

- purchase_reference
- supplier_id
- purchase_date
- status

## sales

- sale_reference
- customer_id
- user_id
- sale_date
- payment_method
- status

## stock_movements

- medicine_id
- medicine_batch_id
- movement_type
- occurred_at
- reference_number

## prescriptions

- prescription_reference
- customer_id
- prescription_date
- status

Indexes should be finalized based on actual query patterns.

---

# 34. Unique Constraints

Recommended unique fields:

- `roles.name`
- `roles.code`
- `users.email`
- `users.username` if used
- `medicine_categories.name`
- `purchases.purchase_reference`
- `prescriptions.prescription_reference`
- `sales.sale_reference`
- `receipts.receipt_number`
- `receipts.sale_id`

Potential composite uniqueness for medicine batches should be confirmed before enforcement.

---

# 35. Transaction Integrity Requirements

Critical backend operations must use database transactions.

## Stock Receiving Transaction

A single database transaction should include:

1. validate purchase;
2. create/update medicine batch;
3. update quantity remaining;
4. update purchase item received quantity;
5. mark purchase received where appropriate;
6. create stock movement;
7. record receiving user;
8. commit.

If any step fails:

**rollback all steps.**

---

## Sale Completion Transaction

A single database transaction should include:

1. validate cart;
2. verify stock availability;
3. verify non-expired stock;
4. create sale;
5. create sale items;
6. allocate sale quantities to batches;
7. reduce batch quantities;
8. create stock movements;
9. create receipt;
10. update prescription status if applicable;
11. commit.

If any step fails:

**rollback all steps.**

This rule is critical to preventing inventory inconsistency.

---

# 36. Stock Receiving Relationship Flow

```text
Supplier
   ↓
Purchase
   ↓
Purchase Item
   ↓
Stock Receiving
   ↓
Medicine Batch
   ↓
Stock Movement (IN)
   ↓
Current Stock increases
```

---

# 37. Sale Relationship Flow

```text
Customer (optional)
   ↓
Sale
   ↓
Sale Item
   ↓
Batch Allocation
   ↓
Medicine Batch quantity decreases
   ↓
Stock Movement (OUT)
   ↓
Receipt
```

---

# 38. Prescription Relationship Flow

```text
Customer
   ↓
Prescription
   ↓
Prescription Item
   ↓
Medicine
   ↓
Optional Sale
```

---

# 39. Low Stock Query Logic

Conceptually:

```sql
SUM(active_batch.quantity_remaining)
<= medicines.reorder_level
```

Only appropriate inventory quantities should be included.

Expired batches should not count as normal saleable stock.

---

# 40. Expiry Alert Query Logic

Conceptually:

```text
Expired:
expiry_date < current_date

Expiring Soon:
expiry_date >= current_date
AND
expiry_date <= current_date + expiry_warning_days
```

The warning threshold should come from `system_settings`.

---

# 41. Saleable Stock Logic

A batch is saleable only when:

- medicine is Active;
- batch quantity remaining > 0;
- batch is not expired;
- batch is not otherwise blocked.

Saleable medicine quantity is the sum of saleable batch quantities.

---

# 42. Reporting Data Sources

## Sales Report

Primary tables:

- `sales`
- `sale_items`
- `users`
- `customers`

## Stock Report

Primary tables:

- `medicines`
- `medicine_batches`
- `medicine_categories`

## Low Stock Report

Primary tables:

- `medicines`
- `medicine_batches`

## Expiry Report

Primary tables:

- `medicine_batches`
- `medicines`
- `medicine_categories`

## Purchase Report

Primary tables:

- `purchases`
- `purchase_items`
- `suppliers`

## Stock Movement Report

Primary tables:

- `stock_movements`
- `medicines`
- `medicine_batches`
- `users`

---

# 43. UI-to-Database Mapping

This section prevents UI fields from drifting away from the data model.

## Medicine Form

UI Field → Database

- Medicine Name → `medicines.name`
- Generic Name → `medicines.generic_name`
- Category → `medicines.medicine_category_id`
- Dosage Form → `medicines.dosage_form`
- Strength → `medicines.strength`
- Unit → `medicines.unit`
- Selling Price → `medicines.selling_price`
- Reorder Level → `medicines.reorder_level`
- Description → `medicines.description`
- Status → `medicines.status`

Not editable here:

- Current Stock
- Batch Number
- Expiry Date
- Purchase Cost

---

# 44. Purchase Form Mapping

## Purchase Header

- Supplier → `purchases.supplier_id`
- Purchase Date → `purchases.purchase_date`
- Supplier Invoice → `purchases.supplier_invoice_number`
- Notes → `purchases.notes`

## Purchase Item

- Medicine → `purchase_items.medicine_id`
- Quantity → `purchase_items.quantity_ordered`
- Unit Cost → `purchase_items.unit_cost`
- Batch Number → `purchase_items.batch_number`
- Expiry Date → `purchase_items.expiry_date`
- Manufacture Date → `purchase_items.manufacture_date`

Calculated:

- Line Total
- Purchase Subtotal
- Total Amount

---

# 45. POS Form Mapping

## Sale Header

- Customer → `sales.customer_id`
- Payment Method → `sales.payment_method`
- Prescription → `sales.prescription_id`
- Notes → `sales.notes`

## Cart Item

- Medicine → `sale_items.medicine_id`
- Quantity → `sale_items.quantity`
- Unit Price → `sale_items.unit_price`
- Line Total → `sale_items.line_total`

Calculated:

- Subtotal
- Discount
- Total
- Change

The backend determines actual batch allocation.

---

# 46. Prescription Form Mapping

## Header

- Customer → `prescriptions.customer_id`
- Prescriber → `prescriptions.prescriber_name`
- Prescription Date → `prescriptions.prescription_date`
- Notes → `prescriptions.notes`

## Items

- Medicine → `prescription_items.medicine_id`
- Quantity → `prescription_items.quantity`
- Dosage → `prescription_items.dosage_instructions`
- Duration → `prescription_items.duration`
- Notes → `prescription_items.notes`

---

# 47. Customer Form Mapping

- Name → `customers.name`
- Phone → `customers.phone`
- Email → `customers.email`
- Address → `customers.address`
- Notes → `customers.notes`
- Status → `customers.status`

---

# 48. Supplier Form Mapping

- Supplier Name → `suppliers.name`
- Contact Person → `suppliers.contact_person`
- Phone → `suppliers.phone`
- Email → `suppliers.email`
- Address → `suppliers.address`
- Notes → `suppliers.notes`
- Status → `suppliers.status`

---

# 49. User Form Mapping

- Name → `users.name`
- Email → `users.email`
- Phone → `users.phone`
- Username → `users.username`
- Role → `users.role_id`
- Password → `users.password`
- Profile Image → `users.profile_image`
- Status → `users.status`

---

# 50. Settings Form Mapping

- Pharmacy Name → `system_settings.pharmacy_name`
- Logo → `system_settings.logo_path`
- Phone → `system_settings.phone`
- Email → `system_settings.email`
- Address → `system_settings.address`
- Currency → `system_settings.currency_code`
- Receipt Header → `system_settings.receipt_header`
- Receipt Footer → `system_settings.receipt_footer`
- Low Stock Default → `system_settings.default_low_stock_threshold`
- Expiry Warning Days → `system_settings.expiry_warning_days`

---

# 51. Data That Must Be Calculated Instead of Manually Stored

The following should generally be calculated:

- current total medicine stock;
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
- recent activity metrics.

This reduces inconsistent duplicate data.

---

# 52. Snapshot Data Principle

Some values should deliberately be copied into transaction records to preserve history.

Examples:

## Sale Item Unit Price

Must remain:

`unit_price`

even if the medicine's current selling price later changes.

## Purchase Item Unit Cost

Must remain:

`unit_cost`

even if future batches have different costs.

This is intentional historical duplication.

---

# 53. Recommended Laravel Model Relationships

Conceptual Eloquent relationships:

## Role

- hasMany Users

## User

- belongsTo Role
- hasMany Sales
- hasMany CreatedPurchases
- hasMany ReceivedPurchases
- hasMany StockMovements
- hasMany Prescriptions

## MedicineCategory

- hasMany Medicines

## Medicine

- belongsTo MedicineCategory
- hasMany PurchaseItems
- hasMany MedicineBatches
- hasMany SaleItems
- hasMany PrescriptionItems
- hasMany StockMovements

## Supplier

- hasMany Purchases
- hasMany MedicineBatches

## Purchase

- belongsTo Supplier
- belongsTo CreatedBy User
- belongsTo ReceivedBy User
- hasMany PurchaseItems

## PurchaseItem

- belongsTo Purchase
- belongsTo Medicine
- hasOne or hasMany MedicineBatch depending on receiving policy

## MedicineBatch

- belongsTo Medicine
- belongsTo PurchaseItem
- belongsTo Supplier
- hasMany StockMovements

## Customer

- hasMany Sales
- hasMany Prescriptions

## Prescription

- belongsTo Customer
- belongsTo CreatedBy User
- hasMany PrescriptionItems
- mayHaveOne/Many Sales depending on future rules

## Sale

- belongsTo Customer
- belongsTo User
- belongsTo Prescription
- hasMany SaleItems
- hasOne Receipt

## SaleItem

- belongsTo Sale
- belongsTo Medicine
- belongsTo MedicineBatch OR hasMany SaleItemBatches

## Receipt

- belongsTo Sale
- belongsTo IssuedBy User

---

# 54. Recommended Migration Order

Laravel migrations should be created in dependency-safe order.

Recommended sequence:

1. roles
2. users
3. medicine_categories
4. medicines
5. suppliers
6. customers
7. purchases
8. purchase_items
9. medicine_batches
10. prescriptions
11. prescription_items
12. sales
13. sale_items
14. sale_item_batches if used
15. receipts
16. stock_movements
17. system_settings

The final Laravel migration timestamps should preserve dependency order.

---

# 55. Seeder Direction

Initial seeders should include only useful development data.

## Required

### Roles

- Administrator
- Pharmacist
- Cashier

### Initial Administrator

A development/default administrator may be seeded during backend integration.

Credentials must not be hardcoded insecurely for production.

### System Settings

Seed default values such as:

- Currency: UGX
- Expiry warning period

## Demo Data

Optional development seed data may include:

- medicine categories;
- medicines;
- suppliers;
- customers.

Demo data must remain clearly separated from production assumptions.

---

# 56. Data Integrity Examples

## Example 1 — Medicine Price Change

If Panadol selling price changes from:

`UGX 2,000`

to:

`UGX 2,500`

old sale items must retain:

`UGX 2,000`

if that was their historical selling price.

---

## Example 2 — Supplier Deactivation

If a supplier becomes inactive:

- historical purchases remain visible;
- the supplier should not disappear from old purchases;
- the supplier may be blocked from new procurement transactions.

---

## Example 3 — User Deactivation

If a cashier leaves the pharmacy:

- old sales must still show that user's name;
- the user should no longer be allowed to log in.

---

# 57. Concurrency Considerations

During sale completion, the backend must prevent two users from selling the same remaining stock simultaneously.

Recommended later Laravel/database strategies may include:

- transactions;
- row locking;
- `lockForUpdate()`;
- rechecking stock inside the transaction.

This is especially important in POS.

---

# 58. Validation at Database Level

Where practical, the database should reinforce application validation.

Examples:

- foreign keys;
- unique references;
- non-null required fields;
- unsigned quantity fields;
- suitable decimal precision.

Application-level validation is still required.

---

# 59. Future Branch Expansion Readiness

Multi-branch support is not part of MVP.

However, future expansion may add:

- `branches`
- `branch_id` on inventory;
- branch-level batches;
- branch-level purchases;
- branch-level sales;
- branch-level users;
- stock transfers.

The current model should avoid unnecessary assumptions that permanently prevent this.

Do NOT add `branch_id` to all MVP tables yet.

---

# 60. Future SaaS Expansion Readiness

Multi-tenancy is not part of MVP.

Future SaaS conversion may add:

- `organizations`
- tenant scoping;
- subscriptions;
- organization settings;
- organization users.

Do NOT implement tenant columns prematurely.

---

# 61. Tables Explicitly Not Included in MVP

The following tables should not be introduced unless scope changes:

- branches
- organizations
- tenants
- subscriptions
- payroll
- accounting_ledgers
- insurance_claims
- deliveries
- riders
- hospitals
- doctors
- laboratories
- tax_integrations
- loyalty_points
- marketing_campaigns

---

# 62. Database Security Principles

During Laravel implementation:

- passwords must be hashed;
- mass assignment must be controlled;
- authorization must be server-side;
- direct ID manipulation must not bypass permissions;
- validation must occur before persistence;
- sensitive query logic must respect roles.

---

# 63. Data Retention Philosophy

Business-critical transaction history should remain available.

Examples:

- purchases;
- sales;
- receipts;
- stock movements;
- prescriptions.

Deletion should not be used merely to hide mistakes.

Corrections should use controlled workflows.

---

# 64. Database Design Audit Checklist

Before Laravel migrations are created, verify:

## Core Structure

- roles are correct;
- user relationships are correct;
- medicine categories exist;
- medicine batches are separate from medicines;
- suppliers and purchases are linked;
- purchase items support stock receiving;
- customers are optional on sales;
- prescriptions support multiple medicines;
- sales support multiple items;
- receipts link to sales;
- stock movements preserve traceability.

## Inventory

- current stock is not stored on medicines;
- expiry is batch-based;
- negative stock cannot occur;
- expired stock is not saleable;
- stock receiving increases batches;
- sales reduce batches.

## Transactions

- completed sales are immutable by default;
- completed purchases are protected;
- transaction operations will use database transactions.

## UI Alignment

- every form field has a valid data source;
- every table column is either stored or derived;
- no UI field depends on nonexistent data.

---

# 65. Proposed Final MVP Entity List

## Authentication / Administration

- Role
- User

## Inventory

- MedicineCategory
- Medicine
- MedicineBatch
- StockMovement

## Procurement

- Supplier
- Purchase
- PurchaseItem

## Customer / Pharmacy

- Customer
- Prescription
- PrescriptionItem

## Sales

- Sale
- SaleItem
- Receipt

## Configuration

- SystemSetting

## Recommended Optional Technical Entity

- SaleItemBatch

---

# 66. Final Database Design Summary

The Pharmacy Management System database is centered around one key principle:

**medicine inventory must be controlled through batches and traceable stock movements rather than through arbitrary stock fields.**

The principal operational flow is:

```text
Supplier
→ Purchase
→ Purchase Item
→ Medicine Batch
→ Stock
→ Sale
→ Sale Item
→ Receipt
```

while the pharmacy workflow is:

```text
Customer
→ Prescription
→ Prescription Item
→ Medicine
→ Optional Sale
```

The design prioritizes:

- batch-level expiry;
- purchase traceability;
- inventory integrity;
- historical sales accuracy;
- user accountability;
- Laravel compatibility;
- future extensibility.

---

# 67. Approval Status

**Status:** Initial Database Design — Ready for Review

Once approved, this document becomes the authoritative data-model reference for the Pharmacy Management System MVP.

The next architecture document is:

**`UI_UX_SYSTEM.md`**

That document will define the visual and interaction system, including:

- layout;
- sidebar;
- header;
- typography;
- spacing;
- cards;
- tables;
- forms;
- buttons;
- badges;
- modals;
- filters;
- pagination;
- toasts;
- responsive behavior;
- CRUD interaction rules;
- role-aware UI behavior.
