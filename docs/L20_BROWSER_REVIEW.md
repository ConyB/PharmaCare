# L20B Browser Review Checklist

Phase **L20B** (plan D30, decision 2). BaCorn ticks this checklist by hand on the practice database, in Chrome. Claude Code turns every problem written in Part E into a finding in `docs/L20_AUDIT_FINDINGS.md` (from F13).

**How to tick.** Use Chrome's device toolbar (F12, then Ctrl+Shift+M) at **1366 × 768**, **768 × 1024** and **390 × 844**. For printing, use a real print preview (Ctrl+P, then "Save as PDF"). Replace `☐` with `✓` when a cell is fine, or with `✗` and a note when it is not. `—` means the cell does not apply.

**What the automatic sweep already checks.** `tests/e2e-laravel/zz-audit-sweep.spec.cjs` runs last in every isolated run, so these checks need no ticking. It checks every page in each role's sidebar and account menu, the first record of each list, and the forbidden pages, at the same three widths and in print. On every page it checks:
- the status is 200, or 403 where the page is forbidden;
- the page does not end up somewhere else;
- no console error, page error, failed request or download;
- no page-level sideways scroll;
- the phone menu opens;
- the shell is hidden in print.

Its screenshots are in `test-results/sweep/<role>/<width>/`. This checklist is for what only a person can judge: how the page looks, the modals, the keyboard and the real print preview.

---

## Part A: Setup

1. Start the practice server with **the practice block in your handoff** (port 8002, `pharmacare_test`). Use that block exactly; do not change it here.
2. Sign in as the Administrator and create these records **through the pages**, so every details page has something to show:
   - [ ] a supplier
   - [ ] a category and a medicine in it (reorder level 10)
   - [ ] a purchase from that supplier, then **receive** it (a batch with an expiry date)
   - [ ] a second purchase left as a **Draft** (for Edit and Receive Stock)
   - [ ] **Opening Stock** on a second medicine (Stock Details)
   - [ ] an **adjustment** (Adjustment Out or Damaged) on that stock
   - [ ] a customer
   - [ ] a sale in **Cash**, and one in **Mobile Money** for the customer (POS)
   - [ ] a third sale, then **cancel** it (Sale Details), so one receipt is **void**
   - [ ] a prescription for the customer, then **dispense** it
   - [ ] a second prescription left **Pending** (for Edit and Dispense)
   - [ ] a **logo** upload (System Settings)
3. Make one medicine **low** (stock at or below its reorder level) and leave one batch expiring within the warning days, so both alert pages have rows.

---

## Part B: Pages

**What to look at in each cell:**
- nothing is cut off or overlapping;
- every button can be reached and read;
- wide tables scroll inside their card, not the whole page;
- modals fit the screen and can be closed;
- toasts can be read;
- forms work with the keyboard (Tab moves in order, Enter submits where expected);
- the role sees the right page, with no button it may not use.

For the **Print** column, use a real print preview: no sidebar, top bar or toasts, and the printed card (receipt) or the report heading and table are whole.

### B.1 Guest

| Page | 1366 | 768 | 390 | Print | Notes |
|---|---|---|---|---|---|
| Sign in (`/login`), including a wrong password message | ☐ | ☐ | ☐ | — | |
| Forgot password (`/forgot-password`), including the help card after Continue | ☐ | ☐ | ☐ | — | |
| A missing page (any unknown address, 404 page) | ☐ | ☐ | ☐ | — | |

### B.2 Administrator

