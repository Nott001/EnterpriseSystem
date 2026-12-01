# Spec 06 — Admin Shell, Settings & Audit Viewer Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the signed-in admin experience:
- an app shell with permission-aware, registry-driven navigation;
- a dashboard framework with two widgets;
- schema-driven Settings pages, with security settings that really change Identity's behaviour;
- a read-only Audit Log viewer with chain verification and CSV export;
- the privacy notice, with acknowledgment enforced on the server.

**Architecture:**
- **Settings** gains its write side (schema API, group read and write with ETags, logo, privacy notices).
- **Audit** gains a search query, a range verifier and an export.
- **Reporting** gets its first code: `DashboardWidgetRegistry` and two widgets.
- **Privacy** gets its first table (`prv_acknowledgments`), the acknowledgment endpoint and the gate middleware.
- **Identity** switches to the `security.*` settings.
- **Frontend:** `navRegistry`, `widgetRegistry`, grouped shell nav, and new `dashboard`, `settings`, `audit` and `privacy` page modules.

**Tech Stack:** As Spec 05, plus the PHP GD extension and `league/commonmark` as a direct dependency (ADR 027).

**Spec:** `project-prompt-specs/06-admin-shell-settings-audit.md`. Read it with:
- 00, 01, 01b (§6.1 and §6.8 win on columns), 02 and 03 (LOG-01/02/03, AC-01/06, SESS-03, DATA-02/08, AUTH-07, VAL-05/06/08);
- the design system, sections 09 (navigation), 10 (feedback and overlays) and 13 (admin dashboard);
- the "Provides" sections of Specs 04 and 05;
- ADRs 009, 010, 019–021, 025, 026 and 027.

## Global Constraints

Everything in the Spec 04 and Spec 05 plans' Global Constraints still applies. In addition:

- **New permission:** `settings.read` (module `settings`, "View system settings"), granted to `SUPER_ADMIN`, `ADMIN` and `AUDITOR`. It is added to `IdentitySeeder::PERMISSIONS`.
- **Setting groups and keys.** `SettingsSchema` definitions are registered in `Modules\Settings\ModuleServiceProvider`. Strings are trimmed; a "max" is in characters.
  - `company`:
    - `legal_name` String 1–200, default `"Company name"`;
    - `trade_name` String 0–200;
    - `address` String 0–500;
    - `tin` String 0–12, digits only, empty or exactly 9 or 12 digits (the server strips spaces and dashes first);
    - `contact_email` String 0–254, empty or an email address;
    - `contact_phone` String 0–32;
    - `receipt_header` String 0–500;
    - `receipt_footer` String 0–500;
    - `logo_key` String 0–100 (written only by the logo upload; read-only in the schema).
  - `regional`:
    - `timezone` Enum of `DateTimeZone::listIdentifiers()`, default `Asia/Manila`;
    - `date_format` Enum `YYYY-MM-DD` | `MM/DD/YYYY` | `DD/MM/YYYY` | `MMM D, YYYY`, default `MMM D, YYYY`;
    - `currency_display` Enum `symbol` | `code`, default `symbol`.
  - `security`:
    - `idle_minutes` Int 5–30, default 15;
    - `absolute_hours` Int 1–12, default 12;
    - `cashier_idle_minutes` Int 5–30, default 15;
    - `lockout_threshold` Int 3–10, default 5;
    - `password_min_length` Int 12–64, default 12;
    - `mfa_extra_roles` Json list, a unique subset of `SUPERVISOR`, `CASHIER`, `EMPLOYEE`, default `[]`.
  - `privacy`:
    - `dpo_name` String 0–200;
    - `dpo_contact` String 0–254;
    - `npc_registration_no` String 0–64.
  - The schema also reports `locked_mfa_roles`: the codes whose seeded `requires_mfa` is true. It gets them through an Identity contract method; the UI shows those roles ticked and disabled.
- **Free text (VAL-08).** Every String setting and the privacy notice body are rejected with a field error when they contain a 13–19 digit run (spaces and dashes allowed between digits) that passes Luhn: "This looks like a card number. Remove it."
- **ETag for a settings group:** `"` + SHA-256 hex of the sorted `key:version` pairs + `"`. A key with no row counts as version 0.
- **PATCH `/settings/{group}`** has the body `{ "values": { key: value, … } }` (partial; at least one key; unknown keys give 422). Missing `If-Match` → 428; stale → 412; out of bounds → 422 with `errors.<key>`. It needs re-auth.
  - All keys are written in one transaction, using `UPDATE … WHERE version = ?` or `INSERT`. A lost race → 412.
  - It writes one audit row: action `settings.updated`, subject type `settings.<group>`, subject id null, `changes` = before and after of the changed keys only.
  - It dispatches one `SettingsChanged(group, key)` per changed key.
  - It answers 200 with the new group body and ETag.
