# 07 — Employees (Registration, Employee List, Departments & Positions, "View as")

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 06 |
| **Modules touched** | Employees (new), Identity (binds `EmployeeLookup`; account link; "view as"), Shared (image re-encoder), Audit, frontend |
| **Controls** | DATA-01/02/03, CRY-03, AC-03/04/05, AUTH-07, VAL-05, OPS-03, LOG-03 |

## 1. Goal

HR can register and maintain employees, and authorized users can browse the
**company employee list**. This module is the source of employee identity and
default pay rates for Payroll (spec 10) and of account linking for Identity.
Administrators can also **view the app as** a linked employee's account to
check what that person sees.

## 2. Employee record

Fields marked SPI (sensitive personal information) and contact details are
**encrypted at field level** with AES-256-GCM (CRY-03). **SPI is masked in
every GET, for every caller, including HR.** A permitted user reveals fields one
at a time through the reveal action (re-auth valid 10 minutes; audited as
`employee.sensitive_revealed` with field names only).

| Group | Fields | Class |
|---|---|---|
| Identity | `employee_no` (auto, see Rules; unique, immutable), first name, middle name (optional), surname, suffix (optional) | Internal (PI) |
| Personal | birthdate (age derived, **not** stored), sex (Male/Female), civil status (Single/Married/Widowed/Separated), number of dependents (0–20) | **SPI** (birthdate encrypted; civil status & dependents access-restricted) |
| Contact | personal mobile, personal email, street, barangay (encrypted); city/municipality, province, ZIP (plain, for filtering) | PI |
| Government IDs | SSS no. (`##-#######-#`), TIN (9 or 12 digits, `###-###-###[-###]`), PhilHealth no. (12 digits, `##-#########-#`), Pag-IBIG MID (12 digits, `####-####-####`) | **SPI → encrypted + blind index** (SSS, TIN) |
| Employment | department, position, employment status (Regular/Probationary/Contractual/Part-time/Project), date hired, date separated (NULL), separation reason | Internal |
| Pay defaults | basic rate/hour, honorarium rate/hour, other income rate/hour (centavos, each 0 to ₱1,000,000.00), default basic hours per cut-off (×100, 0–999.99 h), payroll group (`SEMI_MONTHLY` default, or `MONTHLY`), bank name + account no. (optional, account encrypted) | Confidential (account no. **SPI**) |
| Emergency contact | name, relationship, phone | PI (encrypted) |
| Photo | optional; **consent** must be confirmed to upload (DATA-02) | PI |
| Education | optional, collapsed by default: highest attainment, school, year graduated. The old app collected elementary-to-college dates; here they are **optional by minimization** (DATA-03) | SPI |

**Masking (server-side)**
- Government IDs and bank account show the last 4 digits (`•••• 6789`).
- Birthdate, civil status, dependents, mobile, email, street and barangay,
  emergency contact and education are fully hidden. Age is not shown to readers
  who cannot reveal the birthdate.
- City, province and ZIP are plain.
- Who sees what is picked from the caller's permissions; requested extra fields
  are ignored (AC-04):
  - `employees.read_directory`: name and employee number only (for pickers);
  - `employees.read`: the record with SPI masked;
  - `employees.read_sensitive`: may reveal any SPI field;
  - `employees.read_pay_ids`: may reveal government IDs and the bank account.

**Rules**
- **Employee number:** pattern `employees.number_pattern` (default
  `EMP-{YYYY}-{seq:4}`; tokens `{YYYY}`, `{YY}` and the required `{seq:N}`, N
  3–6; result ≤ 20 characters). The year is the year the record is created, in
  the company time zone, and the counter resets each year. Past the width, the
  number grows wider and is never truncated. The sequence row is locked; if it
  stays locked, registration answers 409 `CONCURRENT_UPDATE` rather than
  waiting. The `employees` settings group (number pattern, `min_hire_age`
  default 18) is seeded and not shown on the Settings page.
- Age at hire ≥ `employees.min_hire_age`.
- `date_separated` ≥ `date_hired` and on or before today (company time zone):
  separation can't be scheduled.
- Government ID formats are validated, and normalized to digits for storage
  (formatted for display). The full TIN (9 or 12 digits) is stored; its blind
  index uses the first 9 digits, so `123-456-789` and `123-456-789-000` count as
  the same TIN.
