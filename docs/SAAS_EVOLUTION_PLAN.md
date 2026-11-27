# SAAS_EVOLUTION_PLAN.md

**Project:** JOCINA Pharmacy Management System  
**Product Owner / Developer:** BaCorn Tech  
**Document Type:** SaaS Evolution & Architecture Plan  
**Status:** Planning baseline before Laravel backend integration  
**Current Product Stage:** Frontend UI/UX frozen after Phase 18  
**Initial Pilot Organization:** JOCINA Pharmacy

---

# 1. Purpose

This document defines how the frozen JOCINA Pharmacy Management System should evolve from a **single pharmacy organization with multiple branches** into a **commercial multi-tenant SaaS platform** without forcing a major architectural rewrite later.

The goal is **not** to implement the full SaaS platform immediately. The goal is to make the Laravel backend safe for the JOCINA pilot while preserving a clean path toward multiple independent pharmacy customers, platform administration, subscriptions, billing and controlled suspension.

The recommended evolution is:

```text
Frozen Frontend UI/UX
        ↓
Laravel Backend Integration
        ↓
JOCINA Pharmacy Pilot
        ↓
Pilot Feedback & Stabilization
        ↓
Multi-Tenant SaaS Enablement
        ↓
Platform Administration
        ↓
Subscriptions & Billing
        ↓
External Pharmacy Onboarding
        ↓
Commercial SaaS Release
```

---

# 2. Current Product Baseline

The current system represents:

```text
ONE PHARMACY ORGANIZATION
        ↓
MULTIPLE BRANCHES
```

Example:

```text
JOCINA Pharmacy
├── Main Branch
└── Second Branch (added later through Branch management)
```

Current application roles:

- Administrator
- Pharmacist
- Cashier

The existing frontend architecture already separates:

## Organization-wide master data

- Medicine Categories
- Medicines
- Customers
- Suppliers
- Organization Branding
- Organization Settings

## Branch-scoped operational data

- Purchases
- Medicine Batches
- Current Stock
- Stock Movements
- Sales
- Receipts
- Prescriptions
- Low Stock Alerts
- Expiry Alerts
- Branch-aware Dashboard metrics

This separation should be preserved during Laravel integration.

---

# 3. Long-Term Target Architecture

The intended commercial hierarchy is:

```text
BACORN TECH PHARMACY SaaS PLATFORM
│
├── Platform Administration
│   ├── Pharmacy Organizations
│   ├── Plans
│   ├── Subscriptions
│   ├── Payments
│   ├── Trials
│   ├── Expiring Accounts
│   ├── Suspended Accounts
│   ├── Platform Monitoring
│   └── Support Controls
│
├── JOCINA Pharmacy
│   ├── Pharmacy Administrator
│   ├── Pharmacists
│   ├── Cashiers
│   ├── Main Branch
│   └── Second Branch (added later through Branch management)
│
├── Pharmacy B
│   ├── Pharmacy Administrator
│   └── Branches
│
└── Pharmacy C
    ├── Pharmacy Administrator
    └── Branches
```

Core hierarchy:

```text
Platform
   ↓
Organization / Tenant
   ↓
Branch
   ↓
Users + Operational Data
```

---

# 4. Terminology

## Platform

The complete SaaS product operated by BaCorn Tech.

## Organization / Tenant

One subscribing pharmacy business, for example JOCINA Pharmacy or another independent pharmacy customer.

`Organization` should be the preferred business-facing term. `Tenant` can be used internally for technical multi-tenancy discussions.

## Branch

A physical outlet belonging to one Organization.

## Platform Administrator

The BaCorn Tech/developer-level administrator responsible for the SaaS platform.

## Pharmacy Administrator

The administrator of one pharmacy Organization. This is the role appropriate for the pharmacy owner, such as the user's father during the JOCINA pilot.

---

# 5. Platform Administrator vs Pharmacy Administrator

These must remain separate concepts.

## Platform Administrator

May manage:

