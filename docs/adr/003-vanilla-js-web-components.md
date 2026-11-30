# ADR 003 — Plain JavaScript with light-DOM Web Components

- **Status:** Accepted (2026-11-30, recorded during Spec 04 from `00-MASTER-PROMPT.md` §3 and `01-architecture.md` §6)

## Context

The frontend must be JavaScript, fast on store tablets (initial JS ≤ 150 KB gzipped), safe under a strict CSP with Trusted Types, and maintainable for years without framework migrations.

## Decision

- **ES2022 modules, no framework**, built by Vite; type safety through JSDoc and `tsc --noEmit` (no TypeScript source).
- **Custom Elements with light DOM** (`app-*`), configured by attributes and properties, communicating with `CustomEvent`s, styled by the design-system token CSS.
- **Rendering only through the `html` tagged template** in `core/html.js`, which escapes every interpolation, sanitises URL attributes, refuses unsafe positions, and parses markup through a Trusted Types policy. ESLint bans `innerHTML`, `outerHTML`, `insertAdjacentHTML` and `document.write` everywhere else.
- One API client (`core/api-client.js`) is the only `fetch` caller; one router, one forms helper, a minimal store.

## Consequences

- Tiny bundles (1.4 KB gzipped initial JS at the end of Spec 04) and no framework upgrade treadmill.
- More code is written by hand (router, forms, components) and must be tested directly (Vitest + happy-dom, Playwright).
- Light DOM keeps global styles and accessibility tooling simple; components must avoid class-name clashes by convention.
