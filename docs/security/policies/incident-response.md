# Incident Response Policy

| | |
|---|---|
| Owner | {{SECURITY_OWNER}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} |
| Scope | Security and privacy incidents affecting company systems or data |

> Template for management, DPO and counsel review. Not legal advice. Implements **DATA-06**, **LOG-05**,
> **OPS-01**. The operational steps are in `docs/runbooks/incident-response.md` and
> `docs/runbooks/breach-notification.md`.

## 1. Purpose

Detect, contain, eradicate, recover from and learn from incidents, and meet the 72-hour personal-data-breach duty.

## 2. Severity

| Severity | Examples | Target response |
|---|---|---|
| Critical | Confirmed breach of SPI, ransomware, full outage | Immediate; notify DPO and management |
| High | Likely breach, privilege compromise, major outage | Within 1 hour |
| Medium | Contained security event, degraded service | Within 4 hours |
| Low | Minor policy breach, suspicious activity | Within 1 business day |

## 3. Roles

| Role | Responsibility |
|---|---|
| Incident lead | {{SECURITY_OWNER}}; runs the response and keeps the timeline |
| DPO | Assesses personal-data breach, notification, ROPA impact |
| Management | Business decisions, communications, approvals |
| Counsel | Legal advice and regulator engagement (with the DPO) |
| System owners | Containment and recovery in their area |

## 4. Phases

1. **Detect and report:** anyone reports to {{SECURITY_OWNER}} and {{DPO_EMAIL}}. Record discovery time in UTC.
2. **Triage:** classify severity and whether personal data is involved; open an incident in the Privacy Center.
3. **Contain:** stop the spread, preserve evidence, revoke access and rotate secrets if needed.
4. **Assess:** scope systems, data categories and estimated subjects; decide the breach likelihood-of-harm test.
5. **Notify:** if a personal-data breach likely to cause serious harm, start the 72-hour NPC clock and follow the
   breach runbook; notify affected data subjects as required.
6. **Eradicate and recover:** fix the cause, restore service, verify integrity (including the audit chain).
7. **Review:** root cause, corrective actions and lessons learned; closing a breach incident needs notification
   times or a documented reason for not notifying.
8. **Record:** update the incident register, evidence and, if processing changed, the ROPA/PIA.

## 5. Evidence and communications

- Keep a timeline, decisions, notifications and artefacts; never copy personal data into chat or email.
- Communicate with the DPO and management through agreed channels; one spokesperson.
- Preserve logs and backups; do not destroy evidence.

## 6. Testing and review

- Exercise the incident and breach runbooks at least annually.
- Review this policy after every Critical or High incident and annually.
