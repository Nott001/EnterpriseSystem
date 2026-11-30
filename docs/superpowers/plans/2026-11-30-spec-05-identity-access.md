# Spec 05 — Identity & Access Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Secure sign-in with MFA, server-side sessions and permission-based access, plus the User Accounts and My Account pages. Later specs rely on `CurrentUser` and `Authorizer`.

**Architecture:**
- **Backend:** a new `Identity` module (Domain / Application / Infrastructure / Http / Contracts), behind the Spec 04 HTTP platform. Laravel Sanctum (SPA cookie mode) runs over database sessions. Our own application services handle login, MFA, reset and step-up (ADR 017).
- **Wiring:** Identity binds the Shared `ActorResolver` and `PermissionChecker`, so every existing `permission:` route becomes real.
- **Frontend:** `session.js`, the router guard and `api-client` gain authentication; new pages cover login, My Account and user administration.

**Tech Stack:** As Spec 04, plus `laravel/sanctum` ^4.5 and `uqr` 0.1.3. The breached-password list comes from SecLists (ADR 017).

**Spec:** `project-prompt-specs/05-identity-access.md`, read with 00, 01, 01b (§6.2 wins on columns), 02, 03 (AUTH, SESS, AC, LOG-03, LOG-05, OPS-03), the design system (sections 12 `/login` and 16 `/account`), Spec 04 §7 "Provides", and ADRs 004 and 017–024.

## Global Constraints

Everything in the Spec 04 plan's Global Constraints still applies. In addition:

- **Passwords:**
  - Hashed with Argon2id (`config/hashing.php` driver `argon2id`; memory, time and threads from env with defaults 65536 / 4 / 1).
  - Policy (AUTH-02): 12–128 characters, any Unicode, no composition rules.
  - Rejected: anything on the committed breached list (case-insensitive after NFKC), and anything containing the username, the email local part or any display-name word of 4 or more letters (case-insensitive).
- **Usernames:** match `^[a-z0-9._-]{3,32}$`, lowercased on input, unique.
- **Stored secrets:**
  - Emails: encrypted (`email_enc`, Laravel encrypter) plus `email_bidx` = HMAC-SHA256 of the lowercased, trimmed email with `BLIND_INDEX_KEY`.
  - MFA secrets: encrypted.
  - Recovery codes: Argon2id hashes.
  - Reset tokens: SHA-256 hex of a 256-bit random token.
  - Login attempts: `username_hash` is SHA-256 hex of the lowercased attempted username.
- **Never returned by the API, written to logs, or put in audit `changes`:** password hashes, MFA secrets, recovery codes (except in the one response that shows them once), reset tokens, session IDs.
- **Session cookie:**
  - Name `__Host-session`; attributes `Secure`, `HttpOnly`, `SameSite=Lax`, `Path=/`, no `Domain`.
  - The `XSRF-TOKEN` cookie is not HttpOnly; it is read by `api-client`.
  - CSRF comes from `GET /api/v1/auth/csrf` (ADR 004 note).
- **Session lifecycle:**
  - The session ID is regenerated on login, after MFA verification, after a password change, and when the user's own roles change (SESS-02).
  - Logout and revocation delete the session row (SESS-04).
- **Timeouts:**
  - Settings `session.idle_minutes` (15, 5–30), `session.cashier_idle_minutes` (15, 5–30) and `session.absolute_hours` (12, 1–12), all in group `session` (ADR 021).
  - An expired session answers 401 `SESSION_EXPIRED`.
- **Step-up re-auth (AUTH-07):** valid 10 minutes, stored in the session. Protected routes use the `reauth` middleware, which answers 401 `REAUTH_REQUIRED`.
- **Login steps:** follow ADR 018. A restricted session answers 403 with `AUTH_MFA_REQUIRED` or `PASSWORD_CHANGE_REQUIRED` outside its allow-list.
- **Lockout:** follows ADR 020. A locked account with correct credentials gets 423 `AUTH_LOCKED` with a `Retry-After` header; everything else gets 401 `AUTH_INVALID_CREDENTIALS` with title "Invalid username or password." (AUTH-03). Response time is equalised by verifying against a dummy Argon2id hash when the user does not exist.
- **Error codes:**
  - From the spec: `AUTH_INVALID_CREDENTIALS`, `AUTH_LOCKED`, `AUTH_MFA_INVALID`, `AUTH_MFA_REQUIRED`, `REAUTH_REQUIRED`, `USER_SELF_MODIFICATION`, `ROLE_GRANT_FORBIDDEN`, `SUPER_ADMIN_LIMIT`, `PASSWORD_POLICY`, `USERNAME_TAKEN`.
  - Added by ADRs 018 and 021: `PASSWORD_CHANGE_REQUIRED`, `SESSION_EXPIRED`.
  - Added by this plan: `EMAIL_TAKEN`, `RESET_TOKEN_INVALID`, `MFA_ALREADY_ENROLLED`, `MFA_NOT_ENROLLED`.
- **Responses** follow 02 §3: single `{ "data": { "id", "type", … }, "meta": { "etag" } }`; lists `{ data, meta.page, links }`. `PATCH /users/{id}` requires `If-Match` (02 §5 "profiles"). No Spec 05 endpoint needs `Idempotency-Key`.
- **Audit (LOG-03):** every action in the Audit action list below writes one audit row in the same transaction as the change. Fields `email` and `display_name` are registered as `PI`.
- **Alerts (ADR 022):** a log record at `alert` level with context `security_alert` = `SUPER_ADMIN_LOGIN` | `ACCOUNT_LOCKED` | `REPEATED_LOCKOUT` (second or later lockout within 24 h), `user_ulid` and `trace_id`, and nothing else.
- **UI:**
  - Pages follow the design system with the ADR 023 changes.
  - Every page passes the Spec 04 e2e baseline (axe `wcag22aa`, 44px targets, no overflow at 320px) in all 9 Playwright projects.
  - The QR code renders as SVG elements through DOM APIs, never HTML strings.

## Audit action list

These are `AuditLogger::record` action codes. Outcome is `success` unless noted.

| Action | When | Subject |
|---|---|---|
| `auth.login` | Login password step. `failed` on wrong credentials, `denied` while locked | the user, or none when the username is unknown (no raw username stored) |
| `auth.mfa_verified` | MFA step passed. `failed` on a wrong code | user |
| `auth.locked` | Lockout starts | user |
| `auth.logout` | Logout | user |
| `auth.reauth` | Step-up. `failed` on a wrong password or code | user |
| `password.changed` | `/me/password` or forced change | user |
| `password.reset_requested` | Forgot, known email only (the response is still 202 either way) | user |
| `password.reset` | Reset completed | user |
| `mfa.enrolled` / `mfa.disabled` / `mfa.recovery_codes_regenerated` | My Account | user |
| `user.created` / `user.updated` / `user.roles_changed` / `user.disabled` / `user.enabled` / `user.unlocked` / `user.mfa_reset` / `user.password_reset_forced` / `user.sessions_revoked` | Admin actions; `reason` is stored where given | target user |
| `session.revoked` | User revokes one of their own sessions | user |

## Review Focus

These are the five inputs or conditions most likely to bite a real user that no acceptance criterion pins. Each is pinned in the owning task.

