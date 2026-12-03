# Access Control Policy

| | |
|---|---|
| Owner | {{SECURITY_OWNER}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} |
| Scope | User accounts, roles, permissions and privileged access |

> Template for management and DPO review. Not legal advice.

## 1. Purpose

Ensure only authorised people reach the data and functions they need, at the level they need, and that access is
removed promptly. Implements **AC-01–AC-07**, **AUTH-05**, **AUTH-07** and **OPS-03**.

## 2. Principles

- **Deny by default:** every endpoint declares a permission; a route with no permission fails the architecture test
  (AC-01).
- **Least privilege and separation of duties:** roles are assigned, not edited ad hoc; preparer ≠ approver; a user
  cannot change their own roles (AC-02, AC-05).
- **Object- and field-level checks:** policies scope records to the user's terminals, employees and reports; SPI is
  masked by default and revealed only with permission, re-auth and audit (AC-03, AC-04, DATA-03).

## 3. Account lifecycle

| Stage | Requirement |
|---|---|
| Request | Manager approves; role matches the job; privileged roles need Super Admin plus a reason (AC-05) |
| Creation | Unique identity, no shared accounts, initial password changed at first sign-in (AUTH-08) |
| Change | Role changes are audited; privileged changes need re-auth and a reason |
| Review | Quarterly access review, signed off; keep the report as evidence (AC-07) |
| Removal | On separation, disable the account and revoke sessions in the same transaction (OPS-03) |
| Dormant | Disable accounts unused beyond the approved period; no default or test accounts in production |

## 4. Privileged access

- MFA required for Super Admin, Administrator, IT Admin, HR, Payroll Officer, Payroll Approver, Auditor and DPO
  (AUTH-05).
- Re-authentication is required before sensitive actions: revealing SPI, exporting, changing roles, approving or
  releasing payroll, changing settings, voids/refunds and privacy DSAR operations (AUTH-07).
- Administrative cloud access uses least-privilege roles, no SSH, and SSM Session Manager (INF-02, INF-04).
- Break-glass access is logged, time-bound and reviewed after use.

## 5. Authentication and sessions

Passwords, MFA and sessions are in `password-mfa.md` and SESS-01–05. Session revocation is immediate on logout,
password change, disabling and role change.

## 6. Third parties and service accounts

- Vendor access is exceptional, approved, time-bound and logged; no standing access (`vendor-third-party.md`).
- Service accounts are scoped to the minimum permission and rotated; secrets are never shared or committed
  (CRY-04, CRY-05).

## 7. Review and evidence

- Maintain the permission matrix in `project-prompt-specs/05-identity-access.md` and the route audit test.
- Keep signed quarterly access reviews, reveal audit records and role-change audit entries.
- Review this policy annually and on material role or system change.
