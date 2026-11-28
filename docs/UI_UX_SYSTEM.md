# UI_UX_SYSTEM.md

## Pharmacy Management System

**Document Type:** UI/UX Design System Specification  
**Project:** Pharmacy Management System  
**Primary Market:** Uganda  
**Planned Backend:** PHP / Laravel  
**Current Development Mode:** UI/UX Template First  
**Frontend Direction:** HTML5, CSS3, Bootstrap 5, JavaScript, Lucide Icons  
**Supported Roles:** Administrator, Pharmacist, Cashier  
**Parent Documents:** `PRODUCT_VISION.md`, `MVP_SCOPE.md`, `ROLE_PERMISSION_MATRIX.md`, `INFORMATION_ARCHITECTURE.md`, `SRS.md`, `DATABASE_DESIGN.md`

---

## Branch Context (Phase 13)

Show the current branch compactly in the topbar. Administrators receive an accessible branch selector; Pharmacists and Cashiers receive read-only branch context. Branch-sensitive views must use the centralized active branch and must not imply a shared stock pool. `Administration → Branches` follows the shared list, filter, pagination, modal, toast, and deactivate patterns.

# 1. Document Purpose

This document defines the visual language, interaction rules, reusable components, layout standards, responsive behavior, CRUD behavior, table behavior, filtering conventions, and role-aware UI rules for the Pharmacy Management System.

It exists to ensure that all pages feel like parts of one intentional product rather than independently generated screens.

This document is the authoritative UI/UX reference for:

- application shell;
- sidebar;
- header;
- footer;
- page layout;
- typography;
- spacing;
- cards;
- buttons;
- forms;
- tables;
- status badges;
- search;
- filters;
- pagination;
- modals;
- dropdowns;
- toasts;
- confirmations;
- empty states;
- loading states;
- validation;
- responsive design;
- CRUD interactions;
- role-based UI behavior;
- future Blade component conversion.

---

# 2. UI/UX Product Identity

The Pharmacy Management System should feel:

- professional;
- modern;
- calm;
- trustworthy;
- operationally efficient;
- clean;
- pharmacy-specific;
- commercially viable.

The interface should not feel like:

- a generic Bootstrap admin template with renamed labels;
- a hospital information system;
- a student CRUD exercise;
- a cluttered ERP;
- an overly decorative dashboard.

The product should visually communicate clarity, health-sector professionalism, inventory control, and speed.

---

# 3. Design Principles

## 3.1 Clarity First

Users should understand:

- where they are;
- what they can do;
- what the current state is;
- what happens after an action.

---

## 3.2 Consistency Over Novelty

Similar actions must look and behave the same across modules.

Examples:

- all Add buttons use the same pattern;
- all Edit flows use the same pattern;
- filters appear in predictable locations;
- pagination is consistent;
- status badges use standardized language.

---

## 3.3 Operational Density Without Clutter

Pharmacy systems contain many tables and records.

The UI should present useful information efficiently while preserving readable spacing.

---

## 3.4 Role Awareness

Users should see only the actions and navigation relevant to their role.

The UI must reflect `ROLE_PERMISSION_MATRIX.md`.

---

## 3.5 Backend Readiness

The frontend structure should be reusable later as Laravel Blade layouts and components.

---

# 4. Technology Direction

Preferred frontend stack:

- HTML5
- CSS3
- Bootstrap 5
- Vanilla JavaScript
- Lucide Icons

Avoid unnecessary frontend frameworks unless explicitly approved.

Do not introduce:

- React;
- Vue;
- Angular;
- jQuery-heavy dependencies;

during this UI template phase unless formally approved.

---

# 5. Global Layout Structure

Recommended application structure:

```text
<body>
  <div class="app-shell">

    <aside class="sidebar">
    </aside>

    <div class="app-main">

      <header class="topbar">
      </header>

      <main class="page-content">
      </main>

      <footer class="app-footer">
      </footer>

    </div>

  </div>
</body>
```

---

# 6. Application Shell

## Desktop

Recommended structure:

- fixed or sticky sidebar;
- sticky top header;
- scrollable main content;
- footer at bottom of content.

## General Goals

- content should never hide behind the sidebar;
- header should remain visually distinct;
- content should maintain generous horizontal padding;
- layout should feel stable during navigation.

---

# 7. Sidebar System

## Purpose

The sidebar is the primary application navigation.

## Visual Character

- modern;
- calm;
- structured;
- clear active states;
- rounded active item;
- consistent icon usage;
- visible hierarchy.

## Suggested Width

Desktop:

`250px – 280px`

Collapsed:

`72px – 84px`

Exact values may be tuned during implementation.

---

# 8. Sidebar Sections

The sidebar should follow `INFORMATION_ARCHITECTURE.md`.

Example Administrator structure:

```text
Dashboard

Inventory
  Medicines
  Categories
  Current Stock
  Stock Movements

Procurement
  Suppliers
  Purchases

Sales
  Point of Sale
  Sales History
  Receipts

Pharmacy
  Prescriptions

Customers

Alerts
  Low Stock
  Expiry Alerts

Reports

Administration
  Users

Profile
System Settings
```

---

# 9. Sidebar Item Rules

Each item should include:

- icon;
- label;
- active state;
- hover state;
- keyboard focus state.

Grouped items should include:

- expandable parent;
- chevron;
- smooth transition;
- retained expanded state for current page.

---

# 10. Sidebar Active State

The active item should:

- have a clearly differentiated background;
- use rounded corners;
- preserve readable contrast;
- remain active on detail sub-pages.

Example:

If user is on:

`/purchases/15`

then:

- Procurement remains expanded;
- Purchases remains active.

---

# 11. Sidebar Collapsed State

When collapsed:

- icons remain visible;
- labels may hide;
- tooltips should identify items;
- nested navigation should remain accessible;
- active state must remain visible.

---

# 12. Mobile Sidebar

On mobile/tablet:

- use off-canvas/drawer behavior;
- include overlay;
- include close button;
- prevent background scroll where appropriate;
- close after navigation.

---

# 13. Header / Topbar

The topbar may contain:

- mobile menu toggle;
- optional global search;
- notifications shortcut if later approved;
- user avatar;
- user name;
- role;
- account dropdown.

---

# 14. User Dropdown

Recommended items:

- Profile
- Change Password
- Logout

Administrator may additionally see:

- System Settings

Do not duplicate full navigation inside the profile dropdown.

---

# 15. Global Search

Global search should only be implemented if it has real purpose.

If included, it may search:

- Medicines
- Customers
- Sales
- Receipts

Do not create a decorative search box that does nothing.

---

# 16. Footer

Recommended footer text:

`Developed with love by BaCorn Tech`

Include a small heart icon.

Footer should be:

- subtle;
- lightweight;
- consistent;
- non-distracting.

---

# 17. Page Container

Main content should use consistent spacing.

Recommended desktop pattern:

- horizontal padding: 24–32px;
- vertical padding: 24px;
- section gaps: 20–24px.

Mobile padding should reduce appropriately.

---

# 18. Page Header

Each major page should include:

## Left

- Page Title
- Short Description
- Breadcrumb where useful

## Right

- Primary Action

Example:

```text
Medicines
Manage medicine catalog and pricing.

                         [+ Add Medicine]
```

---

# 19. Typography

Recommended typography hierarchy:

## Page Title

- bold;
- high contrast;
- approximately 24–30px.

## Section Title

- approximately 18–22px.

## Card Metric

- approximately 24–32px.

## Body Text

- approximately 14–16px.

## Labels

- approximately 13–14px;
- medium weight.

## Helper Text

- approximately 12–13px;
- subdued.

Typography must remain readable and consistent.

---

# 20. Color Philosophy

Use a restrained palette.

Recommended semantic groups:

- Primary / brand
- Success
- Warning
- Danger
- Info
- Neutral

Do not overuse bright colors.

Color should communicate:

- action;
- state;
- urgency;
- hierarchy.

---

# 21. Pharmacy Visual Direction

The primary theme should suggest:

- cleanliness;
- health;
- trust;
- precision.

Avoid excessive hospital-blue overload.

A balanced pharmacy-oriented palette may combine:

- clean neutral backgrounds;
- a professional primary accent;
- restrained green health/inventory cues;
- amber warning states;
- red danger/expiry states.

Exact colors should be centralized in CSS variables.

---

# 22. CSS Variable Strategy

Use reusable variables.

Example conceptual structure:

```css
:root {
  --primary: ...;
  --primary-soft: ...;
  --success: ...;
  --warning: ...;
  --danger: ...;
  --info: ...;

  --bg-page: ...;
  --bg-card: ...;
  --border-color: ...;

  --text-primary: ...;
  --text-secondary: ...;
  --text-muted: ...;

  --radius-sm: ...;
  --radius-md: ...;
  --radius-lg: ...;

  --shadow-sm: ...;
  --shadow-md: ...;
}
```

Do not scatter unrelated colors throughout module-specific CSS.

---

# 23. Border Radius

Recommended style:

- forms: medium radius;
- buttons: medium radius;
- cards: medium-to-large radius;
- active sidebar item: rounded;
- badges: pill or compact rounded.

Avoid excessive cartoon-like roundness.

---

# 24. Shadows

Use shadows sparingly.

Good use cases:

- modal;
- dropdown;
- raised card;
- floating toast.

Avoid heavy shadows on every element.

---

# 25. Cards

Cards should be used for:

- KPI summaries;
- grouped content;
- dashboards;
- report summaries;
- detail summaries.

Card design:

- subtle border;
- light shadow or none;
- clear padding;
- consistent radius.

---

# 26. KPI / Stat Cards

Dashboard metric cards should contain:

- icon;
- metric label;
- primary value;
- optional trend/context;
- optional secondary note.

Example:

```text
[icon]

Today's Sales
UGX 1,250,000

24 transactions
```

Avoid decorative charts inside every card.

---

# 27. Button System

Standard button categories:

## Primary

Use for main action.

Examples:

- Add Medicine
- Save
- Complete Sale
- Confirm Receiving

## Secondary

Use for alternative action.

Examples:

- Cancel
- Back
- Reset Filters

## Danger

Use for destructive actions.

Examples:

- Delete
- Cancel Transaction
- Remove

## Outline / Ghost

Use for lower-priority actions.

---

# 28. Button Placement

Primary actions:

- top-right of page header;
- bottom-right of form/modal where appropriate.

Forms:

```text
[Cancel] [Save]
```

Danger actions should be visually separated from ordinary actions.

---

# 29. Button Icon Rules

Use Lucide icons consistently.

Examples:

- Plus → Add
- Pencil → Edit
- Eye → View
- Trash → Delete
- Search → Search
- Filter → Filter
- Printer → Print
- Download → Export
- RotateCcw → Reset
- Save → Save

Do not mix unrelated icon families.

---

# 30. Forms

Forms should prioritize clarity.

Use:

- visible labels;
- logical grouping;
- helper text where useful;
- clear validation states;
- appropriate input types.

Avoid placeholder-only labels.

---

# 31. Form Layout

## Simple Forms

Use 1–2 column layout.

## Complex Forms

Group sections.

Example Medicine Form:

```text
Basic Information
  Medicine Name
  Generic Name
  Category

Dosage Information
  Dosage Form
  Strength
  Unit

Commercial Information
  Selling Price
  Reorder Level

Additional Information
  Description
  Status
```

---

# 32. Required Fields

Required fields should be identified clearly.

Recommended:

`Medicine Name *`

Do not rely only on red color.

---

# 33. Validation States

Support:

- valid;
- invalid;
- helper;
- disabled;
- read-only.

Invalid field should show:

- visible border/state;
- short message;
- optional icon.

---

# 34. Select / Dropdown Controls

All selects should:

- match text input height;
- use clear labels;
- preserve selected value on Edit;
- support searchable enhancement only where useful.

Do not make every select searchable unnecessarily.

---

# 35. Searchable Dropdown Use Cases

Useful for:

- Medicine
- Customer
- Supplier
- User

Especially when lists may be large.

---

# 36. Tables

Tables are a major component of this system.

All data tables should prioritize:

- readability;
- consistent headers;
- status clarity;
- usable actions;
- responsive overflow.

---

# 37. Table Header

Headers should:

- use medium font weight;
- have subtle background contrast;
- maintain alignment;
- avoid excessive uppercase.

---

# 38. Table Row Density

Use moderate density.

Rows should be compact enough for operational use but not cramped.

Recommended vertical padding:

approximately 12–14px.

---

# 39. Numeric Alignment

Align numeric values consistently.

Recommended:

- quantity: right-aligned;
- currency: right-aligned;
- counts: right-aligned;
- names/text: left-aligned.

---

# 40. Currency Display

All monetary values should use:

`UGX 25,000`

Use thousands separators consistently.

Do not mix:

- `25,000 UGX`
- `UGX25,000`
- `Shs 25,000`

unless specifically approved.

---

# 41. Table Action Column

Actions should be placed in the final column.

Preferred pattern:

- View button or icon
- More Actions dropdown

or:

- compact icon buttons

Choose one pattern and use consistently per table family.

---

# 42. Row Action Rules

Actions must match role permissions.

Example Cashier medicine row:

Allowed:

- View
- View Stock

Not allowed:

- Edit
- Delete

Do not show forbidden actions as disabled unless there is a deliberate UX reason.

---

# 43. Search and Filter Bar

Recommended pattern:

```text
[ Search records... ] [ Filter 1 ] [ Filter 2 ] [ Filter 3 ] [ Reset ]
```

Search should appear before filters.

---

# 44. Filter Container

Recommended:

- single responsive row;
- subtle border/background;
- wraps gracefully;
- Reset Filters visible when needed.

---

# 45. Reset Filters

Use a consistent action:

`Reset Filters`

Icon:

`RotateCcw`

Reset should restore:

- search;
- selects;
- date range;
- default state.

---

# 46. Date Filters

Use clearly labelled fields:

- Date From
- Date To

Avoid ambiguous date placeholders.

---

# 47. Pagination

Use one global pattern.

Example:

```text
Showing 1–10 of 57 records

[Previous] [1] [2] [3] [Next]
```

Pagination should align cleanly at table footer.

---

# 48. Status Badge System