- Organizations
- Subscription plans
- Subscription status
- Trials
- Renewals
- Payments
- Suspensions/reactivations
- Platform configuration
- Platform monitoring
- Support workflows

The Platform Administrator should **not** be the normal day-to-day administrator inside a customer's pharmacy workspace.

## Pharmacy Administrator

May manage only their own Organization, including approved modules such as:

- Branches
- Users & Staff
- Medicines
- Suppliers
- Purchases
- Inventory
- Sales
- Customers
- Prescriptions
- Reports
- Pharmacy Settings
- Branding

A Pharmacy Administrator must never see another pharmacy's data.

## Pharmacist and Cashier

These remain Organization users and, under the current design, are assigned to an authorized Branch.

---

# 6. Recommended Laravel Identity Architecture

Use a clear separation between platform users and pharmacy users.

Recommended future concept:

```text
platform_users
    ↓
Platform guard / Platform routes

users
    ↓
Organization-scoped pharmacy users
```

This is safer than simply turning an ordinary pharmacy user into a very powerful `super_admin`.

Possible future route separation:

```text
/platform/...
```

for Platform Administration, and:

```text
/app/...
```

for pharmacy workspaces.

Exact routing can be finalized during Laravel implementation.

---

# 7. Recommended Multi-Tenancy Strategy

For the first SaaS version, use:

> **Shared Database + Shared Schema + Organization Scoping**

Multiple Organizations may eventually share one database, while every tenant-owned record is securely scoped by `organization_id`.

Conceptually:

```text
organizations
    |
    ├── branches
    ├── users
    ├── medicines
    ├── suppliers
    ├── customers
    ├── purchases
    ├── batches
    ├── sales
    └── ...
```

Advantages for the early product:

- simpler deployment;
- easier maintenance;
- easier upgrades;
- suitable for centralized subscriptions;
- compatible with the existing branch architecture.

A separate database per tenant can be reconsidered much later if enterprise requirements justify it.

---

# 8. SaaS-Ready Single-Organization Mode

The Laravel backend should initially operate in:

> **SaaS-ready single-organization mode**

This means:

- introduce the Organization concept early;
- seed only JOCINA Pharmacy initially;
- scope normal pharmacy users to that Organization;
- preserve Branch isolation;
- do not build public tenant registration yet;
- do not build subscription enforcement yet;
- do not build the Platform Admin UI yet;
- do not expose tenant switching.

Example:

```text
organizations
└── JOCINA Pharmacy

branches
└── Main Branch
```

This gives the Laravel backend the correct ownership boundary while keeping the pilot focused.

---

# 9. Organization Model

A future `organizations` table may conceptually support:

```text
id
name
slug
status
created_at
updated_at
```

Branding and operational settings should remain in the approved settings architecture rather than turning the Organization record into an uncontrolled settings container.

Possible Organization statuses later:

```text
ACTIVE
SUSPENDED
ARCHIVED
```

Subscription state should remain in the subscription domain.

---

# 10. Tenant Ownership Across the Database

All tenant-owned information must ultimately resolve to one Organization.

Organization-wide records may include:

```text
Medicine Categories
Medicines
Customers
Suppliers
Users
Branches
System Settings
```

Branch-scoped records may include:

```text
Purchases
Medicine Batches
Stock Movements
Sales
Prescriptions
```

These belong to both an Organization and a Branch.

Strongly consider adding `organization_id` to all tenant-owned tables. Branch-scoped operational tables should also preserve `branch_id`.

Example:

```text
sales
- organization_id
- branch_id
- user_id
- customer_id
...
```

The backend must guarantee consistency such as:

```text
sale.organization_id
=
sale.branch.organization_id
```

---

# 11. Tenant Isolation Rule

A User authenticated under JOCINA Pharmacy must never be able to:

- query another Organization's records;
- manipulate a URL to access another Organization;
- submit another Organization ID and obtain access;
- access another Organization's Branch;
- export another Organization's records;
- view another Organization's reports.

