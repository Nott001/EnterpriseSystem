# ADR 030 — Spec 09 grilling decisions

- **Status:** Accepted (2026-12-02, Spec 09 grilling). The owner accepted every recommended answer.
- **Amends:** Spec 09 §7 (a sale search endpoint, item 8; supervisor close of another cashier's shift, item 6); Spec 09 §4 (the ₱20 bill and coin share one count, item 7).

## Context

Spec 09 leaves several points open. In one place (denominations) it conflicts with 01b's `pos_cash_counts` key. The owner settled them before planning.

## Decision

1. **Branch.** `spec/09-pos-selling` starts from `spec/08-catalog-builder`, and `main` is merged in once PR #9 (Spec 08) merges.
2. **Pricing version.** `POST /pos/sales` and `POST /pos/quotes` price against the profile's **current** published version, not the version the client loaded.
   - If the total differs from `expected_amount_due_centavos`, the server answers 409 `PRICE_CHANGED` with the server quote and the current version.
   - A product no longer in that version answers 422 `ITEM_NOT_IN_VERSION`.
   - The POS reloads the layout when it gets either error.
3. **Supervisor credentials.** Username and password always, plus a TOTP code when the supervisor has MFA enrolled.
4. **Supervisor lockout and eligibility.**
   - Failed authorizations count toward the supervisor's normal login lockout (AUTH-04). There is no separate counter.
   - The supervisor must hold `pos.authorize`, must be assigned to the terminal (there is no store concept), and must not be the sale's cashier (AC-05).
5. **Terminal binding.**
   - The session terminal is set by `POST /pos/context/terminal` after an assignment check, and cleared at logout.
   - A cashier with an open shift on one terminal can't switch to another terminal until that shift is closed.
   - A cashier assigned to exactly one terminal gets it selected automatically.
6. **Abandoned shifts.** A supervisor holding `pos.authorize` and assigned to the terminal may close another cashier's open shift. They count the cash, re-authenticate and give a reason. The close is audited, and the Z-reading names both the cashier and the supervisor.
7. **Denominations.** The ₱20 bill and the ₱20 coin share one count ("₱20 (bills and coins)"), because `pos_cash_counts` is keyed by `(shift_id, denomination_centavos)`. The denominations are ₱1000, 500, 200, 100, 50, 20, 10, 5, 1 and ₱0.25.
8. **Sale search.** A new `GET /pos/sales` lists sales, paged, with a receipt number search and a date filter.
   - A cashier with `pos.sell` sees only their session terminal's sales.
   - A holder of `reports.sales` sees every terminal's sales.
9. **Refunds.**
   - A refund happens only at the sale's terminal.
   - A cash refund comes out of that terminal's currently open shift.
   - The refund window is a setting: 7 days by default, between 0 and 90.
10. **POS settings.** Sales registers a `pos` settings group, shown as a "POS" tab on the Settings page (`settings.manage`; Auditor read-only):
    - `variance_threshold_centavos`: default 10,000 (₱100.00), from 0 to 1,000,000;
    - `refund_window_days`: default 7, from 0 to 90;
    - `bir_accredited`: default off, with the permit fields `ptu_number`, `accreditation_number`, `min` and `serial_number`.

    There is no keypad rounding option.
11. **Senior/PWD reference.**
    - The reference is stored encrypted (CRY-03).
    - Receipts and reprints show only its last 4 characters (`••••2345`), with blank "Name:" and "Signature:" lines.
    - Nobody can reveal the full reference in this spec.
12. **Non-cash payments.**
    - **Card (external):** approval code required (stored as `reference_no`); brand optional (Visa, Mastercard, JCB, AmEx, Other); last 4 digits optional.
    - **E-wallet (external):** provider (GCash, Maya, Other) and reference number required.
    - Every free-text field goes through the PAN check (VAL-08, PCI-02).
13. **Paid-in and paid-out.** A cashier records them on their own shift, with a reason, up to ₱10,000 each. They need no supervisor authorization and are audited.
14. **Property-based tests.** A small seeded random cart generator lives in the test code, with no new dependency. CI uses a fixed seed list, and any failure prints its seed.
15. **Performance.** Tile tap to totals is measured in e2e (under 100 ms). A Pest benchmark makes 100 sequential sales and records the p95 for `POST /pos/sales` (under 400 ms locally) in the report. Load tests stay in Spec 14.
16. **Cashier name.** Receipts use the user's display name, which is the employee's name when the account is linked. It is stored as `pos_sales.cashier_name`.
17. **Receipt width.** The cashier picks 58 mm or 80 mm on the print view. The choice is remembered per device in `localStorage`.

## Decisions made during the build (awaiting the owner's confirmation, 2026-12-02)

1. **More error codes.** `CART_EMPTY`, `CART_TOO_LARGE`, `LINE_AMOUNT_OUT_OF_RANGE`, `PAYMENT_INVALID`, `DENOMINATION_INVALID`, `COUNT_OUT_OF_RANGE`, `TERMINAL_NOT_SELECTED`, `PROFILE_NOT_AVAILABLE`, `SALE_NOT_VOIDABLE`, `SALE_NOT_REFUNDABLE`, `SHIFT_NOT_FOUND` and `SALE_NOT_FOUND`, beside the plan's list.
2. **Schema.**
   - The sales, lines, payments, readings, refunds and authorizations tables are write-once (no DELETE grant); readings are append-only.
   - `pos_shifts.closed_by` records a supervisor who closes another cashier's shift.
   - Extra foreign-key indexes, and the `chk_pos_shifts_closed` and `chk_pos_sales_voided` CHECKs.
   - `pos_cash_counts.denomination_centavos` is BIGINT (01b says INT), because the schema lint requires BIGINT for every `_centavos` column.
   - `close_shift` is not an authorization action: a supervisor closing a shift re-authenticates instead.
3. **Receipt numbers** come from one atomic upsert with `LAST_INSERT_ID` per terminal. Locking an inserted row deadlocked under 20 concurrent requests.
4. **PAN check.** Runs of more than 19 digits are not checked. Risk: a 13–19 digit e-wallet reference that passes Luhn is refused as a card number.
5. **Supervisor check** refuses an account that must change its password, and behaves like sign-in on lockout: only the correct password learns that the account is locked.
6. **Problem details** gain an `extensions` member: `PRICE_CHANGED` carries the new `quote`. The frontend `ApiError` keeps extension members.
7. **Refunds** name lines by `line_no` (sale lines have no public id), always need the terminal's open shift (`shift_id` is NOT NULL), and a refund window of 0 days turns refunds off.
8. **Sales** need the shift's own cashier. Receipt header and footer fall back to the company settings when the profile has none.
9. **Throttle.** `pos-sale` is keyed by the actor, because nothing sets a terminal attribute on the request.
10. **Audit.** Completing a sale is not audited (its event covers it); voids, refunds, reprints, authorizations, shift close and cash movements are.
11. **OpenAPI** response bodies for the POS routes are generic `data: object` schemas.
12. **`/auth/me`** returns only the bound terminal's id.
13. **Register UI.**
    - The discount, modifier, supervisor and shift-close pickers are dialog functions (`pickDiscount`, `pickModifiers`, `requestSupervisor`, `closeShiftDialog`) rather than custom elements.
    - The cash typed on the keypad counts as the last tender; the change is always computed against the cart total.
    - Completing reuses one Idempotency-Key until the cart changes, so a retry after a network error cannot charge twice.
    - After `PRICE_CHANGED`, `ITEM_NOT_IN_VERSION` or `PROFILE_NOT_AVAILABLE` the layout reloads and the cart moves onto the new version; removed items are named.
    - Settings int keys ending in `_centavos` use the money input, so the variance limit is edited in pesos.
14. **Benchmark.** The benchmark is a Pest test in the `benchmark` group, excluded from the default run and CI; `make bench` runs it and writes `storage/logs/pos-sale-benchmark.json`.
15. **Test memory.** `phpunit.xml` sets `memory_limit` to 1G: with 1,450 tests the coverage report no longer fits in PHP's default 256M, locally or in CI.
16. **Cash movements** take the same shared lock on the shift as a sale, so a movement can't land in a shift that is closing (security review).

## Consequences

- `docs/openapi.yaml` gains `GET /pos/sales` and the supervisor shift close.
- `/auth/me` returns the bound terminal (ADR 029 item 2).
- Spec 11 reads sales through `SalesReader` and the `SaleCompleted`, `SaleVoided`, `RefundIssued` and `ShiftClosed` events.
