# ADR 008 — WCAG 2.2 AA and 44px targets everywhere

- **Status:** Accepted (2026-11-30, Spec 04 grilling); amended 2026-11-30 (decision 3, focus outline)
- **Deviates from:** `01-architecture.md` §6 and the design system ("WCAG 2.1 AA"; 32px and 40px controls)

## Context

The owner requires WCAG 2.2 AA and 44px touch targets, from a 320px phone to a large desktop. The design system defines 32px small controls, 40px medium controls, 32px pager and quantity-stepper buttons, and a focus ring drawn only with `box-shadow` (invisible in Windows forced-colors mode).

## Decision

1. The accessibility target is **WCAG 2.2 Level AA** for every page.
2. **Every interactive element is at least 44×44 CSS px, visually and in hit area, at every viewport.** `--control-md` becomes 44px; the 32px size is retired (`--control-sm` is removed); pager buttons, quantity steppers, chips, tabs and segmented buttons are at least 44px. Checkboxes and radios sit in a label row at least 44px tall. Table rows stay 44px. POS sizes stay larger (48/56/64px).
3. ~~Focus indicators keep the design-system ring and add `outline: 2px solid transparent`~~ — superseded by the amendment below. A `forced-colors` override keeps focus visible in high-contrast modes.
4. 2.2-specific criteria apply: focus not obscured by sticky bars (scroll padding), a non-drag alternative for any drag interaction, consistent help placement, accessible authentication (no cognitive tests), redundant entry avoided.

## Consequences

- Slightly taller desktop controls than the Figma reference; acceptable for one consistent, testable rule.
- Playwright tests assert a minimum 44×44 box for every visible interactive element and run axe-core with the `wcag22aa` tags.

## Amendment (2026-11-30): solid focus outline

**Context.** The Spec 04 accessibility review measured the design-system ring (3px of `#2261fa` at 35% opacity) at 1.67:1 against white and 1.44:1 against the dark surface. WCAG 1.4.11 asks 3:1 for the visual information that identifies a focused control, so the ring alone fails AA. The owner approved the change.

**Decision.**
- Every `:focus-visible` element, and text inputs, selects and textareas on `:focus`, get `outline: 2px solid var(--focus-outline)` with a 2px offset. The soft design-system halo stays as a secondary cue.
- `--focus-outline` is `var(--text-link)`: `#2261fa` in the light theme (4.67:1 or more against the light surfaces) and `#7ea4ff` in the dark theme (5.9:1 or more against the dark surfaces).
- Segmented buttons and tabs draw the outline inside the button (`outline-offset: -4px`), because their group container can clip an outer outline.
- The `forced-colors` override (`CanvasText`) stays.

**Consequences.** The focus state looks firmer than the Figma reference. `styles.test.js` checks the rules and computes the contrast against every surface token. The e2e test "keyboard focus shows a solid 2px outline in both themes" checks the computed outline in all nine projects.