1. **Two login requests racing past the lockout threshold.** Two parallel wrong-password logins at failure 4 must produce exactly one lockout of the right length, never a skipped lock or a doubled level. Pinned in Task 4 with a row lock on `iam_users` during the failure update.
2. **A TOTP code submitted twice in parallel** (double-tap on "Verify") must succeed once; the second gets `AUTH_MFA_INVALID`. Pinned in Task 4, where the `last_used_step` update is conditional (`WHERE last_used_step IS NULL OR last_used_step < ?`).
3. **Removing the last active Super Admin** by disabling, removing the role, or "reset MFA then lock out" must fail with `SUPER_ADMIN_LIMIT`. So must a 4th grant. Pinned in Task 5.
4. **A `next` parameter crafted for open redirect:** `//evil.example`, `/\evil.example`, `https://evil.example`, `javascript:alert(1)`, `/%2F%2Fevil.example` and `\\evil` must all land on `/`. Pinned in Task 6.
5. **Usernames and emails pasted with stray case and whitespace** (` Ana.Cruz `, `ANA@EXAMPLE.TEST `) must log in and match uniquely; a mixed-case duplicate must be rejected as taken. Pinned in Tasks 2 and 5.

---

## Execution waves and ownership

| Wave | Tasks | Who | Notes |
|---|---|---|---|
| 1 (sequential) | 1, 2, 3 | Lead | Dependencies, config, migrations, grants, seeders, settings; Identity contracts and domain core; persistence, auth guard, `CurrentUser`, test sign-in helper |
| 2 (parallel, 4) | 4, 5, 6, 7 | Subagents A, B, C, D, each in its own worktree branched from `spec/05-identity-access`, test schemas `erp_test_a`…`d` | Owned paths per task. The API contract is the Interfaces section of Task 3, so the frontend tasks don't wait for the backend |
| 3 (sequential) | 8 | Lead | Authorization-matrix harness, OpenAPI, the end-to-end Playwright scenario, `make e2e` user bootstrap |
| 4 (sequential) | 9 | Lead | Docs, full verification, the three reviews, report, progress and changelog |

Before merging any worktree: run its tests plus the full suite on the merged result, and review the diff. No push, PR or merge to `main` without the owner's approval.

---

### Task 1: Dependencies, configuration, migrations, grants, seeders and settings (Lead)

**Files:**
- Modify: `backend/composer.json` and lock (`laravel/sanctum` ^4.5); `frontend/package.json` and lock (`uqr` 0.1.3, exact version)
- Create: `backend/modules/Identity/Infrastructure/Passwords/common-passwords.txt` (SecLists NCSC top 100k, filtered to 12–128 characters, lowercased, NFKC, deduplicated, sorted) and `common-passwords.SOURCE.md` (source URL, commit SHA, licence, filter command)
- Modify: `config/session.php` (cookie `__Host-session`, `secure` true, `http_only` true, `same_site` `lax`, `domain` null, `path` `/`, driver `database`, `lifetime` 720 as the outer bound); `config/sanctum.php` (stateful = `APP_DOMAIN`, `localhost`, `nginx`); `config/hashing.php` (argon2id from env); `config/security.php` (`blind_index_key` from `BLIND_INDEX_KEY`)
- Modify: `bootstrap/app.php` (`statefulApi()`; aliases `authenticated`, `auth.pending`, `reauth`); `.env.example` and `make setup` (generate `BLIND_INDEX_KEY`; Argon2 env defaults)
- Create migrations under `backend/modules/Identity/Database/Migrations/` for the nine `iam_*` tables, exactly per 01b §6.2. Constraint names follow 01b: `chk_iam_users_status`, `uq_iam_users_username`, `uq_iam_users_email_bidx`, `uq_iam_users_employee_ulid`, `idx_iam_users_status_last_login_at`, and so on.
- Modify: `SchemaMacros` (add `enc`, `bidx` and `ver` if missing, per 01b §3); `infra/db/grants.sql` (below); `SchemaLinter` (no rule changes expected; it must pass)
- Create: `backend/modules/Identity/Database/Seeders/IdentitySeeder.php` (roles and permissions per Spec 05 §2 plus DPO, ADR 019; idempotent upserts); `DatabaseSeeder` calls it
- Modify: Identity `ModuleServiceProvider` (define the three session settings in `SettingsSchema`; register audit classifications)
- Create: `backend/modules/Identity/Http/routes.php`, which requires `Http/Routes/auth.php`, `account.php` and `users.php` when they exist (the module loader mounts only `Http/routes.php`), plus empty placeholders for the three files so each subagent edits only its own
- Test: `backend/modules/Identity/Tests/Database/IdentitySchemaTest.php`, `IdentitySeederTest.php`; `tests/Architecture/DbGrantsTest.php` (extended)

**Grants:**
- `app_rw`:
  - SELECT, INSERT, UPDATE, DELETE on `iam_users`, `iam_user_roles`, `iam_mfa`, `iam_recovery_codes`, `iam_password_resets` and `sessions`.
  - SELECT, INSERT, DELETE on `iam_login_attempts` (purge only).
  - SELECT only on `iam_roles`, `iam_permissions` and `iam_role_permissions` (AC-02: roles change only through seeders, which run as `app_migrator`).
- `app_readonly`:
  - Column-level SELECT on `iam_users` without `password_hash` and `email_enc`.
  - SELECT on `iam_roles`, `iam_permissions`, `iam_role_permissions` and `iam_user_roles`.
  - `iam_mfa` without `secret_enc`.
  - `iam_recovery_codes` without `code_hash`.
  - `iam_password_resets` without `token_hash`.
  - `iam_login_attempts` in full.

- [ ] **Step 1: Write the failing tests.**
  - **`IdentitySchemaTest`:**
    - The schema linter reports no violations.
    - `iam_users.username` rejects a duplicate.
    - `chk_iam_users_status` rejects `'deleted'`.
    - Deleting a user cascades to `iam_user_roles`, `iam_mfa`, `iam_recovery_codes` and `iam_password_resets`.
  - **`IdentitySeederTest`:**
    - 11 roles with the 01b codes, and 21 permissions (the 20 matrix rows, with `self.payslips` and `self.profile` counted separately).
    - Exact grants for three spot rows: `users.grant_privileged` → only `SUPER_ADMIN`; `pos.authorize` → only `SUPERVISOR`; `self.profile` → all 11 roles.
    - `is_privileged` and `requires_mfa` flags per ADR 019.
    - Running the seeder twice changes nothing.
  - **`DbGrantsTest` additions:**
    - `app_rw` cannot `UPDATE iam_roles` (error 1142).
    - `app_rw` cannot `UPDATE iam_login_attempts`.
    - `app_readonly` cannot select `iam_users.password_hash` or `iam_mfa.secret_enc`.
- [ ] **Step 2: Run** `make test` → FAIL.
- [ ] **Step 3: Implement** per Files and Grants. Fetch the password list once and record the commit SHA in `SOURCE.md`. Run `make grants` (or `db:grants`) for `erp_dev` and `erp_test`.
- [ ] **Step 4: Run** `make test && make analyse && make ci-migrations` → PASS. `grep -c '' common-passwords.txt` is recorded in `SOURCE.md`, and the list contains `password1234`.
- [ ] **Step 5: Commit** `feat(identity): sanctum, iam schema, grants, role and permission seeders, session settings`

