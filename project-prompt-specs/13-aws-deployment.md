# 13 — AWS Deployment (Free Tier)

| | |
|---|---|
| **Kind** | Build (infrastructure as code + pipeline) |
| **Requires** | 04 (can be built any time after 06 for an early deployment) |
| **Touches** | `/infra`, `.github/workflows/deploy.yml`, `docs/runbooks` |
| **Controls** | INF-01…06, CRY-01/02/04, LOG-04/05/06, SDLC-01/02/06, OPS-01/02 |

## 1. Goal

Deploy the system securely and repeatably on AWS while staying within the
free tier, with no click-ops beyond creating the account.

> **Free tier caveat:** AWS changed its free tier for accounts created on or
> after **15 July 2025**. New accounts get a credit-based Free plan (time-limited,
> around 6 months), while older accounts keep the legacy 12-month free tier
> (750 h/month of t2/t3.micro EC2 and db.t3/t4g.micro RDS, 20 GB RDS storage,
> 5 GB S3, 1 TB CloudFront transfer, etc.). **Check the current terms on the
> AWS Free Tier page for this account before applying**, and record them in
> `docs/adr/0xx-aws-free-tier.md`. The design below uses only services that are
> free or cheapest at this scale. Anything that costs money is marked 💲 and
> left off by default.

## 2. Target architecture (region `ap-southeast-1`, Singapore; DATA-07)

```
Users ──HTTPS──▶ CloudFront (ACM cert, security headers policy, Shield Standard)
                   ├─ default  /*        ─▶ S3 "web" bucket (SPA; private; Origin Access Control)
                   ├─ /media/products/*  ─▶ S3 "media" bucket (product images; private; OAC)
                   └─ /api/*             ─▶ EC2 origin (HTTPS 443 only from CloudFront prefix list)
                                              │  nginx → php-fpm 8.3 (OPcache) │ queue worker (systemd) │ scheduler (systemd timer)
                                              ▼
                                         RDS MySQL 8.0 (db.t3/t4g.micro, private subnets, encrypted, TLS required)
EC2 role ─▶ S3 media/exports/backups prefixes · SSM Parameter Store (/app/prod/*) · CloudWatch Logs · SES (send only)
CloudTrail (management events) → S3 audit bucket · CloudWatch alarms → SNS email · AWS Budgets alerts
```

- **VPC:**
  - 2 public subnets (EC2; a second AZ is reserved for the future),
  - 2 private subnets (the RDS subnet group needs 2 AZs; the instance runs
    Single-AZ),
  - **no NAT Gateway** (💲). EC2 sits in a public subnet with a public IP but
    **inbound is locked to the CloudFront prefix list on 443** (INF-03); egress
    is HTTPS (OS/composer updates, SES, SSM, S3).
- **EC2:**
  - **t3.micro** (or t2.micro where the free tier requires it), Amazon Linux
    2023, 20–30 GB gp3 **encrypted**, IMDSv2 required, **no key pair / port 22
    closed**, SSM Agent with Session Manager for admin (INF-02);
  - `dnf-automatic` security updates, 1–2 GB swap file;
  - CloudWatch agent (logs + memory/disk metrics); Amazon Time Sync.
- **Origin TLS:** Let's Encrypt certificate on nginx for `origin.{{APP_DOMAIN}}`
  (DNS-01 or HTTP-01 through CloudFront path), or a CloudFront origin cert. The
  CloudFront→origin protocol is HTTPS only (CRY-01). Add a secret
  `X-Origin-Verify` header in CloudFront that nginx requires (defense in depth).
- **RDS:**
  - MySQL 8.0, **db.t3.micro / db.t4g.micro**, 20 GB gp2/gp3, Single-AZ
    (OPS-02 accepted risk), **storage encrypted (KMS aws/rds)**;
  - `require_secure_transport=ON`, not publicly accessible, security group
    allows only the EC2 security group;
  - automated backups 7 days (PITR), deletion protection on, final snapshot on
    delete, Performance Insights free tier (7 days) if available;
  - app DB user with least privilege (no `DROP`/`GRANT`; `aud_logs`
    INSERT/SELECT only — LOG-01); a separate migration user is used only by the
    deploy step.