| Page | 1366 | 768 | 390 | Print | Notes |
|---|---|---|---|---|---|
| Dashboard (and the branch switcher in the top bar) | ☐ | ☐ | ☐ | — | |
| Account menu (My Profile, Change Password, System Settings, Logout) | ☐ | ☐ | ☐ | — | |
| Medicines list | ☐ | ☐ | ☐ | — | |
| Add Medicine (full page) | ☐ | ☐ | ☐ | — | |
| Medicine Details | ☐ | ☐ | ☐ | — | |
| Edit Medicine | ☐ | ☐ | ☐ | — | |
| Categories list, with the Add, Edit, Details and Import CSV modals | ☐ | ☐ | ☐ | — | |
| Current Stock | ☐ | ☐ | ☐ | — | |
| Stock Details, with the Batch Details, Opening Stock and Adjust Stock modals | ☐ | ☐ | ☐ | — | |
| Stock Movements, with the Movement Details modal and Custom Range dates | ☐ | ☐ | ☐ | — | |
| Suppliers list, with the Add, Edit, Details and Import CSV modals | ☐ | ☐ | ☐ | — | |
| Purchases list | ☐ | ☐ | ☐ | — | |
| New Purchase (full page, several item rows) | ☐ | ☐ | ☐ | — | |
| Purchase Details (Received), with the View Batches modal | ☐ | ☐ | ☐ | — | |
| Edit Purchase (Draft) | ☐ | ☐ | ☐ | — | |
| Receive Stock (Draft), with the confirmation dialog | ☐ | ☐ | ☐ | — | |
| Point of Sale (catalog, cart, payment) | ☐ | ☐ | ☐ | — | |
| Sales History | ☐ | ☐ | ☐ | — | |
| Sale Details, with the Batch Allocation and Cancel Sale modals | ☐ | ☐ | ☐ | — | |
| Receipts list (Status filter Valid and Void) | ☐ | ☐ | ☐ | — | |
| Receipt page (valid) | ☐ | ☐ | ☐ | — | |
| Receipt page (void: the VOID band, Print disabled) | ☐ | ☐ | ☐ | — | |
| Receipt print page (opens in a new tab) | ☐ | ☐ | ☐ | ☐ | |
| Prescriptions list | ☐ | ☐ | ☐ | — | |
| Add Prescription | ☐ | ☐ | ☐ | — | |
| Prescription Details (Dispensed) | ☐ | ☐ | ☐ | — | |
| Edit Prescription (Pending) | ☐ | ☐ | ☐ | — | |
| Dispense (Pending) | ☐ | ☐ | ☐ | — | |
| Customers list | ☐ | ☐ | ☐ | — | |
| Add Customer and Edit Customer (full pages) | ☐ | ☐ | ☐ | — | |
| Customer Details (Sales History, Prescription History) | ☐ | ☐ | ☐ | — | |
| Low Stock Alerts, with the Medicine and Stock buttons | ☐ | ☐ | ☐ | — | |
| Expiry Alerts, with the Batch modal | ☐ | ☐ | ☐ | — | |
| Reports Overview | ☐ | ☐ | ☐ | ☐ | |
| Reports: Sales (Current Branch, then All Branches) | ☐ | ☐ | ☐ | ☐ | |
| Reports: Inventory (Current Branch, then All Branches) | ☐ | ☐ | ☐ | ☐ | |
| Reports: Purchases (Current Branch, then All Branches) | ☐ | ☐ | ☐ | ☐ | |
| Reports: Low Stock (Current Branch, then All Branches) | ☐ | ☐ | ☐ | ☐ | |
| Reports: Expiry (Current Branch, then All Branches) | ☐ | ☐ | ☐ | ☐ | |
| Reports: Stock Movement (Current Branch, then All Branches) | ☐ | ☐ | ☐ | ☐ | |
| Branches, with the Add, Edit and Details modals | ☐ | ☐ | ☐ | — | |
| Users & Staff, with the Add, Edit and Details modals | ☐ | ☐ | ☐ | — | |
| My Profile (Personal information, Security) | ☐ | ☐ | ☐ | — | |
| System Settings (all four forms, the logo preview) | ☐ | ☐ | ☐ | — | |

### B.3 Pharmacist

