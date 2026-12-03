# Vendor and Third-Party Policy (including AWS)

| | |
|---|---|
| Owner | {{SECURITY_OWNER}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} |
| Scope | Cloud providers, processors and other suppliers with access to or custody of data |

> Template for management, DPO and counsel review. Not legal advice. Implements **DATA-07**, **INF-04**,
> **CRY-04**, **LOG-03**.

## 1. Purpose

Manage supplier risk so third parties protect company and personal data to the same standard, and so transfers
and processing are documented.

## 2. Before engaging a supplier

- [ ] Business need and data categories documented; minimise what the supplier can access.
- [ ] Security and privacy due diligence: certifications, incident history, encryption, access control, sub-processors.
- [ ] Data processing agreement (DPA) reviewed by counsel; controller/processor roles recorded.
- [ ] Cross-border transfer assessed; update `docs/privacy/cross-border-transfer.md`.
- [ ] Retention and deletion terms agreed; exit and data-return plan agreed.
- [ ] Owner and review date assigned.

## 3. AWS as primary processor

- Hosted in **AWS `ap-southeast-1` (Singapore)**; the AWS DPA applies. **[confirm]** the current sub-processor list.
- Technical safeguards: encryption in transit and at rest, KMS key management, IAM least privilege, no SSH, SSM
  Session Manager, IMDSv2, CloudTrail and CloudWatch (CRY-01–04, INF-01–06).
- Access to the AWS account uses MFA on root, no root access keys, and OIDC for deployments (INF-04).
- AWS notifies the company of relevant security events; the DPO runs the breach assessment.

## 4. Ongoing management

- Review suppliers at least annually and on material change (region, sub-processor, data category).
- Keep a register: supplier, purpose, data, location, contract/DPA reference, owner, review date.
- Monitor supplier security advisories and invoices for anomalies.
- Any new sub-processor or region needs approval and an update to the transfer register before use.
- Offboarding: revoke access, return or destroy data, and keep evidence.

## 5. Supplier register

| Supplier | Purpose | Data / access | Location | Agreement | Owner | Review |
|---|---|---|---|---|---|---|
| Amazon Web Services | Hosting, storage, logs, backups | All system data | Singapore | AWS DPA **[confirm]** | {{SECURITY_OWNER}} | {{REVIEW_DATE}} |
| Amazon SES (optional) | Email | Names, email addresses | Configured region | AWS DPA **[confirm]** | {{SECURITY_OWNER}} | {{REVIEW_DATE}} |
| HIBP (optional, off) | Breached-password check | Truncated hash only | External | Terms **[confirm]** | {{SECURITY_OWNER}} | {{REVIEW_DATE}} |

## 6. Prohibited without approval

- Storing production personal data with an unassessed supplier.
- Enabling a new region or sub-processor without a transfer review.
- Sharing credentials or granting standing vendor access.