- **Error codes added:** `PRIVACY_ACK_REQUIRED` (403), `PRIVACY_NOTICE_OUTDATED` (409), `PRIVACY_NOTICE_NOT_PUBLISHED` (404), `EXPORT_TOO_LARGE` (422), `SETTINGS_GROUP_UNKNOWN` (404), `UPLOAD_INVALID_IMAGE` (422).
- **Audit actions added:** `settings.updated`, `settings.logo_updated`, `privacy_notice.published`, `privacy.acknowledged`, `audit.verified` (outcome `success` when valid, `failed` when not), `audit.exported`.
- **Security alert added (ADR 022):** `AUDIT_CHAIN_INVALID`, raised when a verification finds a bad row.
- **Dates in filters** (`filter[from]`, `filter[to]`, verify `from`/`to`) are `YYYY-MM-DD` calendar days in the `regional.timezone`, converted to a UTC half-open range `[from 00:00, to+1 00:00)`. `to` must not be before `from`. Verify ranges are at most 366 days.
- **Dashboard cache:** Laravel cache, key `dashboard:{user_ulid}:{widget_key}`, 60 seconds.
- **Privacy gate allow-list** (by method and URI, like `EnforceAuthStage`):
  - `GET api/v1/auth/me`, `POST api/v1/auth/logout`, `POST api/v1/auth/reauth`;
  - `GET api/v1/privacy/notice`;
  - `GET api/v1/me/privacy-acknowledgment`, `POST api/v1/me/privacy-acknowledgment`;
  - plus the public routes.
- **Responsive and accessible:** 320 px up (ADR 026 item 3), 44 px targets, axe WCAG 2.2 AA in all 9 Playwright projects, and keyboard reach for every control.

## Ambiguities to approve with this plan

1. **Who writes acknowledgments.** Spec 06 says Settings writes `prv_acknowledgments` through a Privacy contract. 01 §2 says Settings may depend on Shared only, and Deptrac enforces it. **Proposal:** the Privacy module owns the acknowledgment endpoints and the gate middleware. It reads the current notice version through a new Settings contract, `PrivacyNotices`. `NoticeAcknowledgments` is still published in `Privacy/Contracts` for Spec 07's registration flow. This needs an ADR 026 addendum.
2. **Endpoint beyond the spec table:** `GET /me/privacy-acknowledgment` (authenticated) → `{ current_version, acknowledged }`. The SPA needs it to decide whether to show the modal, and Identity's `/auth/me` cannot depend on Privacy.
3. **Actor names in the audit viewer.** Audit may not depend on Identity. **Proposal:** Audit defines an `ActorDirectory` contract (name by ULID, ULID by username) with a null implementation. `app/Providers/AppServiceProvider` binds an adapter over Identity's `UserDirectory`, which inverts the dependency as 01 §2 describes. `filter[actor]` takes a username.
4. **`/` becomes the dashboard** (ADR 025 item 8 ends). It needs sign-in and `dashboard.view`. A signed-in user without `dashboard.view` (Cashier, Employee, DPO) goes to `/account` instead of seeing a 403. Signed-out visitors go to `/login`.
5. **My account moves to the user menu** in the top bar. The "Administration" nav group holds Users, Settings and Audit log.

## Review Focus

1. **Two admins save the same settings group at once.** One wins, and the other gets 412 with "Someone else changed these settings. Reload to see them." A test runs two PATCHes with the same ETag.
2. **Lowering the idle timeout while users are signed in.** An existing session idle for longer than the new limit expires on its next request (401 `SESSION_EXPIRED`). FrozenClock test.
3. **Publishing a notice while a user is mid-session.** Their next API call answers 403 `PRIVACY_ACK_REQUIRED`, the SPA opens the modal over the page they are on, and they continue after acknowledging. A feature test and an e2e step cover it.
4. **Acknowledging a version that has been superseded** (the modal was open while a new one was published). The answer is 409 `PRIVACY_NOTICE_OUTDATED`; the modal reloads the new text.
5. **Audit filters with hostile input.** A sort field that is not whitelisted gives 400. A `filter[ip]` that is not an IP, or `filter[from]` after `filter[to]`, gives 422. A free-text filter containing `%` or `_` matches literally. All are feature tests.

