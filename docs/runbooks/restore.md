# Restore

| Source | Holds | Loses |
|---|---|---|
| RDS point in time | Last day (preview), 7 days (production) | Up to 5 minutes |
| Monthly RDS snapshot | Until deleted | Up to a month |
| Daily dump, `s3://<backups>/dumps/` | 7 days | Up to a day, plus sessions and cache |

Encrypted fields need the `APP_KEY` of that time and the `BLIND_INDEX_KEY`. Both live only in Parameter Store: if the account is lost, encrypted data is lost with it. Production must keep an offline copy; the preview does not.

## Drill (quarterly, INF-05)

A temporary instance costs credits. Delete it on the same day. Start a timer.

1. Restore to a temporary instance:

```bash
aws rds restore-db-instance-to-point-in-time --region ap-southeast-1 --source-db-instance-identifier erp-preview --target-db-instance-identifier erp-preview-drill --use-latest-restorable-time --db-instance-class db.t4g.micro --no-publicly-accessible --db-subnet-group-name erp-preview --vpc-security-group-ids <database security group> --db-parameter-group-name erp-preview-mysql84
```

2. On the host, verify the audit chain of the copy. The cached configuration is bypassed for this one process:

```bash
sudo runuser -u erp -- bash -c 'set -a; . /srv/app/shared/.env; DB_HOST=<drill endpoint>; APP_CONFIG_CACHE=/nonexistent/config.php; set +a; php /srv/app/current/backend/artisan audit:verify'
```

3. Compare row counts of `iam_users`, `hr_employees` and `aud_logs` with the live database (reconciliation checks of later specs join here).
4. Load the newest dump into an empty schema on the drill instance and compare the same counts.
5. Write the result in [restore-drill-log.md](restore-drill-log.md).
6. Delete the temporary instance, after checking that the name ends in `-drill`:

```bash
aws rds delete-db-instance --region ap-southeast-1 --db-instance-identifier erp-preview-drill --skip-final-snapshot --delete-automated-backups
```

## Real restore

1. Stop writes: on the host, `sudo systemctl stop nginx erp-queue erp-scheduler.timer`.
2. Restore to a new instance as in the drill, with another name, and verify it (steps 2 and 3).
3. Rename: give the broken instance another identifier, then give the new one `erp-preview`. Keep the broken one until the cause is known.
4. The new instance has the old passwords of that time. Raise `secrets_version`, apply, deploy, and start the services.
5. Record the incident and the lost time span.
