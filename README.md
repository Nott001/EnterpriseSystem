# OmniProduct (POS, HR, Payroll)

Single-tenant web app: point of sale, HR and Philippine payroll. Laravel 13 API + vanilla-JS SPA, MySQL 8.4, deployed to AWS.

- Specs (technical source of truth): `project-prompt-specs/` — start with `00-MASTER-PROMPT.md`
- Design system (visual source of truth): `design-system/pos-design-system.html`
- Decisions: `docs/adr/`
- Working rules for the coding agent: `CLAUDE.md`

## Quick start

Requirements: Docker with Compose v2, GNU Make, OpenSSL.

```bash
make setup     # dev certificates + .env with generated secrets
make up        # nginx, php-fpm, MySQL 8.4, Mailpit, MinIO
make install   # composer install + npm ci (inside the containers)
make fresh     # migrate erp_dev, apply DB grants, seed, create the MinIO bucket
make build     # build the SPA into frontend/dist (nginx serves it)
make admin     # create the first Super Admin (prints a one-time password once)
make hooks     # optional: Gitleaks pre-commit hook
```

Open https://localhost/login and sign in as that Super Admin: you change the password and set up two-step verification. The API answers at https://localhost/api/v1/health. The certificate is signed by a local development CA at `infra/certs/dev-ca.crt`; import it into your browser's trust store to avoid warnings.

Day to day: `make test`, `make lint`, `make analyse`, `make e2e`, and `make ci` for every CI job locally. Run `make help` for all commands, and see `docs/runbooks/local-development.md` for details and troubleshooting.
