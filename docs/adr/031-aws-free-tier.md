# ADR 031 — AWS Free plan terms

- **Status:** Accepted (2026-12-01). Re-check the terms on the day of the first apply.

## Terms (read 2026-12-01)

- The plan ends after six months or when the credits are used, whichever is first. The account then closes; content is kept 90 days and can be recovered by upgrading, then it is deleted. ([Free tier plans](https://docs.aws.amazon.com/awsaccountbilling/latest/aboutv2/free-tier-plans.html))
- Credits: US$100 at sign-up and up to US$100 more.
- AWS says Free plan accounts are for evaluation and should not process sensitive data. ([Terms](https://aws.amazon.com/free/terms/)) This makes the preview-only decision in ADR 030 mandatory.
- Joining AWS Organizations upgrades the account to the Paid plan automatically. An organization instance of IAM Identity Center needs Organizations, so the preview uses an IAM admin user with MFA and temporary credentials (allowed by Spec 13).
- RDS: db.t3.micro and db.t4g.micro with MySQL are available. ([RDS](https://aws.amazon.com/rds/free/))

## Not confirmed in the pages read

Backup retention limit, EC2 instance list, and availability of SES, CloudFront, CloudTrail and GuardDuty. The first apply will show. GuardDuty stays off.

## Cost

There is no 750-hour allowance: everything draws on credits. A rough estimate from memory, not from a quote, is US$35–40 a month (EC2 ≈ 10, RDS with storage ≈ 21, EBS ≈ 2, public IPv4 ≈ 4). US$100 would last under three months and US$200 about five. The runbook includes stopping and destroying the stack. Budgets alert on net cost (US$1, 5, 10) and on gross credit burn (US$25, 50, 90).
