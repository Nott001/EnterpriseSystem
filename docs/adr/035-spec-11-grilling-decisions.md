# ADR 035 — Spec 11 grilling decisions

- **Status:** Accepted (2026-12-03, Spec 11 grilling). The owner told Claude to "go with all your plans in the grilling session". Every item below is Claude's recommended answer, accepted under that instruction.
- **Amends:**
  - 01b §6.7: `rpt_payroll_entries` gains `basic_hours_x100`, `honorarium_hours_x100` and `other_hours_x100` (item 9).
  - 01b §8: rows in `rpt_exports` are purged with their files at 24 h, as 01b already says (item 13).
  - Spec 05 permission matrix: adds `reports.sales_all` and `sales.read_discount_references` (items 10 and 11).
  - Spec 09: `GET /pos/sales`, `GET /pos/sales/{id}` and the receipt honour the supervisor terminal scope (item 10).
  - Spec 06 / ADR 026 item 10 and Spec 07 / ADR 028 item 12: the interim exports `POST /audit-logs/export` and `GET /employees/export` are removed and replaced by the pipeline (item 15).
  - Spec 11 §2: the idempotency key stored in `rpt_processed_events` is the ULID of the fact (item 5).
  - Spec 11 §4: there is no server-side PDF. "PDF" is an audited, watermarked print view (item 14). There is no synchronous streaming path (item 12).
- **Amendment (2026-12-03, Task 7):** `rpt_sales_product_daily`, `rpt_sales_discount_daily` and `rpt_sales_payment_daily` gain `terminal_ulid` in their primary keys (01b §6.7 updated), so every sales aggregate can honour the supervisor terminal scope from the projections (item 10). Without it, a scoped supervisor's product, discount and payment summaries would need a second, live code path. The rows grow by the number of terminals, which stays small.
- **Amendment (2026-12-03, Task 10), the export pipeline as built:**
  - Exports run with the requester's scope captured at request time (terminals and permissions, stored in `params._scope`), never with anything the client sends. A relative range ("this month") is fixed to dates at request time.
  - The discount and payment reports have two views with different columns, so each view is its own export: `sales.discounts` and `sales.discount-lines`, `sales.payments` and `sales.payment-references`.
  - Sensitive export columns are left out unless ticked: `reference` on `sales.discount-lines` (`sales.read_discount_references`) and `sss`, `tin`, `philhealth`, `pagibig` on `payroll.remittances` (`employees.read_sensitive` or `employees.read_pay_ids`). The masked IDs (`sss_masked` …) are default columns.
  - A print ("pdf") export adds `GET /reports/exports/{id}/rows`, owner only, which returns its columns and rows (at most 5,000) and the watermark facts for the print view.
  - `POST /reports/exports` answers 202 for a CSV and 201 for a print export. Export routes are for any signed-in user (`authenticated`); the report's own permission is checked when the export is requested.
  - Audit actions: `report.exported` (with the reason) and `report.export_downloaded`. They replace `audit.exported` and `employee.exported`.
  - The hourly heatmap has one row per weekday with the day's totals and `h00` … `h23` sale counts, so the table, the export and the chart share one shape.
- **Amendment (2026-12-03, Task 12), item 20 as built:** the seed dataset is a Pest fixture (`Reporting/Tests/Feature/Support/DemoDataset`) that drives the real POS and Payroll endpoints, so every projection is fed by its listeners. There is no `reporting:demo-data` command: under the module boundaries a command can reach other modules only through their contracts, and building sales, voids, refunds and pay runs that way would need a second, privileged write path into Sales and Payroll. The reconciliation acceptance test runs on the fixture (about 85 s). The timing checks (1-year reports under 1 s, widgets under 200 ms) are in the `benchmark` group (`make bench`, as ADR 030 item 15); the `EXPLAIN` checks run in the default suite.
- **Numbering:** ADR 031 is unused. Spec 13's branch holds ADRs 032 and 033.

## Context

Spec 11 asks for projections fed by events, a set of reports, an export pipeline, an access review and dashboard widgets. Several points are open:

- The events from Specs 07, 09 and 10 carry IDs and totals only.
- Some reports are row-level lists (transactions, voids, readings, the employee list), which no projection in 01b covers.
- Nothing runs a queue worker or a scheduler locally yet.
- No in-app notification store exists.
- There is no PDF library. ADR 034 item 10 chose browser printing for payslips.
- The supervisor terminal scope has no permission behind it, and `GET /pos/sales` lets every `reports.sales` holder see every terminal.
- The interim exports live inside Audit and Employees. Audit may depend only on Shared.

## Decision

### Projections

