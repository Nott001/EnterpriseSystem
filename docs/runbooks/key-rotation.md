# Key rotation

| Secret | Rotate | How |
|---|---|---|
| Database passwords (master, migrator, app, readonly) | Yearly, and after any suspicion or staff change | A |
| `APP_KEY` | Yearly | B |
| `BLIND_INDEX_KEY` | Only after a leak | C |
| `ORIGIN_VERIFY_SECRET` | Yearly, and after a leak of the Terraform state | D |
| Cloudflare token | Yearly | E |
| AWS and GitHub | Nothing to rotate: OIDC and roles issue short-lived credentials | |

## A. Database passwords

1. Raise `secrets_version` by one and apply. Parameter Store and the RDS master password change.
2. Deploy at once. Until then the daily dump fails, because it reads the new password. The release sets the other users. `app_rw` keeps the old password too (`RETAIN CURRENT PASSWORD`), so running requests and one rollback keep working.
3. When you no longer need that rollback, discard the old one. On the host, as root, connect as `erp_admin` and run:

```sql
ALTER USER 'app_rw'@'%' DISCARD OLD PASSWORD;
```

After a leak, do step 3 right after the deploy.

## B. `APP_KEY`

1. Read the present value, and add it as `/app/preview/app/APP_PREVIOUS_KEYS` (SecureString; comma-separated if there are several).
2. Put a new key (`base64:` and 32 random bytes) in `/app/preview/app/APP_KEY`. Terraform ignores later changes, because it only writes when its version number changes.
3. Deploy. Old values stay readable through the previous keys; users sign in again. Keep the old key: encrypted employee fields and old backups still need it. Removing it needs a re-encryption command, which does not exist yet.

## C. `BLIND_INDEX_KEY`

Changing it breaks the exact search and the uniqueness of SSS and TIN until every index is rebuilt. No command rebuilds them yet. In the preview, rebuild the database with synthetic data instead.

## D. `ORIGIN_VERIFY_SECRET`

It is in the Terraform state (ADR 030 item 12 amendment). The site answers 403 between steps 1 and 2, so plan some minutes of downtime.

1. Apply with `-replace=module.cdn.random_password.origin_verify`.
2. Deploy the next tag, which renders nginx with the new value.

## E. Cloudflare token

Create the new token, overwrite `/app/preview/host/CLOUDFLARE_DNS_TOKEN` (the command of [aws-first-apply.md](aws-first-apply.md) step 6 with `--overwrite`), delete the old token in Cloudflare, then on the host run `sudo certbot renew --dry-run`.
