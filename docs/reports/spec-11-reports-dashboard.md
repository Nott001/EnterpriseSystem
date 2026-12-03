# Spec 11 — Reports and dashboard: report

- **Branch:** `spec/11-reports-dashboard`, from `origin/main` after Spec 10. `main` was merged in again in commit `6bacfaa`. Merged into `main` by PR #14 after all six CI jobs passed, under the owner's standing approval.
- **Plan:** `docs/superpowers/plans/2026-12-03-spec-11-reports-dashboard.md` (16 tasks). The lead built it task by task, without subagents, as the owner asked.
- **Decisions:** ADR 035. The owner accepted every recommended answer from the grilling. The amendment "Task 12, item 20 as built" records that the seeded dataset is a test fixture, not a `reporting:demo-data` command.
- **Date:** 2026-12-03

## 1. Acceptance criteria

| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | On the seeded dataset (90 days, 3 terminals, 2 profiles, 1,500 sales with voids and refunds; 6 released runs for 30 employees), every report's totals equal the source modules' totals | ✅ | `Tests/Feature/Support/DemoDataset.php` builds the dataset through the real POS and payroll endpoints. `Acceptance/ReconciliationAcceptanceTest.php` "reconciles every report with the source modules on the 90-day dataset" (group `acceptance`, about 85 s; it runs in the default suite). It checks the sales reports against `SalesReader` and the payroll reports against `PayrollReader`. |
| 2 | `reporting:rebuild` matches the live listeners; a replayed event doesn't double-count | ✅ | `Projections/RebuildAndReconcileTest.php` "rebuilds exactly the rows the live listeners wrote, and skips a late event for a rebuilt sale". `Projections/SalesProjectionTest.php` "projects a sale on its Manila date, once, when the event comes twice". `rpt_processed_events` keys each event and listener. |
| 3 | A 1-year daily summary and sales by product each respond in under 1 s, with indexes checked by `EXPLAIN` | ✅ | `Acceptance/ReportPerformanceTest.php`. "reads a month of the projections through their primary keys, not a table scan" runs in the default suite. The timing test runs in group `benchmark`. |
| 4 | A Supervisor sees only their assigned terminals | ✅ | `Reports/SalesReportsTest.php` "limits a supervisor to the assigned terminals in every sales report": another terminal gets 403 `TERMINAL_OUT_OF_SCOPE`. The widgets are scoped too (`WidgetsTest.php`), and so is `GET /pos/sales`. e2e: `reports.spec.js` checks the 403 in all 9 projects. |
| 5 | A month's remittance totals equal the sum of released entries' contributions; government IDs are masked unless revealed with permission | ✅ | `Reports/PayrollReportsTest.php` "totals the remittances as the payroll module does, with government IDs masked even for read_sensitive holders". `Exports/` "puts plain government IDs in a remittance export only for a holder who ticks them". |
| 6 | Exports need re-auth and a reason, are audited, escape formula cells, expire after 24 h, and are 404 to another user | ✅ | `Exports/ExportPipelineTest.php` (13 tests): re-auth and reason, audit of the report, filters, columns and row count, owner-only reads, the 24 h purge, guarded cells, the row limit, and the permission re-check added in the security review. e2e: `reports.spec.js` runs a CSV export end to end and checks another user's 404. |
| 7 | The access review flags an active account linked to a separated employee; sign-off stores an immutable record | ✅ | `AccessReviewsTest.php` "flags active accounts linked to separated or missing employees" and "signs off only when every item is decided, and never changes afterwards". e2e: the review is started, decided and signed off with a step-up in the UI. |
| 8 | The dashboard shows only permitted widgets; each widget query takes under 200 ms | ✅ | `DashboardTest.php` (widgets per role), `WidgetsTest.php`, and the `benchmark` timing test above. |
| 9 | Authorization matrix extended; axe clean; tables keyboard accessible; print views fit A4 landscape | ✅ | `AuthorizationMatrixTest` covers every Spec 11 route for every role. The e2e baseline (axe WCAG 2.0–2.2 A/AA, 44 px targets, no sideways scroll) passes on every report page and every sales tab. Tables use `app-data-table` with sortable header buttons. The print view is checked at A4 landscape (1032 × 703 CSS px) with print media and no overflow. |

## 2. Controls

