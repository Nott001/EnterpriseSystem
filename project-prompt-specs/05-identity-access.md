# 05 — Identity & Access (Login, User Accounts, My Account)

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 04 |
| **Modules touched** | Identity (new), Audit, Settings, frontend |
| **Controls** | AUTH-01…08, SESS-01…05, AC-01…06, LOG-03, OPS-03 (hook only) |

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
| Cashier1 / Cashier2 | Cashier, assigned to terminals and profiles (spec 08) |
| HR Staff | HR Officer |
| Accounting Staff | Payroll Officer |
| IT Staff | IT Admin |

New roles: Super Admin, Payroll Approver, Store Supervisor, Auditor, Employee.

**Permission matrix** (seeded; later specs add their permissions to this table
in their own seeders). Key: ✓ = granted; R = read-only; M = masked
(sensitive fields hidden); — = none.

| Permission | Super Admin | Admin | HR | Payroll Officer | Payroll Approver | Supervisor | Cashier | IT Admin | Auditor | Employee |
|---|---|---|---|---|---|---|---|---|---|---|
| `dashboard.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | — | ✓ | ✓ | — |
| `users.read` | ✓ | ✓ | — | — | — | — | — | ✓ | R | — |
| `users.manage` (create, disable, reset MFA/password, assign non-privileged roles) | ✓ | — | — | — | — | — | — | ✓ | — | — |
| `users.grant_privileged` (Super Admin, Admin, IT Admin, Payroll Approver, Auditor) | ✓ | — | — | — | — | — | — | — | — | — |
| `settings.manage` | ✓ | ✓ | — | — | — | — | — | — | R | — |
| `audit.read` | ✓ | — | — | — | — | — | — | — | ✓ | — |
| `employees.read` | ✓ | ✓ | ✓ | ✓ | ✓ | — | — | ✓ (name/ID only) | M | — |
| `employees.read_sensitive` | ✓ | — | ✓ | ✓ (gov IDs, bank) | — | — | — | — | — | — |
| `employees.manage` | ✓ | — | ✓ | — | — | — | — | — | — | — |
| `catalog.manage` | ✓ | ✓ | — | — | — | — | — | — | R | — |
| `pos.sell` | — | — | — | — | — | ✓ | ✓ | — | — | — |
| `pos.authorize` (void/refund/override) | — | — | — | — | — | ✓ | — | — | — | — |
| `payroll.prepare` | ✓ | — | — | ✓ | — | — | — | — | — | — |
| `payroll.approve` | ✓ | — | — | — | ✓ | — | — | — | — | — |
| `payroll.rules.manage` | ✓ | — | — | — | ✓ | — | — | — | R | — |
| `reports.sales` | ✓ | ✓ | — | — | — | ✓ | — | — | ✓ | — |
| `reports.payroll` | ✓ | — | — | ✓ | ✓ | — | — | — | ✓ | — |
| `reports.employees` | ✓ | ✓ | ✓ | — | — | — | — | — | ✓ | — |
| `privacy.manage` | ✓ | — | — | — | — | — | — | — | — | — |
| `self.payslips` / `self.profile` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |

**Notes**
- **Super Admin** is break-glass: needs MFA, every login alerts (LOG-05), and it
  is not used day-to-day. At least 1 and at most 3 may exist.
- **Segregation of duties (AC-05)**, enforced in the domain layer:
  - A user can't change their own roles or status.
  - Privileged roles need `users.grant_privileged` plus a reason.
  - IT Admin manages accounts but has no business-data permissions.
- A user may hold several roles; their permissions are the union. The UI shows
  only the menu entries and pages the user's permissions allow.

## 3. Features

**Authentication**
- Login uses **username**: lowercase, 3–32 characters, `[a-z0-9._-]`, unique.
  Email is used for notifications and password reset.
- **Login flow:**
  1. `GET /auth/csrf` sets the XSRF cookie.
  2. `POST /auth/login`.
  3. If MFA is enrolled → `mfa_required` → `POST /auth/mfa/verify` (TOTP or
     recovery code). If the role requires MFA but it isn't enrolled → forced
     enrollment screen.
  4. If a password change is flagged → forced change screen.
- **Lockout, throttling and generic errors** follow AUTH-03 and AUTH-04. Locked
  accounts get 423 with an unlock time only after correct credentials (otherwise
  the generic error).
- **Password reset** follows AUTH-06; mail goes through the Laravel mailer
  (mailpit locally, SES in production).
- **Step-up re-auth** endpoint and the `app-reauth-dialog` component (AUTH-07).
  The API marks protected endpoints with a `reauth` middleware that returns
  `401` + `code: REAUTH_REQUIRED`; the api-client opens the dialog and retries.

**Sessions**
- SESS-01…05. The idle and absolute timeouts come from Settings (bounds: idle
  5–30 min, absolute 1–12 h).

**User accounts (admin)**
- **Create account:** username, display name, email, roles, status
  (active/disabled), optional employee link (via the `EmployeeLookup` interface;
  null implementation until spec 07), "must change password" (default yes). The
  initial password is either set by the admin and shown once, or sent as a reset
  link (recommended).
- **Other actions:** edit, disable/enable (revokes sessions), unlock, reset MFA
  (re-auth + reason), force password reset, revoke sessions, view last login /
  MFA status / roles.
- Terminal assignment appears on this page **from spec 08 onward**: a section
  rendered only when the Catalog module registers it (extension slot).

**My Account**
- View profile, change password (current password required), enroll/disable MFA
  (QR code generated **client-side** from an otpauth URI, so no third-party QR
  service), regenerate recovery codes (re-auth), list/revoke sessions, recent
  security activity (own audit events).

**Bootstrap**
- `php artisan iam:create-super-admin` (interactive; refuses if 3 already exist).
- Seeders create roles and permissions only — **no users**.

## 4. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `iam_users` | `id`, `ulid`, `username` UNIQUE, `email` (encrypted) + `email_bidx` UNIQUE, `display_name`, `password_hash`, `status` (active/disabled), `must_change_password`, `failed_attempts`, `locked_until`, `last_login_at`, `employee_id` NULL (ULID ref, no FK across modules), `created_by`, timestamps |
| `iam_roles` | `id`, `code` UNIQUE, `name`, `is_privileged`, `requires_mfa` |
| `iam_permissions` | `id`, `code` UNIQUE, `description`, `module` |
| `iam_role_permissions` | `role_id`, `permission_id` |
| `iam_user_roles` | `user_id`, `role_id`, `granted_by`, `granted_at`, `reason` |
| `iam_mfa` | `user_id` PK, `secret` (encrypted), `confirmed_at`, `last_used_step` (replay protection) |
| `iam_recovery_codes` | `user_id`, `code_hash`, `used_at` |
| `iam_password_resets` | `user_id`, `token_hash`, `expires_at`, `used_at` |
| `iam_login_attempts` | `username_tried` (hashed), `ip`, `succeeded`, `at` (for throttling analytics; 90-day retention) |

## 5. Endpoints (`/api/v1`)

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/auth/csrf` | public | sets the XSRF cookie |
| POST | `/auth/login` | public | rate-limited; returns `{status: ok \| mfa_required \| mfa_enrollment_required \| password_change_required}` |
| POST | `/auth/mfa/verify` | pending-login session | TOTP or recovery code |
| POST | `/auth/logout` | authenticated | |
| GET | `/auth/me` | authenticated | user, roles, **permissions**, session expiry, terminal context |
| POST | `/auth/reauth` | authenticated | password or TOTP → step-up valid for 10 min |
| POST | `/auth/password/forgot` | public | always 202 |
| POST | `/auth/password/reset` | token | |
| POST | `/me/password` | `self.profile` | |
| POST / POST / DELETE | `/me/mfa/setup`, `/me/mfa/confirm`, `/me/mfa` | `self.profile` | disable needs re-auth; not allowed if the role requires MFA |
| POST | `/me/mfa/recovery-codes` | `self.profile` + re-auth | |
| GET / DELETE | `/me/sessions`, `/me/sessions/{id}` | `self.profile` | |
| GET | `/users` | `users.read` | filters: status, role, q |
| POST | `/users` | `users.manage` | privileged roles need `users.grant_privileged` |
| GET / PATCH | `/users/{id}` | `users.read` / `users.manage` | `If-Match` |
| PUT | `/users/{id}/roles` | `users.manage` (+ privileged rule) + re-auth | body `{roles[], reason}` |
| POST | `/users/{id}/disable` · `/enable` · `/unlock` · `/reset-mfa` · `/force-password-reset` · `/revoke-sessions` | `users.manage` (+ re-auth for reset-mfa) | `reason` required for disable / reset-mfa |
| GET | `/roles` | `users.read` | roles with their permissions (read-only matrix) |

