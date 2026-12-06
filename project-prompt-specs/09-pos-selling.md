# 09 — POS Selling (POS Page, Shifts, Sales, Receipts, Voids & Refunds)

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 08, 07 (terminal accounts must be linked to an employee; cashier names come from employees) |
| **Modules touched** | Sales (new), Catalog (reads), Identity (session terminal, supervisor credentials), Settings (POS tab), Audit, frontend |
| **Controls** | PCI-01/02, VAL-07/08, AC-03/05, AUTH-07, CRY-03, LOG-03, SESS-03 |

## 1. Goal

The cashier-facing **POS page**. It renders the terminal's published profiles
and their **subpages**, builds a cart, applies discounts, takes payment, prints
a receipt, and records the sale. Includes **shifts** (cash drawer
accountability with X/Z readings) and supervisor-authorized **voids and
refunds**. The pricing math is exact and identical in PHP and JS.

## 2. Selling flow

1. A cashier signs in and opens the register (`/pos`). If assigned to exactly
   one terminal, it is selected; otherwise a picker appears.
   `POST /pos/context/terminal` binds the terminal to the **session** after an
   assignment check; it is never trusted from the client, and it is cleared at
   logout. The account must be linked to an employee (403
   `POS_EMPLOYEE_NOT_LINKED`; `GET /pos/context` carries `employee_linked`). A
   cashier with an open shift on one terminal can't switch to another until it
   is closed (`TERMINAL_SWITCH_BLOCKED`). Administrators see the register too,
   because `pos.authorize` lets them authorize at terminals they are assigned
   to.
2. **Open shift** (if none is open on that terminal): enter the opening float.
   One open shift per terminal and one per cashier, enforced by the DB unique
   constraint and the domain. Only the shift's own cashier sells on it.
3. **POS page:**
   - header: terminal, cashier, shift status, profile switcher (if the terminal
     has several profiles), network status;
   - **subpage tabs**;
   - tile grid (from `pos-tile-grid`);
   - search box and **barcode input** (a keyboard-wedge scanner types the
     barcode/SKU + Enter → adds the item);
   - **cart panel**;
   - totals;
   - **payment panel**.
4. Tapping a tile adds a line (qty 1) or increments the existing identical line
   (same product + same modifiers + same discount). Products with required
   modifiers open a modifier picker first.
5. Per-line controls: qty −/+ or type a value (1–9,999), discount type selector
   (from the profile's allowed types; `requires_reference` types prompt for the
   ID/reference no.), remove.
   - An **"Apply discount to all eligible lines"** shortcut is available.
6. Totals update **instantly** through the JS calculator.
7. **Pay:**
   - cash keypad; quick buttons (Exact, ₱100, ₱500, ₱1,000); optional split
     tender with Card-External / E-wallet-External;
   - live change/remaining display;
   - **Complete sale** is enabled only when payment is sufficient.
8. **Complete sale:**
   - `POST /pos/sales` with an `Idempotency-Key`. The register reuses one key
     until the cart changes, so a retry after a network error can't charge
     twice.
   - The client sends product IDs, modifier option IDs, qty, discount codes,
     references, payments and its computed `expected_amount_due_centavos`.
   - The **server re-prices everything** against the profile's **current**
     published version. If the total differs, it returns 409 `PRICE_CHANGED`
     with the server quote (an extension member) and the current version; a
     product no longer in that version answers 422 `ITEM_NOT_IN_VERSION`, and a
     profile no longer on the terminal `PROFILE_NOT_AVAILABLE`. On any of these
     the register reloads the layout, moves the cart onto the new version, names
     any removed items and asks for confirmation.
9. **Receipt** opens in a print view; the cashier picks 58 mm or 80 mm, and the
   choice is remembered per device in `localStorage`. The cart is cleared for
   the next customer.
10. **Close shift:** count cash by denomination → the system shows expected
    cash and variance → confirm (re-auth) → **Z-reading** printed and stored.
    An **X-reading** (mid-shift, non-closing) is available at any time.
11. **Abandoned shifts:** a supervisor (holding `pos.authorize` and assigned to
    the terminal) may close another cashier's open shift: they count the cash,
    re-authenticate and give a reason. The close is audited, `closed_by`
    records them, and the Z-reading names both people.
12. **Sales lookup:** `GET /pos/sales` lists sales, paged, with a receipt number
    search and a date filter, for reprints, voids and refunds. A cashier sees
    only their session terminal's sales.

