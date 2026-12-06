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
| `rpt_sales_product_daily` | same | date × terminal × profile × product (SKU snapshot): qty, gross, discount, net, refunds |
| `rpt_sales_discount_daily` | same | date × terminal × discount code: lines, discount amount, (statutory) VAT-exempt sales |
| `rpt_sales_payment_daily` | same | date × terminal × method: count, amount |
| `rpt_payroll_entries` | `PayRunReleased` | one row per released entry (snapshots, hours and amounts) for registers and YTD |
| `rpt_headcount_daily` | `EmployeeRegistered/Updated/Archived` + nightly job | date × department × employment status: headcount, hires, separations |

**Rules**
- **Business day:** projections key on the calendar date in `Asia/Manila`
  (`config('reporting.timezone')`). Report date filters are Manila dates; live
  queries convert them to UTC bounds `[from 00:00, to+1 00:00)`. Changing the
  time zone needs a rebuild.
- **What a day's sales mean:** a sale counts on its completion date; a void
  reverses the sale on the sale's own date row (counts and amounts down,
  `void_count`/`void_centavos` up); a refund counts on the refund date in the
  original sale's terminal, profile and cashier row; `net_centavos` is before
  refunds and reports show "Net after refunds"; payments count net of change
  (cash kept, not tendered); the discount projection counts lines with a
  discount code and a discount over zero.
- **Feeding:** events stay thin (IDs and totals). Listeners read the facts
  through the source contracts (`SalesReader::sale()`/`refund()`,
  `PayrollReader::entries()`, `EmployeeDirectory`), are **queued after commit**
  on the database queue with 3 tries, and never make a sale wait or fail.
  Reports may lag a few seconds.
- **Idempotency:** `rpt_processed_events` stores the ULID of the **fact** (the
  sale for a completion, the sale for a void, the refund, the pay entry), not
  the event envelope. One listener updates all four sales projections and its
  marker in one transaction. A duplicate event, or a late event for a fact a
  rebuild already covered, is skipped.
- **Rebuild:** `reporting:rebuild {sales|payroll|headcount|all} --from= --to=`
  (Manila dates) runs one transaction per day: delete the rows and markers,
  recompute them with the listeners' code, write the markers again.
- **Headcount:** employee events and a nightly job recompute today's rows from
  `EmployeeDirectory`. A rebuild of past dates uses hire and separation dates
  with each employee's current department (department moves before a snapshot
  existed are not reflected — a documented limitation).
- **Reconciliation:** `reporting:reconcile` runs nightly for yesterday (Manila),
  comparing projection sums with `SalesReader::totals()` and
  `PayrollReader::remittance()`. A mismatch logs
  `reporting.reconciliation_mismatch` at error level (alarmed in spec 13) and is
  audited as `reporting.reconciled` with outcome `failed`; a clean run is
  audited as success.
- Docker Compose gains the `queue` (`queue:work`) and `scheduler`
  (`schedule:work`) services; in AWS they are systemd units (spec 13).

## 3. Reports (pages under `/reports`)

A Reports nav group and a `/reports` hub list the reports the user may open
(`/reports/employees`, `/reports/payroll`, `/reports/sales`,
`/reports/access-reviews`, `/reports/exports`). Every report uses one shared
scaffold:
- date range presets (Today, This cut-off, This month, Last month, Custom up to
  366 days);
- filters;
- a server-paged, sortable table with a **totals row** from `meta.totals`
  (scroll layout on small screens);
- an optional chart (dependency-free inline SVG) with a text summary; its data
  is also in the table;
- **Export** and **Print** (§4).

Aggregates read projections. Row-level lists (Sales List, Voids and Refunds,
Shift Readings, payment references, the hourly heatmap, discount references and
the Employee List) read the owning module through contract query methods that
return a page plus totals over the whole filtered set. Nothing joins across
modules.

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
  government IDs (always masked on screen; in full only in an export by a holder
  of `employees.read_sensitive` or `employees.read_pay_ids` who ticks the
  column). Used to prepare government remittances.
- **YTD Summary** (per year, per employee): gross, non-taxable contributions,
  taxable, tax withheld. Prep data for BIR 2316; the forms themselves are out of
  scope.

**3.3 Sales reports** (`reports.sales`). A holder of `reports.sales` without
`reports.sales_all` sees only the terminals assigned to them
(`CatalogReader::terminalsForUser`). The same scope applies to every sales
report, sales widget and sales export, and to `GET /pos/sales`, the sale and the
receipt from spec 09. A filter naming an out-of-scope terminal returns 403
`TERMINAL_OUT_OF_SCOPE`; a sale outside the scope returns 404.
- **Sales List (transactions):** receipt no., date/time, terminal, profile,
  cashier, qty, gross, discount, net, payment methods, status. Filters: date,
  terminal, profile, cashier, product (contains), discount type, status, receipt
  no. Opens the receipt view.
