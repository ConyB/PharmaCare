# AGENTS.md

## Pharmacy Management System

**Document Type:** AI / Coding Agent Operating Instructions  
**Project:** Pharmacy Management System  
**Primary Market:** Uganda  
**Planned Backend:** PHP / Laravel  
**Current Development Mode:** UI/UX TEMPLATE ONLY  
**Supported Roles:** Administrator, Pharmacist, Cashier  
**Status:** Governing Implementation Instructions

---

# 1. Purpose of This File

## Branch Context Rule (Phase 13)

The system supports one organization with multiple physical branches. Never mix physical inventory between branches: every stock, FEFO, alert, purchase receiving, sale, prescription-dispensing, movement, and operational-dashboard query must resolve through centralized `activeBranchId` / stable `branch.id` context. Categories, medicines, customers, and suppliers remain shared. Never implement stock transfers, tenant switching, or tenant fields unless separately approved.

This file defines the mandatory operating rules for any AI coding agent working on the Pharmacy Management System.

It is intended for use with tools such as:

- Claude Code / Claude CLI
- Codex
- Cursor
- other AI-assisted coding environments

This file does not define product requirements independently.

Instead, it enforces the decisions already approved in the project's source-of-truth documents.

The agent must treat this file as the operational execution contract for the project.

---

# 2. Mandatory Source-of-Truth Documents

Before generating or modifying application files, the agent must read and understand the following documents:

1. `PRODUCT_VISION.md`
2. `MVP_SCOPE.md`
3. `ROLE_PERMISSION_MATRIX.md`
4. `INFORMATION_ARCHITECTURE.md`
5. `SRS.md`
6. `DATABASE_DESIGN.md`
7. `UI_UX_SYSTEM.md`
8. `AGENTS.md`

If these files are stored in a `docs/` directory, inspect them from that location.

---

# 3. Mandatory Reading Order

The required reading order is:

```text
PRODUCT_VISION.md
        ↓
MVP_SCOPE.md
        ↓
ROLE_PERMISSION_MATRIX.md
        ↓
INFORMATION_ARCHITECTURE.md
        ↓
SRS.md
        ↓
DATABASE_DESIGN.md
        ↓
UI_UX_SYSTEM.md
        ↓
AGENTS.md
```

The agent must not skip directly to implementation after reading only one or two files.

Each document answers a different question:

- Product Vision → What are we building and why?
- MVP Scope → What belongs in Version 1?
- Role Permission Matrix → Who can do what?
- Information Architecture → Where does everything live?
- SRS → What must the system do?
- Database Design → What data supports the system?
- UI/UX System → How must the interface look and behave?
- AGENTS → How must implementation be performed?

---

# 4. Documentation Precedence

If implementation assumptions conflict with documentation, documentation wins.

Priority order:

1. `PRODUCT_VISION.md`
2. `MVP_SCOPE.md`
3. `ROLE_PERMISSION_MATRIX.md`
4. `INFORMATION_ARCHITECTURE.md`
5. `SRS.md`
6. `DATABASE_DESIGN.md`
7. `UI_UX_SYSTEM.md`
8. implementation code

Do not silently override documented decisions.

---

# 5. Conflict Handling Rule

If two documents appear inconsistent:

1. identify the exact conflict;
2. do not invent a hidden workaround;
3. follow the higher-priority document unless the conflict can be safely resolved from context;
4. document the inconsistency in the implementation summary;
5. avoid introducing new product behavior that has not been approved.

The agent must not solve architectural conflicts by quietly creating new modules, fields, roles, or workflows.

---

# 6. Current Development Mode

## UI/UX TEMPLATE ONLY

The project is currently in a frontend design and interaction phase.

The agent must focus exclusively on:

- HTML
- CSS
- Bootstrap 5
- JavaScript
- Lucide icons
- reusable UI components
- layout
- responsive behavior
- mock interaction
- UI state consistency

---

# 7. Backend Work Is Forbidden During Current Phase

Do NOT implement:

- Laravel controllers
- Laravel models
- migrations
- seeders
- Form Requests
- policies
- middleware
- database queries
- APIs
- authentication backend
- authorization backend
- sessions
- server-side validation
- database persistence
- Eloquent relationships
- jobs
- events
- notifications
- queues

Do not create PHP backend files merely because Laravel is planned later.

---

# 8. Backend-Aware UI Rule