Statuses must be standardized.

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

- Pending
- Processing
- Dispensed
- Cancelled

---

# 49. Status Badge Color Intent

Use semantic meaning.

Examples:

- Active / Completed / In Stock → success
- Draft / Pending / Expiring Soon / Low Stock → warning
- Cancelled / Expired / Out of Stock → danger
- Processing → info

Do not rely on color alone; always include text.

---

# 50. Modal System

Use modals for compact workflows.

Good uses:

- Add Category
- Edit Category
- Add Supplier
- Edit Supplier
- Add Customer
- Edit Customer
- Confirm Delete
- Quick View

Avoid modals for:

- Purchases
- POS
- Stock Receiving
- Complex Reports
- Large multi-item forms

---

# 51. Modal Layout

Recommended structure:

```text
Modal Header
  Title
  Close

Modal Body
  Form / content

Modal Footer
  Cancel
  Save
```

---

# 52. Edit Modal Contract

When opening Edit:

- all values must match selected record;
- select options must reflect current value;
- dates must reflect current record;
- no stale data;
- no defaulting to first row.

---

# 53. Confirmation Dialogs

Use confirmation dialogs for:

- delete;
- deactivate;
- cancel transaction;
- destructive adjustment.

Dialog should state:

- what is being changed;
- consequence;
- confirm action.

Example:

```text
Deactivate Medicine?

This medicine will no longer be available for new sales.

[Cancel] [Deactivate]
```

---

# 54. Toast Notification System

Toasts should appear:

**top-right**

Style:

- solid semantic background;
- readable contrast;
- subtle entrance animation;
- fade-out behavior.

---

# 55. Toast Types

## Success

Examples:

- Medicine saved successfully.
- Purchase received successfully.
- Sale completed successfully.

## Error

Examples:

- Unable to save medicine.
- Sale could not be completed.

## Warning

Examples:

- This medicine is low in stock.
- This batch is nearing expiry.

## Info

Examples:

- Filters have been reset.

---

# 56. Toast Behavior

Recommended behavior:

- slide/fade in;
- auto-dismiss after a few seconds;
- close button;
- no modal blocking.

Success toast should only display after successful simulated or real action.

---

# 57. Empty States

Every business-data page should support empty states.

## No Data

Example:

```text
No medicines have been added yet.

[Add Medicine]
```

## No Search Results

Example:

```text
No medicines match your search.
```

## No Filter Results

Example:

```text
No results match the selected filters.

[Reset Filters]
```

---

# 58. Loading States

Reusable loading patterns:

- skeleton card;
- table skeleton;
- button spinner;
- modal loading state.

Do not show a blank page during loading.

---

# 59. Error States

Support:

- inline validation error;
- page-level error;
- permission denied;
- record not found;
- network/backend error later.

Error messaging should be short and actionable.

---

# 60. Dashboard Charts

Charts should only be used when they communicate useful information.

Potential uses:

- sales trend;
- top-selling medicines;
- stock distribution.

Avoid charts that exist only for visual decoration.

---

# 61. Chart Consistency

If charts are used:

- consistent palette;
- readable labels;
- minimal gridlines;
- no 3D effects;
- responsive sizing.

---

# 62. Medicine List UI

Recommended visual emphasis:

- Medicine Name as primary text
- Generic Name as secondary
- Stock Status badge
- Selling Price
- Category
- Status

Avoid overloading the row.

---

# 63. Stock UI

Stock pages should emphasize:

- Quantity
- Reorder Level
- Stock Status
- Nearest Expiry
- Expiry Status

Critical warnings should be easy to scan.

---

# 64. Expiry UI

Expiry alert pages should clearly distinguish:

- Expiring Soon
- Expired

Recommended secondary information:

- Batch Number
- Quantity Remaining
- Expiry Date
- Days Remaining

---

# 65. Purchase UI

Purchase pages should feel transactional.

Use:

- clear supplier section;
- line-item table;
- calculated totals;
- status badge;
- receiving action.

Draft and Received states should be visually obvious.

---

# 66. POS UI

The POS must prioritize speed.

Recommended desktop layout:

```text
------------------------------------------------
| Search / Product Area | Cart / Payment Area |
------------------------------------------------
```

---

# 67. POS Product Area

Include:

- search;
- category filter;
- product cards or compact list;
- price;
- availability;
- stock status.

Avoid excessively large product cards.

---

# 68. POS Cart

Cart should show:

- Medicine
- Quantity
- Price
- Line Total
- Remove

Quantity controls should be easy to use.

---

# 69. POS Totals

Make totals visually clear.

Hierarchy:

- Subtotal
- Grand Total

Discounts are deferred beyond the MVP, so no Discount row is shown. Grand Total should be visually strongest.

---

# 70. POS Payment Section

Include:

- Customer
- Payment Method
- Amount Paid where applicable
- Change
- Complete Sale

Complete Sale should be prominent.

---

# 71. POS Warnings

Display clear warnings for:

- low stock;
- insufficient stock;
- expired stock;
- inactive medicine.

Expired or unavailable items should not proceed normally.

---

# 72. Receipt UI

Receipt view should be clean and print-friendly.

Include:

- pharmacy identity;
- receipt number;
- date/time;
- cashier;
- customer where relevant;
- item table;
- totals;
- payment method;
- footer.

---

# 73. Print Styles

Use print CSS.

Hide unnecessary UI elements:

- sidebar;
- header;
- buttons;
- filters.

Keep:

- receipt/report content.

---

# 74. Reports UI

Reports should prioritize filtering and readability.

Recommended structure:

```text
Page Header

Report Type / Tabs

Filters

Summary Cards

Results Table

Print / Export
```

---

# 75. Report Export Buttons

Buttons may include:

- Print
- Export

Do not simulate file export unless intentionally implemented.

---

# 76. Breadcrumbs

Use breadcrumbs on deeper pages.

Example:

```text
Inventory / Medicines / Panadol 500mg
```

Breadcrumbs should be secondary, not dominant.

---

# 77. Back Button

Detail pages may include a back button.

Use consistent placement.

Example:

`← Back to Medicines`

Do not use random browser-history behavior when the parent destination is known.

---

# 78. CRUD Contract

Every CRUD module must follow these rules.

## Create

- required fields present;
- fields match database design;
- validation visible;
- success feedback exists.

## Read / View

- selected record shown;
- derived data may appear;
- related information shown where useful.

## Update

- selected record fully populates;
- editable fields only;
- save updates correct record.

## Delete / Deactivate

- role permission checked;
- confirmation required;
- historical integrity preserved.

---

# 79. Record Identity Rule

View/Edit/Delete actions must always act on the clicked record.

The system must never:

- open first record by mistake;
- reuse stale modal data;
- reuse hardcoded sample values;
- update only the image while ignoring other fields.

This rule is mandatory across all modules.

---

# 80. Form-to-Table Consistency Rule

When a user updates a record:

- list table should reflect the change;
- detail page should reflect the change;
- related pages should reflect the change;
- image/avatar changes should propagate;
- guardian-like related fields in future systems must not be omitted.

For this pharmacy project, examples include:

- medicine name;
- category;
- price;
- status;
- customer information;
- supplier information.

---

# 81. Mock Data Consistency Rule

During UI-only development:

- use centralized mock data;
- reuse the same record across pages;
- avoid duplicate conflicting objects;
- persist simulated changes where possible in one session;
- do not hardcode each page independently.

This is essential for realistic UI testing.

---

# 82. Role-Aware UI Contract

The interface must honor role permissions.

## Administrator

May see management actions.

## Pharmacist

May see medicine, prescription, stock, receiving, and sales actions.

## Cashier

May see POS, receipts, customers, and limited stock actions.

Do not render unauthorized buttons.

---

# 83. Role Indicator

The header may display:

- user name;
- role label.

Example:

```text
Sarah Namusoke
Pharmacist
```

Keep subtle.

---

# 84. Responsive Breakpoint Strategy

Use Bootstrap breakpoints consistently.

General intent:

## Large Desktop

Full sidebar and wide tables.

## Desktop / Laptop

Full or collapsible sidebar.

## Tablet

Collapsed sidebar or drawer.

## Mobile

Drawer navigation, stacked content, responsive tables.

---

# 85. Responsive Cards

Dashboard cards should:

- wrap into fewer columns;
- preserve readable spacing;
- avoid narrow compressed content.

---

# 86. Responsive Forms

Desktop:

- 2-column where useful.

Mobile:

- 1-column.

---

# 87. Responsive Tables

Recommended approach:

- wrap table in responsive container;
- allow horizontal scroll;
- hide only non-critical columns if needed.

Do not shrink text excessively.

---

# 88. Accessibility Rules

At minimum:

- form labels required;
- icon-only buttons use accessible labels/tooltips;
- focus states visible;
- keyboard navigation reasonable;
- status includes text;
- contrast readable.

---

# 89. Icon Usage

Use Lucide Icons consistently.

Do not:

- mix Font Awesome and Lucide randomly;
- use different icons for the same action across pages.

---

# 90. Animation Rules

Use subtle motion only.

Good uses:

- sidebar expansion;
- dropdown opening;
- toast entrance;
- modal fade;
- hover transitions.

Avoid:

- excessive bouncing;
- long entrance animations;
- animated tables.

---

# 91. Transition Timing

Recommended:

- fast UI transitions;
- approximately 150–250ms.

Consistency is more important than exact timing.

---

# 92. Search Interaction

Search should:

- clearly indicate searchable context;
- reset cleanly;
- integrate with filters;
- not lose selected filter state unexpectedly.

