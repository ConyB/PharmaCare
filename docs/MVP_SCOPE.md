# MVP_SCOPE.md

## Pharmacy Management System

**Document Type:** MVP Scope Definition  
**Project:** Pharmacy Management System  
**Primary Market:** Uganda  
**Planned Backend:** PHP / Laravel  
**Current Development Mode:** UI/UX Template First  
**Primary Roles:** Administrator, Pharmacist, Cashier  
**MVP Architecture:** Single pharmacy organization with multiple physical branches  
**Parent Document:** `PRODUCT_VISION.md`

---

# 1. Document Purpose

## Phase 13 — Branch Context

The MVP supports one pharmacy organization with multiple physical branches. Categories, medicines, customers, suppliers, and branding are shared. Purchases, batches, stock movements, sales, receipts, prescriptions, dashboard metrics, current stock, and alerts are branch-scoped. Inter-branch transfers and multi-tenant switching remain out of scope.

This document defines the exact scope of Version 1 of the Pharmacy Management System.

Its purpose is to prevent:

- uncontrolled feature growth;
- unnecessary technical complexity;
- premature enterprise features;
- duplicate modules;
- inconsistent UI generation;
- undocumented functionality;
- AI-generated features that were never approved.

The MVP must remain focused on the essential pharmacy workflows required to operate a small or medium-sized pharmacy effectively.

Any feature not listed as included in this document must be treated as out of scope unless the documentation is formally updated.

---

# 2. MVP Objective

The objective of Version 1 is to deliver a complete, usable, and professional Pharmacy Management System capable of supporting essential day-to-day pharmacy operations.

The MVP should enable a pharmacy to manage:

- users;
- medicines;
- medicine categories;
- medicine batches;
- current stock;
- stock movements;
- suppliers;
- purchases;
- stock receiving;
- customers;
- prescriptions;
- sales;
- receipts;
- low-stock alerts;
- expiry alerts;
- reports;
- profile information;
- system settings.

The MVP should be operationally complete without attempting to become a full hospital, accounting, ERP, logistics, or nationwide pharmacy platform.

---

# 3. MVP Success Definition

Version 1 will be considered successful if authorized users can reliably perform the core pharmacy workflows below:

1. Log into the system.
2. View a role-appropriate dashboard.
3. Register and maintain medicines.
4. Organize medicines into categories.
5. Record supplier information.
6. Record purchases from suppliers.
7. Receive stock into medicine batches.
8. Track current stock quantities.
9. Identify low-stock medicines.
10. Identify expiring and expired batches.
11. Create and complete sales.
12. Generate and review receipts.
13. Maintain optional customer records.
14. Record and review prescriptions.
15. Review stock movement history.
16. Generate practical operational reports.
17. Manage users according to role permissions.
18. Maintain personal profile information.
19. Configure basic pharmacy settings.

---

# 4. MVP Scope Principles

The following principles apply to all Version 1 decisions.

## 4.1 Essential Operations First

Only features required for practical pharmacy operations should be included.

---

## 4.2 Simplicity Over Enterprise Complexity

The MVP should not imitate large ERP, hospital, or pharmaceutical distribution systems.

---

## 4.3 Controlled Inventory

Stock changes should be tied to understandable business events rather than arbitrary quantity edits.

---

## 4.4 Batch-Aware Pharmacy Design

Expiry-sensitive medicine inventory must recognize that one medicine can exist in multiple batches.

---

## 4.5 Role-Based Access

Administrator, Pharmacist, and Cashier must not automatically share identical permissions.

---

## 4.6 UI/UX First, Laravel Later

The current generation phase is limited to the frontend template and interaction simulation.

Real backend functionality will be implemented later in Laravel.

---

# 5. Included MVP Roles

Version 1 supports exactly three operational roles.

## 5.1 Administrator

Primary responsibilities:

- full operational oversight;
- medicine management;
- stock oversight;
- supplier management;
- purchasing;
- sales oversight;
- reporting;
- user management;
- system configuration.

