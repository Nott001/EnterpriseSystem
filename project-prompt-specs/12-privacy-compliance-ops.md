# 12 — Privacy & Compliance Operations

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 11 |
| **Modules touched** | Privacy (extends the module started in 06), Shared (privacy contracts), every module (provider, retention handler, anonymizer), Reporting (bundle exports, pending actions), Settings (DSAR due period), docs |
| **Controls** | DATA-01…08, LOG-02/03, OPS-01, AC-07, CRY-04 |

## 1. Goal

Make the Data Privacy Act obligations and the ISO 27001 / SOC 2 evidence
**operable inside the app**:
- data subject requests,
- retention and disposal,
- consent records,
- the breach and incident register with the 72-hour clock,
- a documentation pack and a generated controls matrix for auditors and the DPO.

Privacy work is done by Administrators (and the Super Admin):
`privacy.manage` and `privacy.incidents.read` belong to SUPER_ADMIN and ADMIN.

## 2. Contracts

- `PersonalDataProvider`, `RetentionHandler`, `Anonymizer` and
  `ConsentRegistry` live in `modules/Shared/Application/Privacy/` with their
  DTOs (`SubjectRef`, `PersonalDataSet`, `RetentionCategory`,
  `DisposalResult`, `AnonymizationPlan`, `AnonymizationResult`), so no Deptrac
  rule changes.
- Each module binds its implementations with the container tags
  `privacy.providers`, `privacy.retention_handlers` and `privacy.anonymizers`;
  Privacy collects them by tag. Privacy implements `ConsentRegistry`, which
  Employees uses.
- `SubjectRef` carries an optional employee ULID and an optional user ULID.
  Privacy fills in the other side through the account link
  (`UserDirectory::employeeUlidFor`/`userUlidFor`) before calling providers.
- Privacy publishes `Privacy/Contracts/PrivacyPendingActions`
  (`openBreachDeadlines()`, `dsarsDueWithinDays(int)`, `dsarsOverdue()`,
  `retentionFailures()`) for the dashboard's Pending actions widget (spec 11),
  shown to `privacy.manage` holders.

## 3. Features

**3.1 Privacy Center** (`/privacy/center`, Administration nav group). Tabs:
Requests, Retention, Legal holds, Consents, Acknowledgments (`privacy.manage`)
and Incidents (`privacy.incidents.read`). DSAR and incident pages are
`/privacy/dsars/:id` and `/privacy/incidents/:id`. Tables become cards on phones;
deadlines show time left in text, not colour only; re-auth uses
`app-reauth-dialog`.

**3.2 Data subject requests (DSARs)**
- Log requests from any channel: requester name and contact (encrypted, never
  in lists), linked employee or user, type (access/portability, correction,
  objection, erasure/blocking, withdrawal of consent), received date and notes.
  The list shows the ULID, type, status, due date and the subject's display
  name; there is no search by requester.
- **Due date:** `received_at` plus `privacy.dsar_due_working_days` working days
  (setting on the Privacy tab; default 15, range 5–30; Monday–Friday in
  Asia/Manila, no holiday calendar). It may be extended once, with a reason.
- **Status:** `received → verified → in_progress → completed | denied`.
  `denied` needs a legal basis note and is allowed from any open status.
  Export, anonymize and close need `verified` or later.
- **Attachments** (identity proof, letters) in `prv_dsar_attachments`:
  content-sniffed JPEG, PNG or WebP (re-encoded) or PDF (`%PDF-` signature,
  stored as uploaded and served only as a download with
  `Content-Disposition: attachment` and `nosniff`), ≤ 5 MB, private storage
  under `privacy/dsars/{dsar}/{random}`, no original filename, upload throttle.
- **Access/portability:** `POST /privacy/dsars/{id}/export` builds a ZIP through
  Reporting's `BundleExports`/`BundleSource` (export format `zip`; owner-only
  download, 24 h expiry, audited download). It holds `manifest.json` (DSAR,
  time, categories with counts) and per provider `<module>.json` plus a CSV per
  dataset (VAL-06 guard). It includes the subject's own SPI unmasked. The ZIP
  is AES-256 encrypted with a random 20-character passphrase, returned **once**
  in the 201 response and never stored; the DSAR handling runbook says how to
  hand over the file and the passphrase on separate channels.