---

# 93. Filter State

If multiple filters are active:

- results update consistently;
- reset restores defaults;
- selected values remain visible.

---

# 94. Date Display

Use one display format consistently.

Recommended UI format:

`15 Sep 2026`

or another approved human-readable format.

Database storage remains standardized separately.

---

# 95. Time Display

Recommended:

`10:45 AM`

or consistent 24-hour format.

Choose one globally during implementation.

---

# 96. Reference Number Display

References should use monospaced or visually distinct styling where useful.

Examples:

- PUR-2026-000001
- SAL-2026-000001
- RCP-2026-000001

---

# 97. Detail Page Pattern

Recommended:

```text
Page Header

Summary Card

Tabbed or Sectioned Content

Related Tables

Actions
```

---

# 98. Tab Usage

Tabs may be used on detail pages for:

- Overview
- Stock
- Batches
- Movements

Avoid excessive tab nesting.

---

# 99. System Settings UI

Use grouped sections.

Suggested:

- Pharmacy Information
- Receipt Settings
- Inventory Preferences
- General Settings

Avoid one giant unstructured form.

---

# 100. Profile UI

Profile should include:

- image/avatar;
- personal information;
- role display;
- change password section.

Role should be read-only.

---

# 101. Authentication Page

The login page should feel premium and professional.

Recommended desktop layout:

- split-screen or image-backed panel;
- login form aligned left or right;
- pharmacy-oriented visual;
- clear brand identity.

---

# 102. Login Form

Include:

- Email/Username
- Password
- Show/Hide Password
- Remember Me if retained
- Forgot Password
- Login Button

---

# 103. Login Visual Rules

Avoid:

- oversized logo;
- excessive gradients;
- too many decorative shapes;
- generic hospital imagery.

Prefer:

- modern pharmacy image;
- readable overlay text;
- balanced form panel.

---

# 104. Toast Location

Default:

**Top-right corner**

Ensure:

- not hidden under header;
- adequate margin;
- stacked toasts remain readable.

---

# 105. Global Z-Index Strategy

Define consistent layers for:

- sidebar;
- header;
- dropdown;
- modal backdrop;
- modal;
- toast.

Avoid random z-index values across modules.

---

# 106. Utility Classes

Prefer reusable classes for:

- spacing;
- muted text;
- status dots;
- card headers;
- table actions;
- icon buttons;
- filter bars.

Avoid duplicated module-specific CSS.

---

# 107. File Organization Direction

Suggested frontend structure:

```text
assets/
  css/
    app.css
    components.css
    responsive.css

  js/
    app.js
    components.js
    mock-data.js

  images/

  icons/
```

Exact structure may evolve.

---

# 108. Laravel Blade Readiness

UI components should later map naturally to Blade.

Potential future components:

```text
layouts/app.blade.php

components/
  page-header.blade.php
  stat-card.blade.php
  data-table.blade.php
  badge.blade.php
  modal.blade.php
  toast.blade.php
  filter-bar.blade.php
  pagination.blade.php
  confirm-dialog.blade.php
```

Do not implement Blade yet during UI-only phase.

---

# 109. CSS Reuse Rule

Before creating new CSS:

1. inspect existing styles;
2. reuse existing utility/component class;
3. extend global component if needed;
4. only create module-specific CSS when truly necessary.

---

# 110. JavaScript Reuse Rule

Reusable behaviors should be centralized.

Examples:

- modal binding;
- toast handling;
- filters;
- pagination mock behavior;
- sidebar expansion;
- action dropdowns.

Do not duplicate the same JS logic in every module.

---

# 111. Global Table Component Contract

Every data table should support applicable parts of:

- search;
- filters;
- loading state;
- empty state;
- pagination;
- role-aware actions;
- responsive behavior.

---

# 112. Global Modal Contract

The four approved master-data lists (Medicine Categories, Medicines, Suppliers, Customers) place Import CSV and Download Template beside the existing Add action for roles with Add permission. The Import CSV workflow uses a large modal of its own (the `csv-import-modal` Blade component, because the Blade layout has no shared `#appModal`; the prototype used `#appModal`) with a capped, scrollable preview table, clear per-row validation and totals, and a specific disabled-until-valid confirm button. This is a reasoned exception to the compact-modal rule: the bounded preview stays in context without adding a page or changing navigation. Existing buttons, badges, tables, loading state, and top-right toasts are reused.

Every modal should support:

- focus management;
- correct title;
- correct selected record;
- cancel;
- close;
- validation;
- save feedback.

---

# 113. Global Toast Contract

Every success/error message should use the same system.

Do not use:

- browser alert();
- unrelated inline popups;
- inconsistent notification libraries.

In Laravel, controllers trigger the toast through a `toast` session flash that one shared partial reads and passes to the existing `showToast()` (`AGENTS.md` section 57).