| Control | Status | Evidence |
|---|---|---|
| AC-01 Function level | ✅ | `reports.sales`, `reports.employees`, `reports.payroll` and `audit.read` are checked on the server for every route; the matrix test covers them. |
| AC-03 Object level | ✅ | Exports are owner-only (404 otherwise). Sales are scoped to a Supervisor's terminals (403). |
| Least privilege | ✅ | Sensitive export columns need their own permission and an explicit tick. Since the security review, a file or print view is served only while its owner still holds those permissions. |
| AUTH-07 Step-up | ✅ | Every export and the access review sign-off. |
| VAL-06 CSV injection | ✅ | Cells that start with `=`, `+`, `-`, `@`, a tab or a carriage return are prefixed with `'`. |
| LOG-01/03 Audit | ✅ | `report.exported`, `report.export_downloaded`, `access_review.started`, `access_review.items_decided`, `access_review.signed_off`, `reporting.reconciled`. The audit log page lists them in its filters. |
| LOG-04 No PII in logs | ✅ | Report rows are never logged. Reconcile mismatches log counts and amounts per terminal and day, without personal data. |
| Retention | ✅ | Export files are deleted 24 hours after they are ready (`reporting:purge-exports`, hourly). |
| Immutability | ✅ | A signed-off access review refuses every change (409). |

## 3. Test and analysis output (summarised)

Local runs of `make ci`, with `RATE_LIMIT_API_PER_MINUTE=120` as CI sets it:

- **PHP (`ci-php`):** Pint, PHPStan level 8 and Deptrac clean. Pest: 1,690 passed, including the 90-day reconciliation acceptance test. Coverage of Domain and Application is 95.6 % (minimum 80 %).
- **JS (`ci-js`):** ESLint, Prettier and `tsc` clean. Vitest passed in 67 files. Build within the size budget.
- **OpenAPI (`ci-openapi`):** Spectral clean. `api:drift`: "No drift: 173 operations match the OpenAPI document."
- **Migrations and security:** `ci-migrations` and `ci-security` passed. Gitleaks ran on every commit.
- **Playwright, full matrix:** 595 passed, 27 skipped and 9 failed, in 39 minutes. All 9 failures were the same new test: it sent an export without a reason and expected 422, but the step-up is checked first (401). The test now completes the step-up first.
- **Playwright rerun, after the fixes:** `employees.spec.js` and `reports.spec.js` passed in all 9 projects (64 tests, 14 minutes). The first rerun found a real fault: once the headcount report had data, its page scrolled sideways at 320 and 390 px. The report's grid column took the table's full width. It is now `minmax(0, 1fr)`, so the table scrolls inside its own wrapper.
- **Benchmark group:** excluded from the default suite (ADR 030 item 15); `make bench` runs it.

- **GitHub CI, first run on PR #14:** every job passed except the e2e. Both export tests timed out because no export ever became ready. CI builds `.env` from `.env.example`, where `AWS_EXPORTS_BUCKET=` is empty, and Laravel reads an empty value as `""`, not as missing. The fallback to `AWS_BUCKET` therefore never applied, and every export job failed. The owner's local `.env` has no such key, so local runs passed. The config now uses `env('AWS_EXPORTS_BUCKET') ?: env('AWS_BUCKET')`; the same mistake would have broken exports in any environment with the key set empty. The matrix now takes about 40 minutes, so the job's timeout went from 40 to 60 minutes. `make e2e` restarts the worker after the database reset, and CI prints the worker's log on failure.

- **GitHub CI, second run:** the exports passed. The access review test failed in the last two projects. By then there were more than 100 accounts, but the review page and the test saved decisions in calls of 200, while the server takes at most 100 per call. A real reviewer with more than 100 accounts would have hit the same error. The page now sends calls of 100 (unit test "saves many decisions in calls of at most 100, the server limit"), and so does the test.

The GitHub CI run on the pull request is the record for every gate.

## 4. Reviews

### Security review

**Summary:** low residual risk after one fix.

| # | Severity | Finding | Fix |
|---|---|---|---|
| 1 | 🟡 Medium | An export file or print view stayed readable for up to 24 hours after its owner lost the report's permission or a sensitive column's permission. | Fixed. `ExportsController::assertStillAllowed` re-checks both on every download and rows read (403 otherwise). Test: "stops serving an export once its owner no longer holds the report's permission". |
| 2 | 🟢 Low | The CSV row limit (100,000) bounds memory and time. A user could still queue 10 large exports an hour. | Accepted. The limiter allows 10 an hour per user, and the job writes rows to the file as it reads them. |