- Duplicate check on SSS/TIN via blind index → 409 `EMPLOYEE_DUPLICATE_GOV_ID`
  (the message doesn't reveal who the duplicate is).
- **No hard delete.** "Archive" sets separation data and status `separated`.
  This disables any linked user account and revokes its sessions **in the same
  transaction** (OPS-03, via the Identity contract). Anonymization happens only
  through retention/DSAR (spec 12).
- **Reinstate** clears the separation fields and keeps the employee number. A
  linked account stays disabled; an administrator re-enables it separately.
- **Photo:** content-sniffed JPEG/PNG/WebP up to 5 MB, re-encoded through the
  shared GD re-encoder to a JPEG (longest side 800 px) plus a 96 px thumbnail
  on the private disk under random keys; EXIF and GPS are dropped. Deleting the
  photo removes both and clears `photo_consent_at`.
- **Departments and positions:** no seeded rows. If a position has a
  department, an employee holding it must be in that department (422
  otherwise), and the position can't move to another department while held by
  employees elsewhere. A record in use can be deactivated but not deleted;
  inactive records leave the pickers but stay on existing employees.
- Changing pay defaults is audited with before/after (amounts are Confidential,
  not redacted, for `audit.read`).
- **Display name** is "Surname Suffix, First M." (e.g. "Dela Cruz, Maria S."),
  used in lists, the profile and pickers.

## 3. Pages

1. **Employee Registration** (`/people/employees/new`, `/people/employees/:id/edit`;
   `employees.manage`)
   - Tabbed form: Personal · Contact & Address · Government IDs · Employment ·
     Pay Defaults · Emergency · Photo & Consent · Education.
   - Inline validation (client hints + server authority), an unsaved-changes
     guard, and `If-Match` on save (a 412 conflict shows "someone else updated
     this record, reload").
   - Masked sensitive fields are disabled with their masked value as a
     placeholder; "Replace" enables one, and only replaced fields are sent, so
     editing never reveals.
   - Shows fixed lawful-basis copy for the employment data (employment contract
     and legal obligation; consent only for the photo) with a link to the
     current notice at `/privacy` (DATA-02).
2. **Employee List / Directory** (`/people/employees`; `employees.read`)
   - Columns: photo thumbnail, employee no., name, department, position, status,
     date hired, linked account indicator; cards on phones.
   - Live search as you type: names and employee numbers match by prefix
     (surname, first name, employee number); an exact full TIN or SSS search
     through the blind index only for callers who can reveal government IDs.
     Filters: department, position, employment status, active/separated, city,
     province; sort; pagination.
   - A **"View as"** button for each employee with an active linked account
     (§4).
   - Exporting the directory arrives with the export pipeline in spec 11.
3. **Employee Profile** (`/people/employees/:id`)
   - Read view with masked SPI and per-field **Reveal** buttons (re-auth),
     employment history (audit-derived timeline, redacted), and a linked user
     account card.
   - Actions: Edit, Archive (reason required), Reinstate, Create user account
     (goes to the User Accounts form prefilled; needs `users.manage`).
4. **Departments & Positions** (`/people/settings`; `employees.manage`)
   - Simple lists with create, edit and deactivate.

**Identity integration**
- Bind the real `EmployeeLookup`. `/auth/me` includes `employee_id`.
- **Account link:** `POST /users` and `PATCH /users/{id}` accept `employee_id`
  (null unlinks). The employee must exist (422 `EMPLOYEE_NOT_FOUND`), an
  employee has at most one account (409 `EMPLOYEE_ALREADY_LINKED`), nobody may
  link or unlink their own account (`USER_SELF_MODIFICATION`), and every change
  of the link needs a reason. The link is in the `user.*` audit snapshot.
- The User Accounts form gets an employee picker (`employees.read_directory`).
  The user page (`/admin/users/:id`) has a **"Linked employee"** card for
  `users.manage` holders with `employees.read_directory`: the same picker in an
  edit mode (choose an employee or "No employee", give a reason), saved with
  `PATCH /users/{id}` and `If-Match`. Your own account has no card.

## 4. "View as"

An administrator checks what a non-privileged person sees, without their
password.

- Permission `users.view_as` (Super Admin, Administrator). Entry points: the
  "View as" button on the employee list and in the user page header (an active
  account other than your own).
- `POST /users/{id}/view-as` switches the session's identity and permission
  checks to that user for 30 minutes. The guard user and the **audit actor stay
  the administrator**. Start and end are audited as `user.view_as_started` and
  `user.view_as_ended`. `DELETE /auth/view-as` ends it.
- **Read-only:** Identity's `EnforceViewAs` middleware refuses every write
  (403 `VIEW_AS_READ_ONLY`) except ending the view, signing out and choosing a
  POS terminal.
- **Hidden:** files, exports and the viewed user's own security data are
  refused (`VIEW_AS_HIDDEN`); My Account shows only the profile; the profile
  and avatar endpoints are refused and the header shows initials.
- **Masked:** contact details, address, birth date, civil status, dependents,
  government IDs, bank details and pay rates are masked in every JSON answer,
  and payroll amounts are blanked.
- **Refused targets:** yourself, disabled accounts, and anyone holding a
  privileged role, `users.manage` or `users.view_as`.
- No privacy acknowledgment is recorded or required while viewing.
- `/auth/me` carries `viewing_as`; a fixed bottom bar says "Viewing as …
  (read-only)" with "Return to my account", which always returns to the
  dashboard.

## 5. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `hr_employees` | `id`, `ulid`, `employee_no` UNIQUE, `first_name`, `middle_name`, `surname`, `suffix`, `birthdate_enc`, `sex`, `civil_status`, `dependents`, `contact_enc` (encrypted JSON: mobile, email, street, barangay), `city`, `province`, `zip_code` (plain, Internal), `sss_enc`, `sss_bidx`, `tin_enc`, `tin_bidx`, `philhealth_enc`, `pagibig_enc`, `department_id`, `position_id`, `employment_status`, `date_hired`, `date_separated`, `separation_reason`, `status` (active/separated/anonymized), `basic_rate_centavos`, `honorarium_rate_centavos`, `other_rate_centavos`, `default_basic_hours_x100`, `payroll_group`, `bank_name`, `bank_account_enc`, `emergency_enc`, `education_enc`, `photo_key`, `photo_consent_at`, `version` (ETag), timestamps |
| `hr_departments` | `id`, `ulid`, `code` UNIQUE, `name`, `active` |
| `hr_positions` | `id`, `ulid`, `code` UNIQUE, `title`, `department_id` NULL, `active` |
| `hr_employee_sequences` | `year`, `last_seq` (row-locked when issuing numbers) |

## 6. Endpoints

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/employees` | `employees.read` or `employees.read_directory` | fields chosen by permission; SPI never in the list |
| POST | `/employees` | `employees.manage` | returns 201 + `Location` |
| GET | `/employees/{id}` | `employees.read` | SPI always masked |
| PATCH | `/employees/{id}` | `employees.manage` | `If-Match` |
| POST | `/employees/{id}/reveal` | `employees.read_sensitive` or `employees.read_pay_ids` (for its fields) + re-auth | body `{fields:[...]}` → unmasked values; audited |
| POST | `/employees/{id}/archive` | `employees.manage` + re-auth | `{date_separated, reason}` |
| POST | `/employees/{id}/reinstate` | `employees.manage` + re-auth | `{reason}`; `EMPLOYEE_NOT_SEPARATED` if active |
| POST / DELETE | `/employees/{id}/photo` | `employees.manage` | multipart; consent required; upload throttle |
| GET | `/employees/{id}/photo` | `employees.read` | `?size=thumb`; streams the image with `Cache-Control: private, max-age=300` |
| GET | `/employees/{id}/timeline` | `employees.read` | audit-derived changes (redacted) |
| GET / POST / PATCH | `/departments`, `/positions` (+ `/{id}`) | read: `employees.read`; write: `employees.manage` | |
| POST | `/users/{id}/view-as` | `users.view_as` | |
| DELETE | `/auth/view-as` | authenticated (while viewing) | |

**Contract `EmployeeDirectory`** (for Identity, Payroll, Sales, Reporting,
Privacy): `find(ulid): ?EmployeeSummary`, `search(q, limit)`,
`payDefaults(ulid): PayDefaults` (the caller module enforces its own
permission), `activeInPayrollGroup(group, asOf): list<EmployeeSummary>`.

**Domain error codes:** `EMPLOYEE_DUPLICATE_GOV_ID`, `EMPLOYEE_UNDERAGE`,
`EMPLOYEE_INVALID_GOV_ID`, `EMPLOYEE_ALREADY_SEPARATED`,
`EMPLOYEE_NOT_SEPARATED`, `EMPLOYEE_NOT_FOUND`, `EMPLOYEE_ALREADY_LINKED`,
`DEPARTMENT_IN_USE`, `PHOTO_CONSENT_REQUIRED`, `CONCURRENT_UPDATE`,
`VIEW_AS_NOT_ALLOWED`, `VIEW_AS_SELF`, `VIEW_AS_READ_ONLY`, `VIEW_AS_HIDDEN`.

**Data inventory:** `docs/privacy/data-inventory.md` lists every Identity and
Employees field (class, purpose, lawful basis, retention, roles with access). A
test checks it against the code's classification map, so the two can't drift.

## 7. Acceptance criteria

- [ ] Creating an employee issues `EMP-2026-0001`, then `-0002` (concurrency test: two parallel creates never share a number).
- [ ] Government IDs are stored encrypted (DB inspection test shows ciphertext) and searchable by exact TIN via blind index (with or without the branch code); invalid formats → 422 with field messages.
- [ ] HR and Accounting see gov IDs and bank account masked in GET until reveal (re-auth); an Administrator can't reveal (403); every reveal is audited with field names only.
- [ ] A caller with only `employees.read_directory` gets only name and employee no.; requesting other fields is ignored (BOPLA).
- [ ] Archiving an employee with a linked account disables the account and kills its sessions in the same transaction (rollback test); reinstating keeps the number and leaves the account disabled.
- [ ] Photo upload rejects a PHP file renamed `.jpg` (content sniffing) and strips EXIF GPS (test image).
- [ ] A user can't link their own account; a second account for the same employee is refused; link changes need a reason.
- [ ] "View as" refuses privileged targets, blocks writes, hides files and exports, masks personal data, and is audited under the administrator.
- [ ] An `If-Match` conflict produces 412, and the UI shows the reload prompt.
- [ ] Authorization matrix extended; all four pages and the view-as bar pass the Playwright matrix.

## 8. Provides

- `EmployeeDirectory` contract (summaries, pay defaults, payroll group membership)
- Employee archive → account disable (OPS-03)
- Field classification entries for redaction and the data inventory (DATA-01)
- Departments and positions for filters in reports (spec 11)
- Employee ↔ account link (used by POS terminal assignment, My Payslips and payroll SoD)
- "View as" (used by administrators to check any non-privileged screen)