---

# 114. Global Dropdown Contract

Dropdowns should:

- align properly;
- remain within viewport;
- close on outside click;
- use consistent spacing;
- use consistent hover behavior.

---

# 115. Global Pagination Contract

Every paginated list should:

- use same layout;
- maintain filters;
- maintain search state;
- display record range.

---

# 116. Global Filter Contract

Every filterable module must use the standard filter bar.

No module should invent a completely different filter layout without documented reason.

---

# 117. Global Edit Contract

Every edit action must:

1. identify selected record;
2. populate all editable fields;
3. preserve related selections;
4. save changes;
5. refresh all relevant views;
6. show success feedback.

This rule is mandatory.

---

# 118. Global Create Contract

Every create action must:

1. validate required fields;
2. create a distinct record;
3. display it in relevant tables;
4. make it available to related workflows;
5. show success feedback.

During UI simulation, this behavior may be implemented with centralized mock-state logic.

---

# 119. Global Delete / Deactivate Contract

Delete or deactivate should:

- require permission;
- require confirmation;
- explain consequence;
- update the table;
- show feedback.

Historical entities should prefer deactivation.

---

# 120. Image Handling

Profile/logo images should:

- use consistent aspect ratio;
- show fallback avatar;
- preview selected image where useful;
- update everywhere the image is referenced.

This avoids inconsistent image state.

---

# 121. Pagination Placement

Recommended:

- table footer;
- count left;
- controls right.

On mobile:

- stack gracefully.

---

# 122. Report Print Layout

Reports should hide:

- navigation;
- filters;
- buttons;
- unrelated UI.

Printed report should preserve:

- report title;
- filter context;
- date range;
- summary;
- table.

---

# 123. Section Spacing

Use consistent vertical rhythm.

Recommended:

- small gap: 8px;
- medium gap: 16px;
- section gap: 24px;
- major gap: 32px.

Exact values may be expressed through Bootstrap utilities and CSS variables.

---

# 124. Text Hierarchy

Do not use too many font sizes.

Keep a clear hierarchy:

- page title;
- section title;
- body;
- label;
- helper.

---

# 125. Icon Button Tooltips

Icon-only buttons must have tooltips.

Examples:

- View
- Edit
- Print
- Delete

---

# 126. Data Table Hover

Row hover may be subtle.

Do not use strong highlighting that competes with selected/alert states.

---

# 127. Warning Row Use

Use row-level warning emphasis sparingly.

Good examples:

- expired batch;
- critically low stock.

Avoid coloring whole tables unnecessarily.

---

# 128. Critical Inventory States

The UI should visually prioritize:

1. Expired
2. Out of Stock
3. Low Stock
4. Expiring Soon

This order reflects operational urgency.

---

# 129. System Feedback Hierarchy

## Success

Short confirmation.

## Warning

Potential issue but action may continue.

## Error

Action failed or blocked.

## Info

Contextual message.

---

# 130. Prevent False Success

A success toast must never show if save logic failed.

During UI mock phase, simulated actions should still follow coherent state updates.

---

# 131. Navigation Consistency Checklist

Every page should verify:

- sidebar item;
- active state;
- group expanded;
- page title;
- breadcrumb;
- primary action;
- back destination.

---

# 132. CRUD Consistency Checklist

Every CRUD module should verify:

- correct fields;
- selected record identity;
- complete edit population;
- table refresh;
- toast;
- role permissions;
- delete/deactivate rule.

---

# 133. Table Consistency Checklist

Verify:

- columns match Information Architecture;
- no undocumented column appears;
- status badge terminology is correct;
- numeric alignment;
- pagination;
- search;
- filters;
- actions.

---

# 134. Form Consistency Checklist

Verify:

- field labels;
- field order;
- required state;
- relationship dropdowns;
- validation;
- cancel behavior;
- save behavior.

---

# 135. Responsive Audit Checklist

Verify at:

- desktop;
- laptop;
- tablet;
- mobile.

Check:

- sidebar;
- header;
- table overflow;
- card wrapping;
- modal width;
- form stacking;
- buttons;
- filter bar.

---

# 136. Cross-Module Audit

Before UI completion:

- Medicine changes should appear in Stock.
- Supplier changes should appear in Purchase views.
- Customer changes should appear in Sales/Prescriptions.
- Sale should link to Receipt.
- Purchase should link to Batch.
- Batch should appear in Expiry Alerts.
- Low Stock should reflect Stock state.

---

# 137. No Hardcoded Business Logic Rule

Do not encode business behavior like:

```javascript
if (medicineName === "Panadol") {
   stock = 100;
}
```

Business relationships should come from reusable data structures.

---

# 138. Mock Data Architecture

Recommended centralized object groups:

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

Related IDs should be reused consistently.

---

