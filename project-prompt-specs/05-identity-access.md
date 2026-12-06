# 05 — Identity & Access (Login, User Accounts, My Account)

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 04 |
| **Modules touched** | Identity (new), Audit, Settings, frontend |
| **Controls** | AUTH-01…08, SESS-01…05, AC-01…06, LOG-03/05, OPS-03 (hook only) |

## 1. Goal

Secure sign-in with MFA, server-side sessions, role- and permission-based access,
and the **User Accounts** and **My Account** pages. Every later spec relies on
`CurrentUser` and `Authorizer`.

## 2. Roles and permissions

Each role is a named bundle of permissions. The UI and API check
**permissions**, never role names. The old app's roles map like this:

| Old app | New role |
|---|---|
| Administrator | Administrator |
| Cashier1 / Cashier2 | Cashier, assigned to terminals (spec 08) |
| HR Staff | HR Officer |
| Accounting Staff | Accounting |
| IT Staff | Administrator |

New roles: Super Admin, Employee. There are six roles in all:

| Role | Code | Privileged | MFA required | Purpose |
|---|---|---|---|---|
| Super Admin | `SUPER_ADMIN` | ✓ | ✓ | Break-glass owner account |
| Administrator | `ADMIN` | ✓ | ✓ | Users, settings, audit trail, POS admin, reports, privacy operations, authorizing voids and refunds at the till |
| HR Officer | `HR` | — | ✓ | Employee records |
| Accounting | `ACCOUNTING` | ✓ | ✓ | Payroll: prepare, approve, release, rule sets, loans |
| Cashier | `CASHIER` | — | optional | Selling at assigned terminals |
| Employee | `EMPLOYEE` | — | optional | Own profile and payslips |

**Permission matrix.** Spec 05 seeds every role and every permission below;
the "Spec" column says which spec first uses it (a permission granted early has
no effect until its endpoints exist). Later specs add only permissions that are
new. Key: ✓ = granted; — = none.

| Permission | Spec | Super Admin | Admin | HR | Accounting | Cashier | Employee |
|---|---|---|---|---|---|---|---|
| `dashboard.view` | 06 | ✓ | ✓ | ✓ | ✓ | — | — |
| `users.read` | 05 | ✓ | ✓ | — | — | — | — |
| `users.manage` (create, edit, disable, unlock, reset MFA/password, one-time password, assign non-privileged roles) | 05 | ✓ | ✓ | — | — | — | — |
| `users.grant_privileged` (grant Super Admin, Administrator or Accounting) | 05 | ✓ | — | — | — | — | — |
| `users.view_as` | 07 | ✓ | ✓ | — | — | — | — |
| `settings.read` | 06 | ✓ | ✓ | — | — | — | — |
| `settings.manage` | 06 | ✓ | ✓ | — | — | — | — |
| `audit.read` | 06 | ✓ | ✓ | — | — | — | — |
| `employees.read_directory` (name and employee no. only) | 07 | ✓ | ✓ | ✓ | ✓ | — | — |
| `employees.read` | 07 | ✓ | ✓ | ✓ | ✓ | — | — |
| `employees.read_sensitive` (reveal any SPI) | 07 | ✓ | — | ✓ | — | — | — |
| `employees.read_pay_ids` (reveal government IDs and bank account) | 07 | — | — | — | ✓ | — | — |
| `employees.manage` | 07 | ✓ | — | ✓ | — | — | — |
| `catalog.read` | 08 | ✓ | ✓ | — | — | — | — |
| `catalog.manage` | 08 | ✓ | ✓ | — | — | — | — |
| `pos.sell` | 09 | — | — | — | — | ✓ | — |
| `pos.authorize` (voids, refunds, variances, closing an abandoned shift) | 09 | — | ✓ | — | — | — | — |
| `payroll.prepare` | 10 | ✓ | — | — | ✓ | — | — |
| `payroll.approve` | 10 | ✓ | — | — | ✓ | — | — |
| `payroll.rules.manage` | 10 | ✓ | — | — | ✓ | — | — |
| `reports.sales` | 11 | ✓ | ✓ | — | — | — | — |
| `reports.sales_all` (every terminal, not only assigned ones) | 11 | ✓ | ✓ | — | — | — | — |
| `reports.payroll` | 11 | ✓ | ✓ | — | ✓ | — | — |
| `reports.employees` | 11 | ✓ | ✓ | ✓ | — | — | — |
| `sales.read_discount_references` | 11 | ✓ | ✓ | — | — | — | — |
| `privacy.manage` | 12 | ✓ | ✓ | — | — | — | — |
| `privacy.incidents.read` | 12 | ✓ | ✓ | — | — | — | — |
| `self.profile` / `self.payslips` | 05 / 10 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |

**Notes**
- **Super Admin** is break-glass: needs MFA, every login alerts (LOG-05), and it
  is not used day-to-day. At least 1 and at most 3 may exist; every count of
  active Super Admins (API or CLI) takes the same MySQL named lock.
- **Segregation of duties (AC-05)**, enforced in the domain layer:
  - A user can't change their own roles, status or employee link
    (`USER_SELF_MODIFICATION`).
  - Privileged roles need `users.grant_privileged` plus a reason.
  - Changing a privileged account (edit, disable, enable, reset MFA, force a
    password reset, one-time password) needs `users.grant_privileged`, so an
    Administrator can't take over another Administrator's account.
- A user may hold several roles; their permissions are the union. The UI shows
  only the menu entries and pages the user's permissions allow.
- Some permission combinations (`employees.read_directory` without
  `employees.read`, `reports.sales` without `reports.sales_all`) belong to no
  seeded role but stay supported; tests cover them with test-only roles.
- Seeders are idempotent, run as `app_migrator`, only add grants (never remove
  unknown ones) and create no users (AUTH-08).

## 3. Features

**Authentication**
- Login uses **username**: lowercase, 3–32 characters, `[a-z0-9._-]`, unique.
  Email is used for notifications and password reset.
- **Login flow.** `GET /auth/csrf` sets the XSRF cookie, then
  `POST /auth/login`. After a correct password the server answers with the
  first step that applies:
  1. **`mfa_required`**: MFA is enrolled → `POST /auth/mfa/verify` (TOTP or
     recovery code). Skipped when the browser holds a valid trusted-device
     cookie for this user.
  2. **`password_change_required`**: `must_change_password` is set.
  3. **`mfa_enrollment_required`**: a role requires MFA and none is confirmed.
  4. **`ok`**.

  Until `ok` the session is **restricted**. Before MFA verification it is a
  pending login, not authenticated at all. Afterwards it may call only
  `/auth/me`, `/auth/logout` and the current step's endpoints (`/me/password`;
  `/me/mfa/setup`, `/me/mfa/confirm`); every other call answers 403
  `AUTH_MFA_REQUIRED` or `PASSWORD_CHANGE_REQUIRED`. The session ID is
  regenerated after the password and after MFA (SESS-02).
- **Remember this device.** The MFA step has a "Remember this device for 30
  days" checkbox. On success the server stores the SHA-256 of a random 256-bit
  token in `iam_trusted_devices` and sets the `__Host-trusted_device` cookie
  (HttpOnly, Secure, SameSite=Strict, host-only, encrypted). The code step is
  then skipped for that user on that browser while the token is unexpired; the
  password is always checked. At most 10 per user. Trusted devices are revoked
  whenever all the user's sessions are ended (password change or reset,
  disable, forced reset, one-time password, "sign out everywhere", MFA reset)
  and whenever MFA is removed. Audited as `auth.device_trusted` and
  `auth.mfa_trusted_device`.
- **Lockout, throttling and generic errors** follow AUTH-03 and AUTH-04:
  - failures in the last 15 minutes are counted from `iam_login_attempts`;
  - each time the window reaches the threshold (`security.lockout_threshold`,
    default 5) the account locks for 15 min × 2^(lockouts so far), capped at
    24 hours; `failed_attempts` counts failures since the last success;
  - wrong MFA codes at sign-in and failed step-up count as failures too; when a
    code locks the account, the pending sign-in ends;
  - while locked, correct credentials answer 423 `AUTH_LOCKED` with the unlock
    time; wrong ones get the generic 401;
  - a successful login or an admin unlock resets the count;
  - every lockout is audited and raises a `security_alert` log record.