- **Other people's data** is kept out: audit entries are the subject's own
  actions and actions on the subject, with other actors shown by role and
  diffs limited to the subject's own record; Sales gives the subject's work as
  cashier or supervisor (customer discount references are never linked to a
  person, and the manifest says so); Payroll gives the subject's entries and
  payslips; Reporting the subject's payroll rows and access review items.
- **Correction:** the DSAR page links to the employee edit form with
  `?dsar={ulid}`; the form shows the reference and sends it as the audit reason.
  Privacy never writes to Employees.
- **Erasure/blocking:** `POST /privacy/dsars/{id}/anonymize` asks every
  `Anonymizer` for a plan: each category is `erase`, `block` (retention running,
  with basis and end date) or `held` (legal hold; a hold on the subject turns
  the whole request into `held` and nothing changes).
  - `block` for Employees sets `hr_employees.blocked_at`: the employee is hidden
    from the directory, reports and exports and returns 404 except to
    `privacy.manage`; Payroll keeps its own snapshots for statutory work.
  - `block` for Identity disables the account and revokes its sessions.
  - `erase` runs the module's anonymizer (§3.6).
  - A current employee can't be erased (409 `DSAR_SUBJECT_EMPLOYED`); separate
    them first.
  - Blocked categories are disposed of by the retention job when their period
    ends.
- **Outcome letter:** `GET /privacy/dsars/{id}` returns `outcome_summary`
  (category, outcome, basis, retention end), printed from the browser. The
  template is `docs/privacy/templates/dsar-outcome-letter.md`.

**3.3 Retention**
- Each category belongs to one handler. The seeder writes version 1 of each
  rule (defaults **to be confirmed with the DPO or counsel**):

  | Category | Owner | Days | Action | Counted from |
  |---|---|---|---|---|
  | `payroll.records` | Payroll | 3650 after 31 Dec of the pay year | anonymize | pay date |
  | `reporting.payroll_entries` | Reporting | as `payroll.records` | anonymize | pay date |
  | `employees.master` | Employees | 3650 | anonymize | `date_separated` |
  | `employees.block` | Employees | 1095 | block | `date_separated` |
  | `identity.accounts` | Identity | 1095 | anonymize | disable date of an account linked to a separated employee |
  | `sales.discount_references` | Sales | 3650 | anonymize | `completed_at` |
  | `audit.logs` | Audit | 365 | archive | `occurred_at` |
  | `audit.archive` | Audit | 3650 | delete | archive date (an S3 lifecycle rule in spec 13; the rule is the record) |
  | `identity.login_attempts` | Identity | 90 | delete | `attempted_at` |
  | `identity.password_resets` | Identity | 1 | delete | expiry |
  | `reporting.exports` | Reporting | 1 | delete | `created_at` |
  | `shared.idempotency_keys` | Shared | 1 | delete | `created_at` |
  | `sales.authorizations` | Sales | 1 | delete | expiry |
  | `privacy.dsars` | Privacy | 1825 | delete | `closed_at` (with attachments) |
  | `privacy.incidents` | Privacy | 3650 | anonymize | `closed_at` (free text cleared, counts kept) |
  | `app.logs` | external | 90 | delete | CloudWatch log retention (spec 13); listed only |

- **Floors:** `PUT /privacy/retention-rules` (re-auth, reason) refuses
  `payroll.records`, `reporting.payroll_entries`, `sales.discount_references`,
  `employees.master` and `audit.archive` below 3650 days and `audit.logs`
  below 365 (`RETENTION_BELOW_FLOOR`). Each change writes a new rule version;
  the disposal log records the version used.
- **Legal holds:** `subject_type` is `employee`, `user`, `pay_run`, `sale`,
  `dsar` or `incident`. Every handler and anonymizer skips held subjects.
  Release is `POST /privacy/legal-holds/{id}/release` (re-auth, reason), which
  keeps the row.
