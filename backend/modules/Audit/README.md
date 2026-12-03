# Audit module

- **Owns:** Append-only, hash-chained audit trail.
- **Tables:** `aud_`
- **Built in spec:** 04 (write side), 06 (viewer)
- **Published contracts:** `AuditLogger`, `AuditSubject`, `AuditOutcome`, `ClassificationRegistry`, `FieldClassification`, `AuditTrailQuery`, `ChainStatus` (newest `audit.verified` result) and `ActorDirectory` (implemented by the app over Identity, ADR 026 item 15). Command: `audit:verify`.
- **Viewer (spec 06):** `GET /audit-logs` and `GET /audit-logs/{id}` (`audit.read`); `POST /audit-logs/verify` (`audit.read` + re-auth). Filters are exact matches; `from`/`to` are ISO 8601 timestamps with an offset, forming [from, to). Range verification walks the rows in the range in id order from the row before it and raises `AUDIT_CHAIN_INVALID` when a row is bad. The CSV export is the Reporting pipeline's `audit.logs` report (ADR 035 item 15), which reads `Contracts/AuditTrailExport`; Audit still depends on Shared only.

- **Privacy (Spec 12, ADR 036):** `Privacy/` holds the `PersonalDataProvider` (the subject's own actions and the
  actions on the subject; other actors appear by role only, and before/after diffs keep only the subject's fields)
  and the `audit.logs` retention handler. The handler exports aged rows to the versioned backups bucket as gzip
  NDJSON with a manifest, verifies the chain, then deletes them through the `app_retention` connection; it writes
  `audit.archived`. `audit:verify` anchors on the last archived manifest. Audit itself has no anonymizer: the trail
  is append-only and redacts PI at write time.

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