**Keyboard-first:** F2 search, F4 pay, F8 complete, Esc cancel dialog, number
keys for qty/keypad, arrow keys across tiles. All tiles have accessible names
including price.

**Network loss:** show a blocking banner and keep the cart in memory (also in
`sessionStorage` **without** discount reference numbers). Completing a sale
offline is **out of scope**. Retrying uses the same `Idempotency-Key`, so a
retry never double-charges.

## 3. Calculation specification

Notation: all amounts are integer centavos, rates are ppm,
`R(n, d) = divRoundHalfUp(n, d)`.

**3.1 Line pricing** (server takes prices from the snapshot version)

```
unit_price     = (page_item.price_override ?? product.base_price) + Σ selected modifier option deltas
                 (bundles: unit_price = bundle.price_centavos)
line_gross     = unit_price × qty
```

**3.2 Line discount** (one discount per line)

| Discount kind | Formula | Line net |
|---|---|---|
| none / `NONE` (0) | `discount = 0` | `line_gross` |
| `percent_line` (SENIOR 300000, EMPLOYEE 150000, REGULAR 100000) — only if `discount_eligible` | `discount = R(line_gross × rate_ppm, 1_000_000)` | `line_gross − discount` |
| **bundle built-in** (applies automatically to bundle lines) | `discount = R(unit_price × bundle_discount_ppm, 1_000_000) × qty` | `line_gross − discount` |
| `statutory_senior_pwd` (only on `vat_inclusive` profiles) | `vat_exclusive = R(line_gross × 1_000_000, 1_000_000 + vat_ppm)`; `stat_disc = R(vat_exclusive × 200000, 1_000_000)`; `discount = line_gross − (vat_exclusive − stat_disc)` (shown split as "VAT exemption" + "20% discount"); line marked VAT-exempt | `vat_exclusive − stat_disc` |

> **Decision:** the bundle discount is per bundle unit (2 bundles = 2 ×
> discount). The legacy app subtracted it once per line; see Appendix A.

**3.3 Cart totals:** always recomputed from the lines, never incremented.

```
total_qty        = Σ qty
gross_total      = Σ line_gross
discount_total   = Σ discount          (also grouped by discount code for reports)
amount_due       = Σ line_net
```

**3.4 VAT breakdown** (display and reporting only, `vat_inclusive` profiles)

```
vatable_net      = Σ line_net of non-exempt lines
vatable_sales    = R(vatable_net × 1_000_000, 1_000_000 + vat_ppm)
vat_amount       = vatable_net − vatable_sales
vat_exempt_sales = Σ line_net of VAT-exempt lines
check: vatable_sales + vat_amount + vat_exempt_sales = amount_due
```

On `none` profiles there are no VAT lines (same as the legacy app).

**3.5 Payment**

```
paid_cash, paid_noncash = sums by method
paid_noncash ≤ amount_due                       else NONCASH_EXCEEDS_DUE
paid_cash + paid_noncash ≥ amount_due           else PAYMENT_INSUFFICIENT
change = paid_cash + paid_noncash − amount_due  (always ≤ paid_cash; only cash produces change)
```

**3.6 Refund amount for a partial-quantity refund of a line**

```
refund_line = R(line_net × refund_qty, original_qty)
```

When the last remaining units of a line are refunded, the refund is
`line_net − already_refunded_for_line`, so the total refunded equals `line_net`
exactly.

**3.7 Bounds** (VAL-07): qty 1–9,999; `line_gross` ≤ 1,000,000,000 (₱10M); at
most 200 lines per sale.

**3.8 Implementation**
- PHP: `Sales\Domain\Pricing\SaleCalculator` (pure).
- JS: `modules/sales/calc/sale-calculator.js` (pure, same function shape).
- Both run **every** fixture in `/shared/fixtures/pos/`.

### Required fixtures (`/shared/fixtures/pos/*.json`; all must pass in PHP and JS)

