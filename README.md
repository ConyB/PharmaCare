# PharmaCare — JOCINA Pharmacy Management System

A modern, branch-aware Pharmacy Management System designed for real-world pharmacy operations in Uganda.

**Current Stage:** Frontend UI/UX frozen and fully audited  
**Initial Pilot:** JOCINA Pharmacy  
**Frontend Stack:** HTML, CSS, Bootstrap 5, Vanilla JavaScript, Lucide Icons  
**Testing:** Playwright + Chromium  
**Planned Backend:** Laravel 13  
**Product Direction:** SaaS-ready single-organization pilot → multi-tenant SaaS platform

---

## Overview

PharmaCare is being developed as a practical pharmacy management platform for managing medicines, stock, purchases, sales, prescriptions, customers, staff, branches, alerts, reports, receipts and organization settings.

The current product is intentionally designed around:

```text
One Pharmacy Organization
        ↓
Multiple Branches
```

Initial pilot structure:

```text
JOCINA Pharmacy
├── Main Branch
└── Ntinda Branch
```

The application is being prepared for real-world use at JOCINA Pharmacy before being evolved into a reusable multi-tenant SaaS platform for other pharmacies.

---

## Project Status

The complete frontend UI/UX has passed the final cross-module audit and is now officially **frozen**.

Current status:

```text
Frontend UI/UX       ✅ Complete
Responsive Design    ✅ Complete
Role Navigation      ✅ Complete
Branch Architecture  ✅ Complete
Playwright Audits    ✅ Passed
Branding             ✅ Complete
Laravel Backend      ⏳ Next Stage
Pilot Deployment     ⏳ Pending
Multi-Tenant SaaS    🔒 Deferred
Subscriptions        🔒 Deferred
```

The frozen frontend should now be treated as the behavioral and visual reference during Laravel integration.

---

## Core Roles

### Administrator

The Pharmacy Administrator has access to the approved management functions for their pharmacy organization.

Typical responsibilities include:

- Dashboard
- Branches
- Users & Staff
- Medicines
- Categories
- Suppliers
- Purchases
- Inventory
- Sales
- Customers
- Prescriptions
- Alerts
- Reports
- Profile
- System Settings
- Branding

### Pharmacist

The Pharmacist has access to approved pharmacy operational functions, including:

- Medicines
- Categories
- Current Stock
- Stock Movement viewing
- Supplier viewing
- Purchase viewing/receiving
- POS / Sales
- Receipts
- Prescriptions
- Customers
- Low Stock Alerts
- Expiry Alerts
- relevant Reports
- Profile

### Cashier

The Cashier is focused mainly on front-counter operations:

- POS
- Sales History
- Receipts
- Customers
- Medicine lookup
- Current Stock viewing
- Low Stock / Expiry awareness
- Profile

Administrative modules remain restricted.

---

## Main Modules

Medicine Categories, Medicines, Suppliers, and Customers support role-aware CSV import with downloadable headers-only templates.

The current MVP includes:

```text
Authentication
Dashboard

Inventory
├── Medicine Categories
├── Medicines
├── Current Stock
└── Stock Movements

Procurement
├── Suppliers
└── Purchases / Receiving

Sales
├── Point of Sale
├── Sales History
└── Receipts

Pharmacy
└── Prescriptions / Dispensing

Customers

Alerts
├── Low Stock
└── Expiry

Reports

Administration
├── Users & Staff
└── Branches

Profile
System Settings
```

---

## Inventory Architecture

The application deliberately separates:

```text
Medicine
≠
Medicine Batch
```

A Medicine may have multiple physical Batches.

Each Batch can have its own:

- batch number;
- expiry date;
- quantity;
- acquisition cost;
- Branch;
- receiving source.

Current Stock is not intended to be freely edited.

Inventory changes should occur through controlled business operations such as:

```text
Purchase Receiving
Sale
Opening Stock
Approved Stock Adjustment
```

---

## Branch-Aware Inventory

Operational inventory belongs to a specific Branch.

Example:

```text
JOCINA Pharmacy
│
├── Main Branch
│   ├── Purchases
│   ├── Batches
│   ├── Stock Movements
│   ├── Sales
│   └── Prescriptions
│
└── Ntinda Branch
    ├── Purchases
    ├── Batches
    ├── Stock Movements
    ├── Sales
    └── Prescriptions
```

