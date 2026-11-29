# 07 — Employees (Registration, Employee List, Departments & Positions)

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 06 |
| **Modules touched** | Employees (new), Identity (binds `EmployeeLookup`), Audit, frontend |
| **Controls** | DATA-01/02/03, CRY-03, AC-03/04, AUTH-07, VAL-05/06, OPS-03, LOG-03 |

## 1. Goal

HR can register and maintain employees, and authorized users can browse the
**company employee list**. This module is the source of employee identity and
default pay rates for Payroll (spec 10) and of account linking for Identity.

## 2. Employee record

Fields marked SPI (sensitive personal information) are **encrypted at field
level** (CRY-03) and are **masked** unless the caller has
`employees.read_sensitive`. Revealing an SPI field needs re-auth and is audited
(`employee.sensitive_revealed`, field names only).

| Group | Fields | Class |
|---|---|---|
| Identity | `employee_no` (auto: configurable pattern, default `EMP-{YYYY}-{seq:4}`; unique, immutable), first name, middle name (optional), surname, suffix (optional) | Internal (PI) |
| Personal | birthdate (age derived, **not** stored), sex (Male/Female), civil status (Single/Married/Widowed/Separated), number of dependents (0–20) | **SPI** (birthdate encrypted; civil status & dependents access-restricted) |
| Contact | personal mobile, personal email, address (street, barangay, city/municipality, province, ZIP) | **PI → encrypted** |
| Government IDs | SSS no. (`##-#######-#`), TIN (9 or 12 digits, `###-###-###[-###]`), PhilHealth no. (12 digits, `##-#########-#`), Pag-IBIG MID (12 digits, `####-####-####`) | **SPI → encrypted + blind index** (SSS, TIN) |
| Employment | department, position, employment status (Regular/Probationary/Contractual/Part-time/Project), date hired, date separated (NULL), separation reason, work email (optional) | Internal |
| Pay defaults | basic rate/hour, honorarium rate/hour, other income rate/hour (centavos), default basic hours per cut-off (×100), payroll group (default `SEMI_MONTHLY`), bank name + account no. (optional, account encrypted) | Confidential (account no. **SPI**) |
| Emergency contact | name, relationship, phone | PI (encrypted phone) |
| Photo | optional; **consent** checkbox required to upload (DATA-02) | PI |
| Education | optional, collapsed by default: highest attainment, school, year graduated. The old app collected elementary-to-college dates; here they are **optional by minimization** (DATA-03) | SPI |

**Rules**
- Age at hire ≥ `employees.min_hire_age` (setting, default 18).
- `date_separated` ≥ `date_hired`.
- Government ID formats are validated, and normalized to digits for storage
  (formatted for display).