| ID | Input | Expected |
|---|---|---|
| POS-01 legacy discounts | 19100 ×3 SENIOR; 9800 ×2 REGULAR | discounts 17190, 1960; nets 40110, 17640; qty 5; gross 76900; discount 19150; **due 57750**; cash 100000 → **change 42250** |
| POS-02 bundle + item | bundle 100000 @200000ppm ×2; item 12500 ×3 | bundle discount 40000, net 160000; item 37500; qty 5; **due 197500**; cash 200000 → **change 2500** |
| POS-03 modifiers | pizza 35000 + Large 12000, ×2, EMPLOYEE | unit 47000; gross 94000; discount 14100; **net 79900** |
| POS-04 VAT + statutory | profile `vat_inclusive` 120000ppm; 11200 ×1 SENIOR_PWD_STATUTORY (ref "SC-12345"); 22400 ×1 NONE | line A: vat_exclusive 10000, stat_disc 2000, net 8000, discount 3200; line B net 22400; **due 30400**; vatable_sales 20000; VAT 2400; VAT-exempt 8000 |
| POS-05 rounding | 3333 ×1 REGULAR; 5 ×1 REGULAR | discounts 333 and 1 (half-up of 0.5); nets 3000 and 4 |
| POS-06 insufficient | due 57750; cash 50000 | error `PAYMENT_INSUFFICIENT` |
| POS-07 split tender | due 197500; card 100000 + cash 100000 | **change 2500** |
| POS-08 non-cash over | due 197500; card 200000 | error `NONCASH_EXCEEDS_DUE` |
| POS-09 missing reference | statutory line without reference | error `DISCOUNT_REFERENCE_REQUIRED` |
| POS-10 ineligible | bundle line with REGULAR discount | error `DISCOUNT_NOT_ELIGIBLE` |
| POS-11 partial refund | line net 40110, qty 3; refund 1 then 2 | 13370, then 26740 (sum 40110) |

## 4. Shifts, readings and numbering

- **Shift:** `opening_float`, then the cash-movement ledger (sale cash in,
  change out, cash refunds out, void out, paid-in/paid-out), then close.
  - Paid-in and paid-out are recorded by the cashier on their own shift, with a
    reason, up to ₱10,000 each, without supervisor authorization, and audited.
    They take the same shared lock on the shift as a sale, so nothing lands in
    a shift that is closing.
  - `expected_cash = opening_float + Σ cash received − Σ change given − Σ cash refunds − Σ void out ± paid-in/out`
  - `counted_cash = Σ denomination × count` (₱1000, 500, 200, 100, 50,
    20 (bills and coins counted together), 10, 5, 1, ₱0.25)
  - `variance = counted − expected`
  - A variance beyond `pos.variance_threshold_centavos` (default ₱100.00)
    needs a supervisor authorization and a note.
- **X-reading / Z-reading:** sale count, first and last receipt no., gross,
  discounts by type (count and amount), net, VAT breakdown, payments by method,
  voids (count, amount), refunds (count, amount), expected/counted/variance
  (Z only). A Z-reading is immutable once stored.
- **Receipt numbers:** continuous, per terminal, never reset:
  `{terminal_code}-{seq:8}` (e.g. `T01-00000042`). Issued inside the sale
  transaction by one atomic upsert with `LAST_INSERT_ID` on the terminal's
  counter row, so there are no duplicates or deadlocks under concurrency.
- **Cashier name** on receipts is the user's display name (the employee's name
  for linked accounts), stored as `pos_sales.cashier_name`. Receipt header and
  footer fall back to the company settings when the profile has none.
- **Legal note on receipts:** the footer says "This is not an official
  receipt" unless the Settings flag `pos.bir_accredited` is on (with permit
  details entered). Confirm the BIR requirements (accreditation/PTU) with an
  accountant before using it as an official receipt.
- **POS settings** (a "POS" tab on the Settings page; `settings.manage`):
  `pos.variance_threshold_centavos` (10,000, 0–1,000,000; edited in pesos),
  `pos.refund_window_days` (7, 0–90; 0 turns refunds off), `pos.bir_accredited`
  (off) with the permit fields `ptu_number`, `accreditation_number`, `min` and
  `serial_number`.

## 5. Voids and refunds (SoD AC-05)

"Supervisor" here means any account holding `pos.authorize` (seeded for
Administrators).

- **Supervisor authorization:** the supervisor enters their username and
  password at the terminal, plus a TOTP code when they have MFA enrolled →
  `POST /pos/authorizations` → a single-use authorization ID valid 2 min, bound
  to `{action (void, refund, variance), sale_id or shift_id, terminal}`.
  - The supervisor must hold `pos.authorize`, must be **assigned to the
    terminal** (and linked to an employee), and **can't be the sale's
    cashier** (`AUTHORIZATION_SELF`).
  - Failures count toward the supervisor's normal login lockout (AUTH-04); an
    account that must change its password is refused; only the correct
    password learns that an account is locked.
  - Audited (success and failure).
