# OWASP ASVS 5.0 Level 2 checklist

> **Status:** chapter map and status tracking. Per-requirement status is filled in Spec 14, as
> `project-prompt-specs/03-security-compliance.md` notes. This file does not certify the application; a pass needs
> per-requirement evidence and, for go-live, the independent test in Spec 14.

- **Target:** OWASP Application Security Verification Standard **5.0, Level 2**.
- **Scope:** the ERP-lite web application, its API, background jobs, storage and AWS hosting.
- **Method:** map each ASVS chapter to the control IDs in `project-prompt-specs/03-security-compliance.md`, then
  record requirement-level status, evidence (test name with `@control` group, config, document) and owner.
- **Status legend:** `Implemented` (control and evidence exist) · `Partial` (some requirements or evidence
  missing) · `Not started` · `N/A` (chapter does not apply; rationale required).
- **Chapter names:** confirm against the published ASVS 5.0 before sign-off; 03 notes its chapter numbers are
  approximate.

## Chapter status

| ASVS 5.0 chapter | Applies | Mapped control groups | Chapter status | Owner | Evidence / notes |
|---|---|---|---|---|---|
| V1 Encoding and Sanitization | Yes | VAL, PCI-02 | Pending (Spec 14) | {{SECURITY_OWNER}} | Output escaping, CSP, PAN detector |
| V2 Validation and Business Logic | Yes | VAL-01, VAL-07, PCI-02 | Pending (Spec 14) | {{SECURITY_OWNER}} | Server-side validation, abuse limits |
| V3 Web Frontend Security | Yes | VAL-03, VAL-04 | Pending (Spec 14) | {{SECURITY_OWNER}} | CSP, security headers, no `innerHTML` with data |
| V4 API and Web Service | Yes | AC-01–06, VAL, CRY-01 | Pending (Spec 14) | {{SECURITY_OWNER}} | Permissioned routes, OpenAPI drift check |
| V5 File Handling | Yes | VAL-05, VAL-06 | Pending (Spec 14) | {{SECURITY_OWNER}} | Photo and DSAR attachment limits, CSV guard |
| V6 Authentication | Yes | AUTH-01–08, DATA-02 | Pending (Spec 14) | {{SECURITY_OWNER}} | Argon2id, policy, MFA, reset, re-auth |
| V7 Session Management | Yes | SESS-01–05 | Pending (Spec 14) | {{SECURITY_OWNER}} | Cookie flags, timeouts, revocation |
| V8 Authorization | Yes | AC-01–07 | Pending (Spec 14) | {{SECURITY_OWNER}} | Deny by default, BOLA/BOPLA/BFLA, access review |
| V9 Self-contained Tokens | N/A | — | N/A **[confirm]** | {{SECURITY_OWNER}} | App uses server-side sessions, not JWTs |
| V10 OAuth and OIDC | N/A | — | N/A **[confirm]** | {{SECURITY_OWNER}} | No OAuth/OIDC identity provider |
| V11 Cryptography | Yes | CRY-01–05 | Pending (Spec 14) | {{SECURITY_OWNER}} | TLS, at-rest, field encryption, key handling |
| V12 Secure Communication | Yes | CRY-01, INF-03 | Pending (Spec 14) | {{SECURITY_OWNER}} | HTTPS end to end, origin restricted to CloudFront |
| V13 Configuration | Yes | INF-01–06, SDLC-05 | Pending (Spec 14) | {{SECURITY_OWNER}} | Least privilege, no defaults, environments |
| V14 Data Protection | Yes | DATA-01–08, LOG-04 | Pending (Spec 14) | {{DPO_NAME}} | Classification, minimisation, retention, DSARs |
| V15 Secure Coding and Architecture | Yes | SDLC-01–07 | Pending (Spec 14) | {{SECURITY_OWNER}} | Module boundaries, review, dependency hygiene |
| V16 Security Logging and Error Handling | Yes | LOG-01–06 | Pending (Spec 14) | {{SECURITY_OWNER}} | Audit chain, alerts, no PI in logs |
| V17 WebRTC | N/A | — | N/A **[confirm]** | {{SECURITY_OWNER}} | No real-time media |

## Requirement-level tracking (Spec 14)

Use one row per requirement in the chapter, for example:

| Req ID | Requirement (short) | Status | Evidence | Owner | Notes |
|---|---|---|---|---|---|
| V6.2.1 | Password policy per NIST 800-63B | Implemented | AUTH-02 tests, `Identity` password policy | {{SECURITY_OWNER}} | 12–128 chars, breached list |
| V6.3.1 | MFA for privileged roles | Implemented | AUTH-05 tests, role seeder | {{SECURITY_OWNER}} | Super Admin, Administrator, HR, Accounting (ADR 042) |

Spec 14 fills the table for every applicable requirement, records N/A rationale, and links the evidence. A
requirement with no evidence is a finding, not a pass.

## Evidence sources

- Test names tagged `control:<ID>` (Pest groups), collected by `php artisan compliance:controls-matrix`.
- Manual evidence in `docs/security/manual-evidence.yaml` and the generated `docs/security/controls-matrix.md`.
- Configuration and infrastructure evidence from Spec 13 (private subnets, IAM, backups, log retention).
- Policies in `docs/security/policies/` and runbooks in `docs/runbooks/`.
- Independent penetration test report (Spec 14) and remediation records.

## Sign-off

| Role | Name | Date | Result |
|---|---|---|---|
| Security owner | {{SECURITY_OWNER}} | {{DATE}} | {{RESULT}} |
| DPO (privacy chapters) | {{DPO_NAME}} | {{DATE}} | {{RESULT}} |
| Independent assessor | {{ASSESSOR_NAME}} | {{DATE}} | {{RESULT}} |
