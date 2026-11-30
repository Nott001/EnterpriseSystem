# Spec 05 — Identity and access: report

- **Branch:** `spec/05-identity-access`, merged into `main` by PR #1 (merge commit `0f74cd4`, 2026-11-30) after GitHub Actions passed; the branch is deleted.
- **Plan:** `docs/superpowers/plans/2026-11-30-spec-05-identity-access.md`
- **Decisions:** ADRs 017–025 in `docs/adr/`
- **Date:** 2026-11-30

## 1. Acceptance criteria

| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | Authorization matrix: every Identity endpoint as each role | ✅ | `tests/Feature/Authorization/AuthorizationMatrixTest.php`: every `permission:` route × all 11 seeded roles (expected access read from `iam_role_permissions`), every `authenticated` route for every role, and 401 on all of them when signed out. `api:drift` fails when a route's guard differs from its documented `x-permission`, so a wrong permission on a route cannot pass unnoticed (`ApiDriftCheckTest`: "fails when a route guard and the documented x-permission disagree"). |
| 2 | Five wrong passwords lock; 423 only with correct credentials; generic error otherwise; lockout audited | ✅ | `LockoutTest`: "locks after five failures: 423 with Retry-After only for the correct password", "audits the lockout and raises an ACCOUNT_LOCKED alert…", "doubles a repeated lockout…". `LoginTest`: "answers unknown user, wrong password and disabled user with the same generic 401". Since the security review, wrong MFA and step-up attempts count too (§4). |
| 3 | A role requiring MFA reaches only the enrolment endpoints until MFA is confirmed | ✅ | `AuthStageTest`: "limits an MFA-enrolment session to its step". `IdentityWiringTest`: "walks a forced password change through to MFA enrolment…" (403 `AUTH_MFA_REQUIRED` on `/users`). |
| 4 | A TOTP code can't be reused in its step; recovery codes are single-use | ✅ | `TotpTest`: "returns the matched step and rejects a replay of it". `MfaVerifyTest`: "rejects a code that was already used in the same time step", "accepts a recovery code once". `ReauthTest`: "accepts a TOTP code once per time step". |
| 5 | Session ID changes after login and MFA; logout kills the cookie; idle timeout server-side | ✅ | `LoginTest`: "signs in a user without MFA or flags and changes the session ID". `MfaVerifyTest`: "completes the sign-in with a valid TOTP code and changes the session ID". `SessionTimeoutTest` (FrozenClock): "expires a session idle for 15 minutes and 1 second…", "ends a session after 12 hours and 1 second…", "makes the old cookie useless after logout". |
| 6 | No self role change (`USER_SELF_MODIFICATION`); IT Admin can't grant Payroll Approver | ✅ | `SetRolesTest`: "refuses to change one's own roles", "forbids an IT Admin to grant Payroll Approver". `RoleGrantRulesTest` (unit). |
| 7 | Policy rejects `password1234` and passwords with the username; accepts a 20-character passphrase | ✅ | `PasswordPolicyTest`: "rejects breached passwords regardless of case and compatibility forms", "rejects passwords that contain personal information", "accepts a long passphrase with spaces". |
| 8 | Reset: 202 for unknown emails; single-use; 60-minute expiry; revokes all sessions | ✅ | `PasswordResetTest`: "answers 202 and sends nothing for an unknown email", "refuses a used token", "expires the token after 60 minutes", "resets the password, revokes every session, notifies and audits". `IdentityWiringTest`: "sends the reset mail only after the response…" (equal response time, AUTH-03). |
| 9 | `/auth/me` returns permissions; the nav shows only permitted entries | ✅ | `MeTest`: "returns the user, the union of their role permissions and the session expiry times". `session-controls.test.js`: "nav targets: My account needs self.profile, Users needs users.read". e2e `identity.spec.js`: the HR user has no Users link and gets "You don't have access to this page" on `/admin/users`. |
| 10 | Every LOG-03 action of this module writes an audit row | ✅ | All 21 audit actions the module writes (`auth.login`, `auth.locked`, `auth.logout`, `auth.mfa_verified`, `auth.reauth`, `mfa.enrolled`, `mfa.disabled`, `mfa.recovery_codes_regenerated`, `password.changed`, `password.reset_requested`, `password.reset`, `session.revoked`, `user.created`, `user.updated`, `user.roles_changed`, `user.disabled`, `user.enabled`, `user.unlocked`, `user.mfa_reset`, `user.password_reset_forced`, `user.sessions_revoked`) are each asserted by at least one feature test. |
| 11 | E2E: CLI Super Admin → login → forced change → MFA → create HR user → HR sees only permitted menus | ✅ | `frontend/e2e/identity.setup.js` and `identity.spec.js`, in all 9 Playwright projects, with the page baseline (no horizontal scroll, 44 px targets, axe WCAG 2.2 AA) on every page. `identity-keyboard.spec.js`: sign-in by keyboard alone. |