- **Void:** whole sale only, **same open shift only**, with reason. The sale
  becomes `voided` (never deleted); a cash void returns cash out of the drawer
  ledger.
- **Refund:** only at the sale's terminal, within `pos.refund_window_days`,
  full or partial by line quantity (§3.6; lines named by `line_no`), reason
  required. It always needs the terminal's currently open shift: a cash refund
  comes out of it, a non-cash refund records the original method with a
  reference. Can't exceed the remaining refundable qty per line.
- **Senior/PWD references** are stored encrypted (CRY-03). Receipts and
  reprints show only the last 4 characters (`••••2345`) with blank "Name:" and
  "Signature:" lines. Nobody reveals the full reference on screen.
- **Non-cash payments** (PCI-01): Card (external) needs the approval code
  (`reference_no`), brand optional (Visa, Mastercard, JCB, AmEx, Other), last 4
  optional. E-wallet (external) needs the provider (GCash, Maya, Other) and a
  reference number. Every free-text field goes through the PAN check (VAL-08);
  digit runs longer than 19 are not checked.

## 6. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

> The sales records are write-once (no UPDATE or DELETE grant, except the void and refund fields on `pos_sales`/`pos_sale_lines`); readings are append-only.

> Cross-module references are stored as `_ulid` columns (e.g. `terminal_ulid`, `cashier_user_ulid`, `product_ulid`), with snapshot copies of names and codes; see `01b` §2 and §6.5.

| Table | Key columns |
|---|---|
| `pos_shifts` | `id`, `ulid`, `terminal_ulid`, `terminal_code`, `cashier_user_ulid`, `opened_at`, `opening_float_centavos`, `closed_at`, `expected_cash_centavos`, `counted_cash_centavos`, `variance_centavos`, `variance_note`, `variance_authorized_by`, `closed_by`, `status` (open/closed). Unique partial: one open per terminal, one open per cashier (generated column trick for MySQL) |
| `pos_cash_movements` | `shift_id`, `type` (sale_in/change_out/refund_out/paid_in/paid_out/void_out), `amount_centavos`, `sale_id` NULL, `reason`, `at` |
| `pos_cash_counts` | `shift_id`, `denomination_centavos`, `count` |
| `pos_readings` | `shift_id`, `type` (X/Z), `data` JSON, `generated_at`, `generated_by` |
| `pos_receipt_counters` | `terminal_id` PK, `last_seq` |
| `pos_sales` | `id`, `ulid`, `receipt_no` UNIQUE, `terminal_id`, `shift_id`, `cashier_user_id`, `profile_id`, `profile_version`, `tax_mode`, `vat_ppm`, `total_qty`, `gross_total_centavos`, `discount_total_centavos`, `amount_due_centavos`, `vatable_sales_centavos`, `vat_amount_centavos`, `vat_exempt_sales_centavos`, `paid_total_centavos`, `change_centavos`, `status` (completed/voided/partially_refunded/refunded), `voided_at`, `void_reason`, `void_authorized_by`, `completed_at`. Indexes: (`completed_at`), (`terminal_id`,`completed_at`), (`cashier_user_id`,`completed_at`), (`shift_id`) |
| `pos_sale_lines` | `id`, `sale_id`, `line_no`, `product_id`, **snapshots:** `sku`, `name`, `attributes` JSON, `unit_price_centavos`, `qty`, `line_gross_centavos`, `discount_code`, `discount_kind`, `discount_rate_ppm`, `discount_centavos`, `line_net_centavos`, `vat_exempt` BOOL, `discount_reference_enc` NULL, `refunded_qty` |
| `pos_sale_line_modifiers` | `line_id`, `option_id`, `name`, `price_delta_centavos` (snapshot) |
| `pos_payments` | `id`, `sale_id`, `method` (CASH/CARD_EXTERNAL/EWALLET_EXTERNAL), `amount_centavos`, `provider` NULL, `reference_no` NULL, `card_brand` NULL, `card_last4` NULL CHAR(4) — **no other card data, ever** (PCI-01) |
| `pos_refunds` / `pos_refund_lines` | `refund.ulid`, `sale_id`, `shift_id`, `method`, `reference_no`, `amount_centavos`, `reason`, `authorized_by`, `created_by`, `at` / `refund_id`, `sale_line_id`, `qty`, `amount_centavos` |
| `pos_authorizations` | `ulid`, `supervisor_user_id`, `action`, `sale_id`, `terminal_id`, `expires_at`, `used_at` |

