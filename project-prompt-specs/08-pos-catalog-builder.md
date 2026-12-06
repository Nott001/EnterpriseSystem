# 08 — POS Catalog & Builder (admin-editable, dynamic POS)

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 06 (07 for the rule that terminal users must be linked to an employee) |
| **Modules touched** | Catalog (new), Identity (user account extension, eligible users), Audit, frontend |
| **Controls** | AC-02/03, VAL-05/07, LOG-03, AUTH-07 |

## 1. Goal

Let an admin set up **any kind of store** without code: create POS **profiles**
(Food, Books, Pizza, Seafood…), give each one **subpages** (tabs), place
**products and bundles** on them, define **custom product fields**, configure
**discount types**, and **publish** the result to **terminals**. The cashier POS
page (spec 09) renders whatever is published.

This replaces the old app's fixed `name1…name20 / price1…price20 / pic1…pic20`
tables, which hard-limited each POS to 20 items.

## 2. Concepts and rules

| Concept | Description |
|---|---|
| **Product library** | Global list of sellable items: `type` (`item` or `bundle`, fixed at creation), `sku` (unique), name, description, image, `base_price_centavos`, `discount_eligible` (default true), `active`, optional `barcode`. One product can appear on several profiles. Products are never hard-deleted: DELETE archives |
| **Modifier groups** | Optional per product, e.g. *Size* (required, pick 1): Small +₱0, Medium +₱20, Large +₱40; *Add-ons* (optional, pick 0–3). Each option has a `price_delta_centavos` (≥ 0) |
| **Bundle** | Product of type `bundle`: `base_price_centavos`, `bundle_discount_ppm` (e.g. 20% = 200000), component list (items only, qty 1–9,999) shown on receipts. Legacy seeds: **Family Double Bucket ₱1,000.00 @ 20%** and **Double Bucket ₱1,299.00 @ 15%**. Bundles are not eligible for customer discounts unless `discount_eligible` is set. A product that is a component of an active bundle can't be archived |
| **POS profile** | Name, slug, theme color (default `#2261FA`), logo, **tax mode** (`none` default, or `vat_inclusive` with `vat_ppm` default 120000), allowed **discount types**, allowed **payment methods** (Cash always; Card-External, E-wallet-External optional), receipt header/footer (falling back to the company settings), **custom attribute schema** (up to 20 fields shown on tiles/receipts, e.g. Books: Author (text), ISBN (text, `isbn` format); Food: Spicy level (select)). Text on theme and tile colours is always white, so `theme_color` and every `tile_color` must reach 4.5:1 against white |
| **Custom attributes** | Field keys match `^[a-z][a-z0-9_]{0,31}$`; types text, number (whole numbers), select, boolean; text fields have a `format` (`none`, `digits`, `alphanumeric`, `isbn` with ISBN-10/13 checksum) and a `max_length` of 1–255. Values live on the placement (`cat_page_items.attributes`), so the same product can carry different values on different profiles; the product editor shows one block per profile the product is placed on and writes the values to every placement of the product in that profile |
| **Subpage** | Belongs to a profile: name, icon, sort order, layout (`columns` 2–8, `tile_size` S/M/L, `show_images`, `show_prices`) |
| **Page item** | Places a product or bundle on a subpage at a position, with an optional **price override** for this profile and an optional tile color |
| **Discount type** | `code`, `name`, `kind` (`percent_line` or `statutory_senior_pwd`), `rate_ppm`, `requires_reference` (captures an ID/reference no. at sale; stored encrypted), `active`. Legacy seeds: **SENIOR 30%, EMPLOYEE 15%, REGULAR 10%, NONE 0%** (all `percent_line`). Also seeded **disabled**: `SENIOR_PWD_STATUTORY` (20% on the VAT-exclusive price + VAT exemption, `requires_reference` true), usable only on `vat_inclusive` profiles |
| **Terminal** | `code` (e.g. `T01`), name, location, active, assigned profiles (≥ 1; one is the default; archived profiles can't be assigned) and up to 50 assigned accounts. An assignable account is **active, holds `pos.sell` or `pos.authorize`, and is linked to an employee** (spec 07). An account that later loses the permission or its employee link keeps its row, but `CatalogReader` treats it as not assigned |
| **Draft and publish** | All edits change the **draft**. **Publish** validates the profile and writes an immutable **version snapshot** (JSON) with a gap-free, increasing version number. Terminals load the latest published version. Editing never disrupts a cashier mid-sale. Sales store item snapshots (spec 09), so old receipts and reports never change. Snapshots record whether a product or profile has an image; the image bytes are served live |

**Publish validation**
- At least one subpage.
- Every page item references an active product.
- Prices > 0.
- Every required modifier group has at least one option.
- Custom attribute values are valid against the schema.
- Discount types are compatible with the tax mode.
- Theme and tile contrast passes.
- No archived product is placed.

Failures come back as 422 `CATALOG_PUBLISH_INVALID` with
`problems: [{path, message, code?}]`, shown inline in the builder.

**Publish and history**
- Publish needs `If-Match` with the profile's draft ETag (412 if stale) and
  re-auth, takes an optional note (≤ 255 characters), and locks the profile row
  so version numbers are gap-free. Publishing with no changes is allowed (it
  records a note).
- The "Unpublished changes" badge compares the hash of a freshly built draft
  snapshot with the latest published `snapshot_hash`, so changes to shared
  products or discount types count too.
- **Restore as draft** replaces only what the profile owns (settings, pages,
  items with their overrides, tile colours and attributes, allowed discount
  types and the attribute schema) and keeps the current slug. Products keep
  their current data; products archived since stay placed and fail validation.
- **Duplicate** deep-copies the draft without the logo. **Archive** is refused
  while any terminal uses the profile (409 `CATALOG_PROFILE_IN_USE`);
  **unarchive** reverses it.

**Limits:** 30 pages per profile; 200 items per page; 2–8 columns per page; 10
modifier groups per product, 20 options per group, `max_select` ≤ 20; 20
components per bundle; prices and overrides 1 centavo to ₱10,000,000.00;
modifier deltas 0 to ₱10,000,000.00.

**Images:** content-sniffed JPEG/PNG/WebP up to 5 MB, re-encoded to WebP at
160 px and 480 px (profile logos at 480 px only) on the private disk under
random keys; the original is not kept (VAL-05). Images are streamed by the API.

**Price authority:** the cashier UI shows prices from the snapshot, but **the
server prices every sale from the snapshot version the sale references**
(spec 09). Client-sent prices are ignored (VAL-07).

## 3. Pages (all under `/pos-admin`; view with `catalog.read`, edit with `catalog.manage`)

A "POS admin" nav group (after "POS"), visible with `catalog.read`: Profiles
(`/pos-admin`), Products (`/pos-admin/products`), Discounts
(`/pos-admin/discounts`) and Terminals (`/pos-admin/terminals`). Every page opens
read-only for a reader without `catalog.manage`.

1. **Profiles list:** name, status (unpublished changes, last published
   version/date), terminals using it. Rows link to the builder. Action: new.
2. **Profile builder** (`/pos-admin/profiles/:id`), the main screen:
   - Header actions: duplicate, archive, unarchive.
   - **Left:** subpage list (add, rename, reorder, delete).
   - **Center:** the tile grid for the selected subpage. Add products/bundles
     from a searchable library drawer; per-tile price override, colour and
     attribute values.
   - **Reorder** (pages and tiles) by drag with Pointer Events (mouse, touch,
     pen), plus Move buttons and keyboard shortcuts on every row, announced
     through a live region. Focus stays on the moved row's control after the
     save redraws the builder. No drag library.
   - **Right:** profile settings tabs: General (name, theme, logo), Tax &
     Discounts, Payments, Receipt, Custom fields (schema editor: key, label,
     type text/number/select/boolean, required, options, show on tile/receipt).
   - **Preview** toggle renders the subpage with the **same components** the
     cashier POS uses (shared `pos-tile-grid` component), so what you see is
     what cashiers get.
   - Top bar: "Unpublished changes" badge, **Validate**, **Publish** (re-auth +
     optional note), version history (list of versions, view snapshot read-only,
     **restore as draft**).
3. **Product library** (`/pos-admin/products`): table with search/filters
   (active, type, profile usage). Product editor (`/pos-admin/products/new`,
   `/pos-admin/products/:id`): basics, image, modifiers, bundle components,
   custom attribute values per profile it is placed on. The "New product" form
   takes an optional image: the product is created first and the image uploaded
   right after; if the upload fails the product still exists and a warning toast
   says so.
4. **Discount types** (`/pos-admin/discounts`): list and edit. Rate changes
   apply to profiles only after their next publish (the snapshot carries the
   rates).
5. **Terminals** (`/pos-admin/terminals`): create, edit, deactivate, assign
   profiles (default marked), assign accounts (picker of eligible users).
   - Each row has a **Preview** action that opens
     `/pos-admin/terminals/:id/preview` (`catalog.read`; no `pos.sell`, no
     assignment needed). It loads the terminal and the published version of
     each active assigned profile and renders the published pages, tabs, tiles,
     theme and logo with the same `pos-*` components the register uses. A
     layout picker switches between profiles; tapping a tile explains that
     sales are made in the register. There is no shift, cart, payment or
     personal data, so nothing is audited. A terminal with no published layout
     shows guidance instead.
   - A read-only **section on the User Accounts page** through the extension
     slot from spec 05: "Terminals this user can operate" (code, name,
     profiles; visible with `catalog.read`, links to the Terminals page).
     Assignments are edited only on the Terminals page.

## 4. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `cat_products` | `id`, `ulid`, `type` (item/bundle), `sku` UNIQUE, `barcode` UNIQUE NULL, `name`, `description`, `image_key`, `base_price_centavos`, `bundle_discount_ppm` NULL, `discount_eligible`, `active`, `version`, timestamps |
| `cat_bundle_components` | `bundle_id`, `product_id`, `qty` |
| `cat_modifier_groups` | `id`, `product_id`, `name`, `min_select`, `max_select`, `sort` |
| `cat_modifier_options` | `id`, `group_id`, `name`, `price_delta_centavos`, `sort`, `active` |
| `cat_profiles` | `id`, `ulid`, `slug` UNIQUE, `name`, `theme_color`, `logo_key`, `tax_mode`, `vat_ppm`, `payment_methods` JSON, `receipt_header`, `receipt_footer`, `attribute_schema` JSON, `status` (active/archived), `version` (draft ETag), `published_version` INT NULL |
| `cat_profile_discount_types` | `profile_id`, `discount_type_id` |
| `cat_pages` | `id`, `ulid`, `profile_id`, `name`, `icon`, `sort`, `layout` JSON |
| `cat_page_items` | `id`, `page_id`, `product_id`, `position`, `price_override_centavos` NULL, `tile_color` NULL, `attributes` JSON (profile-specific custom values) |
| `cat_discount_types` | `id`, `ulid`, `code` UNIQUE, `name`, `kind`, `rate_ppm`, `requires_reference`, `active` |
| `cat_profile_versions` | `id`, `profile_id`, `version` (unique together), `snapshot` JSON (full layout incl. prices, modifiers, discounts, tax mode, receipt text, attribute schema), `snapshot_hash`, `published_by`, `published_at`, `note` |
| `cat_terminals` | `id`, `ulid`, `code` UNIQUE, `name`, `location`, `active` *(owned by Catalog; Sales stores `terminal_ulid` and reads terminals via `CatalogReader`)* |
| `cat_terminal_profiles` | `terminal_id`, `profile_id`, `is_default` (at most one default per terminal) |
| `cat_terminal_users` | `terminal_id`, `user_ulid` (cross-module ULID) |

## 5. Endpoints

Every catalog `GET` accepts `catalog.read`; every write needs `catalog.manage`.

| Method | Path | Permission / notes |
|---|---|---|
| GET / POST | `/catalog/products` | |
| GET / PATCH / DELETE | `/catalog/products/{id}` | `If-Match`; DELETE always archives (409 `CATALOG_PRODUCT_IN_USE` if a component of an active bundle) |
| POST / DELETE | `/catalog/products/{id}/image` | multipart; upload throttle on POST |
| GET | `/catalog/products/{id}/image` | `?size=160\|480`; `catalog.read` or `pos.sell` |
| PUT | `/catalog/products/{id}/modifiers` | `If-Match`; replaces the groups as a whole (option IDs are new on each save; published snapshots keep the old ones) |
| PUT | `/catalog/products/{id}/components` | bundles only |
| GET / POST | `/catalog/profiles` | |
| GET / PATCH | `/catalog/profiles/{id}` | `If-Match` |
| POST | `/catalog/profiles/{id}/duplicate` · `/archive` · `/unarchive` | |
| POST / DELETE | `/catalog/profiles/{id}/logo` | multipart; upload throttle on POST |
| GET | `/catalog/profiles/{id}/logo` | `catalog.read` or `pos.sell` |
| GET / POST | `/catalog/profiles/{id}/pages` | |
| PATCH / DELETE | `/catalog/pages/{id}` | `If-Match` |
| PUT | `/catalog/profiles/{id}/pages/order` | body `{page_ids[]}` |
| PUT | `/catalog/pages/{id}/items` | full replace of placements, `If-Match` |
| PUT | `/catalog/profiles/{id}/products/{product}/attributes` | the product editor's per-profile values |
| POST | `/catalog/profiles/{id}/validate` | → `{valid, problems[]}` |
| POST | `/catalog/profiles/{id}/publish` | + re-auth, `If-Match` → new version |
| GET | `/catalog/profiles/{id}/versions` · `/versions/{v}` | |
| POST | `/catalog/profiles/{id}/versions/{v}/restore` | restores as draft |
| GET / POST / PATCH | `/catalog/discount-types` (+`/{id}`) | |
| GET / POST / PATCH | `/catalog/terminals` (+`/{id}`) | terminal rows carry their assigned profiles (with published versions) and accounts |
| GET | `/catalog/terminals/eligible-users` | `catalog.manage`; active, linked accounts holding `pos.sell` or `pos.authorize` |
| PUT | `/catalog/terminals/{id}/profiles` · `/users` | full-set replacement (no `If-Match`), audited with before/after; `/users` refuses ineligible accounts |
| GET | `/pos/terminals/{id}/layout` | `pos.sell` **and assigned to the terminal** (AC-03) → published snapshots of the terminal's active, published profiles, with `ETag`; `304` on `If-None-Match` |

The layout `ETag` is a hash of the terminal's active flag and, for each assigned
profile, its ULID, published version and default flag: publishing and
assignment changes alter it, draft edits never do.

**Contract `CatalogReader`:** `layoutForTerminal(terminalId)`,
`priceLine(profileUlid, publishedVersion, productId, modifierOptionIds[], pageId?): PricedItem`
(throws `CATALOG_ITEM_NOT_IN_VERSION` or `CATALOG_MODIFIERS_INVALID`),
`discountType(profileUlid, publishedVersion, code)`, `terminal(terminalId)`,
`publishedProfile(profileUlid, version?)` (the current published version when
none is given), and `isAssigned(terminalId, userId)` and
`terminalsForUser(userId)` (both answer "not assigned" for an account without a
linked employee).

Identity's `UserDirectory` gains `withAnyPermission(list<string>)` (active users
holding any of the permissions), used for the eligible-users picker and its
validation.

