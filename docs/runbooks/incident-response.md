# Incident response runbook

> Operational companion to `docs/security/policies/incident-response.md`. Not legal advice. Use synthetic examples
> only in this repo. If personal data is involved, switch to
> [breach-notification.md](breach-notification.md).

## 1. Report and open

1. Anyone who suspects an incident contacts {{SECURITY_OWNER}} and {{DPO_EMAIL}} immediately. Do not investigate
   alone or delete evidence.
2. The incident lead ({{SECURITY_OWNER}}) records the **discovery time in UTC**, opens an incident in
   `/privacy/incidents`, and starts a timeline.
3. Classify severity: Critical / High / Medium / Low (see the policy).

## 2. Triage questions

- What systems and data are affected? Is personal data involved (PI/SPI)?
- How many data subjects, and which categories?
- Is it contained? Is it ongoing?
- What is the likely harm? Is a breach notification assessment needed?
- What evidence must be preserved (logs, snapshots, messages)?

If personal data is involved, notify the DPO now and open the breach assessment in parallel.

## 3. Contain

- Revoke compromised accounts and sessions; rotate keys or credentials if exposed (CRY-04, CRY-05).
- Isolate affected hosts or services; block abusive traffic; disable a vulnerable feature.
- Preserve logs and take snapshots **before** changes where possible.
- Keep actions and times in the incident timeline.

## 4. Assess and decide

- Scope the data and subjects with the DPO.
- Decide whether it is a personal data breach likely to cause serious harm.
- If yes, follow [breach-notification.md](breach-notification.md) and start the 72-hour clock.
- Decide whether to notify management, counsel, insurers or law enforcement.

## 5. Recover

- Apply the fix, restore from a known-good backup if needed (Spec 13 restore runbook), and verify integrity.
- Run `php artisan audit:verify` and check reporting reconciliation after database work.
- Monitor for recurrence before declaring recovery.

## 6. Close and learn

- Closing a breach incident needs root cause, corrective actions, lessons learned and the notification times (or a
  reason subjects were not notified). The Privacy Center enforces this.
- Write a short blameless postmortem: timeline, impact, cause, what worked, what failed, actions with owners and
  dates.
- Update the ROPA/PIA and controls if processing or safeguards changed.

## 7. Evidence checklist

- Incident ULID and timeline; affected systems and data categories; estimated subjects.
- Containment and recovery actions; notifications and times; decisions and approvals.
- Logs, snapshots and audit-chain verification output; postmortem and action tracker.

## 8. Contacts

| Role | Contact |
|---|---|
| Incident lead | {{SECURITY_OWNER}} |
| DPO | {{DPO_NAME}}, {{DPO_EMAIL}}, {{DPO_PHONE}} |
| Management | {{MANAGEMENT_CONTACT}} |
| Counsel | {{COUNSEL_CONTACT}} |
| AWS Support | {{AWS_SUPPORT_PLAN}} |