# 139. No Duplicate Source-of-Truth Rule

For UI mock phase:

- medicine data should come from one medicine source;
- customer data from one customer source;
- supplier data from one supplier source.

Do not maintain unrelated copies on every page.

---

# 140. Future Backend Replacement Rule

Mock data should be structured so it can later be replaced by Laravel-rendered or API-provided data without redesigning the UI.

---

# 141. UI Naming Consistency

Use:

- Medicine
- Category
- Current Stock
- Stock Movement
- Supplier
- Purchase
- Customer
- Prescription
- Sale
- Receipt

Avoid switching terminology casually.

---

# 142. UI Copy Style

Text should be:

- concise;
- professional;
- clear.

Avoid verbose instructional paragraphs inside routine operational pages.

---

# 143. Button Label Style

Use action verbs.

Examples:

- Add Medicine
- Save Changes
- Receive Stock
- Complete Sale
- Print Receipt
- Reset Filters

Avoid vague labels such as:

- Submit
- Proceed

when a more specific label exists.

---

# 144. Modal Title Style

Examples:

- Add Medicine
- Edit Supplier
- View Customer
- Confirm Deactivation

Avoid generic titles like:

- Form
- Record
- Action

---

# 145. Empty State Icon Usage

Empty-state icons may be used.

Keep them:

- simple;
- muted;
- consistent.

---

# 146. Error Prevention

UI should prevent common mistakes.

Examples:

- disable Complete Sale when cart empty;
- block unavailable stock;
- warn before deactivation;
- prevent negative quantity;
- preserve draft purchase state.

---

# 147. Default Focus

When opening an Add modal:

focus first meaningful field.

When opening POS:

focus medicine search where practical.

---

# 148. Keyboard Efficiency

Important high-frequency screens, especially POS, should support efficient keyboard navigation where practical.

This can be expanded during implementation.

---

# 149. Pharmacy-Specific UX Priorities

The highest-frequency operational screens are expected to be:

1. POS
2. Medicines
3. Current Stock
4. Prescriptions
5. Purchases
6. Alerts

These screens should receive especially careful usability attention.

---

# 150. Design System Change Rule

If a new visual pattern is introduced:

1. verify existing components cannot support it;
2. document the new pattern here;
3. implement globally where appropriate;
4. avoid one-off isolated styling.

---

# 151. UI Sign-Off Criteria

The UI/UX system is successfully implemented when:

- every module uses the same visual language;
- role visibility is correct;
- navigation is consistent;
- CRUD behavior is consistent;
- tables are consistent;
- filters are consistent;
- pagination is consistent;
- toasts are consistent;
- modals are consistent;
- forms are consistent;
- responsive behavior is usable;
- related records remain consistent;
- mock data does not contradict itself.

---

# 152. Recommended First Reference Module

The first complete CRUD reference module should be:

**Medicines**

It should establish the global standard for:

- page header;
- filter bar;
- table;
- status badges;
- actions;
- Add form;
- Edit form;
- View page;
- toast feedback;
- pagination;
- responsive behavior.

Subsequent modules should reuse this pattern rather than reinvent it.

---

# 153. Recommended UI/UX Generation Sequence

After all documentation is approved:

1. Application Shell
2. Sidebar
3. Header
4. Footer
5. Login
6. Dashboard
7. Categories
8. Medicines
9. Medicine Details
10. Current Stock
11. Stock Movements
12. Suppliers
13. Purchases
14. Stock Receiving
15. Customers
16. POS
17. Sales History
18. Receipts
19. Prescriptions
20. Low Stock
21. Expiry Alerts
22. Reports
23. Users
24. Profile
25. Settings
26. Cross-Module Audit
27. Responsive Audit
28. Final UI/UX Sign-Off

---

# 154. Final UI/UX System Summary

The Pharmacy Management System will use a clean, professional, role-aware, pharmacy-focused interface.

The design system prioritizes:

- consistent layout;
- predictable navigation;
- clear operational status;
- efficient tables;
- reusable forms;
- role-aware actions;
- batch/expiry visibility;
- fast POS interaction;
- reliable CRUD behavior;
- responsive design;
- Laravel-ready component structure.

The system should feel intentional, commercial, and cohesive across every module.

---

# 155. Approval Status

**Status:** Initial UI/UX System — Ready for Review

Once approved, this document becomes the authoritative visual and interaction reference for the Pharmacy Management System.

The next architecture document is:

**`AGENTS.md`**

`AGENTS.md` will convert all approved project documentation into operational instructions for Claude/Codex or another coding agent, including:

- mandatory document-reading order;
- UI-only restrictions;
- implementation discipline;
- role rules;
- reuse rules;
- no-hardcoding rules;
- file-inspection requirements;
- module generation workflow;
- validation rules;
- cross-module audit requirements;
- stop conditions for documentation conflicts.