- **Daily Sales Summary:** per day: count, gross, discount, net, VAT breakdown,
  voids, refunds, average ticket.
- **Sales by Product / by Subpage / by Profile:** qty, net, share %.
- **Sales by Cashier / by Terminal.**
- **Discounts report:** by discount type, plus a discount lines view. For
  statutory senior/PWD this includes reference numbers, always masked on
  screen; in full only in an export by a holder of
  `sales.read_discount_references` who ticks the column (BIR senior/PWD sales
  book prep).
- **Payments report:** by method, plus a payment references view.
- **Voids & Refunds:** with reason, cashier, authorizing supervisor.
- **Shift Readings:** list of X/Z readings with variance. Opens the stored
  reading.
- **Hourly heatmap:** one row per weekday with the day's totals and `h00` …
  `h23` sale counts (Manila hours), so the table, the export and the chart share
  one shape.

**3.4 Access Review** (`audit.read`; AC-07)
- **"Start review"** snapshots every user through Identity's
  `AccessReviewSource` (roles, permissions count, status, MFA status, last
  login, privileged flag, last role change) with employee statuses from
  `EmployeeDirectory`. An active account linked to a separated or missing
  employee is flagged. Only one review may be in progress
  (`ACCESS_REVIEW_IN_PROGRESS`).
- The reviewer marks each user Keep / Change / Disable (Change and Disable need
  a comment); `PATCH` takes `If-Match` and up to 100 items per call. A reviewer
  can't decide their own account's item (`ACCESS_REVIEW_SELF_DECISION`).
- Sign-off needs every item decided plus re-auth. After sign-off the review is
  immutable (`ACCESS_REVIEW_SIGNED_OFF`), and it exports through the pipeline
  as `access.review`. Disable decisions link to User Accounts.
- A review is due when none was signed off in the last 90 days
  (`reporting.access_review_interval_days`).

## 4. Export pipeline (shared by all modules)

- `POST /reports/exports {report, params, columns?, format: csv|pdf, reason}`
  checks the report's own permission and re-auth, counts the rows, and refuses
  more than 100,000 (422 `EXPORT_TOO_LARGE`; never cut short). Every export is
  **queued** (database queue); there is no synchronous path. It answers 202 for
  a CSV and 201 for a print export.
- The export runs with the requester's scope captured at request time
  (terminals and permissions, stored in `params._scope`), never with anything
  the client sends. Relative ranges ("this month") are fixed to dates then.
- Files go to the private `exports` disk under `exports/{user}/{ulid}.csv`.
  `GET /reports/exports/{id}/download` **streams** the file through the app
  (no signed URLs). Only the owner may download; anyone else, and expired or
  unfinished exports, get 404. Each download is audited
  (`report.export_downloaded`).
- An hourly job deletes files and rows older than 24 h.
- **Print ("PDF"):** there is no PDF library. A `pdf` export creates an audited
  record (re-auth, reason, row count, up to 5,000 rows) marked ready with no
  file; `GET /reports/exports/{id}/rows` (owner only) returns its columns, rows
  and watermark facts, and the print view (`/reports/exports/:id/print`, A4
  landscape) shows the footer "Exported by {user} {timestamp} — Confidential".
  The user saves it as PDF from the browser.
- **Rules:**
  - re-auth and a reason are required;
  - audited as `report.exported` (report, params, row count, reason);
  - VAL-06 CSV guard;
  - sensitive columns only with permission and explicit selection; masked
    variants (`sss_masked` …) are the defaults;
  - ≤ 10 exports/hour/user.
- **Report types** include every report in §3 (the discount and payment reports
  have one type per view) plus `audit.logs` (the audit trail, same filters as
  the viewer; via Audit's `AuditTrailExport`), `employees.directory` (the
  employee list with optional sensitive columns; via `EmployeeExportRows`) and
  `access.review`.
- **Notifications:** no notification table. `ExportReady` is dispatched when a
  file is ready. The SPA has an Exports page (`/reports/exports`); while any of
  the user's exports is queued or running, it polls `GET /reports/exports`
  every 5 s and shows a toast and a live-region announcement when one is ready.
- `Reporting/Contracts/BundleExports` and `BundleSource` let another module
  (Privacy, spec 12) run a multi-file ZIP export through the same pipeline.

## 5. Dashboard widgets (registered with `DashboardWidgetRegistry`)

