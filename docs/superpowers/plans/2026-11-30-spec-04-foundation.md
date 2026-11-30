# Spec 04 — Foundation & Walking Skeleton Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A running, empty application that already enforces every standard: module system, Shared kernel (money math), Problem Details errors, security headers, idempotency, audit hash chain, settings core, safe frontend rendering, responsive shell and base components, shared calculation fixtures, and a CI pipeline. No business features.

**Architecture:** Modular monolith. Laravel 13 API under `/api/v1` in `backend/`, modules in `backend/modules/<Module>` with Domain / Application / Infrastructure / Http / Contracts / Database / Tests layers, boundaries enforced by Deptrac and Pest arch tests. Vanilla-JS SPA (ES2022 modules, light-DOM Custom Elements) in `frontend/`, built by Vite and served as static files by nginx on the same origin. Docker Compose mirrors production (nginx TLS, php-fpm, MySQL 8.4 with TLS and least-privilege users, Mailpit, MinIO).

**Tech Stack:** PHP 8.4, Laravel 13, MySQL 8.4, Pest, Larastan (level 8+), Deptrac, Pint; JavaScript ES2022 with JSDoc + `tsc --noEmit`, Vite, Vitest + happy-dom, Playwright + @axe-core/playwright, ESLint, Prettier, Spectral; Semgrep, Gitleaks, `composer audit`, `npm audit`.

**Spec:** `project-prompt-specs/04-foundation.md`, read with `00-MASTER-PROMPT.md`, `01-architecture.md`, `01b-database-standard.md`, `02-api-standard.md`, `03-security-compliance.md`, `design-system/pos-design-system.html`, and ADRs `docs/adr/005`–`016`.

## Global Constraints

- Every PHP file starts with `declare(strict_types=1);`. Classes are `final` by default; value objects are `readonly`. No `env()` outside `config/`. No `now()`/`Carbon::now()` in Domain; use `Clock`.
- No `Illuminate\*` import in any `modules/*/Domain` namespace.
- A module uses another module's `Contracts\` namespace only. Dependency rules exactly as `01` §2.
- Money: integer centavos, fields suffixed `_centavos`; rates: integer ppm (`_ppm`, 30% = `300000`); hours: integer ×100 (`_x100`). No floating point in money math in PHP or JS. Every division goes through `divRoundHalfUp` (half away from zero). Round each line, then sum.
- Display money as `₱1,234.50`; negative as `-₱1,234.50`; JS uses `Intl.NumberFormat('en-PH', {style:'currency', currency:'PHP'})`.
- Public IDs are ULIDs (`CHAR(26) ascii_bin`). Internal `id`s never leave the server. Timestamps UTC `DATETIME(6)`, ISO 8601 with offset in JSON.
- DB/JSON `snake_case`; PHP `PascalCase`; JS `camelCase`; JS files `kebab-case.js`; custom elements `app-*`.
- Column types and names: `01b` §3 aliases and §6.1 tables win over spec 04 §4 (so `actor_user_ulid`, `subject_ulid`, `trace_id`).
- Forbidden column types: `FLOAT`, `DOUBLE`, `DECIMAL`, MySQL `ENUM`/`SET`, `TIMESTAMP`, 3-byte `utf8`.
- API: base `/api/v1`, JSON only (`application/json; charset=utf-8`, else 415), unknown fields → 422, errors as RFC 9457 `application/problem+json` with stable `code` and `trace_id`, 500s carry a generic message plus `trace_id` only.
- CSP for API responses exactly: `default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://{MEDIA_CDN}; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; require-trusted-types-for 'script'`. nginx sends the same CSP for static files. Plus `Strict-Transport-Security: max-age=31536000; includeSubDomains`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(), microphone=(), geolocation=()`, `Cross-Origin-Opener-Policy: same-origin`.
- Because of `style-src 'self'`, templates never contain `style="…"` attributes or `<style>` blocks; set styles through classes or CSSOM (`el.style.x = …`).
- ESLint bans `innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write` everywhere except `frontend/src/core/html.js`.
- Initial JS bundle ≤ 150 KB gzipped.
- UI: mobile-first `min-width` breakpoints at `720`, `1100`, `1280`, `1600`; every interactive element ≥ 44×44 CSS px (inline text links inside running text excepted, per WCAG 2.5.8); WCAG 2.2 AA; `prefers-reduced-motion` and `prefers-color-scheme` respected; design-system role tokens only (no raw hex in component CSS).
- Copy: English, sentence case, verb-first button labels, plain actionable errors that never leak internals.
- No secrets in git (`.env.example` only). Synthetic data only.
- Environments: `erp_dev` (local), `erp_test` (tests/CI), production later. App connects as `app_rw`; migrations as `app_migrator`; TLS required for every MySQL connection, server certificate verified.

## Review Focus

1. **Double-submitted requests with the same `Idempotency-Key` arriving concurrently** (a double-tapped button): the handler must run exactly once; the second request gets `409 IDEMPOTENCY_IN_PROGRESS` or the replayed response, never a second execution. Pinned in Task 7.
2. **Concurrent audit writes from two connections:** the chain must stay linear (no two rows sharing a `prev_hash`) and `audit:verify` must pass afterwards. Pinned in Task 8.
3. **Messy money input pasted by users:** `₱ 1,234.5`, ` 12 `, `1.234,50`, `1e3`, `１２３` (full-width digits), `--5`, `0.005`, empty string. Each is either normalised to the obvious centavo value or rejected with a reason; none silently becomes a wrong number. Pinned in Task 9.
4. **Values near integer limits:** `divRoundHalfUp`/`applyRate` with operands whose product exceeds `PHP_INT_MAX` or `Number.MAX_SAFE_INTEGER` must throw an overflow error, never return a float-rounded result. Pinned in Tasks 5 and 9.
5. **Long unbroken strings at 320px** (a 60-character name with no spaces in a table card, toast, modal title or form error): the page must not scroll horizontally and text must wrap or ellipsize with the full value available. Pinned in Task 11.

---

## Execution waves and ownership

| Wave | Tasks | Who | Notes |
|---|---|---|---|
| 1 (sequential) | 1, 2, 3, 4 | Lead (me) | Environment, Laravel + module system + shared contracts + tooling, migrations + grants + schema lint, frontend tooling + `html.js` |
| 2 (parallel, max 4) | 5, 6+7, 8, 9 | Subagents A, B, C, D, each in its own worktree branched from `spec/04-foundation` | Owned paths listed per task; nobody edits another task's paths or any Wave 1 file |
| 3 | 10 | Subagent E | Starts after Task 9 merges (consumes `money.js`, `a11y.js`, `events.js`) |
| 4 | 11 | Subagent F | Starts after Task 10 merges (embeds `<app-pagination>`, uses tokens and modal styles) |
| 3–4 (alongside) | 12 | Lead | OpenAPI, drift check, arch tests and CI can be written while Tasks 10–11 run; the final `make ci` waits for Task 11 |
| 5 (sequential) | 13 | Lead | Docs, full verification, reviews, report |

Before merging any worktree branch: run its tests plus the full suite on the merged result, and review the diff. No push, PR or merge to `main` without the owner's approval.

---

### Task 1: Repository and local environment

**Owner:** Lead.

**Files:**
- Create: `docker-compose.yml`, `Makefile`, `.env.example`, `.editorconfig`, `README.md`
- Create: `infra/php-fpm/Dockerfile`, `infra/php-fpm/php.ini`, `infra/php-fpm/opcache.ini`
- Create: `infra/nginx/default.conf`, `infra/nginx/security-headers.conf`, `infra/nginx/problem-413.json`
- Create: `infra/mysql/my.cnf`, `infra/mysql/init/01-databases-and-users.sh`
- Create: `infra/scripts/make-certs.sh`
- Create: `frontend/dist-placeholder/index.html` (temporary page until Task 4 builds the SPA)

**Interfaces:**
- Produces: compose services `nginx`, `php`, `mysql`, `mailpit`, `minio`, `node` (tooling, profile `tools`), `playwright` (profile `tools`); Make targets `setup`, `certs`, `up`, `down`, `fresh`, `test`, `lint`, `analyse`, `fixtures`, `dev`, `build`, `e2e`, `grants`, `hooks`, `ci` (later tasks fill in the commands behind them); env names `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`/`DB_PASSWORD` (app_rw), `DB_MIGRATOR_USERNAME`/`DB_MIGRATOR_PASSWORD`, `DB_SSL_CA`, `MYSQL_ROOT_PASSWORD`, `APP_NAME`, `COMPANY_NAME`, `APP_DOMAIN`, `MEDIA_CDN`, `APP_VERSION`, `HEALTH_MONITOR_IPS`.

- [ ] **Step 1: Write `infra/scripts/make-certs.sh`.** Uses `openssl` only. Creates `infra/certs/dev-ca.{key,crt}` (10-year dev CA), `infra/certs/localhost.{key,crt}` with SAN `DNS:localhost, DNS:nginx, IP:127.0.0.1`, and `infra/certs/mysql-server.{key,crt}` with SAN `DNS:mysql`, all signed by the dev CA. Idempotent: skips files that exist. `infra/certs/` is git-ignored.
- [ ] **Step 2: Write `docker-compose.yml`.** Images pinned by tag+digest: `nginx:1.28-alpine`, `mysql:8.4`, `axllent/mailpit`, `cgr.dev/chainguard/minio@sha256:<digest at time of writing>`, `node:22-alpine`, `mcr.microsoft.com/playwright:<version matching the npm package>`. `php` builds `infra/php-fpm/Dockerfile` (`php:8.4-fpm-alpine` + `pdo_mysql`, `intl`, `opcache`, `pcov`, `zip`, `bcmath`; Composer copied from `composer:2`). nginx publishes `443:443` and `80:80` (80 only redirects to https). MySQL is not published to the host by default.
- [ ] **Step 3: Write `infra/mysql/my.cnf`** with exactly: `require_secure_transport=ON`, `sql_mode=STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION`, `default_time_zone='+00:00'`, `character_set_server=utf8mb4`, `collation_server=utf8mb4_0900_ai_ci`, `log_bin_trust_function_creators=0`, `slow_query_log=1`, `long_query_time=0.5`, `ssl_ca/ssl_cert/ssl_key` pointing at the mounted dev certs.
- [ ] **Step 4: Write `infra/mysql/init/01-databases-and-users.sh`.** Creates databases `erp_dev`, `erp_test` (`utf8mb4` / `utf8mb4_0900_ai_ci`) and users `app_migrator`, `app_rw`, `app_readonly` with passwords from env, `REQUIRE SSL`. Grants to `app_migrator`: all DDL+DML on both schemas, no `GRANT OPTION`, no `SUPER`. Grants for `app_rw`/`app_readonly` come from `infra/db/grants.sql` (Task 3), not here.
- [ ] **Step 5: Write `infra/nginx/default.conf`.** TLS 1.2+ with the dev cert; `location /api/` → php-fpm (`backend/public/index.php`), `client_max_body_size 1m`, `error_page 413` returns `infra/nginx/problem-413.json` as `application/problem+json`; `location /` serves `frontend/dist` with SPA fallback to `/index.html`; hashed assets get `Cache-Control: public, max-age=31536000, immutable`, `index.html` gets `no-cache`; `include security-headers.conf` in every location (CSP with `MEDIA_CDN` substituted via `envsubst` template).
- [ ] **Step 6: Write `.env.example`** with every variable above, synthetic defaults from ADR 016, and empty passwords marked `# set by make setup`. Write `make setup`: runs `make certs`, copies `.env.example` → `.env` if absent, fills random passwords with `openssl rand -hex 24`.
- [ ] **Step 7: Verify the environment.**
  Run: `make setup && make up && curl -sk -o /dev/null -w '%{http_code}' https://localhost/`
  Expected: `200` (placeholder page).
  Run: `docker compose exec mysql mysql -uapp_migrator -p"$DB_MIGRATOR_PASSWORD" --ssl-mode=DISABLED -e 'select 1'`
  Expected: fails with `ERROR 3159 (HY000): Connections using insecure transport are prohibited`.
