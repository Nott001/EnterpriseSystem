# 10 — Payroll (Rule Sets, Pay Runs, Payslips, Loans)

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 07 |
| **Modules touched** | Payroll (new), Employees (reads; `MONTHLY` payroll group), Identity (account link rules), Settings (Payroll tab), Audit, frontend |
| **Controls** | AC-03/04/05, AUTH-07, LOG-03, DATA-03, CRY-03 |

## 1. Goal

Compute semi-monthly (or monthly) payroll **exactly** with versioned,
effective-dated statutory **rule sets**, run it through a
**prepare → approve → release** workflow with segregation of duties, track
**loans and savings**, and publish **payslips**, including employee
self-service. Payroll math exists **only on the server**. The UI previews it
through an endpoint.

## 2. Calculation engine

Notation: centavos, ppm, hours×100, `R(n, d) = divRoundHalfUp(n, d)`.
Implemented as the pure domain service `Payroll\Domain\Engine\PayCalculator`,
which takes `PayInputs` + `RuleSet` + `PriorCutoffContext` and returns
`PayResult` (earning lines, contribution lines, tax, deduction lines, totals).

### 2.1 Earnings (every rule set)

```
basic_income      = R(basic_rate_centavos      × basic_hours_x100,      100)
honorarium_income = R(honorarium_rate_centavos × honorarium_hours_x100, 100)
other_income      = R(other_rate_centavos      × other_hours_x100,      100)
adjustments       = Σ signed earning adjustments (with notes)
gross             = basic_income + honorarium_income + other_income + adjustments   (must be ≥ 0)
```

### 2.2 Rule set format (stored as validated JSON, versioned, effective-dated)

```json
{
  "code": "PH_2025", "name": "Philippines 2025 rates", "effective_from": "2025-01-01",
  "periods_per_year": 24,
  "contribution_basis_mode": "monthly_projected",   // "period" | "monthly_projected"
  "sss":        { "method": "msc_step", "basis": "gross", "msc_min": 500000, "msc_max": 3500000,
                  "step": 50000, "ee_rate_ppm": 50000 },
  "philhealth": { "method": "premium_share", "basis": "basic", "rate_ppm": 50000,
                  "salary_floor": 1000000, "salary_ceiling": 10000000, "employee_share_ppm": 500000 },
  "pagibig":    { "method": "tiered_cap", "basis": "gross", "low_threshold": 150000,
                  "low_rate_ppm": 10000, "rate_ppm": 20000, "cap": 20000 },
  "tax":        { "taxable_basis": "gross_less_contributions", "table": [ /* brackets */ ] }
}
```

Supported methods (each a small strategy class, so a new method doesn't touch
the others):

| Contribution | Method | Formula (on basis `B`) |
|---|---|---|
| SSS | `percent_cap` | `min(R(B × rate_ppm, 1e6), cap)`; optional `zero_below` threshold |
| SSS | `bracket_table` | lookup `{from, to, ee}` rows (legacy 2019 table in Appendix A) |
| SSS | `msc_step` | `MSC = msc_min` if `B < msc_min + step/2`; `msc_max` if `B ≥ msc_max − step/2`; else `msc_min + (floor((B − (msc_min + step/2)) / step) + 1) × step`. `EE = R(MSC × ee_rate_ppm, 1e6)` |
| PhilHealth | `percent_clamp` | `clamp(R(B × rate_ppm, 1e6), min, max)` |
| PhilHealth | `premium_share` | `premium = R(clamp(B, floor, ceiling) × rate_ppm, 1e6)`; `EE = R(premium × employee_share_ppm, 1e6)` |
| Pag-IBIG | `flat` | `amount` |
| Pag-IBIG | `tiered_cap` | `rate = B ≤ low_threshold ? low_rate_ppm : rate_ppm`; `min(R(B × rate, 1e6), cap)` |

**Tax table** (annual, centavos). Each bracket is
`{ "over": lower, "up_to": upper|null, "base": fixed, "rate_ppm": r }`.