Tenant isolation must be enforced on the Laravel backend. Frontend filtering is not security.

---

# 12. Laravel Organization Context

A request should conceptually follow:

```text
Authenticated User
      ↓
Resolve Organization
      ↓
Resolve Role
      ↓
Resolve Allowed Branch
      ↓
Authorize Request
      ↓
Execute Operation
```

Possible backend responsibilities may be represented by components such as:

```text
ResolveOrganizationContext
EnsureOrganizationAccess
EnsureBranchAccess
EnsureSubscriptionAccess
Policies / Role authorization
```

Exact class names can be selected later.

---

# 13. Do Not Trust Client-Supplied Organization IDs

A normal pharmacy request should not be allowed to submit an arbitrary `organization_id` and have Laravel trust it.

The backend should normally derive Organization ownership from the authenticated user/context rather than from uncontrolled request input.

This prevents cross-tenant tampering.

---

# 14. Preserve the Branch Architecture

The existing branch design remains valid inside each Organization.

Example:

```text
JOCINA Pharmacy
│
├── Main Branch
│   ├── Purchases
│   ├── Batches
│   ├── Movements
│   ├── Sales
│   └── Prescriptions
│
└── Second Branch (added later through Branch management)
    ├── Purchases
    ├── Batches
    ├── Movements
    ├── Sales
    └── Prescriptions
```

FEFO must remain:

```text
Organization
→ Branch
→ eligible Batches
→ earliest valid expiry
```

It must never cross Branch or Organization boundaries.

---

# 15. Shared Master Data in SaaS

Current shared master data should become shared **inside one Organization**, not globally across the platform.

Example:

```text
JOCINA Pharmacy
Medicines:
- Paracetamol
- Amoxicillin

ABC Pharmacy
Medicines:
- Paracetamol
- Ceftriaxone
```

These are independent tenant-owned records.

A future global medicine catalogue should only be added deliberately if the product later needs one.

---

# 16. Subscription Ownership

A subscription belongs to:

```text
Organization
```

Not to:

```text
User
Branch
Cashier
Pharmacist
```

Example:

```text
Organization:
JOCINA Pharmacy

Subscription:
Standard Plan

Covered Branches:
Main Branch
Second Branch (added later through Branch management)
```

Future plans may impose branch limits, but that is different from having a separate subscription per Branch.

---

# 17. JOCINA Pilot Subscription Policy

For the initial pilot, recommended configuration:

```text
Organization:
JOCINA Pharmacy

Account Type:
INTERNAL / FOUNDING PILOT

Subscription Enforcement:
DISABLED

Status:
ACTIVE
```

The pilot should not unexpectedly lock the user's father or staff out because subscription logic is still under development.

---

# 18. Future Subscription Domain

A minimal commercial subscription domain may eventually include:

```text
plans
subscriptions
subscription_payments
```

Do not add complex invoicing, coupons or billing infrastructure until the pilot proves the need.

A future subscription may conceptually include:

```text
id
organization_id
plan_id
status
starts_at
ends_at
grace_ends_at
created_at
updated_at
```

---

# 19. Subscription Lifecycle

Avoid limiting the design to only `ACTIVE` and `EXPIRED`.

Useful lifecycle concepts include:

```text
TRIAL
ACTIVE
GRACE_PERIOD
PAST_DUE
SUSPENDED
CANCELLED
```

`EXPIRING SOON` should normally be a derived condition based on `ends_at`.

Recommended experience:

```text
ACTIVE
   ↓
EXPIRING SOON
   ↓
SUBSCRIPTION END DATE
   ↓
GRACE PERIOD
   ↓
SUSPENDED
```

A possible initial commercial policy could be:

```text
14 days before expiry → warning
7 days                 → stronger warning
3 days                 → urgent warning
1 day                  → final reminder
Expiry date            → grace period
Grace period end       → suspension
```

A 3–7 day grace period can be considered initially, but the final commercial rule should be decided after pilot feedback.