- [ ] **Step 8: Commit.** `git commit -m "chore(env): docker compose, TLS, MySQL 8.4 users and Makefile"`

---

### Task 2: Laravel 13, module loader, Shared contracts and PHP tooling

**Owner:** Lead.

**Files:**
- Create: `backend/` via `composer create-project laravel/laravel backend "^13.0"`; remove the default `users`/`password_reset_tokens` migration, `resources/views/welcome.blade.php`, the backend `package.json`/`vite.config.js`, and the web routes' default content
- Create: `backend/app/Providers/ModuleLoader.php`
- Create: `backend/modules/{Shared,Identity,Audit,Settings,Employees,Catalog,Sales,Payroll,Reporting,Privacy}/ModuleServiceProvider.php` and `README.md` each (README: what the module owns, its table prefix, the spec that fills it)
- Create: `backend/modules/Shared/Domain/Exceptions/{AppException,DomainRuleViolation}.php`, `backend/modules/Shared/Application/Exceptions/{NotFound,Forbidden,Conflict,PreconditionFailed,PreconditionRequired,InvalidQueryParameter}.php`
- Create: `backend/modules/Shared/Domain/{Ulid,Clock,FrozenClock,DomainEvent}.php`, `backend/modules/Shared/Domain/UlidGenerator.php` (interface)
- Create: `backend/modules/Shared/Application/{EventBus,TransactionManager,ActorResolver,PermissionChecker}.php` (interfaces)
- Create: `backend/modules/Shared/Infrastructure/{SystemClock,SymfonyUlidGenerator,NullActorResolver,DenyAllPermissionChecker}.php`
- Create: `backend/modules/Shared/Infrastructure/Database/SchemaMacros.php`
- Create: `backend/database/migrations/0001_01_01_000000_create_framework_tables.php`
- Modify: `backend/config/database.php` (connections `mysql` = app_rw, `migrator` = app_migrator, both TLS with `PDO::MYSQL_ATTR_SSL_CA` and `PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true`, collation `utf8mb4_0900_ai_ci`), `backend/config/app.php` (`version`, `company_name`, `domain`, `media_cdn`), `backend/bootstrap/providers.php`
- Create: `backend/pint.json`, `backend/phpstan.neon` (level 8, Larastan), `backend/deptrac.yaml`, `backend/phpunit.xml`, `backend/tests/Pest.php`, `backend/tests/TestCase.php`
- Test: `backend/modules/Shared/Tests/Unit/UlidTest.php`, `backend/modules/Shared/Tests/Unit/FrozenClockTest.php`, `backend/tests/Feature/ModuleLoaderTest.php`