```
taxable_period = gross                                (taxable_basis = "gross")
               = gross − (sss + philhealth + pagibig) (taxable_basis = "gross_less_contributions")
annual     = taxable_period × periods_per_year
tax_annual = base + R((annual − over) × rate_ppm, 1e6)   for the bracket where over < annual ≤ up_to
tax_period = R(tax_annual, periods_per_year)            (0 if annual ≤ first threshold)
```

Validation when saving a rule set: brackets ascending and contiguous, the last
bracket open-ended, each bracket's `base` equal to the previous bracket's tax at
its upper bound (prevents the legacy "missing bracket" bug: tax must never
decrease as income rises), rates 0–1,000,000 ppm.

### 2.3 Contribution basis and semi-monthly split

- `contribution_basis_mode = "period"`: contributions are computed on this
  period's basis amount and deducted in full each period (the legacy behavior).
- `contribution_basis_mode = "monthly_projected"` with `periods_per_year = 24`:
  - **Cut-off 1 (1st–15th):** `monthly_basis = basis₁ × 2`; deduct
    `R(monthly_contribution, 2)`.
  - **Cut-off 2 (16th–end):** `monthly_basis = basis₁ + basis₂` (actual month);
    deduct `monthly_contribution − amount_deducted_in_cutoff_1` (true-up). If
    there is no cut-off 1 entry for that employee and month,
    `monthly_basis = basis₂ × 2` and deduct `R(monthly_contribution, 2)`.
  - `periods_per_year = 12`: `monthly_basis = basis`, deduct in full.

### 2.4 Deductions and net

```
contributions_total = sss + philhealth + pagibig + tax
loan_deductions     = Σ min(amortization, remaining_balance) per active loan (editable down to 0 per period, with reason)
savings_deposits    = Σ savings deposits (a `pay_loans` row of type savings_deposit; amortization = deposit per cut-off)
other_deductions    = Σ itemized other deductions (codes OTHER_1–OTHER_4, labels from settings)
total_deductions    = contributions_total + loan_deductions + savings_deposits + other_deductions
net_pay             = gross − total_deductions                 (net_pay < 0 → blocking error NET_NEGATIVE)
```

### 2.5 Seeded rule sets

| Code | Purpose | Definition |
|---|---|---|
| `LEGACY_2019` | **Same calculations as the legacy app** (with the missing 32% bracket restored) | `periods_per_year` 24, basis mode `period`; SSS `percent_cap` 36300 ppm cap 58130, basis gross; PhilHealth `percent_clamp` 13750 ppm, min 13750, max 55000, basis gross; Pag-IBIG `flat` 10000; tax basis `gross`, **TRAIN 2018 table** |
| `LEGACY_2019_TABLE` | Legacy variant using the official 2019 SSS table | as above, but SSS `bracket_table` (Appendix A) |
| `PH_2025` | Current-style rates (**confirm with an accountant before production use**) | 24 periods, `monthly_projected`; SSS `msc_step` (5,000–35,000 MSC, 5% EE, basis gross); PhilHealth `premium_share` 5%, floor 10,000, ceiling 100,000, EE 50%, basis basic; Pag-IBIG `tiered_cap` (1% ≤ ₱1,500, else 2%, cap ₱200), basis gross; tax basis `gross_less_contributions`, **TRAIN 2023 table** |
| `PH_2025_MONTHLY` | `PH_2025` for the `MONTHLY` payroll group | as `PH_2025`, with `periods_per_year` 12 |

All four are seeded **active**: the two legacy sets effective 2019-01-01, the two
`PH_2025` sets effective 2025-01-01.

**TRAIN 2018 table** (annual ₱):

| Over | Up to | Base | Rate |
|---|---|---|---|
| 0 | 250,000 | 0 | 0% |
| 250,000 | 400,000 | 0 | 20% |
| 400,000 | 800,000 | 30,000 | 25% |
| 800,000 | 2,000,000 | 130,000 | 30% |
| 2,000,000 | 8,000,000 | 490,000 | 32% |
| 8,000,000 | — | 2,410,000 | 35% |

**TRAIN 2023 table** (annual ₱):

