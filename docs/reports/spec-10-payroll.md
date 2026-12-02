# Spec 10 — Payroll: report

- **Branch:** `spec/10-payroll`, from `origin/main` (ADR 034 item 1). `main` was merged in after Spec 09 (PR #11), in commit `7ebbe1b`. Pushed and merged with the owner's approval.
- **Plan:** `docs/superpowers/plans/2026-12-02-spec-10-payroll.md` (16 tasks). The lead built it task by task, without subagents, as the owner asked.
- **Decisions:** ADR 034, items 1–16, from the grilling. The owner accepted every recommended answer.
- **Date:** 2026-12-03

## 1. Acceptance criteria

| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | All payroll fixtures pass, including the monotonicity check from ₱0 to ₱500,000 per cut-off in ₱50 steps | ✅ | `shared/fixtures/payroll/` (PAY-P1, P2, P2T, P3, TAX, S1, S2, M1, LOAN, NEG) run through `backend/tests/Fixtures/PayrollFixtureRunner.php`. `PayCalculatorTest`: "never lets tax fall as gross rises, from ₱0 to ₱500,000 per cut-off in ₱50 steps", for every seeded rule set. |
| 2 | A rule set that skips the 32 % band, or whose bases don't chain, is rejected (`RULESET_NON_MONOTONIC`) | ✅ | `RuleSetValidatorTest` and `RuleSetsApiTest` "rejects a definition that skips the 32% band or whose bases do not chain (acceptance 2)". The bracket editor runs the same check live. |
| 3 | Full workflow e2e; the officer can't approve | ✅ | `frontend/e2e/payroll.spec.js`, in all 9 projects. The officer creates the run, edits hours in the entry drawer, computes and submits. The approver approves, releases and prints the payslips. The employee opens the payslip in My Payslips. The officer's approve gets 403 `FORBIDDEN`. A Super Admin who prepared the run gets 403 `PAYRUN_SOD_VIOLATION`. Pest: `RunsPart2Test` covers SoD for the creator, the submitter and the editors. `RunsPart1Test` "refuses to let anyone edit their own pay entry". |
| 4 | Editing after compute returns the run to DRAFT; a released run refuses every mutation (409) | ✅ | "computes, keeps entered lines, and goes back to DRAFT on an edit (acceptance 4)"; "refuses every mutation on a released run with 409 (acceptance 4)". e2e: after the hours are saved, the run shows Draft. On the released run, PATCH and compute get 409 `PAYRUN_INVALID_STATE`. |
| 5 | Release is idempotent; a retry posts the loan ledger once | ✅ | "is idempotent: a retry with the same key replays and posts the ledger once (acceptance 5)". The schema test checks the unique key `uq_pay_loan_ledger_loan_id_entry_id`. |
| 6 | An employee fetches only their own payslips (another ID → 404) | ✅ | `PayslipsApiTest` "lets an employee see only their own payslips; another ID is 404 (acceptance 6, AC-03)" and "lists nothing for an account with no linked employee, and only released payslips". |
| 7 | Loan balances decrement only on release and close at 0 | ✅ | `RunsPart2Test` "posts the ledger and payslips on release; loans decrement and close at 0, savings grow (acceptance 7)". `LoanScheduleTest`. |
| 8 | Preview matches the stored compute for 500 random inputs | ✅ | `PreviewPropertyTest` "matches the stored compute result for 500 seeded random inputs (acceptance 8)". The seed list is fixed, and a failure prints its seed (ADR 034 item 11). |
| 9 | Run and rule set changes are audited; amounts never reach application logs | ✅ | The run tests check the `aud_logs` rows for created, reopened, entry updated, submitted, approved, rejected (with reason) and released. The rule set tests check cloned, updated, activated and retired. `LogScrubTest` "keeps payroll amounts out of application logs, through the workflow and its errors (acceptance 9)". |
| 10 | Authorization matrix extended; axe clean; run grid keyboard-navigable | ✅ | `AuthorizationMatrixTest` covers every permission route, so it includes every payroll route, for every role. The e2e baseline (axe WCAG 2.0–2.2 A/AA, 44 px targets, no sideways scroll) passes on every payroll page in all 9 projects. The grid uses a roving tab stop with arrows, Home and End (`shared.test.js`, `pages.test.js`). |

## 2. Controls

| Control | Status | Evidence |
|---|---|---|
| AC-01 Function level | ✅ | `payroll.prepare`, `payroll.approve` and `payroll.rules.manage` are checked on the server for every route. The matrix test covers them all. |
| AC-03 Object level | ✅ | Payslips are scoped to the caller's linked employee. Any other ID gets 404. |
| AC-05 SoD | ✅ | `SegregationOfDuties` (ADR 034 item 5) runs under the run's row lock. The approver and the releaser must differ from the creator, the submitter and every editor. Nobody may edit their own entry. |
| AUTH-07 Step-up | ✅ | Approve, reject, release and rule set activation need re-authentication. |
| Idempotency | ✅ | Approve and release take an `Idempotency-Key`. The ledger has a unique key per loan and entry. |
| LOG-01/03 Audit | ✅ | Every run state change, entry edit (with the reason for rate changes), rule set change, period generation and loan change is audited inside its transaction. |
| LOG-04 No PII or amounts in logs | ✅ | `LogScrubTest`. Request bodies are never logged (02 §6, unchanged). |
| Immutability | ✅ | `pay_loan_ledger` is append-only. `pay_payslips` is write-once (`SchemaLinter::WRITE_ONCE_TABLES`). The business tables get no DELETE grant. |

## 3. Test and analysis output (summarised)

On commit `6b61e34`, locally, unless the line says GitHub CI:

- **PHP:** the changed Pest files passed locally with `RATE_LIMIT_API_PER_MINUTE=120`, as CI sets it. The full `ci-php` run (Pint, PHPStan level 8, Deptrac, Pest with coverage) ran on GitHub CI for the pull request. During the wrap-up, another session switched the shared checkout to Spec 11, so a local run would have tested Spec 11's files.
- **JS (`make ci-js`):** ESLint, Prettier, `tsc`, Vitest 1,042 tests in 65 files, build; initial JS 24.3 KB gzipped (budget 150 KB).
- **OpenAPI:** Spectral and `api:drift`, on GitHub CI.
- **Migrations and security:** `ci-migrations` and `ci-security`, on GitHub CI. Gitleaks also ran on every commit through the pre-commit hook.
- **Playwright:** `payroll.spec.js` (3 tests) passed in all 9 projects. The first runs found real faults, all fixed:
  - **Period lost.** The New run dialog dropped the chosen period when the Year field lost focus. A stale reply could also overwrite a newer one. The list now reloads only when the group or year changes, and drops stale replies.
  - **Sideways scroll.** The grid's visually hidden "Open" labels made the page scroll sideways at 320 px. The grid wrapper now contains them.
  - **Small links.** The links in the list tables were smaller than 44 px. The rows now link as a whole (`row-href`).
  - **Focus lost.** Saving an entry redrew the grid and lost focus. Focus now returns to the entry's row.
  - **Firefox crash.** Firefox crashed under axe on the breakdown and sandbox regions, which were named by `aria-labelledby`. This is the known Spec 08 issue. They now use `aria-label`, and the guard test lists both files.
  - **Drawer styles.** The drawer's styles lived in `admin.css`, which payroll pages don't load. They moved to `components.css`.
- **Full matrix (`make e2e`), on commit `6b61e34`:** 577 passed, 27 skipped and 9 failed, in 36 minutes. All 9 failures were the same test, `identity.spec.js`: the user form now also has a hidden "Reason for the link" field (ADR 034 item 2), so `getByLabel('Reason')` matched two fields. The test now targets the role-change reason field (commit `4eaed01`) and passed in all 9 projects on a rerun. The shared checkout switched to Spec 11 partway through the run. That branch builds on this one and adds only to it, and the frontend had been built before the switch.

## 4. Reviews

### Security review

**Summary:** low residual risk, with no new findings.
- Pay is computed on the server only, and the preview saves nothing.
- Every state change runs in one transaction under row locks.
- SoD and object-level checks are enforced on the server.

| # | Severity | Category | Location | Issue | Fix |
|---|---|---|---|---|---|
| 1 | 🟢 Low (accepted) | Authorization | Identity user accounts | A `users.manage` holder can create an account linked to an employee and receives its one-time password, so they could read that employee's payslips. | Accepted in ADR 034 item 2. A user can't link their own account, a link change needs a reason, and every change is audited. |
| 2 | ℹ️ Info | Housekeeping | `pay_payslips`, `pay_entries` | Pay records have no retention schedule yet. | Spec 12's retention rules and Spec 13's data lifecycle. |

**Handled well:**
- **Payslips:** another employee's payslip returns 404, so the endpoint doesn't reveal that it exists.
- **SoD:** checked under `lockForUpdate` on the run, so two approvers can't race.
- **Release:** idempotent, with one ledger row per loan and entry enforced by the database.
- **Queries:** search escapes LIKE wildcards. Raw SQL is used only for aggregates, with bound values.
- **Requests:** FormRequests refuse unknown fields (mass assignment).
- **Templates:** no `innerHTML` in the payroll frontend; everything goes through the `html` template.

### Database review

**Summary:** sound. The eight `pay_` tables follow 01b §6.6, and no findings needed a change.
- **Unique keys:** `uq_pay_runs_period_id` (one regular run per period), `uq_pay_entries_run_id_employee_ulid`, `uq_pay_loan_ledger_loan_id_entry_id` and `uq_pay_payslips_entry_id`.
- **Indexes:** payslips by employee and date for My Payslips and YTD.
- **Foreign keys:** every foreign key is indexed, and an entry's lines cascade with the entry.
- **CHECKs:** they cover statuses, amounts and hours. A negative net stays a domain error (`NET_NEGATIVE`), not a schema rule.
- **Grants:** the ledger is append-only, and payslips are write-once.

### Accessibility review

**Summary:** no known failures.
- axe, the 44 px target check and the no-sideways-scroll check pass on every payroll page in 9 projects. The pages are runs, the run grid, the entry drawer, payslips and batch print, My Payslips, rule sets, a rule set's page with its sandbox, and loans.
- The run grid uses a roving tab stop (arrows, Home and End). Below tablet width its rows become cards.
- The drawer's live preview reports its status in a `role="status"` region.
- Focus returns to the edited entry after a save.
- Dialogs keep focus inside and return it on close.

Still to do: a manual screen-reader pass (VoiceOver and NVDA), as in Specs 07–09.

## 5. STRIDE: new surface

| Threat | Mitigation |
|---|---|
| Spoofing an approver | Re-authentication on approve, reject, release and activation; MFA for the payroll roles. |
| Tampering with pay | The server computes pay from the run's rule set. A released run is locked (409). The ledger is append-only and payslips are write-once. |
| Repudiation | Every run, entry, rule set and loan change is audited. Reasons are required for rejections, rate changes, loan changes and rule set overrides. |
| Information disclosure | Payslips are scoped to the owner (404). Amounts stay out of logs. Pay pages need payroll permissions. |
| Denial of service | API rate limit. Preview inputs have bounds. |
| Elevation of privilege | SoD between preparer, editors and approver. Nobody may edit their own entry or link their own account. |

## 6. Known limitations

- Payslips print from the browser only. There is no server-side PDF (ADR 034 item 10).
- Release sends no email (ADR 034 item 16).
- Savings deposits have no withdrawals (ADR 034 item 7).
- The residual risk in security finding 1 (ADR 034 item 2).
- There has been no manual screen-reader pass.
- **e2e data:** the e2e creates employees who stay active. A later project's run may include earlier projects' employees, so assertions target only the project's own employee. Each project uses its own month of `E2E_PAYROLL_YEAR` (default 2024), so a rerun on the same database needs `make fresh` or another year.

## 7. Deviations from the plan or the specs

- `PreviewPropertyTest` and the signed-out sweep in `AuthorizationMatrixTest` raise the API rate limit in their own config. Their request volume is a test artefact, and CI keeps 120 a minute for everything else.
- The `<app-drawer>` styles moved from `admin.css` to `components.css`, because the drawer is now shared.
- The breakdown and sandbox regions use `aria-label`, not `aria-labelledby`, because of the Firefox crash (see section 3).

## 8. What later specs need

- **Spec 11 (reporting):**
  - `PayrollReader` covers runs, entries, lines, payslips, YTD and remittance aggregates.
  - `PayRunSubmitted`, `PayRunApproved` and `PayRunReleased` are emitted after commit.
- **Spec 12 (privacy):** retention and DSAR export for pay records. Data inventory entries are in `docs/privacy/data-inventory.md`.
- **Spec 14:** load tests for compute on large runs.
