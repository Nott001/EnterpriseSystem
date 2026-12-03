# Spec 12 — Privacy and Compliance Operations Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task (the owner prefers sequential builds without subagents). Steps use checkbox (`- [ ]`) syntax for tracking.

**Start condition:** build only after PR #14 (Spec 11) is merged. First step of Task 1: `git fetch`, merge `origin/main` into `spec/12-privacy-compliance-ops`, run `make test` and confirm green.

**Goal:** Make the Data Privacy Act duties operable in the app: DSARs, retention and disposal, legal holds, consents, the incident register with its 72-hour clock, per-module anonymizers, and a generated compliance pack.

**Architecture:**
- The privacy contracts live in `modules/Shared/Application/Privacy/` (ADR 036 item 3). Each module implements them in its own `Privacy/` folder and tags them in its service provider. Privacy collects them by tag.
- Privacy owns the `prv_` tables, the Privacy Center API and the scheduled jobs.
- Reporting publishes `BundleExports` so the DSAR access bundle goes through the Spec 11 export pipeline as an AES-256 ZIP.
- Alerts are `alert`-level log records (ADR 022). Spec 13 routes them to SNS.

**Tech Stack:** PHP 8.4 / Laravel 13, MySQL 8.4, Pest; vanilla JS Web Components, Vitest, Playwright. No new dependencies (`ext-zip` is already in the image).

