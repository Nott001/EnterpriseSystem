# Spec 09 — POS selling: report

- **Branch:** `spec/09-pos-selling` (from `main` after PR #9). Pushed with the owner's approval and merged into `main` as PR #11 (merge commit `d4b5a5f`, 2026-12-02) after all six CI jobs passed, including the full e2e matrix in 9 projects.
- **Plan:** `docs/superpowers/plans/2026-12-02-spec-09-pos-selling.md` (16 tasks). Built sequentially by the lead, without subagents, at the owner's request.
- **Decisions:** ADR 030. Items 1–17 come from the grilling and were accepted by the owner. Build decisions 1–16 were recorded during the build and accepted by the owner on 2026-12-02.
- **Date:** 2026-12-02

## 1. Acceptance criteria

| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | All POS fixtures pass in PHP and JS; one CI job fails if either drifts | ✅ | `shared/fixtures/pos/` (`sale`, `refund`, `random-carts`) run through the shared fixture runners in Pest (`backend/tests/Fixtures/FixtureRunners.php`) and in Vitest (`frontend/tests/fixture-runners.js`, against `calc/sale-calculator.js`). The PHP test "keeps shared/fixtures/pos/random-carts.json in step with the seeded generator and the PHP calculator" fails `ci-php` if the JS-side fixture drifts. |
| 2 | Typing "12" gives qty 12; Pay/Complete twice gives one sale; totals identical after any add/remove/edit sequence (JS total = server quote) | ✅ | `register-page.test.js` "adds by tile and by barcode, derives the totals, and typing qty 12 gives 12"; `cart-store.test.js` runs a seeded (Mulberry32) property test over random edit sequences. Server: "replays a retried sale with the same Idempotency-Key instead of charging twice". e2e "one sale however often Complete is pressed": two clicks and F8 in the same tick give one sale, and an API replay returns the same `receipt_no` with `Idempotent-Replayed: true`. The random-cart fixture compares JS totals with the PHP calculator. |
| 3 | A tampered client price is ignored; a different expected amount returns 409 `PRICE_CHANGED` | ✅ | "answers 409 PRICE_CHANGED with the server quote…": the request carries no prices, and the server prices from the snapshot. e2e: a republished price mid-sale shows the new total, and the sale completes at it. |
| 4 | Change against the cart total; insufficient payment can't complete | ✅ | `SaleCalculator` fixtures (`payment_*`), "completes cash sales with continuous receipt numbers, change and the cash ledger", "covers both successful sales and broken rules" (`PAYMENT_INSUFFICIENT`). The UI keeps Complete disabled until the sale is paid (`pos-register.test.js`). |
| 5 | Cards take only last 4 + approval code; any 13–19 digit Luhn-valid string returns `PAN_DETECTED`; the body is not logged | ✅ | `PanDetectorTest` (3 tests), "takes card and e-wallet payments with only brand, last 4 and references, never a card number". "keeps pos_payments to the PCI-01 columns". `PAN_DETECTED` names only the field. Request bodies are never logged (02 §6, unchanged). |
| 6 | Void outside the open shift → `VOID_NOT_SAME_SHIFT`; no self-authorization; authorizations single-use and 2 min | ✅ | "refuses voids after the shift closed, and authorizations by unassigned supervisors or the cashier", "refuses a used, expired or mismatched authorization", "voids a sale of the open shift with a single-use authorization…". |
| 7 | Partial refunds sum exactly to the line net (POS-11); no refund over the sold quantity | ✅ | "refunds part of a sale by quantity so the line refunds add up to its net (§3.6, POS-11)". The schema test "enforces the sale totals, line arithmetic and refunded quantity" adds a DB CHECK on `refunded_qty <= qty`. |
| 8 | Shift close for the scripted day; Z-reading matches the sum of the sales | ✅ | `ScriptedDayTest`: opening ₱2,000.00, 3 cash sales, 1 split tender, 1 cash refund, paid-out ₱150.00 → expected ₱2,236.00. A count of ₱2,235.00 gives a variance of −₱1.00. The Z-reading's net sales equal `SUM(amount_due_centavos)` (₱486.00). |
| 9 | Receipt numbers continuous per terminal under 20 concurrent sale requests | ✅ | `ReceiptCounterConcurrencyTest`: "hands out continuous receipt numbers to 20 concurrent writers" (real processes). Plus "issues receipt numbers per terminal from a locked counter, without gaps across 20 sales". |
| 10 | A cashier can't open another terminal's shift, sale or receipt (BOLA) | ✅ | "shows sales and receipts to the terminal's cashiers only…", "takes X-readings for the cashier or a supervisor, and hides other terminals'…", "lists terminals… refuses unassigned ones". e2e: the other cashier gets 404 on the sale, the receipt and the X-reading, and 403 on selecting T1. |
| 11 | Keyboard-only e2e: open shift → 3 items via search and tiles → Senior → split pay → print → close shift | ✅ | `pos-register.spec.js` "keyboard only: …" in all 9 projects. It covers the a11y baseline (axe, 44 px targets, no sideways scroll) on every register screen. |
| 12 | Tile tap → totals < 100 ms; `POST /pos/sales` p95 < 400 ms locally | ✅ | e2e "a tile tap updates the totals within 100 ms" in 9 projects. `make bench`: 100 sequential sales, p50 16.0 ms, **p95 23.9 ms**, max 48.7 ms. |

## 2. Controls

| Control | Status | Evidence |
|---|---|---|
| PCI-01/02 | ✅ | Card: brand, last 4 and approval code only (DB CHECK on `card_last4`). The PAN check runs on every free-text field: line references, payment references, void and refund reasons, cash-movement reasons and the close note. |
| VAL-07/08 | ✅ | Bounds as request rules and DB CHECKs (quantities, amounts, denominations, counts). PAN check as above. |
| AC-03 Object level | ✅ | Every query is scoped to the session's terminal, and terminal selection checks the assignment. `reports.sales` widens reads only. |
| AC-05 SoD | ✅ | Void, refund and over-limit variance need a supervisor authorization: `pos.authorize`, assigned to the terminal, not the cashier, single-use, 2 minutes. |
| AUTH-07 Step-up | ✅ | Shift close needs re-auth. Supervisor checks behave like sign-in, including lockout after 5 failures. |
| CRY-03 | ✅ | Senior/PWD references are encrypted (`discount_reference_enc`) and withheld from `app_readonly`. Receipts show only `••••` and the last 4 characters. |
| LOG-03 Audit | ✅ | Voids, refunds, reprints, authorizations (issued and denied), shift open and close, and cash movements. A completed sale is covered by its event (ADR 030 build decision 10). |
| SESS-03 | ✅ | The terminal is bound to the session. A cashier can't switch terminals while their shift is open. |
| Immutability | ✅ | No DELETE on sales, lines, payments, refunds, readings or authorizations. Payments, the cash ledger and readings are append-only. |

## 3. Test and analysis output (summarised)

On commit `172540e`. The `ci-php` steps were run one by one with `RATE_LIMIT_API_PER_MINUTE=120`, as CI sets it:

- **PHP:** Pint clean; PHPStan level 8, no errors; Deptrac 0 violations; Pest 1,450 tests (5,417 assertions), coverage 95.8 % on Domain and Application. The coverage report now needs more than PHP's default 256M, so `phpunit.xml` sets `memory_limit` to 1G (build decision 15). Without it, CI would fail after every test had passed.
- **JS (`make ci-js`):** ESLint, Prettier, `tsc`, Vitest 992 tests, build; initial JS 23.6 KB gzipped (budget 150 KB).
- **OpenAPI:** Spectral clean; `api:drift`: no drift across 121 operations.
- **Migrations and security:** `ci-migrations` and `ci-security` clean (Semgrep, Gitleaks, `composer audit`, `npm audit`: 0 vulnerabilities).
- **Benchmark (`make bench`):** p95 23.9 ms (see criterion 12).
- **Playwright:** `pos-register.spec.js` passed in all 9 projects (45 of 45). The first runs found real faults, all fixed:
  - The close dialog showed the expected cash from page load, not the current shift.
  - The Z-reading dialog's scrolling body was not keyboard-reachable (axe `scrollable-region-focusable`).
  - Firefox crashed under axe on regions labelled with `aria-labelledby`, a known Spec 08 issue. They now use `aria-label`.
  - In the test, publishing re-authenticated in every project and hit the reauth rate limit; it now re-authenticates only on 401.
- **Full matrix (`make e2e`):** see the addendum below.

## 4. Reviews

### Security review

**Summary:** low residual risk. Prices, totals and change are computed on the server only. Every object is scoped to the session's terminal. State changes take row locks, and requests carry Idempotency-Keys.

| # | Severity | Category | Location | Issue | Fix |
|---|---|---|---|---|---|
| 1 | 🟡 Medium (fixed) | Business logic / race | `Shifts::recordMovement` | A cash movement checked "open" outside its transaction, so a concurrent close could write the Z-reading before the movement landed in the now-closed shift. The ledger and reading would disagree. | Inside the transaction, the movement takes the same shared lock on the shift as a sale and checks the status again (commit `172540e`). |
| 2 | 🟢 Low (accepted) | Input handling | `PanDetector` | A 13–19 digit e-wallet reference that passes Luhn is refused as a card number. This fails safe. | Documented (build decision 4). The cashier sees `PAN_DETECTED` on that field. |
| 3 | 🟢 Low (accepted) | Information | `Authorizations::issue` | The sale or shift is looked up before the password is checked. A wrong ID returns 404 before 403. The caller is already bound to that terminal and can list its sales, so nothing new is revealed. | None. |
| 4 | ℹ️ Info | Housekeeping | `pos_authorizations` | Expired, unused authorizations are kept indefinitely. They carry no secret. | Retention belongs with Spec 13's data lifecycle. |

**Handled well:**
- `PRICE_CHANGED` re-pricing from the published snapshot.
- Idempotency per (user, key) on sale, void, refund and close.
- Receipt counter by atomic upsert.
- Authorizations bound to action, target and terminal, consumed under `FOR UPDATE`.
- Supervisor checks throttled like login, with lockout.
- `app_readonly` can't see the encrypted reference.
- No `innerHTML` in the register: everything goes through the `html` template.

### Database review

**Summary:** sound.
- 12 `pos_` tables with foreign-key indexes.
- Composite indexes on `(terminal_ulid, completed_at)`, `(cashier_user_ulid, completed_at)` and `(status, completed_at)` for Spec 11.
- Virtual-column unique keys enforce one open shift per terminal and per cashier.
- CHECKs on the money arithmetic: `amount_due = gross − discount`, `change = paid − amount_due`, the shift close state and the voided state.
- Grants follow write-once rules.

No findings needed a change. Noted for later: `pos_authorizations` retention (Spec 13), and keyset paging for `GET /pos/sales` beyond page-based lists (Spec 11 reads through `SalesReader`, which is already keyset).

### Accessibility review

**Summary:** no known failures.
- axe (WCAG 2.0–2.2 A/AA) is clean on every register screen in 9 projects, as are the 44 px target and no-sideways-scroll checks.
- Terminal picker, shift open, selling, payment, discount and modifier pickers, the receipt dialog, close shift and the Z-reading.
- The acceptance flow passes keyboard-only, with Tab and Arrow keys.
- Totals are in a `dl`.
- Sale completion and errors are announced through live regions.
- Inputs are labelled, including "Count of ₱1,000" and "Cash received".
- Focus returns to the search after a sale.

Still to do: a manual screen-reader pass (VoiceOver and NVDA), as in Specs 07 and 08.

## 5. STRIDE: new surface

| Threat | Mitigation |
|---|---|
| Spoofing a supervisor | Username, password and TOTP (when enrolled), throttled, with lockout. The authorization is bound to the terminal and the target. |
| Tampering with prices or totals | The server re-prices from the immutable published version. The DB CHECKs enforce the arithmetic. |
| Repudiation | Audit of voids, refunds, reprints, authorizations, cash movements and close. Readings are immutable. |
| Information disclosure | Terminal scoping (404 for others' objects). The PAN check and PCI-01 columns. Encrypted Senior/PWD reference. |
| Denial of service | `pos-sale` throttle (60/min per actor). Cart size limits. |
| Elevation of privilege | `pos.sell` and `pos.authorize` are separate. A supervisor can't approve their own sale or shift. |

## 6. Known limitations

- There is no offline selling. The register shows Offline and disables Complete (spec: online only).
- Printing uses the browser print dialog with 58 mm or 80 mm page CSS. There is no direct ESC/POS.
- Refunds name lines by `line_no`. Refunds always need the terminal's open shift.
- There has been no manual screen-reader pass.

## 7. Deviations from the plan or the specs

- `pos_cash_counts.denomination_centavos` is BIGINT, while 01b says INT, because of the schema lint (build decision 2).
- `close_shift` is not an authorization action. A supervisor closing another shift re-authenticates instead (build decision 2).
- The register dialogs are functions, not custom elements (build decision 13).
- `phpunit.xml` `memory_limit` is 1G (build decision 15).
- The benchmark is excluded from the default suite and run with `make bench` (build decision 14).

## 8. What later specs need

- **Spec 11 (reporting):** `SalesReader` (`sales()` keyset by id, `refunds()`, `shifts()`), plus the `SaleCompleted`, `SaleVoided`, `RefundIssued` and `ShiftClosed` events (after commit). Readings keep the Z-reading totals per shift.
- **Spec 13:** retention for `pos_authorizations` and the readings.
- **Spec 14:** load tests for `POST /pos/sales` beyond the sequential benchmark.

## Addendum: full matrix

- **`make e2e` on commit `172540e`:** 520 passed, 27 skipped, 31 failed, 8 did not run, in 2.6 hours (Spec 08's full run took 27 minutes). The Docker VM has 2.6 GB of memory and was shared with another project's containers.
  - The first failure was Spec 07's `employees.spec.js` in webkit-390, which hung for 5 minutes.
  - From webkit-1024 on, the shared root session answered 401 `SESSION_EXPIRED`. Every test that reuses it then failed: shell, settings, audit, privacy, admin, POS admin, and the register `beforeAll`. All 31 failures are in webkit-390 (1), webkit-1024 (8) and firefox-1920 (22).
- **Rerun of those three projects on a fresh setup** (`make fresh`, new `e2e.root`, same build): **187 passed, 9 skipped, 0 failed, in 10.3 minutes.** The other six projects passed in the full run.
- **Not fixed here:** the shared root session can expire if the matrix runs slowly. Making `identity.setup` resilient, or giving the matrix a re-sign-in, is a test-infrastructure change for the owner to decide.