## 7. Endpoints

| Method | Path | Permission / scope | Notes |
|---|---|---|---|
| GET | `/pos/context` | `pos.sell` or `pos.authorize` | the user's terminals, the current terminal, the open shift, `employee_linked` |
| POST | `/pos/context/terminal` | `pos.sell` or `pos.authorize` + assigned + linked | `{terminal_id}` sets the session terminal |
| POST | `/pos/shifts` | `pos.sell` | open `{opening_float_centavos}`; 409 `SHIFT_ALREADY_OPEN` |
| GET | `/pos/shifts/current` | `pos.sell` or `pos.authorize` | ledger summary and expected cash |
| POST | `/pos/shifts/{id}/cash-movements` | `pos.sell` (own shift) | paid-in/out with reason |
| POST | `/pos/shifts/{id}/x-reading` | `pos.sell` (own) or `pos.authorize` | |
| POST | `/pos/shifts/{id}/close` | `pos.sell` (own) or `pos.authorize` (abandoned shift, with reason) + re-auth · `Idempotency-Key` | `{counts[], note?, authorization_id?}` → Z-reading |
| POST | `/pos/quotes` | `pos.sell` | stateless pricing of a cart (same calculator) |
| POST | `/pos/sales` | `pos.sell` + own open shift on the session terminal · `Idempotency-Key` · `pos-sale` throttle | 201 with the full sale + receipt data; 409 `PRICE_CHANGED` |
| GET | `/pos/sales` | `pos.sell` (session terminal) or `reports.sales` (terminals in scope, spec 11) | paged; `q` (receipt no.), date filter |
| GET | `/pos/sales/{id}` | same | |
| GET | `/pos/sales/{id}/receipt` | same | receipt view model; `?reprint=1` marks REPRINT and is audited |
| POST | `/pos/authorizations` | `pos.sell` or `pos.authorize`, within the terminal session; login throttle | supervisor credentials → authorization ID |
| POST | `/pos/sales/{id}/void` | `pos.sell` + `authorization_id` · `Idempotency-Key` | `{reason}` |
| POST | `/pos/sales/{id}/refunds` | `pos.sell` + `authorization_id` · `Idempotency-Key` | `{lines:[{line_no, qty}], method, reference_no?, reason}` |

`/auth/me` returns the id of the terminal bound to the session. POS response
bodies are documented in OpenAPI as generic `data: object` schemas.

**Audit:** voids, refunds, reprints, authorizations (success and failure),
shift open and close (with variance) and cash movements. Completing a sale is
not audited separately: its event and stored record cover it.

**Domain error codes:** `SHIFT_ALREADY_OPEN`, `NO_OPEN_SHIFT`,
`SHIFT_NOT_FOUND`, `TERMINAL_NOT_ASSIGNED`, `TERMINAL_NOT_SELECTED`,
`TERMINAL_SWITCH_BLOCKED`, `TERMINAL_OUT_OF_SCOPE`, `POS_EMPLOYEE_NOT_LINKED`,
`PROFILE_NOT_AVAILABLE`, `PRICE_CHANGED`, `ITEM_NOT_IN_VERSION`, `CART_EMPTY`,
`CART_TOO_LARGE`, `LINE_AMOUNT_OUT_OF_RANGE`, `QTY_OUT_OF_RANGE`,
`PAYMENT_INVALID`, `PAYMENT_INSUFFICIENT`, `NONCASH_EXCEEDS_DUE`,
`DISCOUNT_NOT_ALLOWED`, `DISCOUNT_NOT_ELIGIBLE`, `DISCOUNT_REFERENCE_REQUIRED`,
`DENOMINATION_INVALID`, `COUNT_OUT_OF_RANGE`, `AUTHORIZATION_INVALID`,
`AUTHORIZATION_SELF`, `SALE_NOT_FOUND`, `SALE_NOT_VOIDABLE`,
`SALE_NOT_REFUNDABLE`, `VOID_NOT_SAME_SHIFT`, `REFUND_EXCEEDS_REMAINING`,
`REFUND_WINDOW_EXPIRED`, `VARIANCE_NEEDS_AUTHORIZATION`, `PAN_DETECTED`.