1. **Branch.** `spec/11-reports-dashboard` starts from `spec/10-payroll`, which holds `main` plus Spec 10 (PR #13). `main` is merged in once PR #13 merges.
2. **Business day.** Projections key on the calendar date in `Asia/Manila` (`config('reporting.timezone')`). Report date filters are Manila dates. Live queries convert them to UTC bounds `[from 00:00, to+1 00:00)` in Manila time. The heatmap uses Manila hours and weekdays. Changing the timezone needs a `reporting:rebuild`.
3. **What a day's sales mean.**
   - A sale counts on its completion date.
   - A void reverses the sale on the sale's own date row: the sale count, quantity and amounts go down, and `void_count` and `void_centavos` go up. Spec 09 allows voids only within the sale's shift, so the dates almost always match.
   - A refund counts on the refund date, in the original sale's terminal, profile and cashier row (`refund_count`, `refund_centavos`). Product refunds count on the refund date too.
   - `net_centavos` is before refunds. Reports show "Net after refunds" as net minus refunds.
   - Payments count on the sale date, net of change: a cash payment counts what was kept, not what was tendered. A void removes them.
   - The discount projection counts lines with a discount code and a discount over zero. `vat_exempt_centavos` is the net of those lines that are VAT-exempt.
4. **Feeding projections.** The events stay thin. Listeners read the facts through the source contracts: `SalesReader::sale()` and a new `SalesReader::refund()`, `PayrollReader::entries()`, and `EmployeeDirectory`. Listeners are queued on the database queue after commit, with 3 tries. A sale request never waits on reporting or fails because of it. Reports may lag by a few seconds.
5. **Idempotency.** `rpt_processed_events` stores the ULID of the fact, not the envelope's event ID:
   - the sale for a completion,
   - the sale for a void (as a separate listener),
   - the refund for a refund,
   - the entry for a released pay entry.

   A single listener updates all four sales projections in one transaction and writes one marker. `reporting:rebuild` writes the same markers for the facts it projects. A duplicate event, or a late event for a fact a rebuild already covered, is skipped. The marker and the projection change commit together.
6. **Rebuild.** `reporting:rebuild {projection} --from= --to=` (Manila dates) runs in one transaction per day:
   - it deletes the projection rows and markers for the day;
   - it recomputes them from the source contracts with the same code the listeners use;
   - it writes the markers again.

   A test compares the rebuilt rows with the listener-built rows. `all` rebuilds every projection.
7. **Headcount.** `rpt_headcount_daily.status` is the employment status (regular, probationary and so on) of employees employed on that date. `hires` and `separations` count `date_hired` and `date_separated` on that date.
   - Employee events and a nightly job recompute today's rows from a new `EmployeeDirectory::roster()`.
   - A rebuild of past dates uses the hire and separation dates with each employee's current department. Department moves made before a daily snapshot existed are not reflected; this is a documented limitation.
8. **Reconciliation.** `reporting:reconcile` runs nightly for yesterday (Manila). It compares projection sums with source totals from a new `SalesReader::totals()` and from `PayrollReader::remittance()`. A mismatch logs `reporting.reconciliation_mismatch` at error level, for the Spec 13 CloudWatch metric filter and alarm (LOG-05), and writes the audit event `reporting.reconciled` with outcome `failed`. A clean run is audited as success.

### Reports

9. **Data sources.**
   - Aggregates read projections: daily summary, by product, page, profile, cashier and terminal, discounts, payments, headcount, and all payroll reports.
   - Row-level lists read the owning module through new contract query methods. These return a page plus totals over the whole filtered set, and are never joined across modules: Sales List, Voids and Refunds, Shift Readings, payment references, the hourly heatmap, discount references and the Employee List.
   - The payroll register needs hours, so `rpt_payroll_entries` and `PayEntrySummary` gain the three hours columns (01b updated in the same change).
   - Register filters for department and position use the snapshot names.
10. **Supervisor scope.** The new permission `reports.sales_all` goes to Super Admin, Admin and Auditor. A user who holds `reports.sales` without it sees only the terminals assigned to them (`CatalogReader::terminalsForUser`). This applies to:
    - every sales report, sales widget and sales export;
    - `GET /pos/sales`, the sale and the receipt from Spec 09.

    A filter naming an out-of-scope terminal returns 403 `TERMINAL_OUT_OF_SCOPE`. A sale outside the scope returns 404.
11. **Masked identifiers.**
    - Senior and PWD reference numbers need the new permission `sales.read_discount_references` (Super Admin, Admin, Auditor).
    - Government IDs in the remittance report need `employees.read_sensitive` or `employees.read_pay_ids`, as in Spec 07.
    - On screen, both are always masked (`•••-•••-123`). They appear in full only in an export, when the user holds the permission and ticks the column. Such an export is re-authenticated, needs a reason and is audited.

### Export pipeline

12. **Always queued.** `POST /reports/exports` counts the rows first. More than 100,000 rows is refused (422 `EXPORT_TOO_LARGE`), never cut short. Otherwise the export is queued on the database queue. There is no synchronous streaming path, so there is one code path and one audit format.
    - Docker Compose gains `queue` (`queue:work`) and `scheduler` (`schedule:work`) services from the php image. Production workers are Spec 13's systemd units.
13. **Files and download.**
    - Files go to the private `exports` disk (MinIO locally, the Spec 13 exports bucket in production) under `exports/{user}/{ulid}.csv`.
    - `GET /reports/exports/{id}/download` streams the file through the app instead of returning a signed URL. This works the same on MinIO and S3, and the URL can't leak.
    - Only the owner may download. Anyone else gets 404, as do expired and unfinished exports. Each download is audited.
    - An hourly job deletes files and rows older than 24 h (01b §8).
14. **PDF.** There is no PDF library (as ADR 034 item 10).
    - `format: pdf` creates an audited export record (re-auth, reason, row count; up to 5,000 rows) that is marked ready with no file.
    - The page then opens the print view with all the filtered rows and the footer "Exported by {user} {timestamp} — Confidential", sized for A4 landscape. The user saves it as PDF from the browser.
15. **Interim exports migrated.**
    - `POST /audit-logs/export` and `GET /employees/export` are removed. The SPA is their only client and nothing is deployed yet.
    - They become the pipeline report types `audit.logs` and `employees.directory`, with the same columns and sensitive-column rules.
    - Audit and Employees publish row contracts (`AuditTrailExport`, `EmployeeExportRows`) that Reporting reads. Reporting owns the pipeline, so Audit still depends on Shared only.
16. **Notifications.**
    - There is no notification table.
    - `ExportReady` is dispatched when a file is ready.
    - The SPA has an Exports page (`/reports/exports`). While any of the user's exports is queued or running, the app polls `GET /reports/exports` every 5 s. When one is ready it shows a toast and announces it in the live region.

### Access review

17. **One review at a time.** Starting a second review while one is in progress returns 409 `ACCESS_REVIEW_IN_PROGRESS`.
    - Starting a review snapshots every user through a new Identity contract, `AccessReviewSource`, with employee statuses from `EmployeeDirectory`.
    - An active account linked to a separated or missing employee is flagged.
18. **Decisions.**
    - `PATCH` takes `If-Match` on the review's version and accepts up to 100 items per call.
    - Change and Disable need a comment.
    - A reviewer can't decide their own account's item (AC-05). Another `audit.read` holder must decide it.
    - Sign-off needs every item decided, plus re-authentication.
    - After sign-off the review and its items are immutable: any write returns 409 `ACCESS_REVIEW_SIGNED_OFF`, enforced in the domain and tested.
    - The review exports through the pipeline as the report type `access.review`.
    - A review is due when none was signed off in the last 90 days (`reporting.access_review_interval_days`).

### Dashboard and seeds

19. **Widgets** live in Reporting and read contracts and projections:
    - **Today's sales:** reads `rpt_sales_daily`, compared with the same weekday last week, plus open shifts from a new `SalesReader::openShifts()`. It is scoped as item 10.
    - **Top products:** reads `rpt_sales_product_daily` for 7 days.
    - **Payroll status:** the run for the current period, with its totals, plus submitted runs waiting for approval when the user holds `payroll.approve`. It uses new `PayrollReader` methods.
    - **Headcount:** reads `rpt_headcount_daily`.
    - **Pending actions:** runs to approve, an access review that is due, and open shifts past 12 h. Each line is gated by its own permission. DSARs arrive with Spec 12.
20. **Seed dataset.** `reporting:demo-data` builds the dataset from §7 through the real Sales and Payroll use cases: 90 days, 3 terminals, 2 profiles, 1,500 sales with voids and refunds, and 6 released runs for 30 employees. It refuses to run in production. The reconciliation acceptance test runs on it. Performance tests insert a year of projection rows directly and check the query plans with `EXPLAIN`.
21. **Frontend.**
    - A Reports group in the nav and a `/reports` hub that lists the reports the user may open.
    - One shared report scaffold: presets (Today, This cut-off, This month, Last month, Custom up to 366 days), filters, a server-paged table with a totals row from `meta.totals`, an optional inline SVG chart, and Export and Print.
    - Each chart has a text summary, and its data is also in the table.

## Consequences

- Reports never join across modules. Row-level reports grow the Sales, Employees, Payroll and Identity contracts by additive methods.
- The idempotency ledger shares keys between listeners and rebuilds, so the two can't double count.
- Local development needs the new `queue` and `scheduler` containers. Without them, projections and exports stay pending.
- There is no server-side PDF. A print view can't be checked for byte-identical output, and its watermark depends on the browser printing the footer.
- Removing the interim export endpoints is a breaking API change inside v1. It is acceptable because the SPA is the only client and nothing is in production.
