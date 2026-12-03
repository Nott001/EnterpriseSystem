# Information Security Policy

| | |
|---|---|
| Owner | {{SECURITY_OWNER}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} (at least annually) |
| Scope | All staff, contractors and systems handling {{COMPANY_NAME}} data |

> Template for DPO/counsel and management review. Not legal advice. Replace placeholders before adoption.

## 1. Purpose

Protect the confidentiality, integrity and availability of company and personal data, and meet the security
obligations in RA 10173 and the technical baseline in `project-prompt-specs/03-security-compliance.md`.

## 2. Principles

- **Least privilege:** access is granted for a role, reviewed quarterly, and removed on change or exit.
- **Defence in depth:** layered controls across identity, application, data, infrastructure and monitoring.
- **Accountability:** every sensitive action is attributable and audited.
- **Privacy by design:** collect only what is needed, keep it only as long as required, and protect it by class.
- **Documented change:** production changes are traceable from commit to release.

## 3. Responsibilities

| Role | Responsibility |
|---|---|
| Management | Approve policy, fund controls, accept documented risk |
| Security owner ({{SECURITY_OWNER}}) | Operate controls, lead incidents, maintain evidence |
| DPO ({{DPO_NAME}}) | Privacy duties, DSARs, breach assessment, ROPA |
| System owners | Apply access control and change management in their area |
| All staff | Follow acceptable use, report incidents, complete training |

## 4. Policy statements

1. Access follows the permission matrix and is deny-by-default (AC-01, AC-02).
2. MFA is required for privileged and privacy roles (AUTH-05); sessions follow SESS-01–05.
3. Personal data is classified and protected as PI/SPI per `docs/privacy/data-inventory.md` (DATA-01).
4. Data is encrypted in transit and at rest, with field-level encryption for SPI (CRY-01–03).
5. Security events are logged in a tamper-evident audit trail and monitored (LOG-01–05).
6. Backups are taken, tested and protected (INF-05, `docs/runbooks/restore.md` when Spec 13 lands).
7. Incidents are reported, contained and reviewed (`docs/runbooks/incident-response.md`).
8. Suppliers and cloud providers are assessed before use (`vendor-third-party.md`).
9. Changes follow review, CI gates and release traceability (`change-management.md`).
10. Policy exceptions need written approval, a compensating control and an expiry date.

## 5. Training and awareness

- Security and privacy induction for new staff, annual refresher, and updates after incidents.
- Phishing and password/MFA awareness at least annually.
- Records of completion kept by {{SECURITY_OWNER}}.

## 6. Monitoring and review

- Controls are tracked in `docs/security/controls-matrix.md` (generated) and `docs/security/asvs-checklist.md`.
- Internal review at least annually; independent penetration test before go-live and annually (SDLC-07).
- The DPO reviews the privacy sections whenever processing or law changes.

## 7. Exceptions and non-compliance

Exceptions are logged with owner, reason, risk, compensating control and expiry. Non-compliance may lead to
disciplinary action and, for personal data, a breach assessment.

## 8. Related documents

- `docs/security/policies/` (all policies), `docs/runbooks/`, `docs/privacy/`.
- `project-prompt-specs/03-security-compliance.md`.
