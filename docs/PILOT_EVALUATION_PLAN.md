# PILOT_EVALUATION_PLAN.md

**Project:** JOCINA Pharmacy Management System  
**Product Owner / Developer:** BaCorn Tech  
**Document Type:** Pilot Evaluation & Real-World Validation Plan  
**Pilot Organization:** JOCINA Pharmacy  
**Current Product Stage:** Frontend UI/UX frozen after Phase 18; Laravel backend implementation in progress (Phase L0 complete)\
**Pilot Model:** Internal / Founding Pilot  
**Primary Goal:** Validate the system in real pharmacy operations before commercial SaaS rollout

---

# 1. Purpose of This Document

This document defines how the JOCINA Pharmacy Management System should be evaluated during its first real-world pilot.

The pilot is not intended to prove that the software is perfect.

It is intended to discover:

- whether the workflows match real pharmacy operations;
- whether the system saves time;
- whether users understand the interface;
- whether the permissions are practical;
- whether stock, batch and expiry handling are reliable;
- whether the reports provide useful management information;
- whether important workflows are still being performed outside the system;
- whether the product is stable enough for another pharmacy;
- what must be fixed before SaaS commercialization.

The pilot should produce structured evidence rather than only informal comments such as:

> "The system is good."

The desired output is a clear answer to:

> **Is JOCINA Pharmacy Management System ready to become a product that can safely be introduced to another pharmacy?**

---

# 2. Pilot Philosophy

JOCINA Pharmacy should be treated as the:

> **Founding Pilot Organization**

The pharmacy owner and staff are not merely software testers.

They are real-world operational users whose experience should influence:

- workflow refinement;
- role permissions;
- reports;
- usability;
- alerts;
- branch operations;
- training requirements;
- future pricing;
- commercial readiness.

The pilot should therefore evaluate both:

```text
TECHNICAL CORRECTNESS
        +
BUSINESS PRACTICALITY
```

A technically correct workflow may still be unsuitable for daily pharmacy use.

---

# 3. What the Pilot Is NOT

The pilot is NOT intended to:

- implement full multi-tenant SaaS;
- test subscription enforcement;
- test Platform Administrator billing controls;
- finalize commercial pricing;
- build every feature requested by staff;
- redesign the entire product during live use;
- replace controlled bug tracking with verbal requests;
- treat every suggestion as an MVP requirement.

Future SaaS controls remain documented separately in:

```text
docs/SAAS_EVOLUTION_PLAN.md
```

---

# 4. Pilot Objectives

The pilot should answer the following major questions.

## 4.1 Workflow Fit

Do the implemented workflows match how a real pharmacy operates?

## 4.2 Usability

Can pharmacy staff perform normal tasks without developer assistance?

## 4.3 Accuracy

Do stock, sales, purchases, receipts, alerts and reports reconcile correctly?

## 4.4 Speed

Can common tasks be completed fast enough during normal and busy periods?

## 4.5 Role Suitability

Are Administrator, Pharmacist and Cashier permissions practical?

## 4.6 Branch Suitability

Does the multi-branch model correctly support Main Branch and a Second Branch (added later through Branch management) without data mixing?

## 4.7 Management Value

Do the Dashboard, Reports, Alerts and Branch views give the pharmacy owner useful information?

## 4.8 Commercial Readiness

Would another independent pharmacy be able to use the system with reasonable onboarding and support?

---

# 5. Pilot Participants

The pilot should involve representative users.

Recommended participants:

```text
Pharmacy Owner / Administrator
        ↓
Pharmacist(s)
        ↓
Cashier(s)
        ↓
Developer / Product Owner
```

## 5.1 Pharmacy Owner

Primary responsibilities during the pilot:

- evaluate management usefulness;
- evaluate reports;
- review Branch visibility;
- review stock controls;
- review expiry/low-stock alerts;
- evaluate staff permissions;
- identify missing business workflows;
- provide commercial/business feedback.

## 5.2 Pharmacist

Primary responsibilities:

- evaluate medicine/batch information;
- evaluate prescription workflow;
- evaluate dispensing;
- evaluate expiry visibility;
- evaluate stock availability;
- evaluate purchasing/receiving visibility where permitted.

## 5.3 Cashier

Primary responsibilities:

- evaluate POS speed;
- evaluate product lookup;
- evaluate payment workflow;
- evaluate customer handling;
- evaluate receipts;
- identify steps that slow down sales.

## 5.4 Developer / Product Owner

Responsibilities:

- observe without unnecessarily guiding;
- record issues;
- classify feedback;
- reproduce bugs;
- track fixes;
- avoid changing production data directly unless necessary;
- compare user behavior against intended workflow;
- maintain backups;
- determine release readiness.

---

# 6. Recommended Pilot Duration

A useful initial pilot should run long enough to experience real operational variation.

Recommended structure:

```text
Preparation & Training
2–3 days

Controlled Trial
3–5 days

Operational Pilot
2–4 weeks

Evaluation & Stabilization
1 week
```

A longer period may be used if transaction volume is low.

