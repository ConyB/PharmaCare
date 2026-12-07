# ROLE_PERMISSION_MATRIX.md

## Pharmacy Management System

**Document Type:** Role & Permission Definition  
**Project:** Pharmacy Management System  
**Primary Market:** Uganda  
**Planned Backend:** PHP / Laravel  
**Current Development Mode:** UI/UX Template First  
**Supported MVP Roles:** Administrator, Pharmacist, Cashier  
**Parent Documents:** `PRODUCT_VISION.md`, `MVP_SCOPE.md`

---

# 1. Document Purpose

## Branch Context (Phase 13)

Administrators may manage branches and switch the active operational branch. Pharmacists and Cashiers are restricted to their assigned `branch_id` and receive no branch switcher. Branch management is Administrator-only.

This document defines the approved access rights and action permissions for each supported user role in Version 1 of the Pharmacy Management System.

It serves as the source of truth for:

- sidebar visibility;
- page access;
- dashboard visibility;
- Create buttons;
- Edit buttons;
- Delete buttons;
- View actions;
- procurement actions;
- sales actions;
- prescription actions;
- report access;
- user administration;
- system configuration;
- future Laravel authorization rules.

The UI/UX, Information Architecture, SRS, Database Design, and later Laravel authorization implementation must remain consistent with this document.

No page, action, button, menu item, report, or workflow should be exposed to a role unless that access is allowed here.

---

# 2. Supported Roles

Version 1 supports exactly three application roles:

1. Administrator
2. Pharmacist
3. Cashier

Additional roles must not be introduced without formally updating:

- `MVP_SCOPE.md`
- this document;
- `INFORMATION_ARCHITECTURE.md`
- `SRS.md`
- `DATABASE_DESIGN.md`
- `AGENTS.md`

---

# 3. Permission Terminology

The following terms are used throughout this document.

## Full

The role has broad operational control over the module, including approved Create, View, Edit, and other workflow actions.

Delete may still be subject to business restrictions.

## View

The role may inspect records but may not create, edit, delete, or process them unless separately stated.

## Add

The role may create a new record.

## Edit

The role may modify an existing record.

## Delete

The role may delete a record only where deletion is valid and does not violate data integrity.

## Process

The role may execute a business operation such as:

- completing a sale;
- receiving stock;
- dispensing a prescription;
- cancelling a draft transaction.

## Own

The role may access only records belonging to the logged-in user where applicable.

## Relevant

The role may access records needed to perform their job but not necessarily all organization-wide records.

## No Access

The role should not see the module in normal navigation and should not access it directly.

---

# 4. Global Authorization Principles

The following rules apply to all roles.

## 4.1 Least Privilege

Each role should receive only the permissions required to perform its responsibilities.

---

## 4.2 Hidden Does Not Mean Secure

In the later Laravel implementation, hiding a sidebar item is not sufficient security.

Backend authorization must independently enforce access.

---

## 4.3 Action-Level Permissions

Permission should apply not only to pages but also to individual actions.

A user may be allowed to view a page but not:

- add;
- edit;
- delete;
- approve;
- receive;
- cancel;
- export.

---

## 4.4 Data Integrity Overrides Convenience

A role should not receive direct edit access to system-calculated values simply because those values are visible in the UI.

Examples include:

- current stock quantity;
- stock movement totals;
- finalized sale totals;
- received batch quantities after completion.

---

## 4.5 Finalized Transactions Are Protected

Completed business transactions should not be freely editable.

Examples include:

- completed purchases;
- completed sales;
- finalized stock receiving;
- finalized receipts.

Correction workflows should eventually use controlled cancellation, reversal, or adjustment rules (refunds are deferred beyond the MVP) rather than arbitrary edits.

---

# 5. Master Role Permission Matrix

| Module / Feature | Administrator | Pharmacist | Cashier |
|---|---|---|---|
| Login | Access | Access | Access |
| Dashboard | Full overview | Relevant operational view | Sales-focused view |
| Medicine Categories | Full | View | Contextual filter only (no standalone page) |
| Medicines | Full | Add/Edit/View | View |
| Medicine Batches | Full | View | Limited View |
| Current Stock | Full | View | View |
| Stock Movements | Full | View | Contextual only (no standalone page) |
| Suppliers | Full | View | No Access |
| Purchases | Full | View / Receive where authorized | No Access |
| Stock Receiving | Full | Process / View | No Access |
| Customers | Full (no delete) | Add/Edit/View | Add/Edit/View (no Notes) |
| Prescriptions | Full | Full | No Access (L14, plan D23; was "Limited View / Link to Sale", see section 17) |
| Point of Sale | Full | Full | Full |
| Sales History | Full | Relevant View | Relevant View |
| Receipts | Full | View | Relevant View |
| Low Stock Alerts | Full | View | View |
| Expiry Alerts | Full | Full View | View |
| Reports | Full | Relevant Reports | No standalone Reports workspace |
| Users | Full | No Access | No Access |
| Profile | Own | Own | Own |
| System Settings | Full | No Access | No Access |

This table is the high-level permission model.

The detailed rules below take precedence where clarification is needed.

---

# 6. Authentication Permissions

## Administrator

Allowed to:

- access login;
- authenticate;
- logout;
- access own password-change workflow;
- access own profile.

## Pharmacist

Allowed to:

- access login;
- authenticate;
- logout;
- access own password-change workflow;
- access own profile.

## Cashier

Allowed to:

- access login;
- authenticate;
- logout;
- access own password-change workflow;
- access own profile.

## Not Allowed for Any Role During UI Phase

The UI template must not implement:

- real authentication logic;
- real password reset email;
- session persistence;
- middleware;
- backend authorization.

These belong to the Laravel phase.

---

# 7. Dashboard Permissions

## Administrator Dashboard

The Administrator may view organization-wide operational summaries, including:

- total medicines;
- stock status;
- low-stock count;
- expiring batch count;
- expired batch count;
- daily sales;
- recent sales;
- recent purchases;
- purchase totals where appropriate;
- top-selling medicines;
- inventory alerts;
- quick links to management modules.

### Administrator Quick Actions May Include

- Add Medicine
- Add Supplier
- Record Purchase
- Open POS
- View Reports
- Manage Users

---

## Pharmacist Dashboard

The Pharmacist should see pharmacy-operational information relevant to medicine handling.

May include:

- medicines count;
- current stock;
- low-stock alerts;
- expiry alerts;
- prescriptions requiring attention;
- recent relevant sales;
- medicine-related quick actions.

### Pharmacist Quick Actions May Include

- Add Medicine
- View Stock
- View Expiry Alerts
- Add Prescription
- Open POS
- View Customers

The Pharmacist should not see administrative user-management or settings widgets.

---

## Cashier Dashboard

The Cashier dashboard should focus on sales operations.

May include:

- today's sales count;
- today's sales total;
- recent sales;
- receipts;
- quick access to POS;
- limited low-stock awareness;
- limited product availability information.

### Cashier Quick Actions May Include

- New Sale
- View Sales History
- View Receipts
- Add Customer

The Cashier should not see:

- supplier data;
- purchase data;
- user administration;
- system configuration;
- sensitive inventory management controls.

## As built in L16 (plan D25)

- **Scope:** every dashboard figure and table is for the **active branch**, for all three roles, the Administrator included (organization-wide "All Branches" figures belong to L17 Reports). The one exception is **Active Medicines** (Administrator and Pharmacist), the organization's Active medicines, as on the Medicines page.
- **Administrator:** Active Medicines, Saleable Stock, Low Stock Medicines, Expiring Batches, Today's Sales (every seller's Completed sales in the branch); Recent Sales (with the Cashier column), Recent Purchases (Received only), Operational Alerts, Top Selling Medicines (last 30 days). No purchase totals and no user or supplier counts (not on the frozen dashboard).
- **Pharmacist:** Active Medicines, Low Stock Medicines, Expiring Batches, Pending Prescriptions (Pending + Processing), Today's Pharmacy Sales (every seller's Completed sales in the branch, as in Sales History); Expiry Alerts, Pending Prescriptions, Low Stock and Recent Receiving (Received purchases) tables. No user-management or settings widget.
- **Cashier:** Today's Sales and Transactions (**own** Completed sales only), Receipts Generated (**own** valid receipts only), Low Stock Awareness (Low Stock + Out of Stock counts), own Recent Sales and Recent Receipts, the two Stock Awareness cards. **No supplier, purchase, cost or prescription data**, and no prescription query runs for the Cashier.
- Reference numbers on the dashboards link to their details pages only when the user may open them (the target pages keep their own policy checks). Hidden values are not passed to the view at all.

---

# 8. Medicine Categories Permissions

CSV import and template download follow Add permission: Administrator only.

## Administrator

Allowed:

- View
- Add
- Edit
- Activate / Deactivate
- Delete where safe
- Search
- Filter

## Pharmacist

Allowed:

- View
- Search
- Filter

Not allowed:

- Add
- Edit
- Delete

## Cashier

Allowed:

- View category information where needed for medicine search
- Search
- Filter

Not allowed:

- Add
- Edit
- Delete
- Manage category status

---

# 9. Medicines Permissions

CSV import and template download follow Add permission: Administrator and Pharmacist. Only Administrator may set imported medicine status; Pharmacist imports create Active medicines.

## Administrator

Allowed:

- View
- Add
- Edit
- Activate / Deactivate
- Search
- Filter
- View related batches
- View stock
- View related movement history
- Deactivate instead of delete (there is no medicine delete; plan D12)

Administrator should not directly overwrite current stock quantities through the Medicine Edit form.

---

## Pharmacist

Allowed:

- View
- Add
- Edit
- Search
- Filter
- View batches
- View stock
- View expiry information

Not normally allowed:

- Delete medicines (nobody can: there is no medicine delete, plan D12)
- Manage system-wide settings

The Pharmacist may update medicine descriptive information such as:

- generic name;
- category;
- dosage form;
- strength;
- unit;
- selling price;
- reorder level;
- description;

subject to later business rules.

---

## Cashier

Allowed:

- View
- Search
- Filter
- View selling price
- View availability
- View medicine status

Not allowed:

- Add
- Edit
- Delete
- Change reorder levels
- Change pricing
- Change category
- Change status

---

# 10. Medicine Batches Permissions

## Administrator

Allowed:

- View all batches
- Search
- Filter
- View batch details
- View related purchase
- View remaining quantity
- View expiry status
- Review batch history

May correct batch metadata only where business rules safely allow.

---

## Pharmacist

Allowed:

- View batches
- Search
- Filter
- View expiry dates
- View batch quantities
- View related medicine
- View relevant purchase context

Not allowed:

- Arbitrarily change received quantities
- Delete finalized batches

---

## Cashier

Allowed:

- Limited batch visibility where needed for sale fulfillment or stock availability

May see:

- available status;
- relevant expiry-safe stock;
- quantity availability where useful.

Should generally not see:

- purchase cost;
- supplier-sensitive details;
- administrative batch controls.

---

# 11. Current Stock Permissions

## Administrator

Allowed:

