# Spec 07 — Employees: report

- **Branch:** `spec/07-employees` (from `spec/06-admin-shell-settings-audit`, with `main` merged in after PR #7, so it carries the owner's Spec 06 fixes including the `/auth/me` 429 fix). Not pushed: pushing, the PR and the merge wait for the owner.
- **Plan:** `docs/superpowers/plans/2026-12-01-spec-07-employees.md`. Built sequentially by the lead, without subagents, at the owner's request.
- **Decisions:** ADR 028 (items 1–15 from the grilling; 16–21 recorded during the build, for the owner's review).
- **Date:** 2026-12-01

## 1. Acceptance criteria

| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | `EMP-2026-0001`, then `-0002`; two parallel creates never share a number | ✅ | `RegisterEmployeeTest`: "issues EMP-2026-0001 then EMP-2026-0002 and audits the creation", "numbers by the company year: 31 Dec 23:59 Manila is still the old year, then the sequence restarts". `NumberLockTest`: "makes a registration wait for the sequence lock and answer 409 when it stays taken" (the sequence row is held `FOR UPDATE` by a second connection). |
| 2 | Government IDs encrypted (ciphertext in the DB) and searchable by exact TIN through the blind index; invalid formats give 422 with field messages | ✅ | "stores government IDs and the bank account as ciphertext and indexes SSS and TIN"; "rejects a malformed SSS with 422 EMPLOYEE_INVALID_GOV_ID on errors.sss"; `EmployeeListTest`: "finds an exact government ID for callers who may reveal it, and refuses the filter to others". e2e: the TIN shows masked as `•••• 1234` until revealed. |
| 3 | Payroll Officer sees IDs and bank masked until reveal (re-auth); an Administrator can't reveal (403); each reveal audited with field names only | ✅ | `EmployeeAccessTest`: "shows a Payroll Officer masked IDs and pay defaults, with only the pay IDs revealable", "needs re-auth to reveal, then returns formatted values and audits the field names only", "refuses reveal to an Administrator". e2e: HR reveals the TIN after step-up. |
| 4 | IT Admin's list shows only name and employee number; requested extra fields are ignored (BOPLA) | ✅ | "gives an IT Admin only id, employee_no and display_name in the list, whatever ?fields= asks". e2e (9 projects): the IT Admin's table has exactly "Employee no." and "Name", with no export, add or filters. |
| 5 | Archiving an employee with a linked account disables it and ends its sessions in the same transaction (rollback test) | ✅ | `ArchiveEmployeeTest`: "separates the employee, disables the linked account and ends its sessions", "rolls back the separation and the account disable when the audit write after them fails". e2e: a Super Admin links an account from the profile, archives the employee and sees the account Disabled. |
| 6 | CSV export escapes formula-leading cells, needs a reason, writes an audit row, and leaves out SPI unless ticked by an authorised user | ✅ | `ExportEmployeesTest`: "escapes formula-leading cells, needs a reason, audits, and leaves out SPI unless ticked", "gives 403 to an Auditor asking for any sensitive column", "refuses more than 10,000 rows with 422 EXPORT_TOO_LARGE". e2e: HR exports with a reason and gets `employees-….csv`. |
| 7 | Photo upload rejects a PHP file renamed `.jpg` and strips EXIF GPS | ✅ | `EmployeePhotoTest`: "rejects a PHP file renamed .jpg and leaves nothing stored", "stores an 800 px JPEG and a 96 px thumbnail without EXIF GPS, and records consent". |
| 8 | An If-Match conflict gives 412 and the UI shows the reload prompt | ✅ | `UpdateEmployeeTest`: "gives 412 to the second of two edits made from the same read". `employee-form-page.test.js`: the 412 prompt keeps typed values and offers Reload. e2e: a stale edit in a second tab shows "Someone else updated this record." with Reload. |
| 9 | Authorization matrix extended; axe clean on all four pages | ✅ | `AuthorizationMatrixTest` reads every `permission:` route (now including `a|b` alternatives), so the 16 new routes are covered for all 11 roles plus 401. e2e baseline (axe WCAG 2.0–2.2 A/AA with zero violations, 44 px targets, no sideways scroll) on the list, profile, registration form, departments and positions page and the create user form, in 9 projects. |

## 2. Controls

| Control | Status | Evidence |
|---|---|---|
| CRY-03 Field encryption | ✅ | AES-256-GCM (ADR 028 item 1); SSS and TIN blind indexes (HMAC) with unique constraints. |
| AC-04 BOPLA | ✅ | The presenter picks fields from the caller's permissions (criterion 4); SPI masked in every GET (ADR 028 item 2). |
| DATA-02 Lawful basis | ✅ | Fixed text on the registration form with a link to `/privacy`; photo by consent only (`photo_key` requires `photo_consent_at`, a DB check). |
| VAL-05 Uploads | ✅ | Content sniffing, re-encode to JPEG, EXIF stripped, 5 MB (nginx allows 6 MB on the photo route only). |
| VAL-06 CSV injection | ✅ | `CsvCell::guard`, now shared with the audit export. |
| LOG-01/03 Audit | ✅ | `employee.*`, `department.*`, `position.*` and `user.*` (with `employee_id`) asserted by feature tests; SPI and PI redacted. The audit viewer's catalog lists the new actions. |
| OPS-03 Leavers lose access | ✅ | Criterion 5. |

## 3. Test and analysis output (summarised)

On the final commit (`make ci`, with `ci-js` onwards rerun after a Prettier fix to the e2e spec):

- **PHP (`make ci-php`):** Pint, PHPStan level 8 (no errors), Deptrac (0 violations), Pest 1060 tests, coverage 96.5 % on Domain and Application (floor 80 %).
- **JS (`make ci-js`):** ESLint, Prettier, `tsc`, Vitest 695 tests, build; initial JS 21.7 KB gzipped (budget 150 KB).
- **OpenAPI (`make ci-openapi`):** Spectral clean; `api:drift`: 62 operations match.
- **Migrations and security:** fresh, rollback and migrate as `app_migrator`; Semgrep, Gitleaks, `composer audit` and `npm audit` clean.
- **Playwright:** the first full run failed only the new HR scenario, in all 9 projects. CSV export answered 422: the API client sends arrays as `a,b`, and the export's `columns` rule wants an array. Fixed with indexed keys (`columns[0]=…`), and the unit test now checks the encoded form. Firefox also crashed under axe on `/people/settings`, from `aria-labelledby` on its card sections (the Spec 06 fault); removed. After the fixes, `employees.spec.js` and `employees-admin.spec.js` passed in all 9 projects (37 of 37 including setup). Final full run (`make ci-e2e`): 478 passed, 27 skipped (layout tests for other widths), 0 failed. An earlier full local run hit 429 `RATE_LIMITED` in three projects: the shared Super Admin session went over the local default of 120 API requests a minute. CI already raises it to 1000 for e2e; the runbook now says to do the same locally.

## 4. Reviews

### Security review

No Critical or High findings.

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟡 Medium (future) | Anyone with `users.manage` (IT Admin, Super Admin) can link any active account, including their own, to any employee. The link grants nothing today, but if a later spec shows employees their own payslips through it, this becomes a way to read another person's pay. | **Owner decision needed.** Options: forbid linking your own account; require a reason or HR approval; or settle it in the self-service spec. Every link change is audited (`user.created` / `user.updated` with `employee_id`). |
| 2 | 🟢 Low | The export reason travels in the query string of `GET /employees/export` (as the spec defines the endpoint), so it can reach nginx access logs. | Open. The reason is free text the user writes; the hint asks for a short purpose. Moving to POST needs a spec change. |
| 3 | 🟢 Low | Photos are served `Cache-Control: private, max-age=300`, so a removed photo can stay in that browser's cache for up to 5 minutes. | Accepted. |
| 4 | 🟢 Low | A revealed value stays on the page until the user leaves it. | Accepted by design (ADR 028 item 2); it is never stored elsewhere. |

**Handled well:** only `EmployeeSensitiveData` touches ciphertexts; GET always masks; reveal and export need step-up and are audited with field names, not values; the government ID search is refused to callers who can't reveal IDs; duplicate ID messages never name the other employee; responses send `no-store`; uploads are sniffed and re-encoded; export cells are guarded and capped at 10,000 rows; every new route is guarded server-side and in the matrix; the account link is checked through `EmployeeLookup` and unique in the DB.

### Database review

No Critical, High or Medium findings.

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟢 Low | Sorting by `date_hired` has no index. | Accepted at this scale (one company's staff); add one if needed. |
| 2 | 🟢 Low | `app_readonly` can read plain employee columns (names, city, dates). | Accepted (ADR 028 item 4): no ciphertexts, blind indexes, photo key, civil status or dependents. |

**Handled well:** CHECK constraints for every enum, money ≥ 0, hours ≤ 99,999, separation on or after hire, and photo-requires-consent; foreign keys RESTRICT; `app_rw` has no DELETE on any `hr_` table (tested); the sequence row lock serialises numbering; optimistic locking on `version` for employees and on `updated_at` for departments and positions; `uq_iam_users_employee_ulid` backs one account per employee.

### Accessibility review

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟡 Major | Firefox crashed under axe on `/people/settings` (card sections named by `aria-labelledby`). | **Fixed:** the attribute is gone; the visible headings stay. |
| 2 | 🟢 Minor | A server error the export dialog could not map showed only "1 field needs attention". | **Fixed:** the field's message is shown, and a reason error marks the Reason field. |

**Handled well:** Reveal buttons are named per field ("Reveal TIN") and announce the result; row actions are named per row; the form uses the WAI-ARIA tabs with manual activation, and a server error selects the tab before focusing the field; the picker uses a native select with a hidden label and a status line; the history is an ordered list; keyboard-only e2e covers all eight tabs and the list search. Not done: a screen reader pass with VoiceOver or NVDA.

## 5. STRIDE: new surface

| Threat | Where | Mitigation |
|---|---|---|
| Spoofing | Reveal, archive, reinstate, export | Session auth, permissions, step-up. |
| Tampering | Employee edits, departments, positions | If-Match with conditional updates; records archived, never deleted (grants). |
| Repudiation | Every change in this spec | Audited with actor, before and after (PI and SPI redacted); reveals and exports name fields and reasons. |
| Information disclosure | GET, list, export, photos | SPI always masked; directory-only field set; export SPI only when ticked and permitted; photos only with `employees.read`, `nosniff`, private cache. |
| Denial of service | Registration, export, photo upload | Sequence lock with timeout (409), 10,000-row export cap, export and upload rate limits, 5 MB photo limit. |
| Elevation of privilege | Account link | Server-side `users.manage`; link checked and unique; see security finding 1. |

## 6. Known limitations

- Security finding 1 (account link rules) awaits the owner.
- The user detail page doesn't show or change the employee link yet; the API supports it (`PATCH /users/{id}` with `employee_id`).
- No screen reader pass yet.
- Photo objects use the local S3 stand-in; the real bucket comes with Spec 13.

## 7. Deviations from the plan or the specs

- **Build decisions** ADR 028 items 16–21 (display name format, position moves, export in the query string, lock timeout 409, account link rules, Replace for masked fields).
- **Guards with alternatives:** `permission:a|b` means either permission (`RequirePermission`, the matrix and the frontend `session.can()`); `api:drift` compares the string as written.
- **Identity work moved earlier:** `employee_id` on user create and update was done in Task 6 (planned for Task 7) because the picker needed it.
- **e2e:** an extra file, `employees-admin.spec.js`, uses the Super Admin session for the account link and keyboard scenarios.

## 8. What later specs need

- **Pay defaults and headcount:** use `EmployeeDirectory::payDefaults()` and `activeInPayrollGroup(group, asOf)`; listen for `EmployeeRegistered`, `EmployeeUpdated` and `EmployeeArchived` (after commit).
- **Self-service (payslips):** decide security finding 1 before relying on `iam_users.employee_ulid`.
- **Anonymisation (Spec 12):** `hr_employees.status` already allows `anonymized`.
- **Array query parameters:** the frontend API client joins arrays with commas; send indexed keys for Laravel array rules.
