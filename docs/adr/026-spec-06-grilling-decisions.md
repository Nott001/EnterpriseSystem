# ADR 026 — Spec 06 grilling decisions

- **Status:** Accepted (2026-11-30, Spec 06 grilling). The owner accepted every recommended answer.
- **Amends:** ADR 019 (settings read access), ADR 020 (lockout threshold), ADR 021 (timeout setting keys), ADR 025 item 8 (`/` page).

## Context

Spec 06 leaves several points open or in conflict with the standards, CLAUDE.md and earlier ADRs. The owner settled them before planning.

## Decision

1. **Branch.** `spec/06-admin-shell-settings-audit` starts from `main` (`0f74cd4`). PR #6 (docs only) stays open for the owner.
2. **`settings.read` permission** for Super Admin, Administrator and Auditor guards `GET /settings/schema` and `GET /settings/{group}`. Auditors never hold `settings.manage` (ADR 019).
3. **Responsive floor is 320 px** for every admin page, settings and the audit viewer, not the 1024 px in Spec 06 §2. CLAUDE.md and ADR 009 win. The audit table becomes cards on phones (ADR 010).
4. **Settings owns the `security` group.** `security.idle_minutes` (15, 5–30), `security.cashier_idle_minutes` (15, 5–30), `security.absolute_hours` (12, 1–12), `security.lockout_threshold` (5, 3–10) and `security.password_min_length` (12, 12–64) replace Identity's `session.*` keys and the hard-coded lockout threshold and password minimum. Identity reads them through `SettingsReader`. The defaults are unchanged. No data migration is needed, because nothing could write `session.*` rows.
5. **MFA-required roles.** Every role the seeder marks `requires_mfa` (Super Admin, Administrator, IT Admin, HR Officer, Payroll Officer, Payroll Approver, Auditor, DPO) stays required and cannot be unticked (AUTH-05). `security.mfa_extra_roles` (JSON list, subset of `SUPERVISOR`, `CASHIER`, `EMPLOYEE`, default `[]`) adds optional roles. Identity requires MFA when a role's seeded flag is set or the role is in the list. `iam_roles` stays migrator-only.
6. **Dashboard widgets live in Reporting.** Reporting owns `DashboardWidgetRegistry` and implements the Security and System widgets itself. It reads their data through new Identity and Audit contracts and the framework `failed_jobs` table. Deptrac forbids Identity and Audit from depending on Reporting.
7. **Logo upload (VAL-05)** uses the PHP GD extension (see ADR 027). The logo is stored on the S3 disk (MinIO locally) under a random key. It is always re-encoded to PNG and served publicly at `GET /api/v1/company/logo` with a fixed `Content-Type` and `nosniff`.
8. **Privacy notice Markdown** is rendered on the server by `league/commonmark` (ADR 027) with `html_input: escape` and `allow_unsafe_links: false`. The browser inserts it through a dedicated Trusted Types policy that also parses it with `DOMParser` and keeps only an allow-list of tags and `http`, `https` and `mailto` links.
9. **Privacy acknowledgment is enforced on the server.** A signed-in user who has not acknowledged the current notice gets 403 `PRIVACY_ACK_REQUIRED` on every endpoint except a small allow-list. With no published notice there is no gate. No notice is seeded; a Super Admin publishes version 1.
10. **Audit CSV export** is `POST /audit-logs/export`, guarded by `audit.read` plus re-auth and the exports rate limit (10 per hour). It is audited and guards against CSV injection (VAL-06). A filter that matches more than 10,000 rows is refused with 422 `EXPORT_TOO_LARGE`; the file is never cut short.
11. **Regional settings take effect.** `/auth/me` carries a `regional` block (timezone, date format, currency display) and an `environment` value for the LOCAL / STAGING / PRODUCTION badge. The frontend formatters use them.
12. **DPO scope.** The DPO role keeps self-service only. DPO name and contact are edited by `settings.manage` holders. Privacy operations wait for Spec 12.

## Consequences

- The authorization matrix picks up `settings.read` with no new test rows.
- ADRs 019, 020, 021 and 025 carry a note pointing here.
- Changing a security setting takes effect on the next request for every user.

## Addendum: plan decisions (approved with the plan, 2026-11-30)

13. **Privacy owns acknowledgments.** The Privacy module owns `prv_acknowledgments`, `GET`/`POST /me/privacy-acknowledgment` and the `EnforcePrivacyAcknowledgment` middleware. It reads the current notice through the Settings contract `PrivacyNotices`. Settings never writes acknowledgments: 01 §2 lets Settings depend on Shared only. `NoticeAcknowledgments` stays published in `Privacy/Contracts` for later specs.
14. **`GET /me/privacy-acknowledgment`** (authenticated) answers `{current_version, acknowledged}` so the SPA knows when to show the modal. It is an addition to the Spec 06 endpoint table.
15. **Actor names in the audit viewer** come from the Audit contract `ActorDirectory`. The app layer binds it to an adapter over Identity's `UserDirectory`. `filter[actor]` takes a username.
16. **`/` is the dashboard** (replaces ADR 025 item 8). It needs a sign-in and `dashboard.view`. A signed-in user without `dashboard.view` goes to `/account`.
17. **My account is in the user menu** in the top bar. The Administration nav group holds Users, Settings and Audit log.
