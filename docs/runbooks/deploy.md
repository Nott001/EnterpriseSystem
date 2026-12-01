# Deploy

A release starts from a **signed annotated tag** `v*` on `main` whose CI run is green. The workflow builds without AWS access, waits for your approval of the `preview` environment, releases through SSM Run Command, publishes the page and runs the smoke test (`infra/deploy/smoke.sh`).

```bash
git switch main && git pull --ff-only && git tag -s v0.1.0 -m v0.1.0 && git push origin v0.1.0
```

Check in the approval prompt that the tag and commit are the ones you made. Tags are never reused: a release ID must mean one build.

## What the host does

`infra/deploy/deploy.sh`: provision (idempotent), render the env file, set database users, migrate, grant, seed, cache, health check on port 8081, switch the symlink, reload php-fpm, restart the queue, live check. A failure before the switch leaves the live release alone. A failed live check switches back by itself. The host keeps five releases.

## Rules

- **Migrations:** expand first, contract one release later (01b §9). A rollback does not undo migrations.
- **Seeders:** `db:seed` runs on every release with `APP_ENV=staging`, so every seeder must be safe to repeat. Demo data of later specs is welcome in the preview, never in production.
- **Uploads:** a new upload route needs its body size in `infra/provision/nginx/erp.conf.tmpl`. The host test compares it with the local template.

## When it fails

1. Read the output of the Run Command in Systems Manager (the job shows its ID; the output itself stays in AWS because job logs are public). More is in CloudWatch (`/app/preview/laravel`, `/app/preview/nginx/error`) or on the host ([server-access.md](server-access.md)).
2. Fix on a branch, merge, tag the next version.
3. If the smoke test failed after the switch, the new release is live: decide on [rollback.md](rollback.md).