Although backend implementation is forbidden, the UI must remain compatible with future Laravel integration.

This means:

- forms must reflect valid database fields;
- tables must reflect valid stored or derived data;
- relationships must match `DATABASE_DESIGN.md`;
- role visibility must match `ROLE_PERMISSION_MATRIX.md`;
- routes/page hierarchy must match `INFORMATION_ARCHITECTURE.md`;
- validation behavior must reflect `SRS.md`.

---

# 9. No Unapproved Feature Rule

Do not add:

- modules;
- user roles;
- dashboards;
- reports;
- settings;
- workflows;
- database concepts;
- sidebars;
- navigation groups;

unless they are explicitly present in the source-of-truth documents.

---

# 10. Explicitly Forbidden Scope Expansion

Do not introduce:

- multi-branch management
- multi-tenant SaaS
- subscription billing
- accounting
- payroll
- insurance processing
- hospital modules
- laboratory modules
- e-commerce
- delivery tracking
- AI diagnosis
- AI recommendations
- supplier portal
- customer mobile application
- advanced CRM
- loyalty points
- complex warehouse management
- enterprise procurement

These are outside the current MVP.

---

# 11. Supported Roles

The only approved MVP roles are:

- Administrator
- Pharmacist
- Cashier

Do not add:

- Super Admin
- Branch Manager
- Storekeeper
- Accountant
- Procurement Officer
- Sales Manager

unless project documentation is formally updated.

---

# 12. Role Permission Enforcement in UI

Every page must respect `ROLE_PERMISSION_MATRIX.md`.

Before rendering an action, verify:

- Can this role access the module?
- Can this role create?
- Can this role edit?
- Can this role delete?
- Can this role process?
- Can this role view sensitive fields?

Do not expose forbidden controls.

---

# 13. Role Navigation Rules

## Administrator

May access the full approved MVP navigation.

## Pharmacist

Must not receive:

- Users
- System Settings

unless explicitly changed later.

## Cashier

Must not receive:

- Suppliers
- Purchases
- Users
- System Settings
- unrestricted administrative reports
- inventory administration controls

---

# 14. Project Inspection Rule

Before modifying any page or module:

1. inspect existing project structure;
2. inspect shared CSS;
3. inspect shared JavaScript;
4. inspect reusable components;
5. inspect existing layout;
6. inspect mock data;
7. inspect related modules;
8. identify opportunities for reuse.

Never assume the required component does not exist.

---

# 15. Reuse Before Creation

Before creating new:

- CSS
- JavaScript
- modal
- table
- form style
- toast
- pagination
- filter bar
- badge
- button
- card

inspect whether an existing reusable implementation already exists.

Prefer:

```text
Reuse
→ Extend
→ Refactor
→ Create New
```

in that order.

---

# 16. File Duplication Rule

Do not create multiple files that perform the same function.

Avoid patterns such as:

```text
medicines.css
medicine-page.css
medicine-new.css
medicine-custom.css
```

when shared styles can be centralized.

---

# 17. CSS Discipline

Use:

- shared CSS variables;
- shared component classes;
- Bootstrap utilities where appropriate.

Do not scatter:

- hardcoded colors;
- repeated shadows;
- inconsistent radii;
- different button styles;
- different table styles;

across modules.

---

# 18. JavaScript Discipline

Reusable behavior must be centralized where practical.

Examples:

- sidebar interactions
- dropdowns
- toasts
- modal population
- pagination
- filters
- mock state updates
- confirmation dialogs

Do not implement the same logic separately in each page unless necessary.

---

# 19. Mock Data Rule

UI development may use mock data.

However:

- mock data must be structured;
- related IDs must be consistent;
- data must be reusable;
- records must not contradict themselves across pages;
- mock data must be removable later.

Preferred centralized structures:

```text
mockUsers
mockCategories
mockMedicines
mockSuppliers
mockPurchases
mockBatches
mockCustomers
mockPrescriptions
mockSales
mockReceipts
mockStockMovements
```

---

# 20. No Scattered Hardcoded Business Data

Do not create business logic like:

```javascript
if (medicineName === "Panadol") {
    stock = 100;
}
```

Do not repeat unrelated copies of the same medicine/customer/supplier across pages.

---

# 21. Record Identity Rule

When a user clicks:

- View
- Edit
- Delete
- Receive
- Print
- Details

the selected record must remain the same record throughout the workflow.

Never default to:

- first table row;
- first array element;
- stale previously selected record;
- hardcoded sample record.

---

# 22. Edit Population Rule

All Edit actions must populate the selected record's actual current data.

Verify:

- text fields
- textareas
- selects
- dates
- numbers
- checkboxes
- relationship fields
- status fields
- image previews where applicable

No field should silently display another record's data.

---

# 23. Create Persistence Simulation Rule

During UI-only development, if simulated CRUD persistence is implemented:

- newly created records should appear in the correct list;
- related dropdowns should reflect them where appropriate;
- detail views should use the same record;
- edits should update the same state;
- delete/deactivate should update visible state.

Prefer browser-memory/session mock state over disconnected page-specific sample data.

---

# 24. Cross-Page Data Consistency Rule

Changes to a record must be reflected everywhere that record is referenced.

Examples:

## Medicine change

Should propagate to:

- Medicines
- Current Stock
- Stock Details
- Prescriptions
- POS
- Reports

## Supplier change

Should propagate to:

- Suppliers
- Purchases
- Purchase Details

## Customer change

Should propagate to:

- Customers
- Sales
- Prescriptions

---

# 25. Image Consistency Rule

If an image is changed:

- update the local UI state;
- refresh all visual references;
- preserve fallback behavior.

Examples:

- user profile image;
- pharmacy logo.

Do not update only one page while leaving stale copies elsewhere.

---

# 26. Medicine Data Model Rule

The medicine form must not contain:

- batch number
- expiry date
- quantity received
- current stock
- purchase cost

These belong to batch/procurement context.

Use `DATABASE_DESIGN.md`.

---

# 27. Batch Rule

Batch data must remain distinct from medicine catalog data.

A medicine may have multiple batches.

Never collapse:

```text
Medicine
+
Batch
+
Expiry
```

into one generic record.

---

# 28. Stock Rule

Do not model stock as an unrestricted manually editable field.

Stock should conceptually come from:

```text
Purchases
→ Receiving
→ Batches
→ Movements
→ Sales
```

The UI may simulate this relationship but must not contradict it.

---

# 29. Expiry Rule

Expiry is batch-specific.

Never display one universal expiry date on a medicine as though it applies to all stock.

---

# 30. Saleability Rule

The UI must treat the following as non-saleable:

- inactive medicine
- out-of-stock medicine
- expired batch
- insufficient quantity

---

# 31. POS Priority Rule

The POS is a high-frequency screen.

Prioritize:

- speed;
- clear search;
- visible stock;
- fast quantity adjustment;
- clear totals;
- obvious Complete Sale button.

Avoid decorative complexity.

---

# 32. POS State Rule

A sale cannot complete when:

- cart is empty;
- quantity is invalid;
- requested quantity exceeds available stock;
- medicine is inactive;
- available stock is expired.

---

# 33. Purchase Rule

Purchases are transactional, not ordinary CRUD records.

Use clear states:

- Draft
- Received
- Cancelled

Received purchases must not appear fully editable.

---

# 34. Stock Receiving Rule

Receiving must conceptually connect:

```text
Purchase
→ Purchase Item
→ Medicine Batch
→ Stock Movement
→ Current Stock
```

Do not create an isolated "Receive" modal that changes nothing else.

---

# 35. Historical Transaction Rule

Completed records should remain visible.

Do not casually delete:

- completed sales
- receipts
- received purchases
- stock movements
- dispensed prescriptions
- batches with history

---

# 36. Deactivation Rule

Prefer deactivation over deletion for:

- users
- medicines
- suppliers
- customers
- categories

where historical relationships exist.

---

# 37. Page Generation Rule

Every major module should be generated in phases.

Do not jump directly into coding.

---

# 38. Standard Module Workflow

For each module, use this sequence:

## Phase 0 — Context Audit

Read relevant documentation.

Inspect project files.

Identify:

- role permissions;
- database entities;
- navigation location;
- reusable components;
- related modules.

---

## Phase 1 — Requirements Extraction

Summarize:

- module purpose;
- allowed roles;
- primary actions;
- fields;
- table columns;
- filters;
- statuses;
- related modules.

Do not create code yet.

---

## Phase 2 — Existing UI Audit

Inspect:

- shared shell;
- CSS;
- JS;
- modals;
- tables;
- filters;
- pagination;
- toasts.

Determine reuse plan.

---

## Phase 3 — UI Implementation

Implement the page/module.