- **The job:** `privacy:retention {--dry-run}` runs nightly at 02:30
  Asia/Manila with `withoutOverlapping`, one queued job per category. Handlers
  work in batches of 500, one transaction per batch, selecting only rows still
  eligible, so a second run disposes of nothing. Each category writes one
  `prv_disposal_log` row per run (run, category, rule version, action, count,
  dry-run flag; no PI). A failure logs `RETENTION_FAILED` at `alert` level
  (run and category only; spec 13 turns it into SNS mail) and is shown on the
  dashboard. `POST /privacy/retention/dry-run` runs the same counting code
  synchronously.
- The short purges (idempotency keys, exports, login attempts, password resets,
  POS authorizations) keep their schedules as thin commands that read
  `retain_days` from the active rule. The retention job is the only place that
  deletes business data.
- **Audit archive:** the `audit.logs` handler verifies the chain over the rows
  to archive, writes them to the backups bucket under `audit/retention/` as
  gzip NDJSON with a manifest (first and last ID, last hash, row count, file
  SHA-256), then deletes them through the `app_retention` connection and
  records `audit.retention_archived`. `audit:verify` starts from the first
  remaining row and checks its `prev_hash` against the last manifest. Locally
  the bucket is MinIO.

**3.4 Consents and acknowledgments**
- The only consent purpose is `photo`. A photo upload needs the `consent`
  field; Employees calls `ConsentRegistry::give()` in the same transaction,
  writing evidence `{method: recorded_by_hr, recorded_by, notice_version}`.
- Withdrawal (`POST /employees/{id}/consents/photo/withdraw`,
  `employees.manage`, route owned by Privacy) sets `withdrawn_at`, and
  Employees deletes the photo and clears `photo_key` and `photo_consent_at`.
  `DELETE …/photo` does not withdraw consent. No upload while consent is
  withdrawn unless it is given again.
- `GET /privacy/acknowledgments?filter[notice_version]=` lists active users with
  acknowledged or pending status and the time.

**3.5 Incident and breach register**
- Fields: title, category, severity, discovered at, reported by (note),
  systems affected, data affected, estimated subjects, containment actions,
  timeline events, root cause, corrective actions, lessons learned. All free
  text passes the PAN detector.
- **72-hour clock:** marking `is_personal_data_breach` sets
  `npc_deadline_at = discovered_at + 72 h`; changing `discovered_at` recomputes
  it (audited); clearing the flag needs a reason and clears the deadline.
- **Reminders:** `privacy:breach-reminders` runs every five minutes. For each
  open breach without `npc_notified_at` it sends reminders at 24 h, 48 h and
  66 h after discovery and an overdue one at 72 h, each recorded once as an
  incident event (`reminder_24h`, `reminder_48h`, `reminder_66h`, `overdue`).
  A reminder is an `alert`-level log record `BREACH_NPC_REMINDER` (incident and
  hours left only) plus a mail to every active `privacy.manage` holder with the
  incident ULID, deadline and a link, no details.
- **Close** (`POST /privacy/incidents/{id}/close`) needs root cause, corrective
  actions and lessons learned, and for a breach also `npc_notified_at` and
  either `subjects_notified_at` or a note saying why subjects were not
  notified.
- NPC and data-subject notification templates are Markdown files in
  `docs/privacy/templates/`, linked from the breach runbook and the incident
  page; the server doesn't fill them.

**3.6 Anonymizers**
- The hash is the first 8 hex characters of HMAC-SHA256 of the subject ULID with
  `BLIND_INDEX_KEY`, so a person gets the same `ANONYMIZED-{hash8}` everywhere.
  - **Employees:** names become `ANONYMIZED-{hash8}`; every `_enc` column and
    blind index is nulled; the photo is deleted; `status = anonymized`;
    employment dates, department, position, status and pay rates stay.
  - **Identity:** account disabled, sessions revoked, `username` becomes
    `anon-{hash8}`, email nulled, display name `ANONYMIZED-{hash8}`, MFA and
    recovery codes deleted.
  - **Payroll:** after retention, entry name snapshots are replaced; amounts
    stay.
  - **Sales:** after retention, discount references are nulled; `cashier_name`
    stays (it follows `identity.accounts`).
  - **Reporting:** payroll entry and access review names follow Payroll and
    Identity.
  - **Audit:** unchanged (PI is redacted at write time; append-only).