**Domain error codes:** `AUTH_INVALID_CREDENTIALS`, `AUTH_LOCKED`,
`AUTH_MFA_INVALID`, `AUTH_MFA_REQUIRED`, `REAUTH_REQUIRED`,
`USER_SELF_MODIFICATION`, `ROLE_GRANT_FORBIDDEN`, `SUPER_ADMIN_LIMIT`,
`PASSWORD_POLICY`, `USERNAME_TAKEN`.

## 6. Frontend

- **Pages:**
  - `/login`, `/login/mfa`, `/login/enroll-mfa`, `/login/change-password`,
    `/forgot-password`, `/reset-password`
  - `/account` (My Account)
  - `/admin/users`, `/admin/users/new`, `/admin/users/:id`
- The login page shows the privacy notice link (DATA-02; the text comes from
  Settings in spec 06, with a placeholder until then). No "remember me".
- `session.js`: loads `/auth/me`, exposes `can(permission)`, tracks the idle
  timer with a warning modal 60 s before expiry, and clears state on logout.
- The router guard redirects unauthenticated users to `/login?next=` (validated
  as a same-origin relative path to prevent open redirects).

## 7. Tests and acceptance criteria

- [ ] **Authorization matrix test:** a data-driven test calls every Identity endpoint as each role and asserts the expected 2xx/403. Later specs extend the same harness.
- [ ] Login with wrong password ×5 → locked (423 only with correct credentials); generic error otherwise; lockout audited.
- [ ] A role requiring MFA cannot reach any API besides the enrollment endpoints until MFA is confirmed.
- [ ] A TOTP code can't be reused within its time step (replay); recovery codes are single-use.
- [ ] The session ID changes after login and after MFA; logout makes the old cookie useless; idle timeout enforced server-side (time-travel test with `FrozenClock`).
- [ ] A user can't change their own roles (`USER_SELF_MODIFICATION`); IT Admin can't grant Payroll Approver.
- [ ] Password policy rejects `password1234` (breached list) and passwords containing the username; accepts a 20-character passphrase with spaces.
- [ ] Password reset returns 202 for unknown emails; tokens are single-use, expire after 60 min, and the reset revokes all sessions.
- [ ] `/auth/me` returns permissions, and the nav renders only permitted entries.
- [ ] Every action in LOG-03's list for this module creates an audit row.
- [ ] E2E (Playwright): first Super Admin created via CLI → login → forced password change → MFA enrollment → create HR user → HR logs in and sees only permitted menus.

## 8. Provides

- `CurrentUser` (id, roles, permissions, employee_id, terminal context), `Authorizer::require(permission)`, `UserDirectory` (lookup display names for reports)
- Policy base for object-level checks, `reauth` middleware, `app-reauth-dialog`, `session.can()`
- `EmployeeLookup` interface (bound in 07), `UserAccountExtensionSlot` (used by 08 for terminal assignment)
- `UserDisabled` hook so Employees can disable accounts on separation (OPS-03)
- The authorization-matrix test harness