Follow:

- `INFORMATION_ARCHITECTURE.md`
- `UI_UX_SYSTEM.md`

---

## Phase 4 — CRUD Audit

Verify:

- create
- view
- edit
- delete/deactivate
- role permissions
- selected record identity

---

## Phase 5 — Data Consistency Audit

Verify:

- correct mock object;
- no stale data;
- no duplicate records;
- cross-module propagation.

---

## Phase 6 — Responsive Audit

Check:

- desktop
- laptop
- tablet
- mobile

---

## Phase 7 — Final Verification

Confirm:

- no broken navigation;
- no unauthorized action;
- no undocumented field;
- no duplicate component;
- no console error;
- no hardcoded record bug.

---

# 39. Page Header Contract

Every major page should include:

- page title;
- concise description;
- optional breadcrumb;
- primary action where permitted.

Primary action belongs top-right.

---

# 40. Table Contract

Every applicable data table should support:

- relevant columns only;
- search;
- filters;
- status badges;
- role-aware actions;
- empty state;
- pagination;
- responsive behavior.

---

# 41. Search Contract

Search must target meaningful fields.

Do not add non-functional search controls.

Examples:

## Medicines

- medicine name
- generic name

## Suppliers

- supplier name
- contact person
- phone

## Customers

- name
- phone
- email

---

# 42. Filter Contract

Filters must reflect module requirements.

Use a consistent filter bar.

Do not invent unrelated filters.

---

# 43. Reset Filters Contract

Every multi-filter page should provide:

`Reset Filters`

Reset must clear:

- search
- dropdown filters
- date filters

and restore default dataset.

---

# 44. Pagination Contract

Use one consistent pagination style.

It should include:

- record range;
- previous;
- pages;
- next.

Do not implement pagination on only selected modules.

---

# 45. Status Badge Contract

Use standardized statuses from `UI_UX_SYSTEM.md`.

Do not create synonyms such as:

- Enabled instead of Active
- Finished instead of Completed
- Nearly Expired instead of Expiring Soon

unless documentation is formally changed.

---

# 46. Toast Contract

Use one global toast system.

Location:

**Top-right**

Style:

- solid semantic color;
- readable text;
- fade/slide animation;
- auto-dismiss;
- close control.

Do not use browser `alert()`.

---

# 47. Success Feedback Rule

A success toast must appear only after the state-changing action actually succeeds within the current UI simulation.

Do not show success before the state updates.

---

# 48. Modal Contract

Modals should be used only for compact workflows.

Suitable:

- Add Category
- Edit Category
- Add Supplier
- Edit Supplier
- Add Customer
- Edit Customer
- Confirmation dialogs

Avoid modals for:

- POS
- Purchases
- Stock Receiving
- complex reports
- long multi-item forms

---

# 49. Form Contract

Forms must:

- match database design;
- contain required labels;
- show validation state;
- group fields logically;
- preserve selected relationship values;
- use specific button labels.

---

# 50. Button Label Rule

Prefer:

- Save Changes
- Add Medicine
- Receive Stock
- Complete Sale
- Print Receipt
- Reset Filters

Avoid vague labels such as:

- Submit
- Proceed
- Okay

when a specific action label exists.

---

# 51. Icon Rule

Use Lucide Icons consistently.

Do not mix multiple icon libraries without documented reason.

---

# 52. Layout Rule

Reuse the global shell.

Do not independently rebuild:

- sidebar
- header
- footer

inside every module.

---

# 53. Sidebar State Rule

When on a child/detail route:

- correct group remains expanded;
- parent module remains active.

Examples:

`/medicines/4`
→ Inventory expanded
→ Medicines active

`/purchases/5/receive`
→ Procurement expanded
→ Purchases active

---

# 54. Sidebar Collapse Rule

Collapsed sidebar must preserve:

- icons;
- active state;
- tooltips;
- navigation usability.

---

# 55. Header Rule

The header should consistently contain approved shared elements.

Do not add role-specific random controls without documentation.

---

# 56. Footer Rule

Use:

`Developed with love by BaCorn Tech`

with a subtle heart icon.

---

# 57. Currency Rule

Use:

`UGX 25,000`

consistently.

Do not mix other formats.

---

# 58. Date Rule

Use one readable date format consistently.

Recommended:

`15 Sep 2026`

unless implementation standard changes globally.

---

# 59. Reference Display Rule

