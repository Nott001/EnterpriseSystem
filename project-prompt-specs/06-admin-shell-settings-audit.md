# 06 — Admin Shell, Settings & Audit Viewer

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 05 |
| **Modules touched** | Settings, Audit (read side), Reporting (widget registry and the first widgets), Privacy (acknowledgments table, contract and middleware), frontend |
| **Controls** | LOG-01/02/03, AC-01/06, SESS-03, DATA-02/08, AUTH-04/05/07 |

## 1. Goal

The **admin** experience: an application shell with permission-aware
navigation, a dashboard framework that later modules fill with widgets, the
**Settings** pages, the **Audit Log** viewer, and the privacy notice with its
acknowledgment.

## 2. Features

**App shell and navigation**
- Layout (responsive from 320 px; see 01 §6):
  - navigation grouped by area (Dashboard, POS, POS admin, People, Payroll,
    Reports, Administration). Administration holds Users, Settings, Audit log
    and, from spec 12, the Privacy Center;
  - top bar with the user menu (My account, sign out), session timer, theme
    toggle and environment badge (`LOCAL` / `STAGING` / `PRODUCTION`, from
    `/auth/me`);
  - the top bar and brand cell sit on a solid surface with a strong bottom
    border and a soft shadow that deepens once the page scrolls;
  - skip-to-content link.
- Frontend modules register nav entries `{label, icon, route, permission, group, order}`
  through `navRegistry`. Nothing is hard-coded in the shell.

**Dashboard framework**
- `/` is the dashboard. It needs a sign-in and `dashboard.view`; a signed-in
  user without `dashboard.view` goes to `/account`.
- Backend `DashboardWidgetRegistry` is owned by **Reporting**: widgets are
  `{key, permission, provider}`, each provider returns a small DTO, and the
  registry runs only widgets the caller may see. Reporting implements the
  widgets itself and reads other modules through their contracts (Identity and
  Audit may not depend on Reporting).
- `GET /dashboard` returns all permitted widgets in one call (cached 60 s per
  user and widget).
- Frontend `widgetRegistry` maps a widget key to a renderer. This spec ships two
  widgets: **"Security"** (your MFA status, last login, active sessions; from
  Identity's `AccountSecurity`) and, for `settings.read` holders, **"System"**
  (app version, audit chain last verified, failed jobs count).

**Settings pages** (`/admin/settings/:group`; view with `settings.read`, edit
with `settings.manage`)
- **Regional:** timezone (default Asia/Manila), date format, currency display.
  `/auth/me` carries them as a `regional` block and the frontend formatters use
  them. The settings page opens on this tab.
- **Security policy:** idle timeout (5–30 min), absolute timeout (1–12 h),
  cashier idle timeout (5–30 min), lockout threshold (3–10), password minimum
  length (12–64), and extra MFA-required roles (`security.mfa_extra_roles`, a
  subset of `CASHIER` and `EMPLOYEE`). The roles seeded with `requires_mfa`
  (Super Admin, Administrator, HR Officer, Accounting) are shown ticked and
  can't be unticked. A change takes effect on the next request for every user.
- **Privacy:** privacy notice (Markdown, versioned; publishing a new version
  requires everyone to acknowledge it at next sign-in), DPO name and contact
  (classified as personal information), NPC registration number (optional).
- Later specs add their own tabs: **POS** (spec 09) and **Payroll** (spec 10).
- The company's details (legal name, address, TIN, contacts, receipt header and
  footer defaults, logo) are stored settings in a `company` group that receipts
  and payslips read. The company is fixed for this single-tenant product, so
  there is **no Company tab**; the values come from schema defaults and seeding.
- Every save needs `If-Match` and re-auth, writes an audit entry with
  before/after (through Settings' `SettingsAuditTrail` port, bound to
  `AuditLogger` by the app layer), and emits `SettingsChanged`.
- Settings are validated against the `SettingsSchema` bounds **server-side**;
  the UI is generated from `GET /settings/schema` (a schema-driven form that
  later specs reuse). Integer keys ending in `_centavos` use the money input.

**Privacy notice**
- Markdown is rendered on the server by `league/commonmark` with
  `html_input: escape` and `allow_unsafe_links: false`. The browser inserts it
  through a dedicated Trusted Types policy that re-parses it with `DOMParser`
  and keeps only an allow-list of tags and `http`, `https` and `mailto` links.
- Notices are write-once: publishing creates a new version row (`app_rw` has
  no UPDATE or DELETE on `sys_privacy_notices`). Free text passes the PAN
  detector.
- A standard notice under the Data Privacy Act lives in
  `backend/modules/Settings/Resources/privacy-notice.md` (controller and DPO
  contact, data collected, purposes and lawful bases, sharing, transfer to
  Singapore, retention, security, the data subject rights and cookies). A
  reference seeder publishes it as version 1 only when no notice exists and a
  Super Admin can be named as publisher. The DPO address in it is a placeholder
  to confirm.