---

## Wave 1 — Lead (shared code, migrations, config): Tasks 1–4

### Task 1: Tables, grants and dependencies

**Files:**
- Create: `backend/modules/Settings/Database/Migrations/2026_12_02_000001_settings_create_sys_privacy_notices.php`
- Create: `backend/modules/Privacy/Database/Migrations/2026_12_02_000002_privacy_create_prv_acknowledgments.php`
- Modify: `infra/db/grants.sql`, `infra/php-fpm/Dockerfile`, `backend/composer.json`
- Test: `backend/tests/Feature/Schema/Spec06SchemaTest.php`

**Columns** are copied exactly from 01b:
- `sys_privacy_notices`: `id` PK, `version` INT UQ (`uq_sys_privacy_notices_version`), `body_md` TEXT, `published_at` TS, `published_by` XREF.
- `prv_acknowledgments`: `user_ulid` XREF, `notice_version` INT, `acknowledged_at` TS, `ip` IP?; PRIMARY KEY (`user_ulid`, `notice_version`).

- [ ] **Step 1: Write the failing tests.**
  - "creates sys_privacy_notices and prv_acknowledgments as in 01b": column types, nullability and keys from `information_schema`.
  - The schema linter passes.
  - "app_rw cannot delete privacy notices or acknowledgments": `app_rw` gets SELECT and INSERT only on both, because they are records of what users were told and agreed to.
- [ ] **Step 2:** Run `docker compose exec php ./vendor/bin/pest --filter=Spec06SchemaTest`. Expect FAIL (tables missing).
- [ ] **Step 3:** Write the migrations, each with `down()`, and the grants.
  - In the Dockerfile, add `libpng libjpeg-turbo libwebp` runtime packages and `freetype`-free `docker-php-ext-configure gd --with-jpeg --with-webp`.
  - Run `composer require league/commonmark:^<installed major>`.
- [ ] **Step 4:** Run `docker compose build php && docker compose up -d --force-recreate php && make fresh && docker compose exec php ./vendor/bin/pest --filter=Spec06SchemaTest && make ci-migrations`. Expect PASS.
- [ ] **Step 5:** Commit `feat(db): spec 06 tables, grants, GD and commonmark`.

### Task 2: Settings definitions, JSON-list bounds, PAN detector, `settings.read`

**Files:**
- Modify: `backend/modules/Settings/Contracts/SettingDefinition.php` (Json + `allowed` = unique list of allowed items; String `pattern` optional)
- Create: `backend/modules/Settings/Application/CoreSettings.php` (registers the four groups above)
- Create: `backend/modules/Shared/Domain/PanDetector.php`: `PanDetector::containsPan(string $text): bool`
- Modify: `backend/modules/Identity/Database/Seeders/IdentitySeeder.php` (`settings.read`)
- Modify: `backend/modules/Identity/ModuleServiceProvider.php` (remove the `session.*` definitions)
- Tests: `Settings/Tests/Unit/SettingDefinitionTest.php`, `Shared/Tests/Unit/PanDetectorTest.php`, `Settings/Tests/Unit/CoreSettingsTest.php`

**Interfaces produced:**
- `SettingDefinition::__construct(..., ?array $allowed = null, ?string $pattern = null, bool $readOnly = false)`
- `SettingDefinition::violation(mixed $value): ?string` returns a user message or null. `accepts()` becomes `violation() === null`.
- `SettingsSchema::group(string $group): list<SettingDefinition>` and `SettingsSchema::groups(): list<string>`
- `PanDetector::containsPan(string $text): bool`

- [ ] **Step 1: Write the failing tests.**
  - `PanDetectorTest`:
    - true for `4111 1111 1111 1111` and `4111-1111-1111-1111`;
    - false for `4111 1111 1111 1112` (fails Luhn);
    - false for a 12-digit TIN `123456789000`;
    - false for a phone number `+63 917 123 4567`.
  - `SettingDefinitionTest`:
    - a Json list `['CASHIER']` is accepted;
    - `['CASHIER','CASHIER']` and `['ADMIN']` are rejected;
    - an Int outside its bounds returns "Must be between 5 and 30.".
  - `CoreSettingsTest`:
    - every group and key above exists with its bounds and default;
    - `security.idle_minutes` has min 5 and max 30.
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement. String settings reject PANs inside `violation()`.
- [ ] **Step 4:** Run `docker compose exec php ./vendor/bin/pest --filter='PanDetector|SettingDefinition|CoreSettings'`. Expect PASS. The full suite is run after Task 3.
- [ ] **Step 5:** Commit `feat(settings): core setting groups, JSON list bounds, PAN detector`.

