# SRS.md

## Pharmacy Management System

**Document Type:** Software Requirements Specification (SRS)  
**Project:** Pharmacy Management System  
**Primary Market:** Uganda  
**Planned Backend:** Laravel 13  
**Current Development Mode:** Laravel backend integration (frontend UI/UX frozen)  
**MVP Architecture:** Single-organization deployment with multiple physical branches (SaaS-ready)  
**Supported Roles:** Administrator, Pharmacist, Cashier  
**Parent Documents:** `PRODUCT_VISION.md`, `MVP_SCOPE.md`, `ROLE_PERMISSION_MATRIX.md`, `INFORMATION_ARCHITECTURE.md`

---

# 1. Introduction

## 1.1 Purpose

This Software Requirements Specification defines the functional and non-functional requirements of the Pharmacy Management System MVP.

It translates the approved product vision, MVP scope, role permissions, and information architecture into precise software requirements that can guide:

- UI/UX implementation;
- database design;
- Laravel backend development;
- validation rules;
- authorization rules;
- testing;
- acceptance criteria;
- future maintenance.

This document defines what the system must do.

Implementation details such as exact Laravel classes, controller structure, database indexes, or Blade component structure will be specified later where appropriate.

---

## 1.2 Scope

The Pharmacy Management System is a web-based application intended to support the daily operations of a small or medium-sized pharmacy.

The MVP will support:

- authentication;
- dashboards;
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
- reports;
- user management;
- profile management;
- system settings.

The system will initially be designed for a single pharmacy organization with multiple physical branches, while keeping organization ownership in the data model so that multiple organizations can be supported later.

---

## 1.3 Intended Audience

This document is intended for:

- project owner;
- UI/UX developer;
- Laravel developer;
- database designer;
- tester;
- AI coding assistant;
- future maintainers.

---

## 1.4 Definitions

### Medicine

A product maintained in the pharmacy catalog.

### Medicine Batch

A specific quantity of a medicine received under a particular batch number and expiry date.

### Stock

The currently available quantity of medicine inventory.

### Stock Movement

A recorded increase or decrease in stock caused by a business event.

### Purchase

A procurement transaction involving medicines obtained from a supplier.

### Sale

A completed or recorded transaction where medicines are sold to a customer.

### Prescription

A pharmacy-facing record containing prescribed medicines and instructions.

### Low Stock

A medicine whose available quantity is at or below its reorder threshold.

### Expiring Soon

A medicine batch whose expiry date falls within the configured warning period.

### Expired

A medicine batch whose expiry date has passed.

---

# 2. Overall Product Description

## 2.1 Product Perspective

The system will operate as a centralized pharmacy management application.

The UI/UX template will be implemented first.

The backend will later be implemented using PHP and Laravel.

The system should eventually use a relational database as the authoritative data source for all business records.

---

## 2.2 Product Goals

The software shall:

- improve medicine inventory visibility;
- track medicine batches and expiry dates;
- reduce low-stock and expiry losses;
- improve procurement traceability;
- improve sales accountability;
- support pharmacy prescription workflows;
- provide useful reports;
- enforce role-based access;
- reduce manual record keeping;
- maintain consistent operational data.

---

## 2.3 User Classes

The system shall support the following user classes:

1. Administrator
2. Pharmacist
3. Cashier

Their permissions are defined in `ROLE_PERMISSION_MATRIX.md`.

---

## 2.4 Operating Environment

The final application should run in a modern web environment.

Target browsers:

- Google Chrome;
- Microsoft Edge;
- Mozilla Firefox.

Primary device type:

- desktop/laptop.

Secondary support:

- tablet;
- basic mobile responsiveness.

---

# 3. Global Functional Requirements

## 3.1 Authentication

### FR-AUTH-001

The system shall provide a login interface for authorized users.

### FR-AUTH-002

The login interface shall request valid authentication credentials.

### FR-AUTH-003

The system shall reject invalid login attempts.

### FR-AUTH-004

The system shall redirect authenticated users to an appropriate dashboard.

### FR-AUTH-005

The system shall support logout.

### FR-AUTH-006

The system shall provide a password-change interface for authenticated users.

### FR-AUTH-007

The system shall support a forgot-password interface.

Actual password reset delivery may be implemented later.

---

## 3.2 Authorization

### FR-AUTHZ-001

The system shall enforce role-based access.

### FR-AUTHZ-002

Restricted modules shall not appear in a role's normal navigation.

### FR-AUTHZ-003

Direct URL access shall also respect authorization.

### FR-AUTHZ-004

Action buttons shall respect role permissions.

### FR-AUTHZ-005

Users shall not be able to elevate their own privileges.

---

# 4. Dashboard Requirements

## 4.1 Administrator Dashboard

### FR-DASH-001

The Administrator dashboard shall display organization-wide pharmacy information.

### FR-DASH-002

The Administrator dashboard shall display relevant inventory alerts.

### FR-DASH-003

The Administrator dashboard shall display sales-related summaries.

### FR-DASH-004

The Administrator dashboard shall display recent operational activity where appropriate.

### FR-DASH-005

The Administrator dashboard shall provide quick links to frequently used administrative functions.

---

## 4.2 Pharmacist Dashboard

### FR-DASH-006

The Pharmacist dashboard shall emphasize medicines, prescriptions, stock, low-stock alerts, and expiry alerts.

### FR-DASH-007

The Pharmacist dashboard shall not display user-management or system-settings controls.

