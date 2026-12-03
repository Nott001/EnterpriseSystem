# Sales module

- **Owns:** Shifts, carts, sales, payments, receipts, voids, refunds.
- **Tables:** `pos_`
- **Built in spec:** 09
- **Published contracts:** SalesReader
- **Privacy (Spec 12):** `Privacy/` holds the `PersonalDataProvider` (the subject's cashier/supervisor activity and
  role in each sale; customer discount references are never linked to a person and are excluded) and the
  `Anonymizer`, which nulls discount references after retention. Retention handlers: `sales.discount_references`
  (3650 days) and `sales.authorizations` (1 day).

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.

## What it does (Spec 09, ADR 030)

- **Terminal context:** the session is bound to one assigned terminal (`SessionTerminal`); a cashier with an open shift can't switch terminals.
- **Shifts:** open with a float, cash in and out (up to ₱10,000 each, audited), X-readings, and close with a denomination count (re-auth, `Idempotency-Key`). A variance over `pos.variance_threshold_centavos` needs a note and a supervisor authorization; a supervisor may close another cashier's shift with a note. Closing writes the Z-reading.
- **Sales:** `POST /pos/quotes` prices a cart from the current published version; `POST /pos/sales` re-prices it, answers 409 `PRICE_CHANGED` (with the new `quote`) when the expected amount differs, takes the next receipt number from an atomic per-terminal counter, and records lines, modifiers, payments and the cash ledger in one transaction. Senior/PWD references are stored encrypted and shown masked.
- **Payments:** cash, card (external: approval code, brand and last 4 only) and e-wallet (external: provider and reference). Every free-text field goes through the PAN check.
- **Voids and refunds:** void within the open shift; refund by line and quantity within `pos.refund_window_days`, in cash or the original method. Both need a single-use supervisor authorization (`POST /pos/authorizations`, 2 minutes, never self-issued).
- **Receipts:** company and profile header/footer, lines with "show on receipt" attributes, VAT breakdown, payments, change, signature lines for statutory discounts, and the legal line (official only when `pos.bir_accredited` is on and every permit number is set). Reprints are audited.
- **Search:** `GET /pos/sales` by receipt number, date range, status and shift; only the session's terminal unless the user holds `reports.sales`.

## Contracts for other modules

- `SalesReader`: `sale()`, `sales(from, to, after, limit)` (keyset by id), `refunds()`, `shift()`, `shifts()`, with `SaleView` and `ShiftView`.
- Events (after commit): `ShiftOpened`, `ShiftClosed`, `SaleCompleted`, `SaleVoided`, `RefundIssued`.

## Calculator

`Domain\Pricing\SaleCalculator` and `frontend/src/modules/sales/calc/sale-calculator.js` implement spec 09 §3 identically; both run every fixture in `shared/fixtures/pos/`, and a seeded property test compares JS totals with the server quote.

## Frontend

`/pos` (`frontend/src/modules/sales/`): the full-bleed register built from `components/pos/` (cart, payment panel, cash keypad, receipt, terminal header, shift open and close, discount, modifier and supervisor dialogs).

## Benchmark

`make bench` runs 100 sequential sales and writes the p50, p95 and maximum to `storage/logs/pos-sale-benchmark.json`.
