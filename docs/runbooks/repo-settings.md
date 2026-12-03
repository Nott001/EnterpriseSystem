# Repository settings (GitHub)

Apply these once the GitHub remote exists (owner action; Claude never changes them).

## Branch protection on `main` (ADR 015)

- Require a pull request before merging; **0 required approvals** (single developer; the owner's explicit approval in the working session is the compensating control, and review notes are posted in the PR).
- Require status checks to pass and be up to date: `PHP`, `JavaScript`, `End-to-end`, `Security`, `OpenAPI`, `Migrations`, `Infrastructure`, `ZAP baseline` (job names in `.github/workflows/ci.yml`).
- Block direct pushes and force pushes; require linear history.
- Releases use signed tags.

## Actions

- Workflow permissions: read-only `GITHUB_TOKEN` by default (the workflow also sets `permissions: contents: read`).
- Allow only actions pinned to a full commit SHA (the workflow pins `actions/checkout` and `actions/upload-artifact`).
- AWS access is through OIDC ([aws-first-apply.md](aws-first-apply.md)); no long-lived cloud keys as secrets. The `preview` environment has the owner as reviewer and accepts only `v*` tags.

## Dependency updates

- Dependabot (`.github/dependabot.yml`) opens weekly PRs for Composer, npm, GitHub Actions, the php-fpm Dockerfile and docker-compose images, with a 7-day cooldown. Each must pass CI like any change.
- Docker images (compose, Dockerfile) and tool images (`SPECTRAL`, `SEMGREP`, `GITLEAKS`, `TFIMAGE`, `TFLINT`, `CHECKOV`, `SHCHECK`, `ZAP` in the Makefile) are pinned by `tag@sha256:digest`. When updating by hand, resolve the digest with `docker buildx imagetools inspect <image>:<tag>`.

## Secret scanning

- Enable GitHub secret scanning and push protection.
- Locally, `make hooks` installs the Gitleaks pre-commit hook; CI runs Gitleaks over the full history.
