# 13 — AWS Deployment (Free Tier)

| | |
|---|---|
| **Kind** | Build (infrastructure as code + pipeline) |
| **Requires** | 04 (can be built any time after 06 for an early deployment) |
| **Touches** | `/infra`, `.github/workflows/deploy.yml`, `.github/workflows/terraform-plan.yml`, `docs/runbooks` |
| **Controls** | INF-01…06, CRY-01/02/04, LOG-04/05/06, SDLC-01/02/06, OPS-01/02 |

## 1. Goal

Deploy the system securely and repeatably on AWS at the lowest cost, with no
click-ops beyond creating the account and a few documented first-apply steps.

The environment built here is a **disposable preview** of the completed specs
with **synthetic data only**; real data is forbidden in it. The Terraform
modules take the environment as input, so production is a separate root (and
account) built in spec 14.

| | Preview (this spec) | Production (spec 14) |
|---|---|---|
| Names | environment `preview`, tag `env=preview`, parameters under `/app/preview/`, schema `erp_preview`, `APP_ENV=staging`, `APP_DEBUG=false` | `env=prod`, `/app/prod/` |
| Disposable | deletion protection, final snapshot and Object Lock off (`disposable = true`) | required on (Terraform validation) |
| Edge | `edge = "cloudflare"` allowed | `edge = "cloudfront"` required |
| RDS backup retention | `backup_retention_days` (1 on the Free plan, 7 after an upgrade) | 7 or more |
| Indexing | `X-Robots-Tag: noindex` | removed |

> **Account terms:** check the AWS plan terms on the day of the first apply and
> record them in an ADR. On the credit-based Free plan everything draws on
> credits (roughly US$35–40 a month for this stack), AWS says Free plan
> accounts must not process sensitive data, and joining an organization moves
> the account to the Paid plan. Anything that costs extra is marked 💲 and left
> off by default.

## 2. Target architecture (region `ap-southeast-1`, Singapore; DATA-07)

```
Users ──HTTPS──▶ Edge: CloudFront (ACM cert, headers policy)  or  Cloudflare proxy (Free plan)
                   ├─ SPA                ─▶ S3 "web" bucket (private)
                   ├─ /media/products/*  ─▶ S3 "media" bucket (private)
                   └─ /api/*             ─▶ EC2 origin (443 only from the edge's addresses + origin secret header)
                                              │  nginx → php-fpm 8.4 (OPcache) │ queue worker (systemd) │ scheduler (systemd timer)
                                              ▼
                                         RDS MySQL 8.4 (db.t4g.micro, private subnets, encrypted, TLS required)
Instance role (root) ─▶ SSM parameters · CloudWatch · deploy artifacts
Runtime role (app user, short-lived credentials) ─▶ S3 media/exports/backups prefixes · SES send
CloudTrail (management events) → S3 backups bucket · CloudWatch alarms → SNS email · AWS Budgets alerts
```

- **VPC:**
  - 2 public subnets (EC2; a second AZ is reserved for the future),
  - 2 private subnets (the RDS subnet group needs 2 AZs; the instance runs
    Single-AZ),
  - **no NAT Gateway** (💲). EC2 sits in a public subnet with only an Elastic
    IP (automatic public addresses off); **inbound 443 only from the edge**
    (INF-03); egress HTTPS;
  - an **S3 gateway endpoint** (free), so S3 traffic stays inside AWS.
- **EC2:**
  - **t3.micro**, Amazon Linux 2023, gp3 **encrypted**, IMDSv2 required, **no
    key pair / port 22 closed**, SSM Session Manager for admin (INF-02);
  - `dnf-automatic` security updates, a swap file, the CloudWatch agent, Amazon
    Time Sync;
  - nginx answers an unknown host name from its own default server.
- **Two AWS identities on the instance.** Root uses the instance role. The
  application user is blocked from the metadata service by a firewall owner
  rule and gets short-lived credentials of a separate **runtime role** (S3
  prefixes and SES send only), refreshed by a timer; queue workers restart
  before they expire. Compromised application code therefore can't read the
  migrator or master passwords.
- **Origin TLS:** a Let's Encrypt certificate for `origin.<domain>` (and the app
  domain, needed when Cloudflare connects with the app host name), issued by
  DNS-01 through a hook script calling the Cloudflare API with a token limited
  to DNS edit on the one zone (sensitive; Cloudflare can't scope it to one
  record). A failed renewal raises an alarm. Edge→origin is HTTPS only
  (CRY-01). The edge adds a secret `X-Origin-Verify` header that nginx requires.
