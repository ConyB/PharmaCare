# L20 Audit Findings

Cross-module integration audit, phase **L20A** (plan D29). This file records what the audit found and what covers each area of plan §67. It is a working record, not a source of truth: rules live in `AGENTS.md`, `docs/DATABASE_DESIGN.md` and the integration plan.

**How the data is checked:** `App\Support\IntegrityAudit` holds eight read-only checks (Batch ledger, Movements, Sales, Prescriptions, Purchases, Reference numbers, Organization links, Settings). Pest proves each check (`tests/Feature/Audit/`). The command `php artisan pharmacare:audit` runs the checks on a real database inside one read-only snapshot. `scripts/concurrency-check.php` uses the same class between its rounds, and round AU runs the command during checkouts and cancellations.

**Classes** (D29 decision 4):
- **Fix in L20A:** wrong stock or money, a leak between organizations or branches, or an authorization hole. Each one is shown to the developer first, then fixed in its own commit with a test that fails before the fix.
- **L20B**, **L21** or **Note only:** everything else (UI, speed, wording, flaky tests).

No finding is closed without evidence.

---

## 1. Findings

| Id | Area | What was found | Evidence | Class | Status |
|---|---|---|---|---|---|
| F1 | Tests (Purchases) | `PurchaseDetailsTest` fails now and then. | Known before L20A (D29 decision 6). It did not fail in any of the L20A full runs. | L20B | Open |
| F2 | Purchases | `purchases.received_date` and the date of `received_at` can differ by one day. `PurchaseService::receive()` reads today before `now()`, so a receive that crosses midnight in Kampala stores two different dates, both legal. The audit does not compare them, on purpose. | The docblock of `IntegrityAudit::purchases()` and the `PurchaseService::receive()` code. | Note only | Accepted |
| F3 | Tests (Stock) | `CurrentStockPageTest` "another branch and another organization never appear in a figure or a row" asserts that the WHOLE page has no `500`. Factory names carry a random number from 1 to 999,999 ("Sample Branch N", "Sample Category N"); the second branch shows in the Administrator's branch switcher and the categories in the filter, so roughly 1 run in 100 the page contains `500` by chance. Fix: assert on the figures and rows, not the whole page. | Failed once in the full run before commit 4 (3,380 of 3,381); passed 3 times in a row on its own and in the next full run (3,381 of 3,381). | L20B | Open |
| F4 | Tests (Audit) | The test database user has no `PROCESS` privilege, so `AuditCommandTest` cannot read `information_schema.innodb_trx` to show that no transaction is left open after a run. Shown instead by the statement log (`SET`, `START TRANSACTION`, then reads only, `ROLLBACK` last) and by the PDO's `inTransaction()`. | `AuditCommandTest` "reads only" (the comment where the assertion would be). | Note only | Accepted |
| F5 | Responsive UI, Printing | L20A has no browser review. The 1366, 768 and 390 px review of every page per role and the print review are the L20B checklist (`docs/L20_BROWSER_REVIEW.md`) and the read-only `audit-sweep.spec.cjs`. | D29 decision 5; coverage map rows 19 and 20. | L20B | Open |
| F6 | Authentication | Two known sign-in bugs: a null character in the password at `/login` gives a 500 for an unknown identity, which reveals which accounts exist (D15), and an array identity gives a 500 (D14). | Known before L20A (`ROADMAP.md` L8 and L21 notes; D29 decision 6). | L20B | Open |
| F7 | Tests (Users, browser) | `users.spec.cjs` fails now and then. | Known before L20A (D29 decision 6). | L20B | Open |
| F8 | Tests (browser script) | `scripts/e2e-isolated.ps1 -Specs` does not accept several specs. | Known before L20A (D29 decision 6). | L20B | Open |
| F9 | Tests (busy report fixture) | `scripts/report-busy-fixture.php` builds its rows with factories, not through the writers, so its books do not add up: batches with no creating movement, movements with no reference, sales with no receipt, no settings row, and 99 movements of the second organization whose user belongs to the first. `pharmacare:audit` rightly reports 109,863 problems on it (exit 1). The fixture is for measuring report speed only, so nothing needs to change; just do not read its audit result as a data problem. | The command on `pharmacare_test` after the fixture: Batch ledger 39,671 + 504, Movements 40,800 + 1,057, Sales 20,000 + 600, Purchases 7,125 + 5, Organization links 0 + 99, Settings 1 + 1; Prescriptions and Reference numbers OK. | Note only | Accepted |
| F10 | Environment (local) | The local `pharmacare` database user can also see the `pharmacare_test` schema: `db:show` on `pharmacare` listed the tables of both (46 tables). This is harmless locally; the tests and scripts already refuse any database but `pharmacare_test`. For production (L21), the database user must see only its own database. | `php artisan db:show` output from the `pharmacare` run (8 Dec 2026). | Note only / L21 | Open (in the L21 deployment notes of `ROADMAP.md`) |

