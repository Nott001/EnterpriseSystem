# ADR 002 — Money as integer centavos, rates as ppm, one rounding helper

- **Status:** Accepted (2026-11-30, recorded during Spec 04 from `00-MASTER-PROMPT.md` §4)

## Context

POS totals, VAT, discounts, payroll contributions and loans must add up to the centavo, identically on the server and in the browser. Binary floating point cannot represent most decimal amounts exactly, and different rounding rules in PHP and JavaScript would make receipts, payslips and reports disagree.

## Decision

- **Money** is stored, computed and sent as **integer centavos** (`BIGINT`, JSON integers, fields `*_centavos`). ₱1,234.50 = `123450`.
- **Rates** are **integer parts per million** (`*_ppm`, `INT UNSIGNED`): 30% = `300000`. **Hours** are integer hundredths (`*_x100`).
- Every division goes through **one helper, `divRoundHalfUp`** (half away from zero), in PHP (`Modules\Shared\Domain\Math`) and JS (`frontend/src/core/money.js`). Round each line, then sum.
- No floating point in money math in either language. Overflow throws (`OverflowException` in PHP, `RangeError('Arithmetic overflow')` in JS) instead of returning an imprecise result; JS uses BigInt where values could exceed `Number.MAX_SAFE_INTEGER`.
- Golden cases live once in `shared/fixtures/**.json` and run in both test suites (`make fixtures`).
- The schema linter (`tests/Support/SchemaLinter.php`) rejects `FLOAT`, `DOUBLE`, `DECIMAL`, non-`BIGINT` `*_centavos` and non-`INT UNSIGNED` `*_ppm` columns.

## Consequences

- Totals are exact and reproducible across server, browser, reports and exports.
- Every amount needs formatting at the edge (`Money::format()`, `formatCentavos`) and parsing of user input (`parseMoney`).
- Developers must never divide with `/` on money; code review and fixtures guard this.