- Duplicate check on SSS/TIN via blind index → 409 `EMPLOYEE_DUPLICATE_GOV_ID`
  (the message doesn't reveal who the duplicate is).
- **No hard delete.** "Archive" sets separation data and status `separated`.
  This disables any linked user account and revokes its sessions **in the same
  transaction** (OPS-03, via the Identity contract). Hard deletion/anonymization
  happens only through retention/DSAR (spec 12).
- Changing pay defaults is audited with before/after (amounts are Confidential,
  not redacted, for `audit.read`).

## 3. Pages

1. **Employee Registration** (`/people/employees/new`, `/people/employees/:id/edit`;
   `employees.manage`)
   - Tabbed form: Personal · Contact & Address · Government IDs · Employment ·
     Pay Defaults · Emergency · Photo & Consent · Education.
   - Inline validation (client hints + server authority), an unsaved-changes
     guard, and `If-Match` on save (a 412 conflict shows "someone else updated
     this record, reload").
   - Shows the privacy notice summary and the lawful basis text for the
     employment data (DATA-02).
2. **Employee List / Directory** (`/people/employees`; `employees.read`)
   - Columns: photo thumbnail, employee no., name, department, position, status,
     date hired, linked account indicator.
   - Search (name, employee no.; exact match on full TIN/SSS through the blind
     index for HR only); filters: department, position, employment status,
     active/separated, city, province; sort; pagination.
   - **Export CSV** (`reports.employees` + re-auth + reason prompt; audited;
     VAL-06). SPI columns are included only with `employees.read_sensitive`, and
     only when explicitly ticked.
3. **Employee Profile** (`/people/employees/:id`)
   - Read view with masked SPI and per-field **Reveal** buttons (re-auth),
     employment history (audit-derived timeline), and a linked user account card.
   - Actions: Edit, Archive (reason required), Create user account (goes to the
     User Accounts form prefilled; needs `users.manage`).
4. **Departments & Positions** (`/people/settings`; `employees.manage`)
   - Simple CRUD lists. A record can't be deleted while it's in use (deactivate
     instead).

**Identity integration:** bind the real `EmployeeLookup`. The User Accounts form
now offers an employee picker, and `/auth/me` includes `employee_id`.

## 4. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `hr_employees` | `id`, `ulid`, `employee_no` UNIQUE, `first_name`, `middle_name`, `surname`, `suffix`, `birthdate_enc`, `sex`, `civil_status`, `dependents`, `contact_enc` (JSON blob encrypted: phone, email, address), `city`, `province` (plain, for filtering — Internal), `sss_enc`, `sss_bidx`, `tin_enc`, `tin_bidx`, `philhealth_enc`, `pagibig_enc`, `department_id`, `position_id`, `employment_status`, `date_hired`, `date_separated`, `separation_reason`, `status` (active/separated), `basic_rate_centavos`, `honorarium_rate_centavos`, `other_rate_centavos`, `default_basic_hours_x100`, `payroll_group`, `bank_name`, `bank_account_enc`, `emergency_enc`, `photo_key`, `photo_consent_at`, `education_enc`, `version` (ETag), timestamps. Indexes: (`status`,`department_id`), (`surname`,`first_name`), `sss_bidx`, `tin_bidx` |
| `hr_departments` | `id`, `ulid`, `code` UNIQUE, `name`, `active` |
| `hr_positions` | `id`, `ulid`, `code` UNIQUE, `title`, `department_id` NULL, `active` |
| `hr_employee_sequences` | `year`, `last_seq` (row-locked when issuing numbers) |

## 5. Endpoints

| Method | Path | Permission | Notes |
|---|---|---|---|
| GET | `/employees` | `employees.read` | list; SPI never in the list response |
| POST | `/employees` | `employees.manage` | returns 201 + `Location` |
| GET | `/employees/{id}` | `employees.read` | SPI masked unless `employees.read_sensitive` |
| PATCH | `/employees/{id}` | `employees.manage` | `If-Match` |
| POST | `/employees/{id}/reveal` | `employees.read_sensitive` + re-auth | body `{fields:[...]}` → unmasked values; audited |
| POST | `/employees/{id}/archive` | `employees.manage` + re-auth | `{date_separated, reason}` |
| POST | `/employees/{id}/photo` | `employees.manage` | multipart; consent flag required |
| GET | `/employees/{id}/photo` | `employees.read` | streams the image with `Cache-Control: private, max-age=300` |
| GET | `/employees/{id}/timeline` | `employees.read` | audit-derived changes (redacted) |
| GET / POST / PATCH | `/departments`, `/positions` (+ `/{id}`) | read: `employees.read`; write: `employees.manage` | |
| GET | `/employees/export` | `reports.employees` + re-auth | query `columns[]`, `reason`; CSV |

**Contract `EmployeeDirectory`** (for Identity, Payroll, Sales):
`find(ulid): ?EmployeeSummary`, `search(q, limit)`,
`payDefaults(ulid): PayDefaults` (the caller module enforces its own
permission), `activeInPayrollGroup(group, asOf): list<EmployeeSummary>`.

**Domain error codes:** `EMPLOYEE_DUPLICATE_GOV_ID`, `EMPLOYEE_UNDERAGE`,
`EMPLOYEE_INVALID_GOV_ID`, `EMPLOYEE_ALREADY_SEPARATED`,
`DEPARTMENT_IN_USE`, `PHOTO_CONSENT_REQUIRED`.

## 6. Acceptance criteria

- [ ] Creating an employee issues `EMP-2026-0001`, then `-0002` (concurrency test: two parallel creates never share a number).
- [ ] Government IDs are stored encrypted (DB inspection test shows ciphertext) and searchable by exact TIN via blind index; invalid formats → 422 with field messages.
- [ ] Payroll Officer sees gov IDs/bank masked in GET until reveal (re-auth); Admin can't reveal (403); every reveal is audited with field names only.
- [ ] IT Admin's list shows only name and employee no.; requesting other fields is ignored (BOPLA).
- [ ] Archiving an employee with a linked account disables the account and kills its sessions in the same transaction (rollback test).
- [ ] CSV export escapes formula-leading cells, requires a reason, writes an audit row, and excludes SPI unless explicitly selected by an authorized user.
- [ ] Photo upload rejects a PHP file renamed `.jpg` (content sniffing) and strips EXIF GPS (test image).
- [ ] An `If-Match` conflict produces 412, and the UI shows the reload prompt.
- [ ] Authorization matrix extended; axe-core clean on all four pages.

## 7. Provides

- `EmployeeDirectory` contract (summaries, pay defaults, payroll group membership)
- Employee archive → account disable (OPS-03)
- Field classification entries for redaction and the data inventory (DATA-01)
- Departments and positions for filters in reports (spec 11)
