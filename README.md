# ERP-lite (POS, HR, Payroll)

Single-tenant web app: point of sale, HR and Philippine payroll. Laravel 13 API + vanilla-JS SPA, MySQL 8.4, deployed to AWS.

- Specs (technical source of truth): `project-prompt-specs/` — start with `00-MASTER-PROMPT.md`
- Design system (visual source of truth): `design-system/pos-design-system.html`
- Decisions: `docs/adr/`
- Working rules for the coding agent: `CLAUDE.md`

## Quick start

Requirements: Docker with Compose v2, GNU Make, OpenSSL.

```bash
make setup   # dev certificates + .env with generated secrets
make up      # nginx, php-fpm, MySQL 8.4, Mailpit, MinIO
make fresh   # migrate erp_dev, apply DB grants, seed
```

Open https://localhost. The certificate is signed by a local development CA at `infra/certs/dev-ca.crt`; import it into your browser's trust store to avoid warnings.

Run `make help` for all commands.