**Audit** (with before/after): product create, update and archive (price
changes included); modifier and component replacement; discount type create
and update; profile create, settings, duplicate, archive, unarchive and
restore; publish (version and note); terminal create and update; profile and
user assignment changes; image and logo changes. Page and item edits are
draft-only and not audited one by one: the publish snapshot records them.

**Domain error codes:** `CATALOG_PUBLISH_INVALID`, `CATALOG_SKU_TAKEN`,
`CATALOG_PRODUCT_IN_USE`, `CATALOG_PROFILE_IN_USE`, `CATALOG_PROFILE_ARCHIVED`,
`CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE`, `CATALOG_THEME_CONTRAST`,
`CATALOG_ITEM_NOT_IN_VERSION`, `CATALOG_MODIFIERS_INVALID`,
`TERMINAL_NOT_ASSIGNED`.

## 6. Seed and demo data

- **Reference data (every environment):** the discount types SENIOR 30%,
  EMPLOYEE 15%, REGULAR 10%, NONE 0% and the disabled `SENIOR_PWD_STATUTORY`.
  The seeder inserts missing codes only, so rates an admin changed are never
  reset by a deploy.
- **Demo data (local and staging only):** the catalog demo seeder creates the
  profiles below, published as version 1 by the zero ULID
  (`00000000000000000000000000`, because `published_by` is required and a
  seeder has no user). It creates no users and assigns no accounts.
  - Profile **"Food"**: subpages Meals, Drinks, Bundles, using the old app's menu
    (e.g. Breakfast Meal A ₱91.30, Double Value Meal A ₱191.00, Pasta Meal ₱98.00,
    Family Combo Meal A ₱999.00) and the two legacy bundles.
  - Profile **"Books"**: custom fields Author and ISBN; subpages Fiction,
    Non-fiction.
  - Profile **"Pizza"**: product with a Size modifier (S +0 / M +₱80 / L +₱120).
  - Terminals T01 (Food default), T02 (Books, Pizza).