### Task 3: Identity reads the `security` settings

**Files:**
- Modify: `Identity/Application/Auth/SessionTimeouts.php` (`security.*` keys)
- Modify: `Identity/Domain/Lockout/LockoutPolicy.php` (`lockSecondsAfterFailure(int $failuresInWindow, int $failedAttemptsSinceSuccess, int $threshold)`; remove `THRESHOLD`)
- Modify: `Identity/Application/Auth/FailedAttempts.php` (threshold from settings)
- Modify: `Identity/Domain/Passwords/PasswordPolicy.php` (`violations(string $password, PasswordContext $ctx, int $minLength)`; `MIN` becomes the floor, 12)
- Create: `Identity/Application/Roles/MfaRequirement.php`: `requiresMfa(list<RoleInfo> $roles): bool` (seeded flag OR code in `security.mfa_extra_roles`). Use it in `SignInCompleter`, `MfaEnrollment` and `UserPresenter`.
- Create: `Identity/Contracts/AccountSecurity.php`:
  - `summary(string $userUlid): AccountSecuritySummary{bool mfaEnrolled, ?DateTimeImmutable lastLoginAt, ?string lastLoginIp, int activeSessions}`
  - `lockedMfaRoles(): list<string>`
- Modify: `Identity/Http/Auth/AuthController.php` (`me`: add `regional` and `environment`)
- Modify: `docs/adr/020-…`, `021-…` and `025-…` (status notes pointing to ADR 026)
- Tests: `Identity/Tests/Feature/Auth/SecuritySettingsTest.php`, `LockoutPolicyTest`, `PasswordPolicyTest`, `MeTest`

- [ ] **Step 1: Write the failing tests.**
  - "uses security.idle_minutes: idle 10 min + 1 s expires once it is set to 10" (FrozenClock; acceptance criterion 4).
  - "locks after three failures when lockout_threshold is 3".
  - "rejects a 13-character password when password_min_length is 16".
  - "requires MFA for a Cashier when CASHIER is in mfa_extra_roles".
  - "me returns regional {timezone, date_format, currency_display} and environment LOCAL".
- [ ] **Step 2:** Run. Expect FAIL.
- [ ] **Step 3:** Implement. `last_login_ip` comes from the newest `auth.login` audit row through `AuditTrailQuery`, or null.
- [ ] **Step 4:** Run `make test`. Expect every Spec 05 test still PASSes.
- [ ] **Step 5:** Commit `feat(identity): read session, lockout, password and MFA policy from settings`.

### Task 4: Contracts and shared wiring for wave 2

**Files (interfaces only, plus null or simple implementations and bindings):**
- `Settings/Contracts/PrivacyNotices.php`: `current(): ?PrivacyNotice{int version, string bodyMd, DateTimeImmutable publishedAt}`
- `Privacy/Contracts/NoticeAcknowledgments.php`:
  - `hasAcknowledged(string $userUlid, int $version): bool`
  - `record(string $userUlid, int $version, ?string $ip): void` (idempotent)
- `Audit/Contracts/ActorDirectory.php`:
  - `displayName(string $userUlid): ?string`
  - `ulidForUsername(string $username): ?string`
  - plus `NullActorDirectory`
- `Audit/Contracts/ChainStatus.php`: `lastVerification(): ?VerificationSummary{DateTimeImmutable at, bool valid, int checked}`
- `Reporting/Contracts/DashboardWidget.php`:
  - `key(): string`
  - `permission(): string`
  - `data(string $userUlid): array<string, mixed>` (a small JSON-safe DTO)
- `Reporting/Contracts/DashboardWidgetRegistry.php`:
  - `register(DashboardWidget $w): void`
  - `visibleTo(list<string> $permissions): list<DashboardWidget>` (contracts may not depend on each other)
- `app/Providers/AppServiceProvider.php`: binds `ActorDirectory` to `app/Adapters/IdentityActorDirectory.php`, which wraps `UserDirectory`.
- `docs/openapi.yaml`: stub paths for every Spec 06 endpoint with `x-permission`, so `api:drift` guides wave 2.
- `docs/adr/026-…`: addendum for ambiguities 1–5 once approved.