- Every anonymizer is idempotent, irreversible, re-auth protected and tested.
- Privacy actions are audited with the DSAR, incident, hold or rule as subject
  and `changes` holding only codes, statuses, counts and categories
  (`privacy.dsar_*`, `privacy.retention_*`, `privacy.legal_hold_*`,
  `privacy.consent_*`, `privacy.incident_*`, `audit.retention_archived`). A
  test runs every action and checks no requester name, contact, incident text
  or employee name reaches `aud_logs.changes`.

**3.7 Compliance documentation pack**
- **Control tags:** tests carry Pest groups `control:<ID>` (per test, or
  `pest()->group(...)` for a whole file). Controls only configuration or a
  document can show are listed in `docs/security/manual-evidence.yaml`
  (control, evidence path, owner).
- **Controls matrix:** `php artisan compliance:controls-matrix` reads the
  control IDs and text from `project-prompt-specs/03-security-compliance.md`,
  the `control:` groups from the tests and the manual evidence file, and writes
  `docs/security/controls-matrix.md` (control → implementation note → tests →
  manual evidence → framework references). `--check` fails if a control has no
  evidence or the committed file differs from a fresh generation. `make
  compliance` regenerates it and CI runs `--check` (in a one-off container with
  the repository mounted read-only). Editing spec 03 therefore means
  regenerating the matrix.
- **Data inventory:** `docs/privacy/data-inventory.md` is hand-written;
  `DataInventoryTest` checks it against the code's classification map.
- **Other documents:** `docs/privacy/ropa.md`, `pia-template.md` (prefilled for
  HR, payroll and POS), `cross-border-transfer.md` (DATA-07),
  `npc-registration-assessment.md` (DATA-08); `docs/security/asvs-checklist.md`
  (ASVS 5.0 chapters mapped to 03, per-requirement status in spec 14);
  `docs/security/policies/` (12 policy templates with placeholders); and
  `docs/runbooks/` with `incident-response.md`, `breach-notification.md`,
  `dsar-handling.md`, `offboarding.md`, `retention-run.md` and a `README.md`
  index that links the deployment runbooks from spec 13.

## 4. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `prv_dsars` | `id`, `ulid`, `type`, `requester_name_enc`, `requester_contact_enc`, `subject_employee_ulid` NULL, `subject_user_ulid` NULL, `received_at`, `due_at`, `status`, `verified_by/at`, `outcome` (JSON summary), `legal_basis_note`, `closed_at`, `version` |
| `prv_dsar_events` | `dsar_id`, `actor_ulid`, `action` (e.g. `due_extended`, `exported`, `correction_opened`), `note`, `occurred_at` |
| `prv_dsar_attachments` | `id`, `ulid`, `dsar_id`, `object_key`, `media_type`, `byte_size`, `sha256`, `uploaded_by`, `uploaded_at` (write-once) |
| `prv_retention_rules` | `category`, `retain_days`, `action` (anonymize/delete/archive/block), `basis_note`, `version`, `active`, `updated_by/at` |
| `prv_legal_holds` | `subject_type`, `subject_ulid`, `reason`, `placed_by/at`, `released_by/at` (the release reason is audited) |
| `prv_disposal_log` | `run_ulid`, `category`, `rule_version`, `action`, `record_count`, `dry_run`, `occurred_at` |
| `prv_consents` | `employee_ulid`, `purpose`, `given_at`, `withdrawn_at`, `evidence` |
| `prv_acknowledgments` | (created in 06; reported here) |
| `prv_incidents` / `prv_incident_events` | `ulid`, `title`, `category`, `severity`, `discovered_at`, `reported_by_note`, `systems_affected`, `data_affected`, `containment_actions`, `is_personal_data_breach`, `npc_deadline_at`, `npc_notified_at`, `subjects_notified_at`, `est_subjects`, `status`, `root_cause`, `corrective_actions`, `lessons_learned` / timeline events with `action` |

