# ADR 028 — Spec 07 grilling decisions

- **Status:** Accepted (2026-12-01, Spec 07 grilling). The owner accepted every recommended answer except item 11, which they changed.
- **Amends:** ADR 019 (seeded permissions: two new ones, two role grants changed), ADR 026 item 7 (the image re-encoder moves to Shared).

## Context

Spec 07 leaves several points open or in conflict with the standards and the Spec 05 role matrix. The owner settled them before planning.

## Decision

1. **Cipher.** The Laravel encrypter switches from AES-256-CBC to AES-256-GCM (`config/app.php`), as CRY-03 says, before any employee SPI exists. Existing local ciphertexts (user emails, MFA secrets, sessions) become unreadable; `make fresh` and `make e2e` rebuild them. No production data exists yet.
2. **SPI is always masked in GET.** This applies to every caller, including HR. A permitted user reveals fields one at a time through `POST /employees/{id}/reveal` (re-auth valid 10 minutes, audited as `employee.sensitive_revealed` with field names only). The edit form shows masked values; a masked field left untouched is not sent, so editing never reveals.
3. **Two new permissions.** `employees.read_pay_ids` (reveal government IDs and bank account) replaces `employees.read_sensitive` for the Payroll Officer. `employees.read_directory` (name and employee number only) replaces `employees.read` for the IT Admin and also guards the employee picker on the user account form. Every holder of `employees.read` gets `employees.read_directory` too. The API picks the fields from the caller's permissions; requested extra fields are ignored (AC-04).
4. **Masking.**
   - Government IDs and bank account show the last 4 digits (`•••• 6789`).
   - Birthdate, civil status, dependents, mobile, email, street and barangay, emergency contact and education are fully hidden.
   - Age is not shown to readers who cannot reveal the birthdate.
   - City, province and ZIP are plain (Internal; used for filtering).
5. **Employee number.**
   - A new `employees` settings group holds `employees.number_pattern` (default `EMP-{YYYY}-{seq:4}`) and `employees.min_hire_age` (default 18).
   - Allowed tokens are `{YYYY}`, `{YY}` and `{seq:N}` (N from 3 to 6). `{seq:N}` is required, and the result must fit in 20 characters.
   - The year is the year the record is created, in the company time zone. The counter resets each year.
   - Past the width, the number grows wider and is never truncated.
6. **TIN branch code.** The full TIN (9 or 12 digits) is stored. The blind index is computed from the first 9 digits, so `123-456-789` and `123-456-789-000` count as the same TIN for duplicates and search.
7. **Reinstate.** `POST /employees/{id}/reinstate` (`employees.manage`, re-auth, reason; audited as `employee.reinstated`) clears the separation fields and keeps the employee number. A linked account stays disabled; IT re-enables it separately. Error `EMPLOYEE_NOT_SEPARATED` if the employee is active.
8. **Archive date.** `date_separated` must be on or before today (company time zone), so separation can't be scheduled. Archiving disables the linked account and ends its sessions in the same transaction.
9. **Photo.**
   - The GD re-encoder moves from Settings to Shared, so both modules use it. Re-encoding drops EXIF and GPS.
   - A photo is stored as a JPEG (longest side 800 px) plus a 96 px thumbnail, under random keys on the private S3 disk.
   - `DELETE /employees/{id}/photo` removes both and clears `photo_consent_at`, so consent can be withdrawn (DATA-02).
10. **Departments and positions.**
    - No seeded rows.
    - If a position has a department, an employee holding it must be in that department (422 otherwise).
    - A record in use can be deactivated but not deleted. Inactive records leave the pickers but stay on existing employees.
11. **Pay defaults** (changed by the owner):
    - Each rate is between 0 and ₱1,000,000.00 an hour (100,000,000 centavos).
    - Default basic hours per cut-off are between 0 and 999.99 hours: the 01b HRS maximum, stored as hours × 100 up to 99,999.
    - `payroll_group` accepts only `SEMI_MONTHLY` until Spec 10 defines more.
12. **CSV export.**
    - At most 10,000 rows; above that it answers 422 `EXPORT_TOO_LARGE`.
    - Every encrypted column (contact and address included) counts as sensitive: it needs the matching reveal permission and an explicit tick.
    - The reason is stored in the `employee.exported` audit row. Formula-leading cells are escaped (VAL-06).
13. **Lawful basis text** on the registration form is fixed copy from DATA-02 (employment contract and legal obligation; consent only for the photo), with a link to the current notice at `/privacy`. It is not a setting.
14. **Data inventory.** `docs/privacy/data-inventory.md` covers the Identity and Employees fields (class, purpose, lawful basis, retention, roles). A test checks it against the code's classification map, so the two can't drift apart.
15. **Search.** Names and employee numbers match by prefix (surname, first name, employee number). An exact full TIN or SSS search through the blind index is available only to callers who can reveal government IDs (`employees.read_sensitive` or `employees.read_pay_ids`).

### Decisions made during the build (recorded for the owner's review)

16. **Display name** is "Surname Suffix, First M." (for example "Dela Cruz, Maria S."), used in lists, the profile and the picker.
17. **Moving a position** to another department is refused while employees in a different department hold it.
18. **Export request.** `GET /employees/export` carries the reason in the query string, as the spec's endpoint list has it. The reason may reach access logs; see the security review in the spec 07 report.
19. **Lock timeouts.** When the employee number sequence stays locked, registration answers 409 `CONCURRENT_UPDATE` rather than waiting.
20. **Account link.** `POST /users` and `PATCH /users/{id}` accept `employee_id` (null unlinks). The employee must exist through `EmployeeLookup` (422 `EMPLOYEE_NOT_FOUND`), and an employee has at most one account (409 `EMPLOYEE_ALREADY_LINKED`). The link is in the `user.*` audit snapshot. `/auth/me` carries it as `data.user.employee_id`.
21. **Edit form.** Masked sensitive fields are disabled with their hint as a placeholder; "Replace" enables one, and only replaced fields are sent.

## Consequences

- The authorization matrix picks up the new routes and permissions with no new test rows.
- ADR 019 and ADR 026 item 7 carry a note pointing here.
- All local encrypted data must be rebuilt once after item 1 (`make fresh`).