**Interfaces:**
- Produces (PHP namespace root `Modules\` → `backend/modules/`):
  - `abstract class Modules\Shared\Domain\Exceptions\AppException extends \RuntimeException { public function __construct(string $errorCode, string $message, array $context = []); public function errorCode(): string; public function context(): array; }`
  - `final class DomainRuleViolation extends AppException` (→ 422), and in `Modules\Shared\Application\Exceptions`: `NotFound` (404, default code `NOT_FOUND`), `Forbidden` (403, `FORBIDDEN`), `Conflict` (409), `PreconditionFailed` (412, `ETAG_MISMATCH`), `PreconditionRequired` (428), `InvalidQueryParameter` (400, `INVALID_QUERY_PARAMETER`), all extending `AppException`.
  - `final readonly class Ulid { public function __construct(public string $value); public static function isValid(string $v): bool; public function equals(Ulid $o): bool; public function __toString(): string; }` — 26 chars Crockford base32 (`[0-9A-HJKMNP-TV-Z]{26}`), uppercase only, first char ≤ `7`; invalid → `DomainRuleViolation('INVALID_ULID', …)`.
  - `interface UlidGenerator { public function generate(): Ulid; }`; `SymfonyUlidGenerator` uses `Symfony\Component\Uid\Ulid`.
  - `interface Clock { public function now(): \DateTimeImmutable; }` (always UTC); `SystemClock`; `final class FrozenClock implements Clock { public function __construct(\DateTimeImmutable $at); public function advance(string $modifier): void; }`.
  - `abstract readonly class DomainEvent { public function __construct(public Ulid $eventId, public \DateTimeImmutable $occurredAt); abstract public function name(): string; }`
  - `interface EventBus { public function publish(DomainEvent ...$events): void; }`
  - `interface TransactionManager { public function run(callable $work): mixed; public function afterCommit(callable $callback): void; }`
  - `interface ActorResolver { public function currentUserUlid(): ?string; public function currentRoles(): array; }` → `NullActorResolver` (null / `[]`) until spec 05.
  - `interface PermissionChecker { public function allows(string $permission): bool; }` → `DenyAllPermissionChecker` until spec 05.
  - Blueprint macros (registered by `SchemaMacros::register()` in the Shared provider): `ulidPublic()` (column `ulid`, CHAR(26) ascii_bin, unique `uq_<table>_ulid`), `xref(string $col, bool $nullable = false)`, `code(string $col, int $len)`, `str(string $col, int $len)`, `money(string $col, bool $nonNegative = false)`, `rate(string $col)`, `hours(string $col)`, `ts(string $col)` (DATETIME(6)), `boolFlag(string $col, bool $default = false)`, `hash64(string $col)`, `ip(string $col)`, `userAgent(string $col)`, `stamps()`; plus `SchemaMacros::check(string $table, string $name, string $expression): void` (adds `chk_<table>_<name>` via `ALTER TABLE … ADD CONSTRAINT … CHECK (…)`).
  - `ModuleLoader` registers every `modules/*/ModuleServiceProvider.php`; each provider loads `Http/routes.php` (if present) under prefix `api/v1` with middleware group `api.v1`, and `Database/Migrations`.

- [ ] **Step 1: Install Laravel 13 and strip defaults** (list in Files). Add PSR-4 `"Modules\\": "modules/"` to `backend/composer.json`. Add dev deps `pestphp/pest`, `larastan/larastan`, `deptrac/deptrac`, `laravel/pint`; require `symfony/uid`.
- [ ] **Step 2: Write the failing tests.**
  `UlidTest`: `it('accepts a valid ULID')` with `01JD5Z8Q3N4M6P7R8S9T0V1W2X`; `it('rejects lowercase, wrong length, I/L/O/U and a first char above 7')` each throwing `DomainRuleViolation` with `errorCode() === 'INVALID_ULID'`.
  `FrozenClockTest`: `now()` returns the constructed instant in UTC; `advance('+15 minutes')` moves it.
  `ModuleLoaderTest`: `expect(app()->getProviders(Modules\Audit\ModuleServiceProvider::class))->not->toBeEmpty()` for all ten modules; a route defined in a module `Http/routes.php` is mounted under `/api/v1`.
- [ ] **Step 3: Run tests to verify they fail.** Run: `make test` → FAIL (classes missing).
- [ ] **Step 4: Implement** the classes and macros in the Interfaces block; write `0001_01_01_000000_create_framework_tables.php` creating `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` with Laravel's columns except `failed_jobs.failed_at` as `DATETIME(6)` (no `TIMESTAMP` anywhere).
- [ ] **Step 5: Configure tooling.** `phpstan.neon`: level 8, paths `app`, `modules`. `deptrac.yaml`: one layer per module plus `<Module>Contracts` layers and an `App` layer; rules exactly `01` §2 (Shared ← everyone; Identity → Shared, AuditContracts, SettingsContracts; Employees → IdentityContracts, AuditContracts, SettingsContracts; Catalog → same as Employees; Sales → CatalogContracts, IdentityContracts, EmployeesContracts, AuditContracts, SettingsContracts; Payroll → EmployeesContracts, IdentityContracts, AuditContracts, SettingsContracts; Reporting, Privacy → all `*Contracts`; Audit, Settings → Shared only; App → Shared and all `*Contracts`). `phpunit.xml`: coverage source `modules/*/Domain`, `modules/*/Application`; env `DB_DATABASE=erp_test`, `APP_DEBUG=false`. `TestCase::migrateFreshUsing()` adds `'--database' => 'migrator'`.
- [ ] **Step 6: Run tests and gates.** Run: `make test && make analyse` → PASS; Deptrac `0 violations`, PHPStan `No errors`.
- [ ] **Step 7: Commit.** `git commit -m "feat(platform): Laravel 13, module loader, Shared contracts and PHP tooling"`

---

### Task 3: Spec 04 migrations, DB grants, schema lint and grants tests

**Owner:** Lead (migrations are lead-owned).

**Files:**
- Create: `backend/modules/Audit/Database/Migrations/2026_11_30_000001_audit_create_aud_logs.php`
- Create: `backend/modules/Audit/Database/Migrations/2026_11_30_000002_audit_create_aud_chain_head.php`
- Create: `backend/modules/Settings/Database/Migrations/2026_11_30_000003_settings_create_sys_settings.php`
- Create: `backend/modules/Shared/Database/Migrations/2026_11_30_000004_shared_create_sys_idempotency_keys.php`
- Create: `infra/db/grants.sql` (template with `{{DB}}`), `backend/app/Console/Commands/ApplyDbGrants.php` (`db:grants {--database=}`, runs as root from `MYSQL_ROOT_PASSWORD`; local/CI only)
- Create: `backend/tests/Support/SchemaLinter.php`, `backend/tests/Support/SchemaViolation.php`
- Test: `backend/tests/Architecture/SchemaLintTest.php`, `backend/tests/Architecture/SchemaLinterRulesTest.php`, `backend/tests/Architecture/DbGrantsTest.php`, `backend/tests/Feature/MigrationRoundTripTest.php`

**Interfaces:**
- Consumes: Task 2 Blueprint macros, `migrator` connection.
- Produces: tables exactly as `01b` §6.1 for `aud_logs`, `aud_chain_head` (genesis row `id=1, last_log_id=0, last_hash=<64 zeros>` inserted by its migration), `sys_settings`, `sys_idempotency_keys`; `SchemaLinter::lint(string $schema): list<SchemaViolation>` where `SchemaViolation` has `table`, `column`, `rule` (string constants `NO_PRIMARY_KEY`, `BAD_PREFIX`, `FORBIDDEN_TYPE`, `BAD_CHARSET`, `CENTAVOS_NOT_BIGINT`, `PPM_NOT_INT_UNSIGNED`, `ULID_NOT_CHAR26_ASCII_BIN`, `FK_NOT_INDEXED`, `CROSS_MODULE_FK`, `PCI_PAYMENTS_COLUMN`, `FORBIDDEN_COLUMN_NAME`, `ENC_INDEXED`).

- [ ] **Step 1: Write the failing tests.**
  `SchemaLintTest`: after `migrate:fresh` on `erp_test`, `expect(SchemaLinter::lint('erp_test'))->toBe([])`.
  `SchemaLinterRulesTest`: on the `migrator` connection create throwaway tables in a scratch schema `erp_lint_scratch` that each break exactly one rule (`zz_float (id PK, amount FLOAT)` → `BAD_PREFIX` and `FORBIDDEN_TYPE`; `aud_bad_money (id PK, total_centavos INT)` → `CENTAVOS_NOT_BIGINT`; `aud_bad_ulid (id PK, ulid VARCHAR(26))` → `ULID_NOT_CHAR26_ASCII_BIN`; `aud_nopk (x INT)` → `NO_PRIMARY_KEY`; `aud_secret (id PK, card_number CHAR(16))` → `FORBIDDEN_COLUMN_NAME`; `aud_enc (id PK, tin_enc TEXT, INDEX (tin_enc(10)))` → `ENC_INDEXED`; a cross-prefix FK `hr_x.aud_id → aud_y.id` → `CROSS_MODULE_FK`; `pos_payments` with an extra column `pan_hash` → `PCI_PAYMENTS_COLUMN`) and assert each rule appears; drop the scratch schema afterwards.
  `DbGrantsTest`: on a connection as `app_rw`, `DB::connection('app_rw_probe')->update('UPDATE aud_logs SET reason = ? WHERE id = ?', ['x', 1])` throws `QueryException` with MySQL error `1142`; same for `DELETE FROM aud_logs`; `INSERT`+`SELECT` on `aud_logs` succeed; `UPDATE aud_chain_head` succeeds; and coverage: every non-framework, non-append-only table in `erp_test` has `UPDATE` for `app_rw` in `information_schema.TABLE_PRIVILEGES` (fails when a later spec forgets to grant a new table).
  `MigrationRoundTripTest`: `migrate:fresh` → `migrate:rollback` (all steps) → `migrate` exit 0 on the `migrator` connection.
- [ ] **Step 2: Run to verify failure.** Run: `make test` → FAIL (tables/linter missing).
- [ ] **Step 3: Implement migrations** using the macros, with every column, nullability, unique and index from `01b` §6.1, index names per `01b` §2 (`idx_aud_logs_occurred_at`, `idx_aud_logs_actor_user_ulid_occurred_at`, `idx_aud_logs_subject_type_subject_ulid`, `idx_aud_logs_action_occurred_at`, `uq_aud_logs_hash`, `uq_sys_settings_group_key`, `uq_sys_idempotency_keys_user_ulid_idem_key`, `idx_sys_idempotency_keys_created_at`) and checks (`chk_aud_logs_outcome` `outcome IN ('success','denied','failed')`, `chk_aud_chain_head_singleton` `id = 1`). Each has a working `down()`.
- [ ] **Step 4: Write `infra/db/grants.sql`** (idempotent; `{{DB}}` placeholder): `app_rw` gets `SELECT, INSERT` at schema level on `{{DB}}.*`, plus table-level `UPDATE, DELETE` on `aud_chain_head`, `sys_settings`, `sys_idempotency_keys`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`; nothing more on `aud_logs`. `app_readonly` gets `SELECT` on each table, excluding `_enc`/`_hash` columns via column-level grants where such columns exist (none yet). A header comment states: every new table must be added here in the same PR (`01b` §13). Implement `SchemaLinter` with `information_schema` queries and `db:grants`, which substitutes `{{DB}}` and executes as root. `make test` runs `migrate:fresh --database=migrator` then `db:grants --database=erp_test` before Pest. `make fresh` does the same against `erp_dev` and then `db:seed` (reference seeders only; none exist yet in Spec 04, so the seeder is an empty, idempotent `DatabaseSeeder`).
- [ ] **Step 5: Run tests.** Run: `make test` → PASS.
- [ ] **Step 6: Commit.** `git commit -m "feat(db): spec 04 tables, grants, schema lint and grants tests"`

---

### Task 4: Frontend tooling, entry page and safe `html` template

**Owner:** Lead (`html.js` is shared, security-critical code).

**Files:**
- Create: `frontend/package.json`, `frontend/package-lock.json`, `frontend/vite.config.js`, `frontend/eslint.config.js`, `frontend/.prettierrc.json`, `frontend/tsconfig.json` (`checkJs`, `strict`, `noEmit`), `frontend/vitest.config.js` (environment `happy-dom`)
- Create: `frontend/index.html`, `frontend/public/theme-boot.js`, `frontend/src/main.js`
- Create: `frontend/public/fonts/` (Inter 400/500/600/700/800 and JetBrains Mono 500/700 woff2, latin subset incl. `₱` U+20B1, plus `OFL.txt`), `frontend/public/icons.svg` (design-system symbols, `LICENSE-lucide.txt`)
- Create: `frontend/src/core/html.js`
- Create: `frontend/scripts/check-bundle-size.mjs`
- Test: `frontend/src/core/html.test.js`, `frontend/tests/eslint-bans.test.js`, `frontend/tests/fixtures/eslint/bad-innerhtml.js`

**Interfaces:**
- Produces:
  - `export function html(strings: TemplateStringsArray, ...values: unknown[]): DocumentFragment` — text-position values are escaped text nodes; `DocumentFragment`/`Node` values are inserted as nodes; arrays are flattened; `null`/`undefined`/`false` render nothing; attribute-position values are attribute-escaped; values in `href`, `src`, `action`, `formaction`, `xlink:href` keep only `http:`, `https:`, `mailto:`, `tel:` or relative URLs, else become `#`; any interpolation into an `on*` attribute or into a tag/attribute name throws `TypeError('Unsafe interpolation')`.
  - `export function render(target: Element, content: DocumentFragment | Node): void` — replaces `target`'s children.
  - Trusted Types policy name `app-html`, created once inside `html.js` when `window.trustedTypes` exists.
  - `npm run` scripts: `build`, `build:watch`, `lint`, `format:check`, `typecheck`, `test`, `size`, `e2e`.
  - `theme-boot.js` sets `document.documentElement.dataset.theme` to `light`/`dark` from `localStorage.theme` (`light|dark|system`), falling back to `prefers-color-scheme`.

- [ ] **Step 1: Write the failing tests.**
  `html.test.js` cases, each asserting the rendered DOM contains no element/attribute created from the payload: text `<img src=x onerror=alert(1)>` → one text node, no `img`; attribute breakout `" onmouseover="alert(1)` in `title="${v}"` → `title` equals the literal string and no `onmouseover` attribute; `href="${'javascript:alert(1)'}"` → `href === '#'`; `JaVaScRiPt:` and `\tjavascript:` and `data:text/html,…` → `#`; `https://ok.example/x` kept; `<a onclick="${v}">` → throws `TypeError`; `<${tag}>` → throws; `<svg><a xlink:href="${'javascript:x'}">` → `#`; nested `html` fragment inserted as nodes; array of fragments renders in order; `null` renders nothing; numbers render as text.
  `eslint-bans.test.js`: runs ESLint's Node API on `tests/fixtures/eslint/bad-innerhtml.js` (uses `el.innerHTML =`, `el.outerHTML =`, `el.insertAdjacentHTML(…)`, `document.write(…)`) → 4 errors; on `src/core/html.js` → 0 of those errors.
- [ ] **Step 2: Run to verify failure.** Run: `docker compose run --rm node npm test` → FAIL.
- [ ] **Step 3: Implement** `html.js` (build the markup with escaped values and comment placeholders for node values, parse via `<template>` through the Trusted Types policy, then swap placeholders for nodes); ESLint flat config using core `no-restricted-properties` / `no-restricted-syntax` for the four sinks with an override for `src/core/html.js`; `index.html` loads `/theme-boot.js` (blocking, in `<head>`), `/fonts/*.woff2` via `@font-face` in CSS, and `src/main.js` as a module; no inline script or style.
- [ ] **Step 4: Write `check-bundle-size.mjs`:** reads `dist/.vite/manifest.json`, sums gzip sizes of the entry chunk and its static imports (not dynamic imports), exits 1 with the measured size if > 153600 bytes.
- [ ] **Step 5: Run.** Run: `docker compose run --rm node sh -c "npm test && npm run lint && npm run typecheck && npm run build && npm run size"` → PASS; then `curl -sk https://localhost/ | grep -c '<script'` shows no inline scripts (only `src=` tags).
- [ ] **Step 6: Commit.** `git commit -m "feat(frontend): tooling, entry page, fonts, icons and escaping html template"`

---

### Task 5: Shared kernel money math, list queries, event bus, transactions, fixtures (Subagent A)

**Owned paths:** `backend/modules/Shared/Domain/{Math,Money,Rate,Hours}.php`, `backend/modules/Shared/Application/{ListQuery,ListQuerySpec,Paginator}.php`, `backend/modules/Shared/Infrastructure/{LaravelEventBus,DatabaseTransactionManager}.php`, `backend/modules/Shared/Tests/**`, `backend/tests/Support/Fixtures.php`, `backend/tests/Fixtures/**`, `shared/fixtures/**`.

**Interfaces:**
- Consumes: Task 2 exceptions, `EventBus`, `TransactionManager`.
- Produces:
  - `final class Math { public static function divRoundHalfUp(int $num, int $den): int; public static function mulDivRoundHalfUp(int $a, int $b, int $den): int; }` — `$den === 0` → `\DivisionByZeroError`; product overflow (`!is_int($a * $b)`) → `\OverflowException('Arithmetic overflow')`; uses `intdiv` and `%`, rounding half away from zero without computing `2*|r|` (compare `|r| >= |den| - |r|`).
  - `final readonly class Money { public function __construct(public int $centavos); public static function zero(): self; public function add(Money $o): self; public function subtract(Money $o): self; public function multiplyQty(int $qty): self; public function applyRate(Rate $r): self; public function isNegative(): bool; public function format(): string; }` — `applyRate` = `Math::mulDivRoundHalfUp($centavos, $r->ppm, 1_000_000)`; overflow in add/subtract/multiply → `\OverflowException`; `format()` → `₱1,234.50` / `-₱1,234.50`.
  - `final readonly class Rate { public function __construct(public int $ppm, bool $allowAboveOne = false); public function format(): string; }` — `0 ≤ ppm ≤ 1_000_000` unless allowed; else `DomainRuleViolation('RATE_OUT_OF_RANGE')`; `format()` → `30%`, `1.375%`, `3.63%` (trailing zeros trimmed).
  - `final readonly class Hours { public function __construct(public int $x100); public function format(): string; }` — `0 ≤ x100 ≤ 99999` else `DomainRuleViolation('HOURS_OUT_OF_RANGE')`; `format()` → `7.50`.
  - `final readonly class ListQuerySpec { public function __construct(public array $sortable, public array $filterable, public ?string $defaultSort = null); }`
  - `final readonly class ListQuery { public static function fromArray(array $query, ListQuerySpec $spec): self; public int $pageNumber; public int $pageSize; /** @var list<array{field:string,dir:'asc'|'desc'}> */ public array $sort; public array $filters; public ?string $q; }` — defaults page 1, size 25; size > 100, size < 1, page < 1, unknown sort/filter field, `q` shorter than 2 chars → `InvalidQueryParameter` naming the parameter.
  - `final readonly class Paginator { public function __construct(public array $items, public int $number, public int $size, public int $total); public function totalPages(): int; public function meta(): array; }` — `meta()` returns `['page' => ['number','size','total','total_pages']]`.
  - `LaravelEventBus implements EventBus` (dispatches via `Illuminate\Contracts\Events\Dispatcher`); `DatabaseTransactionManager implements TransactionManager` (`DB::transaction`, `DB::afterCommit`). Bound in the Shared provider.
  - Fixture format `shared/fixtures/<domain>/<name>.json` = JSON array of `{ "name": string, "rule_set"?: string, "input": object, "expected": any }`. PHP loader `fixtures(string $file): array` returns a Pest dataset keyed by case `name`. Runner map `backend/tests/Fixtures/FixtureRunners.php`: `'money/div-round-half-up' => fn($i) => Math::divRoundHalfUp($i['num'], $i['den'])`, `'money/apply-rate' => fn($i) => (new Money($i['centavos']))->multiplyQty($i['qty'])->applyRate(new Rate($i['ppm']))->centavos`, `'money/format' => fn($i) => (new Money($i['centavos']))->format()`.

- [ ] **Step 1: Write fixtures.** `shared/fixtures/money/div-round-half-up.json` with exactly the acceptance table: `(5,2)→3`, `(-5,2)→-3`, `(4,2)→2`, `(7,3)→2`, `(8,3)→3`, `(1,1000000)→0`, `(500000,1000000)→1`, `(-500000,1000000)→-1`, plus `(5,-2)→-3` and `(-7,-2)→4`. `money/apply-rate.json`: `{centavos:19100, qty:3, ppm:300000}→17190`, `{100,1,125000}→13`, `{-100,1,125000}→-13`, `{3,1,500000}→2`, `{1,1,0}→0`. `money/format.json`: `123450→"₱1,234.50"`, `-123450→"-₱1,234.50"`, `0→"₱0.00"`, `5→"₱0.05"`, `100000000→"₱1,000,000.00"`.
- [ ] **Step 2: Write the failing tests.** `FixturesTest` runs every case of every fixture file through its runner and asserts `expected`; `it('has a runner for every fixture file')` fails on an unmapped file. `MathTest`: zero denominator throws `DivisionByZeroError`; `Math::divRoundHalfUp(PHP_INT_MAX, 2)` returns `4611686018427387904`; `Math::mulDivRoundHalfUp(PHP_INT_MAX, 2, 3)` throws `OverflowException` (Review Focus 4). `MoneyTest`: the acceptance chain equals `17190`; immutability (the original instance is unchanged); `add` overflow throws. `RateTest`: `1000001` throws `RATE_OUT_OF_RANGE`, allowed with flag; formats `300000→"30%"`, `13750→"1.375%"`, `36300→"3.63%"`. `HoursTest`: `750→"7.50"`, `100000` throws. `ListQueryTest`: defaults; `page[size]=101` throws naming `page[size]`; `sort=-name,created_at` parsed in order; `sort=password` throws; `q=a` throws. `PaginatorTest`: `total=240,size=25 → total_pages 10`; `total=0 → total_pages 0`. `TransactionManagerTest` (feature): `afterCommit` callback runs after commit and not after rollback.
- [ ] **Step 3: Run to verify failure.** Run: `make test` → FAIL.
- [ ] **Step 4: Implement** the classes per the Interfaces block.
- [ ] **Step 5: Run.** Run: `make test && make analyse` → PASS, 0 Deptrac violations, coverage of `modules/Shared/Domain` ≥ 80%.
- [ ] **Step 6: Commit.** `git commit -m "feat(shared): money math, rate, hours, list query, paginator, event bus, fixtures harness"`

---

### Task 6: HTTP platform — JSON-only, trace ID, strict requests, Problem Details, security headers, logging (Subagent B, part 1)

**Owned paths:** `backend/app/Http/**`, `backend/app/Exceptions/**`, `backend/app/Logging/**`, `backend/bootstrap/app.php`, `backend/config/{api,logging,cors}.php`, `backend/routes/{api,testing}.php`, `backend/modules/Shared/Http/**`, `backend/tests/Feature/Http/**`.

**Interfaces:**
- Consumes: Task 2 exceptions, `PermissionChecker`, `ActorResolver`, `UlidGenerator`.
- Produces:
  - Middleware group `api.v1` (applied to every module route and `routes/api.php`), in order: `AssignTraceId`, `SecurityHeaders`, `EnsureJsonApi`, `throttle:api`.
  - Middleware aliases: `permission` (`RequirePermission`, usage `permission:employees.read`; unauthenticated → 401 `UNAUTHENTICATED`, not allowed → 403 `FORBIDDEN`), `idempotent` (Task 7).
  - `AssignTraceId`: new ULID per request (never taken from the client), stored as request attribute `trace_id`, added to `Log::withContext`, response header `X-Trace-Id`.
  - `EnsureJsonApi`: POST/PUT/PATCH/DELETE with a body need `Content-Type: application/json` (parameters allowed) else 415 `UNSUPPORTED_MEDIA_TYPE`; malformed JSON → 400 `MALFORMED_JSON`; responses `application/json; charset=utf-8`.
  - `abstract class Modules\Shared\Http\StrictFormRequest extends FormRequest` — any input key (dot-flattened) that matches no key or wildcard pattern in `rules()` adds `errors[<key>] = ['This field is not allowed.']` → 422 `VALIDATION_FAILED`.
  - `final class App\Exceptions\ProblemDetailsRenderer` registered in `bootstrap/app.php` `withExceptions`. Body keys: `type` (`config('api.problem_base_url') . kebab(code)`), `title`, `status`, `detail`, `instance` (request path), `code`, `errors` (validation only), `trace_id`. Mapping: `ValidationException`→422 `VALIDATION_FAILED` (title `Your request has invalid fields.`, detail `1 field needs attention.` / `N fields need attention.`); `DomainRuleViolation`→422 its code; `NotFound`/`ModelNotFoundException`/`NotFoundHttpException`→404 `NOT_FOUND`; `MethodNotAllowedHttpException`→405 `METHOD_NOT_ALLOWED`; `AuthenticationException`→401 `UNAUTHENTICATED`; `AuthorizationException`/`Forbidden`→403 `FORBIDDEN`; `Conflict`→409; `PreconditionFailed`→412; `PreconditionRequired`→428; `ThrottleRequestsException`→429 `RATE_LIMITED` with `Retry-After`; 415 and 400 as above; `TokenMismatchException`→419 `CSRF_TOKEN_MISMATCH`; anything else →500 `INTERNAL_ERROR`, title `Something went wrong.`, detail `Please try again. If it keeps happening, contact support with the trace ID.`, no other fields, error logged with `trace_id`.
  - `SecurityHeaders` adds exactly the headers in Global Constraints (CSP built from `config('app.media_cdn')`).
  - Log channel `json` (default): Monolog `JsonFormatter` to stderr, processors `TraceIdProcessor` and `RedactSecretsProcessor` (keys matching `/pass(word)?|token|secret|authorization|cookie|_enc$/i` → `[REDACTED]`; digit runs of 13–19 digits → `[REDACTED-DIGITS]`).
  - Testing-only routes in `routes/testing.php` (loaded only when `app()->environment('testing')`), under `/api/v1/_test`, each with `permission:test.sample`: `POST /_test/strict` (sample `StrictFormRequest` with `name: required|string|max:50`, `items: array|max:10`, `items.*.qty: integer|min:1|max:9999`), `GET /_test/domain-error` (throws `DomainRuleViolation('SAMPLE_RULE', 'Sample rule broken.')`), `GET /_test/boom` (throws `\RuntimeException('secret internals')`).

- [ ] **Step 1: Write the failing feature tests** (bind a test `PermissionChecker` that allows `test.sample` and an `ActorResolver` returning `01JD5Z8Q3N4M6P7R8S9T0V1W2X`):
  `ProblemDetailsTest`: `GET /api/v1/_test/domain-error` → 422, `Content-Type: application/problem+json`, `code: SAMPLE_RULE`, `trace_id` equals the `X-Trace-Id` header and is a valid ULID; `GET /api/v1/_test/boom` with `APP_DEBUG=false` → 500, body keys exactly `type,title,status,detail,instance,code,trace_id`, and the raw body does not contain `secret internals`, `RuntimeException`, `.php` or `#0`; unknown path → 404 `NOT_FOUND`; `DELETE /api/v1/health` → 405.
  `StrictRequestTest`: `POST /_test/strict {"name":"A","role":"admin"}` → 422 with `errors.role`; `{"name":"A","items":[{"qty":2,"price":1}]}` → 422 with `errors["items.0.price"]`; `{"name":"A","items":[{"qty":2}]}` → 200.
  `JsonOnlyTest`: form-encoded POST → 415 `UNSUPPORTED_MEDIA_TYPE`; `Content-Type: application/json; charset=utf-8` accepted; body `{bad json` → 400 `MALFORMED_JSON`.
  `SecurityHeadersTest`: `GET /api/v1/health` carries each header with the exact value (CSP includes `https://media.erp.example.test`).
  `LoggingTest`: a logged context containing `password` and `4111111111111111` is written as JSON with `trace_id` and both values redacted.
- [ ] **Step 2: Run to verify failure.** Run: `make test` → FAIL.
- [ ] **Step 3: Implement** per the Interfaces block.
- [ ] **Step 4: Run.** Run: `make test && make analyse` → PASS.
- [ ] **Step 5: Commit.** `git commit -m "feat(http): problem details, strict requests, JSON-only, trace id, security headers, JSON logs"`

---

### Task 7: HTTP platform — rate limiters, idempotency, ETags, health (Subagent B, part 2)

**Owned paths:** as Task 6, plus `backend/modules/Shared/Infrastructure/Idempotency/**`, `backend/app/Console/Commands/PurgeIdempotencyKeys.php`, `backend/config/{rate-limits,health}.php`, `backend/routes/console.php`.

**Interfaces:**
- Consumes: Task 6 middleware and renderer, Task 3 `sys_idempotency_keys`, `ActorResolver`, `Clock`.
- Produces:
  - Named limiters (values in `config/rate-limits.php`): `login` (5/min per username+IP and 20/min per IP), `mfa` (5/min per user or IP), `password-reset` (5/min per IP), `api` (120/min per user ULID, else IP), `pos-sale` (60/min per terminal ULID from route/request attribute `terminal_ulid`, else user), `exports` (10/hour per user), `uploads` (20/hour per user).
  - `EnforceIdempotency` (alias `idempotent`) behaviour: missing header → 428 `IDEMPOTENCY_KEY_REQUIRED`; not a UUID or ULID → 400 `IDEMPOTENCY_KEY_INVALID`; no actor → 401; first use → insert row with `response_status = 0` (in progress) in its own committed statement, run the handler, then store status + JSON body if status < 500 or delete the row if ≥ 500; same key + same hash + completed → replay stored status and body with header `Idempotent-Replayed: true`; same key + different hash → 422 `IDEMPOTENCY_KEY_REUSED`; same key + in progress → 409 `IDEMPOTENCY_IN_PROGRESS`; rows older than 24 h are treated as absent. `request_hash = sha256(METHOD . "\n" . path . "\n" . canonical JSON of the body with keys sorted recursively)`.
  - Command `idempotency:purge` deletes rows with `created_at` older than 24 h; scheduled daily.
  - `trait Modules\Shared\Http\Concerns\HandlesETags { protected function etag(string $ulid, int $version): string; protected function assertIfMatch(Request $request, string $currentEtag): void; }` — ETag = `"` + first 32 hex chars of `sha256("$ulid:$version")` + `"`; missing `If-Match` → `PreconditionRequired('IF_MATCH_REQUIRED')`; no listed tag equals current → `PreconditionFailed('ETAG_MISMATCH')`; `*` is not accepted.
  - `GET /api/v1/health` (public, in `config('api.public_routes')`) → `{"status":"ok","version":"<config app.version>"}` only. `GET /api/v1/health/ready` → allowed only when the client IP is `127.0.0.1`, `::1` or in `HEALTH_MONITOR_IPS`, else 404 `NOT_FOUND`; checks DB (`select 1`), storage (S3 disk `exists('healthcheck')` without error) and queue (`jobs` table reachable); 200 `{"status":"ok","checks":{"db":"ok","storage":"ok","queue":"ok"}}` or 503 problem `NOT_READY` naming the failed check.
  - Testing routes added: `POST /_test/idempotent` (`idempotent`, increments a counter in cache and returns 201 `{"count":n}`), `GET /_test/etag` and `PATCH /_test/etag` (uses `HandlesETags` with ULID `01JD5Z8Q3N4M6P7R8S9T0V1W2X`, version from cache).

- [ ] **Step 1: Write the failing tests.**
  `IdempotencyTest`: first `POST /_test/idempotent` with key K and body `{"a":1}` → 201 `{"count":1}`; repeat → 201 `{"count":1}` with `Idempotent-Replayed: true` and counter still 1; same K with `{"a":2}` → 422 `IDEMPOTENCY_KEY_REUSED`; no key → 428; key `abc` → 400; keys are per user (same K from another actor → executes). **Review Focus 1:** with the row pre-inserted as in progress, a request with K → 409 `IDEMPOTENCY_IN_PROGRESS`; and a concurrency test that fires two requests with the same K in parallel (two `Symfony\Process` runs of `php artisan test:fire-idempotent K`, a testing-only command) ends with counter = 1. A 500 from the handler leaves no row, so a retry executes.
  `PurgeTest`: rows at 25 h are deleted, at 23 h kept (with `FrozenClock`).
  `ETagTest`: `GET` returns `ETag`; `PATCH` without `If-Match` → 428 `IF_MATCH_REQUIRED`; stale tag → 412 `ETAG_MISMATCH`; current tag → 200 and a new `ETag`.
  `RateLimitTest`: 121st authenticated request within a minute → 429 `RATE_LIMITED` with a `Retry-After` header; each named limiter exists with the configured numbers.
  `HealthTest`: `/health` body equals exactly `{"status":"ok","version":"<APP_VERSION>"}`; `/health/ready` from `10.0.0.9` → 404; from `127.0.0.1` with services up → 200; with the S3 disk faked to throw → 503 `NOT_READY` naming `storage`.
- [ ] **Step 2: Run to verify failure.** Run: `make test` → FAIL.
- [ ] **Step 3: Implement** per the Interfaces block.
- [ ] **Step 4: Run.** Run: `make test && make analyse` → PASS.
- [ ] **Step 5: Commit.** `git commit -m "feat(http): rate limiters, idempotency keys, ETag helper and health endpoints"`

---

### Task 8: Audit write side and Settings core (Subagent C)

**Owned paths:** `backend/modules/Audit/**` except `Database/Migrations`, `backend/modules/Settings/**` except `Database/Migrations`.

**Interfaces:**
- Consumes: `Clock`, `UlidGenerator`, `ActorResolver`, `TransactionManager`, Task 3 tables.
- Produces:
  - `interface Modules\Audit\Contracts\AuditLogger { public function record(string $action, ?AuditSubject $subject = null, array $before = [], array $after = [], ?string $reason = null, AuditOutcome $outcome = AuditOutcome::Success): string; }` — returns the new row's ULID; runs inside the caller's transaction (opens one if none).
  - `final readonly class AuditSubject { public function __construct(public string $type, public string $ulid); }`; `enum AuditOutcome: string { case Success = 'success'; case Denied = 'denied'; case Failed = 'failed'; }`
  - `enum FieldClassification: string { Public, Internal, Confidential, PI, SPI }`; `interface ClassificationRegistry { public function register(string $subjectType, array $fields): void; public function classify(string $subjectType, string $field): FieldClassification; }` — unknown fields → `Internal`. Redaction: `PI` and `SPI` values become `"[REDACTED]"`; keys matching `password`, `password_hash`, `secret`, `token`, `recovery_codes`, or ending `_enc` / `_hash` are always redacted; `changes` stored as `{"before":{…},"after":{…}}` with only the keys whose values differ.
  - `interface AuditContextProvider { public function context(): AuditContext; }`, `final readonly class AuditContext(actorUserUlid?, actorRole?, ip?, userAgent?, terminalUlid?, traceId?)`; default implementation reads the current request (`trace_id` attribute, IP, user agent truncated to 255 chars) and `ActorResolver` (roles joined with `,`).
  - `final class Modules\Audit\Domain\AuditChain { public static function canonicalJson(array $row): string; public static function hash(string $prevHash, array $row): string; }` — canonical JSON: keys sorted recursively, `JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR`, timestamps as `Y-m-d\TH:i:s.u\Z`; the hashed row is every column except `id`, `hash`; `hash = sha256(prev_hash . canonicalJson(row))`.
  - Write path: lock `aud_chain_head` `FOR UPDATE`, set `prev_hash = last_hash`, compute `hash`, insert, update head (`last_log_id`, `last_hash`), all in one transaction.
  - `final class Modules\Audit\Application\VerifyAuditChain { public function __invoke(): ChainVerification; }` — `ChainVerification(bool $ok, int $rowsChecked, ?int $brokenAtId, ?string $brokenAtUlid, ?string $reason)`, reasons `HASH_MISMATCH`, `PREV_HASH_MISMATCH`, `HEAD_MISMATCH`; walks rows by `id` in batches of 1,000.
  - Command `audit:verify`: exit 0 printing `Audit chain OK (N rows)`; exit 1 printing `Audit chain broken at row <id> (<ulid>): <reason>`; records `audit.verified` with outcome `success`/`failed`.
  - `interface Modules\Settings\Contracts\SettingsReader { public function get(string $group, string $key): mixed; }`; `interface SettingsSchema { public function define(SettingDefinition $definition): void; public function definition(string $group, string $key): SettingDefinition; }`; `final readonly class SettingDefinition(string $group, string $key, SettingType $type, mixed $default, ?int $min = null, ?int $max = null, ?array $allowed = null)`; `enum SettingType { Int, Bool, String, Enum, Json }`; event `Modules\Settings\Contracts\Events\SettingsChanged(string $group, string $key)`.
  - Reader behaviour: undefined key → `\InvalidArgumentException`; no row → default; stored value that fails its definition (wrong type, out of bounds, not allowed) → default plus a warning log (no value in the log); values cached per request (scoped binding); `SettingsChanged` clears that key from the cache.

- [ ] **Step 1: Write the failing tests.**
  `AuditChainTest` (unit): `canonicalJson(['b'=>1,'a'=>['d'=>2,'c'=>3]]) === '{"a":{"c":3,"d":2},"b":1}'`; `hash` of a fixed row equals a precomputed hex constant.
  `AuditLoggerTest` (feature): recording two events links `row2.prev_hash === row1.hash` and the first row's `prev_hash` is 64 zeros; a registered `SPI` field `birthdate` and the key `password` appear as `[REDACTED]`; unchanged keys are omitted from `changes`; `actor_role`, `ip`, `user_agent`, `trace_id` come from the context.
  `AuditVerifyTest`: after 5 records `audit:verify` exits 0 with `Audit chain OK (5 rows)`; after changing row 3's `reason` through the `migrator` connection it exits 1 with `Audit chain broken at row 3 (<that ulid>): HASH_MISMATCH`; deleting row 4 via `migrator` → `PREV_HASH_MISMATCH` at row 5.
  **Review Focus 2** `AuditConcurrencyTest` (no transaction wrapping; cleans up via `migrator`): two parallel `Symfony\Process` runs of `php artisan audit:test-burst 50` (testing-only command) → 100 rows, all `prev_hash` values distinct, `audit:verify` exits 0.
  `SettingsReaderTest`: default returned with no row; stored valid row returned; out-of-bounds stored value → default; undefined key throws; second `get` in a request does not query again (query log); after `SettingsChanged` the next `get` re-queries.
- [ ] **Step 2: Run to verify failure.** Run: `make test` → FAIL.
- [ ] **Step 3: Implement** per the Interfaces block; bind contracts in each module's provider.
- [ ] **Step 4: Run.** Run: `make test && make analyse` → PASS; coverage of Audit and Settings Domain/Application ≥ 80%.
- [ ] **Step 5: Commit.** `git commit -m "feat(audit,settings): hash-chained audit logger, redaction, verify command, settings reader"`

---

### Task 9: Frontend core (Subagent D)

**Owned paths:** `frontend/src/core/**` except `html.js`, `frontend/tests/fixtures-loader.js`, `frontend/tests/fixture-runners.js`, `frontend/tests/fixtures.test.js`.

**Interfaces:**
- Consumes: Task 4 `html`, `render`; `shared/fixtures/**` (Task 5 files; read-only).
- Produces (all with JSDoc types):
  - `core/money.js`: `divRoundHalfUp(num, den)` (Numbers must be safe integers, else `RangeError('Unsafe integer')`; `den === 0` → `RangeError('Division by zero')`; BigInt arguments supported and return BigInt); `multiplyQty(centavos, qty)`; `applyRate(centavos, ppm)` (product beyond `Number.MAX_SAFE_INTEGER` → `RangeError('Arithmetic overflow')`); `formatCentavos(centavos)` using `Intl.NumberFormat('en-PH', {style:'currency', currency:'PHP'})`, normalised so negatives read `-₱1,234.50`; `parseMoney(text, {allowNegative = false} = {})` → integer centavos, or throws `MoneyParseError` with `reason` in `EMPTY | INVALID | TOO_MANY_DECIMALS | NEGATIVE | TOO_LARGE`.
  - `core/rate.js`: `formatPpm(ppm)` (`300000 → "30%"`, `13750 → "1.375%"`); `parsePercent(text, {allowAbove100 = false} = {})` → ppm (max 4 decimals).
  - `core/errors.js`: `class ApiError extends Error { status; code; title; detail; errors; traceId; retryAfter }`.
  - `core/ulid.js`: `ulid()` (Crockford base32, `crypto.getRandomValues`, monotonic within a millisecond); `core/idempotency.js`: `newIdempotencyKey()`.
  - `core/api-client.js`: `createApiClient({ baseUrl = '/api/v1', fetch = globalThis.fetch, onUnauthenticated, csrfCookiePath = '/sanctum/csrf-cookie' })` → `{ request(method, path, opts), get, post, put, patch, del }`; `opts = { body, query, idempotent, idempotencyKey, ifMatch, signal }`; resolves `{ status, data, meta, links, etag }`; sends `Accept: application/json`, `Content-Type: application/json` with a body, `credentials: 'same-origin'`, `X-XSRF-TOKEN` (decoded `XSRF-TOKEN` cookie) on unsafe methods, `Idempotency-Key` when `idempotent` (the same key on its internal retry), `If-Match` when given; problem bodies → `ApiError`; 401 → calls `onUnauthenticated()` then rejects; 419 → GET `csrfCookiePath` and retry once; 429 → `ApiError` with `retryAfter` seconds; network failure → `ApiError` status 0, code `NETWORK_ERROR`. The only `fetch` call in the app.
  - `core/router.js`: `createRouter({ routes, outlet, session, pages: { notFound, unauthorized, forbidden }, appName })` → `{ start(), navigate(path, { replace }), current }`; route `{ path, title, permission = null, auth = true, lazy }` with `:param` segments; guards in order auth → 401 page, MFA pending (`session.mfaPending()`) → 401 page, permission → 403 page; unknown → 404 page; intercepts same-origin `<a>` clicks without `target`/modifier keys; on navigation calls the previous page's `destroy()`, sets `document.title = "<title> · <appName>"`, moves focus to the page's `h1` (`tabindex="-1"`), and announces the title through `a11y.announce`.
  - `core/session.js` (stub until spec 05): `session.load()` → `null`; `isAuthenticated()` → `false`; `hasPermission(code)` → `false`; `mfaPending()` → `false`.
  - `core/store.js`: `createStore(initial)` → `{ get(), set(partial), subscribe(fn) → unsubscribe }`. `core/events.js`: `emit(target, name, detail)`, `on(target, name, handler) → off`.
  - `core/forms.js`: `bindForm(form, { onSubmit, guard = true })` → `{ values(), setErrors(errorsByField), clearErrors(), markClean(), destroy() }`; maps `ApiError.errors` to fields by `name` (sets `aria-invalid="true"`, writes the message into the field's `.field__error` element linked via `aria-describedby`), focuses the first invalid field, and when `guard` warns on unload/route leave with unsaved changes.
  - `core/a11y.js`: `announce(message, politeness = 'polite')` (a single visually-hidden live region), `trapFocus(container) → release`, `focusFirst(container)`.
  - Fixture runners `frontend/tests/fixture-runners.js`: same keys as the PHP map (`money/div-round-half-up`, `money/apply-rate`, `money/format`); `fixtures-loader.js` loads `shared/fixtures/**/*.json` via `import.meta.glob`.

- [ ] **Step 1: Write the failing tests** (Vitest, happy-dom).
  `fixtures.test.js`: every case of every fixture file passes through its runner; an unmapped fixture file fails.
  `money.test.js`: the 8 acceptance pairs (also via fixtures); `applyRate(multiplyQty(19100, 3), 300000) === 17190`; **Review Focus 4:** `divRoundHalfUp(Number.MAX_SAFE_INTEGER + 2, 3)` throws `Unsafe integer`, `applyRate(9_007_199_254_740, 1_000_000)` throws `Arithmetic overflow`; BigInt `divRoundHalfUp(10n**20n + 1n, 2n) === 50000000000000000001n`. **Review Focus 3:** `parseMoney('1,234.50') === 123450`, `'₱ 1,234.5' → 123450`, `' 12 ' → 1200`, `'0.05' → 5`, `'' → EMPTY`, `'1.234,50' → INVALID`, `'1e3' → INVALID`, `'１２３'` (full-width) → `12300` (normalised with NFKC), `'--5' → INVALID`, `'0.005' → TOO_MANY_DECIMALS`, `'-5' → NEGATIVE` unless `allowNegative`, `'99999999999999' → TOO_LARGE` (over `Number.MAX_SAFE_INTEGER` centavos).
  `rate.test.js`: `formatPpm` cases; `parsePercent('1.375') === 13750`, `'101'` throws unless allowed, `'1.23456'` throws.
  `api-client.test.js` (fake `fetch`): CSRF header on POST not GET; `Idempotency-Key` present when `idempotent` and identical across the internal 419 retry; problem+json 422 → `ApiError` with `code`, `errors`, `traceId`; 401 calls `onUnauthenticated`; 419 → one csrf-cookie request then a retry; 429 with `Retry-After: 30` → `retryAfter === 30`; network error → status 0 `NETWORK_ERROR`; `If-Match` forwarded; `etag` read from the response header.
  `router.test.js`: `/x/:id` passes `{ id }`; unknown → 404 page; auth route with stub session → 401 page; permission route → 403 page; previous page `destroy()` called; `document.title` set; focus lands on `h1`.
  `forms.test.js`: server errors map to fields with `aria-invalid` and `aria-describedby`; first invalid focused; dirty guard triggers after an edit and not after `markClean()`.
  `ulid.test.js`: 26 chars, Crockford alphabet, strictly increasing over 1,000 calls in one millisecond.
  `store.test.js`, `events.test.js`, `a11y.test.js`: subscribe/unsubscribe; emit/on/off; `announce` writes to one live region; `trapFocus` cycles Tab/Shift+Tab.
- [ ] **Step 2: Run to verify failure.** Run: `docker compose run --rm node npm test` → FAIL.
- [ ] **Step 3: Implement** per the Interfaces block.
- [ ] **Step 4: Run.** Run: `docker compose run --rm node sh -c "npm test && npm run lint && npm run typecheck"` → PASS.
- [ ] **Step 5: Commit.** `git commit -m "feat(frontend-core): router, api client, money/rate, forms, store, events, a11y, ulid"`

---

### Task 10: Design tokens, base styles and base components (Subagent E)

**Owned paths:** `frontend/src/styles/**`, `frontend/src/components/**` except `app-shell` and `app-data-table`.

**Interfaces:**
- Consumes: Task 4 `html`/`render`, Task 9 `money.js`, `a11y.js`, `events.js`.
- Produces:
  - `styles/tokens.css`: design-system tokens verbatim (light and `[data-theme="dark"]`), with `--control-md: 44px`, `--control-lg: 48px`, `--control-xl: 64px`, no `--control-sm`; a `@media (prefers-color-scheme: dark) { :root:not([data-theme]) { … } }` fallback; `@font-face` for the self-hosted fonts with `font-display: swap`; breakpoints documented in a comment (`720 / 1100 / 1280 / 1600`).
  - `styles/base.css`: design-system base rules, focus ring `:focus-visible { outline: 2px solid transparent; outline-offset: 2px; box-shadow: var(--focus-ring); }` plus `@media (forced-colors: active) { :focus-visible { outline-color: CanvasText; } }`, `.visually-hidden`, skip-link styles, `scroll-padding-top: var(--topbar-h)`, `overflow-wrap: anywhere` on text containers, reduced motion as in the design system.
  - `styles/components.css`: design-system component CSS rewritten mobile-first (`min-width` queries), every control ≥ 44px tall (buttons, inputs, selects, chips, tabs, segmented buttons, pager buttons, stepper buttons), `.form-grid` 1 column below 720px and 2 from 720px; no documentation-chrome rules.
  - `styles/print.css`: hides `app-shell` chrome, black on white, `@page` margins, `.receipt` base at 58 mm width.
  - Components (light DOM, each `customElements.define` guarded, each with a `*.test.js`):
    - `<app-toast>` with `toast.show({ message, tone = 'info' | 'success' | 'warning' | 'danger', timeout = 5000 })`; region `role="status"` (`aria-live="polite"`) and `role="alert"` for `danger`; pauses on hover/focus; dismiss button `aria-label="Dismiss"`; `timeout: 0` stays.
    - `<app-modal>` wrapping a native `<dialog>`: `open()`, `close(returnValue)`, attributes `heading`, `size="sm|md|lg"`; labelled by its heading; Esc closes; focus returns to the opener; full-screen sheet below 720px; emits `app-modal-close`.
    - `confirm({ title, body, confirmLabel, cancelLabel = 'Cancel', danger = false }): Promise<boolean>` exported from `components/app-confirm.js` (builds an `<app-modal>`; focus starts on Cancel when `danger`).
    - `<app-form-field label hint required error>` wrapping one slotted control: renders the label (`for`/`id` wired), the required marker (`*` plus visually-hidden "required"), the hint and error with `aria-describedby`, and sets `aria-invalid` when `error` is set.
    - `<app-money-input name value required min max>`: `value` property in centavos; text input `inputmode="decimal"`, right-aligned tabular figures; parses with `parseMoney` on blur and Enter, reformats to `1,234.50`; on parse failure shows the reason as an error and keeps the typed text; emits `change` with `detail.centavos`; participates in forms via `ElementInternals` (`formAssociated`).
    - `<app-pagination page size total>`: Previous/Next and numbered buttons (≥ 44px, `aria-current="page"`), compact "Page N of M" on phones, a page-size select with options `10, 25, 50, 100`; emits `app-page-change` with `{ page, size }`; wrapped in `<nav aria-label="Pagination">`.
    - `<app-tabs>` per the WAI-ARIA tabs pattern: `role=tablist/tab/tabpanel`, roving `tabindex`, ←/→ and Home/End, manual activation with Enter/Space; horizontal scroll with visible overflow cue on phones; emits `app-tab-change`.

- [ ] **Step 1: Write the failing tests** (Vitest, happy-dom), one file per component, covering each behaviour listed above, including: toast `danger` uses `role="alert"`; modal returns focus to the opener after Esc; `confirm` resolves `false` on Esc and `true` on confirm; form field wires `aria-describedby` to both hint and error ids; money input `'₱ 1,234.5'` → `detail.centavos === 123450` and invalid text keeps the value and sets the error; pagination emits `{ page: 3, size: 25 }` and never offers a size above 100; tabs keyboard navigation; **Review Focus 5 (unit):** a toast and a modal heading with a 60-character unbroken string get the class that applies `overflow-wrap: anywhere`.
- [ ] **Step 2: Run to verify failure.** Run: `docker compose run --rm node npm test` → FAIL.
- [ ] **Step 3: Implement** styles and components per the Interfaces block.
- [ ] **Step 4: Run.** Run: `docker compose run --rm node sh -c "npm test && npm run lint && npm run typecheck"` → PASS; `grep -rnE '#[0-9a-fA-F]{3,6}\b' frontend/src/styles/components.css` → no matches (tokens only).
- [ ] **Step 5: Commit.** `git commit -m "feat(ui): tokens, base and print styles, toast, modal, confirm, form field, money input, pagination, tabs"`

---

### Task 11: App shell, data table, error pages, gallery and Playwright suite (Subagent F)

**Owned paths:** `frontend/src/components/app-shell.js`, `frontend/src/components/app-data-table.js` (+ tests), `frontend/src/modules/errors/**`, `frontend/src/modules/dev/**`, `frontend/src/routes.js`, `frontend/src/main.js`, `frontend/playwright.config.js`, `frontend/e2e/**`.

**Interfaces:**
- Consumes: Tasks 4, 9, 10.
- Produces:
  - `<app-shell>`: skip link "Skip to main content" → `<main id="main" tabindex="-1">`; landmarks `header`, `nav aria-label="Primary"`, `main`; brand from `VITE_APP_NAME` (default `ERP-lite`); empty nav list (later specs register items via `shell.setNav(items)` where `item = { href, label, icon, permission }`); theme toggle (a segmented control or menu with Light / Dark / System, `aria-pressed`, writes `localStorage.theme` and `data-theme`); layout: < 720px top bar 56px with menu button (`aria-expanded`, `aria-controls`), drawer as a modal `<dialog>` with focus trap, Esc and scrim close, focus returns to the menu button; 720–1279px 64px icon rail with visible-on-focus/hover labels; ≥ 1280px 248px sidebar and 68px top bar.
  - `<app-data-table>`: properties `columns` (`{ key, label, sortable = false, align = 'start' | 'end', format?: (value, row) => string | Node, card = 'meta' | 'title' | 'hidden' }[]`), `rows`, `total`, `page`, `size`, `sort`, `loading`; attributes `layout="cards|scroll"` (default `cards`), `caption` (required; rendered as `<caption>`, visually hidden if `caption-hidden`), `row-href` template (e.g. `/employees/{id}`); sort buttons inside `<th>` with `aria-sort`; emits `app-table-query` with `{ page, size, sort }` (server-side); loading → `aria-busy="true"` with skeleton rows; empty → slot `empty` or the default empty state ("No records yet"); embeds `<app-pagination>`. Below 720px: `cards` renders a list of cards (title column, `meta` columns as label/value pairs, status tag, whole card is one link when `row-href` is set); `scroll` keeps the table inside `<div role="region" aria-label="<caption>" tabindex="0">` with sticky first column and sticky footer row. From 720px: table in a scroll region with the last column pinned.
  - Error pages as page modules (`{ title, permission: null, render, destroy }`) for 401 "Please sign in", 403 "You don't have access to this page", 404 "Page not found", 419 "Your session expired", 429 "Too many requests", 500 "Something went wrong": each with an `h1`, one plain sentence of explanation, and a primary action (Go to home, or Try again for 419/429/500); the trace ID shown when passed in route state.
  - `src/routes.js`: `/` (empty home page "Welcome" with no data), `/401`, `/403`, `/404`, `/419`, `/429`, `/500`; and `/_gallery` (component gallery with synthetic data: buttons, form fields, money input, modal, confirm, toast, tabs, pagination, both table layouts with 25 synthetic rows including one 60-character unbroken name) only when `import.meta.env.VITE_ENABLE_GALLERY === 'true'`, so production builds exclude it.
  - `playwright.config.js`: `baseURL` `https://nginx` (inside compose) / `https://localhost`, `ignoreHTTPSErrors: true`; projects per ADR 011: Chromium at 320×568, 390×844 (`isMobile`, `hasTouch`), 768×1024 (`hasTouch`), 1024×768 (`hasTouch`), 1366×768 (`hasTouch`), 1920×1080; WebKit at 390×844 and 1024×768; Firefox at 1920×1080.
  - Shared e2e helpers `e2e/helpers.js`: `expectNoA11yViolations(page)` (axe with tags `wcag2a, wcag2aa, wcag21a, wcag21aa, wcag22aa`, zero violations); `expectTargetsAtLeast44(page)` (every visible `a, button, input, select, textarea, [role=button], [role=tab], [tabindex="0"]` has a bounding box ≥ 44×44, except `a` elements whose nearest block ancestor is a `p` or `li` of running text); `expectNoHorizontalOverflow(page)` (`document.documentElement.scrollWidth <= window.innerWidth`).

- [ ] **Step 1: Write the failing unit tests** (`app-data-table.test.js`, `app-shell.test.js`): sort click emits `{ sort: 'name' }` then `'-name'` and sets `aria-sort`; `loading` sets `aria-busy`; empty state renders; cards layout at a 375px container shows title and `meta` fields and hides `hidden` columns; `caption` required (console error and a fallback "Table" caption when missing); shell drawer toggles `aria-expanded`, traps focus, closes on Esc and returns focus; theme toggle writes `localStorage.theme`.
- [ ] **Step 2: Write the failing e2e tests** (`e2e/shell.spec.js`, `e2e/errors.spec.js`, `e2e/gallery.spec.js`, `e2e/headers.spec.js`), all run in every project: on `/`, each error page and `/_gallery`: `expectNoA11yViolations`, `expectTargetsAtLeast44`, `expectNoHorizontalOverflow` (**Review Focus 5:** the gallery's 60-character name is in a card, a toast and a modal at 320px); keyboard-only: Tab from page load reaches the skip link first and it moves focus to `main`; at < 720px the menu button opens the drawer, Tab stays inside it, Esc closes it and focus returns; at ≥ 1280px the full sidebar is visible; the theme toggle switches `data-theme` and persists after reload; the cards layout shows at 320px and a table at 1024px; the scroll layout's region scrolls with arrow keys; unknown path `/nope` shows "Page not found"; `headers.spec.js`: the response for `/` carries the CSP, HSTS, nosniff, Referrer-Policy, Permissions-Policy and COOP headers, and the console logs no CSP or Trusted Types violation on any tested page.
- [ ] **Step 3: Run to verify failure.** Run: `make e2e` → FAIL.
- [ ] **Step 4: Implement** per the Interfaces block. `make e2e` builds with `VITE_ENABLE_GALLERY=true` into `frontend/dist` and runs the Playwright container; `make build` builds without the gallery.
- [ ] **Step 5: Run.** Run: `docker compose run --rm node npm test && make e2e` → PASS in all 9 projects; `make build && grep -r "_gallery" frontend/dist` → no matches.
- [ ] **Step 6: Commit.** `git commit -m "feat(ui): responsive app shell, data table, error pages, gallery and e2e matrix"`

---

### Task 12: Architecture tests, OpenAPI base, drift check and CI

**Owner:** Lead.

**Files:**
- Create: `backend/tests/Architecture/DomainPurityTest.php`, `backend/tests/Architecture/RoutePermissionTest.php`, `backend/tests/Support/RoutePermissionAuditor.php`, `backend/tests/Architecture/EnvUsageTest.php`
- Create: `backend/app/Console/Commands/ApiDriftCheck.php` (`api:drift`)
- Create: `docs/openapi.yaml`, `.spectral.yaml`
- Create: `.github/workflows/ci.yml`, `.github/dependabot.yml`, `.githooks/pre-commit`, `.gitleaks.toml`, `.semgrepignore`
- Modify: `Makefile` (`ci`, `ci-php`, `ci-js`, `ci-security`, `ci-openapi`, `hooks`, `arch-canary`, and `fixtures`, which runs only the Pest `FixturesTest` and the Vitest `fixtures.test.js` so both languages are checked against `shared/fixtures` in one command)

**Interfaces:**
- Consumes: everything above.
- Produces: `RoutePermissionAuditor::violations(RouteCollection $routes, array $publicRoutes): list<string>` (each `/api/v1/*` route must carry a `permission:*` middleware unless its `METHOD path` is in `config('api.public_routes')`, which is `['GET api/v1/health', 'GET api/v1/health/ready']` in this spec); `api:drift` exits 1 listing `METHOD path` pairs present in routes but missing from `docs/openapi.yaml` or the reverse (testing-only `/_test` routes excluded).

- [ ] **Step 1: Write the failing tests.** `DomainPurityTest`: Pest `arch()->expect('Modules\{Module}\Domain')->not->toUse('Illuminate')` for all ten modules. `EnvUsageTest`: `arch()->expect('env')->not->toBeUsedIn('Modules')` and `->not->toBeUsedIn('App')`. `RoutePermissionTest`: real routes → no violations; a `RouteCollection` with an added `GET api/v1/naked` route without a permission → exactly `['GET api/v1/naked']`.
- [ ] **Step 2: Run to verify failure.** Run: `make test` → FAIL (auditor missing).
- [ ] **Step 3: Implement** the auditor and `api:drift`. Write `docs/openapi.yaml` (OpenAPI 3.1): `servers` `/api/v1`; security scheme `cookieAuth` (`apiKey`, in cookie, name `__Host-session`) and `xsrfHeader` (`X-XSRF-TOKEN`); components `Problem` (all fields from 02 §4, `additionalProperties: false` except `errors`), `ValidationProblem`, `PageMeta`, `PageLinks`, reusable responses for 400/401/403/404/409/412/415/422/428/429/500, parameters `PageNumber`, `PageSize` (max 100), `Sort`, `Q` (minLength 2), headers `IfMatch`, `IdempotencyKey`, `RetryAfter`, `ETag`; paths `/health` and `/health/ready` with the 02 §9 checklist (summary, permission `public`/`localhost or monitor`, schemas, rate-limit class `x-rate-limit: api`, `x-audited: false`, examples). `.spectral.yaml` extends `spectral:oas` with `error` severity for `oas3-schema`.
- [ ] **Step 4: Write CI** `.github/workflows/ci.yml` (on `pull_request` and `push` to `main`; `permissions: contents: read`; actions pinned by SHA): jobs `php` (compose up mysql/minio, `pint --test`, PHPStan, Deptrac, migrate as migrator, `db:grants`, Pest with `--coverage --min=80` on Domain/Application), `js` (ESLint, `prettier --check`, `tsc --noEmit`, Vitest, `vite build`, size budget), `e2e` (Playwright matrix, uploads report on failure), `security` (Semgrep `p/owasp-top-ten`, `p/php`, `p/javascript` with `--error`; Gitleaks; `composer audit`; `npm audit --omit=dev --audit-level=high`), `openapi` (Spectral lint, `api:drift`), `migrations` (`migrate:fresh` → `migrate:rollback` → `migrate`). `make ci` runs the same steps locally in Docker. Dependabot weekly for composer, npm, github-actions, docker. `.githooks/pre-commit` runs Gitleaks on staged changes; `make hooks` sets `core.hooksPath`.
- [ ] **Step 5: Run the canaries.** `make arch-canary` copies a file `use Illuminate\Support\Str;` into `modules/Shared/Domain/Canary.php` and a forbidden cross-module import into `modules/Audit/Domain/Canary.php`, runs the arch test and Deptrac, expects both to fail, then deletes the files. Expected output: `arch test failed as expected`, `deptrac failed as expected`.
- [ ] **Step 6: Run everything.** Run: `make ci` → all jobs PASS; Deptrac `0 violations`; Spectral `No results with a severity of 'error'`; `api:drift` exit 0.
- [ ] **Step 7: Commit.** `git commit -m "feat(ci): architecture tests, OpenAPI base, drift check, CI workflow and hooks"`

---

### Task 13: Docs, verification, reviews and report

**Owner:** Lead.

**Files:**
- Create: `docs/adr/001-modular-monolith.md`, `002-money-as-integers.md`, `003-vanilla-js-web-components.md`, `004-session-cookie-auth.md`
- Create: `docs/specs-progress.md`, `docs/CHANGELOG.md`, `docs/runbooks/repo-settings.md` (branch protection per ADR 015, Dependabot, digest-pinned images), `docs/runbooks/local-development.md`
- Modify: `README.md` (quick start: `make setup && make up && make fresh`, then `https://localhost`; trusting the dev CA)
- Modify: Obsidian notes (Spec 04, Decisions Index, Modules Overview, a session note)

- [ ] **Step 1: Write ADRs 001–004** (context, decision, consequences) from 01 §1–3, 00 §4, 01 §6 and 03 SESS.
- [ ] **Step 2: Fresh-clone verification.** In a clean worktree: `make setup && make up && make fresh`, then `curl -sk https://localhost/api/v1/health` → `{"status":"ok","version":"0.1.0"}`; open `https://localhost` → SPA loads with no console errors.
- [ ] **Step 3: Run the full gate.** `make ci && make e2e`; capture the summarised output for the report.
- [ ] **Step 4: Reviews.** Run the `security-review`, `database-review` and `accessibility-review` skills on the branch diff; fix confirmed findings test-first; re-run Step 3.
- [ ] **Step 5: Write the report**: each Spec 04 acceptance criterion and each control (VAL-02/03/04, LOG-01/02/04, CRY-04/05, SDLC-01/02/03, AC-01) with ✅/❌ and evidence (test name, command output, file); test and analysis summary; STRIDE table for the new surface (health endpoints, idempotency store, audit chain, static hosting); known limitations (no GitHub remote yet, so CI evidence is local; LOG-02 daily S3 export and contract tests arrive in later specs; staging deferred to Spec 13); what Spec 05 needs (bind `PermissionChecker`, `ActorResolver`, Sanctum CSRF route, `session.js`, the `login`/`mfa`/`password-reset` limiters).
- [ ] **Step 6: Update** `docs/specs-progress.md`, `docs/CHANGELOG.md` and the Obsidian notes. Commit `docs: spec 04 report, ADRs 001-004, progress and changelog`. Stop; no push, PR or merge without the owner's approval.
