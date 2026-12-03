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

| Runbook | Use when |
|---|---|
| [aws-first-apply.md](aws-first-apply.md) | Creating the AWS environment for the first time |
| [deploy.md](deploy.md) | Releasing a new version |
| [rollback.md](rollback.md) | A release must be undone |
| [restore.md](restore.md) | Restoring the database or files from backup |
| [restore-drill-log.md](restore-drill-log.md) | Recording the quarterly restore drill |
| [key-rotation.md](key-rotation.md) | Rotating application keys and secrets |
| [server-access.md](server-access.md) | Reaching the host through SSM Session Manager |
| [stop-destroy.md](stop-destroy.md) | Pausing or tearing down the environment |
| [argon2id-tuning.md](argon2id-tuning.md) | Tuning the password hash cost on new hardware |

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