- **Password policy** follows AUTH-02; the offline list is the SecLists 100k
  list (entries of 12–128 characters).
- **Password reset** follows AUTH-06; mail goes through the Laravel mailer
  (Mailpit locally, SES in AWS).
- **Step-up re-auth** endpoint and the `app-reauth-dialog` component (AUTH-07).
  The API marks protected endpoints with a `reauth` middleware that returns
  `401` + `code: REAUTH_REQUIRED`; the api-client opens the dialog and retries.
- **TOTP** is written in-house (RFC 6238: HMAC-SHA1, 30-second steps, 6 digits,
  ±1 step, replay-protected by `last_used_step`), tested against the RFC test
  vectors.
- **Security alerts** are `alert`-level log records with a stable
  `security_alert` code (`SUPER_ADMIN_LOGIN`, `ACCOUNT_LOCKED`,
  `REPEATED_LOCKOUT`), the user ULID and the trace ID, and no personal data.
  Spec 13 turns them into email. The app sends no alert email itself.

**Sessions**
- SESS-01…05. Timeouts are enforced by an Identity middleware that reads the
  `Clock`. The keys live in the Settings `security` group (declared here, UI in
  spec 06): `security.idle_minutes` (15, 5–30), `security.cashier_idle_minutes`
  (15, 5–30, for users holding the Cashier role) and `security.absolute_hours`
  (12, 1–12). An expired session is deleted and answers 401 `SESSION_EXPIRED`.
- The session list and `DELETE /me/sessions/{id}` use `sha256(session id)` as
  the public ID; the raw ID never leaves the server.