---

## 4.3 Cashier Dashboard

### FR-DASH-008

The Cashier dashboard shall emphasize POS and sales activity.

### FR-DASH-009

The Cashier dashboard shall provide quick access to new sales, customers, sales history, and receipts.

### FR-DASH-010

The Cashier dashboard shall not display procurement or administrative controls.

---

# 5. Medicine Category Requirements

### FR-CSV-001

Authorized users shall download headers-only CSV templates and import new categories, medicines, suppliers, and customers according to their module Add permissions. Imports shall not edit existing records or alter stock, batches, or transactions.

### FR-CSV-002

The UI shall accept UTF-8 CSV up to 2 MB and 1,000 data rows, including BOM, CRLF/LF, quoted commas and newlines, blank lines, and case-insensitive trimmed headers. Missing required columns, unsupported files, and malformed CSV shall produce clear errors.

### FR-CSV-003

Before confirmation, the server shall validate the uploaded file and build the preview shown in the UI: row numbers, key fields, valid/error status, reasons, and total/valid/invalid counts. Only valid rows shall be added; invalid rows shall be skipped and reported. Existing manual-add validation, length, phone/email, status, and duplicate rules apply, including duplicates within the file.

### FR-CSV-004

Medicine imports shall resolve category_name to an existing Active category, never create a category, require the UI form's dosage_form and strength, and accept only the form's dosage forms and units. Price and reorder level are plain non-negative numbers; reorder level is whole. Pharmacist imports create Active medicines regardless of the status column.

### FR-CSV-005

Imported customers are Active. Cashier imports do not set Notes, matching the Cashier add form. Preview text shall be escaped, results announced accessibly, and the success toast shall appear only after the database commit.

### FR-CAT-001

The system shall allow authorized users to view medicine categories.

### FR-CAT-002

The system shall allow Administrators to create categories.

### FR-CAT-003

The system shall allow Administrators to edit categories.

### FR-CAT-004

The system shall support category status.

### FR-CAT-005

The system shall allow category searching.

### FR-CAT-006

The system shall allow category filtering by status.

### FR-CAT-007

A category with dependent medicine records shall not be deleted in a manner that breaks data integrity.

---

# 6. Medicine Requirements

### FR-MED-001

The system shall maintain a medicine catalog.

### FR-MED-002

Each medicine shall have a unique internal identifier.

### FR-MED-003

A medicine shall be associated with a medicine category where applicable.

### FR-MED-004

The system shall allow authorized users to create medicines.

### FR-MED-005

The system shall allow authorized users to edit medicine information.

### FR-MED-006

The system shall allow users to view medicine details.

### FR-MED-007

The system shall allow medicine search.

### FR-MED-008

The system shall support filtering by category.

### FR-MED-009

The system shall support filtering by medicine status.

### FR-MED-010

The system shall support filtering by stock status.

### FR-MED-011

The medicine record shall support a selling price.

### FR-MED-012

The medicine record shall support a reorder level.

### FR-MED-013

The medicine record shall support dosage-related descriptive information.

### FR-MED-014

Medicine batch-specific data shall not be stored as universal medicine attributes.

### FR-MED-015

Current stock quantity shall not be directly maintained as an ordinary free-edit medicine field.

---

# 7. Medicine Batch Requirements

### FR-BATCH-001

The system shall support multiple batches for the same medicine.

### FR-BATCH-002

Each batch shall have a batch number where available.

### FR-BATCH-003

Each batch shall reference a medicine.

### FR-BATCH-004

Each batch shall support an expiry date.

### FR-BATCH-005

Each batch shall support received quantity.

### FR-BATCH-006

Each batch shall support remaining quantity or an equivalent derived stock balance.

### FR-BATCH-007

Each batch may support manufacture date where applicable.

### FR-BATCH-008

Each batch shall support purchase cost information where applicable.

### FR-BATCH-009

Users shall be able to view batch information according to role permissions.

### FR-BATCH-010

The system shall determine expiry status from the batch expiry date.

### FR-BATCH-011

Finalized received quantities shall not be freely editable without an approved correction process.

---

# 8. Current Stock Requirements

### FR-STOCK-001

The system shall display current medicine stock.

### FR-STOCK-002

The system shall calculate or derive current stock from inventory transactions or authoritative batch balances.

### FR-STOCK-003

The stock view shall support search.

### FR-STOCK-004

The stock view shall support category filtering.

### FR-STOCK-005

The stock view shall support stock-status filtering.

### FR-STOCK-006

The stock view shall support expiry-related filtering where appropriate.

### FR-STOCK-007

The system shall identify medicines that are in stock.

### FR-STOCK-008

The system shall identify medicines that are low in stock.

### FR-STOCK-009

The system shall identify medicines that are out of stock.

### FR-STOCK-010

The stock detail view shall support batch-level breakdown.

Built in L11A (plan D18): FR-STOCK-001 to 010 for the active branch, derived from the batch balances by one rule (`App\Support\CurrentStock`); "current stock" is the non-expired balance, never stored or cached.

---

# 9. Stock Movement Requirements

### FR-MOVE-001

The system shall record stock movements.

### FR-MOVE-002

A stock movement shall reference the affected medicine.

### FR-MOVE-003

A stock movement may reference a medicine batch.

### FR-MOVE-004

A stock movement shall record movement type.

### FR-MOVE-005

A stock movement shall record quantity in or quantity out.

### FR-MOVE-006

