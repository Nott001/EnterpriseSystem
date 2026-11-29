# 04 — Foundation & Walking Skeleton

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 00–03 |
| **Modules touched** | Shared, Audit (write side), Settings (core), app glue, frontend core |
| **Controls** | VAL-02/03/04, LOG-01/02/04, CRY-04/05, SDLC-01/02/03, AC-01 (architecture test) |

## 1. Goal

A running, empty application that already enforces every standard: the module
system, the Shared kernel (money math), error format, security headers, audit
writing, the frontend core with safe rendering, shared calculation fixtures, and
a CI pipeline. **No business features yet.** Every later spec plugs into this.

## 2. In scope

1. **Repository and local environment**
   - Layout exactly as 01 §5.
   - `docker-compose.yml`: nginx (TLS with a local self-signed cert), php-fpm 8.3
     (OPcache on), mysql 8.0, mailpit, minio.
   - `Makefile` targets: `up`, `down`, `test`, `lint`, `analyse`, `fixtures`,
     `fresh` (migrate + seed).
2. **Laravel install and module loader**
   - `ModuleLoader` discovers `modules/*/ModuleServiceProvider.php`.
   - Each provider registers routes (prefixed `/api/v1`), migrations, bindings
     and listeners.
   - Empty module folders for all modules in 01 §2, each with a provider and a
     README stating what it owns.
3. **Shared kernel** (`modules/Shared`), all with unit tests:
   - `Math::divRoundHalfUp(int $num, int $den): int`: half away from zero;
     throws on `$den == 0`; overflow-safe (uses `intdiv` and remainder;
     arbitrary precision via `brick/math` only if values may exceed `PHP_INT_MAX`).
   - `Money` (integer centavos, currency PHP): `add`, `subtract`,
     `multiplyQty(int)`, `applyRate(Rate)` (uses `divRoundHalfUp(x × ppm, 1_000_000)`),
     `isNegative`, `format()`. Immutable.
   - `Rate` (ppm int, 0…1,000,000 unless explicitly allowed), `Hours` (×100 int).
   - `Ulid` value object and generator; `Clock` interface plus `SystemClock` and
     `FrozenClock`.
   - `DomainEvent` base, `EventBus` interface (Laravel dispatcher adapter),
     `TransactionManager` interface.
   - Exceptions: `DomainRuleViolation(code, message, context)`, `NotFound`,
     `Forbidden`, `Conflict`, `PreconditionFailed`.
   - `Paginator` DTO and `ListQuery` (validated page/sort/filter parsing with
     whitelists).
4. **HTTP platform**
   - `/api/v1` router, JSON-only middleware (415), request-ID / `trace_id`
     middleware, unknown-field rejection support in a base FormRequest.
   - Problem Details exception renderer (02 §4) covering validation, domain,
     auth, 404, 405, 429 and 500 (generic).
   - Security headers middleware (VAL-03/04; CSP set by nginx for static assets
     and by the app for API responses).
   - Rate limiter definitions (02 §6).
   - `Idempotency-Key` middleware plus `sys_idempotency_keys` table (02 §5).
   - `If-Match` / ETag helper trait for Resources and controllers.
   - `GET /api/v1/health`, `GET /api/v1/health/ready` (02 §8).
5. **Audit module (write side)**
   - `aud_logs` and `aud_chain_head` tables, `AuditLogger` contract and
     implementation, hash chain (LOG-02) serialized by locking the chain head row.
   - Redaction using a field classification map registered by modules.
   - Command `audit:verify`.
   - DB users and grants per `01b` §7 in `infra/db/grants.sql`; `app_rw`
     has **INSERT/SELECT only** on append-only tables such as `aud_logs`.
6. **Settings module (core)**
   - `sys_settings` table (group, key, typed JSON value, version, updated_by).
   - `SettingsReader` with request-level cache, and a `SettingsSchema` registry
     where modules declare their keys, types, defaults and bounds.
   - No UI yet (spec 06).
7. **Frontend core** (`frontend/src/core`, `components`)
   - `html.js`: an escaping tagged template plus a Trusted Types policy. Unit
     tests with XSS payloads (`<img onerror>`, `javascript:` URLs, attribute
     breakouts).
   - `router.js` with guards, lazy pages, 404.
   - `api-client.js` (02 behaviors: CSRF, Problem Details → `ApiError`, 401/419/429
     handling, idempotency keys).
   - `money.js` and `rate.js` (mirrors of `divRoundHalfUp`, format, parse).
   - `forms.js`, `session.js` (stub until spec 05), `store.js`, `events.js`.
   - Components: `app-shell` (empty nav), `app-toast`, `app-modal`,
     `app-confirm`, `app-data-table` (server-side pagination/sort, empty and
     loading states, keyboard accessible), `app-form-field`, `app-money-input`
     (accepts `1,234.50`, emits centavos), `app-pagination`, `app-tabs`.
   - Error pages: 401, 403, 404, 419, 429, 500. `print.css` base.
   - Design tokens (`tokens.css`): neutral theme, focus ring, spacing scale,
     typography; respects `prefers-reduced-motion` and `prefers-color-scheme`.
