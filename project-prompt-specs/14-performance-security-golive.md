# 14 — Performance, Security Testing & Go-Live

| | |
|---|---|
| **Kind** | Build (hardening + verification) |
| **Requires** | All previous specs |
| **Controls** | All. This spec produces the final evidence |

## 1. Goal

Make the whole system **fast on a t3.micro**, **prove** its security and
compliance controls with tests and scans, build the **production environment**,
and pass a go-live checklist. No new features. Fix what the testing finds.

**Production environment.** Spec 13 built a disposable preview. Before real
data, create a separate production root from the same Terraform modules
(`infra/terraform/envs/prod`) in a suitable **paid** AWS account (AWS says
Free plan accounts must not process sensitive data), with `env = "prod"`,
`edge = "cloudfront"`, `disposable = false` (deletion protection, final
snapshot and Object Lock on), RDS backup retention of at least 7 days, the
`noindex` header removed, SES out of the sandbox, a `production` GitHub
environment with its own reviewers and parameters under `/app/prod/`.

## 2. Performance targets (production, t3.micro + db.t4g.micro)

| Metric | Target |
|---|---|
| POS tile tap → totals updated (client) | < 100 ms |
| `POST /pos/sales` | p95 < 500 ms at 20 concurrent cashiers |
| Typical list endpoint (25 rows) | p95 < 300 ms |
| Report over 1 year (projection-backed) | < 2 s |
| Payroll compute, 200 employees | < 10 s (queued if > 50 entries, with a progress indicator) |
| SPA initial load (cold, 4G) | LCP < 2.5 s; initial JS ≤ 150 KB gz; per-page chunks ≤ 50 KB gz |
| PHP-FPM memory | < 600 MB total under load; no swap thrash |

## 3. Optimization checklist (verify each, record before/after numbers)

**Backend**
- OPcache with `validate_timestamps=0`; no preload (it needs a full restart per
  release and conflicts with php-fpm reload on the symlink switch).
- `config:cache`, `route:cache`, `event:cache`, `view:cache`; Composer
  classmap-authoritative.
- `Model::preventLazyLoading()` in non-production, so N+1 queries fail tests;
  check query counts per endpoint (assert ≤ N in feature tests for list
  endpoints).
- Indexes: every filter/sort column used by list endpoints has a supporting
  composite index. Check the slow log (`long_query_time=0.5`) and EXPLAIN every
  report query. Never use `SELECT *` in read models.
- Pagination: default 25, max 100. Large exports go through the queue and
  stream with lazy collections/cursors.
- Caching:
  - published POS layouts cached by version (immutable) plus ETag/304;
  - settings per request;
  - permissions per session;
  - dashboard widgets 60 s.

  Use APCu or the file cache on the single instance; **no cache for
  user-specific sensitive data beyond the request** unless encrypted.
- Queue: database driver, 1 worker (`--max-jobs=500 --max-time=3600`) under
  systemd; heavy work (exports, payroll compute for big runs, projections
  rebuild) goes through the queue.
- HTTP: gzip/brotli at the edge; JSON responses without pretty-print; avoid
  over-fetching (Resources return only the needed fields).

**Frontend**
- Route-level code splitting; prefetch the POS page chunk after cashier login.
- Images: WebP thumbnails (160/480), `loading="lazy"`, explicit width/height;
  product tiles use 160 px.
- Hashed asset names with `Cache-Control: public, max-age=31536000, immutable`;
  `index.html` `no-cache`.
- No layout thrash in the POS cart (batched DOM updates via
  `requestAnimationFrame`); virtualize lists > 200 rows.
- Bundle analysis report committed per release; CI fails if budgets are
  exceeded.

**Database**
- InnoDB buffer pool sized for db.t4g.micro (parameter group); utf8mb4;
  `sql_mode` strict; `time_zone='+00:00'`.
- Only the archive/retention jobs delete in bulk, and they do so in batches.

## 4. Load testing

- **k6** scripts in `/tests/load`:
  - (a) 20 virtual cashiers doing a realistic POS loop (layout load, 5 quotes,
    1 sale per 30 s, 1 receipt);
  - (b) 5 back-office users browsing lists and reports;
  - (c) a payroll compute of 200 employees during (a).
- Run against **the preview environment with synthetic data** on
  production-sized instances (or production before go-live with synthetic data
  that is deleted afterwards). Record the
  results in `docs/performance/load-test-YYYYMMDD.md`.

## 5. Security testing (evidence for 03)

| Activity | Tool / method | Pass criteria |
|---|---|---|
| Authorization matrix | Existing data-driven test over **every** endpoint × role | 100% of endpoints covered; matches spec matrices |
| BOLA/BOPLA sweep | Feature tests: for each object type, access another user's/terminal's/employee's object; send extra fields | All denied/ignored |
| DAST | **OWASP ZAP** full scan (authenticated, with a ZAP context per role; configuration in `infra/zap`) against the preview | No High; Mediums triaged with tickets/ADRs |
| SAST | Semgrep (OWASP + PHP + JS rulesets), Larastan max level | No High; no `innerHTML`/raw SQL findings |
| Dependencies | `composer audit`, `npm audit`, Dependabot | No known High/Critical |
| Secrets | Gitleaks full history | None (rotate and record an incident if found) |
| Headers / TLS | securityheaders check, SSL Labs | A / A+ |
| Infra | checkov/tfsec, AWS Trusted Advisor (free checks), IAM Access Analyzer | No High without an exception |
| Business logic | Abuse cases: negative/huge qty, price tampering, replayed idempotency keys, discount stacking, refund > sold, approving or releasing a pay run you prepared, editing your own pay entry, writes while "viewing as", timing attacks on login | All blocked, with tests |
| Manual review | **OWASP ASVS 5.0 L2** checklist (`docs/security/asvs-checklist.md`) | Every applicable item Pass or documented exception |
| Privacy | DSAR export, erasure, retention dry-run on production-like data | Spec 12 criteria hold |

