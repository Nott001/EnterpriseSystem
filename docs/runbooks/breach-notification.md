# Breach notification runbook (72-hour NPC clock)

> Companion to `docs/security/policies/breach-management.md`. Not legal advice. The DPO owns the decision and
> approves every notice. Templates: [`npc-breach-notification`](../privacy/templates/npc-breach-notification.md)
> and [`subject-breach-notification`](../privacy/templates/subject-breach-notification.md).

## 1. Trigger and clock

- Trigger: an incident where personal data was or may have been lost, altered, disclosed or accessed without
  authority.
- When marked as a personal data breach likely to cause serious harm, the system sets
  `npc_deadline_at = discovered_at + 72 hours`.
- The deadline shows in the Privacy Center and the dashboard Pending actions. Reminders fire at **24, 48 and 66
  hours** and an overdue alert at **72 hours**. Setting `npc_notified_at` stops them.
- Changing `discovered_at` recomputes the deadline and is audited. Do not change it to gain time.

## 2. Assess (do this in parallel with containment)

Record in the incident:

- Nature of the breach and cause (known or suspected).
- Systems and data categories; PI vs SPI.
- Estimated number of subjects and categories of subjects.
- Likely consequences and the likelihood of serious harm.
- Safeguards that reduce the risk (encryption, access control, containment).
- Whether the data was actually accessible or exfiltrated.

The DPO decides: notify NPC / notify subjects / both / neither, with the reason.

## 3. Notify the NPC

1. Prepare the notice from the template; the DPO and counsel review it.
2. Send to the NPC contact {{NPC_BREACH_CONTACT}} within 72 hours of discovery.
3. Record `npc_notified_at` in the incident immediately; attach the sent notice.
4. If facts are incomplete, send an initial notice and update it; say when the next update is due.

## 4. Notify data subjects

- Notify when the breach is likely to harm the affected people, in clear language, with what happened, what data,
  what you did, what they can do and how to contact the DPO.
- Send only to affected people through a verified channel; never include another person's data.
- Record `subjects_notified_at`, or record the reason subjects were not notified.

## 5. Close the incident

- Enter root cause, corrective actions and lessons learned.
- For a breach, enter NPC and subject notification times or the documented reason for not notifying.
- Confirm the reminder clock has stopped and the records are complete.

## 6. After

- Update the ROPA/PIA and controls if needed.
- Keep the notice copies, timeline and evidence for the incident retention period.
- Run a postmortem and track actions to completion.

## 7. Contacts

| Role | Contact |
|---|---|
| DPO (decision owner) | {{DPO_NAME}}, {{DPO_EMAIL}}, {{DPO_PHONE}} |
| NPC | {{NPC_BREACH_CONTACT}} |
| Security owner | {{SECURITY_OWNER}} |
| Counsel | {{COUNSEL_CONTACT}} |
| AWS Support | {{AWS_SUPPORT_PLAN}} |