| Widget | Permission | Content |
|---|---|---|
| Today's sales (`today_sales`) | `reports.sales` (scoped) | net, count, avg ticket, vs. the same weekday last week; open shifts |
| Sales this month (`sales_month`) | `reports.sales` (scoped) | net sales per day this month (bar chart); month to date vs. the same days last month; top five products plus "Other" (donut); split by payment method (donut). Every donut has a legend with every value. Spans the full row |
| Top products (`top_products`) | `reports.sales` (scoped) | top 5 by net over 7 days |
| Payroll status (`payroll_status`) | `reports.payroll` | the current period's run with totals; submitted runs waiting for approval for `payroll.approve` holders |
| Headcount (`headcount`) | `reports.employees` | active headcount, hires/separations this month |
| Pending actions (`pending_actions`) | `dashboard.view` | runs to approve, an access review that is due, open shifts past 12 h, and (spec 12) breach deadlines, DSARs due or overdue, retention failures; each line gated by its own permission |
| Security, System (from 06) | `self.profile`, `settings.read` | — |

Widgets are cached 60 s per user and widget.

## 6. Endpoints (`/api/v1/reports`)

| Method | Path | Permission |
|---|---|---|
| GET | `/reports/employees/list` · `/employees/headcount` | `reports.employees` |
| GET | `/reports/payroll/runs` (released runs to pick from) · `/payroll/register?run_id=` · `/payroll/history?employee_id=` · `/payroll/remittances?month=` · `/payroll/ytd?year=` | `reports.payroll` |
| GET | `/reports/sales/transactions` · `/sales/daily` · `/sales/by-product` · `/sales/by-page` · `/sales/by-profile` · `/sales/by-cashier` · `/sales/by-terminal` · `/sales/discounts` · `/sales/payments` · `/sales/voids-refunds` · `/sales/readings` · `/sales/heatmap` | `reports.sales` (terminal scope unless `reports.sales_all`) |
| GET / POST | `/reports/access-reviews` | `audit.read` |
| GET / PATCH | `/reports/access-reviews/{id}` (items) | `audit.read` · `If-Match` |
| POST | `/reports/access-reviews/{id}/sign-off` | `audit.read` + re-auth |
| POST | `/reports/exports` | authenticated; the report's own permission + re-auth checked on request; exports rate limit |
| GET | `/reports/exports` · `/reports/exports/{id}` · `/reports/exports/{id}/download` · `/reports/exports/{id}/rows` | authenticated; owner only (404 otherwise) |

All list endpoints follow 02 §2. Every response includes
`meta.totals` (computed over the **whole filtered set**, not just the page).

**Domain error codes:** `TERMINAL_OUT_OF_SCOPE`, `INVALID_DATE_RANGE`,
`PAY_RUN_NOT_FOUND`, `EXPORT_TOO_LARGE`, `EXPORT_UNKNOWN_REPORT`,
`EXPORT_UNKNOWN_COLUMNS`, `EXPORT_NOT_FOUND`, `ACCESS_REVIEW_IN_PROGRESS`,
`ACCESS_REVIEW_NOT_FOUND`, `ACCESS_REVIEW_ITEM_NOT_FOUND`,
`ACCESS_REVIEW_INVALID_DECISION`, `ACCESS_REVIEW_COMMENT_REQUIRED`,
`ACCESS_REVIEW_SELF_DECISION`, `ACCESS_REVIEW_TOO_MANY_ITEMS`,
`ACCESS_REVIEW_INCOMPLETE`, `ACCESS_REVIEW_SIGNED_OFF`.

## 7. Acceptance criteria

- [ ] For a seeded dataset (90 days, 3 terminals, 2 profiles, 1,500 sales with voids/refunds; 6 released pay runs for 30 employees), every report's totals equal the source-module totals (reconciliation test). The dataset is a Pest fixture that drives the real POS and Payroll endpoints, so every projection is fed by its listeners.
- [ ] `reporting:rebuild` produces byte-identical projections to the live listeners; replaying the same event twice doesn't double-count.
- [ ] A 1-year daily sales summary and a sales-by-product query each respond in < 1 s locally (timing in the `benchmark` group, `make bench`; the `EXPLAIN` index checks run in the default suite).
- [ ] A user with `reports.sales` but not `reports.sales_all` sees only assigned terminals' sales; naming another terminal returns 403 `TERMINAL_OUT_OF_SCOPE` (scope test).
- [ ] Remittance totals for a month equal Σ released entries' contributions; gov IDs are masked unless revealed with permission.
- [ ] Exports: need re-auth and a reason, are audited, have formula cells escaped, run with the scope captured at request time, expire after 24 h, and another user can't download them (404).
- [ ] Access review flags an active account linked to a separated employee; sign-off stores an immutable record.
- [ ] Dashboard shows only permitted widgets; widget queries < 200 ms each.
- [ ] Authorization matrix extended; every page passes the Playwright matrix; tables are keyboard accessible; print views fit A4 landscape; every chart has a text equivalent.

## 8. Provides

- Export pipeline (used by every module going forward)
- Projections and reconciliation job
- Access review evidence (used by spec 12's compliance pack)