Do not judge the product after only one day of use.

---

# 7. Pilot Stages

## Stage 1 — Preparation

Before users begin:

- deploy a stable pilot build;
- create pilot accounts;
- configure JOCINA Pharmacy branding;
- configure Main Branch and, if the pilot needs one, a Second Branch (added later through Branch management);
- enter or import approved starting data;
- verify backup procedure;
- confirm printer/receipt workflow;
- confirm network/device access;
- confirm browser compatibility;
- ensure test/development records are removed or clearly identified.

---

## Stage 2 — Training

Train each user only on their own role.

### Administrator Training

Cover:

- Dashboard
- Branches
- Users & Staff
- Medicines
- Suppliers
- Purchases
- Inventory
- Reports
- Alerts
- System Settings

### Pharmacist Training

Cover only approved Pharmacist modules.

### Cashier Training

Focus heavily on:

- POS
- customers
- sales
- receipt generation
- relevant stock visibility

Do not overwhelm Cashiers with administrative functionality.

---

## Stage 3 — Controlled Transactions

Before fully relying on the pilot system, perform controlled scenarios.

Examples:

```text
Purchase → Receive → Batch → Stock
Sale → FEFO → Receipt
Prescription → Dispense → Sale → Receipt
Low Stock Alert
Expiry Alert
Branch-specific Sale
Branch-specific Purchase
```

Compare expected results manually.

---

## Stage 4 — Parallel Validation

For a short period, continue an existing trusted record method where practical.

Examples:

- existing receipt records;
- current notebook;
- existing stock sheet;
- existing sales summary.

This should be temporary.

The purpose is to compare system output against trusted real-world records while confidence is still being established.

Avoid maintaining permanent duplicate systems after the pilot stabilizes.

---

## Stage 5 — Normal Operational Use

Allow staff to use the system during genuine daily operations.

The developer should observe:

- confusion;
- repeated clicks;
- workarounds;
- slow steps;
- frequent corrections;
- features users avoid;
- requests users repeatedly make.

---

## Stage 6 — Evaluation

At the end of the pilot:

- review metrics;
- review bugs;
- review workflow issues;
- review feature requests;
- review user satisfaction;
- determine whether external onboarding is safe.

---

# 8. Pilot Environment Rules

The pilot should use a stable environment.

Do NOT:

- develop experimental features directly in the live pilot;
- manually alter database records without documenting why;
- continuously reset real operational data;
- expose debugging tools to staff;
- mix demo/test transactions with real records without clear separation.

Maintain separate environments where possible:

```text
Development
Testing/Staging
Pilot/Production
```

Even if infrastructure is initially simple, keep the conceptual separation.

---

# 9. Subscription Policy During Pilot

The JOCINA pilot should NOT be interrupted by commercial subscription enforcement.

Recommended:

```text
Account Type:
INTERNAL / FOUNDING PILOT

Subscription Enforcement:
DISABLED

Operational Status:
ACTIVE
```

The purpose of the pilot is product validation.

Subscription lifecycle testing should occur later after the pharmacy application is stable.

---

# 10. Data Preparation Before Pilot

Before launch, verify the quality of starting data.

Review:

- Medicine Categories
- Medicines
- selling prices
- reorder levels
- Suppliers
- Customers where applicable
- Users
- Branch assignments
- opening stock
- Batches
- expiry dates
- Branch details
- organization settings

Garbage starting data will produce misleading pilot results.

---

# 11. Opening Stock Strategy

Initial stock must follow the approved inventory architecture.

Do NOT directly type arbitrary current-stock totals into a free-edit field.

Opening stock should use the approved controlled process, such as:

```text
ADJUSTMENT_IN
Reason:
Opening Stock
```

or the final Laravel equivalent.

Opening stock should preserve:

- Branch;
- Medicine;
- Batch;
- quantity;
- expiry where applicable;
- acquisition cost where required.

---

# 12. Critical Pilot Workflows

The following workflows should be deliberately evaluated.

---

# 13. Medicine Management Evaluation

Test:

- creating a Medicine;
- editing Medicine details;
- changing selling price;
- changing reorder level;
- searching;
- filtering;
- viewing stock by Branch.

Evaluate:

- Are the current Medicine fields sufficient?
- Are any fields unnecessary?
- Is anything needed frequently but missing?
- Can staff find medicines quickly?

Important:

Changing current selling price must not rewrite historical Sales.

---

# 14. Categories Evaluation

Evaluate:

- whether categories match actual pharmacy organization;
- whether users understand category names;
- whether category filtering is useful.

Avoid adding overly complex medicine classification unless genuinely required.

---

# 15. Supplier Evaluation

Test:

- supplier creation;
- editing;
- finding supplier;
- using supplier in a Purchase.

Ask:

- Is enough supplier information captured?
- What supplier information is routinely referenced?
- Does staff still need a separate supplier notebook?

---

# 16. Purchase Workflow Evaluation

Observe the complete workflow:

```text
Supplier
→ Purchase
→ Purchase Items
→ Receive
→ Batch
→ Stock Movement
→ Current Stock
```

