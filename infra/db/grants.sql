-- Least-privilege grants for the application users (01b §7, LOG-01, ADR 014).
-- Idempotent. `{{DB}}` is replaced with the target schema (erp_dev, erp_test, or production's schema).
-- Applied by an administrative step AFTER migrations (`php artisan db:grants` locally/CI; Terraform/SSM in spec 13).
--
-- RULES WHEN ADDING TABLES (01b §13):
--   * app_rw already has SELECT and INSERT on every table (schema level).
--   * Give app_rw UPDATE, DELETE on each new table here, EXCEPT append-only tables (01b §4.4).
--   * Give app_readonly SELECT on each new table; use column lists to exclude *_enc, *_hash and password_hash.
--   The DbGrantsTest fails when a non-append-only table lacks an UPDATE grant for app_rw.
--
-- Append-only tables (SELECT, INSERT only for app_rw): aud_logs, cat_profile_versions, pay_loan_ledger,
-- prv_disposal_log, prv_dsar_events, prv_incident_events.

-- app_rw: the running application (web, queue, scheduler).
GRANT SELECT, INSERT ON `{{DB}}`.* TO 'app_rw'@'%';

-- Framework tables (spec 04).
GRANT UPDATE, DELETE ON `{{DB}}`.`sessions`    TO 'app_rw'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cache`       TO 'app_rw'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`cache_locks` TO 'app_rw'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`jobs`        TO 'app_rw'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`job_batches` TO 'app_rw'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`failed_jobs` TO 'app_rw'@'%';

-- Audit (spec 04). aud_logs is append-only: no UPDATE/DELETE.
GRANT UPDATE ON `{{DB}}`.`aud_chain_head` TO 'app_rw'@'%';

-- Settings and platform (spec 04).
GRANT UPDATE, DELETE ON `{{DB}}`.`sys_settings`         TO 'app_rw'@'%';
GRANT UPDATE, DELETE ON `{{DB}}`.`sys_idempotency_keys` TO 'app_rw'@'%';

-- app_readonly: investigations and ad-hoc reporting. No sessions or cache (they hold session state).
GRANT SELECT ON `{{DB}}`.`jobs`           TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`job_batches`    TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`failed_jobs`    TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`migrations`     TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`aud_chain_head` TO 'app_readonly'@'%';
GRANT SELECT ON `{{DB}}`.`sys_settings`   TO 'app_readonly'@'%';
GRANT SELECT (`id`, `ulid`, `occurred_at`, `actor_user_ulid`, `actor_role`, `action`, `subject_type`, `subject_ulid`,
              `outcome`, `ip`, `user_agent`, `terminal_ulid`, `trace_id`, `reason`, `changes`, `hash`)
      ON `{{DB}}`.`aud_logs` TO 'app_readonly'@'%';
GRANT SELECT (`id`, `idem_key`, `user_ulid`, `method`, `path`, `response_status`, `created_at`)
      ON `{{DB}}`.`sys_idempotency_keys` TO 'app_readonly'@'%';
