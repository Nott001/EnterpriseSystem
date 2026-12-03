# Payroll module

- **Owns:** Rule sets, periods, pay runs, entries, loans, payslips.
- **Tables:** `pay_`
- **Built in spec:** 10
- **Published contracts:** `PayrollReader` (runs, entries, lines, payslips, YTD, remittance aggregates); events `PayRunSubmitted`, `PayRunApproved`, `PayRunReleased` (after commit)
- **Permissions:** `payroll.prepare`, `payroll.approve`, `payroll.rules.manage`; an employee reads their own payslips through the account's employee link
- **Decisions:** ADR 034. Report: `docs/reports/spec-10-payroll.md`
- **Privacy (Spec 12):** `Privacy/` holds the `PersonalDataProvider` (the subject's entries, lines and payslips
  only) and the `Anonymizer`, which replaces name snapshots with `ANONYMIZED-{hash8}` after retention while keeping
  amounts. Retention handler `payroll.records` runs 3650 days after 31 December of the pay year. Payroll remains a
  consumer of Employees' snapshot data; it never joins across modules.

## Layout

- `Domain/`: `PayCalculator` and the contribution strategies, `RuleSetValidator`, the run state machine and `SegregationOfDuties`, `PeriodGenerator`, `LoanSchedule`. Pure PHP, no I/O.
- `Application/`: one service per use case (rule sets, periods, runs, workflow, preview, loans, payslips). Each call is one transaction, with audit rows inside it and events after commit.
- `Infrastructure/`: records, `DatabasePayrollReader`, the `payroll` settings group.
- `Http/`: thin controllers and `StrictFormRequest`s; `If-Match` on rule sets and entries, `Idempotency-Key` on approve and release.

## Rules worth knowing

- Entry inputs (loan, savings, other deductions, adjustments) are user-entered `pay_entry_lines`. Compute regenerates only the `earning`, `contribution` and `tax` lines (ADR 034 item 4).
- Any edit after compute returns the run to DRAFT. A released run refuses every change with 409.
- Cut-off 2 can't be computed while the month's cut-off 1 run is unreleased (`PRIOR_CUTOFF_NOT_RELEASED`).
- The shared fixtures in `/shared/fixtures/payroll/` run in Pest only; there is no JS calculator. The UI previews through `POST /payroll/preview`.

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
