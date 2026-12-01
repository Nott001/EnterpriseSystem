# ADR 029 — Spec 08 grilling decisions

- **Status:** Accepted (2026-12-01, Spec 08 grilling). The owner accepted every recommended answer. Items 21–40 were recorded during the build and accepted by the owner on 2026-12-02, including the deviation from 01b in item 21.
- **Amends:** ADR 019 (a new `catalog.read` permission); 00 §4 (custom element names, item 17); Spec 08 §5 (three image endpoints and an unarchive action).

## Context

Spec 08 leaves several points open, and in a few places it conflicts with 01b, 00 or the Spec 05 role matrix. The owner settled them before planning.

## Decision

1. **Read access.** A new permission `catalog.read` (module `catalog`) goes to Super Admin, Admin and Auditor. Every catalog `GET` accepts `catalog.read`; every write needs `catalog.manage`. The builder opens read-only for a reader without `catalog.manage`.
2. **Terminal context.** Spec 08 stores terminal–user assignments and exposes `CatalogReader::terminalsForUser()`. `/auth/me` keeps `terminal: null` until Spec 09 binds a terminal to the session.
3. **User Accounts section.** Catalog registers a read-only extension, "Terminals this user can operate", visible with `catalog.read`. It lists code, name and profiles and links to the Terminals page. Assignments are edited only on the Terminals page.
4. **Eligible terminal users.** Identity's `UserDirectory` gains `withAnyPermission(list<string>)`, which returns active users holding any of the permissions. Catalog uses it with `pos.sell` and `pos.authorize` for the picker and for validation. A user who later loses the permission stays assigned, but the layout endpoint still refuses them because it also checks `pos.sell`.
5. **Product DELETE always archives.** Products are never hard-deleted (01b §4.3 wins over Spec 08 §5). Archiving a product that is a component of an active bundle answers 409 `CATALOG_PRODUCT_IN_USE`. A product's type cannot change after creation.
6. **Custom attribute values** live on `cat_page_items.attributes` (01b wins; there is no `cat_products.custom_attributes`). The product editor shows one block per profile the product is placed on; saving a block writes the values to every placement of the product in that profile. The builder's tile settings edit the same values.
7. **Text formats instead of free regex.** A text field has a `format` of `none`, `digits`, `alphanumeric` or `isbn` (ISBN-10 or ISBN-13 with checksum) and a `max_length` of 1–255. Keys match `^[a-z][a-z0-9_]{0,31}$`. A profile has at most 20 fields.
8. **Contrast.** Text on theme and tile colours is always white. `theme_color` and any `tile_color` must reach at least 4.5:1 against white, checked on save (422 `CATALOG_THEME_CONTRAST`) and again at publish.
9. **Image endpoints.** Added to Spec 08 §5:
   - `POST` and `DELETE /catalog/profiles/{id}/logo` (`catalog.manage`; upload throttle on POST);
   - `GET /catalog/products/{id}/image?size=160|480` and `GET /catalog/profiles/{id}/logo`, allowed with `catalog.read` or `pos.sell`;
   - `DELETE /catalog/products/{id}/image` (`catalog.manage`).
   Images are re-encoded to WebP at 160 px and 480 px (the logo at 480 px only) on the private disk under random keys. The original is not kept (VAL-05).
