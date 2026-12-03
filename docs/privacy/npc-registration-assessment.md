# NPC registration assessment (DATA-08)

> **Status:** assessment for DPO and legal-counsel review. This is not a filing and not legal advice. Items marked
> **[confirm]** require the DPO's decision. Do not submit anything to the National Privacy Commission (NPC) based
> on this document alone.

## 1. Purpose

Determine whether {{COMPANY_NAME}} must register its data processing systems with the NPC, and record the decision
and its basis. The DPO owns the decision; IT and the security owner supply supporting evidence.

## 2. Legal anchors to verify with counsel

The assessment refers to the Data Privacy Act of 2012 (RA 10173), its IRR, and NPC circulars on registration and
notification. **The DPO/counsel must verify the current circular titles, thresholds and filing windows** before
concluding. **[confirm]**

Key concepts to check:

- Registration is generally required for processing systems that involve **sensitive personal information**, or
  where the controller/processor qualifies under the NPC's registration rules.
- The system processes SPI: government IDs, birthdate, civil status, dependents, bank account, and statutory
  discount ID references.
- The company may act as a **personal information controller** for employee and payroll data, and may be a
  controller or processor for other data depending on contracts. **[confirm]** the role per activity.

## 3. System facts relevant to registration

| Fact | Value | Evidence |
|---|---|---|
| Nature of business | Retail with in-house POS, HR and payroll | `project-prompt-specs/00-MASTER-PROMPT.md` |
| Systems in scope | ERP-lite (POS, Employees, Identity, Payroll, Reporting, Audit, Privacy) | module READMEs |
| SPI processed | Government IDs, birthdate, civil status, dependents, bank account, discount ID references | `docs/privacy/data-inventory.md` |
| Approximate data subjects | Employees on the payroll plus staff accounts; customers are not identified **[confirm]** | `docs/privacy/data-inventory.md` |
| Processing location | AWS `ap-southeast-1` (Singapore) | `docs/privacy/cross-border-transfer.md` |
| Security measures | Encryption in transit/at rest, field-level encryption, RBAC, MFA, audit trail, retention jobs | `project-prompt-specs/03-security-compliance.md` |
| DPO appointed | {{DPO_NAME}}, {{DPO_EMAIL}} **[confirm]** | privacy notice, settings |
| Privacy notice and consent | Acknowledged at login; photo consent recorded | Module README, `prv_acknowledgments`, `prv_consents` |

## 4. Assessment checklist

Mark each item. Attach evidence paths under `docs/security/` once generated.

- [ ] **[confirm]** The company is a personal information controller for at least one processing system.
- [ ] **[confirm]** The system processes SPI, or another registration trigger applies.
- [ ] **[confirm]** The current NPC registration thresholds and exemptions (if any) were checked against the
      current circular.
- [ ] **[confirm]** The number of data subjects and the sensitivity justify or exclude registration.
- [ ] **[confirm]** The processing is not solely for personnel, household or similar exempt purposes, or the
      exemption does not apply.
- [ ] DPO contact details are current and published in the privacy notice (DATA-08).
- [ ] The security measures required for registration are documented and evidenced (controls matrix).
- [ ] The cross-border transfer position is documented (`cross-border-transfer.md`).
- [ ] Breach notification contacts and the 72-hour procedure are ready (`../runbooks/breach-notification.md`).
- [ ] A registration owner and review date are assigned.

## 5. Decision

| Item | Decision |
|---|---|
| Registration required? | **{{YES_NO_PENDING_CONFIRMATION}}** **[confirm]** |
| Basis | {{BASIS}} |
| Systems to register | {{SYSTEMS}} |
| Filing route and portal | {{FILING_ROUTE}} **[confirm]** |
| Owner | {{DPO_NAME}} |
| Decision date | {{DATE}} |
| Next review | {{REVIEW_DATE}} |
| Evidence attached | {{EVIDENCE_PATHS}} |

If registration is **not** required, record the reasoned basis and keep it for audit. If it **is** required,
register before the required processing begins or within the NPC's stated window, and record the submission.

## 6. Ongoing duties

- Keep the registration current when processing, sub-processors, data categories or the DPO change.
- Record breach notifications separately in the incident register; registration does not replace breach duties.
- Reassess at least annually and whenever the hosting region or data categories change.
- Link this assessment from the privacy notice and the ROPA.

> **Not legal advice.** Counsel confirms the registration trigger, the filing and any exemption relied on. Until
> then this file records an open assessment, not a concluded decision.
