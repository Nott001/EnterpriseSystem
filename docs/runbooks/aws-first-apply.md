# First apply on AWS (owner)

Builds the disposable preview (ADR 032). Synthetic data only. Commands run on the owner's machine with Terraform 1.11 or later and the AWS CLI v2. Read [ADR 033](../adr/033-aws-free-tier.md) again on the day: the Free plan terms change.

## 1. Account (INF-04)

1. Create the account on the Free plan. Give the root user MFA and no access keys. Use root only for account tasks.
2. Turn on IAM access to billing. Create an IAM admin user with MFA. Do not join AWS Organizations and do not turn on an organization instance of IAM Identity Center: both upgrade the account to the Paid plan.
3. Use short-lived credentials on your machine: `aws configure` is for long-lived keys, so prefer `aws login` or CloudShell, and end the session when done.

## 2. GitHub

1. Before making the repository public, decide what to do about your e-mail address, which is the author of the existing commits. Public history cannot be taken back.
2. Make the repository public and apply [repo-settings.md](repo-settings.md). Add `Infrastructure` and `ZAP baseline` to the required checks.
3. Under Actions, General, require approval for all outside contributors' workflow runs.
4. Create the environment `preview`: you as required reviewer, allow only tags that match `v*`.
5. Add a tag rule for `v*` so that only you can create, move or delete those tags.
6. Add your signing key to GitHub (Settings, SSH and GPG keys, Signing key), or the release gate rejects your tags.

## 3. DNS

1. In Cloudflare, add the domain. At Porkbun, replace the nameservers with Cloudflare's and wait until the zone is active.
2. Create an API token with **Zone, DNS, Edit** on this one zone. It can change every record of the zone, so keep it only in Parameter Store.

## 4. State bucket

```bash
terraform -chdir=infra/terraform/bootstrap init
```

```bash
terraform -chdir=infra/terraform/bootstrap apply
```

The bootstrap state stays on your machine and is ignored by Git. It holds no secrets. Losing it is harmless: the bucket can be imported.

## 5. Stack

Create `infra/terraform/envs/preview/terraform.tfvars` (ignored by Git):

```hcl
app_domain  = "erp.example.com"
mail_domain = "example.com"
alert_email = "you@example.com"
github_repo = "owner/name"
```

```bash
terraform -chdir=infra/terraform/envs/preview init -backend-config="bucket=erp-lite-tfstate-$(aws sts get-caller-identity --query Account --output text)"
```

CloudFront needs a validated certificate, so create that first:

```bash
terraform -chdir=infra/terraform/envs/preview apply -target=module.cdn.aws_acm_certificate.app
```

Add its validation CNAME in Cloudflare as **DNS only**. The value is in the AWS console (Certificate Manager, us-east-1). Then run the full apply:

```bash
terraform -chdir=infra/terraform/envs/preview apply
```

If it stops midway, run it again with `secrets_version` raised by one. Passwords are never stored in state, so after a partial apply the database and Parameter Store could otherwise hold different ones. If the Free plan refuses a service, stop and record it in ADR 033. A refused anomaly monitor can be turned off with `anomaly_monitor = false`.

Add the rest of the `cloudflare_records` output in Cloudflare as **DNS only**. If the zone already has a CAA record for the root name, add Amazon and Let's Encrypt to it.

## 6. Values Terraform does not know

The commands prompt, so the token stays out of the shell history:

```bash
read -rsp "Cloudflare token: " V && aws ssm put-parameter --region ap-southeast-1 --type SecureString --name /app/preview/host/CLOUDFLARE_DNS_TOKEN --value "file://"<(printf %s "$V"); unset V
```

```bash
read -rp "Cloudflare zone ID: " V && aws ssm put-parameter --region ap-southeast-1 --type String --name /app/preview/host/CLOUDFLARE_ZONE_ID --value "$V"; unset V
```

## 7. Mail and alarms

1. Confirm the SNS subscription in your mailbox. Without it no alarm reaches you.
2. SES stays in the sandbox: verify each address that should receive mail.

## 8. GitHub variables

Copy each entry of the `github_variables` output into **repository variables** (Settings, Secrets and variables, Actions, Variables). None of them is secret.

## 9. First release

1. Follow [deploy.md](deploy.md).
2. Create the first Super Admin in a Session Manager session ([server-access.md](server-access.md)).
3. Tune Argon2id ([argon2id-tuning.md](argon2id-tuning.md)).

## 10. Live checks

Record each result in `docs/reports/spec-13-aws-deployment.md`. They cannot be checked without AWS.

| Check | How |
|---|---|
| Origin is closed | `curl -m 10 https://<instance IP>` from your machine times out |
| No SSH, IMDSv2 only | The instance's security group has only 443 from the CloudFront prefix list; on the host, `curl -m 5 http://169.254.169.254/latest/meta-data/` answers 401 as root and is refused for `erp` |
| RDS is private | `nc -zw5 <RDS endpoint> 3306` from your machine fails; on the host a connection with `--skip-ssl` is refused |
| TLS grade | SSL Labs on the application domain: A or better |
| Alarms arrive | `aws cloudwatch set-alarm-state --alarm-name erp-preview-http-5xx --state-value ALARM --state-reason test`, then a real burst |
| Budgets | The budgets are listed in Billing and their e-mail address is right |
| User data | The rendered user data of the instance has no secrets |
| Rollback | [rollback.md](rollback.md), timed, under 5 minutes |
| Restore | [restore.md](restore.md), logged |