`hr_employees` gains `blocked_at`.

## 5. Endpoints

| Method | Path | Permission |
|---|---|---|
| GET / POST | `/privacy/dsars` | `privacy.manage` |
| GET / PATCH | `/privacy/dsars/{id}` | `privacy.manage` · `If-Match` |
| POST | `/privacy/dsars/{id}/verify-identity` · `/close` | `privacy.manage` + re-auth |
| POST | `/privacy/dsars/{id}/export` | `privacy.manage` + re-auth · exports rate limit → 201 with the passphrase once |
| POST | `/privacy/dsars/{id}/anonymize` | `privacy.manage` + re-auth · `Idempotency-Key` |
| POST | `/privacy/dsars/{id}/attachments` | `privacy.manage` · multipart · upload throttle |
| GET | `/privacy/dsars/{id}/attachments/{attachmentId}` | `privacy.manage` |
| GET / PUT | `/privacy/retention-rules` | `privacy.manage` (PUT + re-auth) |
| POST | `/privacy/retention/dry-run` | `privacy.manage` → counts per category |
| GET / POST | `/privacy/legal-holds` | `privacy.manage` |
| POST | `/privacy/legal-holds/{id}/release` | `privacy.manage` + re-auth |
| GET | `/privacy/consents` · `/privacy/acknowledgments` | `privacy.manage` |
| POST | `/employees/{id}/consents/{purpose}/withdraw` | `employees.manage` |
| GET | `/privacy/incidents` · `/privacy/incidents/{id}` | `privacy.incidents.read` |
| POST / PATCH | `/privacy/incidents` · `/{id}` · `/{id}/events` · `/{id}/close` | `privacy.manage` |

**Domain error codes:** `DSAR_INVALID_TRANSITION`, `DSAR_NOT_VERIFIED`,
`DSAR_CLOSED`, `DSAR_DENIAL_NEEDS_BASIS`, `DSAR_DUE_ALREADY_EXTENDED`,
`DSAR_NOT_ERASURE`, `DSAR_ERASURE_NOT_RUN`, `DSAR_SUBJECT_EMPLOYED`,
`ATTACHMENT_MISSING`, `LEGAL_HOLD_ACTIVE`, `LEGAL_HOLD_ALREADY_RELEASED`,
`RETENTION_BELOW_FLOOR`, `RETENTION_UNKNOWN_CATEGORY`,
`RETENTION_DUPLICATE_CATEGORY`, `CONSENT_NOT_ACTIVE`,
`PHOTO_CONSENT_REQUIRED`, `INCIDENT_CLOSED`, `INCIDENT_NOT_CLOSABLE`.

## 6. Acceptance criteria

- [ ] A DSAR access request produces an encrypted ZIP containing the subject's data from every module (fixture subject with data in all modules), and nobody else's data (a second subject's records are absent); the passphrase is shown once and stored nowhere.
- [ ] Erasure anonymizes non-retained data and blocks retained data; a legal hold prevents both; a current employee is refused; the outcome summary lists every category with its basis.
- [ ] The retention dry-run reports exact counts; the real run disposes of only eligible records; the disposal log has counts and no PI; a second run disposes of nothing; floors are enforced.
- [ ] The audit archive keeps the chain verifiable across the archived rows.
- [ ] Marking an incident as a personal data breach sets `npc_deadline_at = discovered_at + 72 h` and sends each reminder exactly once (frozen-clock test).
- [ ] `controls-matrix.md` lists every control ID in 03 with at least one linked test or manual evidence entry; CI fails if a control has none or the file is stale.
- [ ] Every privacy action is audited without PI in the audit `changes`.
- [ ] Authorization matrix extended; every Privacy Center page passes the Playwright matrix.

## 7. Provides

- `PersonalDataProvider`, `RetentionHandler`, `Anonymizer`, `ConsentRegistry` (Shared) and `PrivacyPendingActions`
- The retention job as the single path for disposing of business data
- The compliance documentation pack and controls matrix (used in spec 14 go-live)