A stock movement shall record the responsible user where applicable.

### FR-MOVE-007

A stock movement shall record a source reference where applicable.

### FR-MOVE-008

The system shall support viewing stock movement history.

### FR-MOVE-009

The system shall support movement filtering.

### FR-MOVE-010

Completed stock movements shall not be freely deleted.

Built in L11A (plan D18): FR-MOVE-008 and 009 as the read-only ledger of the active branch for the Administrator and the Pharmacist (the Cashier has no ledger page). No movement is ever edited or deleted. Recording adjustments and write-offs (Administrator only) is L11B.

Built in L11B (plan D19): Opening Stock (`ADJUSTMENT_IN` that creates a batch without supplier or purchase), Adjustment In, Adjustment Out, Expired and Damaged, recorded by the Administrator from Stock Details for the active branch. Each action writes exactly one movement (FR-MOVE-001 to 007: type, direction, quantity, batch, the acting user, the `ADJ-` reference with `reference_type` = `Adjustment`, the reason and note in `notes`) and changes the batch balance by exactly that quantity in the same transaction, never below 0 and never above what the batch received. Expired applies only to a batch whose expiry date is before today (Africa/Kampala). A movement is never edited, reversed or deleted (FR-MOVE-010): a mistaken quantity is corrected by another adjustment; a batch's number, expiry and cost cannot be corrected yet (open item, ROADMAP.md).

---

# 10. Supplier Requirements

### FR-SUP-001

The system shall maintain supplier records.

### FR-SUP-002

The system shall allow Administrators to create suppliers.

### FR-SUP-003

The system shall allow Administrators to edit suppliers.

### FR-SUP-004

The system shall support supplier status.

### FR-SUP-005

The system shall allow supplier search.

### FR-SUP-006

The system shall allow supplier filtering.

### FR-SUP-007

The system shall provide supplier purchase history.

### FR-SUP-008

Suppliers with purchase history should preferably be deactivated rather than deleted.

---

# 11. Purchase Requirements

### FR-PUR-001

The system shall support recording purchases from suppliers.

### FR-PUR-002

Each purchase shall have a unique purchase reference.

### FR-PUR-003

Each purchase shall reference a supplier.

### FR-PUR-004

Each purchase shall have a purchase date.

### FR-PUR-005

A purchase shall contain one or more purchase items.

### FR-PUR-006

Each purchase item shall reference a medicine.

### FR-PUR-007

Each purchase item shall support quantity.

### FR-PUR-008

Each purchase item shall support purchase unit cost.

### FR-PUR-009

Purchase items shall support batch information required for stock receiving. (The purchase form does not capture it: batch number, expiry and manufacture date are entered on the Receive Stock page, L10, and saved on `medicine_batches` only, linked to the item by `purchase_item_id`. The `purchase_items` batch columns stay NULL, because one item can arrive in several batches; plan D17.)

### FR-PUR-010

The system shall calculate purchase line totals.

### FR-PUR-011

The system shall calculate purchase total amount.

### FR-PUR-012

The system shall support purchase statuses.

### FR-PUR-013

The system shall allow authorized users to edit draft purchases.

### FR-PUR-014

Completed purchases shall not be freely editable.

### FR-PUR-015

The system shall support purchase search.

### FR-PUR-016

The system shall support filtering by supplier.

### FR-PUR-017

The system shall support filtering by date.

### FR-PUR-018

The system shall support filtering by purchase status.

### FR-PUR-019

The system shall allow an Administrator to cancel a Draft purchase. Cancelling is one-way, never deletes the record and never affects stock.

---

# 12. Stock Receiving Requirements

### FR-REC-001

The system shall support stock receiving against a purchase.

### FR-REC-002

Stock receiving shall identify the received medicine.

### FR-REC-003

Stock receiving shall record quantity received.

### FR-REC-004

Stock receiving shall capture or confirm batch number.

### FR-REC-005

Stock receiving shall capture or confirm expiry date.

### FR-REC-006

