# Privacy Impact Assessment (PIA) template

> **Status:** template with prefilled assessments for HR, payroll and POS. Draft for DPO and legal-counsel review,
> not legal advice. Replace `{{PLACEHOLDERS}}`, delete guidance that does not apply, and get DPO sign-off before
> treating an assessment as final.

Use this method for any new processing, material change, new vendor, new data category or new transfer. A PIA is
required before go-live of the change, and repeated when the risk changes. Pair it with a Data Protection Impact
Assessment where the DPO judges the processing high-risk.

## How to complete a PIA

1. **Describe the processing.** Purpose, data subjects, data categories, volumes, sources, recipients, storage
   location, retention and the modules involved.
2. **Check necessity and proportionality.** Is each field needed for the stated purpose? Is there a less intrusive
   way? Is the lawful basis documented in the ROPA?
3. **Map the data flow.** Collection → storage → use → sharing → transfer → disposal. Name the systems and the repo
   paths or configuration that implement each step.
4. **Identify risks to data subjects.** Unauthorised access, disclosure, alteration, loss, excessive retention,
   incorrect data, re-identification, and denial of rights. Rate likelihood × impact.
5. **Choose safeguards.** Technical and organisational controls, mapped to control IDs in
   `project-prompt-specs/03-security-compliance.md`.
6. **Assess residual risk.** After safeguards, is the risk acceptable? Any high residual risk needs DPO/counsel
   approval before processing starts.
7. **Record the decision.** Owner, date, approvals, review date and conditions.
8. **Link evidence.** Tests (`@control` groups), manual evidence in `docs/security/`, and the ROPA entry.

### Risk rating

| Likelihood \ Impact | Low | Medium | High |
|---|---|---|---|
| **High** | Medium | High | High |
| **Medium** | Low | Medium | High |
| **Low** | Low | Low | Medium |

A **High** residual risk blocks go-live until the DPO/counsel accept it with documented compensating controls.

### Sign-off block

| Role | Name | Decision | Date |
|---|---|---|---|
| Product/change owner | {{OWNER_NAME}} | {{ACCEPT_REJECT_CONDITIONS}} | {{DATE}} |
| DPO | {{DPO_NAME}} | {{ACCEPT_REJECT_CONDITIONS}} | {{DATE}} |
| Security owner | {{SECURITY_OWNER}} | {{ACCEPT_REJECT_CONDITIONS}} | {{DATE}} |
| Legal counsel (if required) | {{COUNSEL_NAME}} | {{ACCEPT_REJECT_CONDITIONS}} | {{DATE}} |

---

## PIA-HR-01 — Employee master data

**Change:** HR onboarding and employee records (Spec 07). **Owner:** {{PRIVACY_OWNER}}. **Status:** prefilled,
pending DPO sign-off.

| Section | Assessment |
|---|---|
| Purpose | Maintain the employment relationship, statutory registration and HR administration |
| Data subjects | Employees and former employees |
| Data categories | Contact and address data, birthdate, civil status, dependents, government IDs, bank details, emergency contact, optional education and photo |
| Necessity | Each field maps to a payroll, statutory or emergency purpose in `data-inventory.md`; education fields are optional; photo needs consent |
| Lawful basis | Contract, legal obligation, consent for photo **[confirm]** |
| Flow | HR enters data → encrypted fields in `hr_employees` → masked reads → reveal via `POST /employees/{id}/reveal` → CSV export through Reporting |
| Recipients | HR, Payroll, authorised reports, government agencies |
| Transfer | AWS Singapore; see `cross-border-transfer.md` |
| Retention | `employees.master` and `employees.block` per ADR 037 item 13 **[confirm]** |
| Risks | Excess access to SPI; re-identification from exported data; stale data after separation; photo misuse |
| Safeguards | Field encryption (CRY-03); masking and reveal with re-auth + audit (DATA-03); permissioned access (AC); export guards (VAL-06); retention and blocking (DATA-05); photo consent (DATA-02) |
| Residual risk | **Medium** — acceptable with the listed controls and quarterly access review (AC-07) **[confirm]** |
| Evidence | Employee classification test, `DataInventoryTest`, reveal audit, access-review reports |

## PIA-PAY-01 — Payroll processing

**Change:** Pay runs, payslips and statutory reports (Spec 10). **Owner:** {{PRIVACY_OWNER}}. **Status:**
prefilled, pending DPO sign-off.

| Section | Assessment |
|---|---|
| Purpose | Compute and record pay, contributions and tax; issue payslips; satisfy statutory reporting |
| Data subjects | Employees in pay runs |
| Data categories | Name/department snapshots, rates, hours, gross, contributions, tax, deductions, net, loans and savings |
| Necessity | Required for pay and statutory filings; amounts retained after anonymisation because the law requires them |
| Lawful basis | Contract and legal obligation **[confirm]** |
| Flow | Employees and rule sets → pay entries and lines → released payslips → payroll reports and projections |
| Recipients | Payroll roles, report users, the employee for their own payslip, government agencies |
| Transfer | AWS Singapore |
| Retention | `payroll.records` and `reporting.payroll_entries` — 3650 days after 31 December of the pay year **[confirm]** |
| Risks | Unauthorised pay data access; pay history disclosure; incorrect data affecting entitlements; retained data re-identified after anonymisation |
| Safeguards | Segregation of duties (AC-05); re-auth on approve/release; no amounts in logs (LOG-04); report permissions; irreversible anonymisation of names while keeping amounts |
| Residual risk | **Medium** — acceptable with role separation and access review **[confirm]** |
| Evidence | Payroll authorization tests, do-not-log-amounts tests, retention-handler tests |

## PIA-POS-01 — POS sales and cashier records

**Change:** Selling, shifts, discount references and reports (Specs 08–11). **Owner:** {{PRIVACY_OWNER}}.
**Status:** prefilled, pending DPO sign-off.

| Section | Assessment |
|---|---|
| Purpose | Record sales and shifts, statutory discounts, voids/refunds and store reporting |
| Data subjects | Cashiers and supervisors as workers; customers are not identified |
| Data categories | Worker IDs and names, terminal and shift activity, amounts, encrypted senior/PWD ID references on discount lines |
| Necessity | Needed for sales records, cash control, statutory discounts and BIR obligations; card data is never stored (PCI-01) |
| Lawful basis | Contract; legal obligation for discounts and tax records; legitimate interest in store management **[confirm]** |
| Flow | POS terminal → server-priced sale → stored sale/payment/receipt → daily projections → reports and exports |
| Recipients | Store management, authorised report users, BIR where required |
| Transfer | AWS Singapore |
| Retention | `sales.discount_references` — 3650 days; `sales.authorizations` — 1 day **[confirm]** |
| Risks | Exposure of worker activity; disclosure of statutory ID references; card data entering free text; excessive cashier monitoring |
| Safeguards | PAN detector (VAL-08); encryption of discount IDs (CRY-03); supervisor authorisation; least-privilege reports; no card data in scope (PCI-01–04); retention |
| Residual risk | **Low to Medium** — acceptable with the controls; monitor monitoring proportionality **[confirm]** |
| Evidence | PAN-detector tests, discount encryption tests, report permission tests, retention tests |

---

## Change log

| Version | Date | Change | Author |
|---|---|---|---|
| {{VERSION}} | {{DATE}} | Initial template and prefilled assessments | {{AUTHOR}} |
