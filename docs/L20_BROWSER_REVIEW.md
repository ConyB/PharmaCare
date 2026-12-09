# L20B Browser Review Checklist

Phase **L20B** (plan D30, decision 2). BaCorn ticks this checklist by hand on the practice database, in Chrome. Claude Code turns every problem written in Part E into a finding in `docs/L20_AUDIT_FINDINGS.md` (from F14; F13 is the stock fixture note).

**How to tick.** Use Chrome's device toolbar (F12, then Ctrl+Shift+M) at **1366 × 768**, **768 × 1024** and **390 × 844**. For printing, use a real print preview (Ctrl+P, then "Save as PDF"). Replace `☐` with `✓` when a cell is fine, or with `✗` and a note when it is not. `—` means the cell does not apply.

**What the automatic sweep already checks.** `tests/e2e-laravel/zz-audit-sweep.spec.cjs` runs last in every isolated run, so these checks need no ticking. It checks every page in each role's sidebar and account menu, the first record of each list, and the forbidden pages, at the same three widths and in print. On every page it checks:
- the status is 200, or 403 where the page is forbidden;
- the page does not end up somewhere else;
- no console error, page error, failed request or download;
- no page-level sideways scroll;
- the phone menu opens;
- the shell is hidden in print.

Its screenshots are in `test-results/sweep/<role>/<width>/`.

### How this checklist was filled (8 Dec 2026)

- **Part B** is ticked from the full isolated run of 8 Dec (257 passed, the sweep included: 53 Administrator, 41 Pharmacist and 19 Cashier pages at each width, plus print and the forbidden pages; no problem). BaCorn also looked through the sweep's screenshots and saw no problem. A ✓ in Part B means both. The cells cover each page as it first opens. The modals, the keyboard, the real print preview and the phone workflows are done by hand in **Parts A, C and D** (about 30 minutes).
- If the sweep's report lists a "skipped: no record" annotation for a page, that page is checked only by the hands-on steps below.

---

## Part A: Hands-on setup and steps

Start the practice server with **the practice block in your handoff** (port 8002, `pharmacare_test`), exactly as written there. Sign in at `http://127.0.0.1:8002`. Use Chrome's device toolbar (F12, then Ctrl+Shift+M, "Responsive", type the width). Do the steps in this order; each one ticks a row in Part C or D.

| Step | Role and width | Do this | Ticks |
|---|---|---|---|
| H1 | Administrator, 1366 | Add a supplier, a medicine (reorder level 10) and a customer. Create a purchase of 20 of that medicine and **Save as Draft**. Create a second Draft the same way. | setup |
| H2 | Administrator, **390** | Open the first Draft purchase and **Receive Stock** (batch number, an expiry next year, confirm). | C1 |
| H3 | Administrator, **390** | System Settings: change the receipt footer and save. | C2 (part 1) |
| H4 | Cashier, **390** | POS: search, add the medicine, change the quantity to 2, pay in Cash, Complete Sale. You land on the receipt; check the new footer. Tap **Print Receipt** (a new tab). | C4, C5, C2 (part 2) |
| H5 | Pharmacist, **390** | Add a prescription for the customer (1 of the medicine), then **Dispense** it (Cash, Complete Sale). | C3 |
| H6 | Administrator, 1366 | Make one more sale at the POS, open it in Sales History, **Cancel Sale** (a reason). Its receipt is now void. | D2 |
| H7 | Any, the three widths | Type a wrong address (for example `/nothing-here`): the 404 page must look right. Then open **Users & Staff → Add User** at 390: press Tab through the fields, then close the modal. | B.1 row 3 |
| H8 | Administrator, 1366 | Press **Ctrl+P** on the valid receipt's print page, on the Sales report (Print Report) and on the Stock Movement report; choose "Save as PDF" and look at the preview. Open the Reports Overview: no Print Report button. | D1, D3, D4, D5 |
| H9 | Administrator | End: nothing to undo (no logo was uploaded). Ctrl+C in the server window, then close it. | |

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
| Sign in (`/login`), including a wrong password message | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Forgot password (`/forgot-password`), including the help card after Continue | ✓ | ✓ | ✓ | — | sweep + screenshots |
| A missing page (any unknown address, 404 page) | ✓ | ✓ | ✓ | — | BaCorn, by hand, 8 Dec (H1–H9) |

### B.2 Administrator