**Events:** `ShiftOpened`, `SaleCompleted` (consumed by Reporting projections in
11), `SaleVoided`, `RefundIssued`, `ShiftClosed`.

## 8. Frontend

- Route `/pos` (the "Register" nav entry, visible with `pos.sell` or
  `pos.authorize`) uses its own full-screen layout (no admin nav),
  tablet-first, touch- and keyboard-friendly, min tile 64×64 px, POS controls
  48/56/64 px, high contrast; it still works on phones and desktops.
- Components: `pos-terminal-header`, `pos-page-tabs`, `pos-tile-grid` and
  `pos-tile` (from 08), `pos-cart`, `pos-cart-line`, `pos-payment-panel`,
  `pos-cash-keypad`, `pos-receipt`, `pos-shift-open`, `pos-shift-close`
  (denomination counter). The discount, modifier, supervisor and shift-close
  pickers are dialog functions (`pickDiscount`, `pickModifiers`,
  `requestSupervisor`, `closeShiftDialog`) built on a shared `pos-dialog`.
- State: a `cart` store with explicit actions (`addItem`, `setQty`,
  `setDiscount`, `removeLine`, `addPayment`, `reset`). The view is derived from
  `saleCalculator(cart, snapshot)`. **No totals are accumulated in event
  handlers.** The cash typed on the keypad counts as the last tender; change is
  always computed against the cart total.
- Receipt print uses `print.css` with `@page` sizes for 58/80 mm and browser
  print. Shows company name and TIN (Settings), profile header, terminal,
  cashier, receipt no., date/time, lines (name, attributes marked "show on
  receipt", qty × price, discount label/amount, masked senior/PWD reference),
  totals, VAT breakdown, payments, change, footer, legal line (§4).

## 9. Acceptance criteria

- [ ] All POS fixtures pass in **both** PHP and JS (one CI job fails if either drifts).
- [ ] Typing quantity "12" results in qty 12 (not 13); pressing Pay or Complete twice creates exactly one sale (idempotency); totals are identical after any sequence of add/remove/edit (property-based test with a seeded random cart generator in the test code, a fixed seed list in CI, and the seed printed on failure: JS total == server quote).
- [ ] A tampered client price is ignored: the server uses snapshot prices, and a different expected amount returns 409 `PRICE_CHANGED`.
- [ ] Change is computed against the **cart total**; insufficient payment can't complete.
- [ ] Payments accept only last 4 digits + approval code for cards; any 13–19 digit Luhn-valid string in any text field returns `PAN_DETECTED`, and the request body is not logged.
- [ ] Void outside the open shift → `VOID_NOT_SAME_SHIFT`; a supervisor can't authorize their own sale; authorizations are single-use and expire after 2 min; failed authorizations count toward the supervisor's lockout.
- [ ] Partial refunds sum exactly to the line net (POS-11); can't refund more than sold.
- [ ] Shift close computes expected cash, counted cash and variance correctly for a scripted day (opening 2,000.00; 3 cash sales; 1 split tender; 1 cash refund; paid-out 150.00); the Z-reading matches the sum of the sales.
- [ ] Receipt numbers are continuous per terminal under 20 concurrent sale requests (no gaps from rollbacks: the counter increments only inside the committed transaction).
- [ ] A cashier can't open another terminal's shift, sale or receipt (BOLA); an account without a linked employee can't bind a terminal (`POS_EMPLOYEE_NOT_LINKED`); a supervisor can close an abandoned shift with a reason.
- [ ] Keyboard-only E2E: open shift → add 3 items via search and tiles → apply Senior → split pay → print receipt → close shift.
- [ ] POS page interaction latency < 100 ms for tile tap → totals (local calc, measured in e2e); `POST /pos/sales` p95 < 400 ms locally (a Pest benchmark in the `benchmark` group making 100 sequential sales, run by `make bench` outside CI, writing `storage/logs/pos-sale-benchmark.json`).
- [ ] The register passes the Playwright matrix, with tablet sizes as the primary layout.

## 10. Provides

- `SalesReader` and `SalesQuery` contracts (sales, refunds, lines, payments, shifts, readings, totals and open shifts for reports)
- Events for Reporting projections
- Verified `SaleCalculator` in PHP and JS, with fixtures
