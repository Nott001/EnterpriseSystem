# ADR 009 — Mobile-first breakpoints and responsive app shell

- **Status:** Accepted (2026-11-30, Spec 04 grilling)
- **Refines:** design system "Layout & breakpoints" (desktop-first, silent below 720px)

## Context

The UI must work from 320px to large desktops, mobile-first. The design system's breakpoints are 720 / 1100 / 1280 / 1600, written as `max-width` queries, and it defines no shell behaviour below 720px. Its theme bootstrap is an inline `<script>`, which the CSP (`script-src 'self'`) forbids, and it loads fonts from Google Fonts, which the CSP and the privacy baseline forbid.

## Decision

- Keep the breakpoint values, written as `min-width` queries on a phone-first base: base (320–719), `720`, `1100`, `1280`, `1600`.
- App shell: **below 720px** a 56px top bar with a menu button; the sidebar is an off-canvas drawer (modal, focus-trapped, closes on Esc and scrim tap) that also holds the module tabs. **720–1279px** a 64px icon rail with labelled tooltips. **1280px and up** the full 248px sidebar and 68px top bar.
- Light / Dark / System theme toggle in the top bar, stored in `localStorage.theme` (the design system's key). The no-flash bootstrap moves to an external, render-blocking `theme-boot.js`.
- Inter and JetBrains Mono are self-hosted (see ADR 012).

## Consequences

- One shell implementation covers phone, tablet and desktop; the POS page (Spec 09) drops the shell as the design system specifies.
- No inline scripts or third-party font requests, so the strict CSP holds.
