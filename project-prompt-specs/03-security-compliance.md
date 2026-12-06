# 03 — Security & Compliance Baseline

> Standard: read with every spec. Each control has an ID. Build specs list the
> control IDs they implement, and the final report for a spec must show evidence
> (test name, config, screenshot) for each one.
>
> **Honest scope note:** software alone can't make an organization
> "ISO 27001 certified", "SOC 2 compliant" or "PCI DSS compliant". Those need
> policies, people, processes and an external audit. This baseline makes the
> **application and its AWS setup** satisfy the technical controls and **produce
> the evidence** auditors ask for. Organizational documents are templated in
> spec 12 (`docs/security/`, `docs/privacy/`).

## Frameworks targeted

| Framework | Target |
|---|---|
| **OWASP** | ASVS 5.0 **Level 2**; Top 10 (2021); API Security Top 10 (2023); Cheat Sheets as implementation guidance |
| **ISO/IEC 27001:2022** | Annex A technological controls (A.8.x) plus the relevant organizational controls (A.5.x) |
| **SOC 2** | Trust Services Criteria: Security (CC1–CC9), Availability (A1), Confidentiality (C1), Privacy (P) |
| **PCI DSS v4.0.1** | **Scope minimization:** the app never stores, processes or transmits cardholder data (targets SAQ A / out of scope); the PCI-aligned controls below still apply |
| **Data Privacy Act of 2012 (RA 10173)** + IRR + NPC circulars | Lawful processing, proportionality, security measures, data subject rights, breach notification |

---

## AUTH — Authentication

| ID | Control |
|---|---|
| AUTH-01 | Passwords hashed with **Argon2id** (Laravel `argon2id` driver; tune memory/time so hashing takes ≈ 250 ms on t3.micro) |
| AUTH-02 | Password policy (NIST 800-63B): 12–128 chars (the minimum is the setting `security.password_min_length`, 12–64), all Unicode allowed, no composition rules, block the top 100k breached/common passwords (offline list, compared case-insensitively after NFKC normalisation), block passwords containing the username/email/name. **Optional:** HIBP k-anonymity range check (off by default; turning it on means calling an external service) |
| AUTH-03 | Generic login failure message ("Invalid username or password"); same response time whether or not the user exists |
| AUTH-04 | Throttling: 5 failures in 15 min (the setting `security.lockout_threshold`, 3–10) → lock 15 min; repeat → doubling up to 24 h; admin unlock; every lockout audited and alerted. Wrong passwords, wrong MFA codes at sign-in, failed step-up and failed supervisor authorizations at the till all count toward the same lockout |
| AUTH-05 | **MFA (TOTP, RFC 6238)** required for Super Admin, Administrator, HR Officer and Accounting; optional for Cashier and Employee unless the setting `security.mfa_extra_roles` requires it. 10 single-use recovery codes, stored hashed. MFA secrets stored encrypted. A browser may be remembered for 30 days after a successful MFA step (an HttpOnly, Secure, SameSite=Strict, host-only `__Host-trusted_device` cookie whose token is stored only as a SHA-256 hash); the password is still checked, and trusted devices are revoked whenever the user's sessions are ended or MFA is removed |
| AUTH-06 | Password reset: single-use token, stored hashed, 60 min expiry, same response whether or not the account exists, all sessions revoked after reset, notification sent |
| AUTH-07 | **Step-up re-auth** (password or TOTP, valid 10 min) before sensitive actions: revealing SPI, exporting data, changing roles, resetting MFA, issuing a temporary sign-in password to a user, approving or releasing payroll, changing settings, publishing a POS profile, closing a shift, signing off an access review, privacy operations. Voids, refunds and cash variances need a separate supervisor authorization at the till |
| AUTH-08 | No default accounts or passwords. The first Super Admin is created by CLI command, which prints a generated one-time password once, with a forced password change and MFA enrollment. Initial and admin-reset passwords are generated, shown once and never stored in clear |

## SESS — Sessions

| ID | Control |
|---|---|
| SESS-01 | Server-side sessions (database driver). Cookie `__Host-` prefixed, `Secure`, `HttpOnly`, `SameSite=Lax`, path `/` |
| SESS-02 | Session ID regenerated on login, privilege change and MFA completion; invalidated server-side on logout |
| SESS-03 | Idle timeout 15 min (Cashier role configurable up to 30 min), absolute timeout 12 h; configurable within safe bounds in Settings (`security.idle_minutes` 5–30, `security.cashier_idle_minutes` 5–30, `security.absolute_hours` 1–12) |
| SESS-04 | Users can list and revoke their active sessions; admins can revoke any user's sessions; a password change revokes the others |
| SESS-05 | CSRF protection on all state-changing requests (Sanctum XSRF cookie + header) |

