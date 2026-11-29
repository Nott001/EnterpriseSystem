# ADR 012 — Spec 04 dependency additions and assets

- **Status:** Accepted (2026-11-30, Spec 04 grilling)

## Context

`00` §3 names the toolchain. A few packages and assets beyond that list are needed for Spec 04 and the owner's responsive/accessibility requirements.

## Decision

Installed because the specs name them: Laravel 13, Pest (with built-in arch testing), Larastan, Deptrac, Laravel Pint, Spectral, ESLint, Prettier, TypeScript (only for `tsc --noEmit`), Vitest, Vite, Playwright; `brick/math` only if a value can exceed `PHP_INT_MAX` (not needed in Spec 04).

New, approved:

| Addition | Kind | Why |
|---|---|---|
| `@axe-core/playwright` | npm dev | Automated WCAG 2.2 AA checks in e2e (ADR 008, 011) |
| `happy-dom` | npm dev | DOM environment for Vitest component tests |
| `symfony/uid` | composer (already a Laravel transitive dependency) | ULID generation, declared directly |
| Inter, JetBrains Mono (woff2) | self-hosted font assets, SIL OFL 1.1 | Design-system fonts without Google Fonts (CSP, privacy) |
| Lucide icon paths (SVG sprite) | asset, ISC licence | Design-system icon set |
| `cgr.dev/chainguard/minio` | Docker image | ADR 007 |
| `league/flysystem-aws-s3-v3` | composer | Laravel's official S3 storage driver: `/health/ready` storage check (spec 04) and private file storage (spec 07 onward). Approved 2026-11-30. |
| `symfony/yaml` | composer (dev) | Parses `docs/openapi.yaml` for `php artisan api:drift` (02 §7). Already installed via Deptrac; declared directly so the drift check does not depend on another tool's dependency tree. Approved 2026-11-30. |

Written in-house instead of adding packages: JS ULID generator, bundle-size budget check, route-vs-OpenAPI drift check, schema linter.

## Consequences

- Licence files for fonts and icons ship next to the assets.
- Any further dependency needs its own ADR and the owner's approval.
