# Spec 06 — Admin shell, settings and audit viewer: report

- **Branch:** `spec/06-admin-shell-settings-audit` (from `main` at the PR #6 merge). Not pushed: pushing, the PR and the merge wait for the owner.
- **Plan:** `docs/superpowers/plans/2026-11-30-spec-06-admin-shell-settings-audit.md`
- **Decisions:** ADR 026 (items 1–12 from the grilling, 13–17 approved with the plan, 18–24 recorded during the build) and ADR 027 (GD and league/commonmark).
- **Date:** 2026-12-01

## 1. Acceptance criteria

| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | The nav shows only permitted entries; a forbidden route shows 403 in the UI and the API | ✅ | `app-shell.test.js` and `session-controls.test.js` (entries filtered by permission, empty groups dropped). e2e `privacy-ack.spec.js`: a new HR user has no Settings or Audit log link and gets "You don't have access to this page" at `/admin/settings/company`. `AuthorizationMatrixTest`: 403 FORBIDDEN on every new route for every role without its permission. |
| 2 | The dashboard returns only permitted widgets; the Auditor sees no write actions in System | ✅ | `DashboardTest`: "an Auditor gets security and system; an HR Officer gets security only", "a Cashier gets 403, and so do an Employee and the DPO". `dashboard.test.js`: "system widget: version, verified chain, failed jobs, and no write actions for an Auditor"; its only control is the "Open audit log" link, shown with `audit.read`. e2e: HR sees the Security widget only; the Super Admin sees both. |
| 3 | Out-of-bounds save → 422 with a field error; stale If-Match → 412; a save is audited and the next request sees it | ✅ | `UpdateSettingsTest`: "answers 422 with errors.idle_minutes for 31", "answers 428 without If-Match and 412 with a stale ETag", "two saves with the same ETag: one 200, one 412", "saves, audits settings.updated with before/after, and the next request reads the new value". e2e `settings.spec.js`: 99 is refused next to the field; 10 is saved and survives a reload. |
| 4 | Idle timeout 10 minutes takes effect for new requests (FrozenClock) | ✅ | `SecuritySettingsTest`: "expires a session idle for 10 minutes and 1 second once security.idle_minutes is 10 (acceptance 4)". |
| 5 | A new privacy notice forces re-acknowledgment; acknowledgments are stored with the version | ✅ | `PrivacyAcknowledgmentTest`: "publishing version 2 brings the gate back", "acknowledging stores user, version, time and IP and lifts the gate", "acknowledging an old version gives 409". The gate is on the server (403 PRIVACY_ACK_REQUIRED), so it applies mid-session, not only at the next sign-in. e2e: the setup publishes v1; every new user acknowledges it at first sign-in. |
| 6 | The audit viewer filters by action and actor and shows a redacted diff; verify detects a tampered row | ✅ | `AuditLogViewerTest`: "filters by action and by actor username", "shows one row with its redacted changes and hashes". `AuditRangeVerifyTest` (changes and hashes altered through the migrator connection): "verify detects a row whose changes were altered in the database", "detects a missing first row and a missing tail". e2e `audit.spec.js`: an Auditor filters by `settings.updated`, opens the before/after drawer and verifies the chain. |
| 7 | Authorization matrix covers all new endpoints | ✅ | `AuthorizationMatrixTest` reads every `permission:` route, so the 10 new guarded routes are covered for all 11 roles plus 401 when signed out, with no new test rows. The upload route is called with multipart, as its client does. `api:drift`: 40 paths, every guard matches its `x-permission`. |
| 8 | Shell and settings pass axe with 0 serious/critical issues; the keyboard reaches every control | ✅ | Every new page runs the baseline (axe WCAG 2.0–2.2 A/AA with zero violations of any severity, 44 px targets, no page-level horizontal scroll) in 9 Playwright projects. Keyboard e2e: the user menu (Enter, arrows, Esc), every security setting and Save, every audit filter, and the detail drawer (Enter opens, Esc closes, focus returns). See §3 for the Firefox note. |

## 2. Controls

| Control | Status | Evidence |
|---|---|---|
| DATA-02 Privacy notice and acknowledgment | ✅ | Versioned, write-once notices and acknowledgments; server-side gate; public `/privacy` page. |
| VAL-05 File uploads | ✅ | JPEG, PNG or WebP only (finfo and getimagesize must agree), 5 MB, dimensions checked before decoding, always re-encoded to PNG, random key, served with a fixed type and `nosniff` (`CompanyLogoTest`). |
| VAL-06 CSV injection | ✅ | Export cells starting with `= + - @`, tab or CR get a leading apostrophe (`AuditVerifyExportTest`). |
| LOG-01/03 Audit trail | ✅ | `settings.updated`, `settings.logo_updated`, `privacy_notice.published`, `privacy.acknowledged`, `audit.verified` and `audit.exported` are each asserted by a feature test; DPO name and contact are redacted. |
| LOG-04 Tamper evidence | ✅ | Range verify walks every id in the range, links to the row before, and checks the chain head when the range reaches the newest row. |
| SESS-03 Timeouts from settings | ✅ | Identity reads `security.*` through `SettingsReader` (criterion 4). |
| AUTH-05 MFA by role | ✅ | Seeded `requires_mfa` roles are locked; `security.mfa_extra_roles` adds Supervisor, Cashier or Employee (`SecuritySettingsTest`). |
| AC-01, AC-06 | ✅ | Criterion 7; the UI hides what the API refuses (criterion 1). |

## 3. Test and analysis output (summarised)

On the final commit:

- **PHP (`make ci-php`):** Pint, PHPStan level 8 (no errors), Deptrac (0 violations), Pest 890 tests, coverage 97.3 % on Domain and Application (floor 80 %).
- **JS (`make ci-js`):** ESLint, Prettier, `tsc`, Vitest 649 tests, build; initial JS 20.6 KB gzipped (budget 150 KB).
- **OpenAPI (`make ci-openapi`):** Spectral clean; `api:drift`: 44 operations match.
- **Migrations and security:** fresh, rollback and migrate as `app_migrator`; Semgrep, Gitleaks (full history), `composer audit` and `npm audit` clean.
- **Playwright (`make e2e`):** 439 passed, 27 skipped (layout tests for other widths) and 3 failed in the last full local run. All 3 were the Firefox page process crashing during an axe scan (dashboard, Privacy settings tab, audit log). The first PR run on GitHub Actions crashed the same way, so the cause was in our pages, not the local VM. Bisection showed Firefox's accessibility engine crashed while axe scanned a `section` or `form` named by `aria-labelledby` in those cards. The fix removes the attribute (the cards keep their visible headings; the audit filter form is named with `aria-label`), with a regression test. Afterwards the affected Firefox specs passed 28 out of 28 repeated runs.
- **Fresh clone:** not repeated locally this spec; GitHub Actions on the PR runs every job from a clean checkout.

## 4. Reviews

### Security review

No Critical, High or Medium findings.

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟢 Low | The CSP requires Trusted Types but has no `trusted-types` allow-list, so any script could create a policy under any name. | Open. Add `trusted-types app-html privacy-markdown` after checking it with the e2e tooling. |
| 2 | 🟢 Low | The logo upload writes `logo_key` without If-Match, so two simultaneous uploads are last-writer-wins. | Accepted: the logo is a single field and both uploads are audited. |

**Handled well:** Markdown is rendered with raw HTML escaped and unsafe links dropped, then rebuilt in the browser from an allow-list after an inert parse; image limits are checked before decoding; unknown and read-only setting keys are refused; If-Match is compared inside a locked transaction; audit filters use bound parameters and a range comparison instead of LIKE; verify and export need step-up; the privacy gate is server-side with a fixed allow-list; uploads and downloads go through the shared API client (CSRF, step-up, gate, session expiry).

### Database review

No Critical, High or Medium findings.

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟢 Low | The audit list uses offset paging with a COUNT on every page; slow on deep pages once the log is large. | Open: keyset paging when the log grows. |
| 2 | 🟢 Low | `filter[outcome]` and `filter[ip]` have no index of their own. | Open: add one only if production use needs it. |

**Handled well:** both new tables are write-once in the grants (`app_rw` has no UPDATE or DELETE), checked by the schema linter and `DbGrantsTest`; a unique version makes concurrent publishing safe (409 for the loser); the acknowledgment primary key makes re-acknowledging idempotent; the module prefix filter can use `idx_aud_logs_action_occurred_at`; export reads in id-ordered chunks after a 10,000-row guard; settings writes lock the group's rows and map deadlocks to 412.

### Accessibility review

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟡 Major | View-only settings fields (Auditor) were disabled: grey at about 2.6:1 and skipped by Tab. | **Fixed:** text and number fields are `readonly` (full contrast, focusable); checkboxes and selects stay disabled. |
| 2 | 🟡 Major | The audit log page scrolled sideways at 768 px. | **Fixed:** `.stack` columns can shrink; the table scrolls in its own region. |
| 3 | 🟢 Minor | A notice starting with `# Title` added a second h1. | **Fixed:** notice headings move down one level. |
| 4 | 🟢 Minor | Settings jumped from h1 to h3. | **Fixed:** Logo and Privacy notice are h2. |
| 5 | 🟢 Minor | Contact email was a multi-line text area. | **Fixed:** `type="email"`, `autocomplete="email"`; phone is `type="tel"`. |
| 6 | 🟡 Major | Firefox crashed ("Page crashed") while axe scanned the dashboard, the Privacy settings tab and the audit log; a screen reader user in Firefox could hit the same engine fault. | **Fixed:** no `aria-labelledby` on those card sections and the filter form (regression test `firefox-axe-crash.test.js`). |

**Handled well:** labelled nav groups with `aria-current`; the user menu follows the menu button pattern; the environment badge has hidden "Environment:" text and an icon for PRODUCTION; the session timer doesn't announce itself; the drawer and dialogs manage focus; verify results and export errors are announced; the privacy modal can't be dismissed by accident but always offers Sign out. Not done: a screen reader pass with VoiceOver or NVDA.

## 5. STRIDE: new surface

| Threat | Where | Mitigation |
|---|---|---|
| Spoofing | Settings, notice publishing, verify, export | Session auth, `settings.manage` or `audit.read`, step-up on every write and on verify and export. |
| Tampering | Settings, notices, audit rows | If-Match with locked, versioned writes; notices and acknowledgments write-once in the grants; the hash chain, now verifiable by range from the UI. |
| Repudiation | Every change in this spec | Audited with actor, before and after (personal fields redacted); the acknowledgment row keeps user, version, time and IP. |
| Information disclosure | Audit viewer, export, public logo and notice | `audit.read` only; redaction applies in the viewer; no diffs or hashes in the CSV; the public endpoints return only the logo image and the published notice. |
| Denial of service | Logo upload, export, verify | Upload and export rate limits, 5 MB and pixel limits before decoding, 10,000-row export refusal, 366-day verify limit. |
| Elevation of privilege | Settings, MFA roles, privacy gate | Server-side permission on every route; seeded MFA roles can't be turned off; the gate allows only sign-in housekeeping until the notice is acknowledged. |

## 6. Known limitations

- **Firefox and `aria-labelledby`:** the crash is avoided, not explained. It needed the original card node: rebuilding the same `section` with the same attribute did not crash. Account and user pages still use `section aria-labelledby` and pass. If a new page crashes Firefox under axe, check this first.
- No screen reader pass yet (accessibility review).
- The CSP `trusted-types` allow-list and keyset paging for the audit log are open (reviews).
- The audit export to S3 (LOG-02) still needs its bucket and scheduler (Spec 13).
- Dashboard widget data is cached for 60 s, so a change can take up to a minute to show.

## 7. Deviations from the plan or the specs

- **320 px floor** for admin pages instead of 1024 px (ADR 026 item 3).
- **`settings.read`** added for Super Admin, Administrator and Auditor (ADR 026 item 2).
- **Security settings moved from Identity to Settings** (`security.*`), with the lockout threshold and the password minimum now configurable (ADR 026 item 4).
- **Privacy gate on the server** rather than only at sign-in; it also catches a notice published mid-session (ADR 026 item 9).
- **Build decisions** (ADR 026 items 18–24): the `SettingsAuditTrail` port, dotted audit subject types with no ID, `CurrentUser::isFullySignedIn()`, UTC instants for audit date filters, write-once grants, uploads and downloads through the shared API client, and notice v1 published once in the e2e setup.
- **nginx:** the logo route allows 6 MB; every other API route keeps 1 MB (02 §2). The shared FastCGI settings moved to `api-fastcgi.inc.template`.
- **Shared styles:** `.stack` now uses a shrinkable column (accessibility finding 2); this applies to every page that uses it.
- **`main.js`** sets `data-app-ready` on `<html>` after start-up; the e2e `open()` helper waits for it.

## 8. What later specs need

- **Module settings:** register definitions in `SettingsSchema` during boot; add labels to `LABELS` in `modules/settings/schema-form.js`; the Settings page renders the group.
- **Navigation and widgets:** call `navRegistry.register()` (groups POS, People, Payroll, Reports, Administration) and `widgetRegistry.register()`; register server widgets in `DashboardWidgetRegistry` with a permission.
- **Audit:** new actions go in `modules/audit/action-catalog.js` so the viewer can filter by them; personal fields need a classification for redaction.
- **Uploads:** add the route to `config('api.upload_routes')`, and an exact nginx location if the body can exceed 1 MB.
- **Spec 12:** DPO operations beyond self-service; the privacy notice already exists.