Handled well:
- Every report query uses bound parameters. Sort fields come from allow-lists, and SQL fragments come only from class constants.
- The export scope is captured when the export is requested, so a later change of terminals can't widen it.
- Files live on a private disk under the owner's ID, with server-generated names. There is no client-supplied path.
- Government IDs and discount references are never copied into a projection.
- All report responses send `Cache-Control: no-store`.

### Database review

**Summary:** sound. No changes needed.

- Every projection has a natural composite primary key that matches its upsert, so a replay can't create duplicates.
- The secondary indexes match the profile, cashier, product, employee and run filters. `EXPLAIN` confirms a range read on the key for a month and for a year.
- Money is in integer centavos and hours in `x100` integers. Times are UTC, and business dates are Manila `DATE`s.
- `rpt_access_review_items` has a foreign key to its review and a unique key per review and user. Every read of an export filters by `user_ulid` (indexed with `created_at`). The purge uses `(status, expires_at)`.
- 🟢 Low: `rpt_access_reviews.status` and `rpt_exports.status` are checked in code, not with a CHECK constraint. This follows the project's convention (01b), so no change.

### Accessibility review

**Summary:** no blocking issues. Four minor fixes made.

| # | Issue | WCAG | Fix |
|---|---|---|---|
| 1 | In the access review, each row's Decision and Comment fields had the same label. | 2.4.6, 4.1.2 | The labels now name the account ("Decision for Ana Admin"). |
| 2 | My exports had many "Download" and "Open print view" buttons with the same name. | 2.4.4 | Each has an `aria-label` naming the report and when it was requested. |
| 3 | The disabled Start review button explained itself only in a `title` tooltip. | 3.3.2 | A visible note explains that a review is in progress. |
| 4 | An export's ready message was announced twice (toast and live region). | 4.1.3 | Only the toast stack's live region announces it. |

Already in place: charts are `role="img"` with a text summary, and their numbers are always in the table. The heatmap is a real table with row and column headers. Sorting is by header buttons with `aria-sort`. Wide tables scroll in their container or become cards. Focus is visible, and targets are at least 44 px.

## 5. Threat model (STRIDE, the new surface)

| Threat | Where | Mitigation |
|---|---|---|
| Spoofing | Export download links | The session cookie is required; there are no signed public URLs. |
| Tampering | Projections | They are written only by queued listeners and `reporting:rebuild`. The nightly reconcile compares them with the sources and audits any mismatch. |
| Repudiation | Exports, access reviews | Every request, download, decision and sign-off is audited with the actor and a reason. |
| Information disclosure | Exports, payroll reports | Owner-only files, the permission re-check, masked IDs by default, a watermark on print, a 24 h purge, and `no-store`. |
| Denial of service | Large reports and exports | 366-day maximum range, paging, row limits (100,000 CSV, 5,000 print), 10 exports an hour, and queued generation. |
| Elevation of privilege | Supervisor scope, access review | Terminal scope is enforced on the server. A reviewer can't decide their own account. Sign-off needs a step-up. |

## 6. Known limitations

- **Local rate-limit tests.** Two Pest tests (`answers the 121st authenticated request…` and `defines each named limiter…`) fail locally when the owner's `.env` sets `RATE_LIMIT_API_PER_MINUTE` to another value. CI sets 120 and they pass there. The `.env` was left as it is.
- **No demo-data command.** The 90-day dataset exists only as a test fixture (`DemoDataset`), per the ADR 035 amendment.
- **The print export is the browser's print.** There is no server-side PDF; the print view is laid out for A4 landscape.
- **A screen reader pass** (NVDA or VoiceOver) is still to do, as in earlier specs.
- **The timing checks** are in the `benchmark` group, which runs on demand (`make bench`), not in every CI run. The `EXPLAIN` check runs every time.

## 7. What later specs need

- **Spec 12 (compliance):** signed-off access reviews (`rpt_access_reviews`, `rpt_access_review_items`) are the evidence for the compliance pack. Retention for pay records and their projection (`rpt_payroll_entries`) follows the statutory period.
- **Every later module:** register exports in `ExportRegistry` (permissions, columns, sensitive columns with their reveal permission) instead of writing its own download endpoint. Listen for `ExportReady` if it needs to react.
- **Spec 13 (operations):** monitor the queue worker and the scheduler (projections, reconcile, purge and headcount snapshot depend on them), and alert on `reporting.reconciled` with a failed outcome.
