# Catalog module

- **Owns:** POS profiles, subpages, products, modifiers, bundles, discount types, terminals, publishing.
- **Tables:** `cat_`
- **Built in spec:** 08
- **Published contracts:** CatalogReader

Other modules may use only this module's `Contracts\` namespace (01 §2). Domain, Application and Infrastructure are private.

## What it does (Spec 08, ADR 029)

- **Library:** products (`item` or `bundle`), modifier groups and options, bundle components, images (WebP 160 and 480 px). Products are archived, never deleted.
- **Profiles:** settings, theme and logo, subpages, placements (price override, tile colour, custom attribute values), custom field schema, allowed discount types. Drafts are edited freely; publishing writes an immutable `cat_profile_versions` snapshot (re-auth, `If-Match`, row lock).
- **Discount types:** reference data seeded by `DiscountTypeSeeder` (inserts missing codes only); rates are copied into each snapshot.
- **Terminals:** assigned profiles (one default) and cashiers (users holding `pos.sell` or `pos.authorize`).
- **Layout:** `GET /pos/terminals/{id}/layout` serves the published snapshots of the terminal's profiles to assigned cashiers, with an ETag that changes only on publish or assignment.

## Contracts for other modules

- `CatalogReader`: `layoutForTerminal()`, `isAssigned()`, `terminalsForUser()`, `priceLine(profile, version, product, modifier options, quantity)`, `discountType()`.
- `Events\CatalogPublished` (dispatched after commit).

## Demo data

`CatalogDemoSeeder` (local, staging and tests only) creates Food, Books and Pizza with terminals T01 and T02, published as version 1. It creates no users.
