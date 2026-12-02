# Spec 09 — POS Selling Implementation Plan

> Built sequentially by Claude without subagents (the owner's preference since Spec 07). This plan waits for the owner's approval before the build starts.

**Goal:** a cashier sells at a terminal. They open a shift, build a cart from the published layout, apply discounts and take payment. The server re-prices every sale and stores it with a continuous receipt number. The cashier prints a receipt, then closes the shift with a cash count and a Z-reading. A supervisor authorizes voids, refunds and large variances at the terminal.

**Spec:** `project-prompt-specs/09-pos-selling.md`, read with 00, 01, 01b (§6.5 wins on columns), 02, 03 (PCI-01/02, VAL-07/08, AC-03/05, AUTH-04/07, CRY-03, LOG-03, SESS-03), the Provides of Specs 05–08, and **ADR 030**, which wins over this plan's summaries.

## Architecture

- **Sales** (`pos_`) gets its first code.
  - **Domain** (pure PHP):
    - `SaleCalculator`: line pricing, the four discount kinds, totals, the VAT breakdown, payment checks and partial refunds (§3).
    - `PanDetector`: 13–19 digit runs that pass Luhn, separators allowed.
    - `CashLedger` (expected cash) and `DenominationCount`.
    - `ReadingBuilder` (X and Z readings).
    - `ReceiptNumber`: `{code}-{seq:8}`.
  - **Application:** one service per use case, each with one transaction per call, audit records and events after commit:
    - `TerminalContext`, `OpenShift`, `RecordCashMovement`, `TakeReading` and `CloseShift` (including the supervisor close, ADR 030 item 6);
    - `QuoteCart` and `CompleteSale`, which re-price against the current version, issue the receipt number from a row-locked counter and encrypt the reference;
    - `Authorize`, which issues single-use authorizations that expire after 2 minutes;
    - `VoidSale` and `RefundSale`.
  - **Infrastructure:** Eloquent records, `DatabaseSalesReader`, the `pos` settings group.
  - **HTTP:** controllers, strict FormRequests, and a `PanGuard` on every free-text field. Request bodies on PAN failure are never logged.
  - **Contracts:** `SalesReader`, plus the events `ShiftOpened`, `SaleCompleted`, `SaleVoided`, `RefundIssued` and `ShiftClosed`.
- **Identity:**
  - `SessionTerminal` binds, reads and clears the session terminal; `/auth/me` returns it.
  - `SupervisorCredentials::verify(username, password, totp?)` checks credentials and counts failures toward the AUTH-04 lockout.
- **Catalog:** `CatalogReader` gains `currentVersion(profileUlid)` if the layout doesn't already give it cheaply.
- **Shared fixtures:** `/shared/fixtures/pos/POS-01…11.json`, run by both the PHP and the JS calculators.
- **Frontend:**
  - A `sales` module with a full-screen `/pos` layout (no admin nav).
  - Components: `pos-terminal-header`, `pos-cart`, `pos-cart-line`, `pos-discount-picker`, `pos-modifier-picker`, `pos-payment-panel`, `pos-cash-keypad`, `pos-receipt`, `pos-shift-open`, `pos-shift-close` and `pos-supervisor-auth`.
  - It reuses Spec 08's `pos-tile-grid`, `pos-tile` and `pos-page-tabs`.
  - A `cart` store and `calc/sale-calculator.js`; `print.css` for 58 mm and 80 mm receipts.
  - A "POS" tab on the Settings page; a sales lookup for void, refund and reprint.

## Tasks

1. **Schema.** 12 migrations per 01b §6.5, with the generated unique keys (one open shift per terminal and per cashier; one Z-reading per shift) and the CHECKs.
   - Grants: sales, lines, payments, readings, refunds and authorizations get no DELETE; readings are append-only.
   - A schema test against 01b, and a PCI lint that fails if any card column besides brand and last 4 is added.
2. **Fixtures and calculators, test-first.**
   - POS-01…11 as JSON.
   - PHP `SaleCalculator` and JS `sale-calculator.js` both run every fixture, and one CI job fails if either drifts.
   - The property test uses seeded random carts: JS totals equal the PHP quote (ADR 030 item 14).
3. **Domain:** PAN detector, cash ledger, denominations, readings, receipt numbers.
4. **Identity additions:** `SessionTerminal`, `SupervisorCredentials`, and `/auth/me` returning the terminal.
5. **Terminal context and shifts:**
   - Context and terminal binding.
   - Open a shift (409 `SHIFT_ALREADY_OPEN`), view the current shift, cash movements, the X-reading.
   - Close with denominations, re-auth and Idempotency-Key, giving a variance and the Z-reading. A variance above the threshold needs an authorization; a supervisor can close another cashier's shift.
6. **Quotes and sales:**
   - Quote; complete the sale with Idempotency-Key, re-pricing and `PRICE_CHANGED`.
   - Receipt numbers from a locked counter, tested with 20 concurrent requests and no gaps.
   - Payment rules, discount rules, the encrypted reference.
   - Sale view, receipt view (reprint audited), and the sale search (ADR 030 item 8).
7. **Authorizations, voids and refunds:**
   - Supervisor authorization: credentials, TOTP, eligibility, self-authorization refused, single use, 2-minute expiry, lockout.
   - Void: same shift only, with the cash returned in the ledger.
   - Refund: partial by quantity per §3.6, within the window, cash or the original method.
8. **Settings:** the `pos` group (ADR 030 item 10) and the legal line on receipts.
9. **OpenAPI** for every route; drift check green.
10. **SalesReader** and events, with tests for Spec 11.
11. **Frontend calculator and cart store**, with unit tests, the fixtures and the property test.
12. **Frontend POS page:**
    - Terminal picker, shift open, tiles, search and barcode input, cart, discounts, modifiers, payment, receipt print, shift close, supervisor dialog, void and refund lookup.
    - Keyboard shortcuts F2, F4 and F8; the network-loss banner; the cart kept in `sessionStorage` without references.
    - Responsive from 320 px; tablet-first.
13. **Settings "POS" tab.**
14. **E2E:**
    - The keyboard-only flow: open a shift, add 3 items via search and tiles, apply Senior, split the payment, print the receipt, close the shift.
    - BOLA, double submit, and the 409 price change.
    - axe in all 9 projects, and the latency check.
15. **Benchmark** for `POST /pos/sales` p95 (ADR 030 item 15).
16. **Reviews** (security, database, accessibility), report, progress, changelog, Obsidian.

## Error codes

`SHIFT_ALREADY_OPEN`, `NO_OPEN_SHIFT`, `TERMINAL_NOT_ASSIGNED`, `PRICE_CHANGED`, `ITEM_NOT_IN_VERSION`, `PAYMENT_INSUFFICIENT`, `NONCASH_EXCEEDS_DUE`, `DISCOUNT_NOT_ALLOWED`, `DISCOUNT_NOT_ELIGIBLE`, `DISCOUNT_REFERENCE_REQUIRED`, `QTY_OUT_OF_RANGE`, `AUTHORIZATION_INVALID`, `AUTHORIZATION_SELF`, `VOID_NOT_SAME_SHIFT`, `REFUND_EXCEEDS_REMAINING`, `REFUND_WINDOW_EXPIRED`, `VARIANCE_NEEDS_AUTHORIZATION`, `PAN_DETECTED`; plus `TERMINAL_SWITCH_BLOCKED` (ADR 030 item 5).

## Test users

E2E creates a Cashier and two Supervisors through the API with the Super Admin session, and assigns them to a demo terminal. Each of them onboards once (forced password change; a supervisor enrols MFA if their role requires it).