Ask:

- Does this match actual supplier deliveries?
- Are partial deliveries common?
- Are multiple batches for one item common?
- Is invoice/reference capture sufficient?
- Is receiving too slow?
- Is there information normally written on supplier invoices that the system lacks?

---

# 17. Multi-Batch Receiving Evaluation

Pay special attention when one Medicine arrives in:

- multiple batch numbers;
- different expiry dates;
- different quantities.

Verify that staff understand why separate physical Batches matter.

Record if the workflow is:

```text
CLEAR
ACCEPTABLE
CONFUSING
TOO SLOW
```

---

# 18. Current Stock Evaluation

Ask users to answer real questions such as:

> How many units of Medicine X are saleable at Main Branch?

> How much is available at the Second Branch?

> What expires first?

Observe whether the system provides the answer quickly.

---

# 19. Stock Movement Evaluation

Evaluate whether the ledger makes it possible to explain:

- why stock increased;
- why stock decreased;
- which Purchase created stock;
- which Sale reduced stock;
- which adjustment changed stock.

The owner should be able to trace unusual stock changes.

---

# 20. POS / Sales Evaluation

This is one of the most important pilot areas.

Measure:

- time to find a Medicine;
- time to add items;
- time to complete Sale;
- time to receive payment;
- time to generate Receipt.

Observe during busy periods if possible.

Ask Cashiers:

- Are there too many clicks?
- Is searching fast enough?
- Is quantity editing easy?
- Is payment entry clear?
- Is change calculation clear?
- Are errors easy to correct before checkout?

---

# 21. FEFO Evaluation

Confirm with the pharmacy owner/pharmacist whether FEFO behavior matches desired practice.

Verify that:

```text
First Expiry
→ First Out
```

is operationally acceptable.

Record exceptional situations where staff may need additional control later.

Do NOT immediately add manual batch selection unless real workflow evidence justifies it.

---

# 22. Cross-Branch Stock Evaluation

Test realistic questions:

> Main Branch is out of Medicine X. The Second Branch has 50. What does the system show?

The system should correctly communicate Branch stock without silently borrowing inventory.

Ask whether staff need a future:

```text
Inter-Branch Stock Transfer
```

feature.

This remains post-MVP unless pilot evidence makes it essential.

---

# 23. Receipt Evaluation

Review with the pharmacy owner:

- Organization logo
- Pharmacy name
- Branch identity
- Receipt reference
- Sale reference
- Date/time
- Customer
- items
- totals
- payment information
- Receipt footer
- print size/readability

Ask:

- Is anything legally/business-operationally required but missing?
- Is the receipt too long?
- Is the branding appropriate?

---

# 24. Prescription Evaluation

Observe:

```text
Prescription creation
→ Prescription items
→ Dispensing
→ Sales pipeline
→ FEFO
→ Receipt
```

Ask pharmacists:

- Does this match normal dispensing?
- Is prescription information sufficient?
- Are important fields missing?
- Are unnecessary fields slowing work?
- Is duplicate dispensing protection useful?

Avoid expanding into a full clinical/EMR system unless clearly justified.

---

# 25. Customer Evaluation

Test:

- adding Customer;
- searching Customer;
- assigning Sale;
- Walk-in Customer;
- viewing history.

Ask:

- How often are Customers recorded?
- What information is genuinely useful?
- Should Customer entry remain optional for normal walk-in Sales?

---

# 26. Low Stock Evaluation

Ask:

- Is `reorder_level` practical?
- Is it easy to decide what must be restocked?
- Does the alert arrive early enough?
- Are too many Medicines showing as Low Stock?

The owner may identify better reorder-level practices during pilot use.

---

# 27. Expiry Alert Evaluation

Test the configurable warning period.

Example:

```text
30 days
60 days
90 days
```

Ask the owner:

- How early do you normally want to know?
- Does the threshold differ in practice?
- Is one organization-wide threshold sufficient for MVP?
- What action is normally taken after an expiry warning?

Track whether expiry alerts reduce late discovery of expiring medicines.

---

# 28. Dashboard Evaluation

Ask the owner to use the Dashboard without explanation.

Observe:

- which cards are understood immediately;
- which metrics are ignored;
- which metrics prompt useful action;
- whether Branch switching makes sense;
- whether recent activity is useful.

Ask:

> If you could see only five things when opening the system, which five would matter most?

This can strongly influence future commercial dashboard design.

---

# 29. Reports Evaluation

Ask the pharmacy owner to perform real management tasks using Reports.

Examples:

- today's sales;
- sales over a selected period;
- Branch sales;
- Purchase activity;
- current inventory;
- low-stock list;
- expiry list;
- Branch comparison where approved.

Record:

```text
USED FREQUENTLY
USED OCCASIONALLY
NOT USEFUL
MISSING
```

Do not retain Reports merely because they look impressive.

---

# 30. Branch Management Evaluation

Test:

- Main Branch;
- Second Branch (added later through Branch management);
- branch-specific operational data;
- Administrator Branch switching;
- staff Branch assignment.