## 2. Controls

| Control | Status | Evidence |
|---|---|---|
| AUTH-01 Argon2id | ⚠️ partial | `config/hashing.php`: argon2id, 64 MiB, time 4 (env-tunable). Tuning to ≈ 250 ms on t3.micro needs the AWS host (Spec 13). |
| AUTH-02 Password policy | ✅ | `PasswordPolicy` (12–128 characters, any Unicode, NFKC, no composition rules, personal-info check) and the NCSC top-100k list filtered to 12+ characters (ADR 017). |
| AUTH-03 Generic failure, equal timing | ✅ | Dummy Argon2id check for unknown users (`LoginTest`), one message for every failure, and reset mail sent after the response. |
| AUTH-04 Throttling and lockout | ✅ | ADR 020, amended: password, MFA and step-up failures share one 15-minute window. Rate limits `login`, `mfa`, `password-reset`. Admin unlock (`UserActionsTest`). Alerts via ADR 022. |
| AUTH-05 MFA | ✅ | In-house RFC 6238 (`TotpTest` vectors), secrets encrypted (CRY-03), QR drawn in the browser, 10 Argon2id-hashed recovery codes, required by role (`requires_mfa`). |
| AUTH-06 Password reset | ✅ | 32-byte token, SHA-256 stored, 60 minutes, newest link only, all sessions revoked, "password changed" mail after a reset and after a change on `/me/password`. |
| AUTH-07 Step-up | ✅ | `/auth/reauth` (password or TOTP, 10 minutes), `reauth` middleware on role changes, MFA reset, MFA disable and recovery-code regeneration; `app-reauth-dialog`. |
| AUTH-08 No default accounts | ✅ | `IdentitySeederTest`: "creates no users". `iam:create-super-admin` with a one-time password, forced change and MFA (ADR 024). |
| SESS-01 Cookie attributes | ✅ | `CsrfTest`: "sets the XSRF-TOKEN and __Host-session cookies with the SESS-01 attributes". |
| SESS-02 Regeneration | ✅ | On login, MFA completion and stage changes; a role change ends the target's sessions (ADR 025). |
| SESS-03 Timeouts | ✅ | `SessionTimeoutTest`; bounds registered with Settings (idle 5–30 minutes, absolute 1–12 hours). The idle warning 60 s before expiry meets WCAG 2.2.1. |
| SESS-04 List and revoke | ✅ | `MySessionsTest`, `UserActionsTest`: "revokes all of a user's sessions", `ChangePasswordTest`: "…ends the others". |
| SESS-05 CSRF | ✅ | `CsrfTest`: "rejects a state-changing request without the CSRF header with 419". |
| AC-01 Deny by default | ✅ | Route audit (accepts the `authenticated` and `auth.pending` markers), the matrix, and the guard drift check. |
| AC-02 RBAC from seeded matrix | ✅ | Roles and permissions are reference tables written only by the migrator; `app_rw` has no UPDATE or DELETE on them (`DbGrantsTest`). |
| AC-03 Object-level | ✅ | Self-service routes act only on the signed-in user; a session ID from another user answers 404 (`MySessionsTest`). |
| AC-04 Property-level | ✅ | Strict requests reject unknown fields; the user resource never returns secrets; `app_readonly` has column grants without `*_enc` and `*_hash`. |
| AC-05 Segregation of duties | ✅ | No self role change, no self disable; privileged accounts are changed only by a Super Admin (ADR 025). |
| AC-06 Function-level | ✅ | The UI hides what the API forbids, and the API refuses it anyway (matrix + e2e). |
| LOG-03 Audited events | ✅ | Criterion 10. |
| OPS-03 hook | ✅ | `UserAccounts` → `EmployeeAccountDisabler` (disable on separation, sessions ended). |