| Over | Up to | Base | Rate |
|---|---|---|---|
| 0 | 250,000 | 0 | 0% |
| 250,000 | 400,000 | 0 | 15% |
| 400,000 | 800,000 | 22,500 | 20% |
| 800,000 | 2,000,000 | 102,500 | 25% |
| 2,000,000 | 8,000,000 | 402,500 | 30% |
| 8,000,000 | — | 2,202,500 | 35% |

(Store all amounts in centavos.)

### 2.6 Required fixtures (`/shared/fixtures/payroll/*.json`; server-side Pest)

| ID | Rule set | Input | Expected |
|---|---|---|---|
| PAY-P1 | LEGACY_2019 | basic 50000 × 8000; hon 30000 × 1000; other 20000 × 500; loans: SSS loan 100000, salary loan 50000 | gross **4,400,000**; PhilHealth 55,000; SSS 58,130; Pag-IBIG 10,000; tax **861,667**; contributions 984,797; loans 150,000; deductions **1,134,797**; net **3,265,203** |
| PAY-P2 | LEGACY_2019 | basic 10000 × 8000 | gross 800,000; PhilHealth 13,750 (floor); SSS 29,040; Pag-IBIG 10,000; tax 0; deductions 52,790; net **747,210** |
| PAY-P2T | LEGACY_2019_TABLE | same as P2 | SSS 29,070; deductions 52,820; net 747,180 |
| PAY-P3 | LEGACY_2019 | gross 10,000,000 (basic only) | tax **2,575,000** (32% bracket); deductions 2,698,130; net **7,301,870** |
| PAY-TAX | LEGACY_2019 | gross 1,000,000 / 2,000,000 / 8,333,333 / 8,333,400 | tax 0 / 208,333 / 2,041,667 / 2,041,688 (monotonic) |
| PAY-S1 | PH_2025 | 15,000.00 basic in cut-off 1 and again in cut-off 2 of the same month | each cut-off: SSS 75,000; PhilHealth 37,500; Pag-IBIG 10,000; taxable 1,377,500; tax **50,375**; net **1,327,125** |
| PAY-S2 | PH_2025 | cut-off 1 gross 1,500,000; cut-off 2 gross 2,000,000 (overtime month) | cut-off 1: SSS 75,000, PhilHealth 37,500, Pag-IBIG 10,000. Cut-off 2: monthly basis 3,500,000 → SSS MSC 3,500,000 → 175,000 − 75,000 = **100,000**; PhilHealth premium 175,000 → EE 87,500 − 37,500 = **50,000**; Pag-IBIG 20,000 − 10,000 = **10,000** |
| PAY-M1 | PH_2025 with `periods_per_year` 12 | monthly 3,000,000 basic | SSS 150,000; PhilHealth 75,000; Pag-IBIG 20,000; tax **100,750**; net **2,654,250** |
| PAY-LOAN | any | loan balance 150,000, amortization 100,000; two released runs | deducts 100,000 then 50,000; balance 0; loan auto-closes |
| PAY-NEG | any | gross 100,000; other deduction 200,000 | error `NET_NEGATIVE` |

## 3. Pay periods and runs

- **Payroll groups:** `SEMI_MONTHLY` and `MONTHLY` (the employee's
  `payroll_group`).
- **Periods:** generated per payroll group. Semi-monthly: 1st–15th (code
  `2026-11-A`, pay date the 15th) and 16th–end (`2026-11-B`, pay date the last
  day). Monthly: the whole month (code `2026-11`, `cutoff_index` 1, pay date the
  last day). A pay date on a weekend moves to the previous business day unless
  the setting `payroll.weekend_pay_date` is `keep`. Holidays are out of scope.
- **Run lifecycle:** at most one regular run per period (a period belongs to
  one payroll group).

```
DRAFT ──compute──▶ COMPUTED ──submit──▶ SUBMITTED ──approve──▶ APPROVED ──release──▶ RELEASED (locked)
  ▲                    │                    │
  └──── any input edit ┘◀───── reject (reason) ┘
```

- **Rule set choice.** A new run's default is the active rule set with the
  latest `effective_from` on or before the period's end date whose
  `periods_per_year` matches the group (24 semi-monthly, 12 monthly); on a tie
  the latest `activated_at` wins; no match → `NO_RULESET_EFFECTIVE`. An
  override (with a reason, e.g. to keep `LEGACY_2019`) must also match
  `periods_per_year`. A run keeps the rule set it was created with.
