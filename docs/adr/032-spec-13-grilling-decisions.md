# ADR 032 — Spec 13 grilling decisions

- **Status:** Accepted (2026-12-01). Items 1–7 are the owner's answers; items 8–17 were accepted with the plan. Items 18–24 were recorded during the build, for the owner's review. Commits before the renumbering call this ADR 030 and the next one ADR 031.
- **Deviates from:** `13-aws-deployment.md` §2, §4, §5 where stated

## Owner's decisions

1. **Scope.** This session builds and validates offline. Nothing is applied to AWS.
2. **Account.** A new AWS account on the credit-based Free plan (see ADR 033).
3. **What is deployed.** A disposable preview of the completed specs with synthetic data only. It is not production. Real data is forbidden.
4. **Repository.** The owner makes it public, which enables a required reviewer and branch protection.
5. **DNS.** The domain is registered at Porkbun; Cloudflare hosts all DNS. Records are "DNS only" (not proxied).
6. **Backups.** RDS retention is a variable: 1 day on the Free plan, 7 after an upgrade. A daily logical dump goes to the encrypted backups bucket and is kept 7 days. Deviates from INF-05 for the preview only.
7. **Email.** SES in the sandbox with DKIM, SPF and DMARC. Admin-initiated reset is the fallback.

## Proposed technical decisions

8. **Names.** Environment `preview`, resources tagged `env=preview`, parameters under `/app/preview/`, schema `erp_preview`, `APP_ENV=staging`, `APP_DEBUG=false`. The Terraform modules take the environment as input, so production is a separate root and account later.
9. **Disposable.** Deletion protection, final snapshot and Object Lock are variables, off in preview, and required on when `env = prod` (Terraform validation).
10. **Versions.** PHP 8.4 (ADR 006) and MySQL 8.4 (ADR 005) replace the spec's 8.3 and 8.0.
11. **Two AWS identities on the instance.** The spec gives the instance one role, so compromised application code could read the migrator and master passwords. Instead, root uses the instance role; the application user is blocked from the metadata service by a firewall owner rule and receives short-lived credentials of a separate runtime role (S3 prefixes and SES send only), refreshed by a timer. Queue workers restart before the credentials expire.
12. **Secrets in deploys.** The application env file never contains migrator or master credentials. Migration and grants get them in the process environment only, before `config:cache`. Passwords are created with Terraform ephemeral values and write-only arguments (Terraform 1.11 or later), so they are not in state.
13. **SPA fallback.** A CloudFront Function rewrites client routes on the default behaviour. Distribution-wide custom error responses would turn API 403 and 404 answers into the HTML page.
14. **Client IP.** nginx takes it from `CloudFront-Viewer-Address`, accepted only after the origin secret check. `X-Forwarded-For` is ignored.
15. **Origin certificate.** Let's Encrypt by DNS-01. A small hook script calls the Cloudflare API with a token limited to DNS edit on the one zone. A failed renewal raises an alarm. The host must treat this token as sensitive: Cloudflare cannot scope it to one record.
16. **Deploy trust.** The trigger is a `v*` tag on `main`. The AWS trust policy accepts only the `preview` GitHub environment, which has the owner as reviewer and allows only `v*` tags. The spec's `refs/heads/main` subject would reject tag-triggered runs. Terraform plans use a separate read-only role that cannot read secret parameters; fork pull requests get no AWS access.
17. **`disable_functions`, `open_basedir`.** They apply to the php-fpm pool only; command-line artisan needs process functions. OPcache preload is left off, because it needs a full restart per release and conflicts with reload on symlink switch.

## Recorded during the build (for the owner's review)

18. **Amends item 12.** The CloudFront origin secret is the exception: the provider has no write-only field for an origin header, so it is in the Terraform state and the plan role can read it. The state bucket is private, encrypted and TLS-only, and the origin also admits only CloudFront addresses.
19. **Password rotation.** A release gives `app_rw` a second password with `RETAIN CURRENT PASSWORD`, so the live release and one rollback keep working. The owner discards the old one afterwards (key-rotation runbook).
20. **`X-Robots-Tag: noindex`.** Outside the spec. CloudFront adds it, because a synthetic-data preview should not be in search results. Production removes it.
21. **Public logs.** Job logs of a public repository are public. The release job prints only the Run Command ID and status, and the plan job prints only resource addresses and counts.
22. **Rollback of the page.** A release stores its `index.html` beside its archive, and old assets stay in the web bucket, so a rollback can put back the matching page. The deploy role may read only those pages.
23. **Object ACLs.** Laravel's S3 driver sends `ACL: private`, so the media, exports and backups buckets use `BucketOwnerPreferred` and the runtime role has `s3:PutObjectAcl`. Public access stays blocked at the bucket.
24. **Host address.** The instance has only its Elastic IP; automatic public addresses are off. nginx answers an unknown host name from its own default server.

## Consequences

- Running `terraform apply`, the live acceptance criteria and the restore drill stay unverified until the owner applies.
- Spec 14 must build a production root in a suitable paid account before real data.