Use consistent reference patterns such as:

- PUR-2026-000001
- SAL-2026-000001
- RCP-2026-000001
- PRE-2026-000001

---

# 60. Empty State Rule

Every major listing page should distinguish:

- no records;
- no search results;
- no filtered results.

Provide an appropriate next action.

---

# 61. Loading State Rule

Use reusable:

- skeletons;
- spinners;
- button loading state.

Do not invent different patterns per page.

---

# 62. Error State Rule

Support:

- validation errors;
- permission denied;
- missing record;
- operation failure.

Do not expose technical stack traces in UI mockups.

---

# 63. Responsive Rule

Every generated module must be checked at:

- desktop
- laptop
- tablet
- mobile

Do not postpone all responsive work until the end.

---

# 64. Responsive Table Rule

Use:

- responsive wrappers;
- horizontal scrolling;
- selective column hiding only where safe.

Do not shrink tables until unreadable.

---

# 65. Responsive Form Rule

Desktop:

- up to 2 columns where appropriate.

Mobile:

- 1 column.

---

# 66. Accessibility Rule

At minimum:

- visible labels;
- focus states;
- keyboard-usable controls;
- tooltips/labels for icon-only actions;
- status text in addition to color.

---

# 67. No Decorative Functionality Rule

Do not create:

- fake search;
- fake export;
- fake dropdowns;
- buttons with no behavior;
- filters that do not affect the mock dataset;

unless explicitly marked as visual-only.

Where an interaction is presented as working, make it work consistently.

---

# 68. Export Rule

Do not claim export functionality is implemented unless it actually produces output.

UI may show an Export button only when approved by module requirements.

---

# 69. Print Rule

Receipt/report print views should:

- hide sidebar;
- hide header;
- hide buttons;
- preserve useful content.

---

# 70. Dashboard Rule

Dashboards must be role-aware.

Do not reuse the same dashboard unchanged for all three roles.

---

# 71. Administrator Dashboard

May emphasize:

- overall operations;
- stock alerts;
- purchases;
- sales;
- users;
- reporting.

---

# 72. Pharmacist Dashboard

May emphasize:

- medicines;
- prescriptions;
- expiry;
- low stock;
- stock receiving;
- pharmacy operations.

---

# 73. Cashier Dashboard

May emphasize:

- sales;
- receipts;
- recent transactions;
- POS;
- customer shortcuts.

---

# 74. Report Rule

Reports must answer a real operational question.

Do not create decorative reports.

Approved MVP reports:

- Sales
- Stock
- Low Stock
- Expiry
- Purchases
- Stock Movements

---

# 75. Report Role Rule

Report visibility must follow `ROLE_PERMISSION_MATRIX.md`.

Do not show full procurement or organization-wide administrative reports to Cashier.

---

# 76. Detail Page Rule

Use detail pages for complex record context.

Recommended pattern:

```text
Page Header
Summary
Sections / Tabs
Related Records
Actions
```

---

# 77. Back Navigation Rule

Use logical parent navigation.

Examples:

Medicine Details
→ Medicines

Purchase Details
→ Purchases

Sale Details
→ Sales History

Do not rely only on browser history.

---

# 78. Breadcrumb Rule

Use breadcrumbs on deeper pages where useful.

Example:

`Inventory / Medicines / Panadol 500mg`

---

# 79. Dropdown Rule

Dropdowns must:

- open reliably;
- close on outside click;
- remain in viewport;
- use consistent item spacing;
- preserve role restrictions.

---

# 80. Global Search Rule

If global search is implemented, it must have real mock behavior.

If not functional, omit it rather than displaying decorative UI.

---

# 81. High-Priority Modules

Give extra UX attention to:

1. Point of Sale
2. Medicines
3. Current Stock
4. Prescriptions
5. Purchases
6. Expiry Alerts
7. Low Stock Alerts

---

# 82. Reference CRUD Module

Use **Medicines** as the first complete CRUD reference implementation.

It should establish standards for:

- page header;
- search;
- filters;
- table;
- badges;
- actions;
- Add;
- View;
- Edit;
- pagination;
- toast;
- responsive behavior.

Reuse its patterns elsewhere.

---

# 83. Medicine Module Rules

Medicine UI must support:

- search;
- category filter;
- status filter;
- stock status filter;
- role-aware actions.

Medicine form must use fields approved in `DATABASE_DESIGN.md`.

---