Ask:

- Does each physical pharmacy outlet require any additional Branch-specific information?
- How often do staff move between Branches?
- Who should be allowed to reassign staff?
- Is Branch comparison important?

---

# 31. Users & Staff Evaluation

Ask the owner whether current roles are realistic:

```text
Administrator
Pharmacist
Cashier
```

Evaluate:

- are Cashier permissions too broad?
- too restrictive?
- can Pharmacists perform everything needed?
- does the owner need any delegated management role later?

Do NOT add new roles immediately from casual suggestions.

Collect evidence first.

---

# 32. Profile & Password Evaluation

Verify staff can:

- understand Profile;
- update approved information;
- change password;
- recover from common mistakes.

Password reset/recovery should be evaluated separately during backend/security implementation.

---

# 33. System Settings Evaluation

Ask the pharmacy owner to configure:

- pharmacy identity;
- logo;
- slogan;
- receipt footer;
- expiry warning days.

Evaluate whether these settings are sufficient for real organization setup.

---

# 34. Branding Evaluation

Evaluate branding on:

- Login
- Sidebar
- Receipt
- Reports
- Browser tab

Ask:

- Does the product feel like the pharmacy's own workspace?
- Is customization sufficient?
- Is anything excessive?

Do not introduce full custom themes during the pilot.

---

# 35. What Users Do Outside the System

This is one of the most important observations.

Record every time staff leave the system to use:

```text
Notebook
Paper
Calculator
Excel
WhatsApp
Phone call
Separate receipt book
Supplier ledger
Other software
```

For each occurrence record:

```text
What were they trying to accomplish?
Why couldn't the system do it?
How often does it happen?
Is it essential?
Is it a workflow problem or a missing feature?
```

This is often the best source of genuine product requirements.

---

# 36. Pilot Metrics

Collect a small number of meaningful measurements.

Avoid excessive data collection.

Recommended metrics include:

---

## 36.1 Sale Completion Time

Measure approximate time from:

```text
Start POS
→ Receipt complete
```

Track several normal transactions.

---

## 36.2 Purchase Receiving Time

Measure:

```text
Open Purchase
→ Received stock visible
```

especially for multi-batch deliveries.

---

## 36.3 Stock Lookup Time

Measure how long it takes staff to answer:

> Is Medicine X available at this Branch?

---

## 36.4 Daily Sales Summary Time

Compare:

before system
vs
with system.

---

## 36.5 Low Stock Identification Time

Compare manual approach against system alerts.

---

## 36.6 Expiry Identification

Track whether the system identifies expiring stock earlier than existing practices.

---

## 36.7 Error Rate

Record mistakes such as:

- wrong quantity;
- wrong Medicine;
- incorrect Branch;
- duplicate Sale;
- duplicate receiving;
- wrong Customer;
- incorrect payment amount.

---

## 36.8 Support Dependency

Track how often staff must call the developer for help.

Commercial readiness requires this number to fall over time.

---

# 37. Baseline Measurements

Where practical, record how work is currently performed before the pilot.

Example template:

```text
TASK:
Daily Sales Summary

Current Method:
Notebook + calculator

Typical Time:
________

Frequent Problems:
________
```

Then compare after the pilot.

---

# 38. Pilot Observation Log

Use a structured log.

Recommended format:

| Date | Branch | User Role | Workflow | Observation | Category | Severity | Status |
|---|---|---|---|---|---|---|---|

Example categories:

```text
BUG
USABILITY
WORKFLOW
MVP GAP
FEATURE REQUEST
TRAINING
DATA ISSUE
```

---

# 39. Feedback Classification

Every reported issue should be classified.

## 39.1 BUG

The software behaves differently from the approved intended behavior.

Example:

> Sale completes but stock does not reduce.

---

## 39.2 USABILITY ISSUE

Function works but is difficult/confusing.

Example:

> Cashier cannot easily find the Complete Sale button.

---

## 39.3 WORKFLOW ISSUE

The implemented process does not fit real pharmacy operation.

Example:

> Receiving requires information that staff do not know at that stage.

---

## 39.4 MVP GAP

A required real-world operation is missing and prevents effective use.

---

## 39.5 POST-MVP FEATURE

Useful but not required for safe initial operation.

---

## 39.6 CLIENT-SPECIFIC REQUEST

A request unique to one pharmacy that may not belong in the general SaaS product.

---

## 39.7 TRAINING ISSUE

The feature is correct, but the user does not yet understand it.

Training issues should not automatically cause software redesign.

---

## 39.8 DATA ISSUE

The workflow appears wrong because setup/master data is incorrect.

Example:

incorrect reorder level.

---

# 40. Severity Levels

Use simple severity levels.

## CRITICAL

System cannot safely continue normal operation.

Examples:

- stock corruption;
- Sale recorded incorrectly;
- wrong Branch transaction;
- unauthorized access;
- data loss;
- duplicate financial transaction.

Target:

Immediate investigation.

---

## HIGH

