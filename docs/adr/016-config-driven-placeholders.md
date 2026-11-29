# ADR 016 — Config-driven names for placeholders

- **Status:** Accepted (2026-11-30, Spec 04 grilling)

## Decision

The spec placeholders come from environment configuration with synthetic defaults:

| Placeholder | Env variable | Default |
|---|---|---|
| `{{APP_NAME}}` | `APP_NAME` / `VITE_APP_NAME` | `ERP-lite` |
| `{{COMPANY_NAME}}` | `COMPANY_NAME` | `Demo Company Inc.` |
| `{{APP_DOMAIN}}` | `APP_DOMAIN` | `erp.example.test` |
| `{{MEDIA_CDN}}` | `MEDIA_CDN` | `media.erp.example.test` |

Problem Details `type` URLs are `https://{APP_DOMAIN}/problems/<kebab-code>`. The CSP `img-src` uses `https://{MEDIA_CDN}`. The repository folders `project-prompt-specs/` and `design-system/` keep their names.

## Consequences

- Real names arrive later through configuration only; no code changes.