## 3. Test and analysis output (summarised)

Final `make ci` on `5b58b14` plus the e2e wait fix below: every job passed.

- **PHP:** Pint, PHPStan level 8 (no errors), Deptrac (0 violations), Pest 727 tests (2,310 assertions).
- **JS:** ESLint, Prettier, `tsc`, Vitest 527 tests, build. Initial JS is 14.8 KB gzipped (budget 150 KB).
- **OpenAPI:** Spectral clean; `api:drift`: 30 operations match, and every guard matches its `x-permission`.
- **Migrations and security:** fresh, rollback and migrate as `app_migrator`; Semgrep, Gitleaks, `composer audit` and `npm audit` clean.
- **Playwright:** 343 passed, 27 skipped (layout tests that apply only at certain widths). In the first run, WebKit at 1024 px timed out waiting for MFA confirmation, which hashes ten recovery codes with Argon2id and took over 5 s on this busy VM. That wait is now 20 s, and the e2e job was rerun clean.

Fresh clone (`.worktrees/fresh-clone`, its own Compose project): `make setup`, `up`, `install`, `fresh`, `build` and `iam:create-super-admin` succeeded; `/api/v1/health` returned `{"status":"ok","version":"0.1.0"}`. In a browser, the new Super Admin signed in, changed the password, enrolled MFA, and opened My Account and Users with no console errors.

GitHub Actions on PR #1 (run 46416360907): all six jobs passed, including the 9-project Playwright job.

## 4. Reviews

### Security review

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟡 Medium | Wrong MFA codes at sign-in and wrong step-up attempts were limited only per IP address, so someone who knew the password (or held a stolen session) could keep guessing from many addresses. | **Fixed** (`e157e4d`): `FailedAttempts` applies the ADR 020 lockout to all three checks; ADR 020 amended. |
| 2 | 🟡 Medium | `iam:create-super-admin` counted Super Admins without the lock the admin API uses, so it could race an admin action past the limit of three. | **Fixed** in wave 3 (`SuperAdminLockTest`). |
| 3 | 🟡 Medium | A known email answered measurably slower than an unknown one on forgot-password (mail sent inside the request). | **Fixed** in the wave 2 merge: mail is sent after the response. |
| 4 | 🟢 Low | An administrator with `users.manage` can change a non-privileged user's email and then force a password reset, which sends the link to the new address. It is audited, and MFA still protects the account unless the admin also resets MFA (step-up and reason required). | **Fixed** after the report: the old address gets an "email changed" notice after the response (`UpdateUserTest`). |
| 5 | 🟢 Low | Forgot-password is limited per IP only, so many addresses could flood one user's inbox with reset mails. | **Fixed** after the report: at most 3 forgot-password mails per account an hour, counted from the audit trail; the answer stays 202 and administrator links are not capped (`PasswordResetTest`). |
| 6 | 🟢 Low | A recovery-code attempt checks up to 10 Argon2id hashes, about 10× the cost of a password check. Limited by the `mfa` rate limit and now the lockout. | Accepted. |

**Handled well:** no user enumeration through login, reset or timing; session fixation is prevented at every stage change; TOTP replay is blocked with an atomic conditional update; reset tokens are stored hashed and are single-use under concurrency; `next=` redirects accept same-origin relative paths only; secrets never reach logs or audit diffs.

### Database review

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟡 Medium | `app_rw` had DELETE on `iam_users`, against 01b rule 3 (no hard deletes of business records). | **Fixed** (`762bd24`). |
| 2 | 🟡 Medium | `db:grants` only added privileges: a grant removed from `grants.sql` stayed live in existing databases (a Spec 04 tool). | **Fixed**: it resets the table and column grants of every user the file names, then applies the file (`ApplyDbGrantsTest`). Production must reconcile the same way when Spec 13 applies grants. |
| 3 | 🟢 Low | The nightly purge of `iam_login_attempts` deleted by `attempted_at` in one statement with no index leading on it. | **Fixed**: new index (migration `…000010`) and deletes in batches of 5,000. |

