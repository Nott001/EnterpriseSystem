# Spec 12 — Privacy and compliance operations: report

- **Branch:** `spec/12-privacy-compliance-ops`. `main` (Specs 10, 11 and 13) was merged in at `40d5469`.
- **Decisions:** ADR 037, with its "Build decisions" section for choices made while building.
- **Scope:** the owner asked to keep Spec 12 simple and to skip parts. What was skipped is listed in section 3.
- **Date:** 2026-12-03

## 1. What was built

| Area | Status | Evidence |
|---|---|---|
| DSAR register: due date, verify, attachments, deny, extend once | ✅ | `Privacy/Tests/Feature/Dsars/DsarRegisterTest.php` |
| Access bundle: AES-256 ZIP through the export pipeline, passphrase shown once | ✅ | `Dsars/DsarExportTest.php` |
| Erasure with erase, block and legal-hold outcomes; close | ✅ | `Dsars/DsarErasureTest.php` |
| Retention schedules, nightly job, dry run, legal holds, disposal log | ✅ | `Retention/*`, `RetentionRulesApiTest`, `LegalHoldsApiTest` |
| Photo consent records; removing a photo withdraws consent | ✅ | `Consents/PhotoConsentTest.php`, `employee-form-page.test.js` |
| Notice acknowledgment report | ✅ | `Consents/AcknowledgmentReportTest.php` |
| Incident register, 72-hour NPC clock, reminders, dashboard pending actions | ✅ | `Incidents/IncidentRegisterTest.php`, `Unit/IncidentTest.php` |
| Every privacy action audited without personal data | ✅ | `PrivacyAuditNoPiTest.php` |
| Every new route in the authorization matrix and OpenAPI | ✅ | `AuthorizationMatrixTest`, `api:drift` (198 operations), Spectral |
| Controls matrix generated from `control:<ID>` test groups and manual evidence | ✅ | `docs/security/controls-matrix.md`, `compliance:controls-matrix --check` in `make ci-php` |
| Privacy Center UI at `/privacy/center` (six tabs, DSAR and incident pages) | ✅ | `privacy-center.test.js` (18 tests) |

## 2. Checks run

- Pest: 1,863 tests, all passing after the last fix (one full run, then the fixed file alone).
- Pint, Larastan (no errors), Deptrac (no violations), `api:drift`, Spectral, the controls matrix check.
- Frontend: ESLint, Prettier, `tsc`, Vitest, production build and size budget all pass.

## 3. Skipped to keep it simple

- **Generated data inventory** (ADR 037 item 30). `docs/privacy/data-inventory.md` stays hand-written;
  `DataInventoryTest` still checks it against the code.
- **Playwright e2e for the Privacy Center.** Covered by Vitest only. Phone, tablet and desktop layouts reuse the
  existing table-to-card and tab components, but were not checked in a browser for this spec.
- **Employee-page DSAR banner** (`?dsar=`), not built.
- **Full review passes.** The security, database and accessibility reviews were short checks of the new code,
  summarised below, not full audits.

## 4. Short reviews

- **Security:** every route needs `privacy.manage` (incident reads: `privacy.incidents.read`); export, erasure,
  close and verify need step-up; erasure needs an Idempotency-Key. Requester details are encrypted. Attachments
  are sniffed and re-encoded and always served as downloads. The bundle passphrase is never stored. Logs carry
  exception classes only.
- **Database:** new `prv_` tables follow 01b. `prv_dsars` is deletable only for the five-year retention.
  `rpt_exports.format` now allows `zip` (01b amended).
- **Accessibility:** the center uses `app-tabs` and `app-data-table`; deadlines are shown in text, not colour only;
  form errors sit on their fields.

## 5. Known limitations

- A blocked or anonymized employee cannot be named in a new DSAR by employee ID.
- Erasure is refused while the employee still works here.
- Retention defaults, floors and the DSAR due period still need the DPO or counsel to confirm.
