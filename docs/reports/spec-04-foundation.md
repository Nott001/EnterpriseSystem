# Spec 04 — Foundation and walking skeleton: report

- **Branch:** `spec/04-foundation`, merged into `main` by PR #1 (merge commit `0f74cd4`, 2026-11-30) after GitHub Actions passed; the branch is deleted.
- **Plan:** `docs/superpowers/plans/2026-11-30-spec-04-foundation.md`
- **Decisions:** ADRs 001–016 in `docs/adr/`
- **Date:** 2026-11-30

## 1. Acceptance criteria

| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | `make up && make fresh` serves the SPA at `https://localhost` and `/api/v1/health` returns 200 | ✅ | Fresh-clone run (§3): `curl -sk https://localhost/api/v1/health` returned `{"status":"ok","version":"0.1.0"}`. `HealthTest`: "returns only status and version on /health". e2e `shell.spec.js` loads the SPA in 9 projects. |
| 2 | `divRoundHalfUp` table passes in PHP and JS | ✅ | `shared/fixtures/money/div-round-half-up.json` holds every pair from the spec. It is run by `Modules\Shared\Tests\Unit\MathTest`, `tests/Fixtures/FixtureRunners.php` and `frontend/tests/fixtures.test.js`. |
| 3 | `Money(19100).multiplyQty(3).applyRate(Rate(300000))` = 17190 | ✅ | `MoneyTest` (PHP), `money.test.js` "spec acceptance: 19100 x 3 at 30% is 17190", and fixture `apply-rate.json` in both suites. |
| 4 | A domain exception gives RFC 9457 with a stable `code` and `trace_id`; a forced 500 leaks no stack trace | ✅ | `ProblemDetailsTest`: "renders a domain rule violation as RFC 9457 problem details with a trace id", "hides internals of unexpected errors behind a generic 500", "hides internals even when debug mode is on". |
| 5 | CSP, HSTS, nosniff, Referrer-Policy and Permissions-Policy headers | ✅ | `SecurityHeadersTest`: "sends every security header with the exact value" and "…on error responses outside any route". e2e `headers.spec.js`: "the SPA response carries the security headers" and "no CSP or Trusted Types violations while using the gallery". |
| 6 | An unknown JSON field on a sample FormRequest returns 422 | ✅ | `StrictRequestTest`: "rejects an unknown top-level field with 422", plus nested fields, query parameters, and "cannot be switched off by a subclass attribute". |
| 7 | Idempotency replays for the same key and body, and gives 422 for the same key with a different body | ✅ | `IdempotencyTest`: "replays the stored response…", "rejects the same key with a different body with 422 IDEMPOTENCY_KEY_REUSED", and "answers 409 IDEMPOTENCY_IN_PROGRESS…". `IdempotencyConcurrencyTest` proves that of two concurrent first requests exactly one runs the handler. |
| 8 | `AuditLogger` writes a hash-chained row; `audit:verify` passes; one tampered row fails verify and is named | ✅ | `AuditLoggerTest`. `AuditVerifyTest`: "passes an intact chain…", "names the row whose content was changed", "names the row after a deleted one", "reports a deleted last row as a head mismatch". `AuditConcurrencyTest` covers parallel writers. |
| 9 | `html` neutralises every XSS payload; ESLint bans the HTML sinks outside `core/html.js` | ✅ | `html.test.js` covers the payload list, attribute breakouts, URL sanitising, `on*` attributes and script/style contexts. `tests/eslint-bans.test.js`: "reports innerHTML, outerHTML, insertAdjacentHTML and document.write" and "allows the sink inside core/html.js only". |
| 10 | The schema-lint test passes, and `app_rw` gets an error on `UPDATE aud_logs` | ✅ | `SchemaLintTest` (01b §10) and `SchemaLinterRulesTest` (each rule fires where it should). `DbGrantsTest`: "denies app_rw UPDATE on aud_logs" and "denies app_rw DELETE on aud_logs". |
| 11 | CI green, Deptrac 0 violations, and the arch test fails if a Domain class imports Laravel | ✅ local | `make ci` (§2). Deptrac: "Violations 0". `make arch-canary` plants a Laravel import in a Domain class and a cross-module import, and both checks fail as they should. There is no GitHub remote yet, so the workflow has not run on GitHub. |
| 12 | Initial JS ≤ 150 KB gzipped | ✅ | `npm run size`: "Initial JS is 7.2 KB gzipped (budget 150 KB)". |

## 2. Controls