---

### Task 2: Identity contracts and domain core (Lead)

**Files:** `backend/modules/Identity/Contracts/**`, `backend/modules/Identity/Domain/**`, and Shared `Application/BlindIndexer.php` plus `Infrastructure/HmacBlindIndexer.php`. Tests go in `backend/modules/Identity/Tests/Unit/**`.

**Interfaces (Produces; every later task relies on these names):**
- `Modules\Identity\Contracts\UserIdentity`: `final readonly class (string $ulid, string $username, string $displayName, list<string> $roles, list<string> $permissions, ?string $employeeUlid, ?string $terminalUlid)`. `$terminalUlid` is always null until Spec 08.
- `interface CurrentUser { public function identity(): ?UserIdentity; public function can(string $permission): bool; }` — returns null when nobody is signed in or the session is still pending MFA.
- `interface Authorizer { public function require(string $permission): void; public function requireFor(Policy $policy, string $ability, mixed $subject): void; }`
  - Nobody signed in → `AuthenticationException`.
  - Not allowed → Shared `Forbidden`.
- `abstract class Policy { abstract public function allows(UserIdentity $user, string $ability, mixed $subject): bool; }` — the base for object-level checks (AC-03).
- `interface UserDirectory { /** @param list<string> $ulids @return array<string, string> ulid => display name */ public function displayNames(array $ulids): array; }`
- `interface EmployeeLookup { public function isAvailable(): bool; public function find(string $employeeUlid): ?EmployeeSummary; /** @return list<EmployeeSummary> */ public function search(string $q, int $limit = 10): array; }` and `final readonly class EmployeeSummary(string $ulid, string $employeeNo, string $displayName)`. `NullEmployeeLookup::isAvailable()` is false.
- `interface UserAccountExtension { public function key(): string; public function title(): string; public function permission(): string; /** @return array<string, mixed> */ public function data(string $userUlid): array; }` and `interface UserAccountExtensionSlot { public function register(UserAccountExtension $extension): void; /** @return list<UserAccountExtension> */ public function all(): array; }`
- `interface UserAccounts { public function disableForEmployee(string $employeeUlid, string $reason): void; }` — the OPS-03 hook. It runs in the caller's transaction, disables the account, deletes its sessions, records `user.disabled` and raises `UserDisabled`. It does nothing when no account is linked.
- Events in `Contracts\Events` (readonly, carrying `userUlid` plus the named fields):
  - `UserLoggedIn`
  - `LoginFailed(?userUlid)`
  - `UserLockedOut(lockedUntil)`
  - `UserCreated`
  - `RolesChanged(list<string> before, list<string> after)`
  - `MfaChanged(string change)`
  - `PasswordChanged`
  - `UserDisabled(reason)`
- **Domain** (pure PHP, Clock passed in):
  - `Username::fromInput(string): Username` lowercases and trims, and throws `DomainRuleViolation('VALIDATION', …)` on a pattern mismatch.
  - `EmailAddress::normalise(string): string` trims and lowercases.
  - `PasswordPolicy(BreachedPasswordList $list)` with `->violations(string $password, PasswordContext $ctx): list<string>`. The codes are `TOO_SHORT`, `TOO_LONG`, `BREACHED` and `CONTAINS_PERSONAL_INFO`; `PasswordContext(username, ?email, displayName)`. The HTTP message for each code is fixed by Task 4 and listed there.
  - `interface BreachedPasswordList { public function contains(string $normalisedLowercase): bool; }`
  - `Totp`:
    - `generateSecret(): string` — 20 random bytes, base32 without padding.
    - `codeAt(string $secret, int $step): string`
    - `verify(string $secret, string $code, int $unixTime, ?int $lastUsedStep): ?int` — ±1 step; returns the matched step, or null when the code is wrong or its step ≤ `$lastUsedStep`.
    - `otpauthUri(string $issuer, string $account, string $secret): string` — `otpauth://totp/{issuer}:{account}?secret=…&issuer=…&algorithm=SHA1&digits=6&period=30`.
  - `Base32` encode and decode (RFC 4648).
  - `RecoveryCodes::generate(): list<string>` — 10 codes, each `XXXXX-XXXXX` from the alphabet `23456789ABCDEFGHJKLMNPQRSTUVWXYZ`.
  - `LockoutPolicy::lockSecondsAfterFailure(int $failuresInWindow, int $failedAttemptsSinceSuccess): ?int` (ADR 020).
  - `RoleGrantRules::assertCanSetRoles(string $actorUlid, string $targetUlid, list<string> $actorPermissions, list<RoleInfo> $newRoles, list<RoleInfo> $oldRoles, ?string $reason): void` → `USER_SELF_MODIFICATION`, `ROLE_GRANT_FORBIDDEN` (privileged without `users.grant_privileged`), or `VALIDATION` (privileged change without a reason). `RoleInfo(code, isPrivileged, requiresMfa)`.
  - `SuperAdminRules::assertCountAfterChange(int $activeSuperAdminsAfter): void` → `SUPER_ADMIN_LIMIT` when the count is below 1 or above 3.
- **Shared:** `interface BlindIndexer { public function index(string $normalisedValue): string; }`, implemented by `HmacBlindIndexer` (HMAC-SHA256 hex with `config('security.blind_index_key')`; throws when the key is missing or shorter than 32 bytes).

- [ ] **Step 1: Write the failing tests.**
  - **`TotpTest`:** the RFC 6238 Appendix B SHA-1 vectors (seed `12345678901234567890`, times 59, 1111111109, 1111111111, 1234567890, 2000000000, 20000000000), truncated to 6 digits. `verify` accepts steps −1, 0 and +1 and rejects ±2. A code whose step ≤ `lastUsedStep` returns null (replay).
  - **`Base32Test`:** the RFC 4648 vectors.
  - **`RecoveryCodesTest`:** 10 unique codes matching `^[2-9A-HJ-NP-Z]{5}-[2-9A-HJ-NP-Z]{5}$`.
  - **`PasswordPolicyTest`:**
    - `password1234` → `BREACHED`.
    - `ana.cruz-is-here-2026` for username `ana.cruz` → `CONTAINS_PERSONAL_INFO`.
    - `correct horse battery staple` (28 characters with spaces) → no violations.
    - 11 characters → `TOO_SHORT`; 129 characters → `TOO_LONG`.
    - A 12-character emoji passphrase is accepted.
  - **`LockoutPolicyTest`:** window 4 → null; window 5 with 5 failures → 900; at 10 → 1800; at 15 → 3600; a very high count caps at 86400.
  - **`RoleGrantRulesTest`:** self change → `USER_SELF_MODIFICATION`; IT Admin (no `users.grant_privileged`) granting `PAYROLL_APPROVER` → `ROLE_GRANT_FORBIDDEN`; Super Admin granting it with no reason → `VALIDATION`, and with a reason → OK. Removing a privileged role follows the same rules.
  - **`SuperAdminRulesTest`:** 0 → throws, 1 → OK, 3 → OK, 4 → throws.
  - **`UsernameTest`** (Review Focus 5): ` Ana.Cruz ` → `ana.cruz`; `ab` and `ana cruz` throw.
  - **`HmacBlindIndexerTest`:** stable output for a fixed key; a different key gives a different index; a short key throws.
