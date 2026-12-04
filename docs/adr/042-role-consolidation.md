# ADR 042 — Fewer roles: Accounting, a wider Administrator, no Store Supervisor or DPO role

- **Status:** Accepted (2026-12-04, owner request)
- **Amends:** ADR 019 (role list and privileged roles), ADR 026 item 2, ADR 028 item 3, ADR 029 item 1, ADR 040 item 3,
  and the role codes in 01b §6.2 and spec 05 §2.

## Context

There were eleven roles. The owner found several too fine-grained for a single small business:

- Payroll Officer and Payroll Approver are the same team.
- IT Admin, Auditor and the Data Protection Officer are jobs an administrator already does.
- The Store Supervisor overlaps the Administrator (authorizing at the till) and the Cashier (selling).

## Decision

1. **Roles now:** Super Admin, Administrator, HR Officer, **Accounting**, Cashier, Employee.
2. **Accounting** (`ACCOUNTING`) holds every permission the Payroll Officer and Payroll Approver held, so
   it can prepare, approve and release pay runs, manage rule sets and reveal pay IDs. The role is privileged and
   requires MFA.
3. **Administrator** (`ADMIN`) now also holds every permission the IT Admin, Auditor and DPO held: user management,
   the audit trail, privacy operations and the incident register, payroll reports. It also gets `pos.authorize`,
   so administrators authorize voids, refunds and cash variances at terminals they are assigned to. Granting
   privileged roles stays with the Super Admin.
4. **Store Supervisor is removed.** Selling stays with the Cashier.
5. **The DPO role is removed.** Privacy operations are an administrator's job in the app. Removing the role does not
   remove the legal duty: the Data Privacy Act still requires the business to designate a Data Protection Officer,
   and the notice still names one.
6. **Employee stays.** Every role above belongs to an employee, but Employee is the baseline role for people who only
   see their own profile and payslips.
7. **Existing accounts** are moved by a migration (`identity_merge_roles`), which then deletes the old roles:
   - `PAYROLL_OFFICER` and `PAYROLL_APPROVER` become `ACCOUNTING`.
   - `IT_ADMIN`, `AUDITOR` and `DPO` become `ADMIN`.
   - `SUPERVISOR` becomes `CASHIER`. It does not become `ADMIN`, because that would grant a privileged role without
     a person deciding to. Supervisors who should keep authorizing need a Super Admin to make them administrators.
   - `SUPERVISOR` is also removed from the `security.mfa_extra_roles` setting.

   Rolling the migration back does not split the roles again.
8. **The permission codes and the code paths that use them stay.** Examples are `employees.read_directory` without
   `employees.read`, and `reports.sales` without `reports.sales_all`. No seeded role uses those combinations any
   more; the tests still cover them with test-only roles.

## Consequences

- **Payroll maker-checker still holds, per person.** Approving, rejecting and releasing a run need an Accounting user
  who did not prepare it or edit any of its entries (ADR 034 item 5). Running payroll now needs at least two
  Accounting users, or a Super Admin as the second person.
- **The Auditor's independence is gone.** An Administrator can change settings and users and also read the audit
  trail of those changes. The audit chain is still append-only and hash-linked, so changes cannot be hidden; an
  outside review needs a read-only account, which no longer exists as a role. The owner accepted this.
- Administrators see the Register entry, because `pos.authorize` gives it to them.
- The demo accounts follow the new roles. The two demo supervisors become administrators so the demo still has
  people to authorize voids and refunds.
