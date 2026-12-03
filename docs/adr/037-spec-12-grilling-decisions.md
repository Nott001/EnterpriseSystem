# ADR 037 — Spec 12 grilling decisions

- **Status:** Accepted (2026-12-03, Spec 12 planning). The owner started Spec 12 planning while PR #14 (Spec 11) was still open, and asked that the build wait until Spec 11 is merged. Under the owner's standing instruction (adopt the recommended answer in grilling; see ADR 035's status line), every item below is Claude's recommended answer. The owner may overturn any item before the build starts.
- **Numbering:** first written as ADR 036; renumbered to 037 because Spec 13 (PR #10) merged ADR 036 (Cloudflare edge) first. The retention archive was moved under `audit/retention/` and renamed `audit.retention_archived` to sit beside Spec 13's daily audit export.
- **Amends:**
  - 01b §6.3: `hr_employees` gains `blocked_at TS?` (item 11).
  - 01b §6.8: `prv_incident_events` gains `action CODE(32)` (item 20); `prv_incidents` gains `reported_by_note STR(200)?`, `systems_affected TEXT?`, `data_affected TEXT?`, `containment_actions TEXT?`, `lessons_learned TEXT?` (item 21); a new table `prv_dsar_attachments` (item 6).
  - 01b §12: Spec 12 creates nine tables, not eight. The total becomes 71.
  - Spec 05 permission matrix: `privacy.manage` → SUPER_ADMIN, DPO; new `privacy.incidents.read` → SUPER_ADMIN, DPO, AUDITOR (item 2). AUTH-05: DPO is added to the roles that must enrol MFA (item 2).
  - Spec 12 §4: adds `POST /privacy/dsars/{id}/attachments`, `GET /privacy/dsars/{id}/attachments/{attachmentId}`, `GET /privacy/acknowledgments`, `POST /privacy/incidents/{id}/close` and `POST /privacy/legal-holds/{id}/release` (instead of `DELETE`, so the release keeps its record) (items 6, 17, 21, 15).
  - 01b §8: the existing purges (`sys_idempotency_keys`, `rpt_exports`, `iam_login_attempts`, `iam_password_resets`, `pos_authorizations`) become retention handlers driven by `prv_retention_rules` (item 13).

## Context

Spec 12 asks for DSARs, retention and disposal, consents, the incident register with its 72-hour clock, an anonymizer in each module and a generated compliance pack. Open points at the start:

- The contracts `PersonalDataProvider`, `RetentionHandler` and `Anonymizer` are implemented in every module and consumed by Privacy. Under Deptrac, a module may use only Shared and other modules' `Contracts/`. Audit and Settings may use Shared only.
- The export pipeline (Spec 11) writes one CSV per export definition. A DSAR access bundle is several files in a ZIP.
- 01b has no columns for blocking, DSAR attachments, incident containment or lessons learned, and `prv_incident_events` cannot mark which reminder was sent.
- Only SUPER_ADMIN holds `privacy.manage`. The DPO role exists without it, and the Auditor cannot read incidents.
- There is no SNS publisher in the app. ADR 022 sends alerts as `alert`-level log records that CloudWatch turns into SNS mail (Spec 13).
- Spec 13's branch (not merged) already has the deploy, rollback, restore and key-rotation runbooks.
- No test carries a control tag yet.

## Decision

### Scope, branch and roles

1. **Branch.** `spec/12-privacy-compliance-ops` starts from `spec/11-reports-dashboard` so the plan sits on Spec 11's code. Only the plan and this ADR are committed before PR #14 merges. The 01b edits are made in Task 1. The build starts after it merges, with `main` merged in first.
2. **Roles.** `privacy.manage` goes to SUPER_ADMIN and DPO. A new permission, `privacy.incidents.read`, goes to SUPER_ADMIN, DPO and AUDITOR and covers `GET /privacy/incidents` and `GET /privacy/incidents/{id}`. DPO joins the MFA-required roles, since it reaches SPI through DSAR exports.

### Shared contracts

3. **Where the contracts live.** `PersonalDataProvider`, `RetentionHandler`, `Anonymizer` and `ConsentRegistry` live in `modules/Shared/Application/Privacy/`, with their DTOs (`SubjectRef`, `PersonalDataSet`, `RetentionCategory`, `DisposalResult`, `AnonymizationPlan`, `AnonymizationResult`). Every module may depend on Shared, so no Deptrac rule changes. Each module binds its implementations with container tags (`privacy.providers`, `privacy.retention_handlers`, `privacy.anonymizers`). Privacy collects them by tag. `ConsentRegistry` is implemented by Privacy and used by Employees.
4. **Subject reference.** `SubjectRef` carries an optional employee ULID and an optional user ULID. Privacy fills in the other side through `UserDirectory`/`EmployeeDirectory` (the `iam_users.employee_ulid` link) before calling providers, so each module gets both.

### DSARs

5. **Due date and status.** `due_at` = `received_at` plus N working days, where N is the setting `privacy.dsar_due_working_days` (default 15, range 5–30). Working days are Monday to Friday in Asia/Manila. There is no holiday calendar in the system. The DPO may extend the due date once with a reason (an event `due_extended`). Status moves `received → verified → in_progress → completed | denied`. `denied` needs `legal_basis_note`. A DSAR can be denied from any open status. Export, anonymize and close need `verified` or later.
6. **Attachments.** A new table `prv_dsar_attachments` (`id`, `ulid`, `dsar_id` FK CASCADE, `object_key`, `media_type`, `byte_size`, `sha256 HASH`, `uploaded_by`, `uploaded_at`) holds identity proof and letters. Allowed types, by content sniffing: JPEG, PNG and WebP (re-encoded, VAL-05) and PDF (the `%PDF-` signature, stored as uploaded, served only as a download with `Content-Disposition: attachment` and `X-Content-Type-Options: nosniff`). Files are at most 5 MB, stored in the private media bucket under `privacy/dsars/{dsar_ulid}/{random}`, and never get a public URL. No original filename is stored. The upload limit is the existing `uploads` class.
7. **Requester details.** `requester_name_enc` and `requester_contact_enc` are encrypted and never in list responses. The list shows the DSAR ULID, type, status, due date and the linked subject's display name. There is no search by requester.
8. **Access bundle.** `POST /privacy/dsars/{id}/export` (re-auth, `exports` rate limit) queues a bundle through the export pipeline.
   - Reporting publishes `Reporting/Contracts/BundleExports` with `request(string $key, array $params, string $reason): string` (returns the export ULID), and `BundleSource` (implemented by Privacy, registered by key). The bundle runs as a queued job with the requester's scope, like every export.
   - The ZIP holds `manifest.json` (DSAR ULID, generated time, categories with record counts), and per provider `<module>.json` plus one CSV per dataset. CSVs use the VAL-06 guard.
   - The bundle includes the subject's own SPI unmasked; that is the purpose of the right of access. The ZIP is AES-256 encrypted with a random 20-character passphrase. The passphrase is shown once in the export's ready response to the requesting DPO and is never stored. The DSAR handling runbook says how to hand the file and the passphrase to the subject on separate channels.
   - The file follows the pipeline's rules: owner-only download, 24 h expiry, audited download.
   - The DSAR gets an `exported` event with the export ULID and the category counts.
9. **Other people's data.**
   - Audit entries: the subject's own actions and the actions on the subject. Other actors appear as their role only. Before/after diffs keep only fields of the subject's own record.
   - Sales: the subject's activity as a cashier or supervisor (receipt number, date, terminal code, amount, role in the sale). Customer discount references are never linked to a person in this system, so they are not in any bundle. The manifest says so.
   - Payroll: the subject's entries, lines and payslips only.
   - Reporting: the subject's rows in `rpt_payroll_entries` and access review items.
10. **Correction.** The DSAR page links to `/people/{employee}/edit?dsar={ulid}`. The employee form shows the DSAR reference and sends it as the audit reason (`DSAR {ulid}: correction`). Privacy records a `correction_opened` event. There is no write path from Privacy into Employees.
11. **Erasure and blocking.** `POST /privacy/dsars/{id}/anonymize` (re-auth, `Idempotency-Key`) asks each module's `Anonymizer` for a plan: each category is `erase`, `block` (retention running, with the basis and the end date) or `held` (legal hold). The response and the outcome letter list every category with its outcome and basis.
    - A legal hold on the subject turns the whole request into `held`. Nothing is changed.
    - `block` for Employees sets `hr_employees.blocked_at`. Blocked employees are hidden from the directory, reports and exports and return 404, except to `privacy.manage`. Payroll keeps reading its own snapshots for statutory work.
    - `block` for Identity disables the account and revokes its sessions.
    - `erase` runs the module's anonymization (2.2).
    - The blocked categories are disposed of by the retention job when their period ends.
12. **Outcome letter.** `GET /privacy/dsars/{id}` returns `outcome_summary` (categories, outcome, basis, retention end). The UI renders it as a printable letter in the browser (as ADR 034 item 10 did for payslips). No server-side PDF.

### Retention

13. **Categories.** Each category is owned by one handler. The seeder writes version 1 of each rule:

    | Category | Owner | Days | Action | Starts from |
    |---|---|---|---|---|
    | `payroll.records` | Payroll | 3650 after 31 Dec of the pay year | anonymize | pay date |
    | `reporting.payroll_entries` | Reporting | as `payroll.records` | anonymize | pay date |
    | `employees.master` | Employees | 3650 | anonymize | `date_separated` |
    | `employees.block` | Employees | 1095 | block | `date_separated` |
    | `identity.accounts` | Identity | 1095 | anonymize | disabled date of an account linked to a separated employee |
    | `sales.discount_references` | Sales | 3650 | anonymize | `completed_at` |
    | `audit.logs` | Audit | 365 | archive | `occurred_at` |
    | `audit.archive` | Audit | 3650 | delete | archive object date (handled by an S3 lifecycle rule in Spec 13; the rule here is the record) |
    | `identity.login_attempts` | Identity | 90 | delete | `attempted_at` |
    | `identity.password_resets` | Identity | 1 | delete | expiry |
    | `reporting.exports` | Reporting | 1 | delete | `created_at` |
    | `shared.idempotency_keys` | Shared | 1 | delete | `created_at` |
    | `sales.authorizations` | Sales | 1 | delete | expiry |
    | `privacy.dsars` | Privacy | 1825 | delete | `closed_at` (with attachments) |
    | `privacy.incidents` | Privacy | 3650 | anonymize | `closed_at` (free text cleared, counts kept) |
    | `app.logs` | external | 90 | delete | CloudWatch log group retention (Spec 13); listed for the inventory, no handler |

    The 24 h purges keep their current schedules (hourly or daily). They now read `retain_days` from the active rule instead of a constant.
14. **Floors.** `PUT /privacy/retention-rules` rejects `payroll.records`, `reporting.payroll_entries`, `sales.discount_references`, `employees.master` and `audit.archive` below 3650 days, and `audit.logs` below 365 days (`RETENTION_BELOW_FLOOR`). The defaults are **to be confirmed with the DPO or counsel**; the floors are the statutory minimums the defaults assume.
15. **Rule changes.** A PUT writes a new version per changed category and deactivates the old one. It needs re-auth and a reason. The disposal log records the rule version used.
16. **Legal holds.** `subject_type` is one of `employee`, `user`, `pay_run`, `sale`, `dsar`, `incident`. Every handler and anonymizer skips held subjects; Privacy passes the held set to them. Releasing a hold is `POST /privacy/legal-holds/{id}/release` (re-auth, reason), which sets `released_by/at` and keeps the row.
17. **The job.** `privacy:retention {--dry-run}` runs nightly at 02:30 Asia/Manila through the scheduler, with `withoutOverlapping` and one queued job per category.
    - Each handler works in batches of 500, in one transaction per batch, and selects only rows still eligible, so a second run disposes of nothing (idempotent).
    - Each category writes one `prv_disposal_log` row per run (run ULID, category, rule version, action, count, dry-run flag). No PI.
    - A failure raises an `alert`-level log record `RETENTION_FAILED` with the run ULID and category (ADR 022; Spec 13 turns it into SNS mail) and is shown on the Privacy Center.
    - `POST /privacy/retention/dry-run` runs the same counting code synchronously and returns the counts per category, and logs them with `dry_run = 1`.
18. **The audit archive.** The `audit.logs` handler exports rows older than the rule to the backups bucket as gzip NDJSON with a manifest (first and last ID, last hash, row count, SHA-256 of the file), verifies the chain over the exported rows first, then deletes them through the `app_retention` connection. An `audit.retention_archived` audit entry records the manifest. Archives go under `audit/retention/` in the backups bucket, beside Spec 13's daily LOG-02 exports (`audit/YYYY/MM/DD`), which the runtime role may only add to. `audit:verify` starts from the first remaining row and checks its `prev_hash` against the last archived manifest. Locally the bucket is MinIO and `app_retention` is a separate Compose DB user from `infra/db/grants.sql`.

### Consents and acknowledgments

19. **Consents.** The only purpose is `photo`. Uploading a photo needs `consent_confirmed: true` in the request. Employees calls `ConsentRegistry::give()` in the same transaction, which writes `prv_consents` with evidence `{method: "recorded_by_hr", recorded_by, notice_version}`. Withdrawal (`POST /employees/{id}/consents/photo/withdraw`, `employees.manage`, route owned by Privacy) sets `withdrawn_at`, and Employees' `ConsentWithdrawalHandler` deletes the photo object and clears `photo_key` and `photo_consent_at`. The existing `DELETE …/photo` stays and does not withdraw consent. A photo cannot be uploaded while consent is withdrawn unless it is given again.
20. **Acknowledgment report.** `GET /privacy/acknowledgments?filter[notice_version]=` (`privacy.manage`) lists active users with acknowledged or pending status and the time, from `prv_acknowledgments` and `UserDirectory`.

### Incidents

21. **Incident fields and close.** 01b gains `reported_by_note`, `systems_affected`, `data_affected`, `containment_actions` and `lessons_learned` on `prv_incidents`. All free text passes the PAN detector (VAL-08). Closing (`POST /privacy/incidents/{id}/close`) needs `root_cause`, `corrective_actions` and `lessons_learned`, and for a breach also `npc_notified_at` and `subjects_notified_at`, or a note saying why subjects were not notified.
22. **The 72-hour clock.** Setting `is_personal_data_breach = true` sets `npc_deadline_at = discovered_at + 72 h` (never moved by later edits to other fields; changing `discovered_at` recomputes it and is audited). Clearing the flag needs a reason and clears the deadline.
23. **Reminders.** `privacy:breach-reminders` runs every five minutes. For each open breach without `npc_notified_at`, it sends the reminders at 24 h, 48 h and 66 h after `discovered_at` and an overdue one at 72 h. Each reminder is written once as an incident event with action `reminder_24h`, `reminder_48h`, `reminder_66h` or `overdue`. A reminder is an `alert`-level log record `BREACH_NPC_REMINDER` (incident ULID and hours left only), which Spec 13's metric filter sends to SNS email, plus a mail to every active user with `privacy.manage` through Laravel mail (Mailpit locally). The mail has the incident ULID, the deadline and a link, no incident details. Tests freeze the `Clock`.
24. **Pending actions.** Privacy publishes `Privacy/Contracts/PrivacyPendingActions` (`openBreachDeadlines(): list<{ulid, deadline_at}>`, `dsarsDueWithinDays(int): int`, `dsarsOverdue(): int`, `retentionFailures(): int`). The Spec 11 Pending actions widget shows each for `privacy.manage` holders.
25. **Templates.** The NPC and data-subject notification templates are Markdown files in `docs/privacy/templates/`, linked from the breach runbook and the incident page. They are not filled by the server.

### Anonymization

26. **Anonymizers.** The hash is the first 8 hex characters of HMAC-SHA256 of the subject ULID with `BLIND_INDEX_KEY`, so the same person gets the same `ANONYMIZED-{hash8}` in every module.
    - Employees: names become `ANONYMIZED-{hash8}`; every `_enc` column and blind index is nulled; the photo is deleted; `status = anonymized`; employment dates, department, position, employment status and pay rates stay.
    - Identity: the account is disabled, sessions are revoked, `username` becomes `anon-{hash8}`, `email_enc` and `email_bidx` are nulled, `display_name` becomes `ANONYMIZED-{hash8}`, MFA and recovery codes are deleted.
    - Payroll: after retention, `pay_entries` name snapshots become `ANONYMIZED-{hash8}`; amounts stay.
    - Sales: after retention, discount reference columns are nulled; `cashier_name` stays (it is the cashier's work record and anonymized with the account under `identity.accounts`).
    - Reporting: `rpt_payroll_entries` names and access review item names follow Payroll and Identity.
    - Audit: no change. The audit trail redacts PI at write time (LOG-01) and is append-only.
    Each anonymizer is idempotent and has a test.
27. **Audit of privacy actions.** Privacy actions are audited with the DSAR, incident, hold or rule ULID as the subject, and `changes` holding only codes, statuses, counts and categories. A test runs every privacy action and asserts no requester name, contact, incident free text or employee name appears in `aud_logs.changes`. New actions: `privacy.dsar_*`, `privacy.retention_*`, `privacy.legal_hold_*`, `privacy.consent_*`, `privacy.incident_*`, `audit.retention_archived`.

### Compliance pack

28. **Control tags.** Tests carry Pest groups named `control:<ID>` (for example `->group('control:AUTH-04')`, or `pest()->group(...)` for a whole file). Controls that only configuration or a document can show are listed in `docs/security/manual-evidence.yaml` (control ID, evidence path, owner). Spec 13 adds its INF entries there when it merges.
29. **Controls matrix.** `php artisan compliance:controls-matrix` reads the control IDs from `project-prompt-specs/03-security-compliance.md`, the `control:` groups from the test files, and the manual evidence file, and writes `docs/security/controls-matrix.md` (control → implementation note → tests → manual evidence → ISO/SOC/PCI/DPA references from 03's mapping summary). `--check` fails if any control has no test and no manual entry, or if the committed file differs from a fresh generation. CI runs `--check` in the PHP job.
30. **Data inventory.** Each `PersonalDataProvider` also returns inventory entries (field, classification, purpose, lawful basis, retention category, roles with access). `php artisan compliance:data-inventory` writes `docs/privacy/data-inventory.md` from them and the classification registry. `--check` runs in CI like item 29. The current hand-written inventory is the source for the entries.
31. **Other documents.**
    - `docs/privacy/ropa.md` and `docs/privacy/pia-template.md` (prefilled for HR, payroll and POS), and `docs/privacy/cross-border-transfer.md` (DATA-07) and `docs/privacy/npc-registration-assessment.md` (DATA-08).
    - `docs/security/asvs-checklist.md`: the ASVS 5.0 chapter list mapped to 03's controls, with status per chapter. Per-requirement status is filled in Spec 14, as 03's note says.
    - `docs/security/policies/`: the 12 policy templates, with placeholders for the company and owner.
    - `docs/runbooks/`: `incident-response.md`, `breach-notification.md`, `dsar-handling.md`, `offboarding.md`, `retention-run.md`, and `README.md` as the index. Deploy, rollback, restore and key rotation come with Spec 13 and are linked by path. They are not rewritten here.

### UI

32. **Privacy Center.** `/privacy` in the Administration nav group, with tabs: Requests, Retention, Legal holds, Consents, Acknowledgments, Incidents. Tables become cards below 640 px (ADR 010). The DSAR and incident pages show the deadline with time left, in text, not colour only. Re-auth uses `app-reauth-dialog`. Auditors see only the Incidents tab, read-only.

## Build decisions (2026-12-03)

Decided while building, within the grilled decisions above:

1. **Access bundle passphrase.** The bundle is built synchronously in the request (item 8), so the passphrase is never stored or queued. It is returned once in the 201 response.
2. **Photo consent field.** The upload form keeps its existing `consent` field (`'1'`); it is not renamed to `consent_confirmed`. The consent record's evidence is `{method: recorded_by_hr, recorded_by, notice_version}`.
3. **DPO dashboard.** The DPO role gains `dashboard.view` so the pending-actions widget (item 24) can show breach deadlines, due DSARs and retention failures. This amends the 05 permission matrix. The DPO also sees their own account-security widget.
4. **Erasure of a current employee** is refused with 409 `DSAR_SUBJECT_EMPLOYED`. Separate the employee first.
5. **Blocked employees.** A blocked or anonymized employee is hidden from the employee lookup, so a new DSAR cannot name them by employee ID. Log it against the linked user, or note the request manually. Known limitation.
6. **UserDirectory** gains `employeeUlidFor`, `userUlidFor` and `emails` (decrypted only for the breach reminder mail).
7. **Retention failures** for the dashboard are kept in the cache (`privacy.retention_failures`) after each full run. Logs carry only the exception class (LOG-04).
8. **FrozenClock::set** lets tests move the clock across the 24-hour and 6-hour reminder points.
9. **Retention archive path.** The retention archive writes under `audit/retention/` with the action `audit.retention_archived`, so it cannot clash with Spec 13's daily `audit/` export.
10. **`prv_dsars` is deletable.** It leaves the no-delete list: closed requests are deleted by the retention job after five years (item 13).
11. **Exports format.** `rpt_exports.format` allows `zip` for access bundles (01b amended).
12. **Kept simple.** The owner asked to keep Spec 12 simple. The data inventory stays hand-written (`DataInventoryTest` still checks it against the code), so item 30's generator is dropped. The controls matrix is the only generator; it the whole repository, and `make ci-php` and `make compliance` run it in a one-off container with the repo mounted read-only at `/repo`. File-level `pest()->group('control:…')` tags count for every test in the file.

## Consequences

- No new dependencies. ZIP AES encryption uses `ext-zip` (already in the image, built with libzip). The build checks `ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256)` in a test.
- Every module gains a `Privacy/` folder with its provider, handler and anonymizer. Deptrac stays unchanged.
- The retention job becomes the only place that deletes business data, as 01b §4.3 requires. The old purge commands stay as thin wrappers so the schedule and runbooks keep working.
- Retention defaults, floors, the DSAR due period and the reminder recipients are **to be confirmed with the DPO or counsel**. They are seeded and editable.
- Holidays are not counted in the DSAR due date. The DPO extends the date when needed.
- The audit archive deletes rows from `aud_logs`. The chain stays verifiable through the archive manifest. Spec 13 must give the backups bucket Object Lock or versioning and the `audit.archive` lifecycle rule.
- Blocking an employee hides them from HR screens. Payroll history still shows their snapshot name until `payroll.records` ends, on the legal-obligation basis.
