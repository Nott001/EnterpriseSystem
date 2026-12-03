# Data Retention and Disposal Policy

| | |
|---|---|
| Owner | {{DPO_NAME}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} |
| Scope | All personal and business records held by the system |

> Template for DPO and counsel review. Not legal advice. Defaults marked **[confirm]** must be confirmed before the
> policy is final. Implements **DATA-05**, **LOG-02**, **OPS-01**.

## 1. Principles

- Keep personal data only as long as needed for the purpose or a legal obligation.
- When retention ends, anonymise, delete or archive per the rule; never hard-delete through the API.
- Legal holds stop disposal until released.
- Evidence of disposal is kept without personal data.

## 2. Retention schedule

Defaults from ADR 036 item 13 (seeded by `RetentionRulesSeeder`); **[confirm]** every value with the DPO/counsel.

| Category | Action | Period | Starts from |
|---|---|---|---|
| `payroll.records` | Anonymise | 3650 days | 31 Dec of pay year |
| `reporting.payroll_entries` | Anonymise | 3650 days | Pay date |
| `employees.master` | Anonymise | 3650 days | `date_separated` |
| `employees.block` | Block | 1095 days | `date_separated` |
| `identity.accounts` | Anonymise | 1095 days | Disabled account of a separated employee |
| `sales.discount_references` | Anonymise | 3650 days | `completed_at` |
| `audit.logs` | Archive | 365 days | `occurred_at` |
| `audit.archive` | Delete | 3650 days | Archive object date |
| `identity.login_attempts` | Delete | 90 days | `attempted_at` |
| `identity.password_resets` | Delete | 1 day | Expiry |
| `reporting.exports` | Delete | 1 day | `created_at` |
| `shared.idempotency_keys` | Delete | 1 day | `created_at` |
| `sales.authorizations` | Delete | 1 day | Expiry |
| `privacy.dsars` | Delete | 1825 days | `closed_at` |
| `privacy.incidents` | Anonymise | 3650 days | `closed_at` |
| `app.logs` | Delete | 90 days | CloudWatch retention |

Statutory floors apply: a rule cannot go below the floors in `config/privacy.php` and
`project-prompt-specs/03-security-compliance.md`.

## 3. Legal holds

- A hold on an employee, user, pay run, sale, DSAR or incident stops disposal for that subject.
- Placing and releasing a hold needs justification, permission and audit; releasing keeps the record.
- Holds override the schedule; the DPO reviews active holds periodically.

## 4. Disposal operation

- A nightly job (`privacy:retention`) disposes of eligible records per category, in batches, idempotently.
- It writes a disposal log (category, rule version, action, count; no personal data).
- A dry run previews exact counts. Failures alert and appear in the Privacy Center.
- The audit archive exports older rows, verifies the chain and records the manifest.

## 5. Disposal methods

- **Delete** rows or objects so they cannot be recovered through the application.
- **Anonymise** by replacing identifiers (for example `ANONYMIZED-{hash8}`) while keeping non-identifying facts.
- **Archive** to encrypted, access-controlled storage with a manifest.
- Backups expire on their own schedule and are not edited in place.

## 6. Roles and review

| Activity | Owner |
|---|---|
| Rule configuration | {{DPO_NAME}} (with re-auth and reason) |
| Job operation and failures | {{SECURITY_OWNER}} |
| Legal holds | {{DPO_NAME}} |
| Evidence and audit | {{SECURITY_OWNER}} |

Review the schedule annually, after a legal change, and whenever a new data category is added. Link the runbook
`docs/runbooks/retention-run.md`.