Major workflow is blocked or seriously incorrect.

Examples:

- Purchase cannot be received;
- Receipt cannot print;
- Pharmacist cannot dispense.

---

## MEDIUM

Workflow works but has a significant inconvenience or workaround.

---

## LOW

Minor visual/usability issue that does not block work.

---

# 41. Feature Request Discipline

Do NOT immediately implement every feature request.

For every request ask:

1. Who needs it?
2. How often?
3. What problem does it solve?
4. Is there an existing workaround?
5. Does it benefit other pharmacies?
6. Is it required for safe operation?
7. Does it increase complexity?
8. Does it belong in MVP or post-MVP?

---

# 42. Feedback Priority Matrix

A useful prioritization model:

```text
HIGH VALUE + HIGH FREQUENCY
→ Strong candidate

HIGH VALUE + LOW FREQUENCY
→ Evaluate carefully

LOW VALUE + HIGH COMPLEXITY
→ Defer

CLIENT-SPECIFIC + HIGH COMPLEXITY
→ Usually avoid in core product
```

---

# 43. Daily Pilot Review

During the first week, conduct a short daily review.

Recommended questions:

- What worked well today?
- What slowed you down?
- What confused you?
- Did you use paper/Excel/WhatsApp for anything?
- Was any information incorrect?
- Did any transaction fail?
- Was anything difficult to find?
- What would you change first?

Keep this discussion approximately 10–15 minutes where possible.

---

# 44. Weekly Owner Review

Conduct a deeper review with the pharmacy owner.

Discuss:

- sales visibility;
- stock visibility;
- expiry awareness;
- low-stock alerts;
- purchases;
- supplier tracking;
- branch visibility;
- staff control;
- reports;
- time saved;
- operational concerns.

---

# 45. User Feedback Form

A simple scoring form may use:

```text
1 = Very Poor
2 = Poor
3 = Acceptable
4 = Good
5 = Excellent
```

Evaluate:

- Ease of Use
- Speed
- Navigation
- Reliability
- Stock Visibility
- Sales Workflow
- Receipt Workflow
- Reporting
- Branch Visibility
- Overall Usefulness

Scores should support discussion, not replace it.

---

# 46. Pharmacy Owner Interview Questions

At pilot midpoint/end, ask:

1. Which feature has been most useful?
2. Which feature has saved the most time?
3. Which workflow is still difficult?
4. What important information is missing?
5. Which Reports do you actually use?
6. Do you trust the stock figures?
7. Do you trust the sales figures?
8. Are expiry alerts useful?
9. Are low-stock alerts useful?
10. Are staff permissions appropriate?
11. Is multi-branch visibility useful?
12. What would stop you from using this permanently?
13. What would make you recommend it to another pharmacy owner?
14. If this were a paid service, which features would justify the cost?
15. Which features would you never pay extra for?

---

# 47. Pharmacist Interview Questions

Ask:

- Is medicine information sufficient?
- Is batch information understandable?
- Does FEFO make sense?
- Does prescription dispensing fit practice?
- Are expiry alerts useful?
- Is stock visibility accurate?
- Which workflow feels too slow?
- What important pharmacy-specific information is missing?
- What does the system make easier than before?

---

# 48. Cashier Interview Questions

Ask:

- Can you find Medicines quickly?
- Is POS fast enough?
- Is quantity entry easy?
- Is payment entry clear?
- Is change calculation clear?
- Is receipt printing easy?
- What causes delays?
- What errors do you commonly make?
- What would make checkout faster?

---

# 49. Trust Evaluation

A pharmacy will not rely on software it does not trust.

Explicitly ask users whether they trust:

- current stock;
- sale totals;
- Purchase records;
- Batch information;
- expiry information;
- Reports;
- Branch information.

When trust is low, identify the specific reason.

---

# 50. Data Reconciliation During Pilot

Regularly reconcile sample records.

Examples:

```text
Physical Stock
vs
manual count

Sales Report
vs
Receipts

Purchase
vs
Supplier invoice

Receipt
vs
Sale

Low Stock Report
vs
Current Stock

Expiry Report
vs
Batch expiry dates
```

Do not wait until pilot end to discover data drift.

---

# 51. Physical Stock Spot Checks

Select a small sample of Medicines regularly.

Compare:

```text
System Physical Stock
vs
Actual Shelf/Store Stock
```

Record discrepancies.

A discrepancy does not automatically mean a software bug.

Possible causes include:

- opening stock error;
- unrecorded Sale;
- theft/loss;
- manual stock removal;
- incorrect receiving;
- incorrect adjustment;
- software defect.

Classify the cause.

---

# 52. Branch Reconciliation

Perform spot checks separately for:

```text
Main Branch
Second Branch (added later through Branch management)
```

Never reconcile only organization-wide totals.

The system is designed around branch-level operational stock.

---

# 53. Pilot Incident Procedure

When a serious issue occurs:

1. Stop the affected workflow if continuing may corrupt data.
2. Record the time.
3. Record Branch.
4. Record User.
5. Record transaction/reference.
6. Capture screenshot if useful.
7. Preserve logs.
8. Reproduce in test environment if possible.
9. Fix outside production where practical.
10. Retest.
11. document resolution.