Stock from one Branch must never be silently borrowed by another Branch.

---

## FEFO Stock Allocation

The sales workflow uses **FEFO — First Expiry, First Out**.

Conceptually:

```text
Current Organization
        ↓
Current Branch
        ↓
Requested Medicine
        ↓
Eligible Saleable Batches
        ↓
Earliest Expiry First
        ↓
Allocate Quantity
```

Expired stock is excluded from saleable stock.

A single Sale Item may be fulfilled from multiple Batches using the approved `sale_item_batches` relationship.

---

## Purchase Receiving

The approved receiving workflow is:

```text
Supplier
    ↓
Purchase
    ↓
Purchase Items
    ↓
Receive Stock
    ↓
Medicine Batch
    ↓
PURCHASE / IN Stock Movement
    ↓
Current Stock
```

Multi-batch receiving is supported.

The Purchase Branch determines the Branch of the resulting received inventory.

---

## Sales Workflow

The approved sales workflow is:

```text
POS
 ↓
Validate Medicine + Stock
 ↓
FEFO Allocation
 ↓
Sale
 ↓
Sale Items
 ↓
Sale Item Batch Allocations
 ↓
SALE / OUT Stock Movements
 ↓
Receipt
```

Current MVP payment methods:

- Cash
- Mobile Money

Deferred from the current MVP:

- split payments;
- credit sales;
- discounts/promotions;
- refunds;
- payment gateway integration.

---

## Prescription Dispensing

Creating a Prescription does not alter stock.

Dispensing reuses the existing Sales and FEFO pipeline:

```text
Prescription
    ↓
Dispense
    ↓
Sale
    ↓
FEFO
    ↓
Stock Movement
    ↓
Receipt
```

This avoids maintaining a second inventory deduction system.

---

## Receipts

Receipts combine:

```text
Organization Branding
        +
Historical Sale Branch
        +
Sale Transaction Details
```

A historical receipt must always resolve its Branch from the Sale that created it.

Changing the currently active Branch must never change the historical Branch displayed on an old receipt.

---

## Alerts

### Low Stock

Low Stock is derived from:

```text
Saleable Stock
vs
Medicine Reorder Level
```

and is Branch-specific.

### Expiry

Expiry alerts are derived from Batch expiry dates and the centralized expiry warning configuration.

Changing the expiry-warning threshold changes classification only.

It does not modify:

- Batch expiry dates;
- stock quantities;
- stock movements;
- Branch ownership.

---

## Reports

Reports are read-only consumers of the existing transaction and inventory data.

Supported concepts include:

- current Branch reporting;
- authorized All Branches reporting;
- sales;
- purchases;
- inventory;
- low stock;
- expiry;
- other approved management summaries.

`All Branches` is a reporting scope only.

It is never treated as a real Branch.

---

## Branding

Organization branding is centralized.

The approved branding is reflected across:

- Login / Welcome screen
- Sidebar
- Receipts
- Reports
- Browser favicon
- Browser page titles

Browser page titles follow the approved convention:

```text
[Page Name] | JOCINA Pharmacy
```

The application footer remains:

> Developed with love ♥ by BaCorn Tech

---

## Technology Stack

### Current Frontend

- HTML5
- CSS3
- Bootstrap 5
- Vanilla JavaScript
- Lucide Icons

### Testing

- Playwright
- Chromium

### Planned Backend

- PHP
- Laravel 13
- relational database
- Blade templates
- Laravel authentication/authorization
- Laravel validation
- policies/middleware
- service-layer business logic
- database transactions

---

## Repository Structure

A simplified project structure is:

```text
PharmaCare/
│
├── assets/
│   ├── css/
│   ├── js/
│   └── images/
│
├── docs/
│   ├── PRODUCT_VISION.md
│   ├── MVP_SCOPE.md
│   ├── SRS.md
│   ├── ROLE_PERMISSION_MATRIX.md
│   ├── INFORMATION_ARCHITECTURE.md
│   ├── DATABASE_DESIGN.md
│   ├── UI_UX_SYSTEM.md
│   ├── SAAS_EVOLUTION_PLAN.md
│   ├── PILOT_EVALUATION_PLAN.md
│   └── LARAVEL_BACKEND_INTEGRATION_PLAN.md
│
├── tests/
│
├── AGENTS.md
├── forgot-password.html
├── index.html
├── login.html
├── package.json
├── package-lock.json
├── playwright.config.cjs
├── .gitignore
└── README.md
```

