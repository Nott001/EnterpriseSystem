# ADR 036: Cloudflare as the preview edge, and the AWS account setup at first apply

- **Status:** Accepted (2026-12-03). The owner approved the plan on 2026-12-03.
- **Deviates from:** `13-aws-deployment.md` §1 and §4 (CloudFront), `03-security-compliance.md` INF-03, ADR 032 items 5, 13, 14 and 20
- **Temporary:** yes. The plan is to go back to CloudFront once AWS verifies the account.

## Context

The first apply (2026-12-02) found the following:

1. **The account is in an organization.** The project account 531146454420 is a member of an organization. Its management account (558037577686) belongs to the owner, who signs in with GitHub (AWS Builder ID).
   - The organization's service control policies blocked S3 everywhere: `AdvancedModeRegionRestrictionSecurityControlPolicy` denies every region that isn't on its list, and ap-southeast-1 was missing.
   - The owner changed four things:
     - moved the account to the Paid plan;
     - turned on "advanced features", which deletes AWS spend limits;
     - added `ap-southeast-1` to the policy's `RegionFloor` statement;
     - opened an AWS Support case for verification.
2. **CloudFront is refused until AWS verifies the account.** The error is `AccessDenied: Your account must be verified before you can add new CloudFront resources`. No policy or setting can lift this. The account was still unverified two days before the deadline (Friday 2026-12-04).
3. **The owner chose alerts over an automatic stop.** With the spend limit gone, the only guard against overspending is the budgets (US$1, 5 and 10 net). A budget action that stops EC2 and RDS was offered. The owner declined it because it could stop the app in the middle of a demo.

## Decision

The edge is a Terraform variable, `edge`. It takes `cloudfront` (Spec 13 as written) or `cloudflare`. The preview uses `cloudflare`, and production must use `cloudfront` (validation).

With `edge = "cloudflare"`, each CloudFront job is done like this:

| Job | With CloudFront | With Cloudflare |
|---|---|---|
| Viewer TLS, caching, DDoS | CloudFront with an ACM certificate | Cloudflare proxy on the Free plan: the app record is proxied (orange cloud), SSL mode "Full (strict)", Always Use HTTPS, minimum TLS 1.2 |
| INF-03: only the edge reaches the host | Port 443 from the CloudFront prefix list | Port 443 from Cloudflare's published IPv4 ranges (https://www.cloudflare.com/ips-v4, read 2026-12-03), one rule per range |
| Origin secret | CloudFront adds `X-Origin-Verify` | A Cloudflare request header transform rule sets the same header with the same value. nginx is unchanged. |
| Client IP (ADR 032 item 14) | `CloudFront-Viewer-Address` | `CF-Connecting-IP`, accepted only after the secret check. The other edge's header is ignored, because a client could forward it through. |
| SPA and product images | CloudFront reads the private `web` and `media/products/*` objects with Origin Access Control | nginx on the host reads the same objects through an S3 gateway endpoint (free). The bucket policy allows `s3:GetObject` on exactly those prefixes only from that endpoint (`aws:SourceVpce`), and Block Public Access stays on. Paths whose last segment has no dot get `index.html`, which replaces the CloudFront Function. |
| Security headers | Response headers policy | The host's `erp-headers.inc`, which already sends the same headers, plus `X-Robots-Tag` (ADR 032 item 20) |
| Origin certificate | Let's Encrypt for `origin.<domain>` | The same certificate, which now also names the app domain, because Cloudflare connects with the app's host name |
| Deploy | Uploads to the web bucket, then invalidates CloudFront | Uploads to the web bucket only. With no distribution, the invalidation is skipped. |

The S3 gateway endpoint is created in both modes, so S3 traffic from the host stays inside AWS. The ACM certificate and the origin secret parameter also stay in both modes, so switching back is one variable plus an apply.

## Consequences

- **Cloudflare sees the traffic.** Cloudflare terminates TLS, so it can read all traffic in the clear, as CloudFront would. That is acceptable for a synthetic-data preview (ADR 032 item 3), and it rules this mode out for production.
- **More firewall rules.** INF-03 is met with Cloudflare's address list instead of an AWS-managed prefix list. The list must be checked again when Cloudflare changes it. The security group holds 15 rules.
- **More load on the host.** nginx on the host serves the SPA and product images. Cloudflare caches the static assets, so the extra load is small.
- **Cloudflare settings that change pages must be off.** Email Obfuscation and Rocket Loader inject scripts that the CSP blocks. The runbook turns them off.
- **No hard cap on spending.** Spending is watched by alerts only, and with a low-balance card a real bill could suspend the account. The owner acts on the first US$1 alert.
- **Going back.** Once AWS verifies the account: set `edge = "cloudfront"`, apply, replace the proxied A record with the CNAME to CloudFront (DNS only), and delete the transform rule.
