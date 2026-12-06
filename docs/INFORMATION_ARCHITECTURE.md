# INFORMATION_ARCHITECTURE.md

## Pharmacy Management System

**Document Type:** Information Architecture  
**Project:** Pharmacy Management System  
**Primary Market:** Uganda  
**Planned Backend:** PHP / Laravel  
**Current Development Mode:** UI/UX Template First  
**Supported MVP Roles:** Administrator, Pharmacist, Cashier  
**Parent Documents:** `PRODUCT_VISION.md`, `MVP_SCOPE.md`, `ROLE_PERMISSION_MATRIX.md`

---

# 1. Document Purpose

## Branch Context (Phase 13)

`Administration → Branches` is Administrator-only. The global topbar exposes the active branch: Administrators may switch active branches; Pharmacists and Cashiers see their assigned branch as read-only context.

This document defines the structural organization of the Pharmacy Management System.

It translates the approved product vision, MVP scope, and role permissions into a concrete application structure.

It defines:

- sidebar navigation groups;
- page hierarchy;
- module relationships;
- page purposes;
- role-based page visibility;
- primary actions;
- secondary actions;
- table structures;
- form structures;
- filters;
- search behavior;
- page relationships;
- navigation destinations;
- cross-module links;
- expected empty states;
- expected modal/page interactions.

This document is the authoritative source for how users move through the application.

---

# 2. Information Architecture Principles

The application must follow these principles.

## 2.1 Task-Oriented Navigation

Navigation should reflect how pharmacy staff think about their work.

Users should find features under logical operational groups such as:

- Inventory
- Procurement
- Sales
- Pharmacy
- Alerts
- Reports
- Administration

---

## 2.2 Role-Aware Navigation

Each role should see only the modules required for that role.

The sidebar must not display inaccessible modules simply for visual consistency.

---

## 2.3 Predictable Page Structure

Pages that perform similar functions should use similar layouts.

Typical listing pages should follow:

Page Header  
→ Primary Action  
→ Search / Filters  
→ Data Table  
→ Pagination

---

## 2.4 Minimal Navigation Depth

Important workflows should generally be reachable within two or three interactions from the sidebar.

Avoid deeply nested page structures.

---

## 2.5 Context-Preserving Navigation

When navigating to detail or edit pages:

- the user should understand where they came from;
- the correct sidebar group should remain active;
- breadcrumbs or contextual back navigation may be used where appropriate.

---

# 3. Global Navigation Structure

The proposed application navigation is:

```text
Dashboard

Inventory
 ├── Medicines
 ├── Categories
 ├── Current Stock
 └── Stock Movements

Procurement
 ├── Suppliers
 └── Purchases

Sales
 ├── Point of Sale
 ├── Sales History
 └── Receipts

Pharmacy
 └── Prescriptions

Customers

Alerts
 ├── Low Stock
 └── Expiry Alerts

Reports

Administration
 ├── Branches
 └── Users

Profile

System Settings
```

Medicine batches are intentionally treated as a contextual inventory entity rather than necessarily appearing as a permanent sidebar item.

They should be accessible through:

- medicine details;
- current stock;
- purchases;
- expiry alerts;
- batch detail links.

---

# 4. Global Page Anatomy

Most pages should follow a shared structure.

## 4.1 Header Area

May contain:

- Page Title
- Page Description
- Breadcrumb
- Primary Action Button

Example:

```text
Medicines
Manage medicine catalog and pricing.

[ + Add Medicine ]
```

---

## 4.2 Search and Filter Area

Should contain only useful filters.

Examples:

- Search
- Category
- Status
- Stock Status
- Date Range
- Supplier
- Cashier
- Reset Filters

---

## 4.3 Content Area

May include:

- summary cards;
- data table;
- charts where justified;
- forms;
- detail panels;
- alerts.

---

## 4.4 Pagination

All long business-data tables should use the shared pagination pattern.

---

# 5. Dashboard Architecture

## Route Concept

`/dashboard`

## Purpose

Provide role-specific operational visibility and quick access to common tasks.

## Administrator Dashboard

### Summary Cards

Possible cards:

- Total Medicines
- Low Stock
- Expiring Soon
- Today's Sales
- Purchase Summary

### Dashboard Sections

- Recent Sales
- Recent Purchases
- Low Stock Alerts
- Expiry Alerts
- Top Selling Medicines
- Quick Actions

### Quick Actions

- Add Medicine
- Add Supplier
- Record Purchase
- Open POS
- View Reports
- Manage Users

---

## Pharmacist Dashboard

### Summary Cards

- Medicines
- Low Stock
- Expiring Soon
- Prescriptions
- Today's Sales

### Sections

- Expiry Alerts
- Low Stock
- Recent Prescriptions
- Recent Sales
- Quick Actions

### Quick Actions

- Add Medicine
- Add Prescription
- View Stock
- Receive Stock
- Open POS

---

## Cashier Dashboard

### Summary Cards

- Today's Sales
- Transactions
- Receipts
- Low Stock Awareness

### Sections

- Recent Sales
- Recent Receipts
- Quick Actions

### Quick Actions

- New Sale
- Add Customer
- Sales History
- Receipts

---

# 6. Inventory Navigation Group

The Inventory group contains:

- Medicines
- Categories
- Current Stock
- Stock Movements

The Inventory group should remain expanded when a user is inside any of these pages or related sub-pages.

---

# 7. Medicines Page

## Route Concept

`/medicines`

## Purpose

Manage the core medicine catalog.

## Role Visibility

Administrator: Add / Edit / View / Activate-Deactivate (no delete)  
Pharmacist: Add / Edit / View  
Cashier: View

## Primary Action

Administrator / Pharmacist:

`+ Add Medicine` (with `Import CSV` and `Download Template`)

Cashier:

No Create button.

## Search

Search by:

- medicine name;
- generic name;
- strength.

## Filters

- Category (the organization's Active categories; this is the Cashier's only use of categories)
- Medicine Status
- Stock Status (shown disabled until stock is tracked, L11)
- Reset Filters

## Table Columns (as built, following the frozen screen)

- Medicine (name, with the generic name underneath)
- Category
- Dosage / Strength
- Unit
- Selling Price
- Current Stock (a dash until L11)
- Stock Status (a dash until L11)
- Medicine Status
- Actions

## Row Actions

Administrator:

- View
- Edit
- Activate / Deactivate
- View Stock

Pharmacist:

- View
- Edit
- View Stock

Cashier:

- View
- View Stock

There is no Delete (plan D12): a medicine is retired by deactivation. Batches are reached from the details page (since L10) and from stock (L11), not from a row button.

---

# 8. Add Medicine

## Route / Interaction Concept

`/medicines/create`

or reusable modal if the UI system later approves modal-based creation.

## Fields

- Medicine Name
- Generic Name
- Category
- Dosage Form
- Strength
- Unit
- Selling Price
- Reorder Level
- Description
- Status

## Important Exclusions

Do not include:

- batch number;
- expiry date;
- purchase cost;
- received quantity;

because these belong to stock receiving / medicine batch context.

---

# 9. Medicine Details

## Route Concept

`/medicines/{id}`

## Purpose

Provide complete contextual information about a medicine.

## Sections (as built, following the frozen screen)

### Catalog Information