- **S3 buckets** (all with **Block Public Access**, SSE-S3, TLS-only bucket
  policy):

  | Bucket | Contents | Settings |
  |---|---|---|
  | `web` | SPA build | versioning on |
  | `media` | `products/` public via CloudFront; `employees/` **private**, app-streamed only | versioning on |
  | `exports` | export files | lifecycle: expire after 1 day |
  | `backups-audit` | daily audit exports, monthly DB dumps (encrypted), CloudTrail logs | versioning on, lifecycle to expire per retention; **Object Lock (governance mode)** where storage budget allows |

- **CloudFront:**
  - custom domain with an **ACM certificate in us-east-1** (free);
  - the response headers policy implements VAL-03/04 (CSP, HSTS, etc.);
  - `/api/*`: caching **disabled**, all methods, forward cookies, `Host` and the
    needed headers;
  - SPA fallback: 403/404 from S3 → `/index.html` (200) for client routes only
    (not for `/api/*`);
  - compression on (Brotli/Gzip), HTTP/2 + HTTP/3, TLS 1.2+ security policy.
  - **AWS WAF** 💲 (≈ US$5+/month) is off by default; document it as the first
    upgrade (managed rules: core, known bad inputs, IP reputation, rate-based).
- **DNS:** use the existing domain registrar's DNS (Route 53 hosted zone 💲
  $0.50/month is optional). CNAME the app domain to CloudFront.
- **Secrets and config (CRY-04):** SSM Parameter Store **SecureString**
  (standard tier, free) under `/app/prod/`:
  - `APP_KEY`, `APP_PREVIOUS_KEYS`, `BLIND_INDEX_KEY`,
  - DB credentials,
  - `ORIGIN_VERIFY_SECRET`,
  - mail settings.

  Rendered into the env file at deploy time with mode 0400, owned by the
  php-fpm user. **Secrets Manager** 💲 is not used.
- **Email:** Amazon SES (send-only IAM permission, verified domain with
  SPF/DKIM/DMARC). Leaving the SES sandbox needs a support request; small
  volume is low-cost 💲. Password reset can fall back to an admin-initiated
  reset if mail is unavailable.
- **Monitoring (LOG-04/05):**
  - CloudWatch log groups (`/app/prod/laravel`, `/nginx/access`,
    `/nginx/error`, `/php-fpm`) with 90-day retention; keep within the free
    5 GB of ingestion by keeping access logs lean;
  - **≤ 10 alarms** (free tier): EC2 status check, CPU > 80% for 15 min, memory
    > 85%, disk > 80%, RDS free storage < 2 GB, RDS CPU > 80%, 5xx > 5/min
    (metric filter), failed logins/lockouts spike (metric filter), audit verify
    failure (metric filter), Super Admin login (metric filter);
  - SNS email topic for alerts;
  - **CloudTrail:** one trail, management events → S3 `backups-audit`;
  - **GuardDuty:** 30-day trial, then 💲 — document as recommended.
- **Cost guardrails (INF-06):** AWS Budgets with alerts at **US$1, $5 and
  $10**; a Cost Anomaly Detection monitor (free); tag every resource
  `app={{APP_NAME}}`, `env=prod`.
- **Account security (INF-04):**
  - root user with MFA, no access keys, used only for account tasks;
  - an admin IAM Identity Center user (or IAM user) with MFA;
  - billing alerts on;
  - a **GitHub OIDC** IAM role restricted to `repo:{{ORG}}/{{REPO}}:ref:refs/heads/main`
    and the `production` environment, with permissions only to sync the web
    bucket, invalidate CloudFront, upload release artifacts and run the SSM
    deploy document.

## 3. Infrastructure as code

- **Terraform** (≥ 1.10), state in an S3 bucket with versioning and **native S3
  state locking** (`use_lockfile = true`; no DynamoDB table needed).
- Modules: `network`, `compute`, `database`, `storage`, `cdn`, `iam`,
  `monitoring`, `budget`.