## AC — Access control

| ID | Control |
|---|---|
| AC-01 | **Deny by default.** Every endpoint declares a permission. A route without a permission fails an architecture test |
| AC-02 | **RBAC with fine-grained permissions** (matrix in spec 05); least privilege; roles are assigned, never edited ad hoc in code |
| AC-03 | **Object-level authorization** (BOLA): policies check ownership/scope (e.g. a cashier sees only their own terminal's open shift; an employee sees only their own payslips) |
| AC-04 | **Property-level authorization** (BOPLA): sensitive fields are returned or editable only with explicit permissions; request whitelists |
| AC-05 | **Segregation of duties:** a pay run's approver and releaser must differ from its creator, its submitter and everyone who edited an entry, and nobody edits their own pay entry; the person authorizing a void or refund can't be the sale's cashier; a user can't change their own roles, status or employee link; granting privileged roles needs Super Admin plus a reason; a reviewer can't decide their own access-review item |
| AC-06 | Function-level authorization (BFLA): admin endpoints live under the same API but are permission-gated; the UI hides what the API forbids, but **the API is the enforcement point** |
| AC-07 | **Access review** report and sign-off at least every 90 days (spec 11) |

## VAL — Input, output and business logic

| ID | Control |
|---|---|
| VAL-01 | Server-side validation of every field (type, length, range, format, enum); unknown fields rejected |
| VAL-02 | **Only parameterized queries** (Eloquent or query builder bindings); raw SQL needs bindings and code review; dynamic sort/filter columns whitelisted |
| VAL-03 | Output encoding: the JS `html` template escapes by default; no `innerHTML` with data; **CSP:** `default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://{{MEDIA_CDN}}; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'; require-trusted-types-for 'script'` |
| VAL-04 | Security headers: HSTS (1 year, includeSubDomains), `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera, mic, geolocation off), `Cross-Origin-Opener-Policy: same-origin` |
| VAL-05 | File uploads: allow-list by **content sniffing** (JPEG/PNG/WebP), ≤ 5 MB, re-encoded server-side (strips EXIF/GPS and any payload), random object keys, never executed, never served from the app domain root |
| VAL-06 | CSV export injection guard: cells starting with `= + - @ \t \r` get a `'` prefix |
| VAL-07 | Business-flow abuse limits: rate limits (02 §6), quantity/amount sanity bounds (qty ≤ 9,999 per line, line ≤ ₱10,000,000), discount only from configured types, prices always taken from the server catalog (client prices ignored) |
| VAL-08 | **PAN detector:** all free-text fields reject strings matching 13–19 digit sequences that pass Luhn (stops card numbers being typed into notes) — see PCI-02 |
| VAL-09 | No SSRF surface: the server never fetches user-supplied URLs; outbound calls go only to an allow-list (SES, S3, SSM, optional HIBP) |

## CRY — Cryptography and secrets

| ID | Control |
|---|---|
| CRY-01 | TLS 1.2+ everywhere: browser↔edge (CloudFront with an ACM certificate, or the Cloudflare proxy in "Full (strict)" mode), edge↔origin (HTTPS, Let's Encrypt on the origin), app↔RDS (`require_secure_transport=ON`, CA bundle verified) |
| CRY-02 | Encryption at rest: RDS storage (KMS), S3 SSE (SSE-S3 or KMS), EBS volume encrypted |
| CRY-03 | **Field-level encryption** (AES-256-GCM via Laravel encrypter) for: government IDs (SSS, TIN, PhilHealth, Pag-IBIG), bank account no., birthdate, personal phone/email/address, MFA secrets, senior/PWD ID numbers on sales. **Blind index** (HMAC-SHA256 with a separate key) for exact-match search on TIN/SSS/employee email |
| CRY-04 | Keys and secrets live in **SSM Parameter Store SecureString** (never in git, never in AMIs); app key rotation supported via `APP_PREVIOUS_KEYS`; rotation procedure documented |
| CRY-05 | Secret scanning (Gitleaks) in CI and pre-commit; a leaked secret means rotation plus an incident record |

## LOG — Logging, audit, monitoring

| ID | Control |
|---|---|
| LOG-01 | **Audit trail** (`aud_logs`): who (user, role), what (action code, subject type/id), when (UTC), where (IP, user agent, terminal), outcome, reason, before/after diff with sensitive fields **redacted**. Append-only: the DB user has no UPDATE/DELETE on it, and there is no API to change it |
| LOG-02 | **Tamper evidence:** each audit row stores `hash = SHA-256(prev_hash ‖ canonical_json(row))`; a verify endpoint/command checks the chain; a daily export to S3 (versioned; Object Lock where enabled) |
| LOG-03 | Audited events (minimum): login success/failure, lockout, logout, MFA changes, password changes/resets, role/permission changes, user create/disable, SPI reveal, every export, settings changes, employee create/update/archive, catalog publish and price changes, shift open/close and variance, sale void/refund, pay run state changes, rule set changes, DSAR actions, audit verification results |
| LOG-04 | Application logs are structured JSON with `trace_id`, contain **no PII, secrets, tokens or card data**, go to CloudWatch Logs, and are kept ≥ 90 days (audit ≥ the retention set in spec 12) |
| LOG-05 | Alerts (CloudWatch → SNS email): repeated lockouts, Super Admin login, 5xx spike, audit chain verify failure, reporting reconciliation mismatch, retention job failure, breach notification reminders, origin certificate renewal failure, budget threshold, disk/CPU/RDS storage thresholds. The app writes `alert`-level log records with a stable `security_alert` code and no personal data; metric filters turn them into alarms |
| LOG-06 | Clock sync: EC2 uses Amazon Time Sync; all timestamps in UTC |

## DATA — Data Privacy Act (RA 10173)

| ID | Control |
|---|---|
| DATA-01 | **Data inventory/classification** (`docs/privacy/data-inventory.md`): every field tagged Public / Internal / Confidential / PI / SPI, with purpose, lawful basis, retention and access roles. The classification map in code drives masking, redaction and encryption |
| DATA-02 | **Lawful basis:** employment contract and legal obligation (BIR, SSS, PhilHealth, Pag-IBIG) for HR/payroll data; consent only for optional data (e.g. photo); privacy notice shown at login and on employee registration, with acknowledgment recorded |
| DATA-03 | **Proportionality / minimization:** collect only what a feature needs; optional fields are clearly optional; masked by default in the UI; reveal needs permission + re-auth + audit |
| DATA-04 | **Data subject rights:** access/portability (JSON/CSV export), correction, objection, erasure/blocking (anonymization where legal retention doesn't apply) — the DSAR workflow is in spec 12 |
| DATA-05 | **Retention and disposal:** configurable schedules; nightly job anonymizes or deletes past-retention data, except records under legal hold. Defaults to be **confirmed with the DPO or legal counsel** |
| DATA-06 | **Breach management:** incident register, 72-hour NPC notification clock, notification templates, runbook (spec 12) |
| DATA-07 | **Cross-border transfer:** data hosted in AWS `ap-southeast-1` (Singapore); documented under the accountability principle (Sec. 21), with the AWS DPA referenced; DPO informed |
| DATA-08 | DPO contact shown in the privacy notice; NPC registration requirement assessed and documented |

## PCI — Payment card scope

| ID | Control |
|---|---|
| PCI-01 | **The app never captures, stores, processes or transmits card numbers (PAN), CVV, track data or PINs.** Card payments are taken on a **standalone bank/acquirer terminal** or via a **provider-hosted** checkout/QR (e-wallet). The app records only: method, provider, amount, approval/reference code, optional card brand and last 4 digits |
| PCI-02 | PAN detector on all free text (VAL-08); payment reference fields validated to provider formats; logs scrubbed for digit runs |
| PCI-03 | PCI-aligned hygiene anyway: MFA for admin access, unique IDs, 15 min idle timeout for admin roles, audit logs, quarterly vulnerability scans, patching SLAs (critical ≤ 7 days, high ≤ 30 days) |
| PCI-04 | If integrated card acceptance is ever wanted, use the provider's hosted fields or redirect only, and write an ADR plus a scope reassessment first |

## INF — Infrastructure (details in spec 13)

| ID | Control |
|---|---|
| INF-01 | RDS in private subnets, not publicly accessible; security group allows MySQL only from the app instance's security group |
| INF-02 | EC2: no SSH (port 22 closed); admin access via **SSM Session Manager**; IMDSv2 required; EBS encrypted; automatic security updates; minimal packages |
| INF-03 | Origin accepts 443 only from the edge: the **CloudFront managed prefix list**, or Cloudflare's published IPv4 ranges while the Cloudflare edge is used; nginx also requires the secret `X-Origin-Verify` header |
| INF-04 | IAM least privilege: instance role limited to its S3 prefixes, SSM parameter path and CloudWatch Logs; GitHub deploys via OIDC role; root account has MFA and no access keys; CloudTrail on |
| INF-05 | Backups: RDS automated backups (7 days, PITR; the synthetic-data preview may use 1 day) plus a daily encrypted logical dump to the backups bucket and a monthly manual snapshot; S3 versioning on media/backups; **quarterly restore test** documented |
| INF-06 | Cost and abuse guardrails: AWS Budgets alerts; CloudFront caching; rate limits |

## SDLC — Secure development and change management

| ID | Control |
|---|---|
| SDLC-01 | Branch protection: pull request and all CI checks (up to date) required to merge to `main`, no force pushes, linear history, signed tags for releases. With a single developer, 0 approving reviews are required; the owner's explicit approval in the working session and the review notes posted on the PR are the compensating control |
| SDLC-02 | CI gates: Pint, Larastan, Deptrac (plus an architecture canary that proves it fails), Pest with coverage, ESLint, Prettier, `tsc --noEmit`, Vitest, bundle budget, the Playwright matrix with axe-core, Semgrep (OWASP rules), Gitleaks, `composer audit`, `npm audit --omit=dev` (fail on high/critical), Spectral and the OpenAPI drift check, the migration round trip, the controls-matrix check, Terraform validate, tflint, checkov, ShellCheck, the host provisioning test and the OWASP ZAP baseline |
| SDLC-03 | Dependency hygiene: lockfiles committed; Dependabot weekly; no abandoned packages; licenses checked |
| SDLC-04 | Threat model per spec: each spec's report includes a short STRIDE table for its new surface |
| SDLC-05 | Separate environments: local, test (a fresh database per CI run), a disposable `preview` environment on AWS with synthetic data only (`APP_ENV=staging`), and production in its own account; **no real personal data outside production** |
| SDLC-06 | Every production change is traceable: commit → PR → CI run → deploy job → release tag (SOC 2 CC8.1, ISO A.8.32) |
| SDLC-07 | **Independent penetration test** before go-live, annually, and after major changes; no open Critical/High; retest on file (spec 14 §5.1) |

## OPS — Operations and resilience

| ID | Control |
|---|---|
| OPS-01 | Runbooks: deploy/rollback, restore from backup, key rotation, incident response, user offboarding |
| OPS-02 | Targets: RPO ≤ 24 h (≤ 5 min with RDS PITR), RTO ≤ 4 h. **Single-AZ on the free tier is a documented, accepted risk**, with a Multi-AZ upgrade path |
| OPS-03 | Offboarding: disabling an employee disables their account and revokes sessions in the same transaction |

---

## Mapping summary (for auditors)

| Control group | OWASP | ISO 27001:2022 Annex A | SOC 2 | PCI DSS v4.0.1 | RA 10173 |
|---|---|---|---|---|---|
| AUTH, SESS | ASVS V6/V7 (authentication, session); Top10 A07; API2 | A.5.17, A.8.5 | CC6.1, CC6.2 | Req 8 | Sec. 20 (security measures) |
| AC | ASVS V8 (authorization); Top10 A01; API1, API3, API5 | A.5.15, A.5.18, A.8.2, A.8.3, A.5.3 | CC6.1, CC6.3 | Req 7 | Sec. 20 |
| VAL | ASVS V1–V5; Top10 A03, A04; API4, API6, API7 | A.8.26, A.8.28 | CC7.1, CC8.1 | Req 6.2, 6.4 | Sec. 20 |
| CRY | ASVS V11, V12; Top10 A02 | A.8.24 | CC6.1, CC6.7, C1.1 | Req 3, 4 | Sec. 20; NPC Circ. 16-01 (encryption) |
| LOG | ASVS V16; Top10 A09 | A.8.15, A.8.16, A.8.17 | CC7.2, CC7.3 | Req 10 | Sec. 20 |
| DATA | ASVS V14 (data protection) | A.5.34, A.8.10, A.8.11 | P1–P8, C1.2 | — | Secs. 11–21, 16 (rights), 20(f) (breach) |
| PCI | — | A.5.10 | CC6.1 | Scope (Req 12.5.2) | — |
| INF | Top10 A05 | A.8.9, A.8.13, A.8.20, A.8.22 | CC6.6, A1.2 | Req 1, 2, 11 | Sec. 20 |
| SDLC | Top10 A06, A08 | A.8.8, A.8.25, A.8.29, A.8.31, A.8.32 | CC8.1, CC7.1 | Req 6 | — |
| OPS | — | A.5.24–A.5.30, A.8.13, A.8.14 | CC7.4, CC7.5, A1.3 | Req 12.10 | Sec. 20, NPC Circ. 16-03 (breach) |

> The ASVS 5.0 chapter numbers above are approximate. Check them against the
> published ASVS 5.0 when filling in `docs/security/asvs-checklist.md`
> (spec 14).
