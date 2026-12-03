# Reporting module

- **Owns:** Read models (projections), report queries, exports, dashboard aggregation.
- **Tables:** `rpt_`
- **Built in spec:** 06 (dashboard), 11 (reports, exports, access reviews)
- **Published contracts:** `DashboardWidgetRegistry`, `DashboardWidget`, `Events\ExportReady`
- **Spec 06:** `GET /dashboard` (`dashboard.view`) returns the widgets the caller's permissions allow, in registration order. Built-in widgets: `security` (`self.profile`, from Identity's `AccountSecurity`) and `system` (`settings.read`: app version, the last audit chain verification, the failed-jobs count). Each widget's data is cached for 60 s under `dashboard:{user_ulid}:{key}`.

- **Spec 11 (ADR 035):**
  - **Projections:** `rpt_sales_daily`, `rpt_sales_product_daily`, `rpt_sales_discount_daily`, `rpt_sales_payment_daily`, `rpt_payroll_entries` and `rpt_headcount_daily`. Queued listeners on `SaleCompleted`, `SaleVoided`, `RefundIssued`, `PayRunReleased` and the employee events feed them after commit, once per event (`rpt_processed_events`). Business days are Asia/Manila. `reporting:rebuild {sales|payroll|headcount|all} --from --to` replays from the source modules; `reporting:reconcile --date` (nightly, 01:00 Manila) compares them and audits `reporting.reconciled`; `reporting:headcount-snapshot` runs at 00:05.
  - **Reports:** `GET /reports/sales/{transactions|daily|by-product|by-page|by-profile|by-cashier|by-terminal|discounts|payments|voids-refunds|readings|heatmap}` (`reports.sales`; a Supervisor sees only their terminals, another terminal is 403 `TERMINAL_OUT_OF_SCOPE`), `GET /reports/employees/{list|headcount}` (`reports.employees`), `GET /reports/payroll/{runs|register|history|remittances|ytd}` (`reports.payroll`). Every report returns `meta.totals` over all matching rows and `Cache-Control: no-store`.
  - **Exports:** `POST /reports/exports` (the report's permission, step-up, a reason; audited `report.exported`) queues a CSV (`RunExportJob`, formula cells guarded) or records a print export read through `/reports/exports/{id}/rows`. Limits: 100,000 CSV rows, 5,000 printed. Files are owner-only, re-check the owner's permissions on every read, are downloaded with `report.export_downloaded` and are purged after 24 hours. `ExportRegistry` holds every export, including the employee directory and the audit log (their Spec 06/07 endpoints are gone). `ExportReady` is published when a file is ready.
  - **Access reviews:** `/reports/access-reviews` (`audit.read`): start (one at a time), decide keep, change or disable (not on your own account; change and disable need a comment), sign off with a step-up. A signed-off review never changes.
  - **Dashboard widgets:** `today_sales` and `top_products` (`reports.sales`, scoped), `payroll_status` (`reports.payroll`), `headcount` (`reports.employees`) and `pending_actions` (`dashboard.view`).
  - **Privacy (Spec 12, ADR 036):** publishes `Reporting/Contracts/BundleExports` (`request`) and `BundleSource`
    so a DSAR access bundle is built by the export pipeline as an AES-256 ZIP (manifest, per-module JSON and CSV).
    `Privacy/` also holds the `PersonalDataProvider` (the subject's `rpt_payroll_entries` and access-review items)
    and the `Anonymizer`, plus retention handlers `reporting.payroll_entries` (follows the pay records) and
    `reporting.exports` (1 day). The `pending_actions` widget shows privacy items for `privacy.manage` holders.

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