- Category
- Dosage Form
- Strength
- Unit
- Selling Price
- Reorder Level
- Medicine Status
- Last Updated
- Description

### Batch / Expiry Context

The first four batches of the active branch: Batch Number, Quantity Remaining, Expiry Date, Expiry Status (Expired, Expiring Soon or Safe, from `system_settings.expiry_warning_days` and today in Africa/Kampala). Since L10 (plan D17) the batches with stock come first, nearest expiry first, then the depleted ones (a deliberate difference from the prototype's received order), and "Safe" replaces the prototype's "In Stock" label (same green badge). Every role sees the same table. With no batch: "No stock batches". There is no Purchase Cost column and no Recent Stock Movements list on this page (movements are on the Stock Movements page).

### Stock Summary

- Current Saleable Stock
- Stock Status
- Number of Batches
- Nearest Valid Expiry

Since L10, Number of Batches counts every batch of the active branch and Nearest Valid Expiry is the earliest expiry among batches with stock that have not expired (a dash when none). Since L11A (plan D18) all four figures come from the one stock rule (`App\Support\CurrentStock`), so they equal Current Stock and Stock Details: Current Saleable Stock is the active branch's non-expired balance and Stock Status follows the reorder level.

## Actions

- Back to Medicines
- Edit Medicine (Administrator, Pharmacist)
- Activate / Deactivate (Administrator)
- View Stock (opens Stock Details, `/stock/{id}`, since L11A)

---

# 10. Edit Medicine

## Route Concept

`/medicines/{id}/edit`

or edit modal.

## Requirement

The form must load all current editable values from the selected medicine.

The edit form must not display values belonging to another medicine.

---

# 11. Categories Page

## Route Concept

`/categories`

## Purpose

Organize medicines into manageable business categories.

## Role Visibility

Administrator: Full  
Pharmacist: View  
Cashier: No access (no standalone Categories page; a category filter on Medicines is contextual and was built in L5). Corrected in L4 to follow `ROLE_PERMISSION_MATRIX.md` section 8, which ranks higher.

## Primary Action

Administrator:

`+ Add Category`

## Search

- Category Name

## Filters

- Status

## Table Columns

- Category
- Description
- Medicine Count
- Status
- Actions

## Actions

Administrator:

- View
- Edit
- Activate / Deactivate
- Delete where safe

Pharmacist / Cashier:

- View

---

# 12. Current Stock Page

## Route Concept

`/stock`

## Purpose

Provide a real-time operational view of current medicine availability.

## Role Visibility

Administrator: Full  
Pharmacist: View  
Cashier: View

All roles see the active branch only (built in L11A, plan D18, following the frozen screen; this section was corrected to it).

## Search

- Medicine
- Generic Name

## Filters

- Category (every category of the organization)
- Stock Status (In Stock, Low Stock, Out of Stock)
- Expiry State (Safe, Expiring Soon, Expired Stock Present)
- Reset Filters

## Summary Cards

- Total Saleable Units (Active medicines)
- Low Stock Medicines (Active medicines)
- Out of Stock Medicines (Active medicines)
- Expiring Batches (batches with stock, Expiring Soon)
- Expired Quantity (units in expired batches)

## Table Columns

- Medicine (with the generic name)
- Category
- Saleable Stock
- Reorder Level
- Stock Status
- Batches
- Nearest Valid Expiry
- Expiry Risk (No Stock, Expired Stock Present, Expiring Soon, Safe)
- Actions

5 per page, by name, Previous / Next; inactive medicines are listed. With no row, one row says "No medicines have been added yet." or "No medicines match the selected filters." (an approved addition).

## Actions

Every role:

- View Stock Details
- View Medicine

There are no View Batches, View Movements or Adjust buttons here: batches open from Stock Details, movements are on the Stock Movements page, and Opening Stock and Adjust / Write Off are two Administrator buttons on Stock Details (L11B, plan D18).

---

# 13. Stock Details Page

## Route Concept

`/stock/{medicineId}`

## Purpose

Show stock for a single medicine broken down by batch.

## Sections (as built in L11A, following the frozen screen; this section was corrected to it)

Header "<Medicine> — Stock Details", "Batch visibility for <branch>.", Back to Current Stock. Every role, the active branch only.

### Batch Visibility

Columns:

- Batch Number
- Quantity Received (not for the Cashier)
- Received Date (not for the Cashier)
- Quantity Remaining
- Expiry Date
- Expiry Status
- Availability (Available / Depleted)
- Purchase Cost (not for the Cashier)
- Actions (opens the Batch Details modal)

Expiry first, the id breaking ties, 10 per page (an approved addition; the summary covers every batch). With no batch: "No stock batches have been recorded for this medicine at this branch."

### Stock Summary

- Branch
- Category
- Saleable Stock
- Physical Remaining Quantity
- Reorder Level
- Stock Status
- Number of Batches
- Nearest Valid Expiry

With expired stock: "N expired unit(s) excluded from saleable stock." Then View Medicine.

### Batch Details modal

Medicine, Batch Number, Branch, Quantity Received, Received Date, Manufacture Date, Quantity Remaining, Expiry Date, Expiry Status, Availability, Saleability (stock, not expired, medicine Active), Supplier, Purchase Reference, Purchase Cost. The Cashier gets none of Quantity Received, Received Date, Manufacture Date, Supplier, Purchase Reference and Purchase Cost. A batch without a supplier or purchase (Opening Stock, L11B) shows a dash.

There is no Movement History section (frozen): movements are on the Stock Movements page.

---

# 14. Stock Movements Page

## Route Concept

`/stock-movements`

## Purpose

Provide traceability of inventory changes.

## Role Visibility (as built in L11A, plan D18; this section was corrected to the frozen screen)

Administrator: View (the active branch)  
Pharmacist: View (the active branch)  
Cashier: No access (403, no sidebar entry)

The ledger is view-only; nothing edits or deletes a movement.

## Summary Cards

- Total Movements
- Units Moved In
- Units Moved Out
- Today's Movements

## Search

- Medicine and generic name
- Batch
- Reference
- User

## Filters

- Direction (Stock In, Stock Out)
- Movement Type (only the types present in the branch)
- Medicine
- Performed By (users with a movement in the branch)
- Date (All, Today, Last 7 Days, Last 30 Days, Custom Range) with From and To ("From date must be before the to date.")
- Reset Filters

## Table Columns

- Date / Time
- Medicine (with strength and dosage form)
- Batch
- Movement (type)
- Direction
- Quantity (with the unit)
- Reference (with the reference type under it)
- Performed By (with the role)
- Actions

Newest first, the id breaking ties, 10 per page with numbered pages.

## Actions

Administrator and Pharmacist:

- View (the Movement Details modal: Medicine, Batch Number, Branch, Movement Type, Direction, Quantity, Date / Time, Reference, Reference Type for the Administrator only, Performed By, Notes / Reason; View Batch, View Medicine)

---

# 15. Procurement Navigation Group

Contains:

- Suppliers
- Purchases

Visible to:

- Administrator
- Pharmacist

Not visible to:

- Cashier

---

# 16. Suppliers Page

## Route Concept

`/suppliers` (`suppliers.index`). Built in L6 as one page: Details, Add and Edit are **modals on the list** (the frozen screen has no supplier page; plan D13).

## Purpose

Manage supplier records and provide access to supplier purchase history (the Purchase History section of the Details modal shows the working branch's purchases since L9).

## Role Visibility

Administrator: Full  
Pharmacist: View  
Cashier: No Access (403, no sidebar item)

## Primary Action

Administrator:

`+ Add Supplier`, `Import CSV` and `Download Template`

## Summary Cards

Total Suppliers, Active Suppliers, Inactive Suppliers (the whole organization, whatever the filters are).

## Search

- Supplier Name
- Contact Person
- Phone
- Email

## Filters

- Status

## Table Columns

- Supplier (name, with the address under it)
- Contact Person
- Phone
- Email
- Status
- Last Updated
- Actions

There is no Purchase Count column until purchases exist (L9). 10 suppliers per page, ordered by name.

## Actions

Administrator:

- View (Details modal)
- Edit (Edit modal, also reachable from Details)
- Activate / Deactivate (confirmation dialog)

Pharmacist:

- View (Details modal)

There is no delete: a supplier is retired by deactivation (plan D13).

---

# 17. Supplier Details

## Route Concept

A modal on `/suppliers` (there is no `/suppliers/{id}` page).

## Sections

### Supplier Information

- Supplier Name
- Contact Person
- Phone (a `tel:` link)
- Email (a `mailto:` link)
- Address
- Notes
- Status
- Created Date
- Last Updated

### Purchase History

Since L9 the modal shows the working branch's purchases: Total Purchases (the exact UGX sum of RECEIVED purchases, a dash when there are none), Last Purchase Date (Received only) and a table of the newest 10 purchases of every status (reference as a link, date, amount, status). The prototype's notice is shown nowhere. Since L10 a received purchase counts in these figures (plan decisions D16 and D17).

---

# 18. Purchases Page

## Route Concept

`/purchases`

## Purpose

Manage procurement transactions from suppliers, in the ACTIVE branch (purchases are branch-owned; a purchase of another branch is never shown). Built in L9 as full pages (plan decision D16).

## Role Visibility

Administrator: Full (list, details, create, edit a Draft, cancel a Draft, receive stock)  
Pharmacist: View (list and details) and Receive Stock (since L10)  
Cashier: No Access

## Primary Action

Administrator:

`+ New Purchase`

## Search

- Purchase Reference
- Supplier

## Filters

- Supplier
- Status
- Date Range (From and To, on the purchase date)
- Reset Filters

The list is 8 per page, newest purchase date first, with a Previous / Next pager.

## Table Columns

- Purchase Reference
- Supplier
- Purchase Date
- Items
- Total Amount
- Status
- Actions

(Received By appears on the details page, not in the list: the frozen list has no such column.)

## Actions

Administrator:

- View (list). Edit Draft and Cancel Draft are on the details page.
- Receive Stock (a Draft row; opens the receive page, L10)

Pharmacist:

- View
- Receive Stock (a Draft row; L10)

---

# 19. Create Purchase

## Route Concept

`/purchases/create` (a Draft is edited at `/purchases/{id}/edit`, Administrator only)

## Sections

### Purchase Header

- Supplier
- Purchase Date
- Reference / Invoice Number
- Notes

### Purchase Items

Each row may contain:

- Medicine
- Quantity
- Purchase Unit Cost

The form has no batch number, expiry date or line total: batch information is captured on the Receive Stock page and saved on the batches only (L10), and line totals and the total are calculated by the server.

## Summary

- Subtotal
- Other approved amounts if later included
- Total

## Actions

- Add Item
- Remove Item
- Create Draft Purchase / Save Changes
- Cancel

---

# 20. Purchase Details

## Route Concept

`/purchases/{id}`

## Sections

### Purchase Information

- Reference
- Supplier
- Purchase Date
- Status
- Created By
- Received By
- Notes
- Total

### Purchase Items

- Medicine
- Quantity ordered and received
- Unit Cost
- Line Total
- Batches ("N Batch" / "N Batches"; View Batches opens the item's modal: batch number, units, branch, expiry)

### Receiving Status

- Not Received
- Partially Received if later supported (not built: quantities must total exactly the ordered quantity, plan D17)
- Received

### Actions

Depending on role and state:

- Edit Draft
- Receive Stock (a Draft only; Administrator and Pharmacist)
- Cancel Draft (a Draft only; one-way, never a delete)

There is no print view in the MVP.

---

# 21. Stock Receiving Page / Workflow

## Route Concept

`/purchases/{id}/receive`

## Purpose

Confirm the physical stock received against a purchase.

## Fields Per Item

- Medicine (with strength and dosage form) and the Ordered quantity
- One or more batch rows: Batch Number, Quantity, Manufacture Date (optional), Expiry Date
- Add Batch, remove a row (not the last one), and the running "Batch total: N / N"

Corrected in L10 to follow the frozen screen (plan D17): there is no Purchase Cost field (each batch takes the purchase line's unit cost snapshot), no Notes field and no "Save Draft"; the batch quantities of an item must total exactly the ordered quantity.

## Actions

- Receive Stock (after the confirm dialog "Receive Purchase?")
- Cancel (back to the purchase)

## Result

After confirmation, the conceptual flow is:

Purchase  
→ Medicine Batch  
→ Stock Increase  
→ Stock Movement

---

# 22. Sales Navigation Group

Contains:

- Point of Sale
- Sales History
- Receipts

Visible to all three roles.

---

# 23. Point of Sale Page

## Route Concept

`/pos`

## Purpose

Provide the fastest possible interface for completing medicine sales.

## Main Layout

Recommended two-column desktop layout:

### Left / Main Area

- Search Medicine
- Category Filter
- Product Results / Medicine Grid or List

### Right / Cart Area

- Selected Items
- Quantity
- Unit Price
- Line Total
- Remove
- Customer
- Payment Method
- Totals
- Complete Sale

## Product Result Information

- Medicine Name
- Strength
- Dosage Form
- Selling Price
- Available Quantity
- Stock Status

## POS Restrictions

Do not permit normal sale flow for:

- inactive medicine;
- zero stock;
- insufficient stock;
- expired stock.

---

# 24. POS Cart

Each cart item should display:

- Medicine
- Quantity
- Unit Price
- Total
- Remove action

## Totals

- Subtotal
- Grand Total

## Customer

Options:

- Walk-In Customer
- Search Existing Customer
- Add Customer

## Payment

Potential MVP values:

- Cash
- Mobile Money
- Card / Other only if approved

Payment-method configuration will be finalized in later documents if needed.

---

# 25. Sale Success State

After a sale is completed:

Show:

- success toast;
- sale reference;
- total amount;
- receipt action.

Primary actions:

- View Receipt
- Print Receipt
- New Sale

---

# 26. Sales History Page

## Route Concept

`/sales`

## Purpose

Provide searchable transaction history.

## Role Visibility

Administrator: All Sales  
Pharmacist: Relevant / All View  
Cashier: Own / Relevant Sales

## Search

- Sale Reference
- Receipt Number
- Customer

## Filters

- Date Range
- Cashier
- Payment Method
- Status
- Reset Filters

## Table Columns

- Sale Reference
- Date / Time
- Customer
- Cashier
- Items
- Total
- Payment Method
- Status
- Actions

## Actions

- View Sale
- View Receipt
- Print Receipt

Administrator may receive controlled cancellation actions if later approved. Refunds are deferred beyond the MVP.

**Built in L12 (plan D20) from the frozen screen, with these recorded differences:** the frozen Sales History searches the sale reference, the customer name and the Processed By name (not the receipt number); its filters are Payment Method, Status and Date (All Dates, Today, Last 7 Days, Last 30 Days, Custom Range with From and To), with no Cashier filter; the row action is View (Sale); View Receipt and Print Receipt are on Sale Details (L13, plan D22). The column "Cashier" is "Processed By", not shown to the Cashier. Visibility: the active branch for every role, the Cashier's own sales only. Sale cancellation is L12B (Administrator only).

---

# 27. Sale Details

## Route Concept

`/sales/{id}`

## Sections

### Sale Summary

- Reference
- Date
- Customer
- Cashier
- Status
- Payment Method
- Total

### Items

- Medicine
- Batch where relevant
- Quantity
- Unit Price
- Line Total

### Receipt

- Receipt Number
- Print / Reprint

---

# 28. Receipts Page

## Route Concept

`/receipts`

## Purpose

Provide direct access to generated sales receipts.

## Search

- Receipt Number
- Sale Reference
- Customer

## Filters

- Date Range
- Cashier
- Reset Filters

## Table Columns

- Receipt Number
- Sale Reference
- Date
- Customer
- Cashier
- Total
- Actions

## Actions

- View
- Print
- Reprint

**Built in L13 (plan D22) from the frozen screen, with these recorded differences:** the search also covers the Processed By name and "Walk-in Customer"; the filters are Payment Method, Status (All Statuses / Valid / Void, a deliberate addition) and Date (the Sales History presets with From and To), with no Cashier filter; the column "Cashier" is "Processed By", not shown to the Cashier; the actions are View Receipt and Print Receipt (any number of times; Reprint is the same action). The active branch for every role, the Cashier's receipts of their own sales only; a voided receipt stays listed with a Void badge and a disabled Print.

---

# 29. Receipt Detail / Print View

## Route Concept

`/receipts/{id}`

## Receipt Content

- Pharmacy Logo
- Pharmacy Name
- Contact Information
- Receipt Number
- Sale Reference
- Date / Time
- Cashier
- Customer where available
- Items
- Quantity
- Unit Price
- Total
- Payment Method
- Receipt Footer

The page should support print-friendly styling.

**Built in L13 (plan D22) from the frozen screen:** `/receipts/{id}` inside the shell and `/receipts/{id}/print` (its own layout without the shell, opened in a new tab, `window.print()` once). The content is the frozen one: the contact information is the receipt BRANCH's name, address and phone (not the organization's), each item shows the medicine name × quantity and its line total (no separate unit price, as frozen), plus the receipt header, Paid and Change. A voided receipt is shown marked VOID and is never printed.

---

# 30. Pharmacy Navigation Group

Contains:

- Prescriptions

Primary operational owner:

- Pharmacist

---

# 31. Prescriptions Page

## Route Concept

`/prescriptions`

## Purpose

Manage practical pharmacy prescription records.

## Role Visibility

Administrator: Full  
Pharmacist: Full  
Cashier: ~~Limited~~ No Access (corrected in L14, plan D23: no sidebar item, 403 on every prescription route, as the frozen prototype has it)

## Primary Action

Administrator / Pharmacist:

`+ Add Prescription`

## Search

- Prescription Reference
- Customer / Patient
- Prescriber

## Filters

- Status
- Date Range
- Reset Filters

## Table Columns

- Prescription Reference
- Customer / Patient
- Prescriber
- Date
- Items
- Status
- Actions

## Actions

Administrator / Pharmacist:

- View
- Edit where permitted
- Process / Update Status
- Link to Sale

~~Cashier:~~

- ~~Limited View~~
- ~~Link approved prescription to sale where supported~~

**As built in L14 (plan D23):** the row actions are View, Edit, Process, Dispense and Cancel (Edit, Dispense and Cancel only while Pending or Processing; Process only while Pending). "Link to Sale" is the Dispense action: it opens `/prescriptions/{id}/dispense`, a locked checkout page that makes a normal sale for the prescription's customer and items. The SAL- number of the Completed dispensing sale shows under the reference. The Cashier has no actions (no access).

---

# 32. Add Prescription

## Route Concept

`/prescriptions/create`

Edit (added in L14, plan D23): `/prescriptions/{id}/edit`, the same full-page form, for a Pending or Processing prescription only (a Dispensed or Cancelled one shows "Prescription cannot be edited."). The reference is generated by the server (`PRE-<year>-<6 digits>`) and is not a form field.

## Header Fields

- Customer / Patient
- Prescriber Name
- Prescription Date
- Reference
- Notes

## Prescription Items

- Medicine
- Quantity
- Dosage Instructions
- Duration
- Notes

## Actions

- Add Medicine
- Remove Item
- Save Prescription
- Cancel

---

# 33. Prescription Details

## Route Concept

`/prescriptions/{id}`

## Sections

### Prescription Information

- Reference
- Customer
- Prescriber
- Date
- Status

### Medicine Items

- Medicine
- Quantity
- Dosage
- Duration
- Notes

### Related Sale

Where applicable:

- Sale Reference
- Receipt
- Dispensing Status

---

# 34. Customers Page

## Route Concept

`/customers`

## Purpose

Maintain optional customer records for sales and prescription workflows.

## Role Visibility

Administrator: Full (no delete)  
Pharmacist: Add/Edit/View  
Cashier: Add/Edit/View (no Notes)

The list, Add and Edit are **full pages** (`/customers`, `/customers/create`, `/customers/{id}/edit`), as the frozen screen has them (plan D14).

## Primary Action

All permitted roles: `Add Customer`, `Import CSV` and `Download Template`.

## Search

- Customer Name
- Phone
- Email

## Filters

- Status

## Table Columns

Five customers per page, ordered by name; the address sits under the name ("No address recorded" when empty).

- Customer
- Phone
- Email
- Purchases (completed purchase count and total spent)
- Last Purchase (sale reference and date)
- Status
- Actions

Until sales exist (L12) the Purchases and Last Purchase columns show a dash.

## Actions

Row buttons, as the frozen screen has them:

- View (all roles)
- Edit (all roles)
- Sales (only for a customer that has sales visible to the user, from L12)
- Deactivate / Activate (Administrator only, from the list, through the confirmation dialog)

There is no Delete: a customer is retired by deactivation, which keeps sales, receipts and prescriptions intact.

---

# 35. Customer Details

## Route Concept

`/customers/{id}`

## Sections

Header: the name with the status badge, Back to Customers and Edit Customer; then three summary cards (Completed Purchases, Total Spent, Last Purchase; a dash until sales exist, L12).

### Customer Information

- Name
- Phone
- Email
- Address
- Notes (Administrator and Pharmacist only: not rendered for the Cashier, plan D14)
- Status

### Record Context

- Customer ID
- Created
- Last Updated

### Sales History

- Sale Reference
- Date / Time
- Total
- Receipt

### Prescription History

Administrator and Pharmacist only (never rendered for the Cashier):

- Prescription Reference
- Date
- Prescriber
- Status

---

# 36. Alerts Navigation Group

Contains:

- Low Stock
- Expiry Alerts

Visible to all roles with varying detail.

---

# 37. Low Stock Page

## Route Concept

`/alerts/low-stock`

## Purpose

Identify medicines at or below reorder threshold.

## Search

- Medicine

## Filters

- Category
- Severity / Stock Status
- Reset Filters

## Table Columns

- Medicine
- Category
- Current Quantity
- Reorder Level
- Shortage
- Stock Status
- Actions

## Actions

Administrator:

- View Stock
- View Medicine
- Start Purchase / Procurement Follow-up

Pharmacist:

- View Stock
- View Medicine

Cashier:

- View Stock

## As Built in L15 (plan D24)

This section was written before the frontend was frozen. The built page follows the frozen `alerts.js` and `ROLE_PERMISSION_MATRIX.md` §23, which win here:

- Route `alerts.low-stock` (`/alerts/low-stock`), GET only, every role, the active branch only; Active medicines only.
- Search: medicine name, generic name and strength (Enter or the Search button).
- Filters: Category and Stock Status (All Alerts, Low Stock, Out of Stock); Reset Filters only while a filter is set.
- Summary cards: Low Stock Medicines and Out of Stock Medicines.
- Columns: Medicine, Category, Saleable Stock, Reorder Level, Status, Nearest Valid Expiry, Actions. There is **no Shortage column** (the frozen page has none).
- Actions: Administrator and Pharmacist: Medicine and Stock. Go to Purchases (page header) is the Administrator's procurement follow-up. The Cashier sees the same rows with **"Awareness only"** and no buttons (not View Stock); the Cashier reaches stock through the Current Stock page.

---

# 38. Expiry Alerts Page

## Route Concept

`/alerts/expiry`

## Purpose

Identify expiring and expired medicine batches.

## Search

- Medicine
- Batch Number

## Filters

- Category
- Expiry Status
- Expiry Date Range
- Reset Filters

## Summary Cards

- Expiring Soon
- Expired
- Total Affected Quantity

## Table Columns

- Medicine
- Batch Number
- Quantity Remaining
- Expiry Date
- Days Remaining
- Expiry Status
- Actions

## Actions

Administrator:

- View Batch
- View Medicine
- View Stock
- Record Approved Adjustment

Pharmacist:

- View Batch
- View Medicine
- View Stock

Cashier:

- View limited expiry information

## As Built in L15 (plan D24)

This section was written before the frontend was frozen. The built page follows the frozen `alerts.js` and `ROLE_PERMISSION_MATRIX.md` §24, which win here:

- Route `alerts.expiry` (`/alerts/expiry`), GET only, every role, the active branch only; batches with stock left that are Expired or Expiring Soon (within the organization's expiry warning days), of every medicine.
- Search: medicine name, generic name and batch number.
- Filters: Category and Expiry Status (All Alerts, Expired, Expiring Soon); Reset Filters only while a filter is set. There is **no Expiry Date Range filter** (the frozen page has none).
- Summary cards: Expired Batches, Expiring Soon and Units at Risk.
- Columns: Medicine, Batch Number, Quantity Remaining, Expiry Date, Days to Expiry, Expiry Status, Actions.
- Actions: Administrator and Pharmacist: Batch (the shared Batch Details modal), Medicine and Stock. Record Approved Adjustment is not on this page: the Administrator writes off from Stock Details (L11B). The Cashier sees the same rows with **"Awareness only"**, no buttons, no modals and no cost or receiving data.

---

# 39. Reports Page

## Route Concept

`/reports`

## Purpose

Provide a centralized report selection workspace.

## Report Cards / Tabs

- Sales Report
- Stock Report
- Low Stock Report
- Expiry Report
- Purchase Report
- Stock Movement Report

Role permissions determine which cards are visible.

## As Built in L17A (plan D26)

This section was written before the frontend was frozen. The built page follows the frozen `reports.js` and `ROLE_PERMISSION_MATRIX.md` §25 and §35 (as decided in D26), which win here:

- **Seven tabs, not report cards**, in the frozen order: Overview, Sales Report, Inventory Report (this document's "Stock Report"), Purchases Report, Low Stock Report, Expiry Report, Stock Movement Report. The same seven for the Administrator and the Pharmacist; the **Cashier has no Reports page** (403, no sidebar item).
- **One route per tab**, GET only, `role:ADMIN,PHARMACIST`: `/reports` (`reports.index`, the Overview since L17B; in L17A it redirected to the Inventory Report), `/reports/sales` (`reports.sales`), `/reports/inventory` (`reports.inventory`), `/reports/purchases` (`reports.purchases`), `/reports/low-stock` (`reports.low-stock`), `/reports/expiry` (`reports.expiry`), `/reports/movements` (`reports.movements`), and since L17C each report tab's `/export` (for example `/reports/sales/export`, `reports.sales.export`). Scope, period, filters and page travel in the query string; nothing is kept in the session.
- **Built in L17A:** the shell, Inventory, Low Stock and Expiry ("As of today": the Report Date field is the frozen disabled "As of today"). **Built in L17B:** the Overview, Sales, Purchases and Stock Movement, and the periods; every tab is a link. **Built in L17C:** Export CSV on the six report tabs (not the Overview): a link to `/reports/<tab>/export` (`reports.<tab>.export`, GET, the same roles) with the scope, period and filters on screen, which downloads every row of the report (all pages) as a CSV file; with no rows it shows the frozen warning toast instead. Until L17C it was the disabled button with the shell's "… is not available yet." toast.
- **Period (L17B, the Sales, Purchases and Stock Movement tabs and the Overview):** Today, Last 7 Days, Last 30 Days (default), This Month or Custom Range (Start Date / End Date, from 1 Jan 2000, not after today), in Kampala days. A wrong custom range shows its message ("Dates cannot be after today.", "Dates cannot be before 1 Jan 2000.", "Start date cannot be after end date.", checked in that order), no rows and zero cards. The print header names the period.
- **Overview (L17B):** Sales Revenue and Purchases for the scope and period; Low Stock and Expiry Alerts as of today (they stay on an invalid period); the six report cards link to their tabs keeping scope and period; toolbar Report Scope · Period · Reset only. Every other tab has the frozen "Reports Overview" button.
- **Toolbar** (every tab): Report Scope · Report Date · Search · the tab's filters · Search (button, a deliberate addition) · Reset · Export CSV · Print Report. Print Report calls `window.print()` and prints the page on screen (the current page of rows) with the frozen print header ("<pharmacy name> · <report>", Scope, As of, Generated) and footer.
- **Report Scope:** the Administrator chooses Current Branch (the active branch, the default) or All Branches (every branch of the organization, Inactive included and marked "(Inactive)"; a Branch column is added; the active branch in the top bar never changes). The Pharmacist sees the disabled "Assigned Branch (<name>)"; `scope=all` is ignored for it.
- **Tables:** 8 rows per page with the numbered pager and "N results" in the table heading; a page past the end goes to the last page; the frozen empty states. The summary cards ignore the filters (as the L15 alert cards).
- Every figure comes from `App\Support\CurrentStock` (one per branch of the scope), so each report equals Current Stock and the alert pages for the same branch and filters, and All Branches equals the sum of the branch reports. Since L17B the Sales, Purchases and Stock Movement reports take their rows from the same rules as Sales History, the Purchases list and Stock Movements, so each equals its module page for the same branch, dates and filters.

---

# 40. Sales Report

## Filters

- Date From
- Date To
- Cashier
- Payment Method
- Status

## Summary

- Total Transactions
- Total Sales
- Average Sale
- Other approved sales metrics

## Table

- Date
- Sale Reference
- Cashier
- Customer
- Total
- Payment Method

## As Built in L17B (plan D26)

The built report follows the frozen `reports.js` and Sales History (L12), which win here:

- Route `reports.sales` (`/reports/sales`). Rows: the sales Sales History shows the same role for the scope's branches (`SalePolicy::limitToVisible()`), by sale date in the period, Completed and Cancelled, newest first (sale date, id), then branch.
- Search: sale reference, customer, Processed By and "Walk-in Customer" (as Sales History). Filters: Period, Payment Method (Cash, Mobile Money), Sale Status (Completed, Cancelled). There is no Cashier filter (the frozen report has none; Processed By is searched).
- Summary cards (scope and period, filters ignored, Completed sales only): Sales Revenue, Completed Transactions, Average Sale Value (rounded half up to a whole shilling), Mobile Money.
- Columns: Sale Reference · Date / Time · [Branch] · Customer · Processed By · Payment · Total (a Cancelled sale keeps its original total) · Status · Action (View on the active branch's rows, "Branch-aware" otherwise).

---

# 41. Stock Report

## Filters

- Category
- Stock Status

## Table

- Medicine
- Category
- Quantity
- Reorder Level
- Stock Status
- Nearest Expiry

## As Built in L17A (plan D26)

The frozen screen calls it the **Inventory Report** (`/reports/inventory`, `reports.inventory`); it wins here:

- Rows: every medicine of the organization, Active and Inactive, as Current Stock lists them (one row per medicine, or per medicine and branch with All Branches), ordered by name, then id, then branch.
- Search: medicine name and generic name (as Current Stock). Filters: Category and Stock Status (In Stock, Low Stock, Out of Stock).
- Summary cards: Physical Units (every remaining unit of the scope's batches, expired included and Inactive medicines included: the sum of the Physical column with no filter), Saleable Units, Low Stock and Out of Stock (Current Stock's cards: Active medicines only).
- Columns: [Branch] · Medicine (name, strength below) · Category ("Unassigned" if none) · Physical · Saleable · Reorder Level · Status · Nearest Valid Expiry ("No valid batch" if none) · Action. The single "Quantity" column above is split into Physical and Saleable, as frozen.
- Action: View opens Stock Details for a row of the active branch; another branch's row shows "Branch-aware".

---

# 42. Low Stock Report

## Filters

- Category
- Stock Status

## Table

- Medicine
- Current Quantity
- Reorder Level
- Shortage
- Status

## As Built in L17A (plan D26)

The built report follows the frozen `reports.js` and the Low Stock Alerts page (L15), which win here:

- Route `reports.low-stock` (`/reports/low-stock`). Rows: `CurrentStock::lowStockAlerts()` per branch of the scope (Active medicines that are Low Stock or Out of Stock), in its order (Out of Stock first: saleable stock, name, id), then branch.
- Search: medicine name, generic name and strength. Filters: Category and Stock Status (Low Stock, Out of Stock only).
- Summary cards: Low Stock, Out of Stock, Affected Branches (branches of the scope with at least one), Calculation ("Shared": the same helper as Low Stock Alerts).
- Columns: [Branch] · Medicine · Category · Saleable Stock · Reorder Level · Status · Nearest Valid Expiry. There is **no Shortage column** (the frozen report has none) and no row action.

---

# 43. Expiry Report

## Filters

- Expiry Status
- Category
- Date Range

## Table

- Medicine
- Batch
- Quantity
- Expiry Date
- Status

## As Built in L17A (plan D26)

The built report follows the frozen `reports.js` and the Expiry Alerts page (L15), which win here:

- Route `reports.expiry` (`/reports/expiry`). Rows: `CurrentStock::expiryAlerts()` per branch of the scope (batches with stock left that are Expired or Expiring Soon, of every medicine), in its order (expiry date, id), then branch.
- Search: medicine name, generic name and batch number. Filters: Category and Expiry Status (Expired, Expiring Soon). There is **no Date Range filter** (the report is "As of today", as frozen).
- Summary cards: Expired Batches, Expiring Soon, Units at Risk, Affected Batches (Expired + Expiring Soon).
- Columns: [Branch] · Medicine · Batch Number · Quantity Remaining · Expiry Date · Days to Expiry (the Expiry Alerts label, a deliberate difference) · Status. No row action and no Batch Details modal.

---

# 44. Purchase Report

## Filters

- Supplier
- Date Range
- Purchase Status

## Table

- Purchase Reference
- Supplier
- Date
- Total
- Status

## As Built in L17B (plan D26)

The built report follows the frozen `reports.js` and the Purchases list (L9), which win here:

- Route `reports.purchases` (`/reports/purchases`). Rows: the scope's branches' purchases whose purchase date is in the period, every status, newest first (purchase date, id), then branch.
- Search: purchase reference, supplier invoice number and supplier name (the frozen report's; the Purchases list does not search the invoice number). Filters: Period, Supplier (Inactive suppliers included), Purchase Status (Draft, Received, Cancelled).
- Summary cards (scope and period, filters ignored): Total Purchases, Received Purchases, Purchase Value (Received purchases only), Draft Purchases.
- Columns: Purchase Reference · Invoice Number · Date · [Branch] · Supplier · Status (the Purchases page's badges) · Total · Created / Received By · Action (View on the active branch's rows, "Branch-aware" otherwise). No unit cost.

---

# 45. Stock Movement Report

## Filters

- Movement Type
- Medicine
- Date Range
- User

## Table

- Date
- Reference
- Medicine
- Batch
- Movement Type
- Quantity
- User

## As Built in L17B (plan D26)

The built report follows the frozen `reports.js` and the Stock Movements page (L11A), which win here:

- Route `reports.movements` (`/reports/movements`). Rows: the scope's branches' stock movements that occurred in the period, all seven types (Sale Cancelled included), newest first (occurred at, id), then branch. Read-only: nothing on the report changes stock.
- Search: medicine name or generic name, batch number, reference and user name (as Stock Movements). Filters: Period and Movement Type (all seven, in `MovementType` order). There are no separate Medicine or User filters (the frozen report has none; both are searched).
- Summary cards (scope and period, filters ignored): Stock In and Stock Out (units by direction, every type), Movement Records, Ledger Status ("Read-only").
- Columns: Date / Time · [Branch] · Medicine · Batch · Movement Type · Direction ("In" / "Out") · Quantity · Reference (plain text) · User. No row action.

---

# 45A. Branches Page

## Route Concept

`/branches`

## Purpose

Administrator-only branch management (`Administration → Branches`). Introduced in Phase L3B.

## Role Visibility

Administrator only. Pharmacists and Cashiers do not see the sidebar entry and are blocked server-side.

## Primary Action

`+ Add Branch`

## Behaviour

- list with search (name, code, address, phone), status filter and reset;
- branch details, add and edit in modals;
- activate / deactivate through a confirmation modal;
- main-branch transfer; there is always exactly one main branch;
- the main branch, or a branch with active assigned staff, cannot be deactivated.

Details and validation: `FRONTEND_INVENTORY.md` sections 1.3 and 10.3 and the Integration Plan, Phase L3B.

---

# 46. Users Page

## Route Concept

`/users`

## Purpose

Administrator-only user management.

## Role Visibility

Administrator only.

## Primary Action

`+ Add User`

## Search

- Name
- Email
- Username

## Filters

- Role
- Branch
- Status

## Table Columns

- User (name, then email and @username beneath)
- Role
- Branch
- Phone
- Status
- Actions

## Actions

- View (a modal)
- Edit (a modal; an Administrator resets another user's password by typing a new one)
- Activate / Deactivate

There is no Delete: a user is deactivated, never deleted (plan D15). Add, Edit and Details are modals on `/users`; there are no `/users/create` or `/users/{id}` pages.

---

# 47. Add User

## Route Concept

`/users` (a modal; there is no create page)

## Fields

- Full Name
- Email
- Phone
- Username where used
- Role
- Initial password
- Status (Active or Inactive, default Active; read-only on Edit)
- Assigned Branch (staff only; an Administrator is organization-wide)

---

# 48. User Details

## Route Concept

`/users` (a modal; there is no details page)

## Sections

- User Information
- Role
- Status
- Recent Activity where later supported
- Account Metadata

No advanced audit-log UI is required in MVP unless later approved.

---

# 49. Profile Page

## Route Concept

`/profile`

## Purpose

Allow each user to manage their own profile.

## Sections

### Personal Information

- Name
- Email
- Phone
- Profile Image
- Role
- Status

### Password

- Current Password
- New Password
- Confirm Password

## Restrictions

User cannot:

- change own role;
- change own access permissions;
- activate/deactivate own account.

---

# 50. System Settings Page

## Route Concept

`/settings`

## Role Visibility

Administrator only.

## Sections

### Pharmacy Information

- Pharmacy Name
- Logo
- Phone
- Email
- Address

### Receipt Settings

- Receipt Header
- Receipt Footer
- Business Contact Information

### Inventory Preferences

- Default Low Stock Threshold where applicable
- Expiry Warning Period

### General

- Currency
- Date Display Preferences where later approved

## Currency

Default:

`UGX`

---

# 51. Global Search Architecture

The header may include global search only if it is implemented consistently.

If used, global search should target useful entities such as:

- Medicines
- Customers
- Sales
- Receipts

It should not be added purely as decoration.

Module-level search remains mandatory where defined.

---

# 52. Global Filtering Pattern

Search and filters should appear in a consistent location.

Recommended order:

```text
[ Search... ] [ Filter 1 ] [ Filter 2 ] [ Filter 3 ] [ Reset Filters ]
```

On smaller screens filters may wrap or collapse into a filter drawer.

---

# 53. Global Action Menu Pattern

Table row actions should use a consistent pattern.

Preferred options:

- direct View button plus compact dropdown;

or:

- a single consistent action menu.

The same page type should not randomly switch between unrelated action designs.

---

# 54. Empty State Architecture

Every major business-data page should support an intentional empty state.

Examples:

## Medicines

“No medicines have been added yet.”

Primary action:

`Add Medicine`

## Suppliers

“No suppliers have been added yet.” (a filtered list says “No suppliers match your search.” or “No suppliers match the selected filters.”)

Primary action (Administrator only):

`Add Supplier`

## Sales

“No sales match the selected filters.”

Primary action:

`Reset Filters`

Empty states should distinguish between:

- genuinely no data;
- no search results;
- no filtered results.

---

# 55. Loading State Architecture

The UI system should define reusable loading patterns.

Examples:

- table skeleton;
- card skeleton;
- button loading state;
- modal save state.

Do not invent unrelated loading patterns in each module.

---

# 56. Error State Architecture

Pages should support:

- inline validation errors;
- toast errors;
- empty-result errors where useful;
- unavailable record messages;
- permission-denied page state.

Backend-specific errors will be implemented later in Laravel.

---

# 57. Breadcrumb Architecture

Breadcrumbs are recommended for deeper pages.

Example:

```text
Inventory / Medicines / Panadol 500mg
```

Possible pages requiring breadcrumbs:

- Medicine Details
- Stock Details
- Supplier Details
- Purchase Details
- Sale Details
- Prescription Details
- Customer Details
- User Details

---

# 58. Back Navigation Rule

A Back action should return users to the logical parent page.

Examples:

Medicine Details  
→ Medicines

Purchase Details  
→ Purchases

Sale Details  
→ Sales History

Receipt Details  
→ Receipts or related sale

Avoid browser-history-only behavior where a clear application parent exists.

---

# 59. Cross-Module Navigation Rules

Related records should be linkable where useful.

Examples:

## Medicine → Stock

Medicine Details  
→ View Stock

## Medicine → Batches

Medicine Details  
→ View Batches

## Supplier → Purchases

Supplier Details (modal)  
→ Purchase History (from L9; a notice until then)

## Purchase → Supplier

Purchase Details  
→ Supplier Details

## Purchase → Batch

Purchase Details  
→ Received Batch

## Customer → Sales

Customer Details  
→ Sales History

## Customer → Prescriptions

Customer Details  
→ Prescription History

## Sale → Receipt

Sale Details  
→ View Receipt

## Prescription → Sale

Prescription Details  
→ Related Sale

Prescription Details  
→ Dispense Prescription (`/prescriptions/{id}/dispense`, L14)  
→ Complete Sale  
→ Receipt

Sale Details  
→ Prescription (the PRE- number; a link for the Administrator and the Pharmacist, plain text for the Cashier)

---

# 60. Sidebar Active-State Rules

The sidebar must correctly reflect current navigation context.

Examples:

If on:

`/medicines/12`

Then:

- Inventory group remains expanded;
- Medicines remains active.

If on:

`/purchases/10/receive`

Then:

- Procurement remains expanded;
- Purchases remains active.

If on:

`/sales/22`

Then:

- Sales remains expanded;
- Sales History remains active.

---

# 61. Role-Based Sidebar Rules

## Administrator

Full approved navigation.

## Pharmacist

Hide:

- Users
- System Settings

## Cashier

Hide:

- Categories management
- Stock Movements administration
- Suppliers
- Purchases
- Users
- System Settings
- unrestricted Reports

The Information Architecture must not contradict `ROLE_PERMISSION_MATRIX.md`.

---

# 62. Page Action Placement

Primary actions should normally appear at the top-right of the page header.

Examples:

`+ Add Medicine`

`+ Add Supplier`

`+ New Purchase`

`+ Add Prescription`

`+ Add User`

Secondary row actions belong inside the table's Actions column or detail-page context.

---

# 63. Modal Usage Guidance

Use modals for:

- compact Create/Edit workflows;
- confirmation dialogs;
- quick record preview;
- limited secondary actions.

Use dedicated pages for:

- complex purchases;
- POS;
- stock receiving;
- large multi-item forms;
- detailed reports.

The final modal/page rules will be formalized in `UI_UX_SYSTEM.md`.

---

# 64. Form Grouping Rules

Long forms should be grouped into meaningful sections.

Example Medicine Form:

## Basic Information

- Medicine Name
- Generic Name
- Category

## Dosage Information

- Dosage Form
- Strength
- Unit

## Commercial Information

- Selling Price
- Reorder Level

## Additional Information

- Description
- Status

---

# 65. Table Consistency Rules

Every business table should consistently support:

- readable headings;
- aligned numeric values;
- status badges;
- empty state;
- pagination;
- row actions;
- responsive overflow where required.

Avoid adding unrelated columns simply to fill space.

---

# 66. Status Badge Architecture

Statuses must use standardized terms.

## General

- Active
- Inactive

## Stock

- In Stock
- Low Stock
- Out of Stock

## Expiry

- Safe
- Expiring Soon
- Expired

## Purchase

- Draft
- Received
- Cancelled

## Sale

- Completed
- Cancelled

## Prescription

Suggested:

- Pending
- Processing
- Dispensed
- Cancelled

Final terminology will be reconciled with SRS and Database Design.

---

# 67. Pagination Architecture

Recommended footer pattern:

```text
Showing 1–10 of 57 records

[ Previous ] [ 1 ] [ 2 ] [ 3 ] [ Next ]
```

Pagination must be reusable across modules.

---

# 68. Mobile Navigation

On smaller screens:

- sidebar should collapse into an off-canvas or drawer pattern;
- active navigation state must remain visible;
- nested groups must remain usable;
- page content should not be hidden behind navigation.

---

# 69. Responsive Table Strategy

For wide tables:

Preferred options include:

- horizontal scrolling;
- selectively hidden non-critical columns;
- responsive detail expansion.

Do not compress tables until the content becomes unreadable.

---

# 70. Information Architecture by Role

## Administrator Primary Journey

Login  
→ Dashboard  
→ Inventory / Procurement / Sales / Reports / Administration

Common journeys:

Dashboard  
→ Low Stock  
→ Medicine  
→ Purchase

Dashboard  
→ Expiry Alert  
→ Batch  
→ Stock

Supplier  
→ Purchase  
→ Receive Stock

Sale  
→ Receipt

---

## Pharmacist Primary Journey

Login  
→ Dashboard  
→ Medicines / Stock / Prescriptions / Expiry Alerts

Common journeys:

Expiry Alert  
→ Batch  
→ Medicine

Prescription  
→ Medicine  
→ Sale

Purchase  
→ Receive Stock

Medicine  
→ Stock

---

## Cashier Primary Journey

Login  
→ Dashboard  
→ POS

Common journeys:

POS  
→ Customer  
→ Complete Sale  
→ Receipt

Sales History  
→ Sale  
→ Receipt

Medicine Search  
→ Stock Availability

---

# 71. UI Route Naming Guidance

Future Laravel routes should follow consistent semantic names.

Examples:

- `dashboard`
- `medicines.index`
- `medicines.show`
- `medicines.create`
- `medicines.edit`
- `suppliers.index`
- `purchases.index`
- `sales.index`
- `receipts.show`

This document does not require Laravel route implementation yet.

---

# 72. URL Structure Guidance

Suggested conceptual URLs:

```text
/dashboard

/medicines
/medicines/create
/medicines/{id}

/categories

/stock
/stock/{medicineId}
/stock-movements

/suppliers

/purchases
/purchases/create
/purchases/{id}
/purchases/{id}/receive

/pos

/sales
/sales/{id}

/receipts
/receipts/{id}

/prescriptions
/prescriptions/create
/prescriptions/{id}
/prescriptions/{id}/edit
/prescriptions/{id}/dispense

/customers
/customers/create
/customers/{id}
/customers/{id}/edit

/alerts/low-stock
/alerts/expiry

/reports

/branches

/users
/users/{id}

/profile
/settings
```

These are conceptual navigation references, not backend implementation instructions.

---

# 73. Direct URL Access Rule

When Laravel is implemented later:

A user who manually enters a restricted URL must still be denied access according to role permissions.

The UI must not rely solely on hidden menu items.

---

# 74. Data Ownership and Display Consistency

A business entity should have one authoritative representation.

For example:

A medicine name changed in the Medicines module should ultimately be reflected in:

- Stock
- Sales
- Prescriptions
- Reports
- Batch views

The UI should not create disconnected copies of the same record.

---

# 75. Record Selection Rule

When a user clicks:

- View
- Edit
- Print
- Receive
- Details

the selected record must remain the same record throughout the workflow.

The application must never default to the first record or stale mock data.

---

# 76. Cross-Module Consistency Audit

Before a module is signed off, verify:

- sidebar grouping is correct;
- active state is correct;
- page title is correct;
- permissions are correct;
- primary action is correct;
- filters match module needs;
- table columns match requirements;
- view/edit actions open the selected record;
- related links go to valid destinations;
- no duplicate page exists for the same function.

---

# 77. Information Architecture Completion Criteria

This document is considered implemented when:

- every MVP module has a defined location;
- every module has a clear purpose;
- every page has defined role visibility;
- all major list pages have defined search/filter expectations;
- all major entities have detail paths;
- cross-module relationships are navigable;
- sidebar grouping is consistent;
- page hierarchy is understandable;
- no excluded MVP feature appears in navigation.

---

# 78. Relationship Map

## Inventory

```text
Medicine
 ├── Category
 ├── Batches
 ├── Current Stock
 └── Stock Movements
```

## Procurement

```text
Supplier
 └── Purchase
      └── Purchase Items
           └── Medicine Batches
                └── Current Stock
```

## Sales

```text
Customer
 └── Sale
      ├── Sale Items
      └── Receipt
```

## Pharmacy

```text
Customer
 └── Prescription
      └── Prescription Items
           └── Medicine
```

## Monitoring

```text
Current Stock
 ├── Low Stock Alerts
 └── Expiry Alerts
```

---

# 79. Recommended UI/UX Generation Order

Once all architecture documents are complete, UI generation should follow:

1. Application Shell
2. Sidebar
3. Header
4. Footer
5. Authentication
6. Dashboard
7. Categories
8. Medicines
9. Medicine Details / Batch Views
10. Current Stock
11. Stock Movements
12. Suppliers
13. Purchases
14. Stock Receiving
15. Customers
16. Point of Sale
17. Sales History
18. Receipts
19. Prescriptions
20. Low Stock Alerts
21. Expiry Alerts
22. Reports
23. Users
24. Profile
25. System Settings
26. Cross-Module Audit

---

# 80. Architecture Change Rule

If a page, navigation group, or new module is proposed later:

1. Confirm that it belongs in `MVP_SCOPE.md`.
2. Confirm role permissions.
3. Update this document.
4. Update the SRS if needed.
5. Update database design if needed.
6. Update UI rules if needed.
7. Only then implement it.

---

# 81. Final Information Architecture Summary

The Pharmacy Management System is organized around the actual operational flow of a pharmacy.

The application architecture prioritizes:

- inventory visibility;
- procurement traceability;
- efficient sales;
- prescription handling;
- customer access;
- operational alerts;
- reporting;
- controlled administration.

Navigation is intentionally shallow, role-aware, and task-oriented.

The architecture avoids unnecessary enterprise complexity while remaining structured enough for later Laravel conversion.

---

# 82. Approval Status

**Status:** Initial Information Architecture — Ready for Review

Once approved, this document becomes the authoritative navigation and page-structure reference for the Pharmacy Management System MVP.

The next architecture document is:

**`SRS.md`**

The Software Requirements Specification will formally define:

- functional requirements;
- non-functional requirements;
- business rules;
- validation expectations;
- module requirements;
- role behavior;
- system constraints;
- acceptance criteria.
