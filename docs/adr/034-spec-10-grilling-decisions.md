# ADR 034 — Spec 10 grilling decisions

- **Status:** Accepted (2026-12-02, Spec 10 grilling). The owner accepted every recommended answer in two rounds.
- **Amends:**
  - Spec 10 §6 adds `POST /payroll/runs/{id}/sync-entries` (item 15) and the error code `PRIOR_CUTOFF_NOT_RELEASED` (item 6).
  - Spec 07 / ADR 028 item 6: `payroll_group` also accepts `MONTHLY` (item 3).
  - Spec 05 user accounts: a user can't link their own account to an employee (item 2).
- **Numbering:** ADR 031 is unused. Spec 13's branch holds ADRs 032 and 033.

## Context

Spec 10 leaves several points open:

- how monthly payroll fits the single `SEMI_MONTHLY` group;
- where per-entry inputs live, since 01b gives `pay_entries` columns for hours and rates only;
- how far separation of duties reaches;
- how rule sets are chosen;
- Spec 07's open security finding 1: anyone with `users.manage` can link any account to any employee.

The owner settled these points before planning.

## Decision

1. **Branch.** `spec/10-payroll` starts from `origin/main`, because Spec 10 needs only Spec 07. `main` is merged in once Spec 09 merges. Expect conflicts in OpenAPI, the authorization matrix, the nav, `CoreSettings::GROUPS`, the changelog and the progress file.
2. **Account link (Spec 07 security finding 1).**
   - A user can't link their own account to an employee (`USER_SELF_MODIFICATION`).
   - Changing an account's employee link needs a reason.
   - Link changes stay audited. My Payslips trusts the link.
3. **Monthly payroll.**
   - Employees accept a `MONTHLY` payroll group.
   - A monthly period has a code like `2026-11` and `cutoff_index` 1, and runs from the 1st to the last day of the month. Its pay date is the last day.
   - A `PH_2025_MONTHLY` rule set is seeded: `PH_2025` with `periods_per_year` 12.
4. **Per-entry inputs.** These are stored as user-entered `pay_entry_lines`, so 01b is unchanged:
   - loan amounts for the period (`loan`, with a reason when changed);
   - savings deposits (`savings`);
   - itemized other deductions (`other`, codes `OTHER_1`–`OTHER_4`);
   - signed adjustments (`adjustment`, optionally referencing an original entry).

   Compute regenerates only the `earning`, `contribution` and `tax` lines. A rate-change reason goes into the audit entry and the earning line's `note`.
5. **Separation of duties** (`PAYRUN_SOD_VIOLATION`).
   - The approver must differ from the run's creator, its submitter and everyone in any entry's `edited_by`.
   - The same rule applies to whoever releases the run.
   - Nobody may edit their own pay entry (matched through their account's employee link).
   - Approving a run that contains your own entry is allowed.
6. **The cut-off 2 true-up.**
   - Cut-off 2 can't be computed while the same month's cut-off 1 run exists unreleased (409 `PRIOR_CUTOFF_NOT_RELEASED`).
   - With no cut-off 1 run, or no cut-off 1 entry for that employee, cut-off 2 uses the spec's ×2 fallback.
   - The prior context comes only from the released cut-off 1 entry.
7. **Savings deposits.**
   - A savings deposit is a `pay_loans` row of type `savings_deposit`. Its amortization is the deposit per cut-off.
   - Each release grows its balance through `pay_loan_ledger`.
   - It never auto-closes. Withdrawals are out of scope.
8. **Payroll settings.** A `payroll` group appears as a "Payroll" tab on the Settings page (`settings.manage`; the Auditor gets read-only access). It holds:
   - `other_deduction_labels`: four labels, defaults "Other 1"–"Other 4", each 1–40 characters;
   - `weekend_pay_date`: `previous_business_day` (the default) or `keep`.
9. **Editing loans.**
   - The principal can be edited until the first ledger posting. After that, only the amortization and the status (active, paused, closed) can change.
   - The balance is never edited directly.
   - A paused loan, or one whose start period comes after the run's period, is not deducted.
10. **Payslip PDF.** Payslips print from the browser only. There is no server-side PDF.
11. **Property test.** A seeded random input generator lives in the test code, with no new dependency. CI uses a fixed seed list, and any failure prints its seed (as ADR 030 item 14).
12. **Choosing and activating rule sets.**
    - Activating a new version of a code retires the code's previously active version.
    - A run keeps the rule set it was created with.
    - A new run's default is the active rule set with the latest `effective_from` on or before the period's end date and a `periods_per_year` that matches the group (24 for `SEMI_MONTHLY`, 12 for `MONTHLY`). On a tie, the latest `activated_at` wins. With no match, the error is `NO_RULESET_EFFECTIVE`.
    - An override (with a reason) must also match `periods_per_year`.
    - Seeded as active: `LEGACY_2019` and `LEGACY_2019_TABLE` (effective 2019-01-01), and `PH_2025` and `PH_2025_MONTHLY` (effective 2025-01-01).
13. **Cloning.** A clone is a draft with the next version number of the same code. A clone may take a new code instead, which starts at version 1. "New draft" without a source needs a new code.
14. **Entries when a run is created.** Everyone in the group employed at any point in the period gets an entry: the union of `activeInPayrollGroup(group, start_date)` and `activeInPayrollGroup(group, end_date)`. The Spec 07 contract doesn't change.
15. **Syncing entries.** `POST /payroll/runs/{id}/sync-entries` (`payroll.prepare`; DRAFT or COMPUTED only) adds eligible employees missing from the run and returns the run to DRAFT. It never removes an entry.
16. **Release notices.** Releasing sends no email. Employees see payslips in My Payslips.

## Consequences

- Employees, Identity and Settings each get a small change (items 2, 3 and 8). Spec 07's open item on the account link is closed by item 2.
- Entry inputs and computed results share `pay_entry_lines`. Compute must keep user-entered lines and regenerate only computed lines; a test covers this.
- Cut-off 2 waits on cut-off 1's release. This matches the usual order: cut-off 1 is paid on the 15th.
