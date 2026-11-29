# 11 — Reports & Dashboard (Employee, Payroll, Sales, Access Review)

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 07, 09, 10 |
| **Modules touched** | Reporting (new), reads Employees/Sales/Payroll/Identity contracts, Audit, frontend |
| **Controls** | AC-02/03/04/07, VAL-06, AUTH-07, LOG-03, DATA-03 |

## 1. Goal

The report pages the user asked for (**Employee List / reports**, **Employee
Payroll List / reports**, **POS Sales List / reports**), plus an **Access
Review** report, a unified **export pipeline**, and real **dashboard widgets**.
Reports are fast because they read **projections** built from events, not live
cross-module joins.

## 2. Projections (owned by Reporting, `rpt_` tables)

> Full columns for these projections and for `rpt_processed_events`, `rpt_exports`, `rpt_access_reviews` and `rpt_access_review_items` are in **`01b-database-standard.md` §6.7**.

| Projection | Fed by | Grain |
|---|---|---|
| `rpt_sales_daily` | `SaleCompleted`, `SaleVoided`, `RefundIssued` | date × terminal × profile × cashier: sale count, qty, gross, discount, net, VAT parts, voids, refunds |
| `rpt_sales_product_daily` | same | date × profile × product (SKU snapshot): qty, gross, discount, net, refunds |
| `rpt_sales_discount_daily` | same | date × discount code: lines, discount amount, (statutory) VAT-exempt sales |
| `rpt_sales_payment_daily` | same | date × method: count, amount |
| `rpt_payroll_entries` | `PayRunReleased` | one row per released entry (snapshots + amounts) for registers and YTD |
| `rpt_headcount_daily` | `EmployeeRegistered/Updated/Archived` + nightly snapshot | date × department × status: headcount, hires, separations |

**Rules**
- Listeners run **after commit** and are **idempotent**: an event ID is stored,
  and a duplicate is ignored.
- Command `reporting:rebuild {projection} --from --to` rebuilds any projection
  from the source modules' contracts.
- A nightly job reconciles yesterday's totals against the source modules
  (`SalesReader` and `PayrollReader` totals). A mismatch raises an alert
  (LOG-05).

## 3. Reports (pages under `/reports`)

Every report has:
- date range presets (Today, This cut-off, This month, Last month, Custom);
- filters;
- a sortable, paginated table with a **totals row**;
- an optional simple chart (inline SVG, no heavy chart library);
- **Export CSV / Print** (§4).

**3.1 Employee reports** (`reports.employees`)
- **Employee List:** the directory as a report: employee no., name, department,
  position, status, employment status, date hired, city/province, account
  linked. Filters as in spec 07.
- **Headcount:** by department and status over time; new hires and separations
  in a period.

**3.2 Payroll reports** (`reports.payroll`)
- **Payroll Register** (per run): one row per employee — hours, gross, each
  contribution, tax, loans, other, net — with totals. The legacy "payroll
  report" filters (by employee, department, position) are kept.
- **Employee Payroll History:** pick an employee → all released payslips, with
  YTD totals.
- **Remittance Summary** (per month): employee shares of SSS, PhilHealth and
  Pag-IBIG and withheld tax, per employee and in total, with employee
  government IDs (masked unless `employees.read_sensitive` + reveal on export).
  Used to prepare government remittances.
- **YTD Summary** (per year, per employee): gross, non-taxable contributions,
  taxable, tax withheld. Prep data for BIR 2316; the forms themselves are out of
  scope.

**3.3 Sales reports** (`reports.sales`; a Supervisor sees only their assigned
terminals)
- **Sales List (transactions):** receipt no., date/time, terminal, profile,
  cashier, qty, gross, discount, net, payment methods, status. Filters: date,
  terminal, profile, cashier, product (contains), discount type, status, receipt
  no. Opens the receipt view.
- **Daily Sales Summary:** per day: count, gross, discount, net, VAT breakdown,
  voids, refunds, average ticket.
- **Sales by Product / by Subpage / by Profile:** qty, net, share %.
- **Sales by Cashier / by Terminal.**
- **Discounts report:** by discount type. For statutory senior/PWD this
  includes reference numbers, masked unless authorized (BIR senior/PWD sales
  book prep).
- **Payments report:** by method, with external references.
- **Voids & Refunds:** with reason, cashier, authorizing supervisor.
- **Shift Readings:** list of X/Z readings with variance. Opens the stored
  reading.
- **Hourly heatmap:** sales by hour × weekday.