- The public page `/privacy` shows the current notice; the login page links to
  it.

**Privacy notice acknowledgment**
- The **Privacy module** owns `prv_acknowledgments` (write-once),
  `GET`/`POST /me/privacy-acknowledgment` and the
  `EnforcePrivacyAcknowledgment` middleware. It reads the current notice
  through the Settings contract `PrivacyNotices`, and publishes
  `NoticeAcknowledgments` for later specs. Settings never writes
  acknowledgments.
- A fully signed-in user who has not acknowledged the current notice gets 403
  `PRIVACY_ACK_REQUIRED` on every endpoint except a small allow-list (sign-out,
  `/auth/me`, re-auth, the notice and the acknowledgment endpoints). With no published
  notice there is no gate. The SPA shows a modal that requires acknowledgment
  before continuing.

**Audit Log viewer** (`/admin/audit`; `audit.read`)
- Filters: date range, actor (username), action group (module prefix, e.g.
  `auth` matches `auth` and `auth.*`, compared by range so `%` and `_` stay
  literal), subject type/ID, outcome, IP. The browser turns calendar dates into
  the start and end of those days in the company time zone and sends UTC
  instants.
- Table with server-side pagination; cards on phones. A detail drawer shows the
  redacted before/after diff, the actor's name (Audit's `ActorDirectory`
  contract, bound to Identity's `UserDirectory`), the trace ID and the hash.
- **Verify chain** button (re-auth): runs verification over a date range and
  shows the result; the result itself is audited.
- Read-only. The viewer has no edit or delete actions. Exporting the audit log
  arrives with the export pipeline in spec 11.

## 3. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `sys_settings` (from 04) | groups `company`, `regional`, `security` (keys from 05 plus `lockout_threshold`, `password_min_length`, `mfa_extra_roles`), `privacy` |
| `sys_privacy_notices` | `version`, `body_md`, `published_at`, `published_by` (write-once) |
| `prv_acknowledgments` | `user_ulid`, `notice_version`, `acknowledged_at`, `ip` (owned by Privacy; write-once) |

## 4. Endpoints

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/dashboard` | `dashboard.view` | permitted widgets only |
| GET | `/settings/schema` | `settings.read` | keys, types, bounds |
| GET | `/settings/{group}` | `settings.read` | ETag |
| PATCH | `/settings/{group}` | `settings.manage` + re-auth | `If-Match` |
| POST | `/settings/company/logo` | `settings.manage` | multipart, VAL-05 (re-encoded to PNG); no UI |
| GET | `/company/logo` | public | fixed `Content-Type`, `nosniff` |
| GET | `/privacy/notice` | public | current published notice (rendered) |
| POST | `/privacy/notices` | `settings.manage` + re-auth | publish a new version |
| GET / POST | `/me/privacy-acknowledgment` | authenticated | GET → `{current_version, acknowledged}`; POST `{version}` |
| GET | `/audit-logs` | `audit.read` | filters per §2 |
| GET | `/audit-logs/{id}` | `audit.read` | |
| POST | `/audit-logs/verify` | `audit.read` + re-auth | `{from, to}` → `{valid, checked, first_invalid_id?}` |

## 5. Acceptance criteria

- [ ] The nav shows only entries whose permission the user holds; navigating directly to a forbidden route shows 403 (and the API also returns 403).
- [ ] The dashboard returns only permitted widgets; a user without `dashboard.view` lands on My Account.
- [ ] Saving a setting outside its bounds → 422 with a field error; a stale `If-Match` → 412; a successful save is audited and the next request sees the new value.
- [ ] Changing the idle timeout to 10 min takes effect for new requests (FrozenClock test); changing the lockout threshold changes when accounts lock.
- [ ] Publishing a new privacy notice forces re-acknowledgment at next sign-in (403 `PRIVACY_ACK_REQUIRED` until then); acknowledgments are stored with the version; notice Markdown can't inject script or unsafe links.
- [ ] The audit viewer filters by action and actor and shows a redacted diff (an SPI field shows as `[REDACTED]`); the verify endpoint detects a tampered row in tests.
- [ ] Authorization matrix extended to all new endpoints.
- [ ] Accessibility: shell, settings, audit viewer and the acknowledgment modal pass the Playwright matrix (axe-core clean, 44 px targets, keyboard reaches every control, phone layout uses the drawer and cards).

## 6. Provides

- `navRegistry`, `widgetRegistry`, `DashboardWidgetRegistry`
- The schema-driven Settings UI pattern for module-specific tabs in later specs
- A working audit viewer for verifying later specs' audit events
- Privacy notice, `PrivacyNotices`, `NoticeAcknowledgments` and the acknowledgment gate (DATA-02)
- The `regional` and `environment` values on `/auth/me`