- [ ] **Step 2: Run** `make test` → FAIL.
- [ ] **Step 3: Implement** per Interfaces. No Illuminate imports in Domain (the arch test enforces this).
- [ ] **Step 4: Run** `make test && make analyse` → PASS, with Identity Domain coverage 100%.
- [ ] **Step 5: Commit** `feat(identity): contracts and domain core (TOTP, password policy, lockout, role rules)`

---

### Task 3: Persistence, auth guard, CurrentUser binding and test helpers (Lead)

**Files:** `backend/modules/Identity/Infrastructure/**` (repositories, `UserRecord` Eloquent model implementing `Authenticatable`, `FileBreachedPasswordList`, `SessionCurrentUser`, `SessionStage`, `NullEmployeeLookup`, `InMemoryUserAccountExtensionSlot`, `DatabaseUserDirectory`), `config/auth.php` (guard `web`, provider `iam` → `UserRecord`), the Identity provider bindings, and `backend/tests/Support/SignsIn.php`.

**Interfaces (Produces):**
- `SessionStage` enum, string-backed and stored in session key `auth.stage`: `PendingMfa`, `PasswordChange`, `MfaEnrollment`, `Complete`. Further session keys: `auth.pending_user_id` (only before MFA), `auth.started_at` and `auth.last_activity_at` (unix seconds), and `auth.reauth_until` (unix seconds, or absent).
- The Shared `ActorResolver` and `PermissionChecker` are bound to `SessionCurrentUser`.
  - `currentUserUlid()` returns the authenticated user's ULID for every stage after the password (MFA verified, or no MFA enrolled). It returns null for `PendingMfa`.
  - `currentRoles()` and `allows()` read roles and permissions once per request.
- Repositories (`Modules\Identity\Infrastructure\Persistence`), query builder or Eloquent, all via `app_rw`:
  - `UserRepository`: `findByUlid`, `findByUsername`, `findByEmail(string $normalised)` (via the blind index), `create(array): UserRecord`, `save(UserRecord)` (increments `version`), `lockForUpdate(int $id)`, `activeSuperAdminCount(): int`.
  - `RoleRepository`: `all()`, `byCodes(list<string>)`, `rolesOf(int $userId)`, `permissionsOf(int $userId)`, `setRoles(int $userId, list<int> $roleIds, string $grantedBy, ?string $reason)`.
  - `MfaRepository`: `get`, `saveSecret`, `confirm`, `markStepUsed(int $userId, int $step): bool` (conditional update), `delete`, `replaceRecoveryCodes`, `useRecoveryCode(int $userId, string $code): bool` (marks `used_at`).
  - `SessionRepository`: `listForUser(int $userId): list<SessionInfo>` with `SessionInfo(string $publicId /* sha256 */, ?string $ip, ?string $userAgent, int $lastActivity)`; `deleteByPublicId(int $userId, string $publicId): bool`; `deleteAllForUser(int $userId, ?string $exceptSessionId)`.
  - `LoginAttemptRepository`: `record(string $usernameHash, ?string $ip, bool $succeeded, DateTimeImmutable $at)`, `failuresSince(string $usernameHash, DateTimeImmutable $since): int`, `purgeOlderThan(DateTimeImmutable)`.
  - `PasswordResetRepository`: `create(int $userId, string $tokenHash, DateTimeImmutable $expires)`, `findValid(string $tokenHash, DateTimeImmutable $now)`, `markUsed(int $id)`, `deleteForUser(int $userId)`.
- **Test helper** `Tests\Support\SignsIn` trait: `signInAs(array $roleCodes = ['ADMIN'], array $attributes = []): UserRecord` creates a user with those roles, logs them into the `web` guard with `auth.stage = Complete` and fresh timestamps, and returns the record. Also `signInPending(UserRecord $user, SessionStage $stage)`. Spec 04's `HttpTestDoubles::signIn` stays for platform tests.

**API contract for Tasks 4–7.** JSON field names are exact. Every user resource has `type: "user"`.

- `UserResource`: `{ id, type, username, display_name, email|null, status, roles: [{code, name}], mfa_enrolled, mfa_required, must_change_password, locked_until|null, last_login_at|null, employee_id|null, created_at, updated_at }`.
  - `GET /users/{id}` adds `extensions: { <key>: {title, data} }` and the header `ETag: "<ulid>:<version>"`.
- **Auth:**
  - `GET /auth/csrf` → 204 and sets the XSRF cookie.
  - `POST /auth/login {username, password}` → 200 `{data: {status}}`, where `status` is `ok`, `mfa_required`, `password_change_required` or `mfa_enrollment_required`. Errors: 401 `AUTH_INVALID_CREDENTIALS`; 423 `AUTH_LOCKED` with `Retry-After`.
  - `POST /auth/mfa/verify {code}` → 200 `{data: {status}}`. Error: 401 `AUTH_MFA_INVALID`.
  - `POST /auth/logout` → 204.
  - `GET /auth/me` → 200 `{data: {user: UserResource, permissions: [...], session: {stage, idle_expires_at, absolute_expires_at, reauth_until|null}, terminal: null}}`. Error: 401 when signed out.
  - `POST /auth/reauth {password}` or `{code}` → 200 `{data: {reauth_until}}`.
  - `POST /auth/password/forgot {email}` → 202, no body.
  - `POST /auth/password/reset {token, password}` → 204. Errors: 422 `RESET_TOKEN_INVALID`, 422 `PASSWORD_POLICY` with `errors.password`.
- **My Account:**
  - `POST /me/password {current_password, password}` → 204.
  - `POST /me/mfa/setup` → 200 `{data: {secret, otpauth_uri}}`.
  - `POST /me/mfa/confirm {code}` → 200 `{data: {recovery_codes: [10]}}`.
  - `DELETE /me/mfa` (reauth) → 204; 422 `AUTH_MFA_REQUIRED` when a role requires MFA.
  - `POST /me/mfa/recovery-codes` (reauth) → 200 `{data: {recovery_codes}}`.
  - `GET /me/sessions` → `{data: [{id, ip, user_agent, last_active_at, current}]}`.
  - `DELETE /me/sessions/{id}` → 204. The current session can't be revoked here (422 `VALIDATION`); use logout.
  - `GET /me/security-activity` → `{data: [{action, outcome, occurred_at, ip}]}`: the user's own audit rows for the actions in the Audit action list, newest 20. This endpoint is an addition the spec implies (§3 My Account); it needs the Audit query contract below.
- **Admin:**
  - `GET /users?filter[status]=&filter[role]=&q=&sort=&page[number]=&page[size]=` — sort fields `username`, `display_name`, `last_login_at`, `created_at`.
  - `POST /users {username, display_name, email?, roles[], status, must_change_password, initial_password: "reset_link" | "generated", reason?}` → 201 `UserResource`, plus `meta.one_time_password` only when generated. Errors: 422 `USERNAME_TAKEN`, `EMAIL_TAKEN`, `ROLE_GRANT_FORBIDDEN`.
  - `GET /users/{id}`.
  - `PATCH /users/{id} {display_name?, email?}` with `If-Match` → 200.
  - `PUT /users/{id}/roles {roles[], reason?}` (reauth) → 200.
  - `POST /users/{id}/disable {reason}`, `/enable`, `/unlock`, `/reset-mfa {reason}` (reauth), `/force-password-reset`, `/revoke-sessions` → 200 `UserResource`.
  - `GET /roles` → `{data: [{code, name, is_privileged, requires_mfa, permissions: [...]}]}`.
