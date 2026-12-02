# Spec 13 — AWS deployment: report

- **Branch:** `spec/13-aws-deployment`, from `main` at `84bd267` (Specs 04–07), with `main` at `41adf3c` (Spec 08) merged in on 2026-12-02 at the owner's request. Not pushed.
- **Plan:** `docs/superpowers/plans/2026-12-01-spec-13-aws-deployment.md`. Built sequentially, without subagents.
- **Decisions:** ADR 032 (items 18–24 for review) and ADR 033.
- **Date:** 2026-12-02
- **Scope:** build and validate only. **Nothing was applied to AWS, and no workflow has run on GitHub.**

## 1. Acceptance criteria

"Offline" means proven by a test on this machine. "Not verified" needs the live account or GitHub; steps are in `docs/runbooks/aws-first-apply.md` §10.

| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | `terraform apply` builds the stack; `checkov` and `tflint` pass | Offline for the checks; **apply not verified** | `terraform validate` and 8 of 8 mocked tests (5 of 5 deliberate faults were caught); tflint clean; checkov 321 passed, 0 failed, 85 skipped, with the reason in the code. |
| 2 | Reachable only through CloudFront; origin rejects without the header | Header offline; **time-out not verified** | Host test: 403 without or with a wrong secret and without the viewer address. Terraform test: only 443 from the CloudFront prefix list. |
| 3 | RDS private; TLS-less connection refused | Refusal offline; **RDS not verified** | Host test against MySQL 8.4 with TLS required; Terraform test for private access and `require_secure_transport`. |
| 4 | No SSH; Session Manager works; IMDSv1 off | Configuration offline; **live not verified** | Terraform tests (no port 22, IMDSv2 required); host test (no sshd; firewall rule parses). The firewall rule was not exercised against a real metadata service. |
| 5 | Headers on SPA and API; SSL Labs A | Offline; **SSL Labs not verified** | Host test: each of six headers exactly once on the API. `smoke.sh` passes against the local stack for both. Terraform test: CloudFront policy equals the local values. |
| 6 | Deploy by tag; rollback under 5 minutes | Scripts offline; **workflow not verified** | Host test: deploy, redeploy, failed migration, failed health check, unsafe release ID and parameter, rollback timed. |
| 7 | No secrets in repo, AMI, user data or logs | Offline; **rendered user data not verified** | Gitleaks clean on the branch; host test finds no secret in any log, in the config cache or in a readable temporary file. The origin secret is in Terraform state (ADR 032 item 18). |
| 8 | Alarms fire; e-mail arrives; budgets configured | **Not verified** | Terraform tests: at most ten alarms, filters, budgets. |
| 9 | Restore drill done and logged | **Not done** | The drill's audit command is proven by the host test; the log is empty. |
| 10 | Runbooks cover deploy, rollback, restore, keys, access | Done | `docs/runbooks/`. |

## 2. Controls

| Control | Status |
|---|---|
| INF-01, 02, 03 network, host, origin | Built; live checks open |
| INF-04 accounts | Roles built; root MFA and the admin user are owner steps |
| INF-05 backups | Dump, snapshot and retention built. 1-day RDS retention in the preview deviates (ADR 032 item 6) |
| INF-06 cost | Budgets and anomaly monitor built |
| CRY-01, 02, 04 | TLS everywhere, encrypted storage, Parameter Store; exception in ADR 032 item 18 |
| LOG-02, 04, 05, 06 | Audit export, query-free access log, alarms, 90-day logs, CloudTrail |
| SDLC-01, 02, 06 | CI jobs, signed tags, reviewer, OIDC; never run on GitHub yet |
| OPS-01, 02 | Runbooks; drill open |

## 3. Test and analysis output

- **Host test** (`make ci-host`): 91 checks, all passed. At 84 checks it also passed with production-only Composer packages. All passed again after Spec 08 was merged in, including its demo seeder and upload routes. In CI it first ran out of disk: the job's `terraform init` left over a gigabyte of providers in `infra/terraform`, and the test copied it into every release. Test releases now have the same contents as real ones. After Spec 09 was merged in, the host test runs only in CI.
- **PHP (after merging `main` with Specs 08 and 09):** 1467 tests passed (1077 before); Pint, PHPStan and Deptrac clean; OpenAPI 121 operations match; `composer audit` clean. Coverage 95.8 % (floor 80 %). The coverage report ran out of PHP's 256 MB after the merge, which would have failed CI, so `make ci-php` now gives Pest 1 GB, as PHPStan already had. The first run failed two rate limit tests, because the local `.env` has the e2e value 1000; they pass with the documented 120.
- **Semgrep:** 0 findings, after three real matches were removed by design. **Gitleaks:** clean. **ShellCheck:** clean, also on the workflow scripts.
- **Not run:** JavaScript gates and Playwright (no frontend change; `make e2e` would reset the shared `erp_dev`), the migration round trip (no migrations), the ZAP scan and the container versions of Terraform, tflint, checkov and ShellCheck (disk space; the same versions ran as binaries). Their first run is on GitHub.

