# ADR 019 — Seed the full permission matrix and the DPO role

- **Status:** Accepted (2026-11-30, Spec 05 grilling)
- **Amended by:** ADR 026 item 2 (`settings.read` gives Auditors read access to settings); ADR 028 item 3 (`employees.read_directory` and `employees.read_pay_ids`; IT Admin and Payroll Officer narrowed); ADR 029 item 1 (`catalog.read` for Super Admin, Admin and Auditor).

## Context

Spec 05 §2's matrix lists permissions for modules built later (employees, POS, payroll, reports). 01b §6.2 also lists a **DPO** role code that the spec's matrix does not include; 01b wins on data.

## Decision

- Spec 05 seeds **every role and permission in the §2 matrix**. Later specs add only permissions that are new.
- The **DPO** role is seeded as privileged, with MFA required and only `self.profile` and `self.payslips` until the privacy specs (06, 12) grant it more.
- Seeders are idempotent and create no users (AUTH-08).
- `is_privileged` is true for Super Admin, Administrator, IT Admin, Payroll Approver, Auditor and DPO. `requires_mfa` follows AUTH-05, plus DPO.

## Consequences

- The navigation, the authorization-matrix harness and later specs see real permission codes from day one.
- A permission granted early has no effect until its module's endpoints exist; each endpoint still declares its permission (AC-01).