- **Client IP:** nginx takes it from `CloudFront-Viewer-Address` or
  `CF-Connecting-IP` (by edge), accepted only after the origin secret check;
  `X-Forwarded-For` and the other edge's header are ignored.
- **RDS:**
  - MySQL 8.4, **db.t4g.micro**, gp3, Single-AZ (OPS-02 accepted risk),
    **storage encrypted**;
  - `require_secure_transport=ON`, not publicly accessible, security group
    allows only the EC2 security group;
  - automated backups for `backup_retention_days`, plus a **daily logical dump**
    to the encrypted backups bucket kept 7 days; deletion protection and final
    snapshot per `disposable`;
  - DB users and grants from `infra/db/grants.sql` (`app_rw` deny-by-default,
    `app_migrator`, `app_retention`; 01b §7). A release can give `app_rw` a
    second password with `RETAIN CURRENT PASSWORD`, so the live release and one
    rollback keep working until the old one is discarded (key-rotation
    runbook).
- **S3 buckets** (all with **Block Public Access**, SSE, TLS-only bucket policy;
  media, exports and backups use `BucketOwnerPreferred`, because Laravel's S3
  driver sends `ACL: private`, and the runtime role has `s3:PutObjectAcl`):

  | Bucket | Contents | Settings |
  |---|---|---|
  | `web` | SPA build; each release's `index.html` beside its archive | versioning on; old assets kept for rollback |
  | `media` | `products/` served through the edge; employee photos and DSAR files **private**, app-streamed only | versioning on |
  | `exports` | export files | lifecycle: expire after 1 day |
  | `backups` | daily audit exports (`audit/YYYY/MM/DD`, add-only for the runtime role), retention archives (`audit/retention/`), daily DB dumps, CloudTrail logs | versioning on, lifecycle per retention (including `audit.archive`), Object Lock (governance) unless disposable |

- **Edge**, chosen by the Terraform variable `edge`:

  | Job | `cloudfront` | `cloudflare` |
  |---|---|---|
  | Viewer TLS, caching, DDoS | CloudFront with an ACM certificate in us-east-1, HTTP/2 + HTTP/3, TLS 1.2+ | Cloudflare proxy on the Free plan: proxied app record, SSL "Full (strict)", Always Use HTTPS, minimum TLS 1.2; Email Obfuscation and Rocket Loader off (the CSP blocks their scripts) |
  | Only the edge reaches the host | 443 from the CloudFront prefix list | 443 from Cloudflare's published IPv4 ranges, one rule per range (re-check when Cloudflare changes them) |
  | Origin secret | CloudFront adds `X-Origin-Verify` | a request header transform rule adds the same header |
  | SPA and product images | CloudFront reads the private objects with Origin Access Control; a CloudFront Function rewrites client routes to `/index.html` (no distribution-wide error pages, which would turn API 403/404 into HTML) | nginx reads the same objects through the S3 gateway endpoint; the bucket policy allows `s3:GetObject` on exactly those prefixes only from that endpoint (`aws:SourceVpce`); paths whose last segment has no dot get `index.html` |
  | Security headers | response headers policy (VAL-03/04) | the host's `erp-headers.inc` |
  | `/api/*` | caching disabled, all methods, cookies and needed headers forwarded | proxied, not cached |
  | Deploy | uploads to `web`, then invalidates `/index.html` | uploads to `web` only |

  Cloudflare terminates TLS and sees all traffic, so it is acceptable only for
  the synthetic-data preview. The ACM certificate, the gateway endpoint and the
  origin secret exist in both modes, so switching back to CloudFront is one
  variable, an apply, and replacing the proxied A record with a CNAME to
  CloudFront. **AWS WAF** 💲 is off; it is the first upgrade.
