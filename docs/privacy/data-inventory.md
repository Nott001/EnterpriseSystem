# Data inventory (DATA-01)

Every personal field the system holds, with its class, purpose, lawful basis, retention and who may see it.
The classes here must match the classification map in code (`EmployeeFields::classes()` and the Identity
module's `user` classification). `DataInventoryTest` fails when they drift.

- **Classes:** Public, Internal, Confidential, PI (personal information) and SPI (sensitive personal
  information, Data Privacy Act of 2012). PI and SPI are redacted in audit changes (LOG-03). SPI is encrypted at
  rest (CRY-03) except `civil_status` and `dependents`, which 01b keeps as plain columns but which the API masks.
- **Lawful basis (DATA-02):** employment contract and legal obligation (BIR, SSS, PhilHealth, Pag-IBIG) for HR
  and payroll data; consent only for the photo.
- **Retention (DATA-05):** kept for the length of employment plus the statutory period for payroll and tax
  records. The exact schedules and the anonymization job are spec 12's; the defaults must be confirmed with the
  DPO or legal counsel. Until then nothing is deleted automatically, and records are never hard-deleted through
  the API.
- **Access:** "Directory" fields are visible to every role with `employees.read` or `employees.read_directory`.
  "Reveal" fields are masked in every response and shown only through `POST /employees/{id}/reveal` (permission,
  re-authentication and an audit row, DATA-03). The CSV export includes a sensitive column only when the caller may
  reveal it and ticks it (ADR 028 item 12).

## Employees (`employee`)

| Field | Class | Purpose | Lawful basis | Retention | Access |
|---|---|---|---|---|---|
| `employee_no` | Internal | Identifies the employee in HR, payroll and POS records | Contract | See below | Directory: all employee-reading roles |
| `first_name` | PI | Names the employee on records, payslips and lists | Contract | See below | Directory: all employee-reading roles |
| `middle_name` | PI | Names the employee | Contract | See below | Directory: all employee-reading roles |
| `surname` | PI | Names the employee | Contract | See below | Directory: all employee-reading roles |
| `suffix` | PI | Names the employee | Contract | See below | Directory: all employee-reading roles |
| `sex` | PI | Statutory reports (SSS, PhilHealth) | Legal obligation | See below | employees.read |
| `birthdate` | SPI | Minimum hiring age; statutory registration | Legal obligation | See below | Reveal: employees.read_sensitive |
| `civil_status` | SPI | Tax and benefit computation | Legal obligation | See below | Reveal: employees.read_sensitive |
| `dependents` | SPI | Tax and benefit computation | Legal obligation | See below | Reveal: employees.read_sensitive |
| `mobile` | PI | Contacting the employee | Contract | See below | Reveal: employees.read_sensitive |
| `personal_email` | PI | Contacting the employee | Contract | See below | Reveal: employees.read_sensitive |
| `street` | PI | Address on statutory forms | Legal obligation | See below | Reveal: employees.read_sensitive |
| `barangay` | PI | Address on statutory forms | Legal obligation | See below | Reveal: employees.read_sensitive |
| `city` | Internal | Address on statutory forms; list filter | Legal obligation | See below | employees.read |
| `province` | Internal | Address on statutory forms; list filter | Legal obligation | See below | employees.read |
| `zip_code` | Internal | Address on statutory forms | Legal obligation | See below | employees.read |
| `sss` | SPI | SSS contributions and reports | Legal obligation | See below | Reveal: employees.read_sensitive, employees.read_pay_ids |
| `tin` | SPI | BIR withholding and reports | Legal obligation | See below | Reveal: employees.read_sensitive, employees.read_pay_ids |
| `philhealth` | SPI | PhilHealth contributions and reports | Legal obligation | See below | Reveal: employees.read_sensitive, employees.read_pay_ids |
| `pagibig` | SPI | Pag-IBIG contributions and reports | Legal obligation | See below | Reveal: employees.read_sensitive, employees.read_pay_ids |
| `department_id` | Internal | Organisation and reporting | Contract | See below | employees.read |
| `position_id` | Internal | Organisation and reporting | Contract | See below | employees.read |
| `employment_status` | Internal | Employment terms | Contract | See below | employees.read |
| `date_hired` | Internal | Employment terms; tenure | Contract | See below | employees.read |
| `date_separated` | Internal | End of employment; account disablement | Contract | See below | employees.read |
| `separation_reason` | Internal | End of employment | Contract | See below | employees.read |
| `status` | Internal | Active or separated | Contract | See below | employees.read |
| `basic_rate_centavos` | Confidential | Payroll computation | Contract | See below | employees.read |
| `honorarium_rate_centavos` | Confidential | Payroll computation | Contract | See below | employees.read |
| `other_rate_centavos` | Confidential | Payroll computation | Contract | See below | employees.read |
| `default_basic_hours_x100` | Confidential | Payroll computation | Contract | See below | employees.read |
| `payroll_group` | Internal | Payroll schedule | Contract | See below | employees.read |
| `bank_name` | Confidential | Salary payment | Contract | See below | employees.read |
| `bank_account` | SPI | Salary payment | Contract | See below | Reveal: employees.read_sensitive, employees.read_pay_ids |
| `emergency_name` | PI | Emergency contact | Contract | See below | Reveal: employees.read_sensitive |
| `emergency_relationship` | PI | Emergency contact | Contract | See below | Reveal: employees.read_sensitive |
| `emergency_phone` | PI | Emergency contact | Contract | See below | Reveal: employees.read_sensitive |
| `education_attainment` | SPI | Optional HR record | Contract | See below | Reveal: employees.read_sensitive |
| `education_school` | SPI | Optional HR record | Contract | See below | Reveal: employees.read_sensitive |
| `education_year` | SPI | Optional HR record | Contract | See below | Reveal: employees.read_sensitive |
| `photo` | PI | Identifying the employee on their profile | Consent (withdrawn by removing the photo) | See below | employees.read |
| `photo_consent_at` | PI | Proof of photo consent | Consent | See below | employees.read |

## User accounts (`user`)

| Field | Class | Purpose | Lawful basis | Retention | Access |
|---|---|---|---|---|---|
| `username` | Internal | Signing in | Contract | See below | users.read |
| `display_name` | PI | Naming the account holder in the app and audit log | Contract | See below | users.read; actor names in the audit log |
| `email` | PI | Password reset and security notices | Contract | See below | users.read |
| `password_hash` | Confidential | Authentication (Argon2id hash, never readable) | Contract | See below | None (not exposed) |
| `mfa_secret` | Confidential | Two-factor authentication (encrypted) | Contract | See below | None (not exposed) |
| `employee_ulid` | Internal | Links the account to an employee record | Contract | See below | users.read |

## Payroll (`pay_`, Spec 10)

Pay records are tied to an employee by `employee_ulid` and are personal information about that employee. They are
stored as plain columns, as 01b §6.6 defines them. Access needs a payroll permission. An employee sees only their own
released payslips, through their account's employee link (AC-03). Amounts never reach application logs (LOG-04). The
audit log records an entry's inputs when it is edited, a loan's balance when it changes, and run totals on state
changes. Retention follows the statutory period for payroll
and tax records (Spec 12). Released runs, payslips and the loan ledger are never changed or deleted.

| Table | Personal data | Class | Purpose | Lawful basis | Access |
|---|---|---|---|---|---|
| `pay_entries` | Snapshot of employee no., name, department and position; rates, hours, gross, contributions, tax, deductions, net | Confidential | Computing and recording pay | Contract; legal obligation (BIR, SSS, PhilHealth, Pag-IBIG) | payroll.prepare, payroll.approve |
| `pay_entry_lines` | Itemized earnings, contributions, tax, loan, savings, other deductions and adjustments, with notes | Confidential | Payslip breakdown | Contract; legal obligation | payroll.prepare, payroll.approve, reports.payroll (through payslips); the employee for their released payslips |
| `pay_payslips` | Payslip number and the employee it belongs to | Confidential | Publishing pay to the employee | Contract; legal obligation | payroll.prepare, payroll.approve, reports.payroll; the employee for their own (self.payslips) |
| `pay_loans`, `pay_loan_ledger` | Loan and savings principal, amortization, balance and postings | Confidential | Deducting loans and growing savings | Contract | payroll.prepare |