**Handled well:** every enum column has a CHECK; foreign keys cascade only from `iam_users` to its dependants; `iam_login_attempts` stores a username hash, never the username; reference tables are migrator-only; `app_readonly` cannot read secrets.

### Accessibility review

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟡 Major | Avatar initials were 4.04:1 on `--primary-soft-2` (WCAG 1.4.3). The design system's own avatar has the same gap. | **Fixed**: `--avatar-text` token, 5.36:1 (light) and 4.77:1 (dark). |
| 2 | 🟡 Major | The MFA setup key named a paragraph with `aria-labelledby`, which ARIA 1.2 prohibits; it crashed Firefox's accessibility engine during the axe scan. | **Fixed**, with a unit test. |

**Handled well:** every page passes axe (WCAG 2.0–2.2 A/AA), 44 px targets and no horizontal scroll from 320 px to 1920 px in Chromium, WebKit and Firefox; sign-in works by keyboard alone; errors are announced and focus returns to the field; the idle warning gives 60 s and a way to stay signed in (2.2.1); one-time secrets appear in a modal with Copy and Done.

## 5. STRIDE: new surface

| Threat | Where | Mitigation |
|---|---|---|
| Spoofing | Login, MFA, reset, step-up | Argon2id, TOTP with replay protection, shared lockout, hashed single-use reset tokens, generic errors, equal timing. |
| Tampering | Roles, user records | Server-side permission checks on every route, optimistic locking with ETags, roles only from the seeded matrix, Super Admin limit under a named lock. |
| Repudiation | Every account action | Hash-chained audit rows with actor, subject, outcome and reason; reasons required for privileged changes, disable and MFA reset. |
| Information disclosure | `/users`, `/auth/me`, logs | Column-limited presenters, no secrets in responses, logs or audit diffs; email encrypted at rest with a blind index. |
| Denial of service | Login and reset endpoints | Rate limits per IP and per username; lockout escalation capped at 24 hours; admin unlock. |
| Elevation of privilege | Role grants, stage gate | `users.grant_privileged` for privileged roles, Super Admin only on privileged accounts, no self-modification, restricted stages (password change, MFA enrolment) reach only their own endpoints. |

## 6. Known limitations

- Security alerts are log records only until Spec 13 wires notifications (ADR 022).
- Terminal context in `CurrentUser` is null until Spec 08; `EmployeeLookup` is null until Spec 07, so the employee-link field stays hidden.
- The privacy notice page is a placeholder until Spec 06.
- Argon2id parameters are not yet tuned on the AWS instance (Spec 13). Confirming MFA hashes ten recovery codes, so it takes ten times one hash; check it there.
- Branch protection on `main` (ADR 015) is not applied yet; it needs the owner's approval.

## 7. Deviations from the plan or the specs

- **01b §6.2 vs §10:** `must_change_password` matches the forbidden-column pattern for secrets. The schema linter now allows `*_password` flags only as `tinyint(1)` (`isPasswordFlag`, with a linter test).
- **Matrix size:** the plan asked for at least 30 routes per role; only 22 routes need a sign-in, and the matrix covers all of them. The test lives in `tests/Feature/Authorization/`, not `tests/Authorization/`.
- **Mailpit helper:** not built. The e2e scenario uses a one-time password and never reads mail.
- **Design system:** the avatar text colour differs (accessibility finding 1).
- **ADR 020 amended** and **`db:grants` changed** (Spec 04 tooling), both from the reviews.
- **Security activity** lists events where the user is the actor or the subject, so an administrator also sees actions they took on other accounts. Showing only events about the user is a one-line change.
- **Revoke sessions** sends the ETag but does not bump the user's version, because the user record does not change.

## 8. What Spec 06 needs

- The Settings module takes over the setting definitions Identity registers (idle and absolute timeouts, cashier idle timeout) and their bounds.
- The real privacy notice replaces the placeholder at `/privacy`.
- New Settings endpoints declare `permission:` routes and `x-permission`; the authorization matrix and the guard drift check cover them with no new test rows.
- DPO permissions beyond self-service are added through `IdentitySeeder`.
- The audit export to S3 (LOG-02) still needs its bucket and scheduler.