**Data findings from the audit itself:** none so far on test data. Every check is clean on the busy-day data of two organizations (`BusyDayTest`), and on the concurrency script's data after every round A-AU (0 retries). The busy report fixture is not consistent by design (F9).

**The read-only run on `pharmacare`** (section 3.6 of the L20A prompt), run by BaCorn on 8 Dec 2026 in his own window. `php artisan db:show` showed MySQL 8.4.13, connection `mysql`, database `pharmacare`, port 3307. `php artisan pharmacare:audit` gave "no problems in 1 organization. 0.06 s, 25 queries", all eight checks OK, exit code 0. It reported no problem, so it adds no finding.

---

## 2. Coverage map: plan §67

"Audit" names the `IntegrityAudit` check that covers the area. Test names are files in `tests/Feature/<folder>/` unless a path is given. "Concurrency" names rounds of `scripts/concurrency-check.php`.

| # | Area | Existing tests | Audit check | Gap |
|---|---|---|---|---|
| 1 | Authentication | Auth: `LoginTest`, `ForgotPasswordTest`, `MiddlewareOrderTest`, `GuestBrandTest`; `Seeders/AuthSeedersTest`; `Users/UserSessionTest`; `Profile/ProfileSessionTest`, `ProfileRateLimitTest`; browser `login.spec.cjs`, `role-login.spec.cjs` | none (not stored data) | F6 (L20B) |
| 2 | Authorization | Every `*AccessTest` (Alerts, Branches, Categories, CsvImport, Customers, Medicines, Prescriptions, Profile, Purchases, Receiving, Reports, ReportExport, Settings, Stock, Suppliers, Users); `Auth/RoleMiddlewareTest`; `Medicines/MedicineRoleTest`; `Sales/SalePolicyTest`, `ReceiptPolicyTest`; `Customers/CustomerNotesTest`; `Prescriptions/PrescriptionPrivacyTest` | none (a request property, not stored data) | The role-by-role browser review is L20B (F5) |
| 3 | Organization isolation | The cross-organization cases of every `*AccessTest` (404); `Reports/ReportReconciliationTest`; `Audit/BusyDayTest` step 5 (none of Alpha's references or names on any of Bravo's pages); the "a problem in B never appears in A" test in each audit test file | Organization links (16 foreign keys), plus the organization parts of Movements, Sales, Prescriptions and Purchases | none |
| 4 | Branch isolation | `Auth/BranchContextTest`; `Purchases/PurchaseBranchScopeTest`; `Sales/SaleCheckoutServiceTest`, `FefoAllocationServiceTest` (another branch's stock is never used); `Stock/CurrentStockPageTest`; `Audit/BusyDayTest` (none of Main's references on Second's pages); concurrency R-Z, AP | Movements (a movement is in its batch's branch), Sales (every batch in the sale's branch; the receipt in the sale's branch), Prescriptions (the dispensing sale in the prescription's branch), Purchases (every batch in the purchase's branch) | none |
| 5 | CRUD | Categories, Medicines, Suppliers, Customers, Branches and Users folders (form, list, status, duplicate, modal tests); `CsvImport/`; browser `categories`, `medicines`, `suppliers`, `customers`, `branches`, `users` specs | Organization links (a medicine's category, a user's branch) | none |
| 6 | Purchasing | Purchases folder (`PurchaseCreateTest`, `PurchaseEditTest`, `PurchaseCancelTest`, `PurchaseValidationTest`, `PurchaseServiceLocksTest`, `ReferenceNumberServiceTest`); `Unit/PurchaseFieldRulesTest`; browser `purchases.spec.cjs`; concurrency A-F | Purchases (money, status columns, a Draft or Cancelled purchase has no batch), Reference numbers (PUR) | F1 (L20B) |
| 7 | Receiving | Receiving folder; `Purchases/PurchaseBatchesTest`; browser `receiving.spec.cjs`; concurrency G-K | Purchases (the batches add up to what was ordered; one `PURCHASE_RECEIPT` for the purchase), Batch ledger (exactly one creating movement) | F2 (Note only) |
| 8 | Inventory | Stock folder; StockAdjustments folder; `Medicines/MedicineBatchContextTest`; browser `stock.spec.cjs`, `stock-adjustments.spec.cjs`; concurrency L-Q | Batch ledger, Movements, Reference numbers (ADJ form and duplicates) | F3 (L20B) |
| 9 | FEFO | `Sales/FefoAllocationServiceTest`; `Sales/SaleCheckoutServiceTest` (a batch expiring today is sold, one that expired yesterday is not, a batch that expires between cart and checkout is skipped); concurrency R-Z | Sales (the allocations add up; every batch is in the sale's branch and of the item's medicine) | FEFO ORDER is not a stored fact, so the audit cannot check it; the tests prove it (Note only) |
| 10 | Sales | Sales folder (checkout, cancellation, history, details, POS page, `SaleTablesTest`); `Unit/SaleFieldRulesTest`; `Audit/HistoryNeverRewrittenTest`; browser `pos`, `sales`, `sale-cancellation` specs; concurrency R-AG | Sales, Batch ledger, Reference numbers (SAL) | none |
| 11 | Receipts | Sales: `ReceiptPageTest`, `ReceiptsListTest`, `ReceiptContentTest`, `ReceiptLinksTest`, `ReceiptPolicyTest`, `ReceiptPrintTest`, `ReceiptNoWritesTest`; browser `receipts.spec.cjs` | Sales (exactly one receipt, in the sale's organization and branch, void exactly when the sale is Cancelled), Reference numbers (RCP) | none |
| 12 | Prescriptions | Prescriptions folder; browser `prescriptions.spec.cjs`; concurrency AH-AP | Prescriptions, Reference numbers (PRE) | none |
| 13 | Alerts | Alerts folder; browser `alerts.spec.cjs`; `Audit/BusyDayTest` (the cards count the rows; the Expiry and Low Stock reports equal the alert pages) | Batch ledger (the balances the alerts read) | none |
| 14 | Reports (and the dashboards) | Reports folder (the reconciliation tests, the export tests, `ReportNoWritesTest`); Dashboard folder; browser `reports.spec.cjs`, `dashboard.spec.cjs`; `Audit/BusyDayTest` (every report and export equals its pages, Current Branch and All Branches; the dashboard's Today's Sales equals the Sales report) | All checks (the reports read the same rows) | none |
| 15 | Users | Users folder; `Audit/HistoryNeverRewrittenTest` (a role change, a branch move and a deactivation leave old sales, receipts and movements unchanged); browser `users.spec.cjs`; concurrency B, AQ, AR | Organization links (a user's branch; every `created_by`, `received_by`, `cancelled_by`, `issued_by` and a movement's user) | F7 (L20B) |
| 16 | Profile | Profile folder; browser `profile.spec.cjs`; concurrency AQ, AR | none (only the user's own row) | none |
| 17 | Settings | Settings folder; browser `settings.spec.cjs`; concurrency AS, AT | Settings (exactly one row per organization) | none |
| 18 | Branding | `Settings/BrandingLogoRouteTest`, `SettingsLogoTest`, `SettingsPropagationTest`; `Auth/GuestBrandTest`; `Sales/ReceiptContentTest` | Settings (the logo path is inside the organization's own folder) | Whether the file is really on the disk is the L21 bucket question (Note only) |
| 19 | Responsive UI | 21 of the 24 browser specs in `tests/e2e-laravel/` set a phone or tablet viewport for their own pages | none | F5 (L20B): every page per role at 1366, 768 and 390 px |
| 20 | Printing | `Sales/ReceiptPrintTest`; `Reports/ReportShellTest` (the print header and footer); browser `receipts.spec.cjs`, `reports.spec.cjs` | none | F5 (L20B): the print review |

## 3. Coverage map: the prototype's Phase 18 spec

The prototype's `tests/e2e/phase18-integrity.spec.cjs` (frozen; it cannot run, because the prototype pages moved) checked these five things. What covers each in Laravel:

| # | Phase 18 check | Laravel coverage |
|---|---|---|
| P1 | Stable ids: every batch, purchase, sale, receipt, sale item and allocation points at a medicine, branch, purchase, supplier, user, customer, prescription, sale, sale item and batch that exists. | The restrictive foreign keys (`Database/SchemaTest`) make sure the row exists. The audit's Organization links, Sales, Prescriptions and Purchases checks make sure it belongs to the same organization, and the same branch where that applies (`Audit/RecordsAuditTest` links dataset, `SalesAuditTest`, `BatchLedgerAuditTest`). |
| P2 | Saleable stock leaves out expired batches. The prototype's own assertion ended in `\|\| true`, so it could never fail. | `Stock/CurrentStockRuleTest`, `Sales/FefoAllocationServiceTest`, `Sales/SaleCheckoutServiceTest` (a batch that expired yesterday is never sold). |
| P3 | Opening the read-only pages (stock, movements, low stock, expiry alerts, reports) leaves the data unchanged. | `Alerts/AlertNoWritesTest`, `Reports/ReportNoWritesTest`, `Dashboard/DashboardNoWritesTest`, `Sales/ReceiptNoWritesTest`. `Audit/BusyDayTest` step 4 covers every list page, report and detail page of an organization, with every business table compared before and after. `Audit/AuditCommandTest` shows the command writes nothing. |
| P4 | Each page shows content. | Each module's page tests (`assertOk` and their content) and the Laravel browser specs in `tests/e2e-laravel/`. |
| P5 | No runtime error in the browser. | Every Laravel browser spec watches the console and page errors (23 of the 24 specs in `tests/e2e-laravel/`). The L20B sweep adds every page per role (F5). |