8. **Shared fixtures harness**
   - `/shared/fixtures/<domain>/*.json` format: `{ "name", "rule_set"?, "input", "expected" }`.
   - A Pest dataset loader and a Vitest loader that run any calculator against
     all fixtures.
   - Seed one sample fixture set for `Money`/`divRoundHalfUp`.
9. **CI** (`.github/workflows/ci.yml`)
   - Jobs: PHP (pint --test, larastan, deptrac, pest with coverage ≥ 80% on
     `modules/*/Domain` and `Application`), JS (eslint, prettier --check,
     `tsc --noEmit`, vitest, vite build with a size budget), security (semgrep,
     gitleaks, composer audit, npm audit), OpenAPI lint (Spectral) and route
     drift check.
   - Branch protection documented in `docs/runbooks/repo-settings.md`.
10. **Architecture tests**
    - Deptrac rules from 01 §2.
    - A Pest arch test: no `Illuminate\*` in `*/Domain`.
    - A test that **every `/api/v1` route except health declares a permission**
      middleware (AC-01). Routes added in later specs are covered automatically.
    - The **schema-lint test** from `01b` §10 (runs after `migrate:fresh`;
      later specs' tables are covered automatically).
11. **Docs**
    - `docs/openapi.yaml` base (servers, security schemes, Problem schema,
      pagination schemas).
    - `docs/adr/001-modular-monolith.md`, `002-money-as-integers.md`,
      `003-vanilla-js-web-components.md`, `004-session-cookie-auth.md`.
    - `docs/specs-progress.md`, `docs/CHANGELOG.md`.

## 3. Out of scope

Authentication (05), any business module UI, AWS (13).

## 4. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `aud_chain_head` | single row: `last_log_id`, `last_hash` (locked FOR UPDATE per audit insert) |
| `aud_logs` | `id` BIGINT PK, `ulid`, `occurred_at`, `actor_user_id` NULL, `actor_role`, `action` (e.g. `employee.updated`), `subject_type`, `subject_id`, `outcome` (success/denied/failed), `ip`, `user_agent`, `terminal_id` NULL, `reason` NULL, `changes` JSON (redacted before/after), `prev_hash` CHAR(64), `hash` CHAR(64). Index (`subject_type`,`subject_id`), (`actor_user_id`,`occurred_at`), (`action`,`occurred_at`) |
| `sys_settings` | `group`, `key` (unique together), `value` JSON, `version` INT, `updated_by`, `updated_at` |
| `sys_idempotency_keys` | `key`, `user_id`, `method`, `path`, `request_hash`, `response_status`, `response_body` (no secrets), `created_at` (TTL 24 h, purged nightly) |
| framework | `sessions`, `cache`, `jobs`, `failed_jobs` |

## 5. Endpoints

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/health` | public | `{status, version}` |
| GET | `/health/ready` | localhost/monitor only | DB, storage, queue checks |

## 6. Acceptance criteria

- [ ] `make up && make fresh` serves the SPA at `https://localhost` and `/api/v1/health` returns 200.
- [ ] `divRoundHalfUp` test table passes in **both** PHP and JS:
      (5,2)→3, (−5,2)→−3, (4,2)→2, (7,3)→2, (8,3)→3, (1,1000000)→0, (500000,1000000)→1, (−500000,1000000)→−1.
- [ ] `Money(19100).multiplyQty(3).applyRate(Rate(300000))` = `17190` centavos.
- [ ] A domain exception yields an RFC 9457 body with a stable `code` and `trace_id`; a forced 500 leaks no stack trace (`APP_DEBUG=false` test).
- [ ] Responses carry the CSP, HSTS, nosniff, Referrer-Policy and Permissions-Policy headers.
- [ ] Sending an unknown JSON field to a sample FormRequest returns 422.
- [ ] Idempotency middleware replays the stored response for the same key + body, and returns 422 for the same key + different body.
- [ ] `AuditLogger` writes a hash-chained row; `audit:verify` passes; tampering one row in a test makes verify fail and name the row.
- [ ] `html` template neutralizes every XSS payload in the test list; ESLint bans `innerHTML`/`outerHTML`/`insertAdjacentHTML`/`document.write` outside `core/html.js`.
- [ ] The schema-lint test passes, and `app_rw` gets an error on `UPDATE aud_logs` (grants test).
- [ ] CI is green, Deptrac reports 0 violations, and the arch test fails if a Domain class imports Laravel.
- [ ] Initial JS bundle ≤ 150 KB gzipped.

## 7. Provides (for later specs)

- `Math`, `Money`, `Rate`, `Hours`, `Ulid`, `Clock`, `EventBus`, `TransactionManager`, exceptions, `ListQuery`, `Paginator`
- `AuditLogger`, classification/redaction registry, `SettingsReader` and `SettingsSchema`
- Problem Details renderer, idempotency and ETag helpers, rate limiters, permission-route arch test
- Frontend `html`, router, api-client, forms, money/rate, and base components
- Fixtures harness and CI pipeline
