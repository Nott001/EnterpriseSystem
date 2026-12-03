# Breach Management Policy

| | |
|---|---|
| Owner | {{DPO_NAME}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} |
| Scope | Personal data breaches and suspected breaches |

> Template for DPO, management and counsel review. Not legal advice. Implements **DATA-06**, **LOG-05**,
> **OPS-01** and NPC Circular 16-03 as applicable. The procedure is in `docs/runbooks/breach-notification.md`.

## 1. Definition

A personal data breach is a breach of security leading to accidental or unlawful destruction, loss, alteration,
unauthorised disclosure of, or access to, personal data. It can be confidentiality, integrity or availability.

## 2. Principles

- Report early; do not wait for full facts.
- Assess likelihood of serious harm to data subjects.
- If a personal data breach is likely to cause serious harm, notify the **NPC within 72 hours** of discovery.
- Notify affected data subjects when required, in clear language.
- Preserve evidence and record every decision.

## 3. Roles

| Role | Responsibility |
|---|---|
| Discoverer | Report immediately to {{SECURITY_OWNER}} and {{DPO_EMAIL}} |
| DPO | Lead the breach assessment, decide notification, approve notices |
| Security owner | Contain, investigate, preserve evidence, recover |
| Management | Approve communications and resources |
| Counsel | Legal advice and regulator engagement |

## 4. Breach workflow

1. **Detect and record:** note discovery time (UTC) and open an incident (`/privacy/incidents`).
2. **Contain:** stop the loss, revoke access, rotate secrets, isolate systems.
3. **Assess:** data categories, number of subjects, sensitivity, safeguards, likely harm.
4. **Decide:** mark `is_personal_data_breach`; if likely serious harm, set the 72-hour clock.
5. **Notify NPC:** use the NPC template and record `npc_notified_at`.
6. **Notify subjects:** when required, use the subject template and record `subjects_notified_at`, or record why
   not.
7. **Recover and fix:** eradicate the cause, restore service, verify integrity and the audit chain.
8. **Close:** root cause, corrective actions and lessons learned; for a breach, notification times or a reason.
9. **Review:** update risk, ROPA, PIA and controls; keep evidence.

## 5. Timing and reminders

- Deadline = discovery + 72 hours. The system shows the deadline and sends reminders at 24, 48 and 66 hours and an
  overdue alert at 72 hours.
- Setting `npc_notified_at` stops the reminder clock.
- If facts are incomplete at 72 hours, send an initial notification and update later.

## 6. Records

Keep the incident timeline, affected categories, decisions, notices, evidence and lessons learned. Do not copy
personal data into general email or chat. Retain per the incident retention rule.

## 7. Testing and review

Exercise this policy and the runbook at least annually. Review after every breach and whenever the law changes.