- **Create run** (`payroll.prepare`): picks the period and rule set, and
  generates one entry for everyone in the group employed at any point in the
  period (active on the start date or on the end date), with inputs prefilled
  from employee pay defaults and active loans/savings. A paused loan, or one
  whose start period comes after the run's period, is not deducted.
- **Sync entries** (`payroll.prepare`; DRAFT or COMPUTED only) adds eligible
  employees missing from the run and returns it to DRAFT. It never removes an
  entry.
- **Edit entry inputs** in DRAFT/COMPUTED only. Edits set the entry (and run)
  back to DRAFT. Inputs beyond hours and rates are stored as user-entered
  `pay_entry_lines`: loan amounts for the period (`loan`, with a reason when
  changed), savings deposits (`savings`), itemized other deductions (`other`,
  `OTHER_1`–`OTHER_4`) and signed adjustments (`adjustment`, optionally
  referencing an original entry). A rate-change reason goes into the audit
  entry and the earning line's note.
- **Compute** runs the engine for all entries (or some) and regenerates only the
  `earning`, `contribution` and `tax` lines, keeping user-entered lines; stores
  warnings. Cut-off 2 can't be computed while the same month's cut-off 1 run
  exists unreleased (409 `PRIOR_CUTOFF_NOT_RELEASED`); the prior context comes
  only from the released cut-off 1 entry, and with no cut-off 1 run or entry the
  ×2 fallback of §2.3 applies.
- **Submit** (`payroll.prepare`): requires all entries computed and no blocking
  errors.
