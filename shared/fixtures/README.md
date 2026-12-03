# Shared calculation fixtures

Golden cases that both the PHP backend and the JavaScript frontend must compute identically (spec 04 §5).

- Path: `shared/fixtures/<domain>/<name>.json`.
- Format: a JSON array of `{ "name": string, "rule_set"?: string, "input": object, "expected": any }`.
- Every file needs a runner in both `backend/tests/Fixtures/FixtureRunners.php` and `frontend/tests/fixture-runners.js`, keyed `<domain>/<name>`. A file without a runner fails both suites.
- `payroll/` is server-only (01 §7: payroll math exists only in PHP). Its files need a PHP runner only; the JS suite skips them.
- Payroll inputs: rates in centavos and hours × 100 as on a pay entry; `loans`, `savings` and `other_deductions` are lists of `{code, amount_centavos}`; `cutoffs` runs cut-off 1 then cut-off 2 of one month; `fields` limits the compared result fields.
- Synthetic values only.