| Control | Status | Evidence |
|---|---|---|
| AC-01 Deny by default | ✅ | `RoutePermissionTest`: "finds no API route without a permission" and "reports an API route that has no permission middleware". `DenyAllPermissionChecker` is bound until Spec 05. Public routes are listed in `config/api.php`. |
| VAL-02 Parameterised queries, whitelisted sort | ✅ | Query builder bindings only. The two raw statements (`db:grants`, which takes a regex-validated name, and the linter's information_schema reads) are justified in code. `ListQuerySpec` whitelists sort, filter and search fields. Semgrep `p/php` and OWASP rules: 0 findings. |
| VAL-03 Output encoding and CSP | ✅ | The `html` template, the ESLint sink ban and Trusted Types (`require-trusted-types-for 'script'`). The exact CSP from 03 comes from both Laravel and nginx. e2e records no CSP violations. |
| VAL-04 Security headers | ✅ | See criterion 5. COOP is `same-origin`, `server_tokens` is off and `X-Powered-By` is hidden. |
| LOG-01 Audit trail, append-only | ✅ | `aud_logs` holds who, what, when, where, outcome, reason and a redacted diff (`ClassificationRegistry`). `app_rw` has no UPDATE or DELETE on it (`DbGrantsTest`), and there is no API that writes to it. |
| LOG-02 Tamper evidence | ⚠️ partial | The hash chain and `audit:verify` are done. The daily export to versioned S3 is planned for Spec 06/13 (it needs the S3 bucket and scheduler on AWS). |
| LOG-04 Structured logs without PII or secrets | ✅ | JSON logs with `trace_id` (`LoggingTest`). Secrets and card-like digit runs are redacted. **Fixed in review:** failed-query messages carried bound values; see §4. CloudWatch shipping and retention come in Spec 13. |
| CRY-04 Secrets management | ⚠️ partial | No secrets in git: `.env` is generated by `make setup`, and Gitleaks scans the full history clean. `APP_PREVIOUS_KEYS` is wired (`config/app.php` `previous_keys`). SSM Parameter Store and the rotation runbook come in Spec 13. |
| CRY-05 Secret scanning | ✅ | Gitleaks runs in CI over the full history and in the pre-commit hook. The hook now also works in git worktrees: verified by staging a synthetic token, which was blocked. |
| SDLC-01 Branch protection | ⚠️ documented | ADR 015 and `docs/runbooks/repo-settings.md`. It can't be applied until a GitHub remote exists. |
| SDLC-02 CI gates | ✅ local | Tests, Larastan (PHPStan), Deptrac, ESLint, `tsc --noEmit`, Semgrep, Gitleaks, `composer audit`, `npm audit --omit=dev`, the OpenAPI drift check and Spectral. The ZAP baseline arrives with Spec 13. |
| SDLC-03 Dependency hygiene | ✅ | Lockfiles are committed, and Dependabot runs weekly with a 7-day cooldown. Actions are SHA-pinned and tool images digest-pinned. **License check (manual, one-off):** 79 Composer production packages are MIT, BSD or Apache. The only GPL entries are `nette/schema` and `nette/utils`, which are dual-licensed BSD-3-Clause and used under BSD. There are no npm runtime dependencies, and the 177 npm dev packages are all permissive or MPL-2.0. An automated license gate would need a new tool and an ADR. |

## 3. Test and analysis output (summarised)

| Gate | Result |
|---|---|
| Pint | 183 files pass |
| PHPStan | No errors |
| Deptrac | 0 violations |
| Pest | 416 tests, 1145 assertions; Domain and Application coverage 100.0% (gate ≥ 80%) |
| Vitest | 25 files, 357 tests |
| ESLint, `tsc`, Prettier | Clean |
| Build | 7.2 KB initial JS gzipped; CSS 8.5 KB gzipped |
| Spectral and `api:drift` | Clean; "No drift: 2 operations match the OpenAPI document." |
| Migrations | `migrate:fresh`, rollback, then migrate again, as `app_migrator` |
| Semgrep | 0 findings (0 blocking) |
| Gitleaks | No leaks (full history) |
| `composer audit`, `npm audit` | 0 vulnerabilities |
| Playwright with axe, 9 projects | 315 passed, 27 skipped (tests for other widths), 0 failed (run at 23:20 UTC, Nov 29). See the note below. |
| Arch canary | Both planted violations were caught |
| Fresh clone | See below |

**Which commits these runs cover.**
- The PHP, JS, OpenAPI, migrations and security rows come from the last `make ci` run, which tested commit `5619cdf`.
- Two later fixes went in afterwards:
  - The logging fix: its test file (6 tests) and PHPStan were run on their own.
  - The MySQL init fix: proven by the fresh clone.
- Neither later fix touches the frontend, so the clean Playwright run (taken after the CSS changes) still covers the current UI.
- Rerun `make ci` once the host is quiet.

**Final run on `6877dc6` (after the focus fix).**
- Pint, PHPStan, Deptrac, Pest (417 tests), Vitest (361), lint, types, build, Spectral, `api:drift`, migrations, Semgrep, Gitleaks and both audits passed.
- In the Playwright matrix, all 6 Chromium projects (234 tests, including the new focus-outline test) passed.
- The run then stopped at WebKit's first test, which took 3 minutes against a 30-second timeout.
- `vmstat` showed 77% CPU steal time: this machine is a virtual machine, and its hypervisor was taking most of the CPU. Earlier clean runs passed WebKit and Firefox.
- A full matrix run needs a host without heavy steal time, or GitHub CI.

**Playwright note.**
- The matrix runs one browser at a time by default (`E2E_WORKERS` raises it), because the Docker VM on this machine has 2.6 GiB.
- A later full run, while other local stacks were running at a load average of about 12, had tests take 2 to 6 minutes against a 30-second timeout. Those runs failed through starvation, not assertions. The same tests pass when the host is not overloaded.
- During one of these runs the MySQL container was killed (exit 137) because the VM ran out of memory.

**Fresh clone.**
- **Steps:** a clean clone of the branch under its own Compose project ran `make setup`, `make up`, `make install`, `make fresh` and `make build`.
- **Bug found and fixed:** the first attempt failed. The MySQL init script's unquoted heredoc ran the backticks around `erp\_test%` as a shell command, so a new data volume could not initialise. The running stack never showed this because its volume predates that line. Fixed in `92d9e11`.
- **Rerun:** succeeded, and `curl -sk https://localhost/api/v1/health` returned `{"status":"ok","version":"0.1.0"}`.
- **Console check:** a one-off Playwright check of `/`, `/404`, an unknown path and `/500?trace_id=…` in Chromium 1366 and Firefox 1920 found no console errors and no page errors.
  - Firefox logs one warning of its own: its bounce-tracker protection flags the test host `nginx`.
  - Some repeats timed out under the host load described above.

## 4. Reviews

### Security review

| # | Severity | Finding | Status |
|---|---|---|---|
| S1 | 🟡 Medium | A failed query was logged with its bound values. Laravel puts them into the `QueryException` message, and MySQL quotes them again in its own text ("Duplicate entry 'x'"). Once Spec 05/07 add personal data, emails and names would reach the logs (LOG-04). | **Fixed** test-first: `LoggingTest` "keeps bound values and quoted literals of a failed query out of the log (LOG-04)". `RedactSecretsProcessor::safeDatabaseMessage`. |
| S2 | 🟢 Low | `/health/ready` trusts `REMOTE_ADDR`. That is correct now (nginx talks to PHP-FPM over FastCGI), and a test proves `X-Forwarded-For` is ignored. Behind the AWS load balancer, the real client IP must come from nginx `real_ip` limited to the load balancer's subnet, never from trusting forwarded headers wholesale. | Spec 13 |
| S3 | 🟢 Low | A request that crashes the PHP worker mid-handler (not an exception) leaves its idempotency key "in progress" for 24 hours, so a retry with the same key gets 409. This affects only that user and that key; a new action gets a new key. | Accepted; documented |
| S4 | ℹ️ Info | `app_readonly` can read `sys_idempotency_keys.response_body` and `failed_jobs.payload`, as 01b allows. These may hold personal data once modules exist. | Revisit in Spec 12 (privacy) |

What is handled well:
- Trace IDs are generated by the server only.
- 500 responses are generic, even with debug on.
- No CORS.
- The idempotency claim is an atomic insert on a unique key.
- Audit writes are serialised with `FOR UPDATE` on a single head row.
- Least-privilege DB users over TLS.
- `db:grants` refuses to run in production.
- Test routes exist only in the `testing` environment.
- The frontend has no HTML sinks; URLs are sanitised and Trusted Types enforced.
- The API client is same-origin only.
- A 1 MB body limit, with a Problem Details 413 from nginx.
- Unknown hosts get no response, so the redirect never echoes a client-supplied host.

### Database review

No blocking findings. All tables follow 01b:
- prefixes;
- ULIDs as `CHAR(26)` ASCII binary;
- `DATETIME(6)` in UTC;
- CHECK constraints on `aud_logs.outcome` and the single head row;
- unique keys where the rules need them;
- every migration reversible (verified by `ci-migrations`).

Notes for later:
- D1: `PurgeIdempotencyKeys` deletes in one statement. If the table grows large, delete in batches.
- D2: UUID idempotency keys are case-sensitive in storage (`ascii_bin`), while validation accepts either case. Clients generate keys in one case, so this is harmless; normalising to lower case would be cleaner.
- D3: see S4.

### Accessibility review

Automated checks (axe, the 44px target check, no horizontal overflow at 320px, keyboard paths for the shell, drawer, modal, confirm, tabs and pagination) pass in all 9 projects.

Contrast check by hand:

| Element | Colours | Ratio | Need | Result |
|---|---|---|---|---|
| Body text `--text` | #4e5864 on #fff | > 7:1 | 4.5:1 | ✅ |
| Muted text `--text-muted` | #636e80 on #fff / #f2f6ff | 5.16 / 4.76 | 4.5:1 | ✅ |
| Link `--text-link` | #2261fa on #fff / #f2f6ff | 5.05 / 4.67 | 4.5:1 | ✅ |
| Focus ring alone (before the fix) | 3px #2261fa at 35% on #fff | 1.67 (dark mode 1.44) | 3:1 (1.4.11) | ❌, then fixed |
| **Focus outline `--focus-outline`** (fix) | solid 2px #2261fa / #7ea4ff | 4.67 or more light / 5.9 or more dark | 3:1 | ✅ |

- **A1 (major): fixed with the owner's approval.** The design-system ring alone failed WCAG 1.4.11. Every focusable element now gets a solid 2px outline in `--focus-outline` (the link colour), and the soft halo is kept (ADR 008 amendment). Covered by `styles.test.js` (rules plus a contrast check against every surface token) and the e2e test "keyboard focus shows a solid 2px outline in both themes".
- Reduced motion, forced colours, focus not hidden under sticky bars, and the skip link are all in place.

## 5. STRIDE: new surface

| Threat | Health endpoints | Idempotency store | Audit chain | Static hosting (nginx) |
|---|---|---|---|---|
| **S**poofing | `/ready` checks `REMOTE_ADDR`, never forwarded headers | Keys are scoped per user (user ULID plus key) | Actor comes from the server-side resolver | TLS only; HTTP redirects only for known hosts |
| **T**ampering | Read-only | Request hash rejects a reused key with a different body (422) | SHA-256 chain, `audit:verify`, and no UPDATE/DELETE grant | Immutable fingerprinted assets; CSP and Trusted Types |
| **R**epudiation | — | Rows record method, path and time | Who, what, when, where and outcome for every event | Access logs (shipped to CloudWatch in Spec 13) |
| **I**nformation disclosure | `/health` shows status and version only; `/ready` returns 404 to strangers; failures name the check, not the error | Rows purged after 24 h; replayed only to the same user | Sensitive fields redacted by classification; `prev_hash` hidden from `app_readonly` | `server_tokens off`; no source maps in production; gallery left out of production builds |
| **D**enial of service | `api` rate limiter | Bounded by the 1 MB body limit and the rate limiter; daily purge | Writers queue on one row lock (load-tested by `audit:test-burst`) | 1 MB body limit; static caching |
| **E**levation of privilege | No permissions involved | Runs after the permission middleware | `app_rw` cannot rewrite history; `app_readonly` cannot write | No server-side code execution for static paths; only `/api/` reaches PHP |

## 6. Known limitations

- There is no GitHub remote yet, so CI evidence is local (`make ci`) and branch protection is documented but not applied.
- LOG-02's daily S3 export, CloudWatch shipping, SSM secrets, the ZAP baseline and staging come in Spec 13 (staging per ADR 014).
- `/health/ready` behind a proxy needs nginx `real_ip` configured (Spec 13).
- The scheduler needs a `schedule:run` cron in production; the idempotency purge runs daily at 18:00 UTC.
- `SettingsChanged` is a plain event, not a `DomainEvent`. The audit store opens its own transaction rather than using `TransactionManager`. Console commands have no audit actor context yet.
- Idempotency replays restore the status and body but not other response headers (for example `ETag`). Replayed JSON keeps the stored byte order.
- In the scroll-table layout, long names in the sticky first column can cover the grid on phones. A wrapping cell style is deferred until a real page needs it.
- A toast shown while a modal is open sits under the modal's inert layer. The gallery closes the modal first; real pages should do the same until this is fixed.
- The local Docker VM (2.6 GiB) limits the e2e matrix to one worker; CI runners can raise `E2E_WORKERS`.
- The MySQL container has no restart policy, so after an out-of-memory kill it stays down until `make up`.

## 7. What Spec 05 needs

- Bind real `ActorResolver` and `PermissionChecker` implementations. These replace `NullActorResolver` and `DenyAllPermissionChecker` in `Modules\Shared\ModuleServiceProvider`.
- Add the Sanctum SPA cookie flow: the CSRF cookie route and the `__Host-` session cookie (ADR 004). The API client already sends `X-XSRF-TOKEN`.
- Fill in `frontend/src/core/session.js` (current user and permissions). The router and the shell's `setNav()` already filter by permission.
- Use the `login`, `mfa` and `password-reset` rate limiters that already exist. The `login` limiter keys on the `username` field; confirm the field name.
- Feed the Audit context provider with the actor and role once sign-in exists.
- Add the new endpoints to `docs/openapi.yaml`; `api:drift` and the route permission test enforce this.