- **Segregation of duties** (`PAYRUN_SOD_VIOLATION`): the approver must differ
  from the run's creator, its submitter and everyone in any entry's
  `edited_by`; the same rule applies to whoever releases it. Nobody may edit
  their own pay entry (matched through their account's employee link).
  Approving a run that contains your own entry is allowed. Running payroll
  therefore needs two Accounting users, or a Super Admin as the second person.
- **Approve / Reject** (`payroll.approve` + re-auth; approve also needs an
  `Idempotency-Key`; reject needs a reason).
- **Release** (`payroll.approve` + re-auth + `Idempotency-Key`):
  - locks the run (immutable),
  - posts loan/savings ledger entries (loans close at 0; savings balances grow
    and never auto-close; withdrawals are out of scope),
  - publishes payslips,
  - emits `PayRunReleased`. No email is sent: employees see payslips in My
    Payslips.

  Corrections after release go only as **adjustment lines in a later run**,
  referencing the original entry.
- **Payslip numbering:** `PS-{period_code}-{employee_no}`.

## 4. Pages

1. **Payroll** (`/payroll`; `payroll.prepare` or `payroll.approve`)
   - **Runs list:** period, group, rule set, status, headcount, totals (gross,
     deductions, net), preparer, approver. Button: New run.
   - **Run detail** (`/payroll/runs/:id`):
     - Spreadsheet-like grid: one row per employee, inline-editable hours
       (basic, honorarium, other), computed columns (gross, SSS, PhilHealth,
       Pag-IBIG, tax, loans, other, net), status/warning badges, search
       (replaces the legacy "search employee" box), totals footer.
     - Cards or an in-container scroll on small screens (scroll layout, sticky
       first column and totals).
     - **Entry drawer:** all inputs (rates with change reason, loans this
       period, itemized other deductions with the four labels from settings,
       adjustments), the full breakdown, and a **live preview**
       (`POST /payroll/preview`, debounced 300 ms; nothing is saved until
       Save).
     - Action bar by state and permission: Compute all, Sync entries, Submit,
       Approve, Reject (reason), Release, Print payslips (batch,
       `/payroll/runs/:id/payslips`).
2. **Payslip view** (`/payroll/payslips/:id`): print-optimized (A4/half-A4 CSS)
   with company header, employee no./name/department/position, period and pay
   date, earnings (hours × rate), gross, contributions, tax, loans, other
   deductions, totals, net pay, YTD (gross, tax, contributions), rule set code,
   "Confidential" mark. **PDF** comes from browser print only; there is no
   server-side PDF.
3. **Rule sets** (`/payroll/rule-sets`; `payroll.rules.manage`): list,
   view (rendered tables), **clone** to draft (the next version of the same
   code, or a new code starting at version 1; "new draft" without a source needs
   a new code), edit draft (form for methods + bracket table editor with live
   monotonicity check), activate with `effective_from` (re-auth; activating a
   version retires the code's previously active version). A rule set used by a
   run is read-only. A **calculator sandbox** tries inputs against any rule set
   (uses the preview endpoint).
4. **Loans and savings** (`/payroll/loans`; `payroll.prepare`): per employee:
   type (SSS loan, Pag-IBIG loan, salary loan, faculty savings loan, other loan,
   savings deposit), principal or recurring amount, amortization per cut-off,
   start period, balance, ledger history, status (active/paused/closed). The
   principal can be edited until the first ledger posting; after that only the
   amortization and status change. The balance is never edited directly.
5. **Payroll settings** (a "Payroll" tab on the Settings page;
   `settings.manage`): `payroll.other_deduction_labels` (four labels, defaults
   "Other 1"–"Other 4", 1–40 characters each) and `payroll.weekend_pay_date`
   (`previous_business_day` default, or `keep`).
6. **My Payslips** (`/me/payslips`; `self.payslips`): the logged-in employee's
   **released** payslips only (AC-03), newest first, view and print. Shows
   nothing if the account has no linked employee; it trusts the account link,
   which only an administrator can change, with a reason (spec 07).

## 5. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `pay_rule_sets` | `id`, `ulid`, `code`, `version`, `name`, `definition` JSON, `status` (draft/active/retired), `effective_from`, `created_by`, `activated_by`, `activated_at`. Unique (`code`,`version`) |
| `pay_periods` | `id`, `ulid`, `payroll_group`, `code` (e.g. `2026-11-A`), `start_date`, `end_date`, `pay_date`, `cutoff_index` (1/2) |
| `pay_runs` | `id`, `ulid`, `period_id` UNIQUE, `payroll_group`, `rule_set_id`, `status`, `rule_set_override_reason`, totals (`gross_centavos`, `deductions_centavos`, `net_centavos`, `headcount`), `created_by`, `submitted_by/at`, `approved_by/at`, `rejected_reason`, `released_by/at`, `version` |
| `pay_entries` | `id`, `ulid`, `run_id`, `employee_id` (ULID ref), **snapshots** (`employee_no`, `name`, `department`, `position`), inputs (`basic_rate_centavos`, `basic_hours_x100`, `honorarium_rate_centavos`, `honorarium_hours_x100`, `other_rate_centavos`, `other_hours_x100`), results (`gross_centavos`, `sss_centavos`, `philhealth_centavos`, `pagibig_centavos`, `tax_centavos`, `loans_centavos`, `other_deductions_centavos`, `total_deductions_centavos`, `net_centavos`, `taxable_centavos`), `status` (draft/computed/error), `warnings` JSON, `edited_by` JSON (user IDs, for SoD), `version` |
| `pay_entry_lines` | `entry_id`, `kind` (earning/contribution/tax computed; loan/savings/other/adjustment user-entered), `code`, `label`, `quantity_x100` NULL, `rate_centavos` NULL, `amount_centavos`, `loan_id` NULL, `reference_entry_ulid` NULL, `note`, `sort` |
| `pay_loans` | `id`, `ulid`, `employee_id`, `type`, `principal_centavos`, `amortization_centavos`, `balance_centavos`, `start_period_id`, `status` |
| `pay_loan_ledger` | `loan_id`, `entry_id`, `amount_centavos`, `balance_after_centavos`, `posted_at` (written **only on release**; unique (`loan_id`,`entry_id`) for idempotency) |
| `pay_payslips` | `id`, `ulid`, `entry_id` UNIQUE, `payslip_no` UNIQUE, `employee_id`, `published_at` |

## 6. Endpoints

| Method | Path | Permission | Notes |
|---|---|---|---|
| POST | `/payroll/preview` | `payroll.prepare` or `payroll.rules.manage` | stateless: `{rule_set_id, inputs, prior_cutoff?}` → full breakdown |
| GET / POST | `/payroll/rule-sets` | `payroll.rules.manage` | POST = new draft or clone `{from_id}` |
| GET / PATCH | `/payroll/rule-sets/{id}` | `payroll.rules.manage` · `If-Match` · drafts only | |
| POST | `/payroll/rule-sets/{id}/activate` | `payroll.rules.manage` + re-auth | `{effective_from}` |
| GET / POST | `/payroll/periods` | `payroll.prepare` | POST generates the periods for a year/group |
| GET / POST | `/payroll/runs` | `payroll.prepare`/`payroll.approve` (GET); `payroll.prepare` (POST) | |
| GET | `/payroll/runs/{id}` | same | includes entries (paginated) and totals |
| GET / PATCH | `/payroll/runs/{id}/entries/{entryId}` | GET as above; PATCH `payroll.prepare` · `If-Match` | inputs only; not your own entry |
| POST | `/payroll/runs/{id}/sync-entries` | `payroll.prepare` | DRAFT or COMPUTED only |
| POST | `/payroll/runs/{id}/compute` | `payroll.prepare` | `{entry_ids?}` |
| POST | `/payroll/runs/{id}/submit` | `payroll.prepare` | |
| POST | `/payroll/runs/{id}/approve` · `/reject` | `payroll.approve` + re-auth · `Idempotency-Key` (approve) | reject needs `reason` |
| POST | `/payroll/runs/{id}/release` | `payroll.approve` + re-auth · `Idempotency-Key` | |
| GET | `/payroll/payslips/{id}` | `payroll.prepare`/`payroll.approve`/`reports.payroll`, or the **owner** via `self.payslips` | owner check (AC-03) |
| GET | `/me/payslips` | `self.payslips` | released only |
| GET / POST / PATCH | `/payroll/loans` (+`/{id}`) | `payroll.prepare` | |

**Domain error codes:** `PAYRUN_EXISTS_FOR_PERIOD`, `PAYRUN_INVALID_STATE`,
`PAYRUN_SOD_VIOLATION`, `PAYRUN_HAS_ERRORS`, `NET_NEGATIVE`,
`RULESET_NOT_EDITABLE`, `RULESET_INVALID_BRACKETS`, `RULESET_NON_MONOTONIC`,
`NO_RULESET_EFFECTIVE`, `PRIOR_CUTOFF_NOT_RELEASED`,
`LOAN_AMOUNT_EXCEEDS_BALANCE`.

## 7. Acceptance criteria

- [ ] All payroll fixtures pass (Pest), including the monotonicity check across ₱0–₱500,000 per cut-off in ₱50 steps (tax never decreases).
- [ ] A rule set whose brackets skip the 32% band, or whose bases don't chain, is rejected (`RULESET_NON_MONOTONIC`).
- [ ] Full workflow E2E: an Accounting user creates the run → edits hours → computes → submits; a second Accounting user approves → releases; the employee sees the payslip in My Payslips; the preparer can't approve or release (`PAYRUN_SOD_VIOLATION`); nobody can edit their own entry.
- [ ] Cut-off 2 can't be computed before cut-off 1 is released; compute keeps user-entered lines; a monthly run uses `PH_2025_MONTHLY` by default.
- [ ] Editing an entry after compute returns the run to DRAFT; a released run rejects every mutation (409).
- [ ] Release is idempotent: a retry with the same key posts loan ledger entries once (unique constraint test).
- [ ] An employee can fetch only their own payslips (BOLA test with another employee's payslip ID → 404).
- [ ] Loan balances decrement only on release and close at 0.
- [ ] The preview endpoint matches the stored compute result for the same inputs (property test, 500 random inputs from a seeded generator in the test code; fixed seeds in CI; the seed printed on failure).
- [ ] All run state changes and rule set changes are audited; payroll amounts never appear in application logs.
- [ ] Authorization matrix extended; every page passes the Playwright matrix; the run grid is keyboard-navigable.

## 8. Provides

- `PayrollReader` contract (runs, entries, lines, payslips, YTD, remittance aggregates)
- `PayRunReleased` events for Reporting
- Verified `PayCalculator` with seeded rule sets
