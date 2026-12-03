# Access to the server

There is no SSH and no open port (INF-02). Access is Session Manager with the IAM admin user and MFA; CloudTrail records each session start.

```bash
aws ssm start-session --region ap-southeast-1 --target <INSTANCE_ID>
```

| Identity | Can | Cannot |
|---|---|---|
| root | Read all parameters, deploy, dump | |
| `erp` (web, queue, scheduler) | The runtime role: own objects and mail | Reach instance metadata, read deploy or host parameters, write its own code |
| `erp-deploy` | Run migrations during a release | Anything outside a release |

Run an artisan command as the application:

```bash
sudo runuser -u erp -- env AWS_SHARED_CREDENTIALS_FILE=/run/erp/aws-credentials php /srv/app/current/backend/artisan about
```

First Super Admin (it prints a one-time password once, so keep the session private):

```bash
sudo runuser -u erp -- php /srv/app/current/backend/artisan iam:create-super-admin
```

Demo data on the preview (ADRs 038 and 039; staging only, safe to repeat). It takes a few minutes; the queue worker then fills the reports. Demo accounts get random passwords: open one in Users and choose "Reset with a one-time password" to sign in as it (ADR 041). A reset link does not work there: the demo addresses are `@example.com`.

```bash
sudo runuser -u erp -- env AWS_SHARED_CREDENTIALS_FILE=/run/erp/aws-credentials php /srv/app/current/backend/artisan db:seed --class=DemoSeeder --force
```

Logs: `/var/log/erp/laravel.log`, `/var/log/erp/jobs.log`, `/var/log/nginx/`, `journalctl -u erp-queue -u erp-scheduler`.

When someone with access leaves: delete their IAM user and GitHub access, rotate the secrets ([key-rotation.md](key-rotation.md)), and disable their application account (OPS-03, employee archive).
