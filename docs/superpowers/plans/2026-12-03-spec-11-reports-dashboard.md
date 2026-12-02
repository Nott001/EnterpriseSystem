# Spec 11 — Reports and Dashboard Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task (the owner prefers sequential builds without subagents). Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the Reporting module: projections fed by events, employee, payroll, sales and access-review reports, the shared export pipeline and real dashboard widgets.

**Architecture:** Reporting reads other modules only through their `Contracts/` namespaces.
- Queued after-commit listeners project facts into `rpt_` tables, keyed idempotently by the fact's ULID.
- Aggregate reports read the projections. Row-level reports call new, additive contract query methods.
- Exports are queued jobs writing CSV to the private `exports` disk. "PDF" is an audited print view.

**Tech Stack:** PHP 8.4 / Laravel 13, MySQL 8.4, Pest; vanilla JS Web Components, Vitest, Playwright. No new dependencies.

**Spec:** `project-prompt-specs/11-reports-dashboard.md`; decisions in `docs/adr/035-spec-11-grilling-decisions.md`; tables in `01b-database-standard.md` §6.7.

## Global Constraints

- Money is integer centavos, rates are ppm and hours are ×100. Every division uses `Math::divRoundHalfUp`. No floats.
- ULIDs only in the API. Times are stored in UTC. Business dates are `Asia/Manila` (ADR 035 item 2).
- Lists follow 02 §2. `page[size]` max is 100. Sort fields are whitelisted. Every list response has `meta.totals` over the whole filtered set.
- Unknown request fields → 422. Every route declares a permission (AC-01).
- No cross-module joins or models. Reporting uses Contracts only (Deptrac).
- Exports: re-auth, a reason (5–255 chars), audited, VAL-06 guard, ≤ 100,000 rows, 10/hour/user, 24 h expiry, owner-only (404 for anyone else).
- PDF footer: `Exported by {user} {timestamp} — Confidential`.
- Performance: the 1-year daily summary and by-product queries take < 1 s; each widget takes < 200 ms.
- UI: 320 px and up, 44 px targets, WCAG 2.2 AA, keyboard-operable tables, and print fits A4 landscape.
- Migrations live in `backend/modules/Reporting/Database/Migrations/2026_12_07_0000NN_reporting_*.php` and match 01b §6.7 exactly (with ADR 035 item 9's hours columns).

## Review Focus

1. **A sale completed at 23:30 Manila (15:30 UTC) or at 00:30 Manila (16:30 UTC the day before)** lands on the Manila date. Test it in Task 3.
2. **A refund on a later day than its sale** adds to the refund date's row and leaves the sale date's net unchanged. A void reverses the sale-date row. Test it in Task 3.
3. **A supervisor exporting or printing with no terminal filter** gets only their terminals' rows. A supervisor with no terminals gets an empty report, not every terminal. Test it in Task 7 (reports) and Task 10 (export).
4. **A user's queued export finishes after the 24 h purge window or after their re-auth expires** still downloads only within 24 h. The worker never needs the user's session. Test it in Task 10.
5. **A CSV cell from a product or employee name starting with `=`, `+`, `-`, `@`, tab or CR** is escaped. Names containing commas, quotes or newlines round-trip. Test it in Task 10.

---

## File map

**Backend, Reporting (new):**
- `Database/Migrations/*` — the 10 tables.
- `Domain/` — `SalesDay` (aggregation maths from a SaleView), `ManilaDate`, `AccessReview` (entity and rules), `ExportFormat`, `DateRange`.
- `Application/Projections/` — `SalesProjector`, `PayrollProjector`, `HeadcountProjector`, `ProcessedEvents`, `Rebuilder`, `Reconciler`.
- `Application/Reports/` — one query class per report group: `EmployeeReports`, `PayrollReports`, `SalesReports`, `SalesScope`.
- `Application/Exports/` — `ExportRegistry`, `ExportDefinition`, `RequestExport`, `RunExport` (job), `ExportFiles`, `PurgeExports`.
- `Application/AccessReviews/` — `AccessReviews`.
- `Application/Widgets/` — `TodaySalesWidget`, `TopProductsWidget`, `PayrollStatusWidget`, `HeadcountWidget`, `PendingActionsWidget`.
- `Infrastructure/Console/` — `RebuildCommand`, `ReconcileCommand`, `PurgeExportsCommand`, `HeadcountSnapshotCommand`, `DemoDataCommand`.
- `Infrastructure/Listeners/` — `ProjectSale`, `ProjectVoid`, `ProjectRefund`, `ProjectPayRun`, `ProjectHeadcount`.
- `Http/` — `EmployeeReportsController`, `PayrollReportsController`, `SalesReportsController`, `AccessReviewsController`, `ExportsController`, FormRequests and `routes.php`.
- `Contracts/Events/ExportReady.php`.

**Backend, other modules** (additive contract methods and adapters only):
- Sales: `SalesReader`, `DatabaseSalesReader`, `SaleQueries` (scope).
- Payroll: `PayrollReader`, `PayEntrySummary`.
- Employees: `EmployeeDirectory`, new `EmployeeExportRows`, removing the export route.
- Identity: new `AccessReviewSource`; seeder permissions.
- Audit: new `AuditTrailExport`, removing the export route.

**Infra/docs:**
- `docker-compose.yml` (queue and scheduler), `config/filesystems.php` (`exports` disk), `config/reporting.php`, `routes/console.php` (schedule).
- `infra/db/grants.sql` (no new append-only tables).
- `docs/openapi.yaml`, 01b §6.7, data inventory, module README.

**Frontend:**
- `src/modules/reports/`:
  - `register.js`, `reports-hub-page.js`, `report-scaffold.js`, `date-presets.js`, `svg-chart.js`, `print-view.js`, `export-dialog.js`, `export-watch.js`;
  - one page per report group: `employee-reports-page.js`, `payroll-reports-page.js`, `sales-reports-page.js`, `access-review-page.js`, `access-reviews-page.js`, `exports-page.js`;
  - the widgets in `widgets.js`.
- `src/styles/print.css` (A4 landscape report rules).
- People and Audit export dialogs switch to the pipeline.
- e2e: `e2e/reports.spec.js`.

---

### Task 1: Schema, config, permissions and the compose worker

**Files:**
- Create: `backend/modules/Reporting/Database/Migrations/2026_12_07_000001…000010_reporting_create_*.php`, `backend/config/reporting.php`, `backend/modules/Reporting/Tests/Feature/Schema/Spec11SchemaTest.php`
- Modify:
  - `project-prompt-specs/01b-database-standard.md` §6.7 (hours columns on `rpt_payroll_entries`);
  - `backend/config/filesystems.php` (an `exports` disk: the s3 driver, bucket `env('AWS_EXPORTS_BUCKET')`, falling back to the media bucket's MinIO settings, root `exports`);
  - `IdentitySeeder::PERMISSIONS`: `reports.sales_all` → SUPER_ADMIN, ADMIN, AUDITOR; `sales.read_discount_references` (module `sales`) → SUPER_ADMIN, ADMIN, AUDITOR;
  - `docker-compose.yml` (services `queue`: `php artisan queue:work --tries=3 --backoff=5`; `scheduler`: `php artisan schedule:work`; same image, env and volumes as `php`);
  - `AuthorizationMatrixTest` (the two new permissions).

**Interfaces:**
- Produces:
  - `config('reporting.timezone') = 'Asia/Manila'`, `reporting.export_max_rows = 100000`, `reporting.print_max_rows = 5000`, `reporting.export_ttl_hours = 24`, `reporting.access_review_interval_days = 90`;
  - Eloquent records in `Reporting/Infrastructure/Persistence/` named `SalesDailyRow`, `SalesProductDailyRow`, `SalesDiscountDailyRow`, `SalesPaymentDailyRow`, `PayrollEntryRow`, `HeadcountDailyRow`, `ProcessedEventRow`, `ExportRecord`, `AccessReviewRecord`, `AccessReviewItemRecord`.

- [ ] **Step 1:** Write `Spec11SchemaTest`, with one test per table asserting columns, types, nullability, PK and indexes from 01b §6.7 (read `information_schema` like `Spec10SchemaTest`). Include `rpt_payroll_entries.basic_hours_x100 INT UNSIGNED` and `uq_rpt_access_review_items_review_id_user_ulid`.
- [ ] **Step 2:** Run `make test` filtered to `Spec11SchemaTest`. Expect FAIL: the tables are missing.
- [ ] **Step 3:** Write the migrations, the config, the disk, the seeder entries and the compose services. Edit 01b.
- [ ] **Step 4:** Run `Spec11SchemaTest`, `SchemaLintTest`, `MigrationRoundTripTest` and `AuthorizationMatrixTest`. Expect PASS. Run `make ci-migrations`. Expect a green round trip.
- [ ] **Step 5:** Commit: `feat(reporting): rpt_ tables, exports disk, scope permissions, queue and scheduler containers`.

### Task 2: Source contract additions (Sales, Payroll, Employees, Identity, Audit)

**Files:** each module's `Contracts/` and its Infrastructure adapter. Tests go in `<Module>/Tests/Feature/Contracts/*ReaderSpec11Test.php`.

**Interfaces (Produces):**
- `SalesReader`:
  - `refund(string $refundUlid): ?array` (shape as one item of `refunds()`, plus `sale_completed_at`);
  - `totals(string $fromUtc, string $toUtc): array{sale_count:int, gross_centavos:int, discount_centavos:int, net_centavos:int, void_count:int, refund_centavos:int}` (non-voided sales by `completed_at`; refunds by `refunded_at`);
  - `openShifts(?array $terminalUlids): list<ShiftView>`;
  - `transactions(SalesQuery $q): SalesPage`;
  - `voidsAndRefunds(SalesQuery $q): SalesPage`;
  - `readings(SalesQuery $q): SalesPage`;
  - `paymentReferences(SalesQuery $q): SalesPage`;
  - `discountLines(SalesQuery $q, bool $revealReferences): SalesPage`;
  - `hourly(string $fromUtc, string $toUtc, ?array $terminalUlids, string $timezone): list<array{weekday:int, hour:int, sale_count:int, net_centavos:int}>`.
- `Sales\Contracts\SalesQuery` (readonly DTO):
  - `fromUtc`, `toUtc`;
  - `?list<string> terminalUlids` (null = all);
  - filters `profileUlid`, `cashierUserUlid`, `productContains`, `discountCode`, `status`, `receiptNo`;
  - `sort` (`list<array{field,dir}>`), `pageNumber`, `pageSize`.
- `Sales\Contracts\SalesPage`: `rows` (`list<array>`), `total`, `totals` (`array<string,int>`).
- `PayEntrySummary` gains `basicHoursX100`, `honorariumHoursX100` and `otherHoursX100`.
- `PayrollReader`:
  - `runsInStatus(string $status): list<PayRunSummary>`;
  - `runForDate(string $payrollGroup, string $date): ?PayRunSummary` (the period containing the date).
- `EmployeeDirectory`:
  - `roster(): list<array{ulid, department_ulid, employment_status, status, date_hired, date_separated}>`;
  - `report(array $filters, list<array{field,dir}> $sort, int $page, int $size): array{rows, total}`, with the rows as Spec 11 §3.1 columns, without `account_linked`;
  - `governmentIds(list<string> $ulids, bool $reveal): array<string, array{sss:?string, tin:?string, philhealth:?string, pagibig:?string}>`, masked unless `$reveal`.
- `Employees\Contracts\EmployeeExportRows`:
  - `count(array $filters, bool $mayFindByGovernmentId): int`;
  - `rows(array $filters, list<string> $columns, bool $mayFindByGovernmentId): iterable<array<string,string>>`.
- `Identity\Contracts\AccessReviewSource::snapshot(): list<array{user_ulid, username, display_name, status, roles:list<string>, permission_count:int, privileged:bool, mfa_enrolled:bool, last_login_at:?string, employee_ulid:?string, last_role_change_at:?string}>`.
- `Audit\Contracts\AuditTrailExport`:
  - `count(array $filter): int`;
  - `rows(array $filter): iterable<array<string,string>>` (the current `ExportAuditLogs::COLUMNS`).

- [ ] **Step 1:** Write failing tests, one per method. Key assertions:
  - `totals` excludes voided sales and counts refunds by `refunded_at`.
  - `transactions` with `terminalUlids: []` returns no rows; `productContains: 'ado'` matches a line named "Adobo"; `totals['net_centavos']` sums the whole filtered set, not just the page.
  - `discountLines(…, false)` returns references as `•••-•••-123`.
  - `hourly` puts a sale at 2026-11-02T16:30Z in weekday 1 (Tuesday, ISO), hour 0 for Asia/Manila.
  - `governmentIds(…, false)` is masked.
  - `AccessReviewSource::snapshot()` sets `last_role_change_at` = max `iam_user_roles.granted_at`.
- [ ] **Step 2:** Run each module's new tests. Expect FAIL.
- [ ] **Step 3:** Implement the adapters inside each module.
  - `EmployeeExportRows` reuses `ExportEmployees`'s row writer logic, moved into `Employees/Infrastructure/EmployeeExportAdapter.php`.
  - `AuditTrailExport` reuses `ExportAuditLogs`'s reader and chunking.
- [ ] **Step 4:** Run the tests and `make analyse` (Deptrac). Expect PASS.
- [ ] **Step 5:** Commit: `feat(contracts): report queries on Sales, Payroll, Employees, Identity and Audit for Spec 11`.

### Task 3: Sales projections (domain maths, listeners, idempotency)

**Files:**
- Create:
  - `Reporting/Domain/ManilaDate.php`: `ManilaDate::of(string $utcIso, string $tz): string` (Y-m-d);
  - `Reporting/Domain/SalesDay.php`;
  - `Reporting/Application/Projections/{ProcessedEvents,SalesProjector}.php`;
  - `Reporting/Infrastructure/Listeners/{ProjectSale,ProjectVoid,ProjectRefund}.php`.
- Tests: `Reporting/Tests/Unit/SalesDayTest.php`, `Reporting/Tests/Feature/Projections/SalesProjectionTest.php`.

**Interfaces:**
- `SalesDay::completed(SaleView $s, string $date): SalesDelta` and `SalesDay::voided(SaleView $s, string $date): SalesDelta` (negated amounts, `void_count +1`, `void_centavos +amount_due`).
- `SalesDay::refunded(SaleView $s, array $refund, string $date): SalesDelta`.
- `SalesDelta` holds keyed row increments for the 4 tables.
- `ProcessedEvents::once(string $factUlid, string $listener, callable $apply): bool` inserts the marker and runs `$apply` in one transaction. It returns false on a duplicate.
- `SalesProjector::apply(SalesDelta $d): void` upserts with `INSERT … ON DUPLICATE KEY UPDATE col = col + VALUES(col)`.
- Listener names: `sales.completed`, `sales.voided`, `sales.refunded`. Each listener implements `ShouldQueue` with `$afterCommit = true` and `$tries = 3`.

- [ ] **Step 1:** `SalesDayTest`:
  - a 2-line cash sale (gross 30000, discount 2000 SENIOR on a vat_exempt line, cash tendered 50000, change 22000) gives a daily row with `sale_count 1`, `net 28000`, and a payment row CASH `amount 28000`;
  - `voided()` negates it;
  - a refund of 1 unit of line 1 gives `refund_centavos` on the refund date and product `refund_qty 1`.
- [ ] **Step 2:** `SalesProjectionTest`, through the real Sales use cases with the queue `sync`:
  - completing a sale at `2026-11-02T16:30:00Z` creates `rpt_sales_daily.date = 2026-11-03`;
  - dispatching the same `SaleCompleted` twice leaves `sale_count = 1`;
  - a void the same day leaves `sale_count 0`, `void_count 1`;
  - a refund 2 days later adds to that day's row and the original date's `net_centavos` is unchanged.
- [ ] **Step 3:** Run both tests. Expect FAIL.
- [ ] **Step 4:** Implement, and register the listeners in `Reporting/ModuleServiceProvider` (`Event::listen`).
- [ ] **Step 5:** Run them. Expect PASS. Commit: `feat(reporting): sales projections with fact-keyed idempotency`.

### Task 4: Payroll and headcount projections

**Files:**
- Create: `Application/Projections/{PayrollProjector,HeadcountProjector}.php`, `Infrastructure/Listeners/{ProjectPayRun,ProjectHeadcount}.php`, `Infrastructure/Console/HeadcountSnapshotCommand.php` (`reporting:headcount-snapshot`).
- Tests: `Tests/Feature/Projections/PayrollProjectionTest.php`, `HeadcountProjectionTest.php`.

**Interfaces:**
- `PayrollProjector::projectRun(string $runUlid): void` inserts one `rpt_payroll_entries` row per entry with snapshots and hours. Each entry is guarded by `ProcessedEvents::once($entryUlid, 'payroll.released', …)`.
- `HeadcountProjector::recompute(string $date): void` replaces that date's rows from `EmployeeDirectory::roster()`. Employed on D means `date_hired <= D` and (`date_separated` null or `>= D`); the `status` dimension is `employment_status`.
- The listeners: `ProjectPayRun` on `PayRunReleased`; `ProjectHeadcount` on the 3 employee events (today's Manila date).

- [ ] **Step 1:** Tests:
  - releasing a run of 3 entries creates 3 rows whose `net_centavos` sum equals the run's `net_centavos`;
  - a duplicate event adds nothing;
  - registering an employee hired today gives today's `hires 1` and `headcount +1`;
  - archiving with `date_separated` today gives `separations 1`.
- [ ] **Step 2:** Run them. Expect FAIL.
- [ ] **Step 3:** Implement. Schedule `reporting:headcount-snapshot` daily at 00:05 Manila in `routes/console.php`.
- [ ] **Step 4:** Run them. Expect PASS. Commit: `feat(reporting): payroll entry and headcount projections`.

### Task 5: Rebuild and reconciliation commands

**Files:**
- Create: `Application/Projections/{Rebuilder,Reconciler}.php`, `Infrastructure/Console/{RebuildCommand,ReconcileCommand}.php`.
- Tests: `Tests/Feature/Projections/RebuildTest.php`, `ReconcileTest.php`.

**Interfaces:**
- `reporting:rebuild {projection : sales|payroll|headcount|all} {--from=} {--to=}`, with Manila dates (default: the last 90 days).
- `Rebuilder::sales(string $date)` deletes the 4 sales tables' rows and the markers of facts dated D, then replays `SalesReader::sales()` and `refunds()` for D's UTC bounds through the same `SalesDay` and `ProcessedEvents` path.
- `reporting:reconcile {--date=}` (default yesterday) returns exit code 1 on a mismatch. It runs daily at 01:00 Manila.

- [ ] **Step 1:** `RebuildTest`:
  - after 20 sales, 2 voids and 2 refunds projected live, take a snapshot of all 4 tables (ordered `SELECT *`);
  - run `reporting:rebuild all --from --to`;
  - the rows are identical (`toEqual` on the serialized arrays), and a rebuild followed by re-dispatching an old `SaleCompleted` changes nothing.
- [ ] **Step 2:** `ReconcileTest`:
  - a clean day exits 0 and writes audit `reporting.reconciled` with outcome success;
  - after manually adding 1 centavo to a row, it exits 1, logs `reporting.reconciliation_mismatch` at error level and writes the audit with outcome `failed`.
- [ ] **Step 3:** Run both. Expect FAIL. **Step 4:** Implement. **Step 5:** Run them. Expect PASS. Commit: `feat(reporting): rebuild and nightly reconciliation`.

### Task 6: Report scaffolding (date ranges, scope, totals) and employee reports

**Files:**
- Create:
  - `Domain/DateRange.php`: `DateRange::fromQuery(?string $preset, ?string $from, ?string $to, \DateTimeImmutable $now, string $tz)`. Presets: `today`, `this_cutoff`, `this_month`, `last_month`, `custom`. Custom is at most 366 days, otherwise `INVALID_QUERY_PARAMETER`.
  - `Application/Reports/{SalesScope,EmployeeReports}.php`, `Http/{EmployeeReportsController,routes}.php`.
- Tests: `Tests/Unit/DateRangeTest.php`, `Tests/Feature/Reports/EmployeeReportsTest.php`.

**Interfaces:**
- `SalesScope::terminals(): ?list<string>` returns null when the user holds `reports.sales_all`, otherwise `CatalogReader::terminalsForUser`.
- `SalesScope::assertTerminal(?string $ulid): void` throws `Forbidden('TERMINAL_OUT_OF_SCOPE')`.
- `GET /reports/employees/list`: the 07 filters plus `account_linked` from `UserAccounts::linkedAccounts`.
- `GET /reports/employees/headcount?preset|from|to&filter[department]`: series per date and department, with `meta.totals {hires, separations, headcount_end}`.

- [ ] **Step 1:** Tests:
  - `this_cutoff` on 2026-11-20 gives 2026-11-16..2026-11-30;
  - 2026-11-03 gives 2026-11-01..2026-11-15;
  - the list returns `meta.totals.count` = the filtered total;
  - an HR user gets 200; a cashier gets 403.
- [ ] **Step 2:** Run them. Expect FAIL. **Step 3:** Implement. **Step 4:** Run them. Expect PASS. Commit: `feat(reporting): date ranges, sales scope, employee reports`.

### Task 7: Sales reports (12 endpoints) and the Spec 09 scope fix

**Files:**
- Create: `Application/Reports/SalesReports.php`, `Http/SalesReportsController.php`.
- Modify: `Sales/Application/SaleQueries.php::visible()` (scope via `reports.sales_all` and the user's terminals).
- Tests: `Tests/Feature/Reports/SalesReportsTest.php`, `Sales/Tests/Feature/SaleScopeTest.php`.

**Interfaces:**
- Each endpoint takes `preset|from|to` plus filters, and returns rows and `meta.totals`.
- `daily` (projection; average ticket = `divRoundHalfUp(net, sale_count)`).
- `by-product`, `by-page` and `by-profile` include `share_ppm` = `divRoundHalfUp(net × 1_000_000, total_net)`.
- `by-cashier`, `by-terminal`, `discounts`, `payments` (projection plus `paymentReferences`), `transactions`, `voids-refunds`, `readings`, `heatmap`.

- [ ] **Step 1:** Tests:
  - the daily totals equal `SalesReader::totals()` for the range;
  - a supervisor assigned to T1 gets only T1 in every endpoint;
  - `filter[terminal]=T2` → 403 `TERMINAL_OUT_OF_SCOPE`;
  - a supervisor with no terminals gets empty data;
  - `GET /pos/sales/{T2 sale}` as that supervisor → 404;
  - discount references are masked for an Admin on screen;
  - the shares on by-product sum to 1,000,000 ± the number of rows.
- [ ] **Step 2:** Run them. Expect FAIL. **Step 3:** Implement. **Step 4:** Run them. Expect PASS. Commit: `feat(reporting): sales reports with supervisor terminal scope`.

### Task 8: Payroll reports

**Files:**
- Create: `Application/Reports/PayrollReports.php`, `Http/PayrollReportsController.php`.
- Test: `Tests/Feature/Reports/PayrollReportsTest.php`.

**Interfaces:**
- `register?run_id=` filters by employee, department name or position title.
- `history?employee_id=` lists the payslips with YTD totals.
- `remittances?month=YYYY-MM` lists per-employee SSS, PhilHealth, Pag-IBIG and tax, with masked gov IDs via `governmentIds(…, false)`.
- `ytd?year=` gives gross, `non_taxable_contributions_centavos` (= SSS + PhilHealth + Pag-IBIG), taxable and tax withheld.

- [ ] **Step 1:** Tests:
  - the remittance `meta.totals` for a month equals `PayrollReader::remittance(month start, month end)`;
  - gov IDs are masked even for a holder of `employees.read_sensitive`;
  - the register totals equal the run's totals;
  - an Auditor gets 200 and HR gets 403.
- [ ] **Step 2:** Run them. Expect FAIL. **Step 3:** Implement. **Step 4:** Run them. Expect PASS. Commit: `feat(reporting): payroll register, history, remittances, YTD`.

### Task 9: Access review

**Files:**
- Create: `Domain/AccessReview.php`, `Application/AccessReviews/AccessReviews.php`, `Http/AccessReviewsController.php`.
- Tests: `Tests/Unit/AccessReviewTest.php`, `Tests/Feature/AccessReviewsTest.php`.

**Interfaces:**
- `GET/POST /reports/access-reviews`; `GET/PATCH /reports/access-reviews/{id}` (`If-Match`; body `{items: [{user_id, decision: keep|change|disable, comment?}]}`, at most 100 items).
- `POST /reports/access-reviews/{id}/sign-off` (`reauth`).
- Errors: `ACCESS_REVIEW_IN_PROGRESS` (409), `ACCESS_REVIEW_SIGNED_OFF` (409), `ACCESS_REVIEW_SELF_DECISION` (422), `ACCESS_REVIEW_INCOMPLETE` (422), `ACCESS_REVIEW_COMMENT_REQUIRED` (422).
- Item JSON includes `flags: ['separated_employee']`.
- Audit actions: `access_review.started`, `access_review.items_decided`, `access_review.signed_off`.

- [ ] **Step 1:** Tests:
  - an active user linked to a separated employee is flagged;
  - a second start gets 409;
  - the Auditor deciding their own item gets 422;
  - signing off with a pending item gets 422;
  - sign-off without re-auth gets 401/428 (as the reauth middleware answers);
  - after sign-off, PATCH gets 409 and the rows are unchanged;
  - a stale `If-Match` gets 412.
- [ ] **Step 2:** Run them. Expect FAIL. **Step 3:** Implement. **Step 4:** Run them. Expect PASS. Commit: `feat(reporting): access review with sign-off`.

### Task 10: Export pipeline, and the interim exports migrated

**Files:**
- Create: `Application/Exports/{ExportDefinition,ExportRegistry,RequestExport,RunExport,ExportFiles,PurgeExports}.php`, `Http/ExportsController.php`, `Contracts/Events/ExportReady.php`, `Infrastructure/Console/PurgeExportsCommand.php`.
- Modify: remove `GET /employees/export` and `POST /audit-logs/export` with their controllers' methods and tests; move their behaviour tests to the pipeline.
- Tests: `Tests/Feature/Exports/ExportPipelineTest.php`.

**Interfaces:**
- `ExportDefinition { key, permission, columns, sensitiveColumns: array<string,string permission>, count(params, scope): int, rows(params, columns, scope): iterable }`.
- Report keys: every report in §6 (`sales.transactions`, …, `payroll.remittances`), plus `employees.directory`, `audit.logs` and `access.review`.
- `POST /reports/exports {report, params, format: csv|pdf, reason, columns?}` (`reauth`, `throttle:exports`) → 202 with the export resource.
- `GET /reports/exports` (own only), `GET /reports/exports/{id}`, `GET /reports/exports/{id}/download`.
- `RunExport` runs as the requester's scope captured at request time (terminal list and reveal flags stored in `params._scope`, never trusted from the client).
- `PurgeExports` runs hourly.

- [ ] **Step 1:** Tests:
  - no re-auth → the reauth refusal;
  - no reason → 422;
  - 100,001 counted rows → 422 `EXPORT_TOO_LARGE`;
  - the 11th export in an hour → 429;
  - a product named `=SUM(A1)` appears in the CSV as `'=SUM(A1)`;
  - a name with a comma, quotes and a newline round-trips through `str_getcsv`;
  - the audit row has the report, params and `row_count`;
  - user B downloading A's export → 404;
  - after `travel(25)->hours()` and `reporting:purge-exports`, the file is gone and the download → 404;
  - a supervisor's export holds only their terminals;
  - an export with the `sss` column without permission → 403;
  - `ExportReady` is dispatched;
  - `format: pdf` with ≤ 5,000 rows → ready, no file key; more → 422.
- [ ] **Step 2:** Run them. Expect FAIL. **Step 3:** Implement. **Step 4:** Run them. Expect PASS; the old export tests are removed or ported. Commit: `feat(reporting): queued export pipeline; audit and employee exports move to it`.

### Task 11: Dashboard widgets

**Files:**
- Create: `Application/Widgets/{TodaySales,TopProducts,PayrollStatus,Headcount,PendingActions}Widget.php`.
- Modify: `ModuleServiceProvider` (registration order: these after `security` and `system`).
- Test: `Tests/Feature/WidgetsTest.php`.

**Interfaces:**
- Widget keys and permissions:
  - `today_sales` (`reports.sales`): `{net_centavos, sale_count, avg_ticket_centavos, last_week_net_centavos, open_shifts}`;
  - `top_products` (`reports.sales`): `{items: [{name, net_centavos}] ≤5}`;
  - `payroll_status` (`reports.payroll`): `{period_code, status, gross_centavos, net_centavos, awaiting_my_approval}`;
  - `headcount` (`reports.employees`): `{active, hires, separations}`;
  - `pending_actions` (`dashboard.view`): `{items: [{kind, count, href}]}`.

- [ ] **Step 1:** Tests:
  - a Cashier (no `dashboard.view` widgets beyond security) sees no sales widgets;
  - a Supervisor sees `today_sales` scoped to their terminals;
  - each widget's `data()` finishes in < 200 ms on the 1-year dataset (time with `hrtime`).
- [ ] **Step 2:** Run them. Expect FAIL. **Step 3:** Implement. **Step 4:** Run them. Expect PASS. Commit: `feat(reporting): dashboard widgets`.

### Task 12: Demo dataset, reconciliation acceptance and performance

**Files:**
- Create: `Infrastructure/Console/DemoDataCommand.php` (`reporting:demo-data {--seed=11}`), `Tests/Feature/Acceptance/ReconciliationAcceptanceTest.php`, `Tests/Feature/Acceptance/ReportPerformanceTest.php`.

- [ ] **Step 1:** The acceptance test runs `reporting:demo-data` (90 days, 3 terminals, 2 profiles, 1,500 sales, about 3% voids and 4% refunds, and 6 released runs × 30 employees).
  - Every sales report's totals equal `SalesReader::totals()`.
  - Every payroll report's totals equal `PayrollReader::remittance()` over the same range.
  - The command refuses in `production`.
- [ ] **Step 2:** The performance test inserts 365 days × 3 × 2 × 5 daily rows and 365 × 2 × 60 product rows.
  - `daily` and `by-product` for the year take < 1000 ms.
  - `EXPLAIN` shows `key` not null and no `ALL` type on the projection table.
- [ ] **Step 3:** Run them. Expect FAIL. **Step 4:** Implement the command (the real use cases; the clock is frozen per sale). **Step 5:** Run them. Expect PASS. Commit: `test(reporting): seeded reconciliation and 1-year performance`.

### Task 13: OpenAPI and API docs

- [ ] Add every route from Spec 11 §6 to `docs/openapi.yaml`: schemas with `additionalProperties: false`, `meta.totals`, `If-Match`, the reauth note, rate class and examples. Remove the two interim export paths.
- [ ] Run `make ci-openapi`. Expect Spectral clean and no drift. Commit: `docs(openapi): Spec 11 reporting endpoints`.

### Task 14: Frontend scaffolding, hub, exports and widgets

**Files:**
- Create in `frontend/src/modules/reports/`:
  - `register.js` (routes under `/reports`, nav group "Reports");
  - `date-presets.js` (`presetRange(preset, today) → {from, to}`, mirroring `DateRange`);
  - `report-scaffold.js` (`renderReport(container, {title, endpoint, columns, filters, chart?, exportKey})`);
  - `svg-chart.js` (`barChart(points, {label})` and `lineChart`, building SVG elements with `createElementNS`, `role="img"` and an `aria-label` summary);
  - `print-view.js`, `export-dialog.js` (reason, column picker with sensitive columns, then `app-reauth-dialog`);
  - `export-watch.js` (polls every 5 s while pending, then toast and announce);
  - `exports-page.js`, `reports-hub-page.js`, `widgets.js`.
- Modify: `routes.js`, `main.js`, `styles/print.css` (`@page { size: A4 landscape; margin: 12mm }`, footer watermark), the people and audit export dialogs (to the pipeline).
- Tests: `*.test.js` beside each.

- [ ] **Step 1:** Vitest:
  - `presetRange('this_cutoff', '2026-11-20')` → `{from:'2026-11-16', to:'2026-11-30'}`;
  - the scaffold renders a totals footer from `meta.totals` and re-queries on sort;
  - the export dialog blocks submit without a reason and sends `columns` only when ticked;
  - export-watch stops polling when nothing is pending;
  - each widget renders money with `formatMoney`.
- [ ] **Step 2:** Run `make test` (JS). Expect FAIL. **Step 3:** Implement with design-system tokens; tables use `app-data-table layout="scroll"` with a `footer`. **Step 4:** Run them. Expect PASS. Commit: `feat(reports-ui): report scaffold, hub, exports and widgets`.

### Task 15: Report pages and the access review UI

**Files:** `employee-reports-page.js`, `payroll-reports-page.js`, `sales-reports-page.js` (tabs per report through `app-tabs`), `access-reviews-page.js`, `access-review-page.js`, with tests.

- [ ] **Step 1:** Vitest:
  - every sales tab calls its endpoint;
  - the heatmap renders 7×24 cells, each with a text value and the hour/day header;
  - the access review page disables decisions on the user's own row, requires a comment for change and disable, shows a "Disable in User Accounts" link to `/admin/users/{id}`, and sign-off opens re-auth.
- [ ] **Step 2:** Run them. Expect FAIL. **Step 3:** Implement. **Step 4:** Run them. Expect PASS. Commit: `feat(reports-ui): employee, payroll, sales and access review pages`.

### Task 16: e2e, reviews, docs and report

- [ ] `e2e/reports.spec.js`, in all 9 projects:
  - the supervisor scope;
  - export → ready → download, then another user gets 404;
  - access review start → decide → sign-off;
  - axe on every report page at phone, tablet and desktop sizes;
  - tables scroll inside their container at 320 px;
  - print emulation at A4 landscape has no horizontal overflow.
- [ ] Run `make ci` and the e2e. Everything must be green.
- [ ] Run the `security-review`, `database-review` and `accessibility-review` skills and fix their findings.
- [ ] Write `docs/reports/spec-11-reports-dashboard.md` (criteria with evidence, STRIDE, limitations, what Spec 12 needs). Update the progress file, the changelog, the Reporting README, the data inventory (rpt_ tables and exports), `modules/audit/action-catalog.js` (new actions) and the Obsidian notes.
- [ ] Commit, push, open the PR and merge when CI is green (the owner's standing instruction).
