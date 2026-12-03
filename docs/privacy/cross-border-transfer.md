# Cross-border transfer assessment (DATA-07)

> **Status:** draft for DPO and legal-counsel review. This records a technical and operational position, not legal advice.
> Items marked **[confirm]** need the DPO's decision before this is final.

## 1. Scope

The ERP-lite application and its data are hosted in **AWS `ap-southeast-1` (Singapore)**. Personal data is
transferred from the Philippines to Singapore for storage and processing. This document records the transfer, the
safeguards relied on, the sub-processors involved, and the accountability steps.

Relevant controls: **DATA-07** (cross-border transfer), **CRY-01/02** (transport and at-rest encryption),
**AC-01–07** (access control), **INF-01–06** (infrastructure, spec 13). The processing activities are in
[`ropa.md`](ropa.md).

## 2. Transfer register

| Field | Value |
|---|---|
| Exporter (controller) | {{COMPANY_NAME}}, Philippines |
| Importer / processor | Amazon Web Services (AWS) |
| Destination | Singapore, `ap-southeast-1` |
| Data categories | PI and SPI described in `data-inventory.md` (employee, identity, payroll, sales, reporting, audit, privacy) |
| Data subjects | Employees, account holders, cashiers/supervisors, DSAR requesters |
| Purpose | Hosting, storage, backup, logging and processing for the ERP-lite system |
| Transfer mechanism | Controller-to-processor arrangement under the AWS Data Processing Addendum (DPA); **[confirm]** whether standard contractual clauses or another NPC-recognised safeguard is also required |
| Frequency | Continuous while the service operates |
| Retention | Per the retention categories in ADR 037 item 13 |

## 3. Sub-processors

| Sub-processor | Role | Location | Notes |
|---|---|---|---|
| Amazon Web Services | Hosting: EC2, RDS, S3, CloudFront, KMS, CloudWatch, SNS, SSM | `ap-southeast-1` (Singapore) | Primary sub-processor; AWS DPA applies. **[confirm]** the current AWS sub-processor list and any change-notification process |
| Amazon SES (optional) | Transactional email | `ap-southeast-1` or configured region | Used for invitations and reminders if enabled; no marketing **[confirm]** |
| HIBP (optional, off by default) | Breached-password range check | External | Off by default (AUTH-02). If enabled, only a truncated hash prefix leaves the system; **[confirm]** and record in this register before enabling |

No other third-party processors are used by the application. The repository does not contain production keys,
credentials or real personal data.

## 4. Safeguards

Technical and organisational measures in place:

- **Encryption in transit:** TLS 1.2+ at the edge and to the origin; encrypted connection to RDS (CRY-01).
- **Encryption at rest:** RDS storage, S3 buckets and EBS volumes encrypted with managed keys (CRY-02).
- **Field-level encryption:** government IDs, bank account, birthdate, personal contact and address, MFA secrets
  and statutory discount IDs use AES-256-GCM; blind indexes support exact-match search (CRY-03).
- **Least privilege:** IAM roles limited to required prefixes and parameters; no long-lived cloud keys; MFA on the
  root account (INF-04, spec 13).
- **Access control:** deny-by-default permissions, object- and field-level checks, spot-checkable audit trail
  (AC-01–07, LOG-01–03).
- **Minimisation:** optional fields are optional; sensitive values are masked by default and revealed only with
  permission, re-auth and an audit record (DATA-03).
- **Retention and disposal:** configurable schedules with a nightly, idempotent disposal job (DATA-05, spec 12).

## 5. Accountability steps

Under the accountability principle (RA 10173 Sec. 21), the controller remains responsible for personal data
transferred to a processor. The following are recorded here and owned by the DPO:

1. Keep an executed AWS DPA on file and know the current AWS sub-processor list. **[confirm]**
2. Notify data subjects through the privacy notice that data is hosted in Singapore and name the DPO contact.
3. Assess and document, before enabling any new sub-processor or region, whether an additional transfer mechanism
   is needed. **[confirm]**
4. Include the processor in incident and breach procedures: AWS notifies the controller, and the controller runs
   the 72-hour NPC assessment in [`../runbooks/breach-notification.md`](../runbooks/breach-notification.md).
5. Review this register at least annually and whenever the hosting region, sub-processors or data categories change.
6. Keep evidence: AWS DPA, region configuration (spec 13), encryption settings, and access-review records.

## 6. Open items for the DPO / counsel

- **[confirm]** the primary transfer mechanism text and whether SCCs or another instrument must be attached.
- **[confirm]** the approved sub-processor list and the change-notification route from AWS.
- **[confirm]** whether the privacy notice must name Singapore explicitly or may name AWS as the host.
- **[confirm]** any NPC filing or notification obligation that arises from this transfer.
- **[confirm]** the retention of this assessment and its evidence.

> This assessment is technical input. The DPO and legal counsel decide the lawful transfer mechanism and any NPC
> filing. Do not treat the notes above as final legal advice.