---

# 20. Grace Period Behavior

During Grace Period:

```text
✓ Pharmacy continues operating
✓ Prominent renewal notice
✓ Pharmacy Admin receives warnings
```

This avoids abruptly interrupting pharmacy operations because of a missed renewal.

---

# 21. Suspended Subscription Behavior

A safer design is **restricted/read-only access**, rather than making the customer's records disappear.

Potential allowed actions:

```text
✓ Login
✓ View subscription status
✓ Renew subscription
✓ Contact support
✓ View historical records
✓ Export permitted business data
```

Potential blocked actions:

```text
✗ New Sales
✗ New Purchases
✗ Stock Adjustments
✗ New Prescriptions
✗ New Staff
✗ Other transactional writes
```

Exact commercial rules should be finalized before release.

Suspension should restrict operations, not destroy customer data.

---

# 22. Subscription Enforcement Must Be Server-Side

Do not rely on JavaScript such as:

```javascript
if (subscriptionExpired) {
    disableButton();
}
```

That is only presentation.

Laravel must enforce subscription access.

Conceptually:

```text
Request
   ↓
Authentication
   ↓
Organization Resolution
   ↓
Subscription Check
   ↓
Authorization
   ↓
Controller / Service
```

A future middleware concept may be similar to:

```text
EnsureSubscriptionAllowsOperation
```

---

# 23. Avoid Mid-Transaction Failure

Critical operations such as:

- Sale Checkout
- Purchase Receiving
- Prescription Dispensing

should check subscription access before transaction commit.

Database transactions must continue to protect atomic operations.

---

# 24. Future Platform Administration

The Platform Admin portal should remain separate from the frozen pharmacy sidebar.

Possible future modules:

```text
Platform Dashboard
Organizations
Subscriptions
Plans
Payments
Trials
Expiring Accounts
Suspended Accounts
Platform Users
Monitoring
Support
```

Example Organization detail:

```text
JOCINA Pharmacy

Primary Admin: [Owner]
Branches: 2
Plan: Standard
Subscription: Active
Expires: [Date]

[Extend Subscription]
[Change Plan]
[Suspend]
[Reactivate]
[View Payments]
```

---

# 25. Platform Admin and Customer Data

Platform Administration should focus on:

- Organization lifecycle;
- subscription;
- technical health;
- billing;
- support metadata.

The Platform Admin should not casually operate inside customer Sales, Stock or Prescription records.

If a future support impersonation feature is added, it should be explicit and audited, with a support reason and visible support-session state.

---

# 26. Pharmacy Onboarding

Future onboarding should eventually create:

```text
Organization
Primary Pharmacy Administrator
Main Branch
Default Settings
Trial / Subscription
```

Possible sequence:

```text
Create Organization
      ↓
Create Owner/Admin
      ↓
Create Main Branch
      ↓
Apply Default Settings
      ↓
Assign Trial/Plan
      ↓
Provide Credentials
      ↓
Organization Configures Workspace
```

Do not build public self-service registration until manual onboarding has been proven with real customers.

---

# 27. Tenant Resolution and URLs

During the pilot, Organization context can come from the authenticated User.

No tenant selector is required.

Future options may include subdomains such as:

```text
jocina.example.com
abcpharmacy.example.com
```

but subdomain tenancy is not required during the initial pilot.

A future-safe Organization `slug` may be useful, but URL design should not delay backend integration.

---

# 28. Organization Settings in SaaS

The current centralized System Settings architecture should eventually become Organization-scoped.

Settings such as:

- Pharmacy Name
- Logo
- Slogan
- Receipt Footer
- Expiry Warning Days
- Currency/Timezone

must remain isolated between Organizations.

Recommended customization boundary:

```text
✓ Pharmacy Name
✓ Logo
✓ Slogan
✓ Receipt Footer
✓ Organization contacts
✓ Possibly one restrained brand accent later
```

Avoid initially allowing:

```text
✗ Fully custom navigation
✗ Per-tenant layout redesign
✗ Arbitrary CSS uploads
✗ Arbitrary scripts
```

---

# 29. Tenant-Aware Reports

The current `All Branches` report scope should later mean:

> all Branches inside the authenticated Organization.

It must never mean all Branches across every SaaS customer.

Platform-wide analytics belong only in the Platform Admin portal.

---

# 30. Tenant-Aware Users and Branches

A Pharmacy Administrator must only manage users in their Organization.

Every Branch belongs to exactly one Organization.

A Branch ID supplied by a request must be verified as belonging to the authenticated Organization.

Pharmacists and Cashiers must never be assigned to another Organization's Branch.

---

# 31. Tenant-Aware Inventory

A Batch must never cross Organization ownership.

Conceptually:

```text
Batch.organization_id
=
Medicine.organization_id
=
Branch.organization_id
=
Purchase.organization_id
```

Likewise, where applicable:

```text
Sale.organization_id
=
Branch.organization_id
=
User.organization_id
```

---

# 32. Cross-Tenant Security Testing

Before onboarding external customers, automated tests must intentionally attempt:

- URL ID tampering;
- payload Organization tampering;
- Branch ID tampering;
- User ID tampering;
- direct record lookup leakage;
- report/export leakage;
- receipt leakage;
- file/logo leakage.

Every attempt must fail safely.

---

# 33. Laravel Authorization Strategy

Use backend authorization consistently through mechanisms such as:

- Middleware
- Policies
- Form Requests
- Service-layer validation
- Scoped Eloquent queries

Avoid scattering tenant checks manually through random controllers.

Critical business rules should live in dedicated services, for example conceptually:

```text
PurchaseReceivingService
SalesCheckoutService
PrescriptionDispensingService
InventoryService
OrganizationContextService
SubscriptionAccessService
```

---

# 34. FEFO Must Become a Backend Rule

The frontend currently demonstrates FEFO behavior.

Laravel must become the final source of truth.

Conceptually:

```text
Organization
→ Branch
→ Medicine
→ Saleable Batches
→ Earliest Expiry
→ Allocate
```

Never trust the browser to determine final batch allocation.

---

# 35. Subscription Payments

Do not hardcode one payment provider into the subscription domain.

Use a payment abstraction so the domain understands states such as:

```text
PENDING
SUCCESSFUL
FAILED
REFUNDED
```

For early commercial customers, manual payment confirmation may be useful before automated payment-gateway integration.

Possible initial flow:

```text
Customer Pays
      ↓
Platform Admin Confirms Payment
      ↓
Subscription Extended
```

---

# 36. Notifications and Scheduled Jobs

Future subscription notifications may use:

- in-app banners;
- email;
- other channels later.

Laravel Scheduler may later handle:

- expiry reminders;
- subscription checks;
- notification dispatch;
- maintenance tasks.

However, access enforcement should still calculate current subscription validity from authoritative dates/status rather than relying only on a scheduled task.

---

# 37. Audit Trail

Before commercial release, consider a focused audit trail for high-value events such as:

```text
User Role change
Branch reassignment
Stock adjustment
Purchase receiving
Sale cancellation
Subscription change
Organization suspension
Platform support access
```

Do not attempt to log every click.

---

# 38. Backups and Recovery

Before external customer onboarding:

- automate database backups;
- back up uploaded branding/assets;
- define retention;
- test restoration.

A backup that has never been restored in testing should not be considered proven.

---

# 39. File Storage

During Laravel conversion, organization logos should move from browser persistence into proper Laravel-managed storage.

Store a path/reference rather than large base64 blobs in normal settings.

Uploaded files use Laravel's Storage facade on a configured disk from the start (hosting is Laravel Cloud, whose filesystem is not persistent), so no UI rewrite is needed when the disk changes.

---

# 40. JOCINA Pharmacy Pilot Strategy

JOCINA Pharmacy should be treated as the **founding operational pilot**.