- [ ] **Step 1:** Run `make analyse` with the new contracts used from their intended consumers. Expect 0 PHPStan errors and 0 Deptrac violations.
- [ ] **Step 2:** Run `make ci-php`. Expect PASS. The stubs are not yet routed, so `make ci-openapi` is checked in wave 2.
- [ ] **Step 3:** Commit `feat: spec 06 contracts and wiring`.

---

## Wave 2 — Four agents, each in its own worktree from the wave 1 commit

Each agent owns only its files, runs its module's tests, and adds its endpoints to `docs/openapi.yaml` under its own tag. The lead merges OpenAPI conflicts.

### Task 5 (Agent A): Settings HTTP — schema, groups, logo, privacy notices

**Files:** `backend/modules/Settings/{Application,Infrastructure,Http}/**` and `Settings/Tests/**`
- Use cases: `UpdateSettingsGroup`, `ReadSettingsGroup`, `UploadCompanyLogo`, `PublishPrivacyNotice`.
- Infrastructure: `DatabasePrivacyNotices` (implements `PrivacyNotices`), `CommonMarkRenderer`, `GdImageReencoder`.
- Routes (`Http/routes.php`):
  - `GET /settings/schema` and `GET /settings/{group}` (`permission:settings.read`);
  - `PATCH /settings/{group}` (`permission:settings.manage`, `reauth`);
  - `POST /settings/company/logo` (`settings.manage`, `reauth`, `throttle:uploads`);
  - `GET /company/logo` (public);
  - `GET /privacy/notice` (public);
  - `POST /privacy/notices` (`settings.manage`, `reauth`).

**Interfaces:**
- Consumes: Task 2 `SettingDefinition::violation`, `SettingsSchema::group`, `PanDetector`; Task 3 `AccountSecurity::lockedMfaRoles`.
- Produces: the responses below, which wave 2's frontend agents build against.
  - `GET /settings/schema` → `{ data: { groups: [{ group, keys: [{ key, type, min, max, allowed, default, read_only }] }], locked_mfa_roles: [...] } }`
  - `GET /settings/{group}` → `{ data: { group, values: {…} }, meta: { etag } }`
  - `GET /privacy/notice` → `{ data: { version, published_at, body_md, body_html } }`
  - `POST /settings/company/logo` → 200 with the company group body

- [ ] **Step 1: Write the failing feature tests** (`Settings/Tests/Feature/`):
  - "answers 422 with errors.idle_minutes for 31";
  - "answers 428 without If-Match and 412 with a stale ETag" (acceptance criterion 3);
  - "saves, audits settings.updated with before/after, and the next request reads the new value";
  - "two saves with the same ETag: one 200, one 412" (Review Focus 1);
  - "rejects unknown keys and a PAN in receipt_footer";
  - "normalises a TIN 123-456-789 to 123456789 and rejects 12345678";
  - "needs re-auth for PATCH, logo and notice publish";
  - "returns 404 SETTINGS_GROUP_UNKNOWN for /settings/nope".
  - Logo:
    - "re-encodes a JPEG with EXIF GPS to PNG without metadata";
    - "rejects a PHP file renamed .png with UPLOAD_INVALID_IMAGE";
    - "rejects 5 MB + 1 byte";
    - "serves /company/logo with image/png and nosniff";
    - "answers 404 when there is no logo".
  - Notices:
    - "publishes version 1 then 2";
    - "escapes raw HTML and drops javascript: links in body_html";
    - "GET /privacy/notice is 404 PRIVACY_NOTICE_NOT_PUBLISHED before the first publish";
    - "audits privacy_notice.published".
- [ ] **Step 2:** Run. Expect FAIL.
- [ ] **Step 3:** Implement. Publishing takes `SELECT MAX(version) … FOR UPDATE` in the transaction. The logo goes to `media/company/<random 32 hex>.png`; the previous object is deleted after commit.
- [ ] **Step 4:** Run `docker compose exec php ./vendor/bin/pest --filter=Settings` and `make ci-openapi`. Expect PASS.
- [ ] **Step 5:** Commit per use case.

### Task 6 (Agent B): Audit viewer backend, Privacy gate and Reporting dashboard