- `terraform plan` runs in CI on PRs touching `/infra`; apply is manual with
  approval.
- `tflint` + `checkov` (or `tfsec`) in CI; failures block merges for
  high-severity findings unless a documented exception exists.

## 4. Server provisioning

- **User data plus an idempotent shell provisioning script** (or Ansible run
  through SSM): installs and configures
  - nginx with hardened config (`server_tokens off`, request size limits,
    timeouts, rate limit zone for `/api/v1/auth/*`, origin-verify header check,
    real IP from CloudFront headers);
  - PHP 8.3-fpm (`pm = ondemand`, `pm.max_children = 6`; OPcache 128 MB,
    `validate_timestamps=0`, preload; `expose_php=Off`;
    `disable_functions` for exec family; `open_basedir`);
  - Composer, the CloudWatch agent, certbot.
- **Release layout:** `/srv/app/releases/{timestamp}`,
  `/srv/app/current → symlink`, `/srv/app/shared/{storage,.env}`.

## 5. Deployment pipeline (`deploy.yml`, SDLC-06)

Trigger: a tag `v*` on `main` (or a manual dispatch) with the GitHub
`production` environment requiring reviewer approval.

1. Build: `composer install --no-dev --optimize-autoloader --classmap-authoritative`;
   `npm ci && vite build`; run tests again; produce the backend tarball and SPA
   assets; record the SHA-256.
2. Assume the AWS role via OIDC. Upload the backend tarball to the S3 artifacts
   prefix.
3. **SSM Run Command** on the instance (no SSH):
   - download and verify the hash,
   - extract to a new release, link shared storage, render env from SSM,
   - `php artisan migrate --force` (with the migration user),
   - `config:cache route:cache view:cache event:cache`,
   - health check on the new release, atomic symlink switch,
   - `php-fpm reload`, restart queue workers,
   - keep the last 5 releases.
4. Sync the SPA to the `web` bucket (hashed assets cached 1 year immutable;
   `index.html` no-cache), then invalidate `/index.html` only.
5. Smoke test: `GET /api/v1/health`, headers check (CSP/HSTS present), login
   page loads.
6. **Rollback:** a workflow input switches the symlink to the previous release.
   DB migrations must be backward compatible for one release (expand/contract
   pattern), so code rollback is safe.

## 6. Backups and restore (INF-05, OPS-02)

- RDS automated backups (PITR) plus a **monthly manual snapshot** (scheduled by
  a GitHub workflow calling the AWS API or an EventBridge rule).
- Daily encrypted logical dump of critical tables to `backups-audit` (optional
  if storage allows).
- Daily audit log export (LOG-02) to `backups-audit`.
- **Restore drill** runbook: restore a snapshot to a temporary instance, run
  `audit:verify` and the reconciliation checks, record the duration and result
  in `docs/runbooks/restore-drill-log.md`, delete the temporary instance.
  Quarterly.

## 7. Acceptance criteria

- [ ] `terraform apply` from scratch builds the whole stack; `checkov`/`tflint` pass (or have documented exceptions).
- [ ] The site is reachable only via CloudFront over HTTPS; a direct request to the EC2 IP/hostname times out (security group) and, from an allowed range, is rejected without the origin-verify header.
- [ ] RDS is not publicly resolvable/accessible; a TLS-less MySQL connection is refused.
- [ ] No SSH port open; Session Manager works; IMDSv1 is disabled (`curl` without a token fails).
- [ ] Security headers are present on SPA and API responses (automated check in the smoke test); SSL Labs grade A or better.
- [ ] A deploy via tag goes green end-to-end; rollback to the previous release works in < 5 min.
- [ ] No secrets in the repo, AMI, user data or logs (Gitleaks + manual check of the rendered user data).
- [ ] Alarms fire in a test (e.g. a forced 5xx burst) and email arrives; Budgets alerts are configured.
- [ ] Restore drill performed once and logged.
- [ ] `docs/runbooks/` covers deploy, rollback, restore, key rotation and access to the server.

## 8. Provides

- A production environment and pipeline; the evidence for INF, CRY, LOG and SDLC controls