Stock receiving shall capture purchase cost. (L10: each batch takes the purchase line's `unit_cost` snapshot; the cost is not typed again on the Receive Stock page, as in the frozen screen.)

### FR-REC-007

Stock receiving shall create or update medicine batch records. (L10: receiving only CREATES batch records, one per batch row; a lot received again with the same expiry is its own row, and an existing batch is never updated by receiving; plan D17.)

### FR-REC-008

Successful stock receiving shall increase available inventory.

### FR-REC-009

Successful stock receiving shall create stock movement records.

### FR-REC-010

The system shall prevent receiving impossible or invalid quantities.

### FR-REC-011

The receiving workflow shall identify the user who completed the receiving action.

---

# 13. Customer Requirements

### FR-CUST-001

The system shall support optional customer records.

### FR-CUST-002

The system shall allow authorized users to create customers.

### FR-CUST-003

The system shall allow authorized users to edit customer information.

### FR-CUST-004

The system shall allow customer search.

### FR-CUST-005

The system shall support viewing customer details.

### FR-CUST-006

The system shall support viewing related sales where permitted.

### FR-CUST-007

The system shall support viewing related prescriptions where permitted.

### FR-CUST-008

A walk-in sale shall not require customer registration unless business rules later change.

### FR-CUST-009

A customer shall be deactivated rather than deleted, so that related sales, receipts and prescriptions remain intact. Only the Administrator may activate or deactivate a customer.

### FR-CUST-010

Customer notes and the customer's prescription history shall be visible only to the Administrator and the Pharmacist; the Cashier shall not see, write or import them.

---

# 14. Prescription Requirements

### FR-PRES-001

The system shall support prescription records.

### FR-PRES-002

Each prescription shall have a unique internal identifier.

### FR-PRES-003

A prescription may reference a customer/patient.

### FR-PRES-004

A prescription shall support prescriber information.

### FR-PRES-005

A prescription shall support prescription date.

### FR-PRES-006

A prescription shall contain one or more prescription items.

### FR-PRES-007

Each prescription item may reference a medicine.

### FR-PRES-008

Prescription items shall support quantity.

### FR-PRES-009

Prescription items shall support dosage instructions.

### FR-PRES-010

Prescription items may support duration and notes.

### FR-PRES-011

The system shall support prescription statuses.

### FR-PRES-012

Authorized users shall be able to create prescriptions.

### FR-PRES-013

Authorized users shall be able to edit permitted prescription information.

### FR-PRES-014

The system shall allow prescription search and filtering.

### FR-PRES-015

The system may link prescriptions to sales where applicable.

---

# 15. Point of Sale Requirements

### FR-POS-001

The system shall provide a Point of Sale interface.

### FR-POS-002

The POS shall allow medicine search.

### FR-POS-003

The POS shall show relevant selling price.

### FR-POS-004

The POS shall show stock availability.

### FR-POS-005

The POS shall allow medicines to be added to a cart.

### FR-POS-006

The POS shall allow sale quantities to be adjusted.

### FR-POS-007

The POS shall calculate line totals.

### FR-POS-008

The POS shall calculate sale subtotal.

### FR-POS-009

The POS shall calculate final sale total.

### FR-POS-010

The POS shall allow removal of sale items before completion.

### FR-POS-011

The POS shall support customer selection where applicable.

### FR-POS-012

The POS shall allow walk-in customer transactions.

### FR-POS-013

The POS shall support a payment method.

### FR-POS-014

The POS shall allow an authorized user to complete a sale.

### FR-POS-015

Completing a sale shall create a sale record.

### FR-POS-016

Completing a sale shall create sale item records.

### FR-POS-017

Completing a sale shall reduce inventory.

### FR-POS-018

Completing a sale shall create stock movement records.

### FR-POS-019

The system shall prevent sale quantities greater than available saleable stock.

### FR-POS-020

The system shall prevent sale of expired stock.

### FR-POS-021

The system shall prevent sale of inactive medicines.

### FR-POS-022

Successful sale completion shall provide access to a receipt.

---

# 16. Sales Requirements

### FR-SALE-001

The system shall maintain sales history.

### FR-SALE-002

Each sale shall have a unique reference.

### FR-SALE-003

A sale shall reference the responsible user.

### FR-SALE-004

A sale may reference a customer.

### FR-SALE-005

A sale shall contain one or more sale items.

### FR-SALE-006

The system shall support sale status.

### FR-SALE-007

The system shall support sale search.

### FR-SALE-008

The system shall support date filtering.

### FR-SALE-009

The system shall support cashier filtering where permitted.

### FR-SALE-010

The system shall support customer filtering where appropriate.

### FR-SALE-011

The system shall support payment-method filtering.

### FR-SALE-012

Completed sales shall not be edited as ordinary CRUD records.

### FR-SALE-013

Cancellation logic shall use controlled workflows where later implemented. Refunds and discounts are deferred beyond the MVP.

Built in L12B (plan D21): the Administrator cancels a whole Completed sale of the active branch made the same day, with a reason; the stock goes back to exactly the batches the sale took, the receipt is voided, and nothing of the sale is edited or deleted.

---

# 17. Receipt Requirements

### FR-RCPT-001

Each completed sale shall support a receipt.

### FR-RCPT-002

Each receipt shall have a receipt identifier or number.

### FR-RCPT-003

The receipt shall display pharmacy information.

### FR-RCPT-004

The receipt shall display sale date and time.

### FR-RCPT-005

The receipt shall display cashier/user information.

### FR-RCPT-006

The receipt shall display customer information where available.

### FR-RCPT-007

The receipt shall display sold items.

### FR-RCPT-008

The receipt shall display quantities.

### FR-RCPT-009

The receipt shall display prices.

### FR-RCPT-010

The receipt shall display totals.

### FR-RCPT-011

The receipt shall display payment method where applicable.

### FR-RCPT-012

The system shall provide a print-friendly receipt view.

### FR-RCPT-013

Authorized users shall be able to reprint receipts.

Built in L13 (plan D22): the Receipts list, the receipt page and a separate print page for every role, in the active branch, the Cashier's receipts of their own sales only. The receipt shows the branch it was issued in, each item's quantity and line total from the sale (the price at the time of sale), the total, payment, paid and change; branding is the organization's current settings. Every user who may see a valid receipt may print it again, any number of times; a voided receipt (its sale was cancelled) stays viewable, marked VOID, and is never printed.

---

# 18. Low Stock Alert Requirements

### FR-LOW-001

The system shall identify medicines at or below their reorder level.

### FR-LOW-002

Low-stock calculations shall use current available stock.

### FR-LOW-003

The system shall provide a low-stock alert page.

### FR-LOW-004

The low-stock page shall support search.

### FR-LOW-005

The low-stock page shall support filtering.

### FR-LOW-006

Low-stock alerts shall link to relevant medicine or stock information.

### FR-LOW-007

Relevant low-stock information may appear on dashboards.

---

# 19. Expiry Alert Requirements

### FR-EXP-001

The system shall evaluate expiry status at batch level.

### FR-EXP-002

The system shall identify batches that are expiring soon.

### FR-EXP-003

The system shall identify expired batches.

### FR-EXP-004

The expiry alert page shall support search.

### FR-EXP-005

The expiry alert page shall support filtering.

### FR-EXP-006

Expiry alerts shall display medicine and batch information.

### FR-EXP-007

Expiry alerts shall display remaining quantity.

### FR-EXP-008

Expiry alerts shall display expiry date.

### FR-EXP-009

Expired batches shall not be treated as saleable stock.

### FR-EXP-010

Relevant expiry information may appear on dashboards.

---

# 20. Report Requirements

## 20.1 General

### FR-REP-001

The system shall provide role-appropriate operational reports.

### FR-REP-002

Reports shall support filtering where applicable.

### FR-REP-003

Reports shall support date ranges where applicable.

### FR-REP-004

Reports shall provide clear table output.

### FR-REP-005

Reports should support print-friendly presentation.

---

## 20.2 Sales Report

### FR-REP-SALES-001

The system shall provide a sales report.

### FR-REP-SALES-002

The report shall support date filtering.

### FR-REP-SALES-003

The report may support cashier filtering.

### FR-REP-SALES-004

The report shall display transaction totals.

---

## 20.3 Stock Report

### FR-REP-STOCK-001

The system shall provide a stock report.

### FR-REP-STOCK-002

The report shall display medicine quantities and stock status.

---

## 20.4 Low Stock Report

### FR-REP-LOW-001

The system shall provide a low-stock report.

---

## 20.5 Expiry Report

### FR-REP-EXP-001

The system shall provide an expiry report.

### FR-REP-EXP-002

The report shall identify affected batches.

---

## 20.6 Purchase Report

### FR-REP-PUR-001

The system shall provide a purchase report.

### FR-REP-PUR-002

The report shall support supplier and date filtering.

---

## 20.7 Stock Movement Report

### FR-REP-MOVE-001

The system shall provide a stock movement report.

### FR-REP-MOVE-002

The report shall support movement-type filtering.

---

# 21. User Management Requirements

### FR-USER-001

The system shall allow Administrators to view users.

### FR-USER-002

The system shall allow Administrators to create users.

### FR-USER-003

The system shall allow Administrators to edit users.

### FR-USER-004

The system shall support exactly the approved MVP roles.

### FR-USER-005

The system shall support user status.

### FR-USER-006

The system shall support user search.

### FR-USER-007

The system shall support filtering by role.

### FR-USER-008

The system shall support filtering by status.

### FR-USER-009

Users with historical transactions should preferably be deactivated rather than deleted.

### FR-USER-010

Non-Administrator roles shall not access user management.

---

# 22. Profile Requirements

### FR-PROF-001

Each authenticated user shall be able to view their own profile.

### FR-PROF-002

Each authenticated user shall be able to edit permitted personal information.

### FR-PROF-003

A user may update their profile image where supported.

### FR-PROF-004

A user shall not change their own role.

### FR-PROF-005

A user shall not change their own authorization privileges.

### FR-PROF-006

The system shall support a change-password interface.

---

# 23. System Settings Requirements

### FR-SET-001

The system shall provide Administrator-only settings.

### FR-SET-002

The settings shall support pharmacy name.

### FR-SET-003

The settings shall support pharmacy logo.

### FR-SET-004

The settings shall support pharmacy contact information.

### FR-SET-005

The settings shall support pharmacy address.

### FR-SET-006

The settings shall support receipt header/footer information.

### FR-SET-007

The system shall support currency configuration with UGX as the default MVP currency.

### FR-SET-008

The settings may support a low-stock default threshold.

### FR-SET-009

The settings may support an expiry-warning period.

---

# 24. Search Requirements

### FR-SRCH-001

Major listing pages shall provide search where defined by the Information Architecture.

### FR-SRCH-002

Search shall operate against relevant record fields.

### FR-SRCH-003

Search results shall remain consistent with role visibility.

### FR-SRCH-004

Clearing search shall restore the unfiltered permitted dataset.

---

# 25. Filter Requirements

### FR-FILT-001

Major listing pages shall provide relevant filters.

### FR-FILT-002

Filters shall not be included solely for decoration.

### FR-FILT-003

A Reset Filters action shall be available where multiple filters exist.

### FR-FILT-004

Combined filters shall behave consistently.

### FR-FILT-005

Filters shall respect role data scope.

---

# 26. Pagination Requirements

### FR-PAGE-001

Large business tables shall support pagination.

### FR-PAGE-002

Pagination shall display the current result range where possible.

### FR-PAGE-003

Pagination controls shall remain consistent across modules.

### FR-PAGE-004

Laravel pagination may later provide the backend implementation.

---

# 27. Notification Requirements

### FR-NOTIF-001

The UI shall provide toast notifications.

### FR-NOTIF-002

Toast types shall include:

- success;
- error;
- warning;
- information.

### FR-NOTIF-003

Toasts shall appear in a consistent top-right location unless the design system later specifies otherwise.

### FR-NOTIF-004

The final backend shall trigger notifications only when corresponding operations actually succeed or fail.

---

# 28. Form Requirements

### FR-FORM-001

Required fields shall be visually identifiable.

### FR-FORM-002

Forms shall provide validation feedback.

### FR-FORM-003

Edit forms shall populate the selected record's current data.

### FR-FORM-004

Select fields shall show the correct selected values during editing.

### FR-FORM-005

Date fields shall populate correctly.

### FR-FORM-006

Numeric fields shall preserve valid record values.

### FR-FORM-007

Relationship fields shall not default to unrelated records.

### FR-FORM-008

Cancel actions shall return users to a logical previous or parent page.

---

# 29. Table Requirements

### FR-TBL-001

Business listing pages shall use consistent table styling.

### FR-TBL-002

Tables shall display only relevant columns.

### FR-TBL-003

Status values shall use standardized badges.

### FR-TBL-004

Numeric values shall be formatted consistently.

### FR-TBL-005

Monetary values shall use UGX formatting.

### FR-TBL-006

Tables shall support responsive overflow where required.

### FR-TBL-007

Actions shall correspond to the selected row.

---

# 30. Navigation Requirements

### FR-NAV-001

Every sidebar item shall lead to a valid destination.

### FR-NAV-002

The active menu item shall match the current page.

### FR-NAV-003

The correct sidebar group shall remain expanded.

### FR-NAV-004

Restricted menu items shall be hidden from unauthorized roles.

### FR-NAV-005

Detail pages shall provide logical back navigation.

### FR-NAV-006

Cross-module links shall preserve record identity.

---

# 31. Empty State Requirements

### FR-EMPTY-001

Major data pages shall support empty states.

### FR-EMPTY-002

The system shall distinguish between:

- no records;
- no search results;
- no filtered results.

### FR-EMPTY-003

Empty states should provide appropriate next actions where possible.

---

# 32. Data Consistency Requirements

### FR-DATA-001

The same business record shall remain consistent across the application.

### FR-DATA-002

A medicine update shall ultimately be reflected wherever that medicine is referenced.

### FR-DATA-003

A customer update shall ultimately be reflected in related views.

### FR-DATA-004

A selected row action shall act on that selected row.

### FR-DATA-005

UI mock data shall not create conflicting copies of the same conceptual entity.

---

# 33. Business Rules

## BR-001 — Batch-Based Expiry

Expiry shall be tracked by medicine batch.

## BR-002 — Controlled Stock

Current stock shall not be maintained through unrestricted direct edits.

## BR-003 — Stock Increase

Confirmed stock receiving shall increase available inventory.

## BR-004 — Stock Decrease

Completed sales shall reduce available inventory.

## BR-005 — Expired Stock

Expired stock shall not be available for normal sale.

## BR-006 — Insufficient Stock

The system shall prevent sales quantities that exceed available saleable stock.

## BR-007 — Low Stock

A medicine shall be considered low stock when its available quantity is at or below its reorder level.

## BR-008 — Walk-In Customer

A sale may be completed without a registered customer.

## BR-009 — Completed Transactions

Completed purchases and sales shall not be treated as ordinary editable CRUD records.

## BR-010 — Historical Accountability

Records referenced by business history should not be casually deleted.

## BR-011 — Role Restrictions

Role permissions defined in `ROLE_PERMISSION_MATRIX.md` shall override generic UI availability.

## BR-012 — Currency

The MVP shall use UGX as the primary currency.

---

# 34. Validation Requirements

## 34.1 General

### VR-001

Required inputs shall not accept empty values.

### VR-002

Email fields shall use valid email format when populated.

### VR-003

Phone fields shall accept valid practical phone input formats.

### VR-004

Numeric quantities shall not accept negative values.

### VR-005

Monetary values shall not accept negative values unless a later approved workflow explicitly requires them.

---

## 34.2 Medicine Validation

### VR-MED-001

Medicine name shall be required.

### VR-MED-002

Category shall be required where the approved data model requires it.

### VR-MED-003

Selling price shall be zero or greater.

### VR-MED-004

Reorder level shall be zero or greater.

---

## 34.3 Batch Validation

### VR-BATCH-001

Batch expiry date shall be a valid date.

### VR-BATCH-002

Quantity received shall be greater than zero when receiving stock.

### VR-BATCH-003

Batch number shall be validated according to the final database rule. (Decided in L10, plan D17: required, at most 100 characters, once per item; lot-consistent, so a batch number already received for the same medicine in the organization with a different expiry date is refused. The expiry date must be after today, Africa/Kampala; the manufacture date is optional and not after today.)

---

## 34.4 Purchase Validation

### VR-PUR-001

A purchase shall reference a supplier.

### VR-PUR-002

A purchase shall contain at least one item before completion.

### VR-PUR-003

Purchase item quantity shall be greater than zero.

### VR-PUR-004

Purchase unit cost shall be zero or greater.

---

## 34.5 Sale Validation

### VR-SALE-001

A sale shall contain at least one item.

### VR-SALE-002

Sale quantity shall be greater than zero.

### VR-SALE-003

Sale quantity shall not exceed available saleable quantity.

### VR-SALE-004

The system shall not complete a sale containing expired stock.

### VR-SALE-005

The system shall not complete a sale containing inactive medicines.

---

## 34.6 User Validation

### VR-USER-001

User name shall be required.

### VR-USER-002

User role shall be one of the approved roles.

### VR-USER-003

Email/username uniqueness shall follow the final database and authentication rules.

---

# 35. Non-Functional Requirements

## 35.1 Usability

### NFR-USAB-001

The system shall use consistent interaction patterns.

### NFR-USAB-002

Common operations should require minimal navigation.

### NFR-USAB-003

The UI shall use clear labels.

### NFR-USAB-004

The system shall provide visible feedback after user actions.

### NFR-USAB-005

Forms should group related fields logically.

---

## 35.2 Performance

### NFR-PERF-001

Normal application pages should load within a reasonable time under expected small-to-medium pharmacy workloads.

### NFR-PERF-002

Search, filtering, and pagination should remain responsive for expected MVP data volumes.

### NFR-PERF-003

The database design should later support appropriate indexing for commonly searched fields.

---

## 35.3 Reliability

### NFR-REL-001

Completed transactions shall not disappear unexpectedly.

### NFR-REL-002

Inventory updates shall remain consistent with business events.

### NFR-REL-003

The system shall avoid duplicate processing of the same finalized transaction.

### NFR-REL-004

Validation failures shall not create partial inconsistent records.

---

## 35.4 Security

### NFR-SEC-001

Passwords shall be securely hashed during Laravel backend implementation.

### NFR-SEC-002

Authorization shall be enforced server-side.

### NFR-SEC-003

User input shall be validated server-side.

### NFR-SEC-004

Sensitive administrative pages shall be protected.

### NFR-SEC-005

The system should use secure session practices.

### NFR-SEC-006

The system should use CSRF protection through Laravel's standard mechanisms.

---

## 35.5 Maintainability

### NFR-MAIN-001

The UI shall favor reusable components.

### NFR-MAIN-002

Business logic should not be duplicated unnecessarily.

### NFR-MAIN-003

Frontend mock data shall be easy to remove during backend integration.

### NFR-MAIN-004

Naming conventions shall remain consistent.

### NFR-MAIN-005

Documentation shall be updated when scope changes.

---

## 35.6 Responsiveness

### NFR-RESP-001

The system shall be optimized primarily for desktop and laptop use.

### NFR-RESP-002

The system shall remain usable on tablets.

### NFR-RESP-003

The system shall provide basic mobile support.

### NFR-RESP-004

Wide tables shall use responsive strategies rather than unreadable compression.

---

## 35.7 Accessibility

### NFR-ACC-001

Forms should have visible labels.

### NFR-ACC-002

Interactive controls should remain keyboard-accessible where practical.

### NFR-ACC-003

Status should not rely solely on color.

### NFR-ACC-004

Contrast should remain readable.

---

## 35.8 Compatibility

### NFR-COMP-001

The application should support current versions of:

- Chrome;
- Edge;
- Firefox.

---

# 36. Data Requirements

## DR-001

Business records shall use stable unique identifiers.

## DR-002

Relationships between entities shall use valid references.

## DR-003

The database shall preserve referential integrity.

## DR-004

Monetary values shall use suitable fixed-precision numeric types.

## DR-005

Dates and timestamps shall use proper date/time data types.

## DR-006

Status values shall use controlled values.

## DR-007

Historical transactions shall preserve relevant references.

## DR-008

User accountability shall be preserved where business actions require it.

---

# 37. Auditability Requirements

The MVP does not require a full advanced audit-log module.

However, important business records should preserve enough information for operational accountability.

Examples include:

- who recorded a purchase;
- who received stock;
- who completed a sale;
- when the transaction occurred;
- what reference caused a stock movement.

---

# 38. UI/UX Phase Requirements

During the current UI/UX phase:

## UI-001

No Laravel backend code shall be implemented.

## UI-002

No migrations shall be generated.

## UI-003

No controllers shall be implemented.

## UI-004

No Eloquent models shall be implemented.

## UI-005

No real database persistence shall be implemented.

## UI-006

Interactive UI behavior may be simulated with JavaScript.

## UI-007

Mock data shall remain consistent.

## UI-008

All pages shall follow role permissions.

## UI-009

All modules shall follow the approved Information Architecture.

## UI-010

The UI shall be designed for later Blade conversion.

---

# 39. Laravel Phase Requirements

When backend implementation begins:

## LAR-001

The UI template shall be converted into reusable Laravel Blade layouts and components.

## LAR-002

Database tables shall be implemented according to the approved `DATABASE_DESIGN.md`.

## LAR-003

Authorization shall follow `ROLE_PERMISSION_MATRIX.md`.

## LAR-004

Routes shall follow the approved information architecture.

## LAR-005

Server-side validation shall enforce this SRS.

## LAR-006

Business rules shall not be implemented only in JavaScript.

## LAR-007

The database shall become the authoritative data source.

---

# 40. Error Handling Requirements

### ERR-001

The system shall display useful validation messages.

### ERR-002

The system shall provide a clear not-found state for unavailable records.

### ERR-003

Unauthorized access shall show an appropriate access-denied response.

### ERR-004

Unexpected backend errors shall not expose sensitive system details.

### ERR-005

Failed operations shall not display false success messages.

---

# 41. Acceptance Criteria by Module

## 41.1 Medicines

The module is accepted when:

- authorized roles can access it;
- search works conceptually;
- filters are present;
- create fields match requirements;
- edit loads the selected medicine;
- batch fields are not mixed into the medicine form;
- stock is shown as derived operational information;
- role-specific actions are correct.

---

## 41.2 Stock

Accepted when:

- current stock is visible;
- stock statuses are clear;
- batch drill-down exists;
- low-stock conditions are visible;
- users cannot casually overwrite current stock.

---

## 41.3 Suppliers

Accepted when:

- Administrator can manage suppliers;
- Pharmacist has view access;
- Cashier has no access;
- supplier purchase history is accessible.

---

## 41.4 Purchases

Accepted when:

- purchase list exists;
- create purchase supports multiple items;
- draft state is supported;
- receiving workflow exists;
- completed purchase is protected from ordinary editing.

---

## 41.5 POS

Accepted when:

- medicines can be searched;
- items can be added;
- quantities can be changed;
- totals are calculated;
- customer is optional;
- insufficient stock is prevented conceptually;
- expired stock is blocked conceptually;
- successful completion provides receipt access.

---

## 41.6 Prescriptions

Accepted when:

- authorized users can create and view prescriptions;
- multiple medicine items are supported;
- dosage instructions are captured;
- Cashier access remains limited;
- related sale can be linked where applicable.

---

## 41.7 Reports

Accepted when:

- required report categories exist;
- role visibility is correct;
- filters exist where applicable;
- report data presentation is readable;
- print/export presentation is consistent with design rules.

---

## 41.8 Users

Accepted when:

- only Administrator can access;
- approved roles are used;
- create/edit/status controls exist;
- profile self-service cannot change authorization.

---

# 42. System Constraints

## SC-001

The MVP shall remain single-organization.

## SC-002

Multi-tenant SaaS is out of scope.

## SC-003

The system supports one organization with multiple physical branches. Branch selection is context only and must not create, move, or mutate stock. Operational records are branch-scoped; master data is shared. Transfers and multi-tenant behavior are out of scope.

## SC-004

Hospital management is out of scope.

## SC-005

Full accounting is out of scope.

## SC-006

E-commerce is out of scope.

## SC-007

Delivery logistics are out of scope.

## SC-008

AI features are out of scope.

## SC-009

Advanced regulatory integrations are out of scope.

---

# 43. Assumptions

The SRS assumes:

- staff are authorized users;
- products may be received in batches;
- batches may have different expiry dates;
- stock changes occur through business events;
- sales reduce stock;
- purchases increase stock;
- users require different permissions;
- a relational database will be used;
- Laravel will later provide backend logic.

---

# 44. Dependency Rules

The modules depend on one another conceptually.

## Inventory Dependencies

Categories  
→ Medicines  
→ Batches  
→ Stock  
→ Stock Movements

## Procurement Dependencies

Suppliers  
→ Purchases  
→ Purchase Items  
→ Stock Receiving  
→ Batches / Stock

## Sales Dependencies

Medicines / Stock  
→ Sale Items  
→ Sales  
→ Receipts

## Pharmacy Dependencies

Customers  
→ Prescriptions  
→ Prescription Items  
→ Medicines

---

# 45. Requirement Traceability

Future implementation should be traceable back to requirement IDs.

Examples:

- `FR-MED-004` → Add Medicine UI and backend action
- `FR-REC-008` → Stock increase after receiving
- `FR-POS-017` → Stock reduction after sale
- `FR-EXP-009` → Block expired stock from sale
- `FR-AUTHZ-003` → Laravel authorization for direct URLs

Claude or another coding assistant should cite or reference relevant requirement IDs when making substantial implementation decisions where practical.

---

# 46. Change Control

If a requirement changes:

1. Verify compatibility with `PRODUCT_VISION.md`.
2. Verify compatibility with `MVP_SCOPE.md`.
3. Update `ROLE_PERMISSION_MATRIX.md` if access changes.
4. Update `INFORMATION_ARCHITECTURE.md` if navigation changes.
5. Update this SRS.
6. Update `DATABASE_DESIGN.md` if data requirements change.
7. Update `UI_UX_SYSTEM.md` if interaction rules change.
8. Update `AGENTS.md` if implementation instructions change.

No significant feature should be implemented from undocumented assumptions.

---

# 47. Pre-Database Design Checklist

Before creating `DATABASE_DESIGN.md`, verify that the SRS defines:

- medicine requirements;
- medicine batch requirements;
- stock requirements;
- supplier requirements;
- purchase requirements;
- purchase item requirements;
- stock receiving requirements;
- customer requirements;
- prescription requirements;
- sale requirements;
- sale item requirements;
- receipt requirements;
- user requirements;
- settings requirements;
- required statuses;
- key relationships.

These requirements will directly inform the database schema.

---

# 48. Final SRS Summary

The Pharmacy Management System MVP shall provide a role-based, batch-aware, inventory-controlled pharmacy application supporting:

- medicines;
- stock;
- procurement;
- suppliers;
- sales;
- receipts;
- prescriptions;
- customers;
- low-stock alerts;
- expiry alerts;
- reports;
- users;
- settings.

The system shall prioritize:

- data integrity;
- operational simplicity;
- role separation;
- consistent UI/UX;
- controlled stock movement;
- batch-based expiry management;
- Laravel readiness.

The MVP will deliberately avoid unnecessary enterprise, hospital, SaaS, accounting, delivery, and AI complexity.

---

# 49. Approval Status

**Status:** Initial Software Requirements Specification — Ready for Review

Once approved, this document becomes the formal functional and non-functional requirements baseline for the Pharmacy Management System MVP.

The next architecture document is:

**`DATABASE_DESIGN.md`**

The database design will translate this SRS into:

- entities;
- tables;
- fields;
- primary keys;
- foreign keys;
- relationships;
- constraints;
- status values;
- calculated data rules;
- transaction dependencies;
- Laravel migration guidance.