**Files:** `backend/modules/Audit/{Application,Infrastructure,Http}/**`, `backend/modules/Privacy/**`, `backend/modules/Reporting/**` and their `Tests/**`
- Audit:
  - `SearchAuditLogs` (query object);
  - `VerifyAuditChainRange` (extends the existing walker: starts from the `prev_hash` of the first row in range);
  - `ExportAuditLogs` (streams CSV with the VAL-06 guard);
  - `DatabaseChainStatus` (newest `audit.verified` row).
  - Routes: `GET /audit-logs`, `GET /audit-logs/{id}` (`audit.read`); `POST /audit-logs/verify` and `POST /audit-logs/export` (`audit.read`, `reauth`; export also `throttle:exports`).
- Privacy:
  - `DatabaseNoticeAcknowledgments`;
  - `Http/Middleware/EnforcePrivacyAcknowledgment` (added to the `api.v1` group after `EnforceAuthStage`; skips guests and restricted stages);
  - `GET /me/privacy-acknowledgment` and `POST /me/privacy-acknowledgment` (`permission:self.profile`).
- Reporting:
  - `InMemoryDashboardWidgetRegistry`;
  - `SecurityWidget` (`self.profile`, from `AccountSecurity::summary`);
  - `SystemWidget` (`settings.read`: `app_version`, `audit_last_verified`, `failed_jobs` count);
  - `GET /dashboard` (`dashboard.view`).

**Interfaces:**
- Consumes: Task 4 contracts.
- Produces:
  - `GET /audit-logs` items: `{ id, occurred_at, actor: { id, name, roles }, action, module, subject_type, subject_id, outcome, ip, trace_id, reason }`.
  - Detail adds `user_agent`, `terminal_id`, `changes`, `prev_hash`, `hash`.
  - Filters: `filter[from]`, `filter[to]`, `filter[actor]` (username), `filter[module]` (action prefix), `filter[action]`, `filter[subject_type]`, `filter[subject_id]`, `filter[outcome]`, `filter[ip]`. Sort: `occurred_at` or `-occurred_at` only.
  - `GET /audit-logs/actions` is **not** added. The frontend groups actions by the module prefix found in the results plus a static list per module (`frontend/src/modules/audit/action-catalog.js`).
  - `GET /dashboard` → `{ data: [{ key, data }] }` in registry order.

- [ ] **Step 1: Write the failing tests:**
  - "filters by action and by actor username" (acceptance criterion 6);
  - "shows an SPI field as [REDACTED] in the detail diff";
  - "verify detects a row whose changes were altered in the database" (tamper with the migrator connection);
  - "verify is audited as audit.verified with outcome failed and raises AUDIT_CHAIN_INVALID";
  - "verify over a range checks only rows in range and links to the row before";
  - "export: CSV header row; cell =1+1 becomes '=1+1; 10,001 matches give 422 EXPORT_TOO_LARGE; audited audit.exported with the filter and row count";
  - Review Focus 5 inputs;
  - "the user without audit.read gets 403".
  - Privacy:
    - "with a published notice, an unacknowledged user gets 403 PRIVACY_ACK_REQUIRED on /users but 200 on /auth/me";
    - "acknowledging stores user, version, time and IP and lifts the gate";
    - "publishing version 2 brings the gate back" (acceptance criterion 5);
    - "acknowledging an old version gives 409 PRIVACY_NOTICE_OUTDATED" (Review Focus 4);
    - "no gate when nothing is published".
  - Dashboard:
    - "an Auditor gets security and system; an HR Officer gets security only";
    - "a Cashier gets 403";
    - "widget data is cached for 60 s per user" (FrozenClock plus cache assertion).
