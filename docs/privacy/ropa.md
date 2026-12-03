# Record of Processing Activities (ROPA)

> **Status:** draft for DPO and legal-counsel review. This is an operational record, not legal advice.
> Items marked **[confirm]** are defaults taken from the system configuration and must be confirmed by the DPO
> before this ROPA is treated as final. Company, DPO and owner names are placeholders.

| | |
|---|---|
| Controller | {{COMPANY_NAME}}, {{COMPANY_ADDRESS}} |
| Data Protection Officer | {{DPO_NAME}}, {{DPO_EMAIL}} |
| Security owner | {{SECURITY_OWNER}} |
| Privacy owner | {{PRIVACY_OWNER}} |
| ROPA version | {{VERSION}} |
| Effective date | {{EFFECTIVE_DATE}} |
| Review cycle | {{REVIEW_CYCLE}} (at least annually and on material change) |
| Systems covered | ERP-lite (POS, HR, Payroll, Reporting), hosted on AWS `ap-southeast-1` |

The field-level source of truth is [`docs/privacy/data-inventory.md`](data-inventory.md), generated from the
classification map in code. The retention categories and defaults are in
[`docs/adr/037-spec-12-grilling-decisions.md`](../adr/037-spec-12-grilling-decisions.md) item 13 and are seeded
by `backend/modules/Privacy/Database/Seeders/RetentionRulesSeeder.php`. **[confirm]** every retention period and
lawful-basis note below with the DPO or counsel.

## Processing activities

### PA-01 — Employee master data (HR)

| Item | Detail |
|---|---|
| Purpose | Maintain the employment relationship: identity, contact, statutory registration, organisation, emergency contact, optional photo |
| Data subjects | Current and former employees |
| Personal data | Name, sex, birthdate, civil status, dependents, contact details, address, government IDs (SSS, TIN, PhilHealth, Pag-IBIG), department, position, employment dates, bank details, emergency contact, optional education and photo |
| Classes | PI and SPI per `EmployeeFields::classes()` and `data-inventory.md` |
| Lawful basis | Employment contract; legal obligation for statutory IDs and reports; consent only for the photo **[confirm]** |
| Source | The employee and HR staff |
| Recipients | HR, Payroll, authorised report users; government agencies for statutory filings |
| Cross-border | AWS Singapore; see [`cross-border-transfer.md`](cross-border-transfer.md) |
| Retention | `employees.master` — 3650 days after separation, then anonymise; `employees.block` — block after 1095 days **[confirm]** |
| Security | Field-level encryption for SPI (CRY-03), masking by default, reveal needs permission + re-auth + audit (DATA-03); access control AC-01–AC-07 |

### PA-02 — User accounts and authentication (Identity)

| Item | Detail |
|---|---|
| Purpose | Authenticate staff and enforce role-based access |
| Data subjects | Staff with application accounts |
| Personal data | Username, display name, email, password hash, MFA secret, employee link, login attempts, sessions |
| Classes | Internal, PI and Confidential |
| Lawful basis | Employment contract; legitimate interest in securing the system **[confirm]** |
| Source | HR onboarding and the account holder |
| Recipients | IT/Administrators; audit readers see actor names in the audit trail |
| Cross-border | AWS Singapore |
| Retention | `identity.accounts` — 1095 days after the disabled account of a separated employee, then anonymise; `identity.login_attempts` — 90 days; `identity.password_resets` — 1 day **[confirm]** |
| Security | Argon2id passwords, TOTP MFA, server-side sessions, lockout and audit (AUTH-01–08, SESS-01–05) |

### PA-03 — Payroll processing

| Item | Detail |
|---|---|
| Purpose | Compute pay, statutory contributions and tax; issue payslips; keep statutory records |
| Data subjects | Employees in a pay run |
| Personal data | Snapshot of employee number, name, department and position; rates, hours, gross, contributions, tax, deductions, net; loan and savings balances; payslip references |
| Classes | Confidential (SPI identifiers are referenced from Employees, not copied) |
| Lawful basis | Employment contract; legal obligation (BIR, SSS, PhilHealth, Pag-IBIG) **[confirm]** |
| Source | Employees module, payroll inputs, approved rule sets |
| Recipients | Payroll preparers and approvers, report users, the employee for their own released payslips; government agencies |
| Cross-border | AWS Singapore |
| Retention | `payroll.records` and `reporting.payroll_entries` — 3650 days after 31 December of the pay year, then anonymise names and keep amounts **[confirm]** |
| Security | Segregation of duties, re-auth on approve/release, encrypted transport and storage, audit without amounts in logs |