---

## 5.2 Pharmacist

Primary responsibilities:

- medicine access;
- medicine maintenance where permitted;
- stock visibility;
- prescription management;
- expiry monitoring;
- customer interaction;
- sales support;
- relevant operational reports.

---

## 5.3 Cashier

Primary responsibilities:

- Point of Sale;
- customer selection or creation where permitted;
- receipt generation;
- relevant sales history;
- limited inventory visibility.

Detailed permissions will be frozen in `ROLE_PERMISSION_MATRIX.md`.

---

# 6. Included Functional Modules

The MVP includes the following modules.

---

# 7. Authentication Module

## Included

- Login page
- Email/username field presentation
- Password field
- Show/hide password control
- Remember-me presentation if retained
- Forgot-password UI presentation
- Logout interaction
- Login validation states
- Invalid login UI state
- Role-aware post-login destination concept

## UI/UX Phase Limitation

The frontend may simulate authentication states.

## Not Yet Implemented

- real Laravel authentication;
- password hashing;
- session management;
- middleware;
- password reset email delivery;
- backend account lockout.

---

# 8. Dashboard Module

## Included

The dashboard should provide useful operational summaries based on the user's role.

Possible dashboard information includes:

- total medicines;
- current stock summary;
- low-stock count;
- expiring-soon count;
- expired batch count;
- daily sales;
- recent sales;
- recent purchases;
- top-selling medicines;
- stock alerts;
- quick actions.

## Role Awareness

Not every role must see every metric.

Detailed visibility will be defined in `ROLE_PERMISSION_MATRIX.md`.

## Excluded from MVP

- advanced predictive analytics;
- AI forecasting;
- complex BI dashboards;
- custom dashboard builders.

---

# 9. Medicine Categories Module

The included category workflow also supports CSV bulk import with a downloadable, headers-only template.

## Included

- category listing;
- search;
- create category;
- view category;
- edit category;
- activate/deactivate category where appropriate;
- delete category where business rules allow;
- category status;
- medicine count presentation where useful.

## Typical Fields

- Category Name
- Description
- Status

## Excluded

- deeply nested category hierarchies;
- unlimited category trees;
- category-level accounting rules.

---

# 10. Medicines Module

The included medicine catalog workflow also supports CSV bulk import with a downloadable, headers-only template.

## Included

- medicine listing;
- medicine search;
- category filtering;
- stock-status filtering;
- medicine status filtering;
- create medicine;
- view medicine details;
- edit medicine;
- activate/deactivate medicine;
- deactivate a medicine instead of deleting it (there is no delete; plan D12);
- medicine pricing details;
- reorder level;
- dosage information;
- medicine status.

## Typical Medicine Fields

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

## Important Rule

Batch number, batch expiry date, batch purchase cost, and batch quantity must not be incorrectly treated as universal medicine fields.

---

# 11. Medicine Batches Module

Medicine batches may be presented as a dedicated page or as a strongly integrated sub-module depending on the approved Information Architecture.

## Included

- batch listing;
- batch number;
- related medicine;
- supplier or purchase reference where applicable;
- quantity received;
- quantity remaining;
- purchase cost;
- manufacture date where recorded;
- expiry date;
- derived batch state (available / depleted / expired);
- expiry status.

## Included Actions

- view batch;
- inspect batch details;
- review stock remaining;
- inspect related purchase context.

## Restricted Actions

Direct batch quantity manipulation should not bypass stock movement rules.

---

# 12. Current Stock Module

## Included

- current stock listing;
- search;
- category filter;
- stock-status filter;
- expiry-status filter where appropriate;
- quantity available;
- reorder level;
- stock status;
- batch-aware drill-down;
- view medicine stock details.

## Stock Statuses

The MVP should support:

- In Stock
- Low Stock
- Out of Stock

Expiry status is related but distinct.

## Excluded

