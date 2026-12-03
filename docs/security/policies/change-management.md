# Change Management Policy

| | |
|---|---|
| Owner | {{SECURITY_OWNER}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} |
| Scope | Application, database, infrastructure and configuration changes |

> Template for management review. Not legal advice. Implements **SDLC-01–07**, **AC-05**, **LOG-03**.

## 1. Purpose

Make every production change reviewed, tested, traceable and reversible, and prevent unauthorised change.

## 2. Standard change flow

1. **Plan:** a spec or ticket states the change, risk and rollback.
2. **Branch:** one branch per spec; no direct pushes to `main`.
3. **Review:** pull request with a review; the API is the enforcement point and CI must be green.
4. **CI gates:** tests, Larastan, Deptrac, ESLint, `tsc`, Semgrep, Gitleaks, `composer audit`,
   `npm audit`, OpenAPI drift, migrations round trip and (from Spec 13) ZAP baseline.
5. **Approval:** required checks pass; migrations and shared code are reviewed by the tech lead.
6. **Deploy:** through the pipeline; release tag and deploy job recorded (SDLC-06).
7. **Verify:** smoke checks, health checks, and audit-chain verification after database changes.
8. **Rollback:** use the deploy/rollback runbook; database migrations need a tested down path or a forward fix.

## 3. Database changes

- Migrations follow `01b-database-standard.md`, run as `app_migrator`, and are tested with a round trip.
- Grants in `infra/db/grants.sql` change in the same commit as a new table.
- Destructive changes need an approved plan, a backup and a restore test.
- No production personal data in non-production environments (SDLC-05).

## 4. Infrastructure changes

- Infrastructure as code; changes reviewed and applied through the pipeline.
- AWS changes need the owner's approval (CLAUDE.md) and a rollback plan.
- IAM changes stay least-privilege and audited (INF-04).

## 5. Emergency changes

Emergency fixes are allowed to restore service, but must be minimal, logged, reviewed after the fact, and followed
by a normal change or a post-incident action. The DPO is told if personal data handling changed.

## 6. Record keeping

- Commit, PR, CI run, deploy job and release tag form the trace.
- Keep approvals, test results and rollback notes with the change.
- Review this policy annually and after a failed change or incident.