The user's father should use the normal Pharmacy Administrator experience rather than developer-specific tools.

The pilot should validate:

- business workflow;
- usability;
- permissions;
- real pharmacy processes;
- missing features;
- operational friction;
- reporting usefulness;
- commercial value.

The pilot is not the final specification.

Pay special attention to what staff still do using:

```text
Paper
Notebook
Excel
Calculator
WhatsApp
Manual receipt books
```

because those behaviors may reveal important workflow gaps.

---

# 41. Pilot Feedback Classification

Do not implement every request immediately.

Classify feedback as:

```text
BUG
USABILITY ISSUE
MVP GAP
POST-MVP FEATURE
CLIENT-SPECIFIC REQUEST
```

This prevents one pilot customer from turning the product into an unmaintainable custom system.

---

# 42. Pilot-to-Commercial Transition

Recommended sequence:

```text
Pilot Feedback
      ↓
Bug Fixes
      ↓
Workflow Adjustments
      ↓
Operational Stability
      ↓
Tenant Isolation Verification
      ↓
Platform Administration
      ↓
Subscription System
      ↓
Second External Pharmacy
```

The second independent pharmacy is a major milestone because it proves actual multi-tenancy.

---

# 43. Why the Second Pharmacy Matters

A system is not truly proven multi-tenant just because an `organization_id` column exists.

The second Organization must prove:

```text
JOCINA cannot see Pharmacy B
Pharmacy B cannot see JOCINA
```

across:

- Medicines
- Customers
- Suppliers
- Purchases
- Inventory
- Sales
- Receipts
- Prescriptions
- Reports
- Users
- Settings
- Files

---

# 44. Recommended Evolution Stages

## Stage A — Documentation & Backend Preparation

Deliverables:

```text
SAAS_EVOLUTION_PLAN.md
PILOT_EVALUATION_PLAN.md
LARAVEL_BACKEND_INTEGRATION_PLAN.md
```

## Stage B — Laravel Foundation

Implement:

- Blade conversion;
- shared layout;
- authentication;
- roles/policies;
- Organization context;
- Branch context;
- centralized settings/services.

Seed only:

```text
JOCINA Pharmacy
Main Branch
```

Further branches are added later through Branch management, never seeded.

No subscription enforcement yet.

## Stage C — Core Backend Integration

Recommended dependency order:

1. Users / Authentication / Roles
2. Branches
3. Categories
4. Medicines
5. Suppliers
6. Customers
7. Purchases
8. Purchase Receiving
9. Batches
10. Stock Movements
11. Current Stock
12. POS / Sales
13. Receipts
14. Prescriptions
15. Alerts
16. Reports
17. Profile
18. System Settings / Branding

## Stage D — Pilot Hardening

Before live use:

- enter/seed real pharmacy data;
- verify backups;
- verify permissions;
- verify print behavior;
- test Branch workflows;
- train staff;
- establish bug-reporting workflow.

## Stage E — JOCINA Pilot

Use the system in real operations and collect structured feedback.

## Stage F — Pilot Stabilization

Resolve critical bugs, workflow friction, mandatory missing processes, security issues and essential reporting gaps.

## Stage G — Multi-Tenant Enablement

Enable multiple Organizations and strict tenant isolation.

## Stage H — Platform Administration

Build the separate Platform Admin portal.

## Stage I — Subscription Enforcement

Implement trial, active subscription, expiry warnings, grace period, suspension and renewal.

## Stage J — External Customer Onboarding

Onboard the first external pharmacy manually and run full tenant-isolation tests.

## Stage K — Commercial Release

Proceed only after the pilot, second tenant, backups, tenant isolation, subscriptions and support processes are stable.

---

# 45. Future Plan Strategy

Do not finalize pricing tiers before the pilot.

Possible conceptual tiers later:

```text
STARTER
- single Branch
- core Inventory
- Purchases
- POS
- Alerts
- basic Reports

STANDARD
- multiple Branches
- more Staff
- Prescriptions
- broader Reports

PREMIUM
- larger Branch allowance
- advanced analytics
- integrations
- priority support
```

These are placeholders, not approved plans.

Pricing should follow demonstrated business value such as:

- reduction in expiry losses;
- faster stock lookup;
- faster sales reconciliation;
- better supplier traceability;
- better Branch visibility.

---

# 46. Cancellation and Data Retention

Future commercial rules should define:

- when cancellation takes effect;
- access through the paid period;
- data export rights;
- retention period;
- reactivation process.

Do not immediately delete business data after suspension or cancellation.

Keep Organization status separate from Subscription status.

Example:

```text
Organization Status: ACTIVE
Subscription Status: GRACE_PERIOD
```

or:

```text
Organization Status: SUSPENDED
Subscription Status: PAST_DUE
```

---

# 47. Tenant-Aware Constraints and Indexes

Future uniqueness rules may need Organization scope.

Examples may include:

- Branch code;
- Purchase reference;
- Sale reference;
- Receipt reference;
- internal medicine codes.

Database indexes should eventually reflect common scoped queries such as:

```text
organization_id
branch_id
status
created_at
```

and useful combinations such as:

```text
organization_id + branch_id
organization_id + status
organization_id + created_at
```

Actual indexes should follow real query patterns.

---

# 48. User Email and Membership Strategy

Before multi-tenant release, decide whether login emails are globally unique.

For early SaaS simplicity, globally unique login emails are easier.

Do not initially implement one user belonging to many Organizations.

If multi-Organization membership becomes necessary later, introduce it explicitly through a membership model rather than overloading the initial User design.

---

# 49. Inter-Branch Transfers

Inter-Branch stock transfers remain deferred.

When introduced, transfers must occur only between Branches belonging to the same Organization.

Inventory must never transfer directly between unrelated tenants.

---

# 50. Observability and Production Operations

Before public launch add appropriate:

- application logging;
- error monitoring;
- uptime monitoring;
- queue monitoring where used;
- database health monitoring;
- scheduler monitoring.

Never log passwords, tokens or sensitive business/patient/customer data unnecessarily.

---

# 51. Deployment Readiness

Before commercial launch ensure:

- HTTPS;
- secure environment secrets;
- automated backups;
- production caches;
- queue/scheduler setup;
- secure file storage;
- error monitoring;
- update/rollback procedure.

---

# 52. Automated Testing Strategy

Preserve the existing Playwright suite as behavioral acceptance coverage.

During Laravel integration add:

```text
Feature Tests
Unit Tests
Database Tests
Policy Tests
Tenant Isolation Tests
Subscription Tests
```

High-value workflows should have both backend and browser-level tests.

Before the first external tenant, specifically certify:

```text
✓ Organization query isolation
✓ Branch query isolation
✓ User authorization
✓ ID tampering protection
✓ Receipt isolation
✓ Report isolation
✓ File/logo isolation
✓ Export isolation
✓ Subscription enforcement
✓ Suspended-state enforcement
✓ Platform/pharmacy guard separation
```

---

# 53. Migration from Mock Frontend State

The frozen mock-data architecture should guide Laravel behavior, but production must replace:

```text
localStorage
sessionStorage
mock arrays
```

with:

```text
database
authenticated session
Laravel services
policies
database transactions
server-side storage
```

Only genuine presentation state should remain client-side, such as:

- selected filters;
- pagination page;
- modal visibility;
- sidebar collapse state;
- unsaved form state.

---

# 54. Laravel Conversion Principle

Do not redesign the frozen frontend during backend integration.

Recommended approach:

```text
Frozen HTML/CSS/JS
      ↓
Blade Layouts
      ↓
Blade Components / Partials
      ↓
Laravel Data
      ↓
Controllers / Services / Policies
```

Preserve the approved workflows and visual identity.

---

# 55. Minimum Readiness Before the Pilot

The pilot does **not** require:

- public signup;
- subscriptions;
- Platform Admin portal;
- automated billing.

But the backend should ideally already understand:

```text
Organization
Branch
User
Role
Organization ownership
Branch ownership
```

This prevents painful restructuring later.

---

# 56. Minimum Readiness Before External Customers

Before selling to external pharmacies, require:

```text
✓ Stable JOCINA pilot
✓ Tenant isolation
✓ Platform Administration
✓ Subscription lifecycle
✓ Backup/restore
✓ Secure production deployment
✓ Critical-action auditability
✓ Onboarding process
✓ Support process
✓ Regression test suite
```

---

# 57. Explicitly Deferred Features

Unless pilot evidence changes priorities, defer:

- custom tenant domains;
- multi-currency accounting;
- full ERP/accounting;
- payroll;
- staff attendance;
- AI forecasting;
- advanced BI;
- fully custom tenant themes;
- multi-Organization User membership;
- enterprise SSO;
- complex automatic invoicing;
- custom code per tenant.

---

# 58. Architectural Non-Negotiables

The following should be treated as long-term design rules:

1. Platform Administrator is separate from Pharmacy Administrator.
2. Subscription belongs to Organization.
3. Branch belongs to Organization.
4. Operational stock belongs to a Branch.
5. Shared master data is shared only inside one Organization.
6. FEFO never crosses Branch boundaries.
7. Tenant isolation is enforced on the backend.
8. `All Branches` is a report/filter scope, never a Branch record.
9. Subscription enforcement is server-side.
10. Suspension does not destroy customer data.
11. Historical transaction ownership remains immutable.
12. User Branch reassignment does not rewrite transaction history.
13. Branding/settings belong to the Organization.
14. Branch identity remains Branch-specific.
15. Pilot learning comes before final pricing and packaging.

---

# 59. Immediate Next Steps

Now that the frontend is frozen:

## Step 1 — Complete this document

```text
SAAS_EVOLUTION_PLAN.md
```

## Step 2 — Create

```text
PILOT_EVALUATION_PLAN.md
```

## Step 3 — Create

```text
LARAVEL_BACKEND_INTEGRATION_PLAN.md
```

## Step 4 — Begin Laravel integration

Use SaaS-ready single-organization mode.

## Step 5 — Prepare and run the JOCINA Pharmacy pilot

## Step 6 — Stabilize from real-world feedback

## Step 7 — Enable full multi-tenancy

## Step 8 — Build Platform Administration

## Step 9 — Implement subscriptions and billing

## Step 10 — Onboard the first external pharmacy

---

# 60. Final Target

The intended final structure is:

```text
BaCorn Tech Pharmacy SaaS Platform
│
├── Platform Administrator
│
├── JOCINA Pharmacy
│   ├── Pharmacy Administrator
│   ├── Main Branch
│   └── Second Branch (added later through Branch management)
│
├── Pharmacy B
│   ├── Pharmacy Administrator
│   └── Branches
│
└── Pharmacy C
    ├── Pharmacy Administrator
    └── Branches
```

Each Organization remains safely isolated while sharing one maintainable SaaS application.

---

# 61. Final Decision Summary

The recommended strategy is:

> **Do not rebuild the Pharmacy Management System as a separate application for every client.**

Instead:

1. preserve the frozen multi-branch architecture;
2. introduce the Organization ownership boundary during Laravel backend design;
3. run JOCINA Pharmacy as the first internal pilot;
4. use real operational feedback to stabilize the product;
5. activate full multi-tenancy after the pilot;
6. introduce a separate Platform Administrator;
7. introduce Organization-level subscriptions;
8. use a grace-period/restricted-access model rather than abrupt destructive lockout;
9. validate tenant isolation with a second independent pharmacy;
10. scale commercial onboarding only after those foundations are proven.

This approach minimizes rework while keeping immediate development focused on producing a reliable working pharmacy system first.

---

**END OF SAAS_EVOLUTION_PLAN.md**