- multi-warehouse stock;
- branch-to-branch stock transfers;
- complex warehouse bin locations.

---

# 13. Stock Movements Module

## Included

- stock movement history;
- movement reference;
- medicine;
- batch;
- movement type;
- quantity in/out;
- user responsible;
- source reference;
- date/time;
- notes where applicable;
- filtering.

## MVP Movement Types

The data model should be capable of representing:

- purchase receipt;
- sale;
- manual adjustment;
- expired stock;
- damaged stock;
- return where later approved.

The exact editable movement types may be restricted during implementation.

Decided in plan D18: the ledger is view-only (L11A, Administrator and Pharmacist). Manual adjustment (Adjustment In / Out with Opening Stock), expired and damaged stock are recorded from Stock Details by the Administrator only (L11B). Returns stay deferred.

Built in L11B (plan D19): the Record Opening Stock and Adjust / Write Off modals on Stock Details, Administrator only, with a confirm step. No approval step, no reversal or edit of an adjustment, no Pharmacist write-offs, no CSV import of opening stock. An Inactive medicine accepts only the outgoing types (Adjustment Out, Expired, Damaged).

## Excluded

- complex warehouse routing;
- multi-stage transfer approvals;
- logistics workflow engines.

---

# 14. Suppliers Module

The included supplier workflow also supports CSV bulk import with a downloadable, headers-only template.

## Included

