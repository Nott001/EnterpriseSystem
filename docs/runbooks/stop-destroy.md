# Stop or destroy the preview

Everything draws on the credits (ADR 033) and then on the card, and there is no spend limit after "advanced features" (ADR 036). Stop what you do not use, and act on the first US$1 budget alert.

## Stop for some days

```bash
aws ec2 stop-instances --region ap-southeast-1 --instance-ids <INSTANCE_ID>
```

```bash
aws rds stop-db-instance --region ap-southeast-1 --db-instance-identifier erp-preview
```

AWS starts a stopped database again after seven days. Volumes, storage and the public IPv4 address still cost credits. The EC2 status alarm fires while the instance is stopped. After a start, wait 15 minutes and run the smoke test:

```bash
infra/deploy/smoke.sh https://<APP_DOMAIN>
```

## Destroy

This deletes the database, all buckets and all dumps. It cannot be undone. The preview holds only synthetic data, so nothing needs to be kept.

1. Check that the plan names only `erp-preview` resources: `terraform -chdir=infra/terraform/envs/preview plan -destroy`.
2. Run `terraform -chdir=infra/terraform/envs/preview destroy`.
3. Delete what Terraform does not own: the two `CLOUDFLARE_*` parameters, manual and monthly RDS snapshots, the Cloudflare records and the Cloudflare API token. Delete the state bucket last, and only if the stack will not come back.
4. Remove the GitHub repository variables.

Destroy before the credits run out. On the Free plan, AWS closes the account when the six months or the credits end. On the Paid plan (ADR 036), it does not: whatever is left running is charged to the card until it is destroyed.