- **Audit contract addition** (Lead, in `Modules\Audit\Contracts`): `interface AuditTrailQuery { /** @param list<string> $actions @return list<AuditEntry> */ public function recentForUser(string $userUlid, array $actions, int $limit): array; }` with `AuditEntry(string $action, string $outcome, DateTimeImmutable $occurredAt, ?string $ip)`. It matches rows where `actor_user_ulid` or `subject_ulid` equals the user.

- [ ] **Step 1: Write the failing tests.**
  - **`SessionCurrentUserTest`:** signed out → null and `allows` false. `signInAs(['HR'])` → roles `['HR']` and permissions equal to the seeded HR set; `allows('users.manage')` is false. `PendingMfa` → null.
  - **`RepositoriesTest`:**
    - `findByEmail(' ANA@EXAMPLE.TEST ')` finds `ana@example.test` (Review Focus 5).
    - `markStepUsed` returns true once, then false for the same step.
    - `useRecoveryCode` works once.
    - `SessionRepository` never returns raw IDs: each `publicId` is 64 hex characters and differs from the row ID.
  - **`AuditTrailQueryTest`:** returns only that user's rows, for the given actions, newest first, limited.
- [ ] **Step 2: Run** `make test` → FAIL.
- [ ] **Step 3: Implement.** Bind `ActorResolver`, `PermissionChecker`, `CurrentUser`, `Authorizer`, `UserDirectory`, `EmployeeLookup` (null), `UserAccountExtensionSlot`, `BreachedPasswordList` and `AuditTrailQuery`.
- [ ] **Step 4: Run** `make test && make analyse && make arch` → PASS. Every Spec 04 test still passes: the `permission:` routes now use the real checker, and test routes sign in through `SignsIn` or `HttpTestDoubles`.
- [ ] **Step 5: Commit** `feat(identity): persistence, session guard, CurrentUser and Authorizer bindings`

---

### Task 4: Authentication backend (Subagent A)

**Owned paths:** `backend/modules/Identity/Application/Auth/**`, `backend/modules/Identity/Http/Auth/**`, `backend/modules/Identity/Http/Middleware/**`, `backend/modules/Identity/Infrastructure/Console/**`, `backend/modules/Identity/Infrastructure/Mail/**`, `backend/modules/Identity/Http/Routes/auth.php`, `backend/modules/Identity/Tests/{Feature,Database}/Auth/**`.

**Interfaces:**
- Consumes: Tasks 1–3.
- Produces:
  - Routes from the Task 3 contract for `/auth/*`, using these markers:
    - `public` routes are listed in `config/api.php`: `auth/csrf`, `auth/login`, `auth/password/forgot`, `auth/password/reset`.
    - `auth.pending` for `auth/mfa/verify`.
    - `authenticated` for `auth/logout`, `auth/me` and `auth/reauth`.
  - Middleware:
    - `EnforceSessionTimeouts` (api.v1 group): idle and absolute timeouts from Settings, cashier idle for `CASHIER` holders, Clock-based; updates `auth.last_activity_at`.
    - `EnforceAuthStage` (api.v1 group): the ADR 018 allow-list by route name.
    - `RequireRecentReauth` (alias `reauth`).
    - `Authenticated` (alias `authenticated`).
    - `PendingLogin` (alias `auth.pending`).
  - `RateLimiter`s used: `login` on login, `mfa` on mfa/verify and reauth, `password-reset` on forgot and reset.
  - Command `iam:create-super-admin {--username=} {--email=} {--display-name=}` (ADR 024). It prints `One-time password: <pw>` once and exits 1 with `SUPER_ADMIN_LIMIT` when 3 exist.
  - Command `iam:purge` (daily schedule) deletes login attempts older than 90 days and expired or used reset tokens older than 7 days.
  - Mail:
    - `PasswordResetMail`: link `{APP_URL}/reset-password?token=…`; text and HTML views with no inline styles.
    - `PasswordChangedMail` (AUTH-06 notification).
  - Password policy HTTP messages (`errors.password`):
    - `TOO_SHORT` → "Use at least 12 characters."
    - `TOO_LONG` → "Use at most 128 characters."
    - `BREACHED` → "This password is too common. Choose a different one."
    - `CONTAINS_PERSONAL_INFO` → "Don't use your name, username or email in your password."

