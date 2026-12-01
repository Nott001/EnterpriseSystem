# Spec 13 — AWS Deployment Implementation Plan

**Goal:** Terraform, host provisioning, deploy pipeline, backups, monitoring and runbooks for a disposable synthetic-data preview, validated without touching AWS.

**Read with:** `project-prompt-specs/13-aws-deployment.md`, ADR 032, ADR 033.

**Branch and isolation:** `spec/13-aws-deployment` in `.worktrees/spec13`, from `origin/main` (Specs 04–07). Spec 08 is being built in the main checkout; this work does not touch it. Tests use `infra/scripts/wt.sh` with schema `erp_test_spec13`. `make e2e` is not run from here because it resets the shared `erp_dev`. Built sequentially, without subagents.

## New dependencies (approval of this plan approves them)

Terraform 1.11+ with the AWS and random providers (locked), tflint, checkov, ShellCheck, OWASP ZAP baseline (CI images pinned by digest), `aws-actions/configure-aws-credentials` (pinned by SHA). No new Composer or npm packages. `certbot`, nginx, PHP 8.4, the CloudWatch agent and `dnf-automatic` come from Amazon Linux 2023; a container query on 2026-12-01 confirmed the packages exist.

## Tasks

### 1. Terraform state and modules
- `infra/terraform/bootstrap` (state bucket), `modules/{network,compute,database,storage,cdn,iam,monitoring,budget}`, `envs/preview`.
- `terraform test` with mocked providers, written first, asserts: 443 only from the CloudFront prefix list; no port 22; IMDSv2 required; encrypted volumes; RDS private, TLS required, MySQL 8.4; public access blocked and TLS-only bucket policies; API caching off; headers policy matches `infra/nginx` values; trust policy subject exact; no `*` resource on deploy or runtime roles; at most 10 alarms; no NAT; production safety validations.
- ACM and SES validation records are outputs the owner adds in Cloudflare; no Cloudflare provider or token in Terraform.

### 2. Host provisioning
- `infra/provision/`: idempotent script, nginx, php-fpm, systemd units (queue worker, scheduler, credential refresh), firewall owner rule, swap, CloudWatch agent, certbot hook.
- nginx: origin secret, viewer address, auth rate limit, upload limits for the logo and employee photo routes kept equal to the local template.
- Tests: ShellCheck, and an Amazon Linux 2023 container that runs provisioning twice and checks `nginx -t`, `php-fpm8.4 -t`, required extensions and a 403 without the origin header.

### 3. Application changes (Pest first)
- `config/logging.php`: stream path from env; `config/filesystems.php`: `backups` disk.
- `audit:export` (LOG-02): daily gzip JSONL of the previous UTC day with chain hashes and SHA-256 manifest, to the `backups` disk; idempotent per day; records an audit event.
- Schedule `audit:verify` and `audit:export`; `audit:verify` failure logs the `AUDIT_CHAIN_INVALID` alert. Today only the viewer raises it and nothing schedules the command.
- Tests that test-only commands and routes are absent under `APP_ENV=staging`, and that the S3 and SES clients work without static keys.
- No migrations.

### 4. Release scripts and SSM document
- `infra/deploy/`: fetch and hash check, extract, env render (0400), create DB users, migrate, grants, reference seed, caches, health check on the new release, atomic switch, reload, worker restart, keep five, rollback.
- The SSM document accepts only a validated release ID and SHA-256.
- Tests: the whole flow in the container against local MySQL with stubbed AWS calls, including bad hash, failed migration and failed health check (symlink unchanged), and rollback.

### 5. Pipeline
- `deploy.yml`: tag must be on `main`, signed, and have green CI; build and tests run without AWS access; deploy job uses OIDC and the `preview` environment; SPA sync, invalidation, smoke test (health, headers, login page, API 404 stays JSON); rollback input.
- `ci.yml`: `infra` job (fmt, validate, terraform test, tflint, checkov, ShellCheck, provisioning test) and a ZAP baseline job. `terraform-plan.yml` for same-repository pull requests, skipped until the role exists.
- Make targets `ci-infra` and `ci-zap`.

### 6. Backups and monitoring
- Daily dump and monthly snapshot (EventBridge Scheduler), 7-day dump lifecycle, metric filters for existing `security_alert` codes, 5xx and audit failures, SNS email, CloudTrail, budgets, anomaly monitor. Certificate renewal failure shares an alarm to stay within ten.

### 7. Runbooks and evidence
- `docs/runbooks/`: first apply (root MFA, IAM admin, bootstrap, Cloudflare, SES), deploy, rollback, restore and drill log, key rotation, server access, stop and destroy, offboarding pointer; Argon2id tuning on the instance.

### 8. Verify and report
- PHP and JS gates through `wt.sh`, `ci-infra`, Gitleaks, Semgrep; `security-review`; report with STRIDE table; progress, changelog, Obsidian. Live criteria are reported as not verified.

## Owner actions, not mine
1. Before going public: Gitleaks is clean on 131 scanned commits, but your Gmail address is the author of 143 commits and becomes public. Rewriting history is destructive and needs your explicit decision.
2. After going public: branch protection (ADR 015), required approval for outside contributors' workflow runs, `preview` environment with you as reviewer (self-review allowed) and tag rule `v*`.
3. Create the AWS account, set root MFA, point Porkbun nameservers to Cloudflare, run the apply.

## Risks
- The development disk has about 2 GB free. The AWS provider alone needs several hundred MB, so free about 10 GB before the build.
- Expected merge conflicts with Spec 08: `docs/specs-progress.md`, `docs/CHANGELOG.md`. ADR 029 belongs to Spec 08; this branch used 030 and 031 at first and now uses 032 and 033, because Spec 09 took 030. Spec 08's larger upload routes must be added to the preview nginx file when both are merged; a parity test fails until then.
- After Spec 08 merges, its demo seeder may run in `staging`; the deploy runs reference seeders, and demo data only when a variable asks for it.
