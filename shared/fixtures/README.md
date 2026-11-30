# Shared calculation fixtures

Golden cases that both the PHP backend and the JavaScript frontend must compute identically (spec 04 §5).

- Path: `shared/fixtures/<domain>/<name>.json`.
- Format: a JSON array of `{ "name": string, "rule_set"?: string, "input": object, "expected": any }`.
- Every file needs a runner in both `backend/tests/Fixtures/FixtureRunners.php` and `frontend/tests/fixture-runners.js`, keyed `<domain>/<name>`. A file without a runner fails both suites.
- Synthetic values only.