- View all stock
- Search
- Filter
- Inspect medicine stock breakdown
- Inspect batch breakdown
- Access stock movement history
- Access stock-related reports
- Initiate approved stock adjustment workflows: **only the Administrator** records Opening Stock, Adjustment In, Adjustment Out, Expired and Damaged in the MVP, from Stock Details (plan D18, built in L11B: the Record Opening Stock and Adjust / Write Off buttons, `MedicineBatchPolicy::adjust`, plan D19)

Not allowed:

- Directly type arbitrary current stock values into an ordinary medicine edit form.

---

## Pharmacist

Allowed:

- View stock
- Search
- Filter
- Inspect batch availability (Stock Details and the Batch Details modal, purchase cost and supplier included)
- View low-stock status
- View expiry status

Not allowed (plan D18): Opening Stock, adjustments and write-offs. Expired and Damaged write-offs may be granted later only by a new decision.

---

## Cashier

Allowed:

- View medicine availability (Current Stock and Stock Details of the assigned branch)
- Search
- Filter
- View basic stock status

Not allowed:

- Adjust stock
- View purchase costs, or the received quantity, received date, manufacture date, supplier and purchase reference of a batch (absent from Stock Details and the Batch Details modal, as frozen; L11A)
- Perform stock administration

---

# 12. Stock Movements Permissions

## Administrator

Allowed:

- View all stock movements
- Search
- Filter
- View references
- View responsible user
- View source transaction
- Record approved adjustment
- Record damaged stock
- Record expired stock adjustment where supported
- Access reports

The ledger (`/stock-movements`, the active branch) is view-only; adjustments and write-offs are recorded from Stock Details by the Administrator only (plan D18). Built in L11B (plan D19): `MedicineBatchPolicy::adjust` (the buttons, modals and routes `stock.adjustments.store` and `stock.opening-stock.store`, which also carry `role:ADMIN`: the Pharmacist and the Cashier get 403 before any lookup). An Inactive medicine refuses Opening Stock and Adjustment In and allows Adjustment Out, Expired and Damaged. The movement detail modal shows Reference Type to the Administrator only, as frozen: a display difference, not a permission.

---

## Pharmacist

Allowed:

- View stock movements relevant to pharmacy operations (the active branch's ledger)
- Search
- Filter
- Inspect sale/purchase-related movement context

Not allowed in the MVP (plan D18): recording any adjustment or write-off, including damaged or expired stock. That may be granted later only by a new decision.

Default MVP assumption:

**View only**, except actions connected to authorized receiving or dispensing processes.

---

## Cashier

Allowed:

- No standalone Stock Movements page (403, no sidebar entry; plan D18); sale-related stock effects may appear contextually within transaction views

Not allowed:

- Create stock adjustments
- Edit movement history
- Delete movements

---

# 13. Suppliers Permissions

CSV import and template download follow Add permission: Administrator only.

## Administrator

Allowed:

- View
- Add
- Edit
- Activate / Deactivate
- Search
- Filter
- View purchase history (the working branch's purchases, since L9)

There is no Delete (plan D13): a supplier is retired by deactivation.

---

## Pharmacist

Allowed:

- View
- Search
- View supplier contact information where operationally required
- View relevant purchase context

Not allowed:

- Add
- Edit
- Delete
- Change supplier status

---

## Cashier

No Access.

The Suppliers module should not appear in Cashier navigation.

---

# 14. Purchases Permissions

## Administrator

Allowed:

- View all purchases
- Create purchase
- Edit draft purchase
- Add purchase items
- Remove draft items
- Receive stock
- Complete purchase
- Cancel draft purchase
- Search
- Filter
- View supplier
- View purchase details
- Access purchase reports

Completed purchases should not be freely editable.

Purchases are branch-owned: every purchase list, page and action works in the ACTIVE branch only. A Pharmacist sees the purchases of the assigned branch; an Administrator sees the branch they are working in and is told when a purchase belongs to another branch. Cancelling is for a Draft only, one-way, and never deletes the record (plan D16).

---

## Pharmacist

Allowed:

- View purchases
- Search
- Filter
- View purchase details
- View medicine items
- Receive stock against a Draft of the assigned branch (since L10, plan D17: the same Receive Stock page and rules as the Administrator)
- Enter the batch details while receiving (batch number, quantity, manufacture and expiry dates)

Not normally allowed:

- Delete purchase records
- Edit financial purchase totals after completion
- Manage supplier records

---

## Cashier

No Access.

The Purchases module should not appear in Cashier navigation.

---

# 15. Stock Receiving Permissions

## Administrator

Allowed:

- Open receiving workflow
- Verify purchase
- Enter or confirm batch number
- Enter or confirm expiry date
- Confirm quantity received
- Complete receiving
- View receiving history

---

## Pharmacist

Allowed:

- Open receiving workflow
- Verify medicines received
- Enter or confirm batch information
- Confirm expiry details
- Confirm quantities
- Complete stock receiving where authorized

This is one of the Pharmacist's important operational permissions.

---

## Cashier

No Access.

Built in L10 (plan D17): `/purchases/{id}/receive` for the Administrator and the Pharmacist, a Draft of the active branch only; the Cashier gets 403 (role middleware before the record lookup). The acting user is checked again inside the receiving transaction (still active, same role; a Pharmacist still assigned to the purchase's branch). Nobody edits or deletes a batch or a stock movement; there is no partial receiving.

---

# 16. Customers Permissions

CSV import and template download follow Add permission: Administrator, Pharmacist, and Cashier. Cashier imports do not set customer notes, matching the Cashier add form.

Customers are never deleted (plan D14): a customer is retired by deactivation, which keeps sales, receipts and prescriptions intact. There is no uniqueness rule: two customers may share a name, phone or email.

## Administrator

Allowed:

- View
- Add
- Edit (including Notes)
- Search
- Filter
- View related sales
- View related prescriptions
- Activate / Deactivate

---

## Pharmacist

Allowed:

- View
- Add
- Edit (including Notes)
- Search
- Filter
- View prescription history
- View relevant sales history

Not allowed:

- Activate / Deactivate

---

## Cashier

Allowed:

- View
- Add
- Edit basic contact information (name, phone, email, address)
- Search
- Select customer during sale
- View relevant purchase/sales context (own sales at the active branch)

Not allowed:

- Activate / Deactivate
- See or write Notes (forms, details page and CSV import: free text may hold medical details)
- See Prescription History on the customer page
- Access sensitive medical data beyond approved prescription context

---

# 17. Prescriptions Permissions

## Administrator

Allowed:

- View all prescriptions
- Add
- Edit where permitted
- Search
- Filter
- View prescription items
- View customer/patient reference
- View status
- Access related sales/dispensing context

---

## Pharmacist

Allowed:

- Full operational prescription management
- View
- Add
- Edit
- Search
- Filter
- Add prescription items
- Update prescription processing status
- Link prescription to medicine
- Review dosage instructions
- Mark dispensing progress where applicable

The Pharmacist is the primary operational owner of this module.

---

## Cashier

~~Allowed:~~

- ~~Limited view when a prescription is linked to a sale~~
- ~~View approved medicine items required for billing~~
- ~~Link an existing prescription to a sale where workflow supports it~~

**Corrected in L14 (plan D23), as the frozen prototype has it: No Access.** The Cashier has no Prescriptions sidebar item and gets 403 (the frozen Access Denied) on every prescription route, before the prescription is looked up; no Prescription History on customer pages (L7); no prescription picker on the POS (a posted prescription id is ignored). On Sale Details the Cashier sees only the sale's PRE- number as plain text (never notes, dosage, duration or item notes).

Not allowed:

- Create clinical prescription details
- Modify dosage instructions
- Edit prescriber details
- Alter prescription status except through approved sales workflow

## Built in L14 (plan D23)

- **Administrator and Pharmacist, the same rights:** list (search, Status and date filters), details, Add, Edit (Pending or Processing only), Process (Pending to Processing), Cancel (Pending or Processing to Cancelled, for good) and **Dispense**, all in the ACTIVE branch. Another branch's prescription is a 404 (the Administrator is told to switch branch); another organization's is a 404. `PrescriptionPolicy` is the one place that decides it (`limitToVisible()` for the list).
- **Dispense** is a normal sale through the Point of Sale checkout (`SaleCheckoutService::dispense()`) with the prescription's customer and items; it happens at most once (a second Completed sale is refused under a lock) and marks the prescription Dispensed in the same transaction. Recording, editing, processing or cancelling a prescription never changes stock.
- **Sale cancellation (section 21, Administrator only):** cancelling a dispensing sale returns its prescription to Pending, so it can be dispensed again.
- There is no delete. A Dispensed or Cancelled prescription is a historical record and cannot be edited.

---

# 18. Point of Sale Permissions

## Administrator

Allowed:

- Open POS
- Search medicines
- Add sale items
- Select customer
- Adjust quantities
- Remove items
- Complete sale
- Select payment method
- Generate receipt
- View completed sale

---

## Pharmacist

Allowed:

- Full POS operation
- Search medicines
- Add items
- Select customer
- Link prescription where relevant
- Adjust quantities
- Remove items
- Complete sale
- Generate receipt

---

## Cashier

Allowed:

- Full day-to-day POS operation
- Search medicines
- Add items
- Select customer
- Create permitted customer record
- Adjust quantities
- Remove items
- Select payment method
- Complete sale
- Generate receipt

Cashier is one of the primary POS roles.

**Built in L12 (plan D20):** `/pos` for all three roles in the active branch (`SalePolicy::create`); the checkout re-checks on locked rows that the user is still active, in the same role and (Pharmacist, Cashier) still assigned to the branch. "Create permitted customer record" is the Customers page (L7); the POS itself only selects an Active customer or Walk-in. "Link prescription" comes with L14 dispensing (**built in L14, plan D23:** only through the Administrator's or Pharmacist's Dispense action on the prescription; the POS has no prescription picker and ignores a posted prescription id). The receipt row is created at checkout; viewing and printing it is L13. Since L12B only the Administrator cancels a sale (section 21).

---

# 19. POS Restrictions for All Roles

The POS should not allow:

- sale of inactive medicines;
- sale of unavailable quantities;
- sale from expired stock without a blocking rule or clear restriction;
- negative quantities;
- arbitrary manual stock override;
- unauthorized alteration of finalized sales.

---

# 20. Sales History Permissions

## Administrator

Allowed:

- View all sales
- Search
- Filter by date
- Filter by cashier
- Filter by customer
- Filter by payment method
- Filter by status
- View sale details
- View receipt
- Access reports

---

## Pharmacist

Allowed:

- View relevant sales
- Search
- Filter
- View sale details
- View receipt
- View prescription-linked sales

Depending on final implementation, the Pharmacist may see all sales or only operationally relevant sales.

The default MVP direction is:

**View all sales, but without administrative correction powers.**

---

## Cashier

Allowed:

- View relevant sales history
- Search
- Filter
- View sale details
- View receipts

The preferred MVP rule is:

- Cashier may view their own sales by default.
- Broader visibility may be granted later if required.

**Built in L12 (plan D20, decision 7):** Sales History and Sale Details are scoped to the ACTIVE branch for every role (the frozen screen does the same). The Administrator and the Pharmacist see every sale of that branch; the Cashier only their own (and gets 403, the frozen "Access Denied", on another user's sale; Processed By is not shown to the Cashier). `SalePolicy` is the one place that decides it (`view()` and `limitToVisible()`). The Administrator sees another branch's sales by switching branch; on a customer's page the Administrator sees the customer's sales in every branch (ROADMAP.md L7). **Recorded difference:** the filters "by cashier" and "by customer" above are not in the frozen Sales History, which has search (sale reference, customer, Processed By), Payment Method, Status and Date only; L12 builds the frozen screen. View Receipt comes with L13.

---

# 21. Sales Cancellation Permissions

Version 1 should be conservative.

## Administrator

May be allowed to:

- cancel a transaction under controlled rules;
- perform authorized correction workflows.

## Pharmacist

Default:

- View only unless specifically authorized.

## Cashier

Default:

- Cannot independently cancel finalized sales.

Reversal logic should not be casually simulated as normal Edit functionality. Refunds are deferred beyond the MVP.

**Built in L12B (plan D21), as decided:** the Administrator cancels a Completed sale of the active branch made the same day (Africa/Kampala), from Sale Details (Cancel Sale and a confirmation modal with a reason from a fixed list and a note, required for Other). The whole sale only: no partial cancellation, no edit of its lines, no refund. The Pharmacist and the Cashier have no button and get 403 (the role middleware answers before the sale is looked up; `SalePolicy::cancel` and the service check again). Every role that may open the sale sees the Cancellation Information (who, when, why).

---

# 22. Receipts Permissions

## Administrator

Allowed:

- View all receipts
- Search
- Filter
- Print
- Reprint
- Access linked sale

---

## Pharmacist

Allowed:

- View relevant receipts
- Print
- Reprint
- Access linked sale

---

## Cashier

Allowed:

- View receipts linked to permitted sales
- Print
- Reprint

Cashier should not alter finalized receipt contents independently.

**Built in L13 (plan D22):** `/receipts`, `/receipts/{id}` and `/receipts/{id}/print` for all three roles, read-only (GET only; nobody alters a receipt; only a sale cancellation voids one, L12B). A receipt is visible exactly when its sale is (`ReceiptPolicy` asks `SalePolicy`): the ACTIVE branch for every role ("all receipts" and "relevant receipts" are those of the working branch, as for sales; the Administrator switches branch for another), the Cashier only the receipts of their own sales (another user's receipt is the frozen Access Denied, 403). Search and filter: every role, as frozen (Processed By is not shown to the Cashier). Print and reprint: every role that may see a VALID receipt, any number of times, from a separate print page; a voided receipt is viewable, marked VOID, and never printed. Access to the linked sale: the Sale Reference column and Sale Details' View Receipt / Print Receipt link the two; the receipt page has no View Sale button (approved), the sale is reached through Sales History.

---

# 23. Low Stock Alerts Permissions

## Administrator

Allowed:

- View all low-stock alerts
- Search
- Filter
- Navigate to medicine
- Navigate to stock
- Access reports
- Initiate procurement-related follow-up

---

## Pharmacist

Allowed:

- View
- Search
- Filter
- Navigate to medicine
- Navigate to stock

---

## Cashier

Allowed:

- View basic low-stock awareness
- Search where useful

The Cashier should not receive procurement controls.

**Built in L15 (plan D24):** `/alerts/low-stock`, every role, the active branch only (the Administrator's selected branch). Administrator: Go to Purchases (the procurement follow-up) plus the Medicine and Stock buttons; Pharmacist: Medicine and Stock; Cashier: the same cards, search, filters and rows, with "Awareness only" in place of the buttons and no Go to Purchases. Reports are L17 (the Low Stock Report since L17A, plan D26: Administrator and Pharmacist only).

---

# 24. Expiry Alerts Permissions

## Administrator

Allowed:

- View all expiry alerts
- Search
- Filter
- View batch
- View medicine
- View remaining quantity
- Access reports
- Initiate appropriate stock actions

---

## Pharmacist

Allowed:

- Full operational visibility
- Search
- Filter
- View batch
- View medicine
- Review expiring stock
- Review expired stock

The Pharmacist should have strong visibility because expiry awareness is central to medicine handling.

---

## Cashier

Allowed:

- View basic expiry-safe / expired status where relevant
- See warnings necessary to avoid selling expired stock

Not allowed:

- Manage expiry records
- Adjust expired stock

**Built in L15 (plan D24):** `/alerts/expiry`, every role, the active branch only, read-only. Administrator and Pharmacist: Batch (the Batch Details modal with receiving and cost data), Medicine and Stock buttons; the Administrator's stock actions (write-off of expired stock) stay on Stock Details (L11B). Cashier: the same cards, search, filters and rows (status, quantity, expiry date, days), with "Awareness only" in place of the buttons, no Batch modal and no cost, supplier or receiving data. Reports are L17 (the Expiry Report since L17A, plan D26: Administrator and Pharmacist only).

---

# 25. Reports Permissions

## Administrator

Allowed access to all MVP reports:

- Sales Report
- Stock Report
- Low Stock Report
- Expiry Report
- Purchase Report
- Stock Movement Report

May:

- filter;
- select date ranges;
- print;
- use export UI where available.

---

## Pharmacist

Allowed access to relevant operational reports:

- Stock Report
- Low Stock Report
- Expiry Report
- Sales Report where required
- Stock Movement Report where required

Default excluded report:

- sensitive procurement financial analysis beyond operational need.

---

## Cashier

No standalone Reports workspace.

Sales-related information remains available through Sales History and Receipts (own sales and receipts).

Cashier should not access:

- supplier purchasing reports;
- purchase costs;
- organization-wide stock valuation;
- user activity administration.

**Built in L17A (plan D26), as decided:**

- **Cashier:** no Reports page at all. Every `/reports/*` route is `role:ADMIN,PHARMACIST` and answers 403 before anything is read; the sidebar has no Reports item. Sales History and Receipts stay the Cashier's sales views.
- **Pharmacist:** all seven frozen tabs (Overview, Sales, Inventory, Purchases, Low Stock, Expiry, Stock Movement), the Purchases Report included (it already sees purchase totals on `/purchases`), for its **assigned branch only**. The Report Scope select is the frozen disabled "Assigned Branch (<name>)"; a `scope=all` in the address is ignored, and the report shows the branch.
- **Administrator:** all seven tabs, with **Current Branch** (the active branch, the default) or **All Branches** (every branch of the organization, Inactive ones included and marked "(Inactive)"). All Branches is a reporting scope only: it never changes the active branch in the top bar. On All Branches, View (Inventory) opens Stock Details only for the active branch's rows; other rows show "Branch-aware".
- Built in L17A: the Inventory, Low Stock and Expiry reports ("As of today"), filters and Print Report. No cost of goods sold, profit or stock valuation in L17 (D26 decision 6). Nothing on a report page shows a cost, supplier or receiving value.
- **Built in L17B (plan D26):** the Overview at `/reports`, the date periods (Today, Last 7 Days, Last 30 Days, This Month, Custom Range) and the Sales, Purchases and Stock Movement reports, with the same roles and scopes as above (the Pharmacist's own branch; the Administrator's Current Branch or All Branches). Each report shows exactly the rows its module page shows that role for the same dates and filters (Sales History through `SalePolicy::limitToVisible()`, the Purchases list, Stock Movements). The Purchases Report shows supplier names and purchase totals, which the Pharmacist already sees on `/purchases`; it shows no unit cost. View opens a sale's or a purchase's details only on the active branch's rows. Export CSV stays disabled until **L17C**; no permission changes there.
- **Built in L17C (plan D26):** Export CSV on the six report tabs (`/reports/<tab>/export`), with exactly the report's access: the Administrator (Current Branch or All Branches) and the Pharmacist (its own branch; `scope=all` ignored); the Cashier gets 403 before anything is read. The file holds every row the report shows that user for the same scope, period and filters (all pages), and the same columns as the page (Branch first, no unit cost or other value the page does not show). No permission changed.

---

# 26. Users Module Permissions

## Administrator

Allowed:

- View users
- Add user
- Edit user
- Assign supported role
- Activate / Deactivate user
- Search
- Filter by role
- Filter by status
- Reset another user's password by typing a new one in Edit (there is no reset email; your own password is changed from Profile)
- View user details

Administrator should not casually delete users with transaction history.

Deactivation is preferred where historical accountability must be preserved.

---

## Pharmacist

No Access.

---

## Cashier

No Access.

The Users module should not appear in Pharmacist or Cashier navigation.

---

# 26A. Branch Management Permissions

`Administration → Branches` at `/branches`. Introduced in Phase L3B.

## Administrator

Allowed:

- View branches
- Search and filter by status
- View branch details
- Add branch
- Edit branch
- Activate / Deactivate branch
- Transfer the main-branch designation

Not allowed: deleting a branch, deactivating the main branch, deactivating a branch with active assigned staff, having zero or more than one main branch.

## Pharmacist

No Access.

## Cashier

No Access.

The Branches entry must not appear in Pharmacist or Cashier navigation, and every `/branches` route is blocked server-side for them.

---

# 27. Profile Permissions

All roles may manage their own profile.

## Administrator

Allowed:

- View own profile
- Edit own permitted personal information
- Update profile image
- Change password UI

## Pharmacist

Allowed:

- View own profile
- Edit own permitted personal information
- Update profile image
- Change password UI

## Cashier

Allowed:

- View own profile
- Edit own permitted personal information
- Update profile image
- Change password UI

A user must not use the Profile page to:

- change their own role;
- activate themselves;
- grant themselves permissions.

**As built in L18 (plan D27):** My Profile at `/profile`, the same for all three roles: view own profile, edit own name, email, phone and username, and change own password with the current password. Role, branch assignment and account status are shown read only and never read from the request; there is no user id in any address or form, so a user can reach only their own account. **"Update profile image" is deferred to L19** (plan D27 decision 2), after the logo upload sets the storage pattern; until then the page shows the initials avatar and `profile_image` stays empty. **Moved again in L19 to L21** (plan D28 decision 4): the profile image is built after the logo upload is proven on Laravel Cloud, with the same pattern (AGENTS.md section 67); the initials avatar stays until then.

---

# 28. System Settings Permissions

## Administrator

Allowed:

- View settings
- Edit pharmacy name
- Edit contact details
- Edit logo
- Edit address
- Edit receipt header/footer
- Configure currency presentation
- Configure allowed general preferences
- Configure low-stock defaults where supported
- Configure expiry warning threshold where supported

---

## Pharmacist

No Access.

---

## Cashier

No Access.

System Settings should not appear in Pharmacist or Cashier navigation.

**As built in L19 (plan D28):** `/settings`, the Administrator only: `role:ADMIN` runs first on every settings route, so the Pharmacist and the Cashier get 403 before anything is read, and neither sees a System Settings item in the sidebar or the account menu. The Administrator views settings and edits the pharmacy name, phone, email and address (Pharmacy Profile), the receipt header and footer (Receipt Settings), the expiry warning threshold (Inventory & Expiry, 1 to 365 days) and the logo (upload, replace, Remove Logo). Always the Administrator's own organization's settings: there is no organization or settings id in any address or form. Not configurable: the currency (shown read-only as UGX; "Configure currency presentation" is not offered, plan section 65), the low-stock default (stock status uses each medicine's reorder level), the timezone, a slogan and other general preferences. The logo is served by the application to the organization's own users, and to the sign-in page only while exactly one organization exists.

---

# 29. Sidebar Visibility Matrix

## Administrator Sidebar

Should include:

- Dashboard
- Inventory
  - Medicines
  - Categories
  - Current Stock
  - Stock Movements
- Procurement
  - Suppliers
  - Purchases
- Sales
  - Point of Sale
  - Sales History
  - Receipts
- Pharmacy
  - Prescriptions
- Customers
- Alerts
  - Low Stock
  - Expiry Alerts
- Reports
- Administration
  - Branches
  - Users
- Profile
- System Settings

---

## Pharmacist Sidebar

Should include:

- Dashboard
- Inventory
  - Medicines
  - Categories
  - Current Stock
  - Stock Movements
- Procurement
  - Suppliers
  - Purchases
- Sales
  - Point of Sale
  - Sales History
  - Receipts
- Pharmacy
  - Prescriptions
- Customers
- Alerts
  - Low Stock
  - Expiry Alerts
- Reports
- Profile

Should not include:

- Users
- System Settings

---

## Cashier Sidebar

Should include:

- Dashboard
- Sales
  - Point of Sale
  - Sales History
  - Receipts
- Customers
- Inventory
  - Medicines
  - Current Stock
- Alerts
  - Low Stock
  - Expiry Alerts
- Profile

Should not include:

- Categories management
- Suppliers
- Purchases
- Stock Movements administration
- Users
- System Settings
- full procurement reporting

---

# 30. Action Button Visibility Rules

UI buttons must reflect role permissions.

Examples:

## Administrator

May see:

- Add Medicine
- Edit Medicine
- Add Supplier
- Record Purchase
- Receive Stock
- Add Customer
- Add Prescription
- New Sale
- Add User
- Edit Settings

---

## Pharmacist

May see:

- Add Medicine
- Edit Medicine
- Add Customer
- Add Prescription
- Receive Stock where permitted
- New Sale

Should not see:

- Add User
- Edit System Settings
- Delete Supplier

---

## Cashier

May see:

- New Sale
- Add Customer
- Edit Customer
- View Medicine
- Print Receipt

Should not see:

- Add Medicine
- Edit Medicine
- Add Supplier
- Receive Stock
- Manage Users
- Edit System Settings

---

# 31. Delete Permission Philosophy

Delete actions should be minimized where records contribute to operational history.

Preferred pattern:

## Safe to Delete

Records with no dependent historical transactions may sometimes be deleted.

## Prefer Deactivation

Use deactivation for:

- users;
- medicines;
- suppliers;
- customers where appropriate.

## Do Not Delete Freely

Avoid unrestricted deletion of:

- completed purchases;
- completed sales;
- receipts;
- stock movements;
- received batches;
- historical prescriptions.

These should remain available for accountability.

---

# 32. Sensitive Data Visibility

The system should restrict sensitive data by role.

Examples:

## Purchase Cost

Administrator:
- Allowed

Pharmacist:
- Allowed where needed for receiving/stock work

Cashier:
- Hidden by default

## Supplier Details

Administrator:
- Full

Pharmacist:
- Operational View

Cashier:
- No Access

## User Administration

Administrator:
- Full

Pharmacist:
- No Access

Cashier:
- No Access

## Customer Notes and Prescription History

Administrator:
- Allowed

Pharmacist:
- Allowed

Cashier:
- Hidden (not shown, validated, saved or imported; not rendered on the details page)

---

# 33. Data Scope Principles

Role access may also depend on which records a role should see.

## Administrator

Default:

- organization-wide records.

## Pharmacist

Default:

- organization-wide pharmacy operational records where required.

## Cashier

Default:

- own sales and relevant customer/stock information.

This distinction should later be reflected in Laravel queries and policies.

---

# 34. Dashboard Metric Visibility Matrix

| Metric | Administrator | Pharmacist | Cashier |
|---|---|---|---|
| Total Medicines | Yes | Yes | Optional (L16: not shown) |
| Current Stock Summary | Yes | Yes | Limited |
| Low Stock Count | Yes | Yes | Yes |
| Expiring Soon Count | Yes | Yes | Limited |
| Expired Batch Count | Yes | Yes | Limited |
| Today's Sales | Yes | Relevant | Yes |
| Purchase Totals | Yes | Limited | No |
| Recent Purchases | Yes | View | No |
| Recent Sales | Yes | Yes | Own / Relevant |
| User Count | Yes | No | No |
| Supplier Count | Yes | Optional | No |
| Prescription Activity | Yes | Yes | No (L14, plan D23: the Cashier has no prescription access) |

**As built in L16 (plan D25):** every metric is for the **active branch** (Total Medicines, shown as Active Medicines, is the organization's catalog); organization-wide figures are L17 reports. Administrator: Active Medicines, Saleable Stock, Low Stock, Expiring Batches, the Expired / Out of Stock / Low Stock / Expiring Soon alert counts, Today's Sales, Recent Sales, Recent Purchases (Received), Top Selling (no purchase totals, user or supplier counts: not on the frozen dashboard; Prescription Activity is the Pharmacist's dashboard only). Pharmacist: Active Medicines, Low Stock, Expiring Batches, Pending Prescriptions (Pending + Processing), Today's Pharmacy Sales (every seller in the branch), the Expiry Alerts, Low Stock, Pending Prescriptions and Recent Receiving tables. Cashier: **own** Today's Sales, Transactions, Receipts Generated (valid only), Recent Sales and Recent Receipts; Low Stock Awareness and the Out of Stock / Low Stock counts; no purchase, supplier, cost or prescription data.

---

# 35. Report Visibility Matrix

| Report | Administrator | Pharmacist | Cashier |
|---|---|---|---|
| Sales Report | Full | View | Own / Limited |
| Stock Report | Full | View | Limited |
| Low Stock Report | Full | View | Limited |
| Expiry Report | Full | View | Limited |
| Purchase Report | Full | View where relevant | No |
| Stock Movement Report | Full | View | No / Limited |

**As built (L17A, plan D26):** the **Cashier has none of these reports** (403 on every `/reports/*` route, no sidebar item; the "Own / Limited" and "Limited" cells above are served by Sales History, Receipts, Current Stock and the alert pages instead). The **Pharmacist** sees every report, the Purchase Report included, for its assigned branch only (`scope=all` ignored). The **Administrator** sees every report for the active branch or All Branches. In L17A the Stock (Inventory), Low Stock and Expiry reports are built; L17B built Sales, Purchase, Stock Movement and the Overview with the same visibility (each equal, row for row, to its module page for that role); L17C built Export CSV on the six report tabs with the same visibility (the file equals every page of the report for that role; the Cashier gets 403).

---

# 36. CRUD Summary Matrix

| Module | Admin | Pharmacist | Cashier |
|---|---|---|---|
| Categories | CRUD | R | R |
| Medicines | CRU + Activate/Deactivate (no delete) | CRU | R |
| Batches | R / Controlled U | R | Limited R |
| Stock | R / Adjust (L11B) | R | R (no costs) |
| Stock Movements | CR (created only by the controlled workflows) | R | None (no page; D18) |
| Suppliers | CRU + Activate/Deactivate (no delete) | R | None |
| Purchases | CRUD / Process | R / Process | None |
| Customers | CRU + Activate/Deactivate (no delete) | CRU | CRU (no Notes) |
| Prescriptions | CRU / Process / Cancel / Dispense (no delete; L14) | CRU / Process / Cancel / Dispense (no delete; L14) | None (L14, plan D23) |
| Sales | CR / Controlled Cancel | CR | CR |
| Receipts | R / Print | R / Print | R / Print |
| Branches | CRU / Activate-Deactivate | None | None |
| Users | CRUD* | None | None |
| Settings | RU | None | None |
| Profile | Own RU | Own RU | Own RU |

Legend:

- C = Create
- R = Read/View
- U = Update
- D = Delete
- `*` = Delete subject to historical/data-integrity rules

---

# 37. UI Permission Simulation Rules

During the UI/UX phase:

- role-based pages may be demonstrated through separate role states or sample role switching;
- buttons should visibly respect the intended role;
- restricted actions should not appear in the wrong role's interface;
- disabled controls should not be used as a substitute for proper access design unless there is a UX reason to show them;
- role behavior should be consistent across all pages.

---

# 38. Laravel Authorization Direction

During backend implementation, this matrix should be translated into real authorization controls.

Possible Laravel mechanisms include:

- middleware;
- policies;
- gates;
- role checks;
- model-level authorization;
- controller-level authorization;
- query scoping.

The exact Laravel architecture will be decided later.

This document defines **what** is allowed, not the final code-level mechanism.

---

# 39. Permission Testing Requirements

Each module should eventually be tested against all three roles.

For each role verify:

1. Is the sidebar item visible?
2. Can the page be opened directly?
3. Are permitted buttons visible?
4. Are forbidden buttons hidden?
5. Are read-only fields protected?
6. Can restricted actions be triggered manually?
7. Does record visibility match scope?
8. Do dashboards expose only allowed information?
9. Do reports respect role restrictions?

---

# 40. Permission Conflict Rule

If a UI page, future requirement, or implementation contradicts this document:

1. Stop and identify the conflict.
2. Compare with `PRODUCT_VISION.md`.
3. Compare with `MVP_SCOPE.md`.
4. Update the documentation if the business decision has changed.
5. Do not silently invent new access rules.

---

# 41. Role Expansion Rule

If a future version introduces roles such as:

- Branch Manager
- Storekeeper
- Procurement Officer
- Accountant
- Super Administrator

they must be handled as a formal future scope change.

They are not part of the current MVP.

---

# 42. Final Role Definitions

## Administrator

The Administrator owns system oversight and configuration.

Primary domains:

- inventory;
- procurement;
- sales oversight;
- reporting;
- users;
- settings.

---

## Pharmacist

The Pharmacist owns medicine-centric operational workflows.

Primary domains:

- medicines;
- inventory visibility;
- prescriptions;
- expiry management;
- stock receiving;
- customers;
- sales support.

---

## Cashier

The Cashier owns front-counter transaction workflows.

Primary domains:

- POS;
- customer selection;
- sales;
- receipts;
- limited product and stock visibility.

---

# 43. Approval Status

**Status:** Initial Role Permission Matrix — Ready for Review

Once approved, this document becomes the authoritative access-control reference for the Pharmacy Management System MVP.

The next architecture document is:

**`INFORMATION_ARCHITECTURE.md`**

That document will define:

- sidebar hierarchy;
- module grouping;
- page hierarchy;
- routes / page destinations conceptually;
- page purposes;
- page-level actions;
- table structure;
- forms;
- filters;
- navigation relationships;
- role-based page visibility.
