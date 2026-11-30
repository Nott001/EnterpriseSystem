# Audit module

- **Owns:** Append-only, hash-chained audit trail.
- **Tables:** `aud_`
- **Built in spec:** 04 (write side), 06 (viewer)
- **Published contracts:** `AuditLogger`, `AuditSubject`, `AuditOutcome`, `ClassificationRegistry`, `FieldClassification` (all in `Contracts\`). Command: `audit:verify`.

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.
