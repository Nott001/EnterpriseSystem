# Logging and Monitoring Policy

| | |
|---|---|
| Owner | {{SECURITY_OWNER}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} |
| Scope | Audit trail, application logs, alerts and retention |

> Template for management and DPO review. Not legal advice. Implements **LOG-01–06**, **DATA-05**.

## 1. Audit trail

- Security-relevant actions are recorded in `aud_logs`: who (user, role), what (action code, subject), when (UTC),
  where (IP, user agent, terminal), outcome, reason, and a before/after diff with sensitive fields redacted
  (LOG-01, LOG-03).
- The trail is append-only: the application database user has no UPDATE/DELETE, and there is no API to change rows.
- Each row stores `hash = SHA-256(prev_hash ‖ canonical_json(row))`; `audit:verify` checks the chain (LOG-02).
- Audit rows are exported to a versioned bucket and archived after 365 days, then deleted after 3650 days; the
  archive manifest keeps the chain verifiable (`docs/runbooks/retention-run.md`).

## 2. Application logs

- Structured JSON with a `trace_id`, no PII, secrets, tokens or card data (LOG-04).
- Sent to CloudWatch Logs and retained at least 90 days; audit retention follows Spec 12.
- Payroll amounts, government IDs, bank details, DSAR requester details and incident free text never appear in
  application logs or audit `changes`.

## 3. Alerts

Alerts go through CloudWatch to SNS email (LOG-05). At minimum:

| Alert | Source |
|---|---|
| Repeated lockouts, Super Admin login | Identity, LOG-03 |
| 5xx spike, failed jobs | Application, CloudWatch |
| Audit chain verify failure | `audit:verify` |
| Retention job failure (`RETENTION_FAILED`) | Retention job |
| Breach reminder due (`BREACH_NPC_REMINDER`) | Breach reminders job |
| Budget, disk, CPU, RDS storage thresholds | AWS Budgets, CloudWatch |

Every alert has an owner and a runbook link. Alerts are tested at least annually.

## 4. Access and integrity

- Only authorised roles read logs; audit reads are themselves audited.
- Logs are protected from tampering; the audit chain and bucket versioning are the integrity controls.
- Clock synchronisation uses Amazon Time Sync; all timestamps are UTC (LOG-06).

## 5. Retention

- Login attempts 90 days; application logs 90 days; audit logs 365 days then archive for 3650 days.
- Disposal runs through the retention job and writes a disposal log with counts, not personal data.

## 6. Review

Review log coverage, alerts and retention annually and whenever a new module or sensitive action is added.