10. **Unpublished changes.** The badge compares the hash of a freshly built draft snapshot with the latest published `snapshot_hash`, so global product or discount changes count too.
11. **Restore as draft** replaces only what the profile owns: settings, pages, items (price overrides, tile colours and attributes), allowed discount types and the attribute schema. Products keep their current data. Products archived since stay placed and fail validation.
12. **Publish** requires `If-Match` with the profile's draft ETag (412 if stale) and re-auth, takes the optional note (≤ 255 characters), and locks the profile row so version numbers are gap-free.
13. **Layout ETag** is a hash of the terminal's active flag and, for each assigned profile, its ULID, published version and default flag. Publishing and assignment changes alter it; draft edits never do. Profiles never published, or archived, are left out of the layout.
14. **Profile archive.** Archiving a profile assigned to any terminal answers 409 `CATALOG_PROFILE_IN_USE`. An archived profile cannot be assigned. `POST /catalog/profiles/{id}/unarchive` reverses it.
15. **Limits.** 30 pages per profile; 200 items per page; 10 modifier groups per product, 20 options per group, `max_select` ≤ 20; 20 components per bundle, components must be items, quantity 1–9,999; prices and overrides 1 centavo to ₱10,000,000.00; modifier deltas 0 to ₱10,000,000.00; 2–8 columns per page; 50 users per terminal.
16. **Audit.** With before/after: product create, update and archive (price changes included); modifier and component replacement; discount type create and update; profile create, settings, duplicate, archive, unarchive and restore; publish (version and note); terminal create and update; profile and user assignment changes; image and logo changes. Page and item edits are draft-only and are not audited one by one; the publish snapshot records them.
17. **Component names.** The shared POS components keep Spec 08's names `pos-tile-grid`, `pos-tile` and `pos-page-tabs` (an exception to the `app-*` rule in 00 §4), because Spec 09 reuses them by these names.
18. **Reorder.** Drag reorder uses Pointer Events (mouse, touch and pen). Every item and page also has move buttons and keyboard shortcuts, announced through a live region. No new dependency.
19. **Demo data.** The demo seeder (local and staging only) creates the Food, Books and Pizza profiles and terminals T01 and T02, published as version 1. It creates no users and assigns no cashiers. The discount type seeder is reference data and runs everywhere.
20. **Navigation.** A "POS admin" group, visible with `catalog.read`: Profiles (`/pos-admin`), Products (`/pos-admin/products`), Discounts (`/pos-admin/discounts`) and Terminals (`/pos-admin/terminals`). The builder is at `/pos-admin/profiles/:id`.

## Decisions made during the build (accepted by the owner, 2026-12-02)

21. **Discount type seeder inserts only missing codes.** 01b describes `updateOrInsert`; that would reset rates an admin has changed on every deploy. Existing codes are left alone. **Deviation from 01b, accepted by the owner** (01b's `updateOrInsert` is superseded for this seeder).
22. **Number attributes are whole numbers** (no decimals), stored as JSON integers.
23. **`CatalogReader::priceLine()` takes the published version number,** so Spec 09 prices a sale against the version the terminal loaded, not the latest.
24. **New error codes:** `CATALOG_ITEM_NOT_IN_VERSION` (422, priceLine for a product not on that version), `CATALOG_MODIFIERS_INVALID` (422, bad modifier choice), `CATALOG_PROFILE_ARCHIVED` (409, editing or assigning an archived profile).
25. **New endpoints:** `GET /catalog/terminals/eligible-users` (`catalog.manage`) for the cashier picker, and `PUT /catalog/profiles/{id}/products/{product}/attributes` for the product editor's per-profile block (item 6).
26. **Duplicate does not copy the logo;** the copy starts without one.
27. **Images are served live, not stored in snapshots.** A snapshot keeps whether a product or profile has an image; the bytes come from the current object.
28. **Publishing with no changes is allowed** and creates a new version (useful to record a note).
29. **Terminal assignment PUTs need no `If-Match`:** they replace the whole set, are audited with before and after, and are rare.
30. **Modifier option ULIDs are new on every save** of a product's modifiers (the groups are replaced as a whole). Published snapshots keep the old IDs, so sales priced against them still work.
31. **`problems` extension** on Problem Details: `CATALOG_PUBLISH_INVALID` and validate answer `problems: [{path, message, code?}]`; the frontend reads it into `ApiError.problems`.
32. **Restore keeps the slug** of the current profile.
33. **Default theme colour** for a new profile is `#2261FA` (the design system's primary, above 4.5:1 on white).
34. **Demo seeder actor** is the zero ULID (`00000000000000000000000000`), because `published_by` is required and the seeder has no user.
35. **"POS admin" navigation group** placed after "POS".
36. **Authorization matrix:** a 403 with an object-level code (`TERMINAL_NOT_ASSIGNED`) counts as "allowed past the permission check" for a role that holds the permission. A role without it must still get `FORBIDDEN`.
37. **User Accounts extensions** can register a custom renderer per key; Catalog uses it for the terminals list.
38. **Profile actions** (duplicate, archive, unarchive) live in the builder header, not in the profiles table, because table rows are links.
39. **Shared row links and reorder names** have a 44 px minimum width as well as height (short names like "Cola" fell below 44 px).
40. **Focus after a move** stays on the moved row's control (the handle, or the pressed Move button, or the other one at the ends), and is restored after the save redraws the builder.

## Consequences

- ADR 019 carries a note pointing here.
- `docs/openapi.yaml` gains the endpoints in items 9 and 14.
- Spec 09 binds the terminal context and reuses the `pos-*` components and `CatalogReader`.