| Page | 1366 | 768 | 390 | Print | Notes |
|---|---|---|---|---|---|
| Dashboard (and the branch switcher in the top bar) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Account menu (My Profile, Change Password, System Settings, Logout) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Medicines list | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Add Medicine (full page) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Medicine Details | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Edit Medicine | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Categories list, with the Add, Edit, Details and Import CSV modals | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Current Stock | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Stock Details, with the Batch Details, Opening Stock and Adjust Stock modals | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Stock Movements, with the Movement Details modal and Custom Range dates | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Suppliers list, with the Add, Edit, Details and Import CSV modals | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Purchases list | ✓ | ✓ | ✓ | — | sweep + screenshots |
| New Purchase (full page, several item rows) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Purchase Details (Received), with the View Batches modal | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Edit Purchase (Draft) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receive Stock (Draft), with the confirmation dialog | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Point of Sale (catalog, cart, payment) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Sales History | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Sale Details, with the Batch Allocation and Cancel Sale modals | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receipts list (Status filter Valid and Void) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receipt page (valid) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receipt page (void: the VOID band, Print disabled) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receipt print page (opens in a new tab) | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Prescriptions list | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Add Prescription | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Prescription Details (Dispensed) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Edit Prescription (Pending) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Dispense (Pending) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Customers list | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Add Customer and Edit Customer (full pages) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Customer Details (Sales History, Prescription History) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Low Stock Alerts, with the Medicine and Stock buttons | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Expiry Alerts, with the Batch modal | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Reports Overview | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Reports: Sales (Current Branch, then All Branches) | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Reports: Inventory (Current Branch, then All Branches) | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Reports: Purchases (Current Branch, then All Branches) | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Reports: Low Stock (Current Branch, then All Branches) | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Reports: Expiry (Current Branch, then All Branches) | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Reports: Stock Movement (Current Branch, then All Branches) | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Branches, with the Add, Edit and Details modals | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Users & Staff, with the Add, Edit and Details modals | ✓ | ✓ | ✓ | — | sweep + screenshots |
| My Profile (Personal information, Security) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| System Settings (all four forms, the logo preview) | ✓ | ✓ | ✓ | — | sweep + screenshots |

### B.3 Pharmacist

| Page | 1366 | 768 | 390 | Print | Notes |
|---|---|---|---|---|---|
| Dashboard | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Medicines list, Add Medicine, Medicine Details, Edit Medicine (no Activate or Deactivate) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Categories (list and Details only: no Add, Edit or Import) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Current Stock and Stock Details (no Opening Stock or Adjust Stock) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Stock Movements | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Suppliers (list and Details only) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Purchases list and Purchase Details (no New Purchase, Edit or Cancel) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receive Stock (Draft) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Point of Sale, Sales History, Sale Details (no Cancel Sale) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receipts list, Receipt page | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receipt print page | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Prescriptions list, Add, Details, Edit, Dispense | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Customers list, Add, Details (with Notes), Edit | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Low Stock Alerts and Expiry Alerts | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Reports Overview and the six tabs (Current Branch only: no scope choice) | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| My Profile | ✓ | ✓ | ✓ | — | sweep + screenshots |
| A forbidden page (`/users`, `/settings`, `/branches`, `/purchases/create`): the 403 page | ✓ | ✓ | ✓ | — | sweep + screenshots |

### B.4 Cashier

| Page | 1366 | 768 | 390 | Print | Notes |
|---|---|---|---|---|---|
| Dashboard | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Medicines list and Medicine Details (no Add, Edit or Import) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Current Stock and Stock Details (no receiving or cost fields) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Point of Sale | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Sales History (own sales only) and Sale Details | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receipts list (no Processed By column) and Receipt page | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Receipt print page | ✓ | ✓ | ✓ | ✓ | sweep + screenshots |
| Customers list, Add, Details and Edit (no Notes, no Prescription History) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| Low Stock Alerts and Expiry Alerts ("Awareness only", no buttons) | ✓ | ✓ | ✓ | — | sweep + screenshots |
| My Profile | ✓ | ✓ | ✓ | — | sweep + screenshots |
| A forbidden page (`/reports`, `/prescriptions`, `/suppliers`, `/settings`): the 403 page | ✓ | ✓ | ✓ | — | sweep + screenshots |

---

## Part C: Workflows on a phone (390 px)

Do each one from start to end at 390 × 844, using only what a phone user can reach (the menu toggle, scrolling, the on-screen buttons).

| Role | Workflow | Done | Notes |
|---|---|---|---|
| Administrator | Open a Draft purchase, **receive** it (batch number, expiry, confirm), and see the success toast and the Received status | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |
| Administrator | Change a **setting** (for example the receipt footer), save it, and see it on a receipt | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |
| Pharmacist | **Dispense** a Pending prescription (payment, Complete Sale) and land on the receipt | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |
| Cashier | Make a **sale** at the POS (search, add two medicines, change a quantity, pay in Cash) and land on the receipt | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |
| Cashier | Open the receipt's **print page** from the receipt page (a new tab with the print dialog) | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |

---

## Part D: Printing

Use Ctrl+P and "Save as PDF" (A4) for each row.

| What | Done | Notes |
|---|---|---|
| A **valid** receipt's print page: the card whole, the "Printed … by …" line, no buttons, no shell | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |
| A **void** receipt: Print Receipt is disabled; opening its print address directly returns to the receipt with "A voided receipt cannot be printed." | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |
| Each report tab with **Print Report**: Sales, Inventory, Purchases, Low Stock, Expiry, Stock Movement (heading, Scope, Period or As of, Generated, the cards and the whole table; no filters, tabs or pager) | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |
| The **Reports Overview** has no Print Report button (frozen) | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |
| The **paper margins**: nothing cut at the edges of the receipt or a report; a long report table continues on the next page | ✓ | BaCorn, by hand, 8 Dec (H1–H9) |

---

## Part E: Results

**Sweep and screenshots (Part B), 8 Dec 2026: no problems.**

Write one row per problem found in Parts A, C and D. Claude Code turns each row into a finding (from F14; F13 is the stock fixture note), with a class (L20B, L21 or Note only) and evidence.

| # | Page | Role | Width or Print | What I saw | Screenshot |
|---|---|---|---|---|---|
| 1 | | | | | |
| 2 | | | | | |
| 3 | | | | | |