# 84. Stock Module Rules

Stock UI must emphasize:

- current quantity;
- reorder level;
- stock status;
- nearest expiry;
- batch breakdown.

Cashier access is view-oriented.

---

# 85. Supplier Module Rules

Cashier must not see Supplier navigation.

Pharmacist is view-oriented.

Administrator owns management actions.

---

# 86. Purchase Module Rules

Cashier must not see Purchases.

Pharmacist may view/receive.

Administrator owns creation and draft management.

---

# 87. Prescription Module Rules

Pharmacist is the primary operational owner.

Cashier access is limited.

Do not turn prescriptions into full clinical medical records.

---

# 88. User Module Rules

Administrator only.

Do not expose Users to Pharmacist or Cashier.

---

# 89. Settings Module Rules

Administrator only.

Do not expose System Settings to Pharmacist or Cashier.

---

# 90. Profile Rule

All roles may edit approved personal information.

Users must not edit:

- own role;
- own permissions;
- own account activation state.

---

# 91. Delete Rule

Before exposing Delete:

1. verify role;
2. verify entity type;
3. verify history;
4. prefer deactivate if historical references exist.

---

# 92. Confirmation Rule

Destructive actions must use a confirmation dialog.

Examples:

- Delete
- Deactivate
- Cancel Purchase
- Cancel Sale
- Remove Stock

---

# 93. Data Relationship Audit

Before completing a module, verify related data paths.

Examples:

```text
Supplier
→ Purchase
→ Batch
→ Stock
```

```text
Customer
→ Prescription
→ Sale
→ Receipt
```

---

# 94. Cross-Module Link Rule

Where useful, link related entities.

Examples:

- Medicine → Stock
- Medicine → Batches
- Supplier → Purchases
- Purchase → Supplier
- Sale → Receipt
- Customer → Sales
- Customer → Prescriptions
- Batch → Medicine

---

# 95. No Broken Link Rule

Every visible navigation link/action must resolve to a valid page or valid simulated interaction.

Do not leave dead links.

---

# 96. No Duplicate Page Rule

Before creating a new page, check whether equivalent functionality already exists.

Do not create:

- duplicate stock pages;
- duplicate medicine detail pages;
- multiple competing receipt pages.

---

# 97. Commenting Rule

Use clear section comments in large frontend files.

Example:

```html
<!-- Sidebar -->
<!-- Page Header -->
<!-- Filter Bar -->
<!-- Medicines Table -->
<!-- Edit Medicine Modal -->
```

Comments should aid future Blade conversion.

Do not over-comment trivial markup.

---

# 98. Blade Conversion Readiness Rule

Structure HTML so future extraction into Blade is easy.

Prefer reusable boundaries for:

- sidebar;
- header;
- footer;
- page header;
- table;
- modal;
- toast;
- filters.

---

# 99. File Naming Rule

Use predictable names.

Examples:

```text
medicines.html
medicine-details.html
stock.html
suppliers.html
purchases.html
pos.html
sales.html
receipts.html
prescriptions.html
customers.html
reports.html
users.html
profile.html
settings.html
```

Follow existing project conventions if already established.

---

# 100. Module Folder Rule

If the project already uses module folders, preserve them.

Do not reorganize the entire project without explicit need.

---

# 101. Safe Refactoring Rule

Refactor shared CSS/JS only when needed for consistency.

Before refactoring:

- inspect dependencies;
- preserve existing working modules;
- avoid destructive broad rewrites.

---

# 102. Surgical Change Rule

For fixes:

- modify only relevant code;
- avoid rewriting whole pages unnecessarily;
- preserve approved appearance;
- preserve working behavior.

---

# 103. Console Error Rule

Before considering a module complete:

- inspect browser console;
- fix JavaScript errors;
- fix missing asset errors;
- fix selector errors.

---

# 104. HTML Validation Rule

Avoid:

- duplicate IDs;
- malformed nesting;
- missing labels;
- invalid button types inside forms.

---

# 105. JavaScript Data Binding Rule

Use stable record IDs.

Do not identify records solely by:

- row position;
- medicine name;
- visible text.

---

# 106. ID Rule

Mock records should use unique stable IDs.

Example:

```javascript
{
  id: 12,
  name: "Panadol 500mg"
}
```

Actions should bind to `id`.

---

# 107. Edit Binding Rule

Edit buttons should carry or resolve:

- record ID