| Page | 1366 | 768 | 390 | Print | Notes |
|---|---|---|---|---|---|
| Dashboard | ☐ | ☐ | ☐ | — | |
| Medicines list, Add Medicine, Medicine Details, Edit Medicine (no Activate or Deactivate) | ☐ | ☐ | ☐ | — | |
| Categories (list and Details only: no Add, Edit or Import) | ☐ | ☐ | ☐ | — | |
| Current Stock and Stock Details (no Opening Stock or Adjust Stock) | ☐ | ☐ | ☐ | — | |
| Stock Movements | ☐ | ☐ | ☐ | — | |
| Suppliers (list and Details only) | ☐ | ☐ | ☐ | — | |
| Purchases list and Purchase Details (no New Purchase, Edit or Cancel) | ☐ | ☐ | ☐ | — | |
| Receive Stock (Draft) | ☐ | ☐ | ☐ | — | |
| Point of Sale, Sales History, Sale Details (no Cancel Sale) | ☐ | ☐ | ☐ | — | |
| Receipts list, Receipt page | ☐ | ☐ | ☐ | — | |
| Receipt print page | ☐ | ☐ | ☐ | ☐ | |
| Prescriptions list, Add, Details, Edit, Dispense | ☐ | ☐ | ☐ | — | |
| Customers list, Add, Details (with Notes), Edit | ☐ | ☐ | ☐ | — | |
| Low Stock Alerts and Expiry Alerts | ☐ | ☐ | ☐ | — | |
| Reports Overview and the six tabs (Current Branch only: no scope choice) | ☐ | ☐ | ☐ | ☐ | |
| My Profile | ☐ | ☐ | ☐ | — | |
| A forbidden page (`/users`, `/settings`, `/branches`, `/purchases/create`): the 403 page | ☐ | ☐ | ☐ | — | |

### B.4 Cashier

| Page | 1366 | 768 | 390 | Print | Notes |
|---|---|---|---|---|---|
| Dashboard | ☐ | ☐ | ☐ | — | |
| Medicines list and Medicine Details (no Add, Edit or Import) | ☐ | ☐ | ☐ | — | |
| Current Stock and Stock Details (no receiving or cost fields) | ☐ | ☐ | ☐ | — | |
| Point of Sale | ☐ | ☐ | ☐ | — | |
| Sales History (own sales only) and Sale Details | ☐ | ☐ | ☐ | — | |
| Receipts list (no Processed By column) and Receipt page | ☐ | ☐ | ☐ | — | |
| Receipt print page | ☐ | ☐ | ☐ | ☐ | |
| Customers list, Add, Details and Edit (no Notes, no Prescription History) | ☐ | ☐ | ☐ | — | |
| Low Stock Alerts and Expiry Alerts ("Awareness only", no buttons) | ☐ | ☐ | ☐ | — | |
| My Profile | ☐ | ☐ | ☐ | — | |
| A forbidden page (`/reports`, `/prescriptions`, `/suppliers`, `/settings`): the 403 page | ☐ | ☐ | ☐ | — | |

---

## Part C: Workflows on a phone (390 px)

Do each one from start to end at 390 × 844, using only what a phone user can reach (the menu toggle, scrolling, the on-screen buttons).

| Role | Workflow | Done | Notes |
|---|---|---|---|
| Administrator | Open a Draft purchase, **receive** it (batch number, expiry, confirm), and see the success toast and the Received status | ☐ | |
| Administrator | Change a **setting** (for example the receipt footer), save it, and see it on a receipt | ☐ | |
| Pharmacist | **Dispense** a Pending prescription (payment, Complete Sale) and land on the receipt | ☐ | |
| Cashier | Make a **sale** at the POS (search, add two medicines, change a quantity, pay in Cash) and land on the receipt | ☐ | |
| Cashier | Open the receipt's **print page** from the receipt page (a new tab with the print dialog) | ☐ | |

---

## Part D: Printing

Use Ctrl+P and "Save as PDF" (A4) for each row.

| What | Done | Notes |
|---|---|---|
| A **valid** receipt's print page: the card whole, the "Printed … by …" line, no buttons, no shell | ☐ | |
| A **void** receipt: Print Receipt is disabled; opening its print address directly returns to the receipt with "A voided receipt cannot be printed." | ☐ | |
| Each report tab with **Print Report**: Sales, Inventory, Purchases, Low Stock, Expiry, Stock Movement (heading, Scope, Period or As of, Generated, the cards and the whole table; no filters, tabs or pager) | ☐ | |
| The **Reports Overview** has no Print Report button (frozen) | ☐ | |
| The **paper margins**: nothing cut at the edges of the receipt or a report; a long report table continues on the next page | ☐ | |

---

## Part E: Results

Write one row per problem. Claude Code turns each row into a finding (from F13), with a class (L20B, L21 or Note only) and evidence.

| # | Page | Role | Width or Print | What I saw | Screenshot |
|---|---|---|---|---|---|
| 1 | | | | | |
| 2 | | | | | |
| 3 | | | | | |