### 5.1 Independent penetration test (required before go-live)

The system holds employee government IDs and salaries, so a self-assessment is
not enough. **Before any real personal data is loaded**, an independent tester
must test it.

- **Who:** a third party not involved in building the system: a security firm
  or a qualified freelance tester (look for credentials such as OSCP, OSWE,
  CREST or GPEN). Sign a contract, an NDA and **written authorization** that
  states scope, dates, source IPs and emergency contacts.
- **Scope:**
  - the web app and `/api/v1` (authenticated as **every role**),
  - business logic (POS pricing, voids/refunds, payroll segregation of duties,
    exports),
  - session and MFA,
  - file uploads,
  - the AWS edge (CloudFront, origin lock-down, S3 bucket exposure) of the
    production environment.

  Use OWASP WSTG / ASVS L2 as the method. Grey-box: give the tester the
  OpenAPI spec, test accounts and the architecture overview.
- **Rules of engagement:**
  - Test **the preview (or production before go-live) with synthetic data only**;
    no real personal data in scope (DATA-03, SDLC-05).
  - **No denial-of-service** or volume flooding.
  - Third-party services (payment/e-wallet providers, SES) are out of scope
    unless that provider has given written permission.
  - Follow the AWS penetration testing policy (customer testing of your own
    EC2, RDS, CloudFront and similar resources is allowed without prior
    approval; DoS and simulated attacks such as flooding are not).
- **Exit criteria:**
  - **No open Critical or High findings.**
  - Mediums are fixed or have an accepted-risk record (owner, reason,
    review date).
  - A **retest** confirms the fixes.
  - The report and retest letter are stored in `docs/security/pentest/`
    (restricted) and linked from `controls-matrix.md`.
- **Repeat** annually and after major changes (new module, authentication
  changes, a move to multi-tenant), per ISO A.8.29 / SOC 2 CC4.1.
- **AI-assisted testing is allowed as internal preparation:**
  - Claude or other tools may run ZAP, write abuse-case tests, review code and
    triage findings against systems you own and are authorized to test.
  - It **does not replace** the independent test, because it isn't
    independent of the people and tools that built the system.

If any PCI scope is ever introduced (PCI-04), also add quarterly external
**ASV scans**.

## 6. Go-live checklist

- [ ] All specs' acceptance criteria are ✅ in `docs/specs-progress.md`.
- [ ] `controls-matrix.md` is complete: every 03 control → evidence.
- [ ] Load test targets met (§2) and recorded.
- [ ] ZAP/Semgrep/dependency/secret scans clean (or with documented exceptions).
- [ ] **Independent penetration test done (§5.1):** no open Critical/High; Mediums fixed or risk-accepted; retest letter on file.
- [ ] Production rule set chosen and **confirmed by an accountant** (`LEGACY_2019` vs `PH_2025`); discount types and tax mode confirmed; receipt legal text confirmed (BIR).
- [ ] Production environment built from the production root (CloudFront edge, not disposable, backups ≥ 7 days, SES out of the sandbox, `noindex` removed).
- [ ] DPO designated (named in the Privacy settings; an Administrator account handles privacy work); privacy notice reviewed and published; retention schedule and DSAR due period approved; NPC registration assessed (DATA-08).
- [ ] Super Admin accounts created via CLI (2 people), MFA enrolled, break-glass procedure documented; at least two Accounting users for payroll segregation of duties; no test or demo accounts or data in production (`DemoSeeder` never runs there).
- [ ] Backups verified with a successful restore drill; alarms and budgets tested.
- [ ] Runbooks reviewed; on-call contact list; incident response tabletop exercise done once.
- [ ] Access review #1 completed and signed off in the app (AC-07).
- [ ] Release tagged; CHANGELOG updated; rollback rehearsed.

## 7. Handover documentation

- `docs/README.md`: architecture overview (diagram), module map, how to run
  locally, how to add a new module or POS profile or rule set, coding standards
  summary.
- `docs/operations.md`: deploy, monitor, back up, restore, rotate keys, the
  difference between preview and production, switching the edge, scale up
  (move to t3.small / Multi-AZ RDS / WAF: the upgrade path).
- `docs/user-guides/`: one short guide per role (Super Admin, Administrator,
  HR, Accounting, Cashier, Employee), with screenshots. The Administrator guide
  covers POS administration, supervisor authorizations, "view as" and the
  Privacy Center; the Accounting guide covers the two-person payroll flow.

## 8. Acceptance criteria

- [ ] Every item in §2 meets its target, or has an ADR with a plan.
- [ ] Every row in §5 meets its pass criteria with linked evidence.
- [ ] The independent penetration test and retest meet §5.1 exit criteria.
- [ ] The §6 checklist is fully ticked.
