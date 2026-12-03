-- Least-privilege grants for the application users (01b §7, LOG-01, ADR 014).
-- Idempotent. `{{DB}}` is replaced with the target schema (erp_dev, erp_test, or production's schema).
-- Applied by an administrative step AFTER migrations (`php artisan db:grants` locally/CI; Terraform/SSM in spec 13).
--
-- RULES WHEN ADDING TABLES (01b §13):
--   * app_rw already has SELECT and INSERT on every table (schema level).
--   * Give app_rw UPDATE, DELETE on each new table here, EXCEPT append-only tables (01b §4.4).
--   * app_retention inherits every app_rw table grant (01b §7) and may also DELETE archived aud_logs.
--   * Give app_readonly SELECT on each new table; use column lists to exclude *_enc, *_hash and password_hash.
--   The DbGrantsTest fails when a non-append-only table lacks an UPDATE grant for app_rw.
--
-- Append-only tables (SELECT, INSERT only for app_rw): aud_logs, cat_profile_versions, pay_loan_ledger,
-- prv_disposal_log, prv_dsar_events, prv_incident_events.
-- Reference tables (seeded by app_migrator; no UPDATE/DELETE for app_rw, AC-02): iam_roles, iam_permissions,
-- iam_role_permissions. The schema-level INSERT below still applies to them; nothing in the app inserts there.

-- app_rw: the running application (web, queue, scheduler).
GRANT SELECT, INSERT ON `{{DB}}`.* TO 'app_rw'@'%', 'app_retention'@'%';

-- Framework tables (spec 04).
GRANT UPDATE, DELETE ON `{{DB}}`.`sessions`    TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cache`       TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cache_locks` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`jobs`        TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`job_batches` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`failed_jobs` TO 'app_rw'@'%', 'app_retention'@'%';

-- Audit (spec 04). aud_logs is append-only: no UPDATE/DELETE.
GRANT UPDATE ON `{{DB}}`.`aud_chain_head` TO 'app_rw'@'%', 'app_retention'@'%';

-- Settings and platform (spec 04).
GRANT UPDATE, DELETE ON `{{DB}}`.`sys_settings`         TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`sys_idempotency_keys` TO 'app_rw'@'%', 'app_retention'@'%';

-- Settings (spec 06). sys_privacy_notices keeps every published version as published: no UPDATE/DELETE.
-- Privacy (spec 06). prv_acknowledgments is a record of what a user agreed to: no UPDATE/DELETE. Erasure, if
-- ever needed, goes through the spec 12 retention user, not app_rw.

-- Identity (spec 05). iam_roles, iam_permissions, iam_role_permissions are reference data: no UPDATE/DELETE.
-- iam_users: accounts are disabled, never deleted (01b rule 3), so no DELETE.
GRANT UPDATE ON `{{DB}}`.`iam_users`                   TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`iam_user_roles`      TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`iam_mfa`             TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`iam_recovery_codes`  TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`iam_password_resets` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`iam_trusted_devices` TO 'app_rw'@'%', 'app_retention'@'%';
-- Login attempts are never edited, only purged after 90 days.
GRANT DELETE ON `{{DB}}`.`iam_login_attempts` TO 'app_rw'@'%', 'app_retention'@'%';

-- Employees (spec 07). Records are archived, never deleted (01b rule 3): no DELETE. Sequences are only advanced.
GRANT UPDATE ON `{{DB}}`.`hr_departments`        TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`hr_positions`          TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`hr_employee_sequences` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`hr_employees`          TO 'app_rw'@'%', 'app_retention'@'%';

-- Catalog (spec 08). Products, profiles, discount types and terminals are archived or disabled, never deleted
-- (01b rule 3, ADR 029 item 5). Pages and the child rows below are draft structure that the builder replaces
-- whole, so they may be deleted. cat_profile_versions is append-only: no UPDATE/DELETE.
GRANT UPDATE ON `{{DB}}`.`cat_products`       TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`cat_discount_types` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`cat_profiles`       TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`cat_terminals`      TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cat_bundle_components`      TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cat_modifier_groups`        TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cat_modifier_options`       TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cat_profile_discount_types` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cat_pages`                  TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cat_page_items`             TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cat_terminal_profiles`      TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cat_terminal_users`         TO 'app_rw'@'%', 'app_retention'@'%';

-- Sales (spec 09). Sales, lines and shifts are never deleted (01b rule 3); a completed sale changes only its status,
-- void fields and refunded_qty (01b §4.5, enforced in the domain). The cash ledger, counts, readings, payments,
-- refunds and line modifiers are written once
-- (SchemaLinter::WRITE_ONCE_TABLES): no UPDATE/DELETE.
GRANT UPDATE ON `{{DB}}`.`pos_shifts`           TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`pos_receipt_counters` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`pos_sales`            TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`pos_sale_lines`       TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`pos_authorizations` TO 'app_rw'@'%', 'app_retention'@'%';

-- Payroll (spec 10). Business records are never deleted (01b rule 3): no DELETE, except pay_entry_lines, which
-- compute regenerates (ADR 034 item 4). Runs, entries and lines are locked after release in the domain (01b §4.5).
-- pay_loan_ledger is append-only: no UPDATE/DELETE. Payslips are published once: no UPDATE/DELETE.
GRANT UPDATE ON `{{DB}}`.`pay_rule_sets` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`pay_periods`   TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`pay_runs`      TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`pay_entries`   TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`pay_entry_lines` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`pay_loans`     TO 'app_rw'@'%', 'app_retention'@'%';

-- Reporting (spec 11). Projections are derived data: rebuild deletes and recomputes them (ADR 035 item 6), and
-- the processed-event markers with them. Exports are purged with their files after 24 h (01b §8). Access reviews
-- are business records (no DELETE) and are locked after sign-off in the domain (01b §4.5).
GRANT UPDATE, DELETE ON `{{DB}}`.`rpt_processed_events`     TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`rpt_sales_daily`          TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`rpt_sales_product_daily`  TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`rpt_sales_discount_daily` TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`rpt_sales_payment_daily`  TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`rpt_payroll_entries`      TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`rpt_headcount_daily`      TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`rpt_exports`              TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`rpt_access_reviews`      TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`rpt_access_review_items` TO 'app_rw'@'%', 'app_retention'@'%';

-- Privacy (spec 12). DSARs are updated by app_rw and deleted by the retention job when closed; rules, holds,
-- consents and incidents are updated, never deleted. prv_dsar_events,
-- prv_disposal_log and prv_incident_events are append-only (schema-level SELECT, INSERT only).
-- prv_dsar_attachments is write-once and is removed by the DSAR cascade.
GRANT UPDATE, DELETE ON `{{DB}}`.`prv_dsars`     TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`prv_retention_rules`   TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`prv_legal_holds`       TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`prv_consents`          TO 'app_rw'@'%', 'app_retention'@'%';
GRANT UPDATE ON `{{DB}}`.`prv_incidents`         TO 'app_rw'@'%', 'app_retention'@'%';

-- The audit archive deletes rows it has already written to S3 (ADR 037 item 18). No other user may.
GRANT DELETE ON `{{DB}}`.`aud_logs` TO 'app_retention'@'%';

-- app_readonly: investigations and ad-hoc reporting. No sessions or cache (they hold session state).
GRANT SELECT ON `{{DB}}`.`jobs`           TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`job_batches`    TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`failed_jobs`    TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`migrations`     TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`aud_chain_head` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`sys_settings`   TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`sys_privacy_notices` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`prv_acknowledgments` TO 'app_readonly'@'%';
GRANT SELECT (`id`, `ulid`, `occurred_at`, `actor_user_ulid`, `actor_role`, `action`, `subject_type`, `subject_ulid`,
              `outcome`, `ip`, `user_agent`, `terminal_ulid`, `trace_id`, `reason`, `changes`, `hash`)
      ON `{{DB}}`.`aud_logs` TO 'app_readonly'@'%';
GRANT SELECT (`id`, `idem_key`, `user_ulid`, `method`, `path`, `response_status`, `created_at`)
      ON `{{DB}}`.`sys_idempotency_keys` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`iam_roles`            TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`iam_permissions`      TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`iam_role_permissions` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`iam_user_roles`       TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`iam_login_attempts`   TO 'app_readonly'@'%';
GRANT SELECT (`id`, `ulid`, `username`, `email_bidx`, `display_name`, `status`, `must_change_password`, `failed_attempts`,
              `locked_until`, `last_login_at`, `employee_ulid`, `created_by`, `version`, `created_at`, `updated_at`)
      ON `{{DB}}`.`iam_users` TO 'app_readonly'@'%';
GRANT SELECT (`user_id`, `confirmed_at`, `last_used_step`) ON `{{DB}}`.`iam_mfa` TO 'app_readonly'@'%';
GRANT SELECT (`id`, `user_id`, `used_at`) ON `{{DB}}`.`iam_recovery_codes` TO 'app_readonly'@'%';
GRANT SELECT (`id`, `user_id`, `expires_at`, `used_at`, `created_at`) ON `{{DB}}`.`iam_password_resets` TO 'app_readonly'@'%';
GRANT SELECT (`id`, `user_id`, `expires_at`, `last_used_at`, `created_at`) ON `{{DB}}`.`iam_trusted_devices` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`hr_departments`        TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`hr_positions`          TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`hr_employee_sequences` TO 'app_readonly'@'%';
-- hr_employees: no *_enc, no blind indexes, no photo key, and not civil_status or dependents (SPI, ADR 028 item 4).
GRANT SELECT (`id`, `ulid`, `employee_no`, `first_name`, `middle_name`, `surname`, `suffix`, `sex`, `city`, `province`,
              `zip_code`, `department_id`, `position_id`, `employment_status`, `date_hired`, `date_separated`,
              `separation_reason`, `status`, `basic_rate_centavos`, `honorarium_rate_centavos`, `other_rate_centavos`,
              `default_basic_hours_x100`, `payroll_group`, `bank_name`, `photo_consent_at`, `created_by`, `version`,
              `created_at`, `updated_at`)
      ON `{{DB}}`.`hr_employees` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_products`               TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_bundle_components`      TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_modifier_groups`        TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_modifier_options`       TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_discount_types`         TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_profiles`               TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_profile_discount_types` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_pages`                  TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_page_items`             TO 'app_readonly'@'%';
-- cat_profile_versions: no *_hash column (01b §7).
GRANT SELECT (`id`, `profile_id`, `version`, `snapshot`, `published_by`, `published_at`, `note`)
      ON `{{DB}}`.`cat_profile_versions` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_terminals`              TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_terminal_profiles`      TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`cat_terminal_users`         TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_shifts`              TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_cash_movements`      TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_cash_counts`         TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_readings`            TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_receipt_counters`    TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_sales`               TO 'app_readonly'@'%';
-- pos_sale_lines: not discount_reference_enc (senior/PWD ID, SPI).
GRANT SELECT (`id`, `sale_id`, `line_no`, `product_ulid`, `sku`, `name`, `page_name`, `attributes`, `unit_price_centavos`, `qty`,
              `line_gross_centavos`, `discount_code`, `discount_kind`, `discount_rate_ppm`, `discount_centavos`,
              `line_net_centavos`, `vat_exempt`, `refunded_qty`)
      ON `{{DB}}`.`pos_sale_lines` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_sale_line_modifiers` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_payments`            TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_refunds`             TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_refund_lines`        TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pos_authorizations`      TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pay_rule_sets`   TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pay_periods`     TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pay_runs`        TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pay_entries`     TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pay_entry_lines` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pay_loans`       TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pay_loan_ledger` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`pay_payslips`    TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_processed_events` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_sales_daily` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_sales_product_daily` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_sales_discount_daily` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_sales_payment_daily` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_payroll_entries` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_headcount_daily` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_exports` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_access_reviews` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`rpt_access_review_items` TO 'app_readonly'@'%';
-- Privacy (spec 12): the encrypted requester name and contact are never exposed to app_readonly.
GRANT SELECT (`id`, `ulid`, `type`, `subject_employee_ulid`, `subject_user_ulid`, `received_at`, `due_at`,
              `status`, `verified_by`, `verified_at`, `outcome`, `legal_basis_note`, `closed_at`, `version`,
              `created_at`, `updated_at`)
      ON `{{DB}}`.`prv_dsars` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`prv_dsar_events`      TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`prv_dsar_attachments` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`prv_retention_rules`  TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`prv_legal_holds`      TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`prv_disposal_log`     TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`prv_consents`         TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`prv_incidents`        TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`prv_incident_events`  TO 'app_readonly'@'%';
