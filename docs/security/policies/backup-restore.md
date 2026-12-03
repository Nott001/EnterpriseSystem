# Backup and Restore Policy

| | |
|---|---|
| Owner | {{SECURITY_OWNER}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} |
| Scope | Databases, media, exports and backups on AWS |

> Template for management review. Not legal advice. Implements **INF-05**, **OPS-02**, **CRY-02** and **LOG-02**.
> Deployment, rollback and restore runbooks land with Spec 13; link them by path once merged.

## 1. Objectives

| Objective | Target |
|---|---|
| Recovery point objective (RPO) | ≤ 24 hours; ≤ 5 minutes with RDS point-in-time recovery |
| Recovery time objective (RTO) | ≤ 4 hours |
| Restore test | Quarterly, documented |
| Single-AZ acceptance | Documented risk on the free tier, with a Multi-AZ upgrade path |

## 2. What is backed up

- **RDS MySQL:** automated backups (7 days) plus monthly manual snapshots; point-in-time recovery enabled.
- **S3 media and backups:** versioning on; encryption at rest; restricted access.
- **Audit archive:** versioned bucket with Object Lock where enabled; manifest retains the hash-chain anchor.
- **Configuration and secrets:** infrastructure-as-code in the repo; secrets in SSM Parameter Store, never in
  backups of the repository.

## 3. Backup rules

- Backups are encrypted in transit and at rest (CRY-01, CRY-02).
- Access to backups is least-privilege and audited.
- Backups run on a schedule and failures alert the security owner.
- Retention of backups follows the data-retention policy; do not keep personal data longer than needed.

## 4. Restore procedure (summary)

1. Declare the restore and open a ticket; notify the DPO if personal data may be exposed.
2. Choose the snapshot or PITR point that meets the RPO.
3. Restore to a private subnet, not public; verify encryption and access.
4. Validate schema and row counts, run reconciliation, and check the audit chain (`audit:verify`).
5. Point the application at the restored database during a controlled change (`change-management.md`).
6. Record the restore, duration and result; keep it as evidence.
7. Delete temporary copies securely when done.

## 5. Testing

- Quarterly restore test into a non-production environment with synthetic data.
- Verify the audit chain and reporting reconciliation after restore.
- Record pass/fail, actual RTO/RPO and remediation actions.
- No production personal data is used outside production (SDLC-05).

## 6. Related documents

- `docs/runbooks/retention-run.md`, Spec 13 restore and deploy runbooks.
- `docs/privacy/data-inventory.md` for data categories and retention.