then fetch the matching record from centralized mock state.

Do not copy static values into HTML.

---

# 108. View Binding Rule

View/details must resolve the selected record by ID.

---

# 109. Filter Data Rule

Filters should operate against centralized data rather than visible table text alone where possible.

---

# 110. Pagination Data Rule

Pagination should work after:

- search;
- filters;
- record creation;
- edit;
- delete/deactivation.

---

# 111. Toast Feedback Rule

After successful Add/Edit/Delete/Deactivate:

1. update state;
2. refresh relevant UI;
3. show toast.

Do not reverse the order.

---

# 112. Selection Reset Rule

After closing a modal:

- clear stale selected IDs where appropriate;
- reset Add forms;
- preserve Edit data only during active edit session.

---

# 113. Form Mode Rule

If one modal is reused for Add/Edit, clearly distinguish modes.

Example:

```text
mode = create
mode = edit
```

Do not accidentally save an Edit as Create or vice versa.

---

# 114. Image Upload Simulation Rule

If image upload is simulated:

- preview selected file;
- update state;
- propagate image;
- support fallback.

---

# 115. Pharmacy Logo Rule

Logo should be configurable in UI settings.

Do not hardcode one pharmacy's identity throughout all pages.

---

# 116. Currency Configuration Rule

UGX is default.

UI examples must remain UGX unless settings simulation changes globally.

---

# 117. Warning Priority Rule

Visually prioritize:

1. Expired
2. Out of Stock
3. Low Stock
4. Expiring Soon

Do not give all warnings identical visual urgency.

---

# 118. FEFO Awareness Rule

The frontend does not implement final stock allocation logic.

However, sale/stock UI should remain compatible with FEFO:

**First Expiry, First Out**

Do not design workflows that contradict this future backend rule.

---

# 119. Reporting Data Integrity Rule

Report mock data should reuse operational datasets where possible.

Do not invent unrelated sales totals that contradict Sales History.

---

# 120. Dashboard Data Integrity Rule

Dashboard counts should be derived from mock datasets where practical.

Avoid hardcoded values that disagree with module data.

---

# 121. Summary Card Rule

Summary cards should represent actual dataset summaries where possible.

---

# 122. Role Simulation Rule

If the template supports role switching for demonstration:

- switch entire navigation;
- switch dashboard;
- switch actions;
- switch visible reports;
- preserve shared data.

Do not only change the role label.

---

# 123. Unauthorized Action Test

For each role, verify:

- hidden sidebar item;
- hidden unauthorized buttons;
- no accessible simulated action from another page.

---

# 124. Final Module Completion Checklist

Before marking any module complete, verify:

## Documentation

- Matches MVP Scope
- Matches permissions
- Matches IA
- Matches SRS
- Matches database
- Matches UI system

## UI

- Header correct
- Filters correct
- Table correct
- Actions correct
- Toast correct
- Pagination correct

## Behavior

- Create works
- View correct record
- Edit correct record
- Delete/deactivate correct record
- Filters work
- Search works

## Consistency

- No stale data
- No duplicate record source
- Related views reflect change

## Quality

- Responsive
- No console errors
- No dead links
- No duplicate IDs

---

# 125. Final Cross-System Audit

After all modules are generated, perform a complete audit.

Check:

## Navigation

- every sidebar item;
- active states;
- expanded groups;
- role visibility.

## CRUD

- create;
- view;
- edit;
- delete/deactivate.

## Data Relationships

- medicines;
- batches;
- stock;
- suppliers;
- purchases;
- customers;
- prescriptions;
- sales;
- receipts.

## UI Standards

- buttons;
- tables;
- filters;
- pagination;
- toasts;
- modals;
- badges;
- forms.

## Responsive Design

- desktop;
- laptop;
- tablet;
- mobile.

---

# 126. Recommended UI Generation Order

Follow this order unless documentation is formally changed:

1. Application Shell
2. Sidebar
3. Header
4. Footer
5. Authentication
6. Dashboard
7. Categories
8. Medicines
9. Medicine Details
10. Batch Views
11. Current Stock
12. Stock Movements
13. Suppliers
14. Purchases
15. Stock Receiving
16. Customers
17. Point of Sale
18. Sales History
19. Receipts
20. Prescriptions
21. Low Stock Alerts
22. Expiry Alerts
23. Reports
24. Users
25. Profile
26. System Settings
27. Cross-Module Audit
28. Responsive Audit
29. Final Sign-Off

