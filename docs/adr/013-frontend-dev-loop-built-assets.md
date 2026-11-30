# ADR 013 — Frontend dev loop serves built assets through nginx

- **Status:** Accepted (2026-11-30, Spec 04 grilling)

## Decision

nginx always serves the **built** SPA (`frontend/dist`) with the production CSP and Trusted Types. `make dev` runs `vite build --watch`; there is no Vite dev server or hot module replacement.

## Consequences

- CSP or Trusted Types violations show up in local development, not first in production.
- Slower feedback than HMR (a rebuild and a browser reload per change).
