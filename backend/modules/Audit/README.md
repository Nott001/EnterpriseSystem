# Audit module

- **Owns:** Append-only, hash-chained audit trail.
- **Tables:** `aud_`
- **Built in spec:** 04 (write side), 06 (viewer)
- **Published contracts:** `AuditLogger`, `AuditSubject`, `AuditOutcome`, `ClassificationRegistry`, `FieldClassification`, `AuditTrailQuery`, `ChainStatus` (newest `audit.verified` result) and `ActorDirectory` (implemented by the app over Identity, ADR 026 item 15). Command: `audit:verify`.
- **Viewer (spec 06):** `GET /audit-logs` and `GET /audit-logs/{id}` (`audit.read`); `POST /audit-logs/verify` and `POST /audit-logs/export` (`audit.read` + re-auth; export also `throttle:exports`). Filters are exact matches; `from`/`to` are ISO 8601 timestamps with an offset, forming [from, to). Range verification walks the rows in the range in id order from the row before it and raises `AUDIT_CHAIN_INVALID` when a row is bad. Exports stop at 10,000 rows (`EXPORT_TOO_LARGE`) and guard every cell against CSV injection (VAL-06).

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