---

# 127. Generation Stop Conditions

Stop implementation and report the conflict if:

- a requested feature is outside MVP;
- required database data does not exist in `DATABASE_DESIGN.md`;
- role permission is unclear;
- a navigation destination contradicts IA;
- a page requires an unapproved entity;
- two source documents materially conflict.

Do not improvise silently.

---

# 128. No Premature Laravel Rule

Even if `.php` or Laravel files already exist nearby, do not begin backend integration unless project mode is explicitly changed.

The current task remains:

**UI/UX TEMPLATE ONLY**

---

# 129. Future Laravel Transition Rule

When the project later moves to backend integration, this file must be reviewed and updated.

The future phase may then allow:

- Blade
- routes
- controllers
- models
- migrations
- policies
- Form Requests
- Eloquent
- database persistence

Do not assume that phase has started until explicitly instructed.

---

# 130. Architecture Preservation Rule

Future Laravel implementation must preserve:

- role permissions;
- module structure;
- field definitions;
- relationships;
- UI behavior;
- business rules;

unless documentation is updated first.

---

# 131. Documentation Update Rule

When a product decision changes:

1. update the correct source-of-truth document;
2. update dependent docs;
3. update `AGENTS.md` if operational behavior changes;
4. then update code.

Code must not become the only place where a new requirement exists.

---

# 132. Output Discipline for AI Agents

When completing a generation/fix task:

- state what was inspected;
- state what files were changed;
- state what was reused;
- state what behavior was implemented;
- state what was intentionally not implemented;
- state any documentation conflict.

Keep the summary concise.

---

# 133. Avoid Unnecessary Token Usage

When using AI coding tools:

- inspect only relevant files first;
- do not repeatedly reread unchanged large files unless necessary;
- summarize findings;
- make surgical changes;
- avoid rewriting complete files for minor fixes.

---

# 134. Preserve Working Functionality

Never remove working behavior merely to simplify implementation.

When fixing one issue, test nearby behavior for regression.

---

# 135. No Placeholder Completion Rule

Do not mark a module complete if it contains:

- TODO buttons;
- dead actions;
- fake filters;
- duplicate mock records;
- unpopulated edit forms;
- broken pagination;
- unresponsive tables.

---

# 136. Visual Quality Rule

Pages must feel premium but practical.

Use:

- strong spacing;
- restrained colors;
- clean cards;
- readable tables;
- polished empty states;
- smooth interactions.

Avoid:

- excessive gradients;
- oversized icons;
- clutter;
- random color variation;
- inconsistent borders.

---

# 137. Pharmacy Identity Rule

The design should feel pharmacy-oriented through:

- inventory visibility;
- medicine states;
- expiry warnings;
- prescription context;
- clean visual language.

Do not rely on generic medical imagery alone.

---

# 138. Development Quality Standard

Every implementation should aim for:

- maintainability;
- consistency;
- readability;
- predictable behavior;
- reusable structure;
- clean UX.

---

# 139. Final Agent Operating Principle

The agent must follow this hierarchy:

```text
Documentation
→ Architecture
→ Data Model
→ Interaction Rules
→ UI Implementation
→ Audit
→ Sign-Off
```

Never reverse the process into:

```text
UI Guess
→ Feature Invention
→ Data Patch
→ Permission Fix
→ Documentation Later
```

---

# 140. Approval Status

## CSV import rule

Only Medicine Categories, Medicines, Suppliers, and Customers may offer CSV import and headers-only template download in this UI phase. Show controls only to roles with Add permission; validate each row like the manual Add form, preview errors, and add only valid rows to shared mock state before success feedback. Never import batches, stock, or transactions through this workflow.

**Status:** Initial AGENTS Instructions — Ready for Use

With this file approved, the documentation architecture for the Pharmacy Management System is complete.

The approved source-of-truth set is:

1. `PRODUCT_VISION.md`
2. `MVP_SCOPE.md`
3. `ROLE_PERMISSION_MATRIX.md`
4. `INFORMATION_ARCHITECTURE.md`
5. `SRS.md`
6. `DATABASE_DESIGN.md`
7. `UI_UX_SYSTEM.md`
8. `AGENTS.md`

The next recommended project step is:

**Architectural Consistency Audit**

After that audit passes, begin UI/UX generation with:

**Phase 0 — Application Shell / Project Structure Audit**
