# Spec 10 — Payroll Implementation Plan

> Claude builds this sequentially, without subagents (the owner's preference since Spec 07). The build starts only after the owner approves this plan.

**Goal:** a Payroll Officer creates a pay run for a period, edits hours and deductions, computes, and submits. A different Payroll Approver approves and releases it. Release locks the run, posts the loan and savings ledger, and publishes payslips, which employees see in My Payslips. All payroll math runs on the server: a pure `PayCalculator` with versioned, effective-dated rule sets, checked by the shared fixtures.

**Spec:** `project-prompt-specs/10-payroll.md`, read with:

- 00, 01, 01b (§6.6 wins on columns), 02 and 03 (AC-03/04/05, AUTH-07, LOG-03, DATA-03, CRY-03);
- the Provides of Specs 05–07;
- **ADR 034**, which wins over this plan's summaries.

**Branch:** `spec/10-payroll`, from `origin/main` (ADR 034 item 1).

## Architecture

### Payroll module (`pay_`)

**Domain** (pure PHP, no I/O):

- **`Engine\PayCalculator`:** takes `PayInputs`, `RuleSet` and `PriorCutoffContext`, and returns `PayResult` (lines, totals, warnings, a blocking error).
- **Contribution strategies:** one small class per method, chosen by a `method` → class map:
  - `PercentCap`, `BracketTable` and `MscStep` (SSS);
  - `PercentClamp` and `PremiumShare` (PhilHealth);
  - `Flat` and `TieredCap` (Pag-IBIG).
- **Tax and splitting:**
  - `TaxTable`: annual brackets with the per-period split.
  - `ContributionSplitter`: the `period` and `monthly_projected` modes, the cut-off 1 / cut-off 2 true-up and the ×2 fallback.
- **Rule sets:**
  - `RuleSet`: a value object parsed from the definition JSON.
  - `RuleSetValidator`: shape, ranges, ascending and contiguous brackets, an open last bracket and chained bases (`RULESET_INVALID_BRACKETS`, `RULESET_NON_MONOTONIC`).
- **Runs:**
  - `RunStatus`, a state machine for DRAFT → COMPUTED → SUBMITTED → APPROVED → RELEASED (with reject and edit going back to DRAFT).
  - `SegregationOfDuties` (ADR 034 item 5).
- **Periods and numbering:**
  - `PeriodGenerator`: semi-monthly and monthly periods, with the weekend pay-date rule.
  - `PayslipNumber`: `PS-{period_code}-{employee_no}`.
- **Loans:** `LoanSchedule`, which works out the deduction (`min(amortization, balance)`) and keeps savings deposits growing.

**Application** (one service per use case, one transaction per call, audit records in the transaction, events after commit):

- Rule sets: `CreateRuleSetDraft` (new or clone), `UpdateRuleSetDraft`, `ActivateRuleSet` (with re-auth), and `RuleSetPicker` (ADR 034 item 12).
- Periods and runs: `GeneratePeriods`, `CreateRun`, `SyncEntries`, `UpdateEntryInputs`, `ComputeRun`.
- Workflow: `SubmitRun`, `ApproveRun`, `RejectRun`, `ReleaseRun`.
- Previews and loans: `PreviewPay` (stateless) and `ManageLoans`.
- Payslips: `PayslipQuery`, which returns YTD and enforces the owner check.

**Infrastructure and HTTP:**

- Infrastructure: Eloquent records, `DatabasePayrollReader`, and the `payroll` settings group.
- HTTP: thin controllers, strict FormRequests (unknown fields → 422), `If-Match` on rule sets and entries, and `Idempotency-Key` on approve and release.

**Contracts:**

- `PayrollReader`: runs, entries, lines, payslips, YTD and remittance aggregates.
- Events: `PayRunSubmitted`, `PayRunApproved` and `PayRunReleased`.

### Changes in other modules

- **Employees** (ADR 034 item 3): `payroll_group` accepts `MONTHLY`, in the backend rules and the employee form.
- **Identity** (ADR 034 item 2):
  - Linking your own account to an employee is refused with `USER_SELF_MODIFICATION`.
  - Changing an account's employee link needs a reason.
- **Settings:** add `payroll` to `CoreSettings::GROUPS`; the definitions live in the Payroll provider (ADR 034 item 8).

### Shared fixtures and frontend

- **Fixtures:** `/shared/fixtures/payroll/*.json` for PAY-P1, P2, P2T, P3, TAX, S1, S2, M1, LOAN and NEG. They run in Pest only; payroll has no JS calculator (01 §7).
- **Frontend `payroll` module:**
  - **Runs list.**
  - **Run detail:**
    - an editable grid with roving-tabindex arrow-key navigation and a totals footer;
    - search;
    - status and warning badges;
    - below tablet width, rows become cards.
  - **Entry drawer:**
    - every input, the loan, other-deduction and adjustment lines, and the breakdown;
    - a debounced 300 ms live preview that saves nothing.
  - **Action bar by state and permission:** Compute all, Sync employees, Submit, Approve, Reject, Release, Print payslips.
  - **Payslip view:** print CSS for A4 and half-A4, with a "Confidential" mark.
  - **Rule sets:** list, rendered view, clone, a draft form with a bracket editor and a live monotonicity check, activation, and the calculator sandbox.
  - **Loans and savings:** list, form and ledger history.
  - **My Payslips** at `/me/payslips`.
  - A "Payroll" Settings tab, and nav entries registered through `navRegistry`.

## Tasks

1. **Schema.**
   - Eight migrations exactly per 01b §6.6, with keys, CHECKs and indexes.
   - Grants: `pay_loan_ledger` is append-only, and the business tables get no DELETE.
   - Schema-lint and 01b match tests; a `migrate:fresh` → rollback → migrate round trip.
2. **Engine, test-first.**
   - Write the fixture JSON first, then the strategies, the tax table, the splitter and `PayCalculator` until every fixture passes.
   - Tax is monotonic from ₱0 to ₱500,000 per cut-off in ₱50 steps, for every seeded rule set.
   - NET_NEGATIVE.
3. **Rule set validation and seeds.**
   - `RuleSetValidator`, with tests for a skipped 32 % band, bases that don't chain, and out-of-range rates.
   - An idempotent reference seeder for `LEGACY_2019`, `LEGACY_2019_TABLE`, `PH_2025` and `PH_2025_MONTHLY`.
4. **Changes in other modules.**
   - Employees accept the `MONTHLY` group.
   - The Identity link rule and its reason.
   - The `payroll` settings group.
   - Tests for each.
5. **Rule set API:** list and view (Auditor can read), new or clone, PATCH drafts only (`RULESET_NOT_EDITABLE`), and activate with re-auth (retires the previous version of the code). Audited.
6. **Periods:** generation by year and group (idempotent), the weekend rule, and listing.
7. **Runs, part 1:**
   - Create a run: `PAYRUN_EXISTS_FOR_PERIOD`; the rule set picker with an override reason; entries for everyone employed at any point in the period, with snapshots; prefilled loan, savings and default-hours lines.
   - Sync entries.
   - Entry PATCH with `If-Match`: inputs and user lines only, an `edited_by` update, the run back to DRAFT, and a refusal to edit your own entry.
   - Compute, all entries or chosen ones: computed lines regenerated and user lines kept, warnings and errors stored, the cut-off 2 prior context and `PRIOR_CUTOFF_NOT_RELEASED`.
8. **Runs, part 2:**
   - Submit (`PAYRUN_HAS_ERRORS`).
   - Approve and reject, with re-auth, the SoD check and a reason on reject.
   - Release, with re-auth, `Idempotency-Key` and SoD:
     - lock the run;
     - post the ledger once, with the unique-key test and a retry test;
     - decrement loan balances and close a loan at 0;
     - grow savings balances;
     - publish payslips;
     - emit events.
   - Every mutation on a released run gets 409, and every state change is audited.
9. **Preview and the property test.** `POST /payroll/preview` (for `payroll.prepare` or `payroll.rules.manage`) matches the stored compute result for 500 seeded random inputs.
10. **Loans API:** create, list, view and PATCH under the ADR 034 item 9 rules; `LOAN_AMOUNT_EXCEEDS_BALANCE`; the ledger history.
11. **Payslips:**
    - Payslip view with YTD for staff permissions and for the owner (BOLA: another employee's ID gets 404).
    - `/me/payslips` lists released payslips only, and returns nothing without a linked employee.
12. **PayrollReader, events, OpenAPI.**
    - Contract tests for Spec 11.
    - Every new route in OpenAPI, with the drift check green.
    - The authorization matrix extended to every route.
    - A log scrub test: payroll amounts never reach application logs.
13. **Frontend, rule sets and loans:** pages and components with Vitest unit tests; the calculator sandbox uses the preview endpoint.
14. **Frontend, payroll runs:** runs list, run detail grid (keyboard), entry drawer with live preview, action bar, payslip view and print, My Payslips, the Settings tab, and the employee form's `MONTHLY` option. Responsive from 320 px.
15. **E2E (Playwright):**
    - The full workflow: the officer creates a run, edits hours, computes and submits; the approver approves and releases; the employee sees the payslip.
    - The officer can't approve (403 / `PAYRUN_SOD_VIOLATION`).
    - Edit after compute returns the run to DRAFT; a released run refuses changes.
    - axe on every new page, in all 9 projects (phone, tablet, desktop).
16. **Reviews and wrap-up:** security, database and accessibility reviews, then the report (with a STRIDE table), progress, changelog, the Payroll README, the data inventory entries for pay data, and Obsidian notes.

## Error codes

From the spec:

- `PAYRUN_EXISTS_FOR_PERIOD`, `PAYRUN_INVALID_STATE`, `PAYRUN_SOD_VIOLATION`, `PAYRUN_HAS_ERRORS`, `NET_NEGATIVE`
- `RULESET_NOT_EDITABLE`, `RULESET_INVALID_BRACKETS`, `RULESET_NON_MONOTONIC`, `NO_RULESET_EFFECTIVE`
- `LOAN_AMOUNT_EXCEEDS_BALANCE`

From ADR 034 item 6: `PRIOR_CUTOFF_NOT_RELEASED`.

## Test users

E2E creates a Payroll Officer, a Payroll Approver and an Employee account through the API with the Super Admin session. Each onboards once: forced password change, plus MFA enrollment for the payroll roles. The Employee account is linked to a demo employee in the `SEMI_MONTHLY` group, and the officer is not the linked employee.

## Risks

- **Merge with Spec 09:** shared files (OpenAPI, the authorization matrix, `CoreSettings::GROUPS`, the nav, the docs). These are resolved when `main` is merged in.
- **Entry inputs and results in one table:** compute must never delete user-entered lines. A dedicated test covers this.