**3.4 Access Review** (`audit.read` or Super Admin; AC-07)
- Every user: roles, permissions count, status, MFA status, last login, linked
  employee and their status (flag accounts of separated employees), privileged
  flag, last role change.
- **"Start review"** creates a review record. The reviewer marks each user Keep
  / Change / Disable with a comment, then signs off (re-auth). The completed
  review is stored (immutable) and exportable as auditor evidence. Disable
  actions link to User Accounts.

## 4. Export pipeline (shared by all modules)

- `POST /reports/exports {report, params, format: csv|pdf, reason}` → queued
  job (database queue) → file written to private S3 `exports/{user}/{ulid}`.
- `ExportReady` event and an in-app notification.
- `GET /reports/exports/{id}/download` returns a **5-minute signed URL** (or a
  stream), owner only.
- Files auto-delete after 24 h.
- **Rules:**
  - re-auth required;
  - reason required;
  - audited (report, params, row count);
  - VAL-06 CSV guard;
  - SPI columns only with permission and explicit selection;
  - PDFs carry a footer watermark "Exported by {user} {timestamp} — Confidential".
- **Limits:** ≤ 100,000 rows per export; ≤ 10 exports/hour/user.
- Small reports (≤ 5,000 rows) may stream synchronously with the same
  checks/audit.
- Replaces the interim CSV exports from specs 06 and 07: migrate them to this
  pipeline.

## 5. Dashboard widgets (register with `DashboardWidgetRegistry`)

| Widget | Permission | Content |
|---|---|---|
| Today's sales | `reports.sales` | net, count, avg ticket, vs. same weekday last week; open shifts |
| Top products (7 days) | `reports.sales` | top 5 by net |
| Payroll status | `reports.payroll` | current period run state, totals, items waiting for my approval |
| Headcount | `reports.employees` | active headcount, hires/separations this month |
| Pending actions | any | e.g. runs to approve, variance authorizations, access review due, DSARs due (spec 12) |
| Security (from 06) | all | — |

## 6. Endpoints (`/api/v1/reports`)

| Method | Path | Permission |
|---|---|---|
| GET | `/reports/employees/list` · `/employees/headcount` | `reports.employees` |
| GET | `/reports/payroll/register?run_id=` · `/payroll/history?employee_id=` · `/payroll/remittances?month=` · `/payroll/ytd?year=` | `reports.payroll` |
| GET | `/reports/sales/transactions` · `/sales/daily` · `/sales/by-product` · `/sales/by-page` · `/sales/by-profile` · `/sales/by-cashier` · `/sales/by-terminal` · `/sales/discounts` · `/sales/payments` · `/sales/voids-refunds` · `/sales/readings` · `/sales/heatmap` | `reports.sales` (terminal scope enforced for supervisors) |
| GET / POST | `/reports/access-reviews` | `audit.read` |
| GET / PATCH | `/reports/access-reviews/{id}` (items) | `audit.read` · `If-Match` |
| POST | `/reports/access-reviews/{id}/sign-off` | `audit.read` + re-auth |
| POST | `/reports/exports` | the report's permission + re-auth |
| GET | `/reports/exports` · `/reports/exports/{id}` · `/reports/exports/{id}/download` | owner |

All list endpoints follow 02 §2. Every response includes
`meta.totals` (computed over the **whole filtered set**, not just the page).

## 7. Acceptance criteria

- [ ] For a seeded dataset (90 days, 3 terminals, 2 profiles, 1,500 sales with voids/refunds; 6 released pay runs for 30 employees), every report's totals equal the source-module totals (reconciliation test).
- [ ] `reporting:rebuild` produces byte-identical projections to the live listeners; replaying the same event twice doesn't double-count.
- [ ] A 1-year daily sales summary and a sales-by-product query each respond in < 1 s locally (with EXPLAIN-verified indexes).
- [ ] A Supervisor sees only assigned terminals' sales; a direct query for another terminal returns empty results/403 (scope test).
- [ ] Remittance totals for a month equal Σ released entries' contributions; gov IDs are masked unless revealed with permission.
- [ ] Exports: need re-auth and a reason, are audited, have formula cells escaped, expire after 24 h, and another user can't download them (404).
- [ ] Access review flags an active account linked to a separated employee; sign-off stores an immutable record.
- [ ] Dashboard shows only permitted widgets; widget queries < 200 ms each.
- [ ] Authorization matrix extended; axe-core clean; tables are keyboard accessible; print views fit A4 landscape.

## 8. Provides

- Export pipeline (used by every module going forward)
- Projections and reconciliation job
- Access review evidence (used by spec 12's compliance pack)
