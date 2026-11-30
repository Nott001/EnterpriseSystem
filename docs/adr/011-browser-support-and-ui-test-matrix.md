# ADR 011 — Browser support and UI test matrix

- **Status:** Accepted (2026-11-30, Spec 04 grilling)

## Decision

- **Supported browsers:** the last two versions of Chrome, Edge and Firefox; Safari and iPadOS 17+; Chrome for Android.
- **Trusted Types** are enforced by the CSP where the browser supports them; `core/html.js` escapes every interpolation regardless, so safety does not depend on Trusted Types support.
- **Playwright viewports** for every spec that touches the UI: 320×568, 390×844, 768×1024, 1024×768, 1366×768, 1920×1080. Phone and tablet sizes run with touch emulation (`hasTouch`, and `isMobile` for phones).
- **Engines:** all six viewports in Chromium; WebKit at 390×844 and 1024×768 (iPhone/iPad proxies); Firefox at 1920×1080.
- **Each viewport run checks:** axe-core (tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa`) with zero violations; every visible interactive element at least 44×44px; no horizontal page overflow; keyboard-only operation of the tested flows.

## Consequences

- UI specs carry an e2e cost; the matrix keeps it bounded (9 runs per test).
