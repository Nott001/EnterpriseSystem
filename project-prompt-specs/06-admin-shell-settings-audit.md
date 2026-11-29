# 06 — Admin Shell, Settings & Audit Viewer

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 05 |
| **Modules touched** | Settings, Audit (read side), Reporting (widget registry only), Privacy (acknowledgments table + contract), frontend |
| **Controls** | LOG-01/02/03, AC-01/06, SESS-03, DATA-02/08, AUTH-07 |

## 1. Goal

The **Admin page** experience: an application shell with permission-aware
navigation, a dashboard framework that later modules fill with widgets, the
**Settings** pages, and the **Audit Log** viewer.

## 2. Features

**App shell and navigation**
- Layout:
  - left navigation grouped by area (Dashboard, POS, People, Payroll, Reports,
    Administration),
  - top bar with the user menu, session timer and environment badge
    ("LOCAL"/"PRODUCTION"),
  - skip-to-content link.
- Modules register nav entries `{label, icon, route, permission, group, order}`
  through `navRegistry` (frontend). Nothing is hard-coded in the shell.
- Responsive down to 1024 px for admin pages (the POS has its own layout in
  spec 09).

**Dashboard framework**
- Backend `DashboardWidgetRegistry`: modules register widgets
  `{key, permission, provider}`. Each provider returns a small DTO, and the
  registry runs only widgets the caller may see.
- `GET /dashboard` returns all permitted widgets in one call (cached 60 s per
  user and widget).
- Frontend `widgetRegistry` maps a widget key to a renderer. This spec ships two
  widgets: **"Security"** (your MFA status, last login, active sessions) and,
  for admins, **"System"** (app version, audit chain last verified, pending
  failed jobs count).

**Settings pages** (`settings.manage`; Auditor read-only)
- **Company:** legal name, trade name, address, TIN (validated), contact,
  logo (upload, VAL-05), receipt header/footer defaults.
- **Regional:** timezone (default Asia/Manila), date format, currency display.
- **Security policy:** idle timeout (5–30), absolute timeout (1–12 h), cashier
  idle timeout (5–30), MFA-required roles (Super Admin/Admin/IT
  Admin/HR/Payroll can't be unticked), lockout threshold (3–10), password
  minimum length (12–64).
- **Privacy:** privacy notice (Markdown, rendered safely, versioned; publishing
  a new version requires users to re-acknowledge it at next login), DPO name and
  contact, NPC registration number (optional).
- Every save: needs `If-Match`, re-auth, an audit entry with before/after, and
  emits `SettingsChanged`.
- Settings are validated against the `SettingsSchema` bounds **server-side**;
  the UI uses the same bounds from `GET /settings/schema`.

**Audit Log viewer** (`audit.read`)
- Filters: date range, actor, action (grouped by module), subject type/ID,
  outcome, IP.
- Table with server-side pagination. Detail drawer shows a redacted before/after
  diff, request trace ID and hash.
- **Verify chain** button (re-auth): runs verification over a date range and
  shows the result; the result itself is audited.
- **Export** (CSV) via the Reporting export pipeline (built in spec 11; until
  then, a direct CSV export limited to 10,000 rows, audited).
- Read-only. The viewer has no edit or delete actions.

**Privacy notice acknowledgment**
- After login, if the current privacy notice version hasn't been acknowledged,
  show a modal that requires acknowledgment before continuing. Store it in
  `prv_acknowledgments`. This table is **owned by the Privacy module from the
  start**: create its migration in `modules/Privacy` now, and let Settings
  write to it through a small Privacy contract (`NoticeAcknowledgments`).
- The login page's privacy notice link now shows the real text (public endpoint).

## 3. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `sys_settings` (from 04) | add the groups `company`, `regional`, `security`, `privacy` |
| `sys_privacy_notices` | `version`, `body_md`, `published_at`, `published_by` |
| `prv_acknowledgments` | `user_ulid`, `notice_version`, `acknowledged_at`, `ip` (owned by Privacy) |

## 4. Endpoints

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/dashboard` | `dashboard.view` | permitted widgets only |
| GET | `/settings/schema` | `settings.manage` or Auditor | keys, types, bounds |
| GET | `/settings/{group}` | `settings.manage` / Auditor (R) | ETag |
| PATCH | `/settings/{group}` | `settings.manage` + re-auth | `If-Match` |
| POST | `/settings/company/logo` | `settings.manage` | multipart, VAL-05 |
| GET | `/privacy/notice` | public | current published notice |
| POST | `/privacy/notices` | `settings.manage` + re-auth | publish a new version |
| POST | `/me/privacy-acknowledgment` | authenticated | `{version}` |
| GET | `/audit-logs` | `audit.read` | filters per §2 |
| GET | `/audit-logs/{id}` | `audit.read` | |
| POST | `/audit-logs/verify` | `audit.read` + re-auth | `{from, to}` → `{valid, checked, first_invalid_id?}` |

## 5. Acceptance criteria

- [ ] The nav shows only entries whose permission the user holds; navigating directly to a forbidden route shows 403 (and the API also returns 403).
- [ ] The dashboard returns only permitted widgets; the Auditor sees no Admin "System" widget write actions.
- [ ] Saving a setting outside its bounds → 422 with a field error; a stale `If-Match` → 412; a successful save is audited and the next request sees the new value.
- [ ] Changing the idle timeout to 10 min takes effect for new requests (FrozenClock test).
- [ ] Publishing a new privacy notice forces re-acknowledgment at next login; acknowledgments are stored with the version.
- [ ] The audit viewer filters by action and actor and shows a redacted diff (an SPI field shows as `[REDACTED]`); the verify endpoint detects a tampered row in tests.
- [ ] Authorization matrix extended to all new endpoints.
- [ ] Accessibility: shell and settings pass axe-core with 0 serious/critical issues; keyboard navigation reaches every control.

## 6. Provides

- `navRegistry`, `widgetRegistry`, `DashboardWidgetRegistry`
- The Settings UI pattern (schema-driven forms) for module-specific settings in later specs
- A working audit viewer for verifying later specs' audit events
- Privacy notice and acknowledgment (DATA-02)
