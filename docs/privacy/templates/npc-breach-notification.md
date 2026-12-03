# NPC personal data breach notification template

> Fill in from the incident register (`/privacy/incidents`, incident ULID). Send to the National Privacy Commission
> (NPC) within **72 hours** of discovering a personal data breach likely to harm data subjects (DATA-06). This
> template is not legal advice; the DPO approves the final notice. Do not include more personal data than needed.

**To:** National Privacy Commission — {{NPC_BREACH_CONTACT}}
**From:** {{DPO_NAME}}, Data Protection Officer, {{COMPANY_NAME}}
**Contact:** {{DPO_EMAIL}} · {{DPO_PHONE}}
**Date and time sent (UTC+8):** {{SENT_AT}}
**Incident reference:** {{INCIDENT_ULID}}
**Notification type:** Initial notification / Update / Closure (delete as applicable)

## 1. Controller and DPO

| Field | Detail |
|---|---|
| Registered name | {{COMPANY_NAME}} |
| Address | {{COMPANY_ADDRESS}} |
| DPO | {{DPO_NAME}}, {{DPO_EMAIL}}, {{DPO_PHONE}} |
| Representative (if any) | {{REPRESENTATIVE}} |

## 2. Breach details

| Field | Detail |
|---|---|
| When discovered | {{DISCOVERED_AT}} (UTC+8) |
| When it occurred | {{OCCURRED_AT}} (UTC+8) or "estimated" |
| Nature of the breach | {{BREACH_NATURE}} (e.g. unauthorised access, disclosure, loss, alteration) |
| Systems affected | {{SYSTEMS_AFFECTED}} |
| Data categories affected | {{DATA_CATEGORIES}} (PI/SPI) |
| Estimated number of data subjects | {{EST_SUBJECTS}} |
| Categories of data subjects | Employees / account holders / cashiers / requesters (delete as applicable) |
| Cause (if known) | {{CAUSE}} |

## 3. Likely consequences

Describe the likely harm to data subjects, considering the sensitivity of the data, the risk of identity theft,
fraud, discrimination, reputational harm and the safeguards in place:

{{LIKELY_CONSEQUENCES}}

## 4. Measures taken

| Measure | Status | Owner |
|---|---|---|
| Containment | {{CONTAINMENT}} | {{OWNER}} |
| Mitigation / recovery | {{MITIGATION}} | {{OWNER}} |
| Measures to protect data subjects | {{SUBJECT_MEASURES}} | {{OWNER}} |
| Measures to prevent recurrence | {{PREVENTIVE_MEASURES}} | {{OWNER}} |

## 5. Notifications to data subjects

- Notified? {{SUBJECTS_NOTIFIED_YES_NO}}
- If yes, when and how: {{SUBJECT_NOTIFICATION_DETAILS}}
- If not (yet), the reason and planned timing: {{SUBJECT_NOTIFICATION_REASON}}

## 6. Cross-border and processors

- Data hosted in AWS `ap-southeast-1` (Singapore); see `docs/privacy/cross-border-transfer.md`.
- Processor notified? {{PROCESSOR_NOTIFIED_YES_NO}} · Date: {{PROCESSOR_NOTIFIED_AT}} · Contact: {{PROCESSOR_CONTACT}}

## 7. Attachments and next update

- Attached: incident timeline, containment evidence, data-subject notice, list of affected categories.
- Next update due: {{NEXT_UPDATE_AT}}
- Contact for this notification: {{DPO_NAME}}, {{DPO_EMAIL}}, {{DPO_PHONE}}

> The DPO reviews this notice before sending. Record the send time in the incident register
> (`npc_notified_at`) so the 72-hour clock and reminders stop.