### PA-04 — Sales and POS operations

| Item | Detail |
|---|---|
| Purpose | Record sales, shifts, receipts, statutory discounts, voids and refunds |
| Data subjects | Cashiers and supervisors (work records); customers are not identified in the system |
| Personal data | Cashier ID and name, terminal, shift and sale activity, amounts, supervisor authorisations; encrypted senior/PWD ID references on discount lines |
| Classes | Internal and Confidential; discount ID references are SPI |
| Lawful basis | Contract/employment; legal obligation for statutory discounts and BIR records; legitimate interest in store management for reports **[confirm]** |
| Source | POS terminals and staff actions |
| Recipients | Store management, authorised report users, BIR where required |
| Cross-border | AWS Singapore |
| Retention | `sales.discount_references` — 3650 days after completion, then anonymise; `sales.authorizations` — 1 day **[confirm]** |
| Security | Server-side pricing, PAN detector (VAL-08), supervisor authorisation, audit of voids/refunds |

### PA-05 — Reporting, exports and access reviews

| Item | Detail |
|---|---|
| Purpose | Produce operational and statutory reports, exports and periodic access-review evidence |
| Data subjects | Employees, account holders, cashiers and supervisors |
| Personal data | Reporting snapshots of payroll and sales facts; export requester, filters, reason and row counts; access-review usernames, roles, MFA state and reviewer decisions |
| Classes | Internal, Confidential and up to SPI in export files when an authorised user ticks a sensitive column |
| Lawful basis | Contract and legal obligation; legitimate interest in security and accountability **[confirm]** |
| Source | Employees, Identity, Payroll and Sales modules |
| Recipients | Users holding the relevant report permission; the export requester only |
| Cross-border | AWS Singapore; export objects in the private S3 bucket |
| Retention | Exports 24 hours (`reporting.exports`); projected payroll rows follow the pay records; access reviews kept as evidence **[confirm]** |
| Security | Owner-only download, permission re-check per read, formula-injection guard, 24-hour purge, audited exports |

### PA-06 — Security audit trail and application logs

| Item | Detail |
|---|---|
| Purpose | Tamper-evident audit, incident investigation, security monitoring |
| Data subjects | Staff whose actions are recorded |
| Personal data | Actor name/role, action, subject reference, IP, user agent, terminal, reason, redacted before/after changes; application logs with trace IDs and no PI |
| Classes | Internal and Confidential; PI is redacted at write time (LOG-01) |
| Lawful basis | Legal obligation (security of processing); legitimate interest in accountability **[confirm]** |
| Recipients | Audit readers and investigators; auditors |
| Cross-border | AWS Singapore; archive in the backups bucket |
| Retention | `audit.logs` — 365 days then archive; `audit.archive` — 3650 days; `app.logs` — 90 days **[confirm]** |
| Security | Hash chain, append-only grants, chain verification, archived manifest |

### PA-07 — Privacy operations (DSARs, consents, incidents)

| Item | Detail |
|---|---|
| Purpose | Handle data-subject rights, consent, legal holds and breach duties |
| Data subjects | Requesters, employees, account holders |
| Personal data | DSAR requester name and contact (encrypted), type, status, dates, outcome, attachments; consent records; incident free text; legal-hold reasons |
| Classes | PI and SPI; requester contact encrypted |
| Lawful basis | Legal obligation under RA 10173; consent records for the optional photo **[confirm]** |
| Source | The data subject, HR, security events |
| Recipients | DPO and `privacy.manage` holders; auditors (incidents, read-only) |
| Cross-border | AWS Singapore |
| Retention | `privacy.dsars` — 1825 days after closure, then delete with attachments; `privacy.incidents` — 3650 days after closure, then anonymise free text **[confirm]** |
| Security | `privacy.manage`, re-auth on sensitive actions, no PI in audit changes, encrypted attachments restricted to the private bucket |

## Accountability and review

- Processing is recorded here at the activity level; field-level detail lives in `data-inventory.md`.
- The DPO owns this ROPA; the security owner supplies technical evidence.
- Changes to modules, data categories or retention rules require an update to this file in the same change.
- Actual notification and registration decisions are tracked in
  [`npc-registration-assessment.md`](npc-registration-assessment.md).
- **Do not treat this document as legal advice.** Counsel reviews the lawful-basis notes, retention periods and
  cross-border position before sign-off.