Generated dependencies, logs and Playwright reports should not be committed.

Examples:

```text
node_modules/
test-results/
playwright-report/
*.log
```

---

## Local Frontend Setup

### 1. Clone the repository

```bash
git clone <repository-url>
```

### 2. Enter the project

```bash
cd PharmaCare
```

### 3. Install Node dependencies

```bash
npm install
```

This recreates `node_modules/` from `package.json` and `package-lock.json`.

### 4. Run the frontend using the project's existing local-server workflow

The current application is a static HTML/CSS/JavaScript prototype.

Use the same local server configured for the project or the server expected by the Playwright configuration.

---

## Running Playwright Tests

Install dependencies first:

```bash
npm install
```

If Playwright browsers are not already installed on the machine:

```bash
npx playwright install chromium
```

Then use the project's existing Playwright scripts from `package.json`.

To inspect the available npm commands:

```bash
npm run
```

The Playwright configuration is stored in:

```text
playwright.config.cjs
```

---

## Test Philosophy

The project uses automated browser tests as regression protection.

Major areas already audited include:

- Authentication
- Role permissions
- Branch isolation
- Medicines
- Categories
- Suppliers
- Customers
- Purchases
- Multi-batch receiving
- Current Stock
- Stock Movements
- FEFO
- Sales
- Receipts
- Prescriptions
- Alerts
- Reports
- Users & Staff
- Profile
- System Settings
- Branding
- Favicon
- Responsive layouts
- Print behavior
- Cross-module consistency

The tests should be preserved during Laravel integration.

---

## Development Documentation

The project follows a documentation-first workflow.

Important documents include:

### `PRODUCT_VISION.md`

Defines the overall product purpose and direction.

### `MVP_SCOPE.md`

Defines what belongs in the current MVP and what is deferred.

### `SRS.md`

Defines functional and non-functional software requirements.

### `ROLE_PERMISSION_MATRIX.md`

Defines access boundaries for Administrator, Pharmacist and Cashier.

### `DATABASE_DESIGN.md`

Defines the approved relational data architecture.

### `UI_UX_SYSTEM.md`

Defines the visual and interaction system.

### `SAAS_EVOLUTION_PLAN.md`

Defines how the pilot product should evolve into a multi-tenant SaaS platform.

### `PILOT_EVALUATION_PLAN.md`

Defines how JOCINA Pharmacy will validate the product in real-world operations.

### `LARAVEL_BACKEND_INTEGRATION_PLAN.md`

Defines the implementation sequence for converting the frozen frontend into a working Laravel application.

---

## Laravel Integration Strategy

The planned backend order is:

```text
Laravel Foundation
        ↓
Organization / Branch Foundation
        ↓
Authentication / Authorization
        ↓
Shared Blade Shell
        ↓
Categories
        ↓
Medicines
        ↓
Suppliers
        ↓
Customers
        ↓
Users & Staff
        ↓
Purchases
        ↓
Receiving / Batches
        ↓
Stock Movements / Current Stock
        ↓
POS / Sales / FEFO
        ↓
Receipts
        ↓
Prescriptions
        ↓
Alerts
        ↓
Dashboard
        ↓
Reports
        ↓
Profile
        ↓
System Settings / Branding
        ↓
Final Backend Audit
        ↓
Pilot Hardening
```

---

## SaaS Direction

The first working Laravel version will remain focused on JOCINA Pharmacy.

However, the backend should be structured around an Organization ownership boundary from the beginning.

Future target:

```text
BaCorn Tech Pharmacy SaaS Platform
│
├── Platform Administrator
│
├── JOCINA Pharmacy
│   ├── Pharmacy Administrator
│   ├── Main Branch
│   └── Ntinda Branch
│
├── Pharmacy B
│   ├── Pharmacy Administrator
│   └── Branches
│
└── Pharmacy C
    ├── Pharmacy Administrator
    └── Branches
```