## 4. Security review

Overall: no open Critical or High finding. Three findings were in code written for this spec; each got a failing test first.

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | High | Root ran `install -o erp` and `chown` inside folders the application owns. A compromised application could plant a link and become owner of a system folder at the next release. | **Fixed.** Test: "provisioning does not follow the application's links". |
| 2 | High | The application could write to `/var/log/erp`, where root appends and changes owners: the same escalation through a replaced log file. | **Fixed.** Test: "the application user cannot swap log files". |
| 3 | Medium | Release files with application secrets were world-readable for the duration of a release. | **Fixed.** Test: "no readable secret file during a release". |
| 4 | Medium | Release output and full Terraform plans would have been printed to public job logs, including the alert e-mail address. | **Fixed** (ADR 032 item 21). |
| 5 | Medium | The Cloudflare token on the host can change the whole zone. Whoever becomes root can redirect the domain. | Accepted (ADR 032 item 15). Cloudflare cannot scope it further. |
| 6 | Low | Anyone with write access can run code as the plan role in a pull request and read the state, with the origin secret. | Accepted for a single maintainer. |
| 7 | Low | The build job runs third-party packages, which end up in the release. | Accepted: lock files, audits, cooldown, no AWS access in that job. |
| 8 | Low | Queue and scheduler run the CLI without `disable_functions`. | Accepted (ADR 032 item 17): sandboxed units, no metadata access. |
| 9 | Low | No WAF. | Documented first upgrade. |

**Handled well:** separate identities for root, migrations and the application; the runtime role cannot read dumps, the audit archive or parameters; the deploy role can run one document on one instance; parameters are pattern-checked twice; the viewer address cannot be spoofed; secrets never reach command lines.

## 5. STRIDE: new surface

| Threat | Where | Mitigation |
|---|---|---|
| Spoofing | Origin, OIDC | Prefix list and origin secret; exact trust subjects; reviewer |
| Tampering | Artifacts, dumps, audit archive | SHA-256 check before unpacking; write-only, versioned backups; signed tags |
| Repudiation | Releases, sessions | Tag, job, Run Command and CloudTrail records |
| Information disclosure | Parameters, metadata, logs | Path-scoped roles, firewall owner rule, files 0400, no query strings, closed job logs |
| Denial of service | Login, host | Edge and application limits, body limits, alarms; a t3.micro stays easy to overload |
| Elevation of privilege | Application to root or AWS | Read-only code and config, findings 1 and 2 fixed, runtime role only |

## 6. Known limitations

1. Free plan limits are unconfirmed: RDS retention cap, SES, CloudFront and CloudTrail availability. The cost of US$35–40 a month is an estimate (ADR 033).
2. CloudFront forwards the viewer's `Host` header while the origin certificate is for `origin.<domain>`. nginx serves that certificate for both names, and CloudFront is expected to accept it. Check `/api/v1/health` first on the live stack.
3. systemd, SSM, certbot and IAM are stubbed in the host test.
4. Argon2id is not tuned; 64 MiB per hash is probably too much for 1 GB of memory.
5. No re-encryption or blind index rebuild command exists, so `APP_KEY` is never really retired.
6. Password, snapshot and rollback behaviour on real RDS is untested.
7. Spec 09 hands Spec 13 the retention of expired `pos_authorizations` and of the readings. Not built here: it needs a retention decision from the owner, and a purge job in the application.

## 7. Incident while building

The first host test run was started with 1.4 GB of free disk and filled it, which stalled Docker and stopped the development containers. Cause: too little free space, and a swap file the script wrote inside the container. The owner freed space and restarted Docker; all 78 tables of `erp_dev` and `erp_test` passed `CHECK TABLE`. The test now refuses to start under 8 GB and stops itself under 5 GB.

## 8. Owner actions

1. Decide about your e-mail address in the public history **before** making the repository public.
2. Follow `docs/runbooks/aws-first-apply.md`.
3. Review ADR 032 items 18–24.

## 9. What later specs need

- **Upload routes:** add them to `infra/provision/nginx/erp.conf.tmpl`; the host test compares.
- **Seeders:** idempotent, and without development packages, because every release runs them.
- **Migrations:** backward compatible for one release.
- **Spec 14:** a production root in a suitable paid account, 7-day retention, Object Lock, WAF decision, offline copy of the keys, no `noindex`.