**Spec:** `project-prompt-specs/12-privacy-compliance-ops.md`; decisions in `docs/adr/036-spec-12-grilling-decisions.md`; tables in `01b-database-standard.md` §6.8 (with ADR 036's amendments).

## Global Constraints

- ULIDs only in the API. Times stored in UTC. DSAR working days and the job schedule use Asia/Manila.
- Unknown request fields → 422. Every route declares a permission (AC-01). `If-Match` on `PATCH /privacy/dsars/{id}` and `PATCH /privacy/incidents/{id}`.
- Re-auth on: DSAR verify-identity, export, anonymize, close; retention-rule PUT; legal-hold release. `Idempotency-Key` on anonymize.
- No cross-module joins or models. Privacy uses Contracts and Shared only (Deptrac unchanged).
- Audit `changes` for privacy actions hold codes, statuses, counts and categories only. No PI (ADR 036 item 27).
- `prv_disposal_log`, `prv_dsar_events`, `prv_incident_events` are append-only (`app_rw` has SELECT, INSERT only).
- All free text passes the PAN detector (VAL-08).
- UI: 320 px and up, 44 px targets, WCAG 2.2 AA, keyboard-operable, tables become cards below 640 px.
- Migrations: `backend/modules/Privacy/Database/Migrations/2026_12_08_0000NN_privacy_*.php`; Employees' `blocked_at` in `backend/modules/Employees/Database/Migrations/2026_12_08_000001_employees_add_blocked_at.php`.

## Review Focus

1. **Bundle isolation:** a DSAR for employee A, with employee B sharing a department, pay run, terminal and audit history, returns none of B's names, IDs or amounts. Test in Task 9.
2. **Retention idempotency:** running the real job twice disposes of rows only once; the dry run matches the real run's counts exactly; held subjects are untouched. Test in Task 4.
3. **Erasure vs retention vs hold:** a separated employee inside the payroll retention period gets employee data erased only where no rule covers it, payroll blocked with basis and end date, and nothing at all when a hold exists. Test in Task 10.
4. **72-hour clock:** deadline = `discovered_at + 72 h`; each reminder fires once at 24/48/66 h and the overdue one at 72 h, under a frozen clock. Test in Task 12.
5. **Audit archive:** after archiving, `audit:verify` still passes, and the archive file's hash matches its manifest. Test in Task 5.
6. **No PI in audit or disposal log.** Test in Task 13.

---

## File map

**Backend, Shared (new):** `Application/Privacy/{PersonalDataProvider,RetentionHandler,Anonymizer,ConsentRegistry,ConsentWithdrawalHandler,SubjectRef,PersonalDataSet,InventoryEntry,RetentionCategory,DisposalResult,AnonymizationPlan,AnonymizationResult,HeldSubjects,AnonymizedName}.php`.

**Backend, Privacy (new):**
- `Database/Migrations/*` (9 tables), `Database/Seeders/RetentionRulesSeeder.php`.
- `Domain/`: `Dsar` (status machine), `WorkingDays`, `Incident` (deadline and close rules), `RetentionRule` (floors), `LegalHold`.
- `Application/Dsars/`, `Application/Retention/`, `Application/LegalHolds/`, `Application/Consents/`, `Application/Incidents/`, `Application/Acknowledgments/`, `Application/Registry/PrivacyParticipants.php` (tag collector), `Application/Bundle/DsarBundleSource.php`, `Application/PendingActions.php`.
- `Infrastructure/Console/{RetentionCommand,BreachRemindersCommand,ControlsMatrixCommand,DataInventoryCommand}.php`, `Infrastructure/Jobs/RunRetentionCategory.php`, `Infrastructure/Mail/BreachReminderMail.php`, persistence records.
- `Http/` controllers, FormRequests, `routes.php`.
- `Contracts/PrivacyPendingActions.php`.

**Backend, other modules** (each in a `Privacy/` folder plus provider tags):
- Employees: provider, anonymizer, retention handlers (`employees.master`, `employees.block`), consent withdrawal handler, `blocked_at` filtering, photo upload consent.
- Identity: provider, anonymizer, handlers (`identity.accounts`, `identity.login_attempts`, `identity.password_resets`); seeder permissions; DPO MFA.
- Payroll: provider, anonymizer, handler (`payroll.records`).
- Sales: provider, anonymizer, handlers (`sales.discount_references`, `sales.authorizations`).
- Reporting: provider, anonymizer, handlers (`reporting.payroll_entries`, `reporting.exports`); `Contracts/BundleExports.php`, `Contracts/BundleSource.php`; ZIP writer; Pending actions additions.
- Audit: provider, handler (`audit.logs` archive), verify anchor.
- Shared: handler (`shared.idempotency_keys`).

**Infra/docs:** `infra/db/grants.sql` (`app_retention`, new append-only tables), `docker-compose.yml` (retention DB user env), `config/privacy.php`, `routes/console.php`, `.github/workflows/ci.yml` (`--check` steps), `docs/openapi.yaml`, 01b, `docs/security/**`, `docs/privacy/**`, `docs/runbooks/**`, module READMEs.

**Frontend:** `src/modules/privacy/`: `register.js`, `privacy-center-page.js`, `dsar-list.js`, `dsar-detail-page.js`, `dsar-outcome-letter.js`, `retention-tab.js`, `legal-holds-tab.js`, `consents-tab.js`, `acknowledgments-tab.js`, `incident-list.js`, `incident-detail-page.js`, `deadline-badge.js`, `services/privacy-api.js`. Employees photo dialog gains the consent checkbox; employee edit page reads `?dsar=`. Pending actions widget items. e2e: `e2e/privacy.spec.js`.

---

### Task 1: Schema, permissions, settings, grants

**Files:**
- Create: 9 Privacy migrations, Employees `blocked_at` migration, `config/privacy.php`, `Privacy/Tests/Feature/Schema/Spec12SchemaTest.php`, `RetentionRulesSeeder`.
- Modify: 01b §6.3, §6.8, §12 (ADR 036 amendments); `IdentitySeeder` (`privacy.manage` → SUPER_ADMIN, DPO; `privacy.incidents.read` → SUPER_ADMIN, DPO, AUDITOR; DPO MFA-required); `AuthorizationMatrixTest`; `infra/db/grants.sql` (append-only `prv_*` tables, `app_retention` user); `docker-compose.yml` and `.env.example` (`DB_RETENTION_USERNAME/PASSWORD`, synthetic local values); `config/database.php` (`retention` connection); `SettingsSchema` registration `privacy.dsar_due_working_days` (int, 5–30, default 15).

- [ ] **Step 1:** Merge `origin/main` (see Start condition).
- [ ] **Step 2:** Write `Spec12SchemaTest` (columns, types, nullability, keys, indexes per 01b §6.8 as amended, `hr_employees.blocked_at`), a grants test (`app_rw` UPDATE on each new append-only table fails), a seeder idempotency test (two runs, same rows, 16 categories, version 1), and matrix rows for the two permissions.
- [ ] **Step 3:** Run them. Expect FAIL.
- [ ] **Step 4:** Implement migrations, seeders, config, settings, grants, compose.
- [ ] **Step 5:** Run them plus `SchemaLintTest`, `MigrationRoundTripTest`, `make ci-migrations`. Expect PASS.
- [ ] **Step 6:** Commit: `feat(privacy): prv_ tables, blocked_at, retention rules seed, permissions and grants`.

### Task 2: Shared privacy contracts and the participant registry

**Files:** Shared `Application/Privacy/*`; `Privacy/Application/Registry/PrivacyParticipants.php`; `Shared/Tests/Unit/Privacy/*`, `Privacy/Tests/Feature/Registry/PrivacyParticipantsTest.php`.

**Interfaces (Produces):**
- `SubjectRef(?string $employeeUlid, ?string $userUlid)`.
- `PersonalDataProvider`: `module(): string`; `collect(SubjectRef $s): PersonalDataSet` (`json: array`, `datasets: array<string, list<array<string,string|int|null>>>`); `inventory(): list<InventoryEntry>`.
- `RetentionHandler`: `category(): string`; `count(int $retainDays, HeldSubjects $held, DateTimeImmutable $now): int`; `dispose(int $retainDays, HeldSubjects $held, DateTimeImmutable $now, int $batch): DisposalResult` (`count`, `action`).
- `Anonymizer`: `module(): string`; `plan(SubjectRef $s, HeldSubjects $held, RetentionRules $rules): AnonymizationPlan` (list of `{category, outcome: erase|block|held, basis, retain_until}`); `apply(SubjectRef $s, AnonymizationPlan $p): AnonymizationResult`.
- `ConsentRegistry`: `give(string $employeeUlid, string $purpose, array $evidence): void`; `active(string $employeeUlid, string $purpose): bool`. `ConsentWithdrawalHandler`: `purpose(): string`; `withdrawn(string $employeeUlid): void`.
- `HeldSubjects`: `has(string $type, string $ulid): bool`, `ulids(string $type): list<string>`.
- `AnonymizedName::for(string $ulid): string` → `ANONYMIZED-{hash8}` (HMAC with `BLIND_INDEX_KEY`).
- `PrivacyParticipants`: `providers()`, `handlers()` (keyed by category, duplicate category → exception at boot), `anonymizers()`.

- [ ] **Step 1:** Tests: `AnonymizedName` is stable and 8-hex; registry collects tagged fakes and rejects a duplicate category; `SubjectRef` needs at least one ULID.
- [ ] **Step 2:** FAIL → implement → PASS. `make analyse` (Deptrac clean).
- [ ] **Step 3:** Commit: `feat(shared): privacy contracts and participant registry`.

### Task 3: Retention rules and legal holds API

**Files:** `Privacy/Domain/{RetentionRule,LegalHold}.php`, `Application/Retention/{ListRules,UpdateRules}.php`, `Application/LegalHolds/{PlaceHold,ReleaseHold,ListHolds,HeldSubjectsQuery}.php`, controllers, requests, routes; tests in `Privacy/Tests/Feature/{RetentionRulesApiTest,LegalHoldsApiTest}.php`.

**Endpoints:** `GET/PUT /privacy/retention-rules` (PUT: re-auth, reason, body `{rules: [{category, retain_days, basis_note}], reason}`); `GET/POST /privacy/legal-holds`, `POST /privacy/legal-holds/{id}/release` (re-auth, reason).

- [ ] **Step 1:** Tests: PUT writes version 2 and deactivates version 1; `payroll.records` at 3649 → 422 `RETENTION_BELOW_FLOOR`; unknown category → 422; PUT without re-auth → 403 re-auth problem; hold placed then released keeps the row with `released_at`; a duplicate active hold → 409; Auditor → 403; each action audited with no PI.
- [ ] **Step 2:** FAIL → implement → PASS.
- [ ] **Step 3:** Commit: `feat(privacy): retention rules with floors and versions; legal holds`.

### Task 4: Retention handlers, the job and the dry run

**Files:** each owner's `Privacy/*RetentionHandler.php` (all categories in ADR 036 item 13 except `audit.logs`, which is Task 5); `Privacy/Application/Retention/{RunRetention,DryRun}.php`; `Infrastructure/Jobs/RunRetentionCategory.php`; `Infrastructure/Console/RetentionCommand.php`; the existing purge commands rewired to the handlers; `routes/console.php` (`privacy:retention` 02:30 Manila, `withoutOverlapping`); tests `Privacy/Tests/Feature/Retention/*`, plus one handler test per module.

**Endpoint:** `POST /privacy/retention/dry-run` → `{data: {run_id, categories: [{category, rule_version, action, count}]}}`.

- [ ] **Step 1:** Per-handler tests with the `Clock` frozen: rows on both sides of the cut-off; held subject skipped; second `dispose` returns 0. `employees.block` sets `blocked_at` only; `employees.master` anonymizes; `payroll.records` cut-off is 31 Dec of the pay year + 3650 days.
- [ ] **Step 2:** Job tests: dry run counts equal the real run's counts; `prv_disposal_log` rows have category, version, action, count and no other data; a handler that throws leaves other categories done, writes a `RETENTION_FAILED` alert (assert with `Log::spy`), and the run reports the failure; existing purge command tests still pass.
- [ ] **Step 3:** FAIL → implement → PASS.
- [ ] **Step 4:** Commit: `feat(privacy): retention handlers per module, nightly job, dry run and disposal log`.

### Task 5: Audit archive

**Files:** `Audit/Privacy/AuditArchiveHandler.php`, `Audit/Application/ArchiveWriter.php`, changes to the verify command; `Audit/Tests/Feature/AuditArchiveTest.php`.

- [ ] **Step 1:** Tests (MinIO backups disk faked with `Storage::fake`): 400-day-old rows are written as gzip NDJSON with a manifest whose SHA-256 matches the file; the rows are deleted through the `retention` connection; an `audit.archived` entry records the manifest; `audit:verify` passes after archiving; tampering with a remaining row still fails verify; a chain break inside the archive range aborts the archive and deletes nothing; `app_rw` still cannot delete `aud_logs`.
- [ ] **Step 2:** FAIL → implement → PASS.
- [ ] **Step 3:** Commit: `feat(audit): archive aged audit rows to S3 with a verifiable anchor`.

### Task 6: Anonymizers and blocking

**Files:** `{Employees,Identity,Payroll,Sales,Reporting}/Privacy/*Anonymizer.php`; Employees read paths filter `blocked_at` (directory, detail, reports source, export rows, `EmployeeDirectory`) with a `privacy.manage` bypass on detail; tests per module.

- [ ] **Step 1:** Tests:
  - Employees: names → `ANONYMIZED-{hash8}`, all `_enc` and `_bidx` null, photo object deleted, `status = anonymized`, dates, department and rates unchanged; second run changes nothing; a blocked employee returns 404 to HR and 200 to a DPO; directory and exports exclude them.
  - Identity: account disabled, sessions gone, username `anon-{hash8}`, email null, MFA and recovery codes deleted.
  - Payroll: plan returns `block` with `retain_until` while in retention; after it, names replaced and amounts unchanged.
  - Sales: discount references null after retention only.
  - Reporting: `rpt_payroll_entries` and access review item names replaced.
  - A held subject: every plan returns `held`; `apply` changes nothing.
- [ ] **Step 2:** FAIL → implement → PASS.
- [ ] **Step 3:** Commit: `feat(privacy): per-module anonymizers and employee blocking`.

### Task 7: Personal data providers and inventory entries

**Files:** `{Employees,Identity,Payroll,Sales,Reporting,Audit,Privacy}/Privacy/*PersonalData.php`; tests per module.

- [ ] **Step 1:** Build a fixture subject A and a neighbour B in the same department, pay run, terminal and audit history (`Privacy/Tests/Support/TwoSubjects.php`, through real use cases). Tests: each provider returns A's data; none of B's ULIDs, names or amounts appear in A's set (search the serialized set); Audit shows other actors as their role only; Sales returns A's cashier activity without customer references; each provider's `inventory()` covers every classified field of its tables.
- [ ] **Step 2:** FAIL → implement → PASS.
- [ ] **Step 3:** Commit: `feat(privacy): personal data providers in every module`.

### Task 8: DSAR register

**Files:** `Privacy/Domain/{Dsar,WorkingDays}.php`; `Application/Dsars/{CreateDsar,UpdateDsar,VerifyIdentity,ExtendDue,DenyDsar,ListDsars,ShowDsar,AddAttachment,DownloadAttachment}.php`; controllers, requests, resources, routes; tests `Privacy/Tests/Unit/{DsarTest,WorkingDaysTest}.php`, `Privacy/Tests/Feature/Dsars/*`.

**Endpoints:** `GET/POST /privacy/dsars`; `GET/PATCH /privacy/dsars/{id}` (`If-Match`); `POST …/verify-identity` (re-auth); `POST …/attachments` (multipart, `uploads` limit); `GET …/attachments/{attachmentId}`.

- [ ] **Step 1:** Unit: a DSAR received Friday 2026-12-04 18:00 Manila with 15 working days is due 2026-12-25 23:59:59 Manila (Mon–Fri only); illegal transitions throw `DSAR_INVALID_TRANSITION`; deny needs a legal basis.
- [ ] **Step 2:** Feature: create needs a linked employee or user; requester fields never appear in the list; PATCH with a stale ETag → 412; verify without re-auth → 403; PDF attachment accepted and downloaded with `Content-Disposition: attachment`; an EXE renamed `.pdf` → 422; a JPEG is re-encoded; every action adds an event and an audit entry without PI; Auditor → 403.
- [ ] **Step 3:** FAIL → implement → PASS.
- [ ] **Step 4:** Commit: `feat(privacy): DSAR register with working-day due dates, events and attachments`.

### Task 9: DSAR access bundle through the export pipeline

**Files:** `Reporting/Contracts/{BundleExports,BundleSource}.php`, `Reporting/Application/Exports/{RequestBundle,RunBundle,ZipWriter}.php`; `Privacy/Application/Bundle/DsarBundleSource.php`, `Application/Dsars/ExportDsar.php`; tests `Reporting/Tests/Feature/Exports/BundleExportTest.php`, `Privacy/Tests/Feature/Dsars/DsarExportTest.php`.

**Endpoint:** `POST /privacy/dsars/{id}/export` (re-auth, `exports` limit) → 202 with `{export_id, passphrase}`. The passphrase is in this response only.

- [ ] **Step 1:** Tests:
  - `ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256)` is true.
  - On the `TwoSubjects` fixture, the ZIP opens with the passphrase, not without; it has `manifest.json`, one JSON per module and the CSVs; it contains A's SPI; it contains none of B's names, ULIDs or amounts (acceptance 1).
  - CSV cells starting with `=` are escaped; the download is owner-only and expires at 24 h; download is audited; the DSAR gets an `exported` event with counts; the passphrase is not in the DB, logs or audit.
  - An unverified DSAR → 409 `DSAR_NOT_VERIFIED`.
- [ ] **Step 2:** FAIL → implement → PASS. `make analyse`.
- [ ] **Step 3:** Commit: `feat(privacy): DSAR access bundle as an encrypted ZIP through the export pipeline`.

### Task 10: Erasure, outcome and close

**Files:** `Application/Dsars/{AnonymizeSubject,CloseDsar,OutcomeSummary}.php`; tests `Privacy/Tests/Feature/Dsars/DsarErasureTest.php`.

**Endpoints:** `POST /privacy/dsars/{id}/anonymize` (re-auth, `Idempotency-Key`); `POST /privacy/dsars/{id}/close` (re-auth).

- [ ] **Step 1:** Tests (acceptance 2):
  - A separated employee within payroll retention: Identity anonymized, employee master `block`ed (within 3 years) or erased per rules, payroll `block` with basis and `retain_until`; `outcome_summary` lists retained categories with basis.
  - A legal hold on the employee: everything `held`, no data changed.
  - Replay with the same key returns the same response and changes nothing; a different body → 422 `IDEMPOTENCY_KEY_REUSED`.
  - Close sets `completed`, `closed_at`, an event and audit; close of an open erasure DSAR without running anonymize → 409.
- [ ] **Step 2:** FAIL → implement → PASS.
- [ ] **Step 3:** Commit: `feat(privacy): DSAR erasure with block and hold outcomes; close`.

### Task 11: Consents and acknowledgments

**Files:** `Privacy/Application/Consents/{GiveConsent,WithdrawConsent,ListConsents}.php`, `Privacy/Infrastructure/DatabaseConsentRegistry.php`; Employees `UploadPhotoRequest` (`consent_confirmed`), `EmployeePhotos`, `Employees/Privacy/PhotoConsentWithdrawal.php`; `Privacy/Application/Acknowledgments/AcknowledgmentReport.php`; tests.

**Endpoints:** `GET /privacy/consents` (`privacy.manage`); `POST /employees/{id}/consents/photo/withdraw` (`employees.manage`); `GET /privacy/acknowledgments` (`privacy.manage`).

- [ ] **Step 1:** Tests: upload without `consent_confirmed` → 422; upload records a consent with evidence; withdraw deletes the object, nulls `photo_key` and `photo_consent_at`, sets `withdrawn_at`, audits without PI; a second withdraw → 409; the acknowledgment report lists acknowledged and pending users per version.
- [ ] **Step 2:** FAIL → implement → PASS.
- [ ] **Step 3:** Commit: `feat(privacy): photo consent records and withdrawal; acknowledgment report`.

### Task 12: Incidents, the 72-hour clock and reminders

**Files:** `Privacy/Domain/Incident.php`; `Application/Incidents/{CreateIncident,UpdateIncident,AddIncidentEvent,CloseIncident,ListIncidents,ShowIncident,SendBreachReminders}.php`; `Infrastructure/Console/BreachRemindersCommand.php`, `Infrastructure/Mail/BreachReminderMail.php`; `Privacy/Contracts/PrivacyPendingActions.php` and its implementation; `Reporting/Application/Widgets/PendingActionsWidget.php`; tests.

**Endpoints:** `GET/POST /privacy/incidents`, `GET/PATCH /privacy/incidents/{id}` (`If-Match`), `POST …/events`, `POST …/close`. GET for `privacy.incidents.read`.

- [ ] **Step 1:** Unit: breach flag sets deadline = discovered + 72 h; moving `discovered_at` recomputes it; clearing needs a reason; close needs root cause, corrective actions, lessons learned and, for a breach, NPC and subject notification times or a reason.
- [ ] **Step 2:** Feature with a frozen clock (acceptance 4): at +23 h no reminder; at +24 h one `reminder_24h` event, one `BREACH_NPC_REMINDER` alert and one mail per `privacy.manage` user; running again sends nothing new; +48 h, +66 h and +72 h (`overdue`) likewise; `npc_notified_at` set stops them. The mail body contains no incident text. Pending actions shows the breach for a DPO and not for a cashier; DSAR due/overdue counts appear.
- [ ] **Step 3:** FAIL → implement → PASS. Schedule `privacy:breach-reminders` every five minutes.
- [ ] **Step 4:** Commit: `feat(privacy): incident register, 72-hour NPC clock, reminders and pending actions`.

### Task 13: Cross-cutting checks and OpenAPI

**Files:** `Privacy/Tests/Feature/PrivacyAuditNoPiTest.php`, `AuthorizationMatrixTest` rows for every new route, `docs/openapi.yaml`, `frontend/src/modules/audit/action-catalog.js`.

- [ ] **Step 1:** `PrivacyAuditNoPiTest` runs every privacy action with distinctive PI strings and asserts none appear in `aud_logs.changes` or `prv_disposal_log` (acceptance 6). Matrix rows for every route and role (acceptance 7).
- [ ] **Step 2:** Add every endpoint to OpenAPI per 02 §9. Run the contract tests, route drift check and Spectral. Expect PASS.
- [ ] **Step 3:** Commit: `test(privacy): no PI in audit, authorization matrix; docs(openapi): privacy endpoints`.

### Task 14: Control tags, controls matrix and data inventory generators

**Files:** `Privacy/Infrastructure/Console/{ControlsMatrixCommand,DataInventoryCommand}.php`, `Privacy/Application/Compliance/{ControlCatalog,ControlEvidenceScanner,MatrixWriter,InventoryWriter}.php`; `docs/security/manual-evidence.yaml`; `->group('control:…')` added to existing tests across modules; `.github/workflows/ci.yml`; tests `Privacy/Tests/Feature/Compliance/*`.

- [ ] **Step 1:** Tests: the catalog parses every ID from 03 (count asserted); the scanner finds `->group('control:AUTH-04')` in a fixture file; `--check` fails for a control with no test and no manual entry, and for a stale committed file; the inventory writer lists every classified field with class, purpose, basis, retention category and roles.
- [ ] **Step 2:** FAIL → implement → PASS.
- [ ] **Step 3:** Tag at least one existing test per testable control; list the rest (INF, SDLC-01/06/07, OPS-02, CRY-01/02/04 parts, LOG-04/05/06, DATA-07/08, PCI-03) in `manual-evidence.yaml` with a document path. Generate both files. Run `--check` for both. Expect PASS (acceptance 5).
- [ ] **Step 4:** Add both `--check` commands to the CI PHP job.
- [ ] **Step 5:** Commit: `feat(compliance): control-tagged tests, generated controls matrix and data inventory, CI checks`.

### Task 15: Documentation pack

**Files:** `docs/privacy/{ropa,pia-template,cross-border-transfer,npc-registration-assessment}.md`, `docs/privacy/templates/{npc-breach-notification,subject-breach-notification,dsar-outcome-letter}.md`; `docs/security/asvs-checklist.md`; `docs/security/policies/` (12 files); `docs/runbooks/{README,incident-response,breach-notification,dsar-handling,offboarding,retention-run}.md`; Privacy and other module READMEs.

- [ ] **Step 1:** Write the documents. Company, DPO and owner names stay as `{{PLACEHOLDERS}}`. No personal data. Defaults that need the DPO's confirmation are marked.
- [ ] **Step 2:** Link every manual-evidence entry to an existing file; rerun `compliance:controls-matrix --check`.
- [ ] **Step 3:** Commit: `docs(compliance): ROPA, PIA, policies, ASVS checklist, privacy runbooks and templates`.

### Task 16: Privacy Center UI

**Files:** `frontend/src/modules/privacy/*`, nav registration, the Pending actions widget items, the employee photo dialog consent checkbox, the employee edit `?dsar=` banner; Vitest tests beside each module.

- [ ] **Step 1:** Vitest: `deadline-badge` text for 70 h, 5 h and overdue; DSAR status actions shown per status; retention form flags a value below the floor; the outcome letter renders categories and bases; Auditor sees only the Incidents tab.
- [ ] **Step 2:** FAIL → implement → PASS. `npm run lint`, `tsc --noEmit`, build size check.
- [ ] **Step 3:** Commit: `feat(privacy-ui): Privacy Center with requests, retention, holds, consents, acknowledgments and incidents`.

### Task 17: End-to-end, accessibility and responsiveness

**Files:** `frontend/e2e/privacy.spec.js`.

- [ ] **Step 1:** e2e (phone 360, tablet 820, desktop 1440): DPO logs in with MFA, creates a DSAR, verifies (step-up), uploads an attachment, exports and sees the passphrase once, runs erasure, prints the outcome letter; opens a breach and sees the deadline on the dashboard; Auditor reads incidents only; withdrawing photo consent removes the photo; axe clean on every Privacy page; no horizontal scroll at 320 px.
- [ ] **Step 2:** Run the full e2e matrix locally. Expect PASS.
- [ ] **Step 3:** Commit: `test(e2e): Privacy Center flows, axe and viewports`.

### Task 18: Verify, review and report

- [ ] **Step 1:** `make ci` (all gates), the migration round trip, the full e2e matrix.
- [ ] **Step 2:** Run `security-review`, `database-review` and `accessibility-review`. Fix findings test-first.
- [ ] **Step 3:** Write `docs/reports/spec-12-privacy-compliance-ops.md` (acceptance checklist with evidence, STRIDE table, known limitations, what Spec 13 and 14 need: SNS routes for `RETENTION_FAILED` and `BREACH_NPC_REMINDER`, the backups bucket lifecycle for `audit.archive`, the `app_retention` SSM parameter, the ASVS per-requirement pass).
- [ ] **Step 4:** Update `docs/specs-progress.md`, `docs/CHANGELOG.md`, Obsidian notes. Commit, push, open the PR (standing instruction).
- [ ] **Step 5:** Stop.
