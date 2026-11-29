# ADR 008 — WCAG 2.2 AA and 44px targets everywhere

- **Status:** Accepted (2026-11-30, Spec 04 grilling)
- **Deviates from:** `01-architecture.md` §6 and the design system ("WCAG 2.1 AA"; 32px and 40px controls)

## Context

The owner requires WCAG 2.2 AA and 44px touch targets, from a 320px phone to a large desktop. The design system defines 32px small controls, 40px medium controls, 32px pager and quantity-stepper buttons, and a focus ring drawn only with `box-shadow` (invisible in Windows forced-colors mode).

## Decision

1. The accessibility target is **WCAG 2.2 Level AA** for every page.
2. **Every interactive element is at least 44×44 CSS px, visually and in hit area, at every viewport.** `--control-md` becomes 44px; the 32px size is retired (`--control-sm` is removed); pager buttons, quantity steppers, chips, tabs and segmented buttons are at least 44px. Checkboxes and radios sit in a label row at least 44px tall. Table rows stay 44px. POS sizes stay larger (48/56/64px).
3. Focus indicators keep the design-system ring and add `outline: 2px solid transparent`, with a `forced-colors` override, so focus stays visible in high-contrast modes.
4. 2.2-specific criteria apply: focus not obscured by sticky bars (scroll padding), a non-drag alternative for any drag interaction, consistent help placement, accessible authentication (no cognitive tests), redundant entry avoided.

## Consequences

- Slightly taller desktop controls than the Figma reference; acceptable for one consistent, testable rule.
- Playwright tests assert a minimum 44×44 box for every visible interactive element and run axe-core with the `wcag22aa` tags.