- The full demo dataset (more profiles and terminals, photos, assigned demo
  accounts) is `DemoSeeder` (01b §9.7).

## 7. Acceptance criteria

- [ ] An admin builds a new profile with 3 subpages and 12 products, validates, and publishes, with no code change; T02 shows it on next layout load.
- [ ] Draft edits after publishing are **not** visible in `/pos/terminals/{id}/layout` until the next publish; the ETag changes only on publish or assignment changes.
- [ ] Publish fails with path-specific problems for: an empty subpage list, an inactive product placed, a required modifier group without options, an invalid ISBN attribute, `SENIOR_PWD_STATUTORY` on a `none` tax-mode profile, a tile colour below 4.5:1 against white.
- [ ] Publishing with a stale `If-Match` → 412; restoring version 3 as draft and publishing creates version 5 (history is immutable).
- [ ] A cashier not assigned to T01, or assigned but not linked to an employee, gets 403 on T01's layout (BOLA test); the terminal user picker lists only eligible accounts.
- [ ] Drag-and-drop reorder has a working keyboard and button alternative (Playwright test with keyboard only).
- [ ] Builder preview, the terminal preview and the cashier grid use the same `pos-tile-grid` component (unit-tested once, used three times).
- [ ] Every publish, price change and discount-rate change is audited with before/after.
- [ ] Authorization matrix extended; every page passes the Playwright matrix (read-only mode included).

## 8. Provides

- `CatalogReader` contract (layouts, server-side line pricing by snapshot version, discount types, terminals)
- `pos-tile-grid`, `pos-tile`, `pos-page-tabs` components (reused by spec 09)
- Terminal ↔ user assignments (used for the cashier's terminal context at login)
- Image endpoints for products and profile logos (used by the register)