Future subscription ownership should belong to the Organization, not to an individual User or Branch.

Platform Administration, subscriptions, billing and external tenant onboarding are intentionally deferred until after the JOCINA pilot is stable.

---

## Pilot Strategy

JOCINA Pharmacy will serve as the founding real-world pilot.

The pilot will be used to validate:

- Purchase workflows;
- Batch receiving;
- inventory accuracy;
- POS speed;
- FEFO;
- receipts;
- prescriptions;
- expiry management;
- low-stock warnings;
- Branch visibility;
- staff permissions;
- reports;
- usability;
- operational value.

The pilot should also observe what staff still do outside the system using:

- notebooks;
- paper;
- calculators;
- spreadsheets;
- WhatsApp;
- other manual tools.

Those observations will help identify genuine product gaps.

---

## Deferred Features

The following are intentionally outside the current frontend MVP:

- full multi-tenant SaaS
- Platform Administrator portal
- subscriptions
- automated billing
- payment gateway
- public pharmacy self-registration
- inter-Branch stock transfers
- advanced accounting
- payroll
- staff attendance
- advanced AI forecasting
- full multi-currency accounting
- complex custom themes
- enterprise integrations

These may be introduced later based on pilot and commercial evidence.

---

## Security Direction

During Laravel integration, the backend must enforce:

- authentication;
- role authorization;
- Organization isolation;
- Branch isolation;
- server-side validation;
- CSRF protection;
- safe password hashing;
- secure file uploads;
- transaction integrity;
- stock concurrency protection;
- safe production configuration.

Frontend visibility rules must never be treated as security controls.

---

## Data Integrity Principles

The application follows several important rules:

1. Medicine and Batch are separate concepts.
2. Stock is changed only through controlled operations.
3. Purchases generate stock only after receiving.
4. FEFO is Branch-specific.
5. Expired stock is not saleable.
6. Completed Sales preserve historical values.
7. Sale Items can consume multiple Batches.
8. Receipts preserve historical Branch identity.
9. Prescription creation does not change stock.
10. Prescription dispensing reuses the Sale engine.
11. Reports and Alerts do not mutate business data.
12. User reassignment does not rewrite historical transactions.
13. Organization settings do not overwrite Branch identity.
14. Stable database IDs—not display names—drive relationships.

---

## Git Guidelines

Do commit:

```text
assets/
docs/
tests/
HTML source
package.json
package-lock.json
playwright.config.cjs
AGENTS.md
README.md
.gitignore
```

Do not commit:

```text
node_modules/
test-results/
playwright-report/
debug.log
*.log
.env
vendor/
runtime/cache files
```

Before committing:

```bash
git status
```

should be reviewed carefully.

---

## Recommended Frontend Freeze Commit

A suitable milestone commit is:

```bash
git commit -m "chore: freeze Pharmacy Management System frontend"
```

Future Laravel work should then proceed through smaller, focused commits.

---

## Product Roadmap

```text
Frontend UI/UX Frozen
        ✅
        ↓
GitHub Repository Baseline
        ↓
Laravel Backend Integration
        ↓
Final Backend Audit
        ↓
JOCINA Pharmacy Pilot
        ↓
Pilot Feedback
        ↓
Product Stabilization
        ↓
Multi-Tenant Enablement
        ↓
Platform Administration
        ↓
Subscriptions & Billing
        ↓
First External Pharmacy
        ↓
Commercial SaaS Release
```

---

## Development Principle

The project should remain:

```text
simple enough for the first pharmacy,
structured enough for future SaaS,
strict enough for inventory integrity,
and maintainable enough for long-term growth.
```

---

## Project Ownership

**Developed by BaCorn Tech**

Initial real-world pilot:

**JOCINA Pharmacy**

---

## Current Milestone

> **PHASE 18 FINAL CROSS-MODULE UI/UX, WORKFLOW & ARCHITECTURE AUDIT: PASSED**

> **PHARMACY MANAGEMENT SYSTEM FRONTEND UI/UX: FROZEN**

The project is ready for GitHub baseline versioning and the Laravel backend integration stage.

---

**Developed with love by BaCorn Tech**