**User accounts (admin)**
- **Create account:** username, display name, email, roles, status
  (active/disabled), "must change password" (default yes). The employee link
  field appears in spec 07. The initial password is either **sent as a reset
  link** (default) or **generated and shown once** ("Show a one-time
  password"); the admin never chooses it, and it is never stored in clear.
  Accounts without an email can only use the generated password.
- **Other actions:** edit (`If-Match`), disable/enable (revokes sessions),
  unlock, reset MFA (re-auth + reason), force password reset (emails a link),
  **reset with a one-time password** (re-auth; sets a generated password and
  "must change password", ends sessions, trusted devices and open reset links,
  returns it once with `Cache-Control: no-store`), revoke sessions, view last
  login / MFA status / roles.
- Changing a user's roles deletes their sessions, so they sign in again.
- An extension slot (`UserAccountExtensionSlot`) lets later modules add
  read-only sections; spec 08 adds "Terminals this user can operate".

**My Account**
- **Profile:** the user changes their own **display name** (`If-Match`, 1–100
  characters) and **profile picture** (JPEG, PNG or WebP up to 5 MB, re-encoded
  to 96 px and 256 px WebP through the shared image re-encoder; original not
  kept; private objects `media/avatars/<random>-<size>.webp`, streamed with
  `nosniff` and `Cache-Control: private`). The picture is the user's own choice,
  on a consent basis, removable at any time, and shown on the account page and
  in the header (initials otherwise). Username and email stay with
  administrators: a self-service email change would need a confirmed-address
  flow.
- Change password (current password required), enroll/disable MFA (QR code
  drawn **client-side** with `uqr` from an otpauth URI, so no third-party QR
  service; the module loads only on the enrolment view), regenerate recovery
  codes (re-auth), list/revoke sessions, recent security activity (the user's
  own sign-in, password and MFA events, through Audit's read-only
  `AuditTrailQuery`).

**Bootstrap**
- `php artisan iam:create-super-admin` takes `--username`, `--email` and
  `--display-name` (prompting for anything missing), generates a strong
  one-time password and **prints it once**, so nothing is typed into shell
  history. The account must change its password, and the role requires MFA. It
  refuses when 3 Super Admins exist. `make admin` runs it.
- Seeders create roles and permissions only — **no users**.

## 4. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `iam_users` | `id`, `ulid`, `username` UNIQUE, `email_enc` + `email_bidx` UNIQUE, `display_name`, `avatar_key`, `password_hash`, `status` (active/disabled), `must_change_password`, `failed_attempts`, `locked_until`, `last_login_at`, `employee_ulid` NULL UNIQUE (no FK across modules), `created_by`, `version`, timestamps |
| `iam_roles` | `id`, `code` UNIQUE, `name`, `is_privileged`, `requires_mfa` |
| `iam_permissions` | `id`, `code` UNIQUE, `description`, `module` |
| `iam_role_permissions` | `role_id`, `permission_id` |
| `iam_user_roles` | `user_id`, `role_id`, `granted_by`, `granted_at`, `reason` |
| `iam_mfa` | `user_id` PK, `secret_enc`, `confirmed_at`, `last_used_step` (replay protection) |
| `iam_recovery_codes` | `user_id`, `code_hash`, `used_at` |
| `iam_password_resets` | `user_id`, `token_hash`, `expires_at`, `used_at` |
| `iam_trusted_devices` | `user_id`, `token_hash` UNIQUE, `expires_at`, `last_used_at` |
| `iam_login_attempts` | `username_hash`, `ip`, `succeeded`, `attempted_at` (throttling; 90-day retention) |

## 5. Endpoints (`/api/v1`)

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/auth/csrf` | public | sets the XSRF cookie |
| POST | `/auth/login` | public | rate-limited; returns `{status: ok \| mfa_required \| mfa_enrollment_required \| password_change_required}` |
| POST | `/auth/mfa/verify` | pending-login session | TOTP or recovery code; `remember_device` |
| POST | `/auth/logout` | authenticated | |
| GET | `/auth/me` | authenticated | user (with `employee_id`), roles, **permissions**, session expiry, terminal context, `regional` block and `environment` (spec 06), `viewing_as` (spec 07) |
| POST | `/auth/reauth` | authenticated | password or TOTP → step-up valid for 10 min |
| POST | `/auth/password/forgot` | public | always 202 |
| POST | `/auth/password/reset` | token | |
| GET / PATCH | `/me/profile` | `self.profile` | display name; `If-Match` |
| GET / POST / DELETE | `/me/avatar` | `self.profile` | `?size=96\|256`; multipart `image`; upload throttle |
| POST | `/me/password` | `self.profile` | |
| POST / POST / DELETE | `/me/mfa/setup`, `/me/mfa/confirm`, `/me/mfa` | `self.profile` | disable needs re-auth; not allowed if a role requires MFA; a wrong code during setup answers 422 |
| POST | `/me/mfa/recovery-codes` | `self.profile` + re-auth | |
| GET / DELETE | `/me/sessions`, `/me/sessions/{id}` | `self.profile` | |
| GET | `/me/security-activity` | `self.profile` | action, outcome, time, IP |
| GET | `/users` | `users.read` | filters: status, role, q |
| POST | `/users` | `users.manage` | privileged roles need `users.grant_privileged` |
| GET / PATCH | `/users/{id}` | `users.read` / `users.manage` | `If-Match` |
| PUT | `/users/{id}/roles` | `users.manage` (+ privileged rule) + re-auth | body `{roles[], reason}` |
| POST | `/users/{id}/disable` · `/enable` · `/unlock` · `/reset-mfa` · `/force-password-reset` · `/revoke-sessions` | `users.manage` (+ re-auth for reset-mfa) | `reason` required for disable / reset-mfa |
| POST | `/users/{id}/one-time-password` | `users.manage` + re-auth | password in `meta.one_time_password`, `no-store` |
| GET | `/roles` | `users.read` | roles with their permissions (read-only matrix) |

**Domain error codes:** `AUTH_INVALID_CREDENTIALS`, `AUTH_LOCKED`,
`AUTH_MFA_INVALID`, `AUTH_MFA_REQUIRED`, `PASSWORD_CHANGE_REQUIRED`,
`SESSION_EXPIRED`, `REAUTH_REQUIRED`, `USER_SELF_MODIFICATION`,
`ROLE_GRANT_FORBIDDEN`, `SUPER_ADMIN_LIMIT`, `PASSWORD_POLICY`,
`USERNAME_TAKEN`, `EMAIL_TAKEN`, `RESET_TOKEN_INVALID`,
`MFA_ALREADY_ENROLLED`, `MFA_NOT_ENROLLED`.

## 6. Frontend

- **Pages:**
  - `/login`, `/login/mfa`, `/login/enroll-mfa`, `/login/change-password`,
    `/forgot-password`, `/reset-password`
  - `/account` (My Account; reached from the user menu)
  - `/admin/users`, `/admin/users/new`, `/admin/users/:id`
- The login and My Account pages follow the design system, with these content
  rules: a "Username" field (not "Employee ID or username"); no Cashier PIN tab;
  no "attempts left" message (it would reveal that the username exists); no
  business figures on the pre-login brand panel; the password hint states
  AUTH-02 (12–128 characters, any characters, no composition rules). The only
  "remember" option is the MFA step's trusted-device checkbox.
- The OmniProduct wordmark is a CSS mask filled with the theme's text colour, so
  it follows light, dark and forced-colours modes; the ✦ star mark replaces it
  where it doesn't fit (icon rail, phones under 400 px) and is the favicon.
- The login page links to the privacy notice (DATA-02; real text from spec 06).
- `session.js`: loads `/auth/me`, exposes `can(permission)`, tracks the idle
  timer with a warning modal 60 s before expiry, and clears state on logout.
- The router guard redirects unauthenticated users to `/login?next=` (validated
  as a same-origin relative path to prevent open redirects), and restricted
  sessions to their current step.
- The generated password (create and one-time reset) is shown in one "shown
  once" dialog with a copy button.

## 7. Tests and acceptance criteria

- [ ] **Authorization matrix test:** a data-driven test calls every Identity endpoint as each role and asserts the expected 2xx/403. Later specs extend the same harness; a 403 with an object-level code counts as "past the permission check".
- [ ] Wrong password ×5 → locked (423 only with correct credentials); generic error otherwise; the second lockout lasts 30 minutes; wrong MFA codes count too; lockouts are audited and alerted.
- [ ] A role requiring MFA cannot reach any API besides the enrollment endpoints until MFA is confirmed; the login steps come in the order of §3.
- [ ] A TOTP code can't be reused within its time step (replay); recovery codes are single-use.
- [ ] A remembered device skips the code step only for its own user and only until it expires; a password change, MFA reset or "sign out everywhere" revokes it.
- [ ] The session ID changes after login and after MFA; logout makes the old cookie useless; idle and absolute timeouts enforced server-side (time-travel test with `FrozenClock`).
- [ ] A user can't change their own roles (`USER_SELF_MODIFICATION`); an Administrator can't grant Accounting or Administrator, or reset another Administrator's password.
- [ ] Password policy rejects `password1234` (breached list) and passwords containing the username; accepts a 20-character passphrase with spaces.
- [ ] Password reset returns 202 for unknown emails; tokens are single-use, expire after 60 min, and the reset revokes all sessions.
- [ ] The one-time password reset returns the password once, never stores or logs it, and ends the user's sessions.
- [ ] Avatar upload rejects a PHP file renamed `.jpg`, strips metadata, and serves only re-encoded WebP.
- [ ] `/auth/me` returns permissions, and the nav renders only permitted entries.
- [ ] Every action in LOG-03's list for this module creates an audit row; personal data in audit diffs is redacted.
- [ ] E2E (Playwright, full matrix): first Super Admin created via CLI → login → forced password change → MFA enrollment → create HR user → HR logs in and sees only permitted menus.

## 8. Provides

- `CurrentUser` (id, roles, permissions, `isFullySignedIn()`, employee_id, terminal context), `Authorizer::require(permission)`, `UserDirectory` (display names, `withAnyPermission(list)`, employee/user ULID mapping), `UserAccounts`, `AccountSecurity` (dashboard widget data)
- Policy base for object-level checks, `reauth` middleware, `app-reauth-dialog`, `session.can()`
- `EmployeeLookup` interface (bound in 07), `UserAccountExtensionSlot` (used by 08 for terminal assignment)
- `UserDisabled` hook so Employees can disable accounts on separation (OPS-03); disabling a leaver ignores the Super Admin minimum
- The `security` settings keys and the security alert log records
- The authorization-matrix test harness