- **DNS:** Cloudflare hosts the zone (the domain registrar's DNS points to it).
  Records other than the proxied app record are "DNS only".
- **Secrets and config (CRY-04):** SSM Parameter Store **SecureString** under
  `/app/<env>/`: `APP_KEY`, `APP_PREVIOUS_KEYS`, `BLIND_INDEX_KEY`, DB
  credentials, `ORIGIN_VERIFY_SECRET`, mail settings.
  - Passwords are created with Terraform **ephemeral values and write-only
    arguments** (Terraform ≥ 1.11), so they are not in the state. The origin
    secret is the exception (no write-only field for an origin header); the
    state bucket is private, encrypted and TLS-only.
  - The application env file is rendered at deploy time (mode 0400, php-fpm
    user) and never contains migrator or master credentials; migrations and
    grants get those in the process environment only. **Secrets Manager** 💲
    is not used.
- **Email:** Amazon SES (send-only for the runtime role) with a verified domain
  and DKIM, SPF and DMARC. The preview stays in the **SES sandbox**, so only
  verified recipients receive mail; the administrator one-time password (spec
  05) is the fallback for password resets.
- **Monitoring (LOG-04/05):**
  - CloudWatch log groups under `/app/<env>/` (Laravel, jobs, nginx access and
    error, php-fpm) with 90-day retention, kept lean for cost;
  - **10 alarms:** EC2 status check, EC2 CPU > 80% for 15 min, memory > 85%,
    disk > 80%, RDS free storage < 2 GB, RDS CPU > 80%, 5xx > 5/min, lockouts
    (≥ 3 in 15 min), Super Admin login, audit chain or audit export failure and
    failed jobs (metric filters on the `alert`/security log records; the
    retention and breach reminder alerts of spec 12 ride on these);
  - an SNS email topic for alerts;
  - **CloudTrail:** one trail, management events → the backups bucket;
  - **GuardDuty** off (💲), documented as recommended.
- **Cost guardrails (INF-06):** AWS Budgets alerting on net cost at **US$1, $5
  and $10** and on gross credit burn at **US$25, $50 and $90**; an optional
  Cost Anomaly Detection monitor (`anomaly_monitor`); every resource tagged
  `app`, `env`. There is no automatic stop: alerts are the guard, and the owner
  acts on the first one.
- **Account security (INF-04):**
  - root user with MFA, no access keys, used only for account tasks;
  - an IAM admin user with MFA and temporary credentials (an organization
    instance of Identity Center isn't needed);
  - if the account belongs to an AWS Organization, its service control policies
    must allow `ap-southeast-1` (a region-restriction SCP silently denies S3 and
    other calls otherwise; the first-apply runbook says how to find an SCP
    deny), and new accounts may need AWS verification before CloudFront can be
    used — the reason the `cloudflare` edge exists;
  - a **GitHub OIDC deploy role** whose trust policy accepts only the
    `preview` GitHub environment (owner as reviewer, `v*` tags only), with
    permissions to sync the web bucket, read earlier releases' pages,
    invalidate CloudFront, upload artifacts and run the SSM deploy document;
  - a separate read-only **plan role** that can't read secret parameters.

## 3. Infrastructure as code

- **Terraform** (≥ 1.11), state in an S3 bucket (created by
  `infra/terraform/bootstrap`) with versioning and native S3 state locking
  (`use_lockfile = true`).
- Root `infra/terraform/envs/preview`; modules `network`, `compute`,
  `database`, `storage`, `cdn`, `iam`, `monitoring`, `budget`. Variables include
  `env`, `app_domain`, `mail_domain`, `alert_email`, `github_repo`,
  `github_ids`, `disposable`, `backup_retention_days`, `secrets_version`,
  `anomaly_monitor` and `edge`.
- `terraform-plan.yml` runs a plan on pull requests touching
  `infra/terraform/**` with the plan role (no refresh, never an apply; fork
  pull requests get no AWS access; it runs only once `AWS_PLAN_ROLE` is set).
  Apply is manual. Job logs of a public repository are public, so the plan job
  prints only resource addresses and counts.
- `terraform test`, `tflint` and `checkov` run in CI; high-severity findings
  block merges unless a documented exception exists.

## 4. Server provisioning

- **User data plus an idempotent provisioning script** (`infra/provision`),
  run through SSM, installs and configures:
  - nginx with a hardened config (`server_tokens off`, request size limits,
    timeouts, a rate limit zone for `/api/v1/auth/*`, the origin secret check,
    client IP as in §2, static SPA and product image serving for the
    `cloudflare` edge);
  - PHP 8.4-fpm (`pm = ondemand`; OPcache with `validate_timestamps=0`, no
    preload, because preload needs a full restart per release;
    `expose_php=Off`; `disable_functions` for the exec family and
    `open_basedir` on the php-fpm pool only, since command-line artisan needs
    process functions);
  - Composer, the CloudWatch agent, certbot with the Cloudflare DNS hook, the
    runtime-credentials timer, the queue worker and scheduler units, and the
    daily DB dump timer.
- **Release layout:** `/srv/app/releases/{timestamp}`,
  `/srv/app/current → symlink`, `/srv/app/shared/{storage,.env}`.

## 5. Deployment pipeline (`deploy.yml`, SDLC-06)

Trigger: a **signed annotated `v*` tag on `main`** (or a manual dispatch on a
tag to deploy or roll back), using the GitHub `preview` environment, which
needs the owner's approval.

1. **Gate:** the tag is on `main`, signed and verified, hasn't moved, and CI is
   green on `main` for that commit.
2. **Build** (no AWS access, no write permission):
   `composer install --no-dev --optimize-autoloader --classmap-authoritative`;
   `npm ci && vite build`; run the tests again; produce the backend tarball and
   SPA assets; record the SHA-256.
3. **Deploy:** assume the deploy role via OIDC, upload the tarball, then **SSM
   Run Command** on the instance (no SSH):
   - download and verify the hash,
   - extract to a new release, link shared storage, render the env file from
     SSM,
   - apply grants and `php artisan migrate --force` with the migrator
     credentials in the process environment only,
   - `config:cache route:cache view:cache event:cache`,
   - health check the new release, switch the symlink atomically,
   - reload php-fpm, restart queue workers,
   - keep the last 5 releases.
   The job prints only the Run Command ID and status.
4. Sync the SPA to the `web` bucket (hashed assets cached 1 year, immutable;
   `index.html` no-cache; the release's `index.html` also stored beside its
   archive), then invalidate `/index.html` when the edge is CloudFront.
5. **Smoke test:** `GET /api/v1/health`, security headers present, login page
   loads.
6. **Rollback:** the workflow's `rollback` action switches the symlink to the
   previous release and puts back that release's `index.html`. Migrations are
   backward compatible for one release (expand/contract), so a code rollback is
   safe.

## 6. Backups and restore (INF-05, OPS-02)

- RDS automated backups (PITR within `backup_retention_days`) plus a **monthly
  manual snapshot** (an EventBridge schedule).
- A daily encrypted logical dump to the backups bucket, kept 7 days.
- A daily audit log export (LOG-02) to the backups bucket.
- **Restore drill** runbook: restore a snapshot to a temporary instance, run
  `audit:verify` and the reconciliation checks, record the duration and result
  in `docs/runbooks/restore-drill-log.md`, delete the temporary instance.
  Quarterly.

## 7. Runbooks (`docs/runbooks/`)

`aws-first-apply.md` (account checks, SCPs, bootstrap, Cloudflare zone and
token, transform rule, first apply, SES verification, GitHub environment and
variables), `deploy.md`, `rollback.md`, `restore.md`,
`restore-drill-log.md`, `key-rotation.md`, `server-access.md`,
`repo-settings.md` (branch protection, environments, required checks),
`stop-destroy.md` (stopping or destroying the stack to save credits) and
`local-development.md`, all listed in the runbooks `README.md`.

## 8. Acceptance criteria

- [ ] `terraform apply` from scratch builds the whole stack; `terraform test`, `checkov` and `tflint` pass (or have documented exceptions); no password is in the state except the origin secret.
- [ ] The site is reachable only through the edge over HTTPS; a direct request to the instance address times out (security group) and, from an allowed range, is rejected without the origin secret header.
- [ ] RDS is not publicly accessible; a TLS-less MySQL connection is refused.
- [ ] No SSH port open; Session Manager works; IMDSv1 is disabled, and the application user can't reach the metadata service.
- [ ] Security headers (and `X-Robots-Tag: noindex` in preview) are present on SPA and API responses (smoke test); SSL Labs grade A or better.
- [ ] A deploy via a signed tag goes green end-to-end; rollback to the previous release (code and page) works in < 5 min.
- [ ] No secrets in the repo, AMI, user data, public job logs or application logs (Gitleaks + a manual check of the rendered user data).
- [ ] Alarms fire in a test (e.g. a forced 5xx burst) and email arrives; budgets are configured.
- [ ] Restore drill performed once and logged.
- [ ] The runbooks in §7 exist and are linked from the index.

## 9. Provides

- A preview environment and pipeline, and modules a production root can reuse
- The evidence for INF, CRY, LOG and SDLC controls