- [ ] **Step 2:** Run. Expect FAIL.
- [ ] **Step 3:** Implement. Filters bind every value; LIKE values escape `%`, `_` and `\`; the verifier reads in chunks of 1,000.
- [ ] **Step 4:** Run `make test`, `make analyse` and `make ci-openapi`. Expect PASS.
- [ ] **Step 5:** Commit per area.

### Task 7 (Agent C): Shell, nav registry, dashboard page, privacy modal and page

**Files:**
- Create:
  - `frontend/src/core/nav-registry.js`: `registerNav(entry)`, `navGroups(session)`. The entry shape is `{label, icon, route, permission, group, order}`; the group order is Dashboard, POS, People, Payroll, Reports, Administration.
  - `frontend/src/core/widget-registry.js`: `registerWidget(key, render)`, `rendererFor(key)`.
  - `frontend/src/core/regional.js`: `formatDate(iso)` and `formatMoney(centavos)`, using `session.user().regional`.
  - `frontend/src/modules/dashboard/{dashboard-page.js, security-widget.js, system-widget.js, register.js}`.
  - `frontend/src/modules/privacy/{markdown.js, privacy-ack-modal.js, privacy-page.js, register.js}`.
- Modify:
  - `components/app-shell.js`: grouped nav (`setNav(groups)`), user menu, session timer (`mm:ss` to `idle_expires_at`, `role="timer"` with `aria-live="off"`; the Spec 05 60-second warning still announces), environment badge (`LOCAL` / `STAGING` / `PRODUCTION`).
  - `modules/auth/session-controls.js`: nav entries via `registerNav`.
  - `routes.js`: `/` becomes the dashboard and `/privacy` uses the new page.
  - `main.js`: imports each module's `register.js`; after `session.load`, it checks `/me/privacy-acknowledgment`.
  - `core/api-client.js`: a 403 `PRIVACY_ACK_REQUIRED` opens the modal, then retries once.
- Delete: `modules/auth/privacy-page.js`.

**Interfaces:**
- `markdown.js` exports `renderNotice(html: string): DocumentFragment`. It uses a Trusted Types policy named `privacy-markdown`. Allowed tags: `p h1 h2 h3 h4 ul ol li strong em a code pre blockquote hr br`. Only `a[href]` with `http:`, `https:` or `mailto:` is kept, plus `rel="noopener noreferrer"`. Everything else is unwrapped (text kept).
- The modal is `app-modal` with no close button and no Esc. The user can acknowledge, sign out, or read the full page.

- [ ] **Step 1: Write the failing Vitest tests:**
  - "nav shows only permitted entries, grouped and ordered" (acceptance criterion 1);
  - "a group with no permitted entries is hidden";
  - "renderNotice drops script, onclick and javascript: links";
  - "the modal posts the version and closes; on 409 it reloads the text";
  - "the dashboard renders only the widgets it receives, and an unknown key renders nothing";
  - "a user without dashboard.view who opens / goes to /account";
  - "formatDate honours DD/MM/YYYY and Asia/Manila";
  - "the session timer counts down".
- [ ] **Step 2:** Run `docker compose run --rm node npm test`. Expect FAIL.
- [ ] **Step 3:** Implement with design-system tokens (section 09 sidenav groups, section 13 dashboard cards).
- [ ] **Step 4:** Run `make ci-js`. Expect PASS; the size budget keeps initial JS ≤ 150 KB gzipped.
- [ ] **Step 5:** Commit per component.

### Task 8 (Agent D): Settings pages and Audit Log viewer

**Files:**
- Create:
  - `frontend/src/modules/settings/{settings-page.js, schema-form.js, logo-field.js, privacy-notice-editor.js, register.js}`;
  - `frontend/src/modules/audit/{audit-log-page.js, audit-filters.js, audit-detail-drawer.js, verify-dialog.js, action-catalog.js, register.js}`;
  - `frontend/src/components/app-drawer.js`: a side sheet on `<dialog>`, full-screen below 720 px, focus-trapped, closes on Esc.

**Behaviour:**
- **Settings** lives at `/admin/settings/:group`, with tabs company, regional, security and privacy (`app-tabs`).
  - `schema-form` builds one `app-form-field` per key from `GET /settings/schema`: Int becomes a number input with min and max; Enum becomes a select; String longer than 200 characters becomes a textarea; Json role list becomes a checkbox group with the locked roles ticked and disabled.
  - Saving sends only changed keys with `If-Match`; re-auth is handled by `app-reauth-dialog`.
  - A 412 shows "Someone else changed these settings. Reload to see them." with a Reload button.
  - Read-only (only `settings.read`): every field is disabled, there is no Save button, and a notice reads "You can view these settings but not change them."
  - The privacy tab has a Markdown textarea, a sanitised preview (`renderNotice` on the server's `body_html` after publish; before publish a plain-text preview), and "Publish new version", which confirms with `app-confirm`.
- **Audit log** lives at `/admin/audit`.
  - Filters form; `app-data-table` with server pagination; cards below 720 px (ADR 010).
  - A row opens `app-drawer` with the before/after diff table (`[REDACTED]` shown as a muted "Redacted" tag), trace ID and hash.
  - "Verify chain" opens a date-range dialog. After re-auth it shows `valid`, `checked` and `first_invalid_id`, announced with `role="status"`.
  - "Export CSV" uses the current filters and downloads through a Blob URL. A 422 `EXPORT_TOO_LARGE` shows its detail next to the button.
  - There are no edit or delete controls.

- [ ] **Step 1: Write the failing Vitest tests:**
  - "builds fields with schema bounds";
  - "maps 422 errors.idle_minutes to the field";
  - "sends If-Match and only changed keys";
  - "shows the 412 message";
  - "read-only mode has no Save";
  - "locked MFA roles are disabled";
  - "audit filters build filter[...] query params";
  - "the drawer shows Redacted for [REDACTED]";
  - "verify shows the invalid row";
  - "export downloads, and 422 shows its detail".
- [ ] **Step 2:** Run. Expect FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run `make ci-js`. Expect PASS.
- [ ] **Step 5:** Commit per page.

---

## Wave 3 — Lead: integration

### Task 9: Merge, wire, authorization matrix, e2e

**Files:**
- Modify: `backend/tests/Support/AuthorizationMatrix.php` (only if a new marker type is needed: the logo, notice and health routes are public)
- Modify: `backend/config/api.php` (public routes `GET api/v1/company/logo` and `GET api/v1/privacy/notice`)
- Create:
  - `frontend/e2e/admin-shell.spec.js`;
  - `frontend/e2e/settings.spec.js`;
  - `frontend/e2e/audit.spec.js`;
  - `frontend/e2e/privacy-ack.spec.js`.

- [ ] **Step 1:** Merge the four worktree branches in order A, B, C, D. Run `make ci` (without e2e). Expect PASS.
- [ ] **Step 2:** Run the authorization matrix. Every new `permission:` route × 11 roles, plus 401 when signed out. Expect PASS with no new rows (acceptance criterion 7).
- [ ] **Step 3: Write the e2e scenarios, each in all 9 projects with the page baseline (axe 0 serious/critical, 44 px, no overflow at 320 px):**
  - The Super Admin publishes notice v1.
  - The HR user signs in, sees the modal, acknowledges it, and sees the dashboard with the Security widget only. The nav has no Settings or Audit entries, and `/admin/settings/company` shows the 403 page (acceptance criterion 1).
  - The admin sets the idle timeout to 10 and sees the new value after a reload.
  - The Auditor opens Settings read-only and the audit log; filters by action `settings.updated`; opens the detail and sees the before/after; runs Verify (valid).
  - Keyboard only: reach every settings control and every audit filter, and open and close the drawer (acceptance criterion 8).
- [ ] **Step 4:** Run `make e2e`, then `make admin` (because e2e wipes `erp_dev`). Expect PASS.
- [ ] **Step 5:** Commit `test(e2e): spec 06 scenarios`.

## Wave 4 — Lead: reviews and close-out

### Task 10: Reviews, report, docs

- [ ] Run `security-review`, `database-review` and `accessibility-review`. Fix findings test-first; record the rest.
- [ ] Do a fresh-clone check in `.worktrees/fresh-clone` (GD build, `make setup` to `admin`).
- [ ] Write `docs/reports/spec-06-admin-shell-settings-audit.md`, covering acceptance criteria with evidence, controls, CI output, reviews, STRIDE, limitations, deviations, and what Specs 07 and 08 need. Update `docs/specs-progress.md`, `docs/CHANGELOG.md`, the module READMEs, `docs/runbooks/local-development.md` (GD rebuild) and the Obsidian notes.
- [ ] Run `make ci`. Every job must pass. Stop and report. Push and PR only with the owner's approval.

## Acceptance criteria map

| # | Criterion | Task |
|---|---|---|
| 1 | Nav shows permitted entries; forbidden route → 403 in the UI and the API | 7, 9 |
| 2 | Dashboard returns only permitted widgets; Auditor has no write actions | 6, 7 |
| 3 | 422 bounds, 412 stale `If-Match`, audited save, next request sees it | 5 |
| 4 | Idle timeout 10 min takes effect (FrozenClock) | 3 |
| 5 | New notice forces re-acknowledgment; stored with the version | 6, 9 |
| 6 | Audit filter by action and actor, `[REDACTED]` diff, verify detects tampering | 6, 8 |
| 7 | Authorization matrix covers all new endpoints | 9 |
| 8 | axe 0 serious/critical; keyboard reaches every control | 7, 8, 9 |
