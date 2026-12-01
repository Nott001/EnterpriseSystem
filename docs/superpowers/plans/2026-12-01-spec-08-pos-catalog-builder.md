# Spec 08 — POS Catalog and Builder Implementation Plan

> Built sequentially by Claude without subagents (owner's preference since Spec 07). The owner confirmed the grilling answers (ADR 029) and asked to build straight away, so this plan was not held for a separate approval.

**Goal:** an admin sets up any kind of store without code: products, bundles and modifiers in a global library; POS profiles with subpages, placements and custom fields; discount types; terminals with assigned profiles and cashiers. Publishing writes an immutable snapshot that terminals load.

**Spec:** `project-prompt-specs/08-pos-catalog-builder.md`, read with 00, 01, 01b (§6.4 wins on columns), 02, 03 (AC-02/03, VAL-05/07, LOG-03, AUTH-07), the Provides of Specs 05 and 06, and **ADR 029** (which wins over this plan's summaries).

## Architecture

- **Catalog** (`cat_`) gets its first code:
  - **Domain** (pure PHP): `ThemeContrast` (WCAG relative luminance against white), `AttributeSchema` and `AttributeValidator` (formats `none`, `digits`, `alphanumeric`, `isbn`), `PublishValidator` (returns problems with path and message), `SnapshotHasher` (canonical JSON, SHA-256), `LinePricer` (unit price plus modifier deltas, used by `CatalogReader::priceLine`).
  - **Application:** one service per aggregate (`ProductCatalog`, `DiscountTypes`, `ProfileBuilder`, `ProfilePublisher`, `Terminals`), each with one transaction per call, audit records and `If-Match` version checks. `DraftSnapshotBuilder` builds the snapshot from the current draft; publish, the pending-changes badge and validation all use it.
  - **Infrastructure:** Eloquent records, `S3CatalogImageStorage` (WebP 160 and 480 px), `DatabaseCatalogReader`, `TerminalsUserAccountExtension`.
  - **HTTP:** controllers per resource, strict FormRequests, routes guarded `catalog.read` / `catalog.manage`; `/pos/terminals/{id}/layout` guarded `pos.sell` plus an assignment check (AC-03).
  - **Contracts:** `CatalogReader`, `PricedItem`, `TerminalSummary`, `Events\CatalogPublished` (after commit).
- **Identity:** `catalog.read` seeded (ADR 029 item 1); `UserDirectory::withAnyPermission()`.
- **Shared:** `ImageReencoder::toWebp()`.
- **Frontend:** a `pos-admin` module (profiles list, builder, products, product editor, discounts, terminals) and shared `components/pos/` (`pos-tile`, `pos-tile-grid`, `pos-page-tabs`); the user account page renders the Catalog extension.

## Tasks

1. **Schema.** 13 migrations per 01b §6.4; grants (`cat_profile_versions` append-only; products, profiles, discount types and terminals no-delete); schema test against 01b.
2. **Seeders.** `catalog.read`; reference `DiscountTypeSeeder` (SENIOR 30 %, EMPLOYEE 15 %, REGULAR 10 %, NONE 0 %, `SENIOR_PWD_STATUTORY` 20 % disabled, `requires_reference`); `CatalogDemoSeeder` (local and staging only) with Food, Books and Pizza, T01 and T02, published as version 1.
3. **Domain** with unit tests first: contrast, attribute schema and values, ISBN, publish validation, snapshot hash, line pricing.
4. **Products:** CRUD, archive, modifiers, components, image; audit.
5. **Discount types:** list, create, update; audit of rate changes.
6. **Profiles:** CRUD, settings, logo, duplicate, archive and unarchive; pages, page order, items.
7. **Publishing:** validate, publish (re-auth, `If-Match`, row lock), versions, restore; `CatalogPublished`.
8. **Terminals:** CRUD, profile and user assignment, user account extension; layout endpoint with ETag and 304; `CatalogReader`.
9. **OpenAPI** for every route; drift check green.
10. **Frontend components** `pos-tile`, `pos-tile-grid`, `pos-page-tabs` (unit-tested once, used by the builder preview and Spec 09).
11. **Frontend pages** and nav group; responsive 320 px up; keyboard reorder with live-region announcements.
12. **E2E:** the acceptance criteria, keyboard-only reorder, axe in all projects.
13. **Reviews** (security, database, accessibility), report, progress, changelog, Obsidian.

## Error codes

`CATALOG_PUBLISH_INVALID` (422 with `problems[]`), `CATALOG_SKU_TAKEN` (409), `CATALOG_PRODUCT_IN_USE` (409), `CATALOG_PROFILE_IN_USE` (409), `CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE` (422), `CATALOG_THEME_CONTRAST` (422), `TERMINAL_NOT_ASSIGNED` (403).
