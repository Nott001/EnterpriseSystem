# DSAR outcome letter template

> Render from the DSAR record (`GET /privacy/dsars/{id}` → `outcome_summary`). The Privacy Center shows a printable
> letter in the browser. Send by a verified channel. This template is not legal advice; the DPO approves wording
> and any denial. Do not include another person's data.

**Subject:** Your data privacy request — {{DSAR_ULID}}

Dear {{REQUESTER_NAME}},

Thank you for your request received on {{RECEIVED_AT}}. This letter sets out our response.

## Your request

| Field | Detail |
|---|---|
| Request reference | {{DSAR_ULID}} |
| Request type | Access/portability · Correction · Objection · Erasure/blocking · Withdrawal of consent |
| Received | {{RECEIVED_AT}} |
| Decision date | {{CLOSED_AT}} |
| Outcome | {{STATUS}} (completed / denied) |

## What we did

{{OUTCOME_NARRATIVE}}

- **Access/portability:** we prepared a bundle containing your data from each module. It is provided as an
  encrypted ZIP; the passphrase is sent through a separate channel. The bundle expires after 24 hours.
- **Correction:** we updated the fields you identified. The changes and the request reference are recorded in the
  audit trail.
- **Erasure/blocking:** we erased data not under a retention obligation and blocked data that must be kept. The
  table below lists each category, what happened, and why.
- **Objection / withdrawal of consent:** we recorded your choice and applied it from the date shown.

## Categories and result

| Category | Result | Basis / reason | Retained until |
|---|---|---|---|
| {{CATEGORY}} | Erased / Blocked / Retained / Held | {{BASIS}} | {{RETAIN_UNTIL}} |

Data under legal retention is not erased; it is restricted to privacy staff and scheduled for disposal when the
retention period ends. Data under a legal hold is preserved until the hold is released.

## If we denied your request

We denied the request in whole or in part for this reason: {{LEGAL_BASIS_NOTE}}. You may ask us to review the
decision or contact the National Privacy Commission at {{NPC_CONTACT}}.

## Contact us

Data Protection Officer: {{DPO_NAME}}
Email: {{DPO_EMAIL}} · Phone: {{DPO_PHONE}}

Yours sincerely,
{{DPO_NAME}}
Data Protection Officer, {{COMPANY_NAME}}
{{DATE}}

> The DPO reviews the outcome and legal basis before sending. Never include another data subject's information in
> an access bundle or letter.
