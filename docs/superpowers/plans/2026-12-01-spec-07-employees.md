# Spec 07 — Employees Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** HR registers and maintains employees with encrypted, masked sensitive fields; authorized users browse the employee list; departments and positions are managed; Identity links accounts to employees; archiving an employee disables their account in the same transaction.

**Architecture:**
- **Employees** (`hr_`) gets its first code: domain value objects (government IDs, number pattern, hire age), use cases, Eloquent persistence, HTTP, and the `EmployeeDirectory` contract.
- Employees implements Identity's `EmployeeLookup` and calls Identity's `UserAccounts` (both allowed by Deptrac).
- **Audit** gains `AuditTrailQuery::forSubject` for the timeline.
- **Shared** takes over the image re-encoder from Settings.
- **Frontend:** a new `people` module with the list, profile, registration form and departments/positions pages; the user account form gets an employee picker.

**Tech Stack:** As Spec 06. No new dependencies.

**Spec:** `project-prompt-specs/07-employees.md`. Read it with:
- 00, 01, 01b (§6.3 wins on columns), 02 and 03 (DATA-01/02/03, CRY-03, AC-03/04, AUTH-07, VAL-05/06, OPS-03, LOG-03);
- the design system, sections 09 (navigation), 10 (feedback and overlays), 11 (forms) and 12 (tables);
- the "Provides" sections of Specs 05 and 06;
- ADRs 009, 010, 019, 024, 026 and **028** (the grilling decisions, which win over this plan's summaries).

## Global Constraints

Everything in the Spec 04–06 plans' Global Constraints still applies. In addition:

- **Cipher:** `config/app.php` `cipher` is `AES-256-GCM` (ADR 028 item 1). Every encrypted column uses `Crypt::encryptString`.
- **Permissions** (`IdentitySeeder::PERMISSIONS`):
  - new `employees.read_directory` (module `employees`, "View the employee directory: names and employee numbers") for `SUPER_ADMIN`, `ADMIN`, `HR`, `PAYROLL_OFFICER`, `PAYROLL_APPROVER`, `IT_ADMIN`, `AUDITOR`;
  - new `employees.read_pay_ids` (module `employees`, "Reveal employee government IDs and bank account") for `PAYROLL_OFFICER`;
  - `employees.read` loses `IT_ADMIN`; `employees.read_sensitive` loses `PAYROLL_OFFICER`.
- **Field sets by permission** (AC-04). The presenter decides; request parameters never widen it.
  - `read_directory` only: `id`, `employee_no`, `display_name`.
  - `employees.read`: everything except SPI values (masked as below), including pay defaults (Confidential).
  - Reveal: `employees.read_sensitive` may reveal every SPI field; `employees.read_pay_ids` may reveal `sss`, `tin`, `philhealth`, `pagibig`, `bank_account` only.
- **SPI fields (masked in every GET):** `birthdate`, `civil_status`, `dependents`, `mobile`, `personal_email`, `street`, `barangay`, `sss`, `tin`, `philhealth`, `pagibig`, `bank_account`, `emergency_name`, `emergency_relationship`, `emergency_phone`, `education_attainment`, `education_school`, `education_year`. Each appears in the detail as `sensitive.<field> = { set: bool, hint: string|null }`. `hint` is `•••• ` + last 4 digits for the government IDs and bank account, and null for the rest (the UI shows "Hidden").
- **Storage of grouped SPI:** `contact_enc` = JSON `{mobile, personal_email, street, barangay}`; `emergency_enc` = JSON `{name, relationship, phone}`; `education_enc` = JSON `{attainment, school, year}`. `civil_status` and `dependents` are plain columns (01b) but masked in the API.
- **01b wins on columns:** there is no `work_email` column, so the spec's optional work email is not built.
- **Government IDs** (normalised to digits; formatted for display):
  - SSS: 10 digits, display `##-#######-#`;
  - TIN: 9 or 12 digits, display `###-###-###[-###]`; the blind index uses the first 9 digits (ADR 028 item 6);
  - PhilHealth: 12 digits, display `##-#########-#`;
  - Pag-IBIG MID: 12 digits, display `####-####-####`.
  - Input may contain spaces and dashes. Anything else, or the wrong length, gives 422 `EMPLOYEE_INVALID_GOV_ID` with `errors.<field>`.
  - `sss_bidx` and `tin_bidx` are unique; a clash gives 409 `EMPLOYEE_DUPLICATE_GOV_ID` with the field name only.
- **Settings group `employees`** (registered by the Employees provider):
  - `number_pattern` String 1–20, default `EMP-{YYYY}-{seq:4}`. It must contain exactly one `{seq:N}` with N from 3 to 6, and only the tokens `{YYYY}`, `{YY}` and `{seq:N}` plus the characters `A–Z 0–9 - _ /` (`Employees\ModuleServiceProvider::NUMBER_PATTERN`). No token renders longer than it is written, so a 20-character pattern keeps the number within 20 characters.
  - `min_hire_age` Int 15–30, default 18.
- **Employee number:** `hr_employee_sequences` row for the creation year (company time zone) is locked `FOR UPDATE` inside the create transaction; `last_seq + 1` is rendered with zero padding to N and grows wider past it (ADR 028 item 5).
- **Rules:**
  - Age on `date_hired` ≥ `min_hire_age` → else 422 `EMPLOYEE_UNDERAGE` on `birthdate`. Birthdate after 1900-01-01.
  - `date_separated` ≥ `date_hired` and ≤ today (company time zone).
  - A position with a department requires the same `department_id` → else 422 on `position_id`. Inactive departments and positions are refused for new assignments but kept on existing employees.
  - Rates 0–100,000,000 centavos; `default_basic_hours_x100` 0–99,999; `payroll_group` only `SEMI_MONTHLY`; `dependents` 0–20.
  - Names: 1–100 characters (suffix 0–10), any Unicode letters, spaces, `.`, `'` and `-`.
- **Error codes added:** `EMPLOYEE_DUPLICATE_GOV_ID` (409), `EMPLOYEE_UNDERAGE` (422), `EMPLOYEE_INVALID_GOV_ID` (422), `EMPLOYEE_ALREADY_SEPARATED` (409), `EMPLOYEE_NOT_SEPARATED` (409), `PHOTO_CONSENT_REQUIRED` (422). `DEPARTMENT_IN_USE` is not added: the spec has no delete endpoint, and deactivation is allowed while in use (ADR 028 item 10).
- **Audit actions added:** `employee.created`, `employee.updated`, `employee.archived`, `employee.reinstated`, `employee.sensitive_revealed` (changes = `{fields: [...]}` only), `employee.exported` (reason, filters, columns, row count), `employee.photo_updated`, `employee.photo_removed`, `department.created`, `department.updated`, `position.created`, `position.updated`. Subject type `employee`, `department` or `position` with the ULID.
- **Classification** (registered with `ClassificationRegistry` for subject `employee`): names and employment fields Internal; contact, emergency and photo PI; SPI fields SPI; pay amounts and `bank_name` Confidential (not redacted, Spec 07 §2).
- **Events:** `EmployeeRegistered`, `EmployeeUpdated`, `EmployeeArchived` in `Employees/Contracts/Events` (01 §2), dispatched after commit.
- **Route parameters** are named `{employee}`, `{department}` and `{position}` (the upload route in `config('api.upload_routes')` is `POST api/v1/employees/{employee}/photo`). Lists and paths take ULIDs.
- **Responsive and accessible:** 320 px up, 44 px targets, axe WCAG 2.2 AA in all 9 Playwright projects, keyboard reach for every control; the list becomes cards below 720 px (ADR 010).

## Review Focus

1. **Two HR users edit the same employee.** The second save gets 412; the form says "Someone else updated this record. Reload to see the changes." and keeps the typed values until Reload. A feature test sends two PATCHes with one ETag; a Vitest test checks the prompt.
2. **Editing an employee without touching masked fields.** The PATCH carries no SPI keys, and the stored ciphertexts are unchanged (feature test compares the raw columns before and after).
3. **Registering two employees at the same moment.** They get consecutive numbers, never the same one, including at a year boundary (FrozenClock on 31 Dec 23:59:59 then 1 Jan, Manila time).
4. **A TIN typed with and without the branch code** (`123-456-789` vs `123456789000`) for two different employees → 409 on the second, and the message names only the field.
5. **Archiving fails after the account is disabled** (e.g. the employee save throws). The whole transaction rolls back: account still active, sessions intact (acceptance criterion 5's rollback test).

---

## Wave 1 — Lead (shared code, migrations, config): Tasks 1–2

### Task 1: Tables, grants, cipher, permissions

**Files:**
- Create: `backend/modules/Employees/Database/Migrations/2026_12_03_00000{1..4}_employees_create_{hr_departments,hr_positions,hr_employee_sequences,hr_employees}.php`
- Modify: `infra/db/grants.sql` (`app_rw`: SELECT, INSERT, UPDATE on all four, no DELETE; `app_readonly`: column grants without `*_enc`, `*_bidx` and `photo_key`)
- Modify: `backend/config/app.php` (cipher), `backend/modules/Identity/Database/Seeders/IdentitySeeder.php` (permissions above), `docs/adr/019-…` (note pointing to ADR 028)
- Test: `backend/modules/Employees/Tests/Feature/Schema/Spec07SchemaTest.php`, `IdentitySeederTest` (updated grants)

- [ ] **Step 1: Write the failing tests:** columns, types, nullability, checks and indexes exactly as 01b §6.3 (from `information_schema`); the schema linter passes; `app_rw` cannot DELETE from any `hr_` table; `app_readonly` cannot select `tin_enc`; the seeder grants match Global Constraints; `config('app.cipher') === 'AES-256-GCM'`.
- [ ] **Step 2:** Run `docker compose exec php ./vendor/bin/pest --filter='Spec07Schema|IdentitySeeder'`. Expect FAIL.
- [ ] **Step 3:** Write the migrations (each with `down()`), grants, cipher and seeder changes.
- [ ] **Step 4:** Run `make fresh && make test && make ci-migrations`. Expect PASS (Spec 05 email and MFA tests re-encrypt under GCM).
- [ ] **Step 5:** Commit `feat(db): spec 07 tables and grants; AES-256-GCM; employee directory and pay-ID permissions`.

### Task 2: Contracts, shared re-encoder, settings, persistence model

**Files:**
- Move: `Settings/Application/ImageReencoder.php` → `Shared/Application/Images/ImageReencoder.php`; `Settings/Infrastructure/GdImageReencoder.php` → `Shared/Infrastructure/Images/GdImageReencoder.php`. Add `toJpeg(string $bytes, int $maxSide, int $quality = 85): string`. `InvalidImage` moves with them.
- Create `Employees/Contracts/EmployeeDirectory.php`:
  - `find(string $ulid): ?EmployeeSummary`
  - `search(string $q, int $limit = 10): list<EmployeeSummary>`
  - `payDefaults(string $ulid): ?PayDefaults`
  - `activeInPayrollGroup(string $group, \DateTimeImmutable $asOf): list<EmployeeSummary>`
  - `EmployeeSummary{string ulid, string employeeNo, string displayName, string status, ?string departmentName, ?string positionTitle}`
  - `PayDefaults{int basicRateCentavos, int honorariumRateCentavos, int otherRateCentavos, int defaultBasicHoursX100, string payrollGroup}`
- Create `Employees/Contracts/Events/{EmployeeRegistered,EmployeeUpdated,EmployeeArchived}.php` (`employeeUlid`).
- Modify `Identity/Contracts/UserAccounts.php`: add `linkedAccounts(list<string> $employeeUlids): array<string, LinkedAccount>` with `LinkedAccount{string userUlid, string username, bool active}`; implement it in `EmployeeAccountDisabler` (rename the class `UserAccountsService`).
- Modify `Audit/Contracts/AuditTrailQuery.php`: add `forSubject(string $subjectType, string $subjectId, int $limit): list<SubjectHistoryEntry>` with `SubjectHistoryEntry{string action, string outcome, DateTimeImmutable occurredAt, ?string actorName, array changes, ?string reason}` (changes as stored, already redacted).
- Create `Employees/Infrastructure/Persistence/{EmployeeRecord,DepartmentRecord,PositionRecord}.php` (Eloquent, no logic) so both backend agents share one model.
- Create `Employees/ModuleServiceProvider.php` registrations: the `employees` settings group, the classification map (`Employees/Application/EmployeeFields.php` holds the field list, classes, and SPI and pay-ID reveal sets; everyone reads it from there).
- Modify `backend/config/api.php` `upload_routes`; `infra/nginx/templates/default.conf.template` (regex location `^/api/v1/employees/[0-9A-HJKMNP-TV-Z]{26}/photo$` with the 6 MB limit).
- `docs/openapi.yaml`: stub paths for every Spec 07 endpoint with `x-permission`.

- [ ] **Step 1: Write the failing tests:** `AuditTrailQuery::forSubject` returns a subject's rows newest first with actor names (`Audit/Tests/Feature`); `linkedAccounts` returns username and active flag (`Identity/Tests/Feature`); the `employees` settings definitions exist with the bounds above and reject a pattern without `{seq:N}`; `toJpeg` strips EXIF GPS from the fixture (`Shared/Tests`); the Settings logo tests still pass.
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement.
- [ ] **Step 4:** Run `make ci-php`. Expect PASS (Deptrac: Employees uses only Shared, its own contracts, and Identity, Audit and Settings contracts).
- [ ] **Step 5:** Commit `feat: spec 07 contracts, shared image re-encoder, employees settings`.

---

## Wave 2 — Lead, one task after another (the owner asked for a sequential build, no agents)

### Task 3: Employee records backend

**Files:** `Employees/Domain/**`, `Employees/Application/Employees/**`, `Employees/Infrastructure/{DatabaseEmployeeDirectory,EmployeeLookupAdapter,EmployeeRepository}.php`, `Employees/Http/Employees/**` (except photo, timeline and export), their tests.

- Domain: `GovernmentId` (kind, digits, `display()`, `last4()`, `blindIndexInput()`), `EmployeeNumberPattern` (`parse`, `render(int $year, int $seq)`), `HireAge::check(birthdate, dateHired, minAge)`.
- Use cases: `RegisterEmployee`, `UpdateEmployee`, `RevealEmployeeFields`, `ArchiveEmployee`, `ReinstateEmployee`, `ListEmployees`, `ShowEmployee`.
- Routes:
  - `GET /employees` (`permission:employees.read|employees.read_directory`);
  - `POST /employees` (`employees.manage`; Idempotency-Key);
  - `GET /employees/{id}` (`employees.read`);
  - `PATCH /employees/{id}` (`employees.manage`; If-Match);
  - `POST /employees/{id}/reveal` (`employees.read_sensitive|employees.read_pay_ids`, `reauth`);
  - `POST /employees/{id}/archive` and `/reinstate` (`employees.manage`, `reauth`).
- Bind `EmployeeDirectory` and Identity's `EmployeeLookup` (search uses `read_directory` fields only).

**Interfaces produced:**
- Create/PATCH body: flat snake_case fields from Global Constraints (`first_name` … `education_year`, `department_id`, `position_id` as ULIDs). PATCH is partial; a key set to null clears an optional field.
- Detail: `{ id, employee_no, first_name, middle_name, surname, suffix, display_name, sex, city, province, zip_code, department: {id, code, name}, position: {id, code, title}, employment_status, date_hired, date_separated, separation_reason, status, pay: {basic_rate_centavos, honorarium_rate_centavos, other_rate_centavos, default_basic_hours_x100, payroll_group, bank_name}, has_photo, photo_consent_at, linked_account: {user_id, username, active}|null, sensitive: {<field>: {set, hint}}, revealable: [<field>…] }` + `ETag`.
- List item: `{ id, employee_no, display_name, department, position, employment_status, status, date_hired, has_photo, has_account }`; directory-only callers get `{ id, employee_no, display_name }`.
- List query: `filter[q]` (prefix on surname, first name, employee number), `filter[gov_id]` (exact digits; only for callers who can reveal government IDs, else 403), `filter[department]`, `filter[position]`, `filter[employment_status]`, `filter[status]`, `filter[city]`, `filter[province]`; sort `surname`, `employee_no`, `date_hired` (± prefix).
- Reveal: `{fields: [...]}` → `{ data: { <field>: value } }`; a field outside the caller's reveal set → 403.
- Archive: `{date_separated, reason}`; reinstate: `{reason}`.

- [ ] **Step 1: Write the failing tests:**
  - "issues EMP-2026-0001 then EMP-2026-0002" and "two parallel creates never share a number" (two connections, as `SuperAdminLockTest`) (criterion 1); Review Focus 3.
  - "stores government IDs as ciphertext and finds an exact TIN through the blind index"; "rejects SSS 12-345 with errors.sss" (criterion 2); Review Focus 4.
  - "a Payroll Officer sees masked IDs until reveal; reveal needs re-auth; an Administrator gets 403; the audit row lists field names only" (criterion 3); "a Payroll Officer cannot reveal birthdate".
  - "an IT Admin's list has only id, employee_no and display_name; ?fields= is ignored" (criterion 4).
  - "archiving disables the linked account and ends its sessions; a failure after the disable rolls both back" (criterion 5, Review Focus 5).
  - "PATCH with a stale ETag gives 412; with no SPI keys leaves the ciphertexts unchanged" (criterion 8, Review Focus 1–2).
  - Underage, date rules, position/department mismatch, inactive department, rate and hours bounds, payroll group, reinstate (409 when active), `EMPLOYEE_ALREADY_SEPARATED`.
  - Every audit action of this task is asserted.
- [ ] **Step 2:** Run `docker compose exec php ./vendor/bin/pest --filter=Employees`. Expect FAIL.
- [ ] **Step 3:** Implement. Updates use `UPDATE … WHERE id = ? AND version = ?`.
- [ ] **Step 4:** Run the full `pest`, pint, phpstan, deptrac and `api:drift`. Expect PASS.
- [ ] **Step 5:** Commit per use case.

### Task 4: Departments, positions, photo, timeline, export, data inventory

**Files:** `Employees/Application/{Departments,Positions,Photos,Timeline,Export}/**`, `Employees/Infrastructure/{S3EmployeePhotoStorage,…}.php`, `Employees/Http/{Departments,Positions}/**`, `Employees/Http/Employees/{Photo,Timeline,Export}*.php`, `docs/privacy/data-inventory.md`, their tests.

- Routes:
  - `GET /departments`, `GET /positions` (`employees.read|employees.read_directory`); `POST`, `PATCH /{id}` (`employees.manage`; If-Match on PATCH). Body `{code, name|title, department_id?, active}`; codes `A–Z 0–9 _ -`, 1–16, unique (409 `CONFLICT` on clash).
  - `POST /employees/{id}/photo` (`employees.manage`, `throttle:uploads`; multipart `photo`, `consent=1` else 422 `PHOTO_CONSENT_REQUIRED`); `DELETE /employees/{id}/photo` (`employees.manage`); `GET /employees/{id}/photo?size=thumb|full` (`employees.read`; `image/jpeg`, `Cache-Control: private, max-age=300`, `nosniff`).
  - `GET /employees/{id}/timeline` (`employees.read`) → `{ data: [{ action, occurred_at, actor_name, changes, reason }] }` from `AuditTrailQuery::forSubject`, 50 newest.
  - `GET /employees/export` (`reports.employees`, `reauth`, `throttle:exports`): list filters plus `columns[]` and `reason` (1–500). SPI columns need the matching reveal permission (403 otherwise) and are included only when listed. More than 10,000 rows → 422 `EXPORT_TOO_LARGE`. VAL-06 guard on every cell.
- `docs/privacy/data-inventory.md`: one table row per Identity and Employees field (class, purpose, lawful basis, retention, roles). `DataInventoryTest` checks every field in `EmployeeFields` and in the `user` classification appears with the same class.

- [ ] **Step 1: Write the failing tests:**
  - "rejects a PHP file renamed .jpg" and "strips EXIF GPS from the stored JPEG and thumbnail" (criterion 7); "refuses an upload without consent"; "DELETE removes both objects and clears photo_consent_at".
  - "export escapes =1+1, needs a reason, writes employee.exported, and leaves out SPI unless ticked by an authorized user" (criterion 6); "an Administrator asking for tin gets 403"; "10,001 rows give 422".
  - "timeline shows employee.updated with the actor name and redacted SPI".
  - Department and position create, update with ETag, duplicate code, deactivate in use.
  - `DataInventoryTest`.
- [ ] **Step 2:** Run. Expect FAIL.
- [ ] **Step 3:** Implement. Photos go to `media/employees/<32 random hex>.jpg` and `…-thumb.jpg`; old objects deleted after commit.
- [ ] **Step 4:** Full checks as in Task 3. Expect PASS.
- [ ] **Step 5:** Commit per area.

### Task 5: Employee list and profile pages

**Files:** `frontend/src/modules/people/{employee-list-page.js, employee-filters.js, employee-profile-page.js, reveal-field.js, archive-dialog.js, employee-timeline.js, register.js, deps.js}` and tests.

- `/people/employees`: `app-data-table` with photo thumbnail, employee no., name, department, position, status, date hired and an account icon; cards below 720 px; search box, filters, sort, `app-pagination`. Directory-only users see employee no. and name only. "Export CSV" (with `reports.employees`) opens a dialog: column ticks (SPI ticks only when revealable), reason textarea, re-auth, Blob download.
- `/people/employees/:id`: read view by group with masked SPI ("Hidden" or `•••• 6789`) and a Reveal button per revealable field (re-auth, then the value shows until the page is left); timeline; linked account card ("Create user account" → `/admin/users/new?employee=<id>` with `users.manage`); Edit, Archive (date + reason dialog) and Reinstate actions with `employees.manage`.
- Nav: People group → "Employees" (`employees.read` or `employees.read_directory`).

- [ ] **Step 1: Write the failing Vitest tests:** directory-only columns; filters build the query; cards below 720 px; reveal posts the field and shows the value; reveal 403 shows a message; archive needs a reason; export sends ticked columns and the reason and hides SPI ticks without permission; the timeline renders "Redacted" for `[REDACTED]`.
- [ ] **Step 2:** Run `docker compose run --rm node npm test`. Expect FAIL.
- [ ] **Step 3:** Implement with design-system tokens.
- [ ] **Step 4:** Run lint, format, typecheck, test, build and size. Expect PASS.
- [ ] **Step 5:** Commit per page.

### Task 6: Registration form, departments and positions, employee picker

**Files:** `frontend/src/modules/people/{employee-form-page.js, employee-form-sections.js, gov-id-input.js, photo-consent-field.js, people-settings-page.js}` and tests; `frontend/src/modules/admin-users/user-form-page.js` (picker); `frontend/src/modules/settings/schema-form.js` (labels for `employees.*`).

- `/people/employees/new` and `/:id/edit` (`employees.manage`): `app-tabs` Personal · Contact & Address · Government IDs · Employment · Pay Defaults · Emergency · Photo & Consent · Education (collapsed, all optional). Client hints for formats; server errors mapped to fields and the tab with the first error selected; unsaved-changes guard on navigation and `beforeunload`; `If-Match`; 412 shows "Someone else updated this record. Reload to see the changes." with Reload.
- Masked SPI in edit: shows the hint as placeholder with a "Replace" control; untouched fields are not sent.
- Shows the privacy notice summary and the fixed lawful basis text with a link to `/privacy` (ADR 028 item 13).
- Photo & Consent: file input enabled only after the consent checkbox; Remove photo (withdraws consent).
- `/people/settings`: two lists (departments, positions) with add, edit and deactivate; nav entry "Departments & positions" (`employees.manage`).
- User account form: employee picker (search via `GET /employees?filter[q]=`, directory fields), prefilled from `?employee=`.

- [ ] **Step 1: Write the failing Vitest tests:** tabs and required markers; a 422 on `tin` selects the Government IDs tab and focuses the field; untouched masked fields are absent from the PATCH body; 412 prompt; unsaved guard; photo input disabled until consent; department/position deactivate; the user form picker sends `employee_id`.
- [ ] **Step 2–5:** As Task 5.

---

## Wave 3 — Lead: integration

### Task 7: Merge, wire, matrix, e2e

**Files:** `routes.js`, `main.js`, Identity `CreateUserRequest`/`UpdateUserRequest` (accept `employee_id` when `EmployeeLookup::isAvailable()`), `AuthController::me` (`employee_id`), `frontend/e2e/{employees,people-settings}.spec.js`, `helpers.js`.

- [ ] **Step 1:** Wire routes and `main.js`; run `make ci` without e2e. Expect PASS.
- [ ] **Step 2:** Authorization matrix covers every new `permission:` route × 11 roles plus 401 (criterion 9). Expect PASS with no new rows.
- [ ] **Step 3: e2e scenarios** in all 9 projects with the page baseline:
  - HR adds a department and position, registers an employee (`EMP-2026-0001`), reveals the TIN after re-auth, edits with no SPI change, and sees the timeline.
  - A stale edit in a second tab shows the reload prompt (criterion 8).
  - An IT Admin's list shows employee number and name only.
  - HR links a user account from the profile, then archives the employee; the account shows disabled.
  - Export with a reason downloads a CSV.
  - Keyboard only: every registration tab and control, and the list filters.
- [ ] **Step 4:** Run `make e2e` (then the owner runs `make admin`). Expect PASS.
- [ ] **Step 5:** Commit `test(e2e): spec 07 scenarios`.

## Wave 4 — Lead: reviews and close-out

### Task 8: Reviews, report, docs

- [ ] Run `security-review`, `database-review` and `accessibility-review`; fix findings test-first; record the rest.
- [ ] Write `docs/reports/spec-07-employees.md`; update `docs/specs-progress.md`, `docs/CHANGELOG.md`, the Employees README, the runbook and the Obsidian notes.
- [ ] Run `make ci`. Every job must pass. Stop and report. Push and PR only with the owner's approval.

## Acceptance criteria map

| # | Criterion | Task |
|---|---|---|
| 1 | `EMP-2026-0001`, `-0002`; parallel creates never share | 3 |
| 2 | Gov IDs ciphertext; exact TIN via blind index; invalid → 422 | 3 |
| 3 | Payroll Officer masked until reveal; Admin 403; reveal audited | 3, 5 |
| 4 | IT Admin list: name and number only | 1, 3 |
| 5 | Archive disables the account and sessions in one transaction | 3 |
| 6 | CSV export: VAL-06, reason, audit, SPI only when ticked | 4, 5 |
| 7 | Photo: content sniffing, EXIF GPS stripped | 2, 4 |
| 8 | 412 and the reload prompt | 3, 6, 7 |
| 9 | Matrix extended; axe clean on all four pages | 7 |