- [ ] **Step 1: Write the failing tests** (feature tests over HTTP, with `SignsIn` and a frozen Clock).
  - **`LoginTest`:**
    - Unknown user and wrong password both → 401 `AUTH_INVALID_CREDENTIALS` with identical bodies apart from `trace_id`.
    - The dummy-hash path is exercised (a spy on the hasher's `check`).
    - Correct credentials with no MFA and no flags → `ok`, and the session ID changed.
    - With MFA → `mfa_required`; `/auth/me` → 401 while pending.
    - `must_change_password` → `password_change_required`.
    - HR without MFA → `mfa_enrollment_required`.
  - **`LockoutTest`:**
    - 5 wrong passwords → the 6th attempt with the correct password gets 423 `AUTH_LOCKED` with `Retry-After: 900`; with a wrong password it gets 401.
    - `auth.locked` is audited, and an alert record has `security_alert=ACCOUNT_LOCKED`.
    - After 15 minutes (Clock), success resets the counters.
    - A second lockout lasts 1800 seconds and alerts `REPEATED_LOCKOUT`.
  - **Review Focus 1, `LockoutRaceTest`:** two parallel processes (Symfony Process, as in `AuditConcurrencyTest`) send the 5th and 6th wrong passwords → exactly one `auth.locked` row and `locked_until` = now + 900 s.
  - **`MfaVerifyTest`:**
    - A valid TOTP → the next stage or `ok`, and the session ID changed.
    - Reusing the same code → 401 `AUTH_MFA_INVALID`.
    - A recovery code works once, then fails.
    - Wrong code → 401, audited `failed`.
  - **Review Focus 2, `MfaRaceTest`:** two parallel verifies with the same code → one 200 and one 401.
  - **`AuthStageTest`:**
    - In `password_change` stage, `GET /users` → 403 `PASSWORD_CHANGE_REQUIRED`, while `/auth/me` and `/me/password` are reachable.
    - In `mfa_enrollment` stage, everything except `/auth/me`, `/auth/logout` and `/me/mfa/setup|confirm` → 403 `AUTH_MFA_REQUIRED`.
  - **`SessionTimeoutTest`:**
    - Idle 15 minutes + 1 second → 401 `SESSION_EXPIRED`, and the row is deleted.
    - A Cashier with `session.cashier_idle_minutes = 30` survives 20 minutes.
    - Absolute 12 hours + 1 second with constant activity → 401.
    - Logout → the old cookie gets 401 on `/auth/me`.
  - **`ReauthTest`:**
    - A `reauth` route without step-up → 401 `REAUTH_REQUIRED`.
    - `POST /auth/reauth` with the correct password → `reauth_until` = now + 600 s, and the route passes.
    - After 601 seconds → `REAUTH_REQUIRED` again.
    - A wrong password → 401 `AUTH_INVALID_CREDENTIALS`, audited `failed`.
    - A TOTP reauth respects replay protection.
  - **`PasswordResetTest`:**
    - Forgot with an unknown email → 202 and no mail; with a known email (any case or spacing) → 202 and one mail in the `Mail::fake()` outbox.
    - Reset with a valid token → 204: all of that user's sessions deleted, `PasswordChangedMail` sent, `password.reset` audited.
    - Reusing the token → 422 `RESET_TOKEN_INVALID`.
    - The token expires after 60 minutes (Clock).
    - A policy violation → 422 `PASSWORD_POLICY`.
  - **`MeTest`:** `/auth/me` returns the user, the permissions array equal to the role union, and the session expiry times.
  - **`SuperAdminLoginAlertTest`:** a Super Admin completing login emits `security_alert=SUPER_ADMIN_LOGIN`; no alert record contains a username or email.
  - **`CreateSuperAdminCommandTest`:** creates the user with `must_change_password`, prints the one-time password once, refuses the 4th, and `--username='Bad Name'` fails validation.
  - **`CsrfTest`:** `GET /auth/csrf` sets `XSRF-TOKEN` and `__Host-session` with `Secure; HttpOnly; SameSite=Lax; Path=/` (`XSRF-TOKEN` without HttpOnly). A POST without the header → 419 `CSRF_TOKEN_MISMATCH`.
- [ ] **Step 2: Run** `wt.sh a php ./vendor/bin/pest modules/Identity` → FAIL.
- [ ] **Step 3: Implement** per Interfaces. Every audit row is written in the same transaction as its state change. Failure updates take `lockForUpdate` on the user row.
- [ ] **Step 4: Run** the full suite plus `analyse` in the worktree → PASS.
- [ ] **Step 5: Commit** `feat(identity): login, MFA, lockout, sessions, step-up, password reset, super-admin CLI`

---

### Task 5: My Account and user administration backend (Subagent B)

**Owned paths:** `backend/modules/Identity/Application/{Account,Users}/**`, `backend/modules/Identity/Http/{Account,Users}/**`, `backend/modules/Identity/Http/Routes/{account,users}.php`, `backend/modules/Identity/Tests/{Feature,Database}/{Account,Users}/**`.

**Interfaces:**
- Consumes: Tasks 1–3. Uses the `reauth` middleware alias registered in Task 1. In this worktree's tests, step-up is satisfied by setting `auth.reauth_until` through `SignsIn`, so B does not depend on A's code.
- Produces: the `/me/*`, `/users*` and `/roles` routes per the Task 3 contract and permissions per Spec 05 §5; `UserAccounts::disableForEmployee`; `UserResource` and the list query (`ListQuerySpec` with the sort fields above, `page[size]` ≤ 100).

- [ ] **Step 1: Write the failing tests.**
  - **`ChangePasswordTest`:**
    - A wrong current password → 422 with `errors.current_password`.
    - Success → 204: other sessions deleted, the current one kept and regenerated, `must_change_password` cleared, and the stage moves to the next ADR 018 step.
  - **`MfaEnrollmentTest`:**
    - setup → `secret` (32 base32 characters) and `otpauth_uri` with issuer `APP_NAME` and the username.
    - confirm with a valid code → 10 recovery codes, stored hashed (the DB value ≠ the code), `mfa.enrolled` audited, and the stage advances.
    - setup when already confirmed → 422 `MFA_ALREADY_ENROLLED`.
    - `DELETE /me/mfa` without reauth → 401 `REAUTH_REQUIRED`; for an HR user → 422 `AUTH_MFA_REQUIRED`; for an Employee with reauth → 204.
    - Regenerating recovery codes needs reauth and invalidates the old codes.
  - **`MySessionsTest`:** lists 2 sessions with `current` flags and no raw IDs. Revoking the other one → 204 and its cookie gets 401. Revoking the current one → 422.
  - **`SecurityActivityTest`:** returns only own events; another user's events are never included.
  - **`UsersListTest`:** `users.read` required (an HR user gets 403; an Auditor gets 200), filters by status and role, `q` matches username and display name, pagination meta.
  - **`CreateUserTest`:**
    - `reset_link` sends `PasswordResetMail`, and the response has no `one_time_password`.
    - `generated` returns `meta.one_time_password` (≥ 16 characters, passes the policy), and it never appears in the audit row or logs.
    - Duplicate username in another case (`Ana.Cruz` vs `ana.cruz`) → 422 `USERNAME_TAKEN` (Review Focus 5); duplicate email → `EMAIL_TAKEN`.
    - IT Admin creating with `PAYROLL_APPROVER` → 422 `ROLE_GRANT_FORBIDDEN`; Super Admin without a reason → 422; with a reason → 201 and `iam_user_roles.reason` stored.
    - `user.created` audited with `email` redacted.
  - **`UpdateUserTest`:** without `If-Match` → 428; stale → 412; success → 200 with a new ETag and `user.updated`.
  - **`SetRolesTest`:**
    - Reauth required.
    - Own roles → 422 `USER_SELF_MODIFICATION`.
    - IT Admin → Payroll Approver → `ROLE_GRANT_FORBIDDEN`.
    - Success → `user.roles_changed` with before/after codes, and the target's sessions are deleted (privilege change; SESS-02 applies on their next request).
  - **Review Focus 3, `SuperAdminGuardTest`:** with exactly one active Super Admin, each of these returns 422 `SUPER_ADMIN_LIMIT`: removing the role, disabling them, and resetting MFA for the only Super Admin when they are also the actor (self is `USER_SELF_MODIFICATION` first). Granting a 4th → `SUPER_ADMIN_LIMIT`.
  - **`UserActionsTest`:**
    - Disable needs a reason; it deletes sessions and records `user.disabled`.
    - A disabled user's login → 401 `AUTH_INVALID_CREDENTIALS`.
    - Enable, unlock (clears `failed_attempts` and `locked_until`), force password reset (sets the flag and sends the reset mail), revoke sessions.
    - Reset MFA needs reauth plus a reason; afterwards the next login of an MFA-required role gives `mfa_enrollment_required`.
    - Disabling oneself → `USER_SELF_MODIFICATION`.
  - **`DisableForEmployeeTest`** (OPS-03): runs inside an outer transaction; rolling the outer transaction back leaves the account active; committing disables it and deletes its sessions.
  - **`RolesEndpointTest`:** 11 roles with permissions; `users.read` required.
- [ ] **Step 2: Run** `wt.sh b php ./vendor/bin/pest modules/Identity` → FAIL.
- [ ] **Step 3: Implement.** Domain rules come from Task 2. Every write and its audit row share one transaction.
- [ ] **Step 4: Run** the full suite plus `analyse` → PASS.
- [ ] **Step 5: Commit** `feat(identity): my account and user administration endpoints`

---

### Task 6: Frontend authentication core and sign-in pages (Subagent C)

**Owned paths:** `frontend/src/core/{session,router,api-client,permissions,idle}.js` and their tests; `frontend/src/components/app-reauth-dialog.js` and its test; `frontend/src/modules/auth/**`; and `frontend/src/routes.js` (auth routes only, plus the shell nav wiring in `main.js`). The lead adds the `routes.account.js` import from Task 7 at merge time.

**Interfaces:**
- Consumes: the Task 3 API contract; Spec 04 components (`app-modal`, `app-form-field`, `app-toast`, `app-shell.setNav`).
- Produces:
  - **`session`**: `load(): Promise<Me | null>`, `isAuthenticated(): boolean`, `stage(): 'pending_mfa' | 'password_change' | 'mfa_enrollment' | 'complete' | null`, `can(code: string): boolean` (`hasPermission` kept as an alias for the router), `mfaPending(): boolean` (stage ≠ complete), `user()`, `logout(): Promise<void>`, `subscribe(fn): () => void`, `touch()` (resets the idle timer).
  - **`createApiClient` new options:**
    - `onReauthRequired: () => Promise<boolean>` — on 401 `REAUTH_REQUIRED` it awaits the dialog and retries once, keeping the same body and idempotency key.
    - `onResponse: () => void` — calls `session.touch()`.
    - `csrfCookiePath` defaults to `/api/v1/auth/csrf`.
    - A 401 `SESSION_EXPIRED` calls `onUnauthenticated` with that code.
  - **`isSafeNext(next: string): boolean` and `safeNext(next): string`** in `core/router.js`: same-origin relative paths only, otherwise `/`.
  - **Router guard:** an unauthenticated `auth` route → `navigate('/login?next=<current>')`; a restricted stage → the step page (`/login/mfa`, `/login/change-password`, `/login/enroll-mfa`); `/login` while signed in → `/`.
  - **`<app-reauth-dialog>`:** `open(): Promise<boolean>`, with a password field or a "Use authenticator code" toggle, and focus trapped by `app-modal`.
  - **Idle warning:** 60 s before `idle_expires_at`, an `app-modal` reads "Your session is about to expire" with "Stay signed in" (calls `GET /auth/me`) and "Sign out". On expiry the app goes to `/login?reason=expired`.
  - **Pages:**
    - `/login`: username, password, privacy-notice link to `/privacy` (placeholder text until Spec 06), generic error, "Forgot password?".
    - `/login/mfa`: a 6-digit code (`inputmode="numeric"`, `autocomplete="one-time-code"`) or "Use a recovery code".
    - `/login/change-password`: current and new password, with policy hints from AUTH-02.
    - `/login/enroll-mfa`:
      - The QR comes from the lazy-loaded `uqr` matrix, rendered as SVG `rect`s through `document.createElementNS`.
      - The manual-entry key is shown as text, grouped in fours.
      - After confirming, the recovery codes are shown once with "Copy" and "Download as text", and an "I saved these codes" checkbox before "Continue".
    - `/forgot-password`: an email field; the result message is always the same.
    - `/reset-password`: the token is read from the URL, then the new password.
  - All auth pages use the design-system `/login` layout with the ADR 023 changes, and no business data before sign-in.
  - **Nav:** `main.js` calls `shell.setNav` with My Account (`self.profile`) and Admin › Users (`users.read`) after `session.load()`.

- [ ] **Step 1: Write the failing tests** (Vitest).
  - **`router.test.js`, Review Focus 4:** `safeNext` returns `/` for `//evil.example`, `/\\evil.example`, `https://evil.example`, `javascript:alert(1)`, `/%2F%2Fevil.example`, `\\\\evil` and `''`; it keeps `/admin/users?status=active#x`. The guard redirects an unauthenticated user to `/login?next=%2Fadmin%2Fusers`.
  - **`session.test.js`:** `load` maps `/auth/me`; `can` is true only for listed permissions; `logout` clears state and notifies subscribers; a 401 from `load` → signed out.
  - **`api-client.test.js`:**
    - `REAUTH_REQUIRED` → calls `onReauthRequired`; on `true` it retries once with the same `Idempotency-Key`; on `false` it throws the original error.
    - A second `REAUTH_REQUIRED` after the retry is thrown, with no loop.
    - The CSRF path is `/api/v1/auth/csrf`.
  - **`idle.test.js`** (fake timers): the warning appears 60 s before expiry; "Stay signed in" calls `/auth/me` and resets; expiry navigates to `/login?reason=expired`.
  - **`app-reauth-dialog.test.js`:** resolves `true` after a 200; shows the server error on 401; Esc resolves `false`.
  - **`login-page.test.js`:** maps `status` to the next route; a 423 shows "Your account is locked. Try again in 15 minutes." (from `Retry-After`); a 401 shows "Invalid username or password." and focuses the username field.
  - **`enroll-mfa-page.test.js`:** renders an `svg` with `rect` children and no `innerHTML`; the recovery codes appear once, and "Continue" is disabled until the checkbox is ticked.
- [ ] **Step 2: Run** `wt.sh c node npm test` → FAIL.
- [ ] **Step 3: Implement.** ESLint, Trusted Types and CSP rules hold; no inline styles.
- [ ] **Step 4: Run** `wt.sh c node sh -c "npm run lint && npm run typecheck && npm run format:check && npm test && npm run build && npm run size"` → PASS. Initial JS stays ≤ 150 KB, and `uqr` sits in a lazy chunk.
- [ ] **Step 5: Commit** `feat(ui): session, router guard, step-up dialog, idle warning and sign-in pages`

---

### Task 7: Frontend My Account and user administration pages (Subagent D)

**Owned paths:** `frontend/src/modules/account/**`, `frontend/src/modules/admin-users/**`, and their route entries (a separate `routes.account.js` file that `routes.js` imports, to avoid conflicts with C).

**Interfaces:**
- Consumes: the Task 3 API contract; `session.can` and `api` (the Task 6 signatures; until C merges, use a local stub with the same signatures in tests); Spec 04 components (`app-data-table`, `app-tabs`, `app-form-field`, `app-modal`, `app-confirm`, `app-toast`, `app-pagination`).
- Produces:
  - **`/account`** (permission `self.profile`), with tabs Profile, Security, Sessions and Activity.
    - **Profile:** read-only username, display name and email.
    - **Security:**
      - Change password, with the AUTH-02 hint.
      - MFA status, with "Set up" reusing C's enrollment component through `import('../auth/enroll-mfa.js')`.
      - "Turn off" (step-up; hidden when a role requires MFA).
      - "Regenerate recovery codes" (step-up).
    - **Sessions:** a table of device, IP and last active, a "This device" tag, and "Sign out" on the others.
    - **Activity:** the newest 20 security events, in plain language.
  - **`/admin/users`** (`users.read`): `app-data-table` in the cards layout on phones; filters status and role; search; columns Username, Name, Roles (tags), Status (tag), MFA, Last sign-in. "Create user" is shown only with `users.manage`.
  - **`/admin/users/new`** (`users.manage`):
    - Username, display name, email, role checkboxes, status and "must change password".
    - Initial password radio: "Send a reset link" (default) or "Show a one-time password". The latter is the only choice when email is empty.
    - Privileged roles reveal a required "Reason". Privileged roles are disabled without `users.grant_privileged`, with a hint.
    - A generated password is shown once in a modal with "Copy".
  - **`/admin/users/:id`:**
    - A details card (status, MFA, locked until, last login, roles).
    - Edit name and email (`If-Match`; a 412 shows "This user was changed by someone else. Reload to see the latest.").
    - Roles editor (step-up plus reason).
    - Actions: disable or enable (reason), unlock, reset MFA (step-up plus reason), force password reset, revoke sessions. Each is confirmed with `app-confirm`; buttons are hidden without `users.manage`.
    - An extension-slot area renders `extensions` entries generically as title plus key/value list (Spec 08 fills it).

- [ ] **Step 1: Write the failing tests** (Vitest, mocking `api`).
  - **`users-list-page.test.js`:** filters build the query `filter[status]=disabled&filter[role]=HR`; the "Create user" link is absent without `users.manage`.
  - **`user-form.test.js`:**
    - Ticking `PAYROLL_APPROVER` reveals "Reason" and makes it required.
    - Without `users.grant_privileged` the privileged checkboxes are disabled.
    - An empty email forces "Show a one-time password".
    - A 422 `USERNAME_TAKEN` maps to the username field.
  - **`user-detail-page.test.js`:** a 412 on save shows the reload message; "Disable" requires a reason before confirming; actions are hidden for `users.read` only.
  - **`account-page.test.js`:** the MFA "Turn off" button is hidden when `/auth/me` reports a role requiring MFA; the sessions tab marks `current`.
- [ ] **Step 2: Run** `wt.sh d node npm test` → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the same command as Task 6 Step 4 with `wt.sh d` → PASS.
- [ ] **Step 5: Commit** `feat(ui): my account and user administration pages`

---

### Task 8: Authorization matrix harness, OpenAPI, end-to-end scenario (Lead)

**Files:**
- `backend/tests/Authorization/AuthorizationMatrixTest.php` and `backend/tests/Support/AuthorizationMatrix.php`
- `docs/openapi.yaml`
- `tests/Architecture/RoutePermissionTest.php` and `RoutePermissionAuditor.php` (accept the `authenticated` and `auth.pending` markers)
- `frontend/e2e/identity.spec.js` and `frontend/e2e/helpers.js` (TOTP helper using node `crypto`, Mailpit client)
- `Makefile` (`e2e` bootstrap; `admin` target running `iam:create-super-admin` interactively)
- the responsive checks for the new pages in the existing e2e specs

**Harness:**
- For every route with a `permission:` marker, and for each of the 11 roles, sign in as a fully authenticated user holding only that role (with step-up satisfied).
- Call the route with a minimal body and a fixture target user ULID.
- Assert 403 `FORBIDDEN` exactly when the role lacks every listed permission, and otherwise a status that isn't 401 or 403.
- Expected grants are read from the seeded matrix, so later specs extend it by adding routes and seeders, not test rows.
- A second table covers the non-permission markers: `authenticated` routes give 401 when signed out; `auth.pending` routes give 401 when no login is pending.

**`make e2e` bootstrap** (this is a decision for approval, see below): before Playwright runs, the target runs `migrate:fresh --seed` on `erp_dev`, then `iam:create-super-admin --username=e2e.root --email=root@example.test --display-name='E2E Root'`. The printed password goes into `frontend/e2e/.auth/root.json` (gitignored); the Playwright spec reads it.

- [ ] **Step 1: Write the failing tests.**
  - `AuthorizationMatrixTest` as above. It fails until the routes exist, and it must cover ≥ 30 route × role cells for every role.
  - **`identity.spec.js`** (all 9 projects):
    1. Log in as `e2e.root` with the one-time password.
    2. The forced password change happens.
    3. MFA enrollment: read the manual key, compute the TOTP, confirm, save the recovery codes.
    4. Land on Welcome. The nav shows Users and My Account.
    5. Create HR user `e2e.hr` with "Show a one-time password" and a reason. HR is not privileged, so no reason is needed; assert that the field is absent.
    6. Sign out.
    7. Log in as `e2e.hr`, then the forced change and the MFA enrollment.
    8. The nav shows My Account only (no Users).
    9. Visiting `/admin/users` shows "You don't have access to this page".
  - Each page passes `expectPageBaseline` at its viewport.
- [ ] **Step 2: Run** `make test && make e2e` → FAIL before the merges, PASS after.
- [ ] **Step 3: Implement.** Write the OpenAPI paths for every Spec 05 endpoint, with `x-permission`, `x-rate-limit` and `x-audited`; `api:drift` and Spectral must be clean.
- [ ] **Step 4: Run** `make ci` → PASS.
- [ ] **Step 5: Commit** `test(identity): authorization matrix, OpenAPI paths and end-to-end identity scenario`

---

### Task 9: Docs, verification, reviews and report (Lead)

- [ ] **Step 1:** Update the `docs/runbooks/local-development.md` sections "First Super Admin" and "e2e resets erp_dev", the README quick start (`make admin`), and the ADR index in Obsidian.
- [ ] **Step 2:** Fresh-clone check (as in Spec 04): setup → up → install → fresh → build → `make admin` → log in through the browser with no console errors.
- [ ] **Step 3:** `make ci && make e2e` with the host quiet.
- [ ] **Step 4:** Run the reviews: `security-review` (auth flows, session handling, reset tokens, TOTP), `database-review` (iam schema and grants) and `accessibility-review` (auth, account and admin pages). Fix confirmed findings test-first, then re-run Step 3.
- [ ] **Step 5:** Write the report `docs/reports/spec-05-identity-access.md`:
  - Each of the 11 acceptance criteria and each control (AUTH-01…08, SESS-01…05, AC-01…06, LOG-03, OPS-03 hook), with evidence.
  - STRIDE for the new surface.
  - Known limitations: alerts are log-only until Spec 13; terminal context is null until Spec 08; `EmployeeLookup` is null until Spec 07; the privacy notice is a placeholder until Spec 06.
  - What Spec 06 needs.
- [ ] **Step 6:** Update `docs/specs-progress.md`, `docs/CHANGELOG.md` and the Obsidian notes. Commit `docs: spec 05 report, progress and changelog`. Stop. No push, PR or merge without approval, and don't start Spec 06.

---

## Decisions this plan makes that need your approval

1. **`make e2e` resets `erp_dev`** (`migrate:fresh --seed`) before every run, so the e2e scenario can create its Super Admin. The 3-Super-Admin limit would otherwise block it after three runs. `erp_dev` holds only synthetic data, and CI starts from an empty database anyway. The alternative is a separate `erp_e2e` database, which would need a second PHP-FPM configuration in Compose.
2. **New endpoint `GET /me/security-activity`** and a read-only `AuditTrailQuery` contract in the Audit module. The spec's My Account section asks for "recent security activity", but its endpoint table has no route for it.
3. **Four extra error codes:** `EMAIL_TAKEN`, `RESET_TOKEN_INVALID`, `MFA_ALREADY_ENROLLED`, `MFA_NOT_ENROLLED`.
4. **A role change deletes the target user's sessions** rather than regenerating them in place. Laravel cannot regenerate another user's session, so the target must sign in again (SESS-02 "privilege change").
