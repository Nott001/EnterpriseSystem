# Runbook index

Operational procedures for {{COMPANY_NAME}}. Owner: {{SECURITY_OWNER}}. Each runbook is tested or exercised at
least annually. Times are UTC unless stated; privacy due dates use Asia/Manila.

## Privacy and compliance (Spec 12)

| Runbook | Use when | Owner |
|---|---|---|
| [incident-response.md](incident-response.md) | A security incident is detected or suspected | {{SECURITY_OWNER}} |
| [breach-notification.md](breach-notification.md) | An incident may be a personal data breach | {{DPO_NAME}} |
| [dsar-handling.md](dsar-handling.md) | A data-subject request is received | {{DPO_NAME}} |
| [offboarding.md](offboarding.md) | An employee separates or access must be removed | {{SECURITY_OWNER}} |
| [retention-run.md](retention-run.md) | Retention job, dry run, hold or disposal issue | {{SECURITY_OWNER}} |

## Platform (Spec 13)

These are provided by Spec 13. Until it merges, use the current deployment notes only with the owner's approval.

- Deploy and rollback: `docs/runbooks/deploy-rollback.md` *(Spec 13)*
- Restore from backup: `docs/runbooks/restore.md` *(Spec 13)*
- Key rotation: `docs/runbooks/key-rotation.md` *(Spec 13)*

## Development and repo

- [local-development.md](local-development.md) — Docker services, commands, troubleshooting.
- [repo-settings.md](repo-settings.md) — branch protection, Actions, secret scanning.

## Escalation

| Situation | First contact | Then |
|---|---|---|
| Security incident | {{SECURITY_OWNER}} | DPO, management |
| Personal data breach | {{DPO_NAME}} | Management, counsel, NPC |
| DSAR | {{DPO_NAME}} | — |
| Retention failure | {{SECURITY_OWNER}} | DPO |
| Production outage | {{SECURITY_OWNER}} | Management |

Replace these placeholders with the on-call rota and phone numbers at adoption. Never put real personal data in
a ticket, chat or this repository.
