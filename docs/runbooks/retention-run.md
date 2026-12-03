# Retention run runbook

> Operate the nightly retention job, preview counts, manage holds and handle failures. Owner:
> {{SECURITY_OWNER}}; DPO owns the rules. Implements **DATA-05**, **LOG-02**. Not legal advice.

## 1. Schedule and scope

- `privacy:retention` runs nightly at **02:30 Asia/Manila**, without overlapping, one queued job per category.
- Each handler works in batches (default 500) and selects only rows still eligible, so a second run disposes of
  nothing (idempotent).
- Categories, actions and periods are in `docs/security/policies/data-retention-disposal.md` and ADR 037 item 13.
- Legal holds stop disposal. The job is the only path that deletes business data.

## 2. Preview before a change

1. Run a dry run from the Privacy Center or `php artisan privacy:retention --dry-run`.
2. Compare per-category counts with expectations; the dry run uses the same counting code as the real run.
3. A dry run writes `prv_disposal_log` rows with `dry_run = 1` and no personal data.

## 3. Change a rule

1. The DPO updates rules in `/privacy/retention-rules` with re-auth and a reason.
2. A change writes a new version and deactivates the old one; the disposal log records the version used.
3. Floors are enforced (`RETENTION_BELOW_FLOOR`); below-floor values are rejected.
4. Do not change `discovered_at` or other records to avoid a deadline; rules are the only retention lever.

## 4. Legal holds

- Place a hold (`/privacy/legal-holds`) for `employee`, `user`, `pay_run`, `sale`, `dsar` or `incident` with a
  reason before disposal would occur.
- Every handler and anonymiser skips held subjects.
- Release with re-auth and a reason; the row is kept with `released_at`.
- Review active holds periodically; a stale hold keeps personal data longer than needed.

## 5. Monitor and handle failures

- Each category writes one disposal-log row per run (run ULID, category, version, action, count, dry-run flag).
- A failure raises a `RETENTION_FAILED` alert and appears in the Privacy Center. Other categories still complete.
- On failure: identify the category and run ULID, check logs for the cause, fix it, and rerun the category. Do not
  manually delete rows.
- Confirm the disposal log has counts and **no personal data**.

## 6. Audit archive

- `audit.logs` exports rows older than the rule to the backups bucket as gzip NDJSON with a manifest (first/last
  ID, last hash, row count, SHA-256).
- The job verifies the chain over the exported rows, then deletes them through the `app_retention` connection.
- An `audit.archived` entry records the manifest. `audit:verify` must still pass after archiving.
- If verification fails, stop, preserve the archive, and treat it as a security incident.

## 7. Verify after a run

- [ ] Dry-run counts match the real run for the categories changed.
- [ ] Disposal-log rows have category, version, action and count only.
- [ ] Held subjects were untouched.
- [ ] `audit:verify` passes.
- [ ] No `RETENTION_FAILED` alert remains unexplained.

## 8. Escalate

Retention failure → {{SECURITY_OWNER}}, then DPO. Suspected data loss or unauthorised disposal → security incident
([incident-response.md](incident-response.md)) and breach assessment if personal data is involved.