---

# 54. Critical Data Recovery Rule

Do NOT solve unexplained problems by simply editing database rows until totals look right.

First determine:

- what happened;
- which transaction caused it;
- which rule failed;
- whether other records may be affected.

Corrections should be auditable.

---

# 55. Pilot Change Management

Avoid frequent uncontrolled releases.

Prefer a simple release rhythm.

Example:

```text
Critical Fix
→ immediate controlled deployment

Normal Fixes
→ grouped release

New Features
→ review before introduction
```

Always backup before meaningful database migrations during pilot.

---

# 56. Pilot Versioning

Use simple versions.

Example:

```text
Pilot v0.9
Pilot v0.9.1
Pilot v0.9.2
Pilot v1.0 Candidate
```

Record major fixes per version.

---

# 57. Pilot Change Log

Maintain:

```text
CHANGELOG.md
```

or equivalent.

Record:

- date;
- version;
- fixes;
- workflow changes;
- important known issues.

This will help distinguish product behavior across the pilot period.

---

# 58. Training Issues vs Software Issues

Before changing UI, determine whether the problem is:

```text
User was never trained
```

or:

```text
UI is genuinely confusing
```

If multiple trained users independently struggle with the same step, it is likely a usability issue.

---

# 59. Commercial Value Signals

Pay attention when users say things such as:

> "This saves us time."

> "We used to calculate this manually."

> "This helps us see stock at the other Branch."

> "Now we know what is expiring early."

These statements indicate product value.

Record them.

They may influence:

- future marketing;
- pricing;
- product positioning.

---

# 60. Commercial Concern Signals

Record concerns such as:

> "We cannot operate without feature X."

> "The staff find this too slow."

> "The report is not useful."

> "We cannot trust the stock."

> "Internet downtime would stop us."

These must be investigated before external sale.

---

# 61. Internet / Infrastructure Evaluation

Because the product is intended for real Ugandan pharmacies, observe infrastructure realities.

Record:

- internet reliability;
- device quality;
- printer reliability;
- browser compatibility;
- network latency;
- power disruptions.

Do not build a full offline architecture immediately.

First collect actual evidence from the pilot.

---

# 62. Device Evaluation

Record devices used:

- desktop;
- laptop;
- tablet;
- phone where relevant.

The frozen responsive design should be validated in actual operational hardware, not only automated viewport tests.

---

# 63. Printer Evaluation

Verify actual receipt printing.

Record:

- printer model;
- paper size;
- readability;
- logo appearance;
- margins;
- speed;
- browser print behavior.

Automated Playwright print tests do not replace physical printer validation.

---

# 64. Browser Evaluation

Use a supported modern browser consistently during the pilot.

Record any browser-specific issue.

Avoid supporting obsolete browsers unless a real customer need exists.

---

# 65. Security Evaluation

During pilot, confirm:

- staff do not share passwords unnecessarily;
- Cashiers cannot access Admin functions;
- Pharmacists cannot access unauthorized settings;
- inactive users cannot log in;
- Branch access remains correct;
- logout works;
- user reassignment works.

Security problems are commercial blockers.

---

# 66. Backup Evaluation

Before relying on the system:

- create backup;
- verify backup exists;
- perform a restoration test in a safe environment.

Do not assume backups work merely because files are being generated.

---

# 67. Pilot Support Channel

Use one clear support channel.

Examples:

```text
Dedicated WhatsApp conversation
Issue form
Shared issue document
GitHub Issues for developer-side tracking
```

Avoid feedback scattered across many unrelated conversations.

---

# 68. Feedback Recording Rule

When a user reports:

> "It doesn't work."

Record:

```text
Who?
Which role?
Which Branch?
What page?
What action?
Expected result?
Actual result?
What time?
Can it be reproduced?
```

This dramatically improves debugging quality.

---

# 69. Pilot Issue Register

Recommended fields:

```text
Issue ID
Date
Reporter
Role
Branch
Module
Description
Category
Severity
Reproduction Steps
Status
Resolution
Version Fixed
```

---

# 70. Issue Statuses

Use:

```text
NEW
CONFIRMED
IN PROGRESS
FIXED
RETEST
CLOSED
DEFERRED
NOT A BUG
```

---

# 71. Feature Request Register

Keep feature requests separate from bugs.

Suggested fields:

```text
Request
Requested By
Role
Frequency
Business Value
MVP Required?
Complexity
Decision
Target Version
```

---

# 72. Known-Issue Transparency

During the pilot, keep a known-issues list.

If a non-critical issue remains:

tell users the workaround.

Do not let staff repeatedly rediscover the same defect.

---

# 73. Pilot Success Criteria

The pilot should not be considered successful merely because the software runs.

Recommended success conditions:

```text
✓ No unresolved critical data-integrity bugs
✓ No unresolved tenant/Branch isolation issue
✓ No unauthorized role-access issue
✓ Core purchase workflow works
✓ Core stock workflow works
✓ Core sale workflow works
✓ Receipt workflow works
✓ Prescription workflow works where used
✓ Reports reconcile with transactions
✓ Stock spot checks are explainable
✓ Staff can perform normal tasks without continuous developer help
✓ Owner finds management information useful
✓ Backups/restoration are proven
✓ System is stable across normal business days
```

---

# 74. Suggested Quantitative Readiness Targets

These are guidance, not absolute contractual thresholds.

Before an external customer:

```text
Critical Open Bugs:
0

High-Severity Open Bugs:
Preferably 0

Unexplained Stock Reconciliation Errors:
0

Unauthorized Access Findings:
0

Duplicate Financial Transactions:
0

Cross-Branch Leakage Findings:
0
```

Usability issues may remain if they have safe workarounds and a documented improvement plan.

---

# 75. Pilot Go / No-Go Decision

At pilot completion, choose one result.

## GO

Ready to prepare for an external pharmacy.

Conditions:

- critical workflows stable;
- no critical security/data-integrity issues;
- owner confidence acceptable;
- training manageable;
- backups proven;
- key reports accurate.

---

## GO WITH CONDITIONS

Product can continue toward commercialization but named issues must be resolved first.

Example:

```text
Ready after:
- Receipt printer improvement
- Purchase UX simplification
- Report X correction
```

---

## EXTEND PILOT

More real-world usage is required before a decision.

---

## NO-GO

A major workflow or data-integrity issue makes external onboarding unsafe.

---

# 76. External Customer Readiness Review

Before onboarding Pharmacy #2, confirm:

- JOCINA pilot is stable;
- tenant isolation architecture is implemented;
- Organization scoping exists;
- Platform Administration required for onboarding exists;
- support process exists;
- deployment process is repeatable;
- backup/restore works;
- onboarding checklist exists.

---

# 77. Why Pharmacy #2 Is Important

The second pharmacy proves the product is reusable.

It must validate:

```text
JOCINA Pharmacy
        ≠
Pharmacy #2
```

No data may leak between them.

This is the transition from:

```text
custom pharmacy application
```

to:

```text
real SaaS product
```

---

# 78. Pricing Feedback During Pilot

Do NOT ask only:

> "How much would you pay?"

Instead ask:

- Which features provide the most value?
- Which problems cost the pharmacy time or money today?
- Which system benefits are measurable?
- Would multi-branch visibility justify a higher plan?
- Would expiry-loss reduction justify subscription cost?
- Which features should be standard?
- Which features could reasonably belong to a higher plan?

Use value evidence later when setting UGX pricing.

---

# 79. Pilot Evidence for Future Sales

Keep anonymized evidence such as:

```text
Time saved
Reduced manual reconciliation
Faster stock lookup
Earlier expiry identification
Improved Branch visibility
Reduced duplicate/manual records
```

This can later support product demonstrations and sales discussions.

Do not publish private pharmacy data without permission.

---

# 80. Pilot Retrospective

After the pilot, conduct one final retrospective.

Discuss:

## What worked?

## What did not?

## What surprised us?

## What was missing?

## What was unnecessary?

## What should change before Pharmacy #2?

## What belongs after commercial launch?

---

# 81. Final Pilot Deliverables

At pilot completion, produce:

```text
PILOT_SUMMARY.md
PILOT_ISSUES.md
PILOT_FEATURE_REQUESTS.md
COMMERCIAL_READINESS_REVIEW.md
```

These can be lightweight documents.

The purpose is to preserve lessons before the SaaS expansion phase.

---

# 82. Recommended Pilot Checklist

Before Pilot:

```text
[ ] Stable Laravel build
[ ] JOCINA organization configured
[ ] Main Branch configured
[ ] Second Branch (added later through Branch management) configured
[ ] Users created
[ ] Roles verified
[ ] Opening stock entered
[ ] Settings configured
[ ] Branding configured
[ ] Receipt verified
[ ] Printer verified
[ ] Backups configured
[ ] Restore test completed
[ ] Staff trained
```

During Pilot:

```text
[ ] Daily issues logged
[ ] Critical transactions reconciled
[ ] Stock spot checks performed
[ ] Owner feedback recorded
[ ] Pharmacist feedback recorded
[ ] Cashier feedback recorded
[ ] External tools/workarounds observed
[ ] Performance problems recorded
[ ] Branch behavior verified
```

Before Pilot Sign-Off:

```text
[ ] Critical bugs = 0
[ ] Security blockers = 0
[ ] Cross-Branch leakage = 0
[ ] Unexplained stock errors = 0
[ ] Sales reconcile
[ ] Purchases reconcile
[ ] Receipts reconcile
[ ] Reports reconcile
[ ] Backups tested
[ ] Owner review completed
[ ] Commercial readiness decision recorded
```

---

# 83. Recommended Daily Observation Template

