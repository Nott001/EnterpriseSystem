# ADR 046 — Terminal preview from the terminals list

- **Status:** Accepted (2026-12-06, owner correction: "the terminal view shouldnt be from a literal cashier account
  view, its more like a terminal preview").
- **Supersedes:** ADR 045 (cashier view from the terminals list). ADR 045 shipped in v0.4.0 and is replaced rather
  than rewritten.
- **Builds on:** ADR 029 item 14 (published layout versions) and the existing `catalog.read` POS admin pages.

## Context

ADR 045 made the terminals list open the register as an assigned cashier using "view as", bound to the terminal.
The owner wants a preview of the terminal, not a literal cashier's account view. "View as" exists for checking a
person's permissions and personal-data masking; using it as a terminal preview confuses the two jobs, needs
`users.view_as`, and shows a shift/cart state that is not what an administrator is trying to inspect.

## Decision

1. **A "Preview" row action on every terminal.** It opens
   `/pos-admin/terminals/:id/preview` with `catalog.read`, without `users.view_as`, `pos.sell` or terminal
   assignment.
2. **It reads the published layouts, not the live POS context.** The page loads
   `GET /catalog/terminals/{id}`, then `GET /catalog/profiles/{profile}/versions/{published_version}` for each active
   assigned profile. It renders the published pages, tabs, tiles, theme colour and logo exactly as the layout was
   published.
3. **It is explicitly read-only.** A layout picker switches between published layouts when a terminal has more than
   one. Clicking a tile explains that sales are made in the register. There is no shift, cart, payment, customer or
   personal data, so no impersonation or audit event is involved.
4. **No new endpoint or permission.** Terminal rows already carry the assigned profiles and their published
   versions; the version endpoint already returns the publish-time snapshot. A terminal with no published layout
   shows guidance instead of preview.

## Consequences

- Administrators and auditors with `catalog.read` can inspect what a terminal will show without a cashier account,
  an assigned operator or an open shift.
- The preview shows the published layout, not the live shift or the cashier's cart. That is intentional: those
  belong to the register.
- ADR 045's optional `startViewAs` destination, the `?terminal=` register deep link, the cashier chooser and the
  `reloadTo` POS admin dependency are removed. "View as" again always returns to the dashboard.
- Switching layouts refetches nothing: all assigned published versions load when the preview opens. A very large
  number of assigned layouts adds requests; terminals normally have one or two.