- supplier listing;
- search;
- status filter;
- create supplier;
- view supplier;
- edit supplier;
- activate/deactivate supplier (there is no delete: a supplier is retired by deactivation, plan D13);
- supplier purchase history access where appropriate (the Details modal shows the working branch's purchase history since L9).

## Typical Fields

- Supplier Name
- Contact Person
- Phone Number
- Email
- Address
- Notes
- Status

## Excluded

- supplier portal login;
- supplier self-service;
- automated purchase-order transmission;
- advanced supplier scoring.

---

# 15. Purchases Module

## Included

- purchase listing;
- purchase reference;
- supplier;
- purchase date;
- total amount;
- purchase status;
- create purchase;
- add multiple purchase items;
- review purchase details;
- edit allowed purchase information before completion;
- cancel a Draft purchase (Administrator only, one-way, never a delete);
- receive purchased stock;
- purchase history;
- filtering;
- printing or viewing purchase summary if later useful (no print view is built in the MVP).

## Purchase Items

Each purchase may include multiple medicines.

Relevant item information may include:

- medicine;
- quantity;
- purchase unit cost;
- batch number and expiry date (captured when the stock is received, not on the purchase form);
- line total (calculated by the server).

## Purchase Statuses

Suggested MVP statuses:

- Draft
- Received / Completed
- Cancelled

Final terminology will be standardized later.

## Excluded

- complex purchase approvals;
- purchase requisition chains;
- supplier bidding;
- procurement committees;
- automated supplier API integration.

---

# 16. Stock Receiving

Stock receiving is included as part of procurement.

## Included

When a purchase is received, the system should conceptually support:

- confirmation of received items;
- batch creation;
- quantity received;
- expiry date capture;
- purchase cost capture;
- increase in available stock;
- stock movement creation.

## Important Rule

Receiving must not be represented as a disconnected visual action with no relationship to batches and stock.

Built in L10 (plan D17): a Draft purchase is received in full, in one or more batches per item, creating its batches and `PURCHASE_RECEIPT` stock movements in one transaction. **Partial receiving is not built:** each item's batch quantities must total exactly its ordered quantity; if a delivery differs, the Administrator edits the Draft before receiving.

---

# 17. Customers Module

The included customer workflow also supports CSV bulk import with a downloadable, headers-only template.

CSV import is limited to these four shared master-data modules. It does not include medicine batches, stock, purchases, sales, prescriptions, users, or branches.

## Included

- customer listing;
- customer search;
- create customer;
- view customer;
- edit customer;
- activate and deactivate customer (never delete: a customer is retired by deactivation);
- contact details;
- related sales history where appropriate;
- related prescription history where appropriate.

## Typical Fields

- Customer Name
- Phone Number
- Email
- Address
- Notes
- Status where useful

## Important Rule

A customer record is optional for ordinary walk-in cash sales unless later business rules require otherwise.

## Excluded

- loyalty points;
- membership tiers;
- customer mobile app;
- marketing automation;
- customer credit scoring.

---

# 18. Prescriptions Module

## Included

- prescription listing;
- search;
- customer/patient reference where available;
- prescription reference;
- prescription date;
- prescriber name;
- status;
- prescription items;
- notes;
- create prescription;
- view prescription;
- edit prescription where permitted;
- mark processing/dispensing status where appropriate.

## Prescription Items May Include

- medicine;
- dosage instructions;
- quantity;
- duration;
- notes.

## Scope Boundary

The MVP prescription module is a pharmacy operational record, not a hospital electronic medical record.

**Built in L14 (plan D23):** for the Administrator and the Pharmacist only (the Cashier has no prescription access), in the working branch: list, details, create, edit (Pending or Processing), process, cancel, and dispense, which is a normal sale through the Point of Sale checkout, at most once per prescription. Recording or editing a prescription never changes stock; cancelling the dispensing sale returns the prescription to Pending.

## Excluded

- diagnosis management;
- clinical decision support;
- hospital admissions;
- doctor portal;
- electronic prescribing integrations;
- AI diagnosis;
- automated treatment recommendations.

---

# 19. Point of Sale Module

## Included

A practical and fast sales interface.

The POS should support:

- medicine search;
- medicine selection;
- visible stock availability;
- quantity selection;
- selling price;
- line totals;
- remove item;
- update quantity;
- cart summary;
- subtotal;
- grand total;
- customer selection where required;
- payment information;
- complete sale;
- success notification;
- receipt access after completion.

## Stock Rule

The POS should not imply that unavailable or expired stock can be sold without warning or control.

## Excluded

- online checkout;
- e-commerce orders;
- delivery tracking;
- marketplace sales;
- mobile money API integration in the initial UI scope unless later introduced.

---

# 20. Sales History Module

## Included

- sales list;
- sale/receipt reference;
- date and time;
- customer where available;
- cashier/user;
- total;
- payment method;
- sale status;
- search;
- date filtering;
- cashier filtering where permitted;
- payment-method filtering;
- view sale;
- access receipt.

## Suggested Statuses

- Completed
- Cancelled

Refunds and discounts are deferred beyond the MVP.

Built in L12 (plan D20): the frozen Sales History, scoped to the active branch (the Cashier's own sales). "Cashier filtering" is not in the frozen screen and is not built; the search covers the Processed By name. Receipt access was built in L13 (plan D22): the Receipts list, the receipt page and a separate print page, the same visibility as the sale, and View Receipt / Print Receipt on Sale Details. Sale cancellation (the Cancelled status) was built in L12B (plan D21): Administrator only, the same day, the whole sale, stock back to its batches, the receipt voided.

---

# 21. Receipts Module

## Included

- receipt view;
- receipt number;
- pharmacy information;
- sale date/time;
- cashier;
- customer where applicable;
- purchased items;
- quantities;
- prices;
- totals;
- payment information;
- print-friendly presentation.

## Excluded

- fiscal-device integration;
- tax authority API integration;
- advanced receipt numbering compliance engines.

---

# 22. Low Stock Alerts Module

## Included

- low-stock list;
- medicine;
- current quantity;
- reorder level;
- stock status;
- filtering;
- direct navigation to relevant medicine/stock view;
- dashboard alert integration.

## Logic Direction

Low-stock status should be determined from current stock and reorder threshold.

## Excluded

- automatic supplier ordering;
- AI restocking;
- advanced demand forecasting.

---

# 23. Expiry Alerts Module

## Included

- expiring-soon batches;
- expired batches;
- medicine;
- batch number;
- expiry date;
- quantity remaining;
- days until expiry where useful;
- expiry status;
- filtering;
- navigation to batch/medicine details.

## Important Rule

Expiry must be tracked by batch, not merely at medicine level.

## Excluded

- automatic disposal scheduling;
- regulatory authority submission;
- complex reverse logistics.

---

# 24. Reports Module

The MVP includes only practical operational reports.

## Included Reports

### 24.1 Sales Report

May include:

- date range;
- transaction count;
- total sales;
- payment method;
- cashier;
- sale details.

### 24.2 Stock Report

May include:

- medicines;
- available quantity;
- stock status;
- reorder level;
- valuation presentation where later approved.

### 24.3 Low Stock Report

May include:

- low-stock medicines;
- current quantity;
- reorder level.

### 24.4 Expiry Report

May include:

- medicine;
- batch;
- expiry date;
- quantity;
- expiry status.

### 24.5 Purchase Report

May include:

- supplier;
- purchase date;
- purchase total;
- purchase status.

### 24.6 Stock Movement Report

May include:

- movement type;
- medicine;
- batch;
- quantity;
- user;
- reference;
- date.

## Included Report Capabilities

- filtering;
- date-range selection where relevant;
- table presentation;
- print-friendly output;
- export button presentation where useful.

## Excluded

- enterprise business intelligence;
- report-builder engine;
- custom SQL reports;
- advanced forecasting;
- machine learning insights.

---

# 25. Users Module

## Included

Administrator-controlled user management.

Functions may include:

- user listing;
- search;
- role filter;
- status filter;
- create user;
- view user;
- edit user;
- assign approved role;
- activate/deactivate user;
- password reset by an Administrator typing a new password in Edit (no reset email; a user changes their own password from Profile).

## Supported Roles

- Administrator
- Pharmacist
- Cashier

## Excluded

- unlimited custom role builder;
- complex permission-rule editor;
- organizational hierarchy engine;
- external identity providers.

---

# 26. Profile Module

## Included

Each authenticated user should have access to their own profile.

Possible functions include:

- view profile;
- edit personal details;
- profile image;
- phone number;
- email presentation;
- change password UI;
- role display;
- account status display.

Real password update logic will be implemented during Laravel backend integration.

---

# 27. System Settings Module

## Included

Basic pharmacy configuration.

Possible settings include:

- pharmacy/business name;
- logo;
- phone;
- email;
- address;
- receipt header;
- receipt footer;
- currency;
- low-stock defaults where applicable;
- expiry-alert threshold where applicable;
- general system preferences.

## Primary Currency

`UGX`

## Excluded

- multi-country taxation;
- complex fiscal configuration;
- ERP configuration;
- dynamic plugin management;
- multi-tenant subscription configuration.

---

# 28. Search Requirements

The MVP should provide search on major business-data pages.

Examples:

- medicines;
- suppliers;
- customers;
- sales;
- purchases;
- prescriptions;
- users;
- stock.

Search behavior should follow a consistent UI pattern.

---

# 29. Filter Requirements

Major list pages should include useful filters where appropriate.

Examples:

## Medicines

- category;
- medicine status;
- stock status.

## Stock

- category;
- stock status;
- expiry status.

## Purchases

- supplier;
- date;
- status.

## Sales

- date;
- cashier;
- customer;
- payment method;
- status.

## Expiry Alerts

- expiry status;
- date range;
- category.

## Users

- role;
- status.

Filters must not be decorative-only in the final backend version.

---

# 30. Pagination Requirements

Business data tables should use a consistent pagination pattern.

The UI template should provide:

- current page;
- previous;
- next;
- page numbers where appropriate;
- record count summary.

Example:

`Showing 1–10 of 57 records`

The exact implementation will later be handled by Laravel pagination.

---

# 31. Toast Notification Requirements

The UI/UX MVP should include a consistent top-right toast notification system.

Toast types should include:

- Success
- Error
- Warning
- Information

Examples of UI-simulated success events:

- medicine saved;
- supplier updated;
- purchase recorded;
- sale completed;
- profile updated.

The final backend must display notifications based on real operation results.

---

# 32. Modal Requirements

Where modals are used, they must follow consistent behavior.

For Edit operations:

- the selected record's actual values must populate all relevant controls;
- select fields must show the correct selected option;
- dates must populate correctly;
- numeric values must reflect the selected record;
- relationships must not default to unrelated first records.

---

# 33. Form Validation Requirements

During the UI phase, forms should demonstrate:

- required fields;
- invalid field states;
- helper text;
- success states where appropriate.

Laravel will later implement real server-side validation.

Frontend validation must never be treated as the final security boundary.

---

# 34. Responsive Scope

## Primary Target

- desktop;
- laptop.

## Secondary Target

- tablet.

## Basic Support

- mobile viewport.

The MVP must avoid layouts that completely fail on smaller screens.

Wide tables may use responsive scrolling where appropriate.

---

# 35. Browser Scope

The frontend should target current mainstream browsers, especially:

- Google Chrome;
- Microsoft Edge;
- Firefox.

Legacy browser compatibility is not an MVP priority.

---

# 36. UI/UX Technology Scope

The template may use:

- HTML5;
- CSS3;
- Bootstrap 5;
- vanilla JavaScript;
- Lucide icons;
- approved lightweight frontend libraries where necessary.

The template should avoid unnecessary frontend frameworks unless formally approved.

---

# 37. Laravel Backend Scope — Later Phase

The later Laravel backend will eventually cover:

- routes;
- controllers;
- Blade views;
- Eloquent models;
- migrations;
- seeders;
- validation;
- authentication;
- authorization;
- database persistence;
- pagination;
- filtering;
- reporting queries;
- session handling;
- password management.

These must not be prematurely implemented during the current UI/UX template phase.

---

# 38. Explicitly Excluded from MVP

The following features are outside Version 1 unless later documentation formally changes.

## 38.1 Multi-Branch Operations

Excluded:

- branch-specific stock;
- branch transfers;
- branch-level POS;
- consolidated branch reporting;
- central branch administration.

The architecture may remain future-ready.

---

## 38.2 Multi-Tenant SaaS

Excluded:

- tenant onboarding;
- subscription billing;
- tenant databases;
- tenant subdomains;
- tenant isolation;
- tenant-specific plans.

---

## 38.3 E-Commerce

Excluded:

- online customer ordering;
- customer shopping cart website;
- home delivery checkout;
- online product catalog;
- customer account portal.

---

## 38.4 Delivery and Logistics

Excluded:

- delivery rider management;
- route planning;
- parcel tracking;
- proof of delivery.

---

## 38.5 Mobile Applications

Excluded:

- Android app;
- iOS app;
- Flutter app;
- React Native app.

The web system should remain responsive enough to support future expansion.

---

## 38.6 Full Accounting

Excluded:

- general ledger;
- chart of accounts;
- trial balance;
- profit and loss accounting engine;
- balance sheet;
- payroll;
- bank reconciliation;
- tax accounting.

Basic operational financial totals remain in scope.

---

## 38.7 Insurance Processing

Excluded:

- insurance claims;
- insurer billing;
- policy validation;
- medical scheme integrations.

---

## 38.8 Hospital Modules

Excluded:

- admissions;
- wards;
- beds;
- doctors;
- laboratory;
- radiology;
- nursing;
- theatre;
- medical records.

---

## 38.9 Advanced Clinical Systems

Excluded:

- diagnosis support;
- drug interaction AI;
- automated treatment recommendations;
- clinical decision support;
- patient medical history platform.

---

## 38.10 AI Features

Excluded:

- AI demand prediction;
- AI prescription interpretation;
- AI diagnosis;
- AI sales forecasting;
- AI recommendations.

---

## 38.11 Advanced Regulatory Integrations

Excluded:

- National Drug Authority API integration;
- URA fiscal-device integration;
- automated regulatory submissions;
- external health-system interoperability.

These may be evaluated in future versions if technically and legally appropriate.

---

## 38.12 Advanced Procurement

Excluded:

- tendering;
- vendor bidding;
- procurement committees;
- complex approval chains;
- supplier portals.

---

## 38.13 Advanced CRM

Excluded:

- campaigns;
- customer segmentation;
- loyalty programs;
- rewards points;
- automated marketing.

---

## 38.14 Advanced Barcode Features

Barcode scanning and label printing may be added later.

They are not mandatory for the first MVP unless deliberately introduced before implementation freeze.

---

# 39. Hard Scope Rules

Claude or any implementation agent must not:

1. Add modules not documented in the MVP.
2. Invent additional user roles.
3. Introduce hospital features.
4. Introduce accounting modules.
5. Introduce SaaS tenancy.
6. Introduce multi-branch functionality.
7. Introduce delivery workflows.
8. Introduce e-commerce.
9. Introduce AI functionality.
10. Introduce backend Laravel code during the UI-only phase.
11. Create independent duplicate data models for the same entity.
12. Hardcode pharmacy-specific identity where configuration should later supply it.

---

# 40. MVP Data Relationships

The MVP should recognize the following major conceptual relationships.

## Inventory Flow

Supplier  
→ Purchase  
→ Purchase Item  
→ Medicine Batch  
→ Current Stock

## Sales Flow

Medicine / Batch  
→ Sale Item  
→ Sale  
→ Receipt

## Customer Flow

Customer  
→ Sale

and where applicable:

Customer  
→ Prescription  
→ Prescription Item

## Inventory Accountability

Purchase Receipt  
→ Stock Movement

Sale  
→ Stock Movement

Adjustment  
→ Stock Movement

These relationships will be formally modeled in `DATABASE_DESIGN.md`.

---

# 41. MVP Navigation Groups

A preliminary navigation structure for Version 1 is:

## Dashboard

- Dashboard

## Inventory

- Medicines
- Categories
- Current Stock
- Stock Movements

## Procurement

- Suppliers
- Purchases

## Sales

- Point of Sale
- Sales History
- Receipts

## Pharmacy

- Prescriptions

## Customers

- Customers

## Alerts

- Low Stock
- Expiry Alerts

## Reports

- Reports

## Administration

- Users

## Account

- Profile

## Configuration

- System Settings

The final structure will be formalized in `INFORMATION_ARCHITECTURE.md`.

---

# 42. MVP Development Sequence

Recommended implementation sequence:

## Foundation

1. Application shell
2. Sidebar
3. Header
4. Footer
5. Reusable components
6. Responsive behavior
7. Authentication screens

## Core Inventory

8. Dashboard
9. Medicine Categories
10. Medicines
11. Medicine Batches / Batch Views
12. Current Stock
13. Stock Movements

## Procurement

14. Suppliers
15. Purchases
16. Stock Receiving

## Sales and Customers

17. Customers
18. Point of Sale
19. Sales History
20. Receipts

## Pharmacy Operations

21. Prescriptions
22. Low Stock Alerts
23. Expiry Alerts

## Management

24. Reports
25. Users
26. Profile
27. System Settings

---

# 43. MVP Completion Gates

A module should not be considered complete merely because the page visually exists.

Each applicable module must pass:

## 43.1 Navigation Gate

- correct sidebar link;
- correct destination;
- correct active state;
- correct expanded group.

## 43.2 CRUD Gate

- create interface exists where required;
- view displays correct record;
- edit loads the selected record;
- delete confirmation exists where permitted.

## 43.3 Data Consistency Gate

- no unrelated record appears after editing;
- related data uses consistent values;
- forms and tables represent the same conceptual entity.

## 43.4 Filter Gate

- required search and filter controls exist;
- reset filters control exists where appropriate.

## 43.5 Pagination Gate

- large data lists use the global pagination pattern.

## 43.6 Feedback Gate

- success, warning, and error interactions follow standard notification rules.

## 43.7 Responsive Gate

- page remains usable at supported viewport sizes.

---

# 44. MVP Mock Data Rule

During the frontend phase, sample data may be used to demonstrate the interface.

However:

- mock data must remain clearly identifiable;
- business rules must not be encoded through scattered hardcoded conditions;
- the same record should remain internally consistent across related views;
- reusable mock-data structures are preferred over duplicated page-specific values;
- mock data must be easy to remove during Laravel integration.

---

# 45. MVP Naming Rule

The UI should use pharmacy-specific terminology consistently.

Preferred examples:

- Medicine
- Medicine Batch
- Current Stock
- Purchase
- Supplier
- Sale
- Receipt
- Prescription
- Low Stock
- Expiry Alert

Avoid switching casually between terms such as:

- Drug / Medicine / Product / Item

unless the distinction is intentional and documented.

---

# 46. MVP Currency Rule

All monetary examples should use:

**UGX**

Preferred presentation:

`UGX 15,000`

Currency formatting should remain consistent across:

- medicine prices;
- purchase amounts;
- sales totals;
- reports;
- dashboards;
- receipts.

---

# 47. MVP Date and Time Rule

Dates and times should be displayed consistently across the system.

The exact display convention will later be standardized in `UI_UX_SYSTEM.md`.

Data structures should remain capable of storing complete date/time values where business events require them.

---

# 48. MVP Status Standardization

Status labels should not be invented separately on every page.

The design system should later standardize labels such as:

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

## Purchases

- Draft
- Received
- Cancelled

## Sales

- Completed
- Cancelled

Final status names are frozen in `DATABASE_DESIGN.md`. Batch expiry and depleted state are derived, not stored.

---

# 49. MVP Audit Requirement

Before UI/UX implementation begins, the architectural documents must be cross-checked.

The audit should verify:

- every MVP module appears in the SRS;
- every module has defined role access;
- every business entity has database support;
- navigation matches the MVP;
- UI components support the required workflows;
- no excluded feature has silently entered the project.

---

# 50. Scope Change Process

If a new feature is proposed after this document is approved:

1. Determine whether it is required for MVP.
2. Assess impact on roles.
3. Assess impact on Information Architecture.
4. Assess impact on the SRS.
5. Assess impact on database design.
6. Assess impact on UI/UX.
7. Update the documentation before implementation.

A feature should not be added simply because it is easy to generate.

---

# 51. Version 1 Summary

The Pharmacy Management System MVP will provide a focused but complete operational platform for a small or medium-sized pharmacy.

Version 1 includes:

- authentication UI;
- role-aware dashboard;
- medicine categories;
- medicines;
- medicine batches;
- current stock;
- stock movements;
- suppliers;
- purchases;
- stock receiving;
- customers;
- prescriptions;
- Point of Sale;
- sales history;
- receipts;
- low-stock alerts;
- expiry alerts;
- operational reports;
- users;
- profile;
- system settings.

It deliberately excludes:

- multi-tenant SaaS;
- multi-branch management;
- hospital management;
- full accounting;
- insurance;
- delivery;
- e-commerce;
- AI;
- enterprise procurement;
- advanced regulatory integrations.

The MVP should be polished, internally consistent, Laravel-ready, maintainable, and suitable for real-world demonstration to pharmacy owners and staff.

---

# 52. Approval Status

**Status:** Initial MVP Scope — Ready for Review

Once approved, this document becomes the scope boundary for all subsequent project documentation and implementation.

The next architectural document is:

**`ROLE_PERMISSION_MATRIX.md`**

That document will define exactly what the Administrator, Pharmacist, and Cashier can:

- view;
- create;
- edit;
- delete;
- process;
- approve;
- access;

across every MVP module.