```text
DATE:

BRANCH:

USER / ROLE:

WORKFLOW OBSERVED:

WHAT WORKED:

WHAT WAS DIFFICULT:

ERRORS:

WORKAROUNDS USED:

TOOLS USED OUTSIDE THE SYSTEM:

USER COMMENT:

CATEGORY:
BUG / USABILITY / WORKFLOW / MVP GAP / FEATURE REQUEST / TRAINING / DATA

SEVERITY:
CRITICAL / HIGH / MEDIUM / LOW

ACTION:
```

---

# 84. Recommended Workflow Evaluation Template

```text
WORKFLOW:

Example:
Purchase Receiving

EXPECTED STEPS:

ACTUAL STEPS TAKEN:

TIME TAKEN:

USER DIFFICULTY:
1 / 2 / 3 / 4 / 5

DEVELOPER ASSISTANCE REQUIRED:
YES / NO

ERROR OCCURRED:
YES / NO

OUTSIDE TOOL USED:
YES / NO

COMMENTS:

DECISION:
KEEP / IMPROVE / REDESIGN / DEFER
```

---

# 85. Recommended Feature Request Template

```text
FEATURE REQUEST:

REQUESTED BY:

ROLE:

BRANCH:

PROBLEM BEING SOLVED:

HOW OFTEN DOES THIS OCCUR?

CURRENT WORKAROUND:

BUSINESS IMPACT:

USEFUL TO OTHER PHARMACIES?
YES / NO / UNKNOWN

CLASSIFICATION:
MVP GAP / POST-MVP / CLIENT-SPECIFIC

PRIORITY:
HIGH / MEDIUM / LOW

DECISION:
APPROVE / DEFER / REJECT / NEED MORE EVIDENCE
```

---

# 86. Recommended Bug Template

```text
BUG ID:

DATE:

MODULE:

BRANCH:

USER ROLE:

STEPS TO REPRODUCE:

EXPECTED RESULT:

ACTUAL RESULT:

TRANSACTION REFERENCE:

SCREENSHOT/LOG:

SEVERITY:

DATA INTEGRITY AFFECTED:
YES / NO

WORKAROUND:

STATUS:

FIX VERSION:

RETEST RESULT:
```

---

# 87. Recommended End-of-Pilot Scorecard

Score from 1–5:

| Area | Score | Notes |
|---|---:|---|
| Ease of Use |  |  |
| Speed |  |  |
| Reliability |  |  |
| Medicine Management |  |  |
| Purchases |  |  |
| Inventory |  |  |
| POS / Sales |  |  |
| Receipts |  |  |
| Prescriptions |  |  |
| Low Stock Alerts |  |  |
| Expiry Alerts |  |  |
| Reports |  |  |
| Branch Management |  |  |
| Staff Management |  |  |
| Branding / Settings |  |  |
| Overall Value |  |  |

---

# 88. Commercial Readiness Questions

Before onboarding another pharmacy, answer:

```text
Can the pharmacy operate normal daily workflows?

Can staff recover from ordinary mistakes?

Can the owner trust stock?

Can the owner trust sales totals?

Can the owner trust reports?

Can staff work without the developer sitting beside them?

Can we deploy updates safely?

Can we restore a backup?

Can we onboard another pharmacy without changing source code specifically for them?

Can tenant data be isolated?

Can we support the customer after deployment?
```

If any critical answer is:

```text
NO
```

commercial rollout should pause until addressed.

---

# 89. Developer Behavior During Pilot

The developer should avoid becoming part of the normal workflow.

Bad pilot pattern:

```text
Cashier encounters problem
→ calls developer
→ developer manually fixes database
→ Sale continues
```

Better pattern:

```text
Problem occurs
→ record problem
→ identify root cause
→ provide safe workaround if needed
→ improve product
→ retest workflow
```

The goal is to produce software that works when the developer is not physically present.

---

# 90. Final Pilot Decision Output

At the end of the pilot produce one statement:

```text
JOCINA PHARMACY PILOT: PASSED
```

or:

```text
JOCINA PHARMACY PILOT: EXTENDED
```

or:

```text
JOCINA PHARMACY PILOT: CONDITIONAL PASS
```

or:

```text
JOCINA PHARMACY PILOT: NOT READY FOR COMMERCIAL ROLLOUT
```

The decision must be supported by evidence from this plan.

---

# 91. Next Step After a Successful Pilot

A successful pilot should lead to:

```text
JOCINA Pilot Stable
        ↓
Pilot Findings Incorporated
        ↓
Multi-Tenant Architecture Enabled
        ↓
Platform Administrator
        ↓
Organization Onboarding
        ↓
Subscription Lifecycle
        ↓
Pharmacy #2
        ↓
Tenant Isolation Validation
        ↓
Commercial SaaS Release
```

---

# 92. Final Principle

The pilot should answer a simple but demanding question:

> **Can a real pharmacy use JOCINA Pharmacy Management System every day, trust its information, and gain enough value that another pharmacy would reasonably want the same product?**

If the answer is supported by real evidence, the product is ready to move from an internal pharmacy pilot toward a commercial SaaS platform.

---

**END OF PILOT_EVALUATION_PLAN.md**
