# ADR 022 — Security alerts as log records until Spec 13

- **Status:** Accepted (2026-11-30, Spec 05 grilling)

## Context

LOG-05 wants alerts (CloudWatch → SNS email) for repeated lockouts and every Super Admin login. CloudWatch and SNS arrive with Spec 13.

## Decision

Spec 05 writes a structured log record at `alert` level with a stable `security_alert` code (`SUPER_ADMIN_LOGIN`, `ACCOUNT_LOCKED`, `REPEATED_LOCKOUT`), the user ULID and the trace ID, and no personal data. Spec 13 adds the CloudWatch metric filter and SNS topic that turn these records into email. The app sends no alert email itself.

## Consequences

- The alert points exist and are tested now. Delivery depends on Spec 13, which the Spec 05 report lists as a known limitation.
